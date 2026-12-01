# System Architecture

## 1. Tech Stack Choice & Rationale

| Layer | Technology | Why This Choice |
| :--- | :--- | :--- |
| **Backend** | **PHP 8+ (Native PDO)** | Zero-dependency execution on standard Apache/XAMPP environments with no build step or Node runtime required. Native `PDO` prepared statements eliminate SQL injection risks. |
| **Database** | **MySQL (InnoDB)** | Provides ACID transactions and row-level locking (`SELECT ... FOR UPDATE`), which cleanly solves concurrent multi-visitor uploads and FIFO queue contention. |
| **Image Pipeline** | **PHP `finfo` + `GD` Library** | Built into PHP. Validates actual file magic bytes (preventing spoofed extensions), downscales large phone photos to 1920px max width, and strips EXIF/GPS metadata automatically during JPEG re-encoding. |
| **Real-Time Sync** | **AJAX Short-Polling (`fetch` every 2s)** | Standard Apache/PHP worker processes block on long-lived SSE or WebSocket connections, which can exhaust server threads under concurrent uploads. Lightweight 2-second JSON polling backed by indexed MySQL queries scales predictably and keeps the stack simple. |
| **Frontend** | **Vanilla HTML5 / CSS3 / JS** | Minimal footprint for resource-constrained Smart TV browsers; zero bundler overhead; full-screen responsive layout with `object-fit: contain`. |
| **Upload Security** | **Apache `uploads/.htaccess`** | Defense-in-depth rule blocking execution of `.php`, `.phtml`, and script files inside the public `uploads/` directory and disabling directory indexing. |

---

## 2. Data Model

The database (`visitor_slideshow`) consists of three normalized InnoDB tables:

### `visitors`
Stores unique visitors using a salted cryptographic hash of their identifier.

| Column | Type | Constraints / Notes |
| :--- | :--- | :--- |
| `id` | `INT` | `PRIMARY KEY AUTO_INCREMENT` |
| `display_name` | `VARCHAR(100)` | Visitor's display name shown on TV |
| `identifier_hash` | `CHAR(64)` | `UNIQUE NOT NULL` — `HMAC-SHA256(email/phone, HASH_SALT)` |
| `consent_given` | `TINYINT(1)` | `NOT NULL DEFAULT 1` |
| `consent_timestamp` | `DATETIME` | Updated on each consented visit |
| `visit_count` | `INT` | Incremented on every returning visit |
| `created_at` | `DATETIME` | First visit timestamp |

### `photos`
Stores processed, EXIF-stripped photo paths linked to visitors.

| Column | Type | Constraints / Notes |
| :--- | :--- | :--- |
| `id` | `INT` | `PRIMARY KEY AUTO_INCREMENT` |
| `visitor_id` | `INT` | `FOREIGN KEY -> visitors(id) ON DELETE CASCADE` |
| `file_path` | `VARCHAR(255)` | Relative path (`uploads/<random_hex>.jpg`) |
| `delete_token` | `CHAR(32)` | Secret token returned to visitor for privacy opt-out |
| `uploaded_at` | `DATETIME` | Indexed with `visitor_id` (`idx_visitor_uploaded`) |
| `expires_at` | `DATETIME` | Automatic retention cutoff (`NOW() + 30 days`) |

### `slideshow_queue`
Acts as an atomic FIFO playback queue for incoming uploads.

| Column | Type | Constraints / Notes |
| :--- | :--- | :--- |
| `id` | `INT` | `PRIMARY KEY AUTO_INCREMENT` |
| `visitor_id` | `INT` | `FOREIGN KEY -> visitors(id) ON DELETE CASCADE` |
| `is_returning` | `TINYINT(1)` | Flags whether to show the "Welcome back!" badge |
| `status` | `ENUM('pending','played')` | Indexed (`idx_status_id`) for fast FIFO lookup |
| `created_at` | `DATETIME` | Queue entry timestamp |

---

## 3. End-to-End Request & Playback Diagram

```mermaid
sequenceDiagram
    actor Visitor as Visitor (Kiosk / Phone)
    participant UploadAPI as api/upload.php (finfo + GD)
    participant DB as MySQL (InnoDB)
    participant QueueAPI as api/queue.php
    participant TV as Smart TV (display.php)

    Visitor->>UploadAPI: POST /api/upload.php (name, identifier, consent=1, photos[])
    UploadAPI->>UploadAPI: Verify consent, file count (<=5), size (<=5MB)
    UploadAPI->>UploadAPI: Validate magic bytes (finfo + getimagesize)
    UploadAPI->>UploadAPI: Resize (<=1920px) & re-encode JPEG (strips EXIF/GPS)
    UploadAPI->>DB: BEGIN TRANSACTION
    UploadAPI->>DB: Upsert visitor via HMAC-SHA256(identifier) FOR UPDATE
    UploadAPI->>DB: Insert photo records with expires_at & delete_token
    UploadAPI->>DB: Insert 'pending' row into slideshow_queue
    UploadAPI->>DB: COMMIT
    UploadAPI-->>Visitor: 200 OK (success message + privacy delete_token)

    loop Every 2 seconds (when visible & not in Priority mode)
        TV->>QueueAPI: GET /api/queue.php (or ?priority_only=1)
        QueueAPI->>DB: Lock & pop oldest 'pending' queue row (FOR UPDATE)
        alt Pending Upload Found (Priority Mode)
            QueueAPI->>DB: Fetch up to 10 newest + previous unexpired photos
            QueueAPI-->>TV: JSON { mode: "priority", is_returning, photos[] }
            TV->>TV: Interrupt ambient loop & play full visitor batch (5s/slide)
        else No Pending Upload
            QueueAPI->>DB: Fetch up to 15 recent unexpired photos
            QueueAPI-->>TV: JSON { mode: "ambient" | "idle", photos[] }
            TV->>TV: Continue Ambient Highlights loop (or show Welcome screen)
        end
    end
```

---

## 4. Display Playback State Machine

```mermaid
flowchart TD
    Start([TV Loads display.php]) --> Poll[Poll api/queue.php]
    Poll -->|mode = priority| Priority[Priority Mode: Play New + Returning Visitor Photos]
    Poll -->|mode = ambient| Ambient[Ambient Mode: Loop Recent Visitor Highlights]
    Poll -->|mode = idle| Idle[Idle Mode: Show Welcome Screen]

    Priority -->|Batch finished| Poll
    Ambient -->|2s background check finds priority upload| Priority
    Ambient -->|Loop cycle ends| Poll
    Idle -->|2s poll finds upload| Priority
```