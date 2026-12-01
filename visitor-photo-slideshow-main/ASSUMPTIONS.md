# Design Assumptions & Gap Decisions

The assignment requirements intentionally left several product, privacy, and operational details open. Below is every gap identified, the options evaluated, and the rationale behind the chosen implementation.

---

## 1. Returning Visitor Identification
* **Gap:** The prompt asks for each visitor's name and requires recognizing returning visitors, but names are not unique.
* **Options Considered:**
  1. Match by `name` alone (case-insensitive).
  2. Require full user accounts with passwords and login sessions.
  3. Ask for `name` + `email or phone number`, normalize it, and store a one-way salted `HMAC-SHA256` hash.
* **Chosen Approach:** **Option 3 (Hashed Email/Phone Identifier).**
* **Why:** Matching by name alone causes collisions between different visitors sharing a common name (e.g., two visitors named *Amit Patel*), which would display someone else's private photos. Full password accounts create too much friction for a lobby kiosk. Hashing the normalized email/phone with a server-side `HASH_SALT` reliably recognizes returning visitors across different devices without storing raw PII or displaying contact info on the Smart TV.

---

## 2. Slideshow Duration & Returning-Visitor Cap
* **Gap:** The prompt specifies playing photos "for a specific duration" and including previous photos for returning visitors, without defining exact timing or limits.
* **Chosen Approach:**
  * Each photo displays for **5 seconds** (`SLIDE_DURATION_MS=5000`, configurable via `.env`).
  * A returning visitor's priority slideshow plays up to their **10 most recent unexpired photos** (`MAX_SLIDES_PER_BATCH=10`), ordered newest first.
* **Why:** 5 seconds gives bystanders enough time to appreciate each photo without dragging. Capping returning batches at 10 photos (50 seconds max) ensures a frequent visitor with 40 historical uploads cannot monopolize the lobby screen and delay other guests.

---

## 3. Idle Screen & Post-Upload Behavior
* **Gap:** The prompt defines what happens when an upload completes, but not what the Smart TV should display when no one is actively uploading.
* **Options Considered:**
  1. Play the uploaded batch once and return to a static "Welcome Visitors!" screen.
  2. Two-tier display: continuously loop recent consented photos (**Ambient Mode**), but immediately interrupt to play new uploads (**Priority Mode**), falling back to a Welcome screen only when zero photos exist.
* **Chosen Approach:** **Option 2 (Priority FIFO + Ambient Highlights Loop).**
* **Why:** A lobby Smart TV looks broken or dull if it sits on a static black screen 5 seconds after every upload. Looping the 15 most recent unexpired visitor photos keeps the display engaging, while polling every 2 seconds for priority interrupts guarantees new uploads still appear immediately.

---

## 4. Privacy, Consent & Data Retention
* **Gap:** Publicly displaying visitors' photos introduces privacy risks (embedded GPS coordinates, indefinite retention, consent withdrawal).
* **Chosen Approach:**
  1. **Explicit Consent:** An unchecked checkbox is enforced both on the frontend and strictly verified on the backend (`api/upload.php` returns HTTP 400 if missing). Consent timestamps are stored in `visitors.consent_timestamp`.
  2. **EXIF/GPS Stripping:** Every uploaded photo is decoded and re-encoded as a fresh JPEG using PHP's GD library, stripping all smartphone camera metadata and GPS coordinates before writing to disk.
  3. **Auto-Expiry:** Every photo receives an `expires_at` timestamp (`PHOTO_RETENTION_DAYS=30`) and is automatically excluded from display queries once expired.
  4. **Right to Erasure:** Each upload returns a random 32-character `delete_token` so visitors can remove their photos immediately via `api/delete.php`.
* **Why:** Balances frictionless kiosk usability with practical data-minimization and GDPR-style consent principles.

---

## 5. File Validation, Size Limits & Photo Orientation
* **Gap:** No explicit file formats, upload limits, or TV aspect-ratio rules were provided.
* **Chosen Approach:**
  * **Allowed formats:** Real `JPEG`, `PNG`, and `WebP` files verified via magic bytes (`finfo` + `getimagesize`), never trusting the browser-provided extension or MIME type.
  * **Limits:** Maximum **5 MB per photo** and **5 photos per upload** (configurable in `.env`).
  * **Resize & Storage:** Images wider than `1920px` are downscaled proportionally to optimize 1080p Smart TV rendering, saved with randomized 32-character filenames, and protected by `uploads/.htaccess` to block script execution.
  * **Aspect Ratio:** The display uses `object-fit: contain` on a black canvas so vertical smartphone photos are never cropped across people's faces on a 16:9 TV.

---

## 6. Handling Simultaneous Uploads & Display Sync
* **Gap:** Multiple visitors may upload at the exact same second while a slideshow is already playing.
* **Chosen Approach:**
  * Every upload inserts a row into a MySQL `slideshow_queue` table inside an atomic transaction.
  * `api/queue.php` pops the oldest `'pending'` row using `SELECT ... ORDER BY id ASC LIMIT 1 FOR UPDATE`, ensuring strict **FIFO ordering** and preventing duplicate playback.
  * The display skips polling while a priority batch is actively playing (or while the browser tab is hidden via `document.hidden`), preventing concurrent uploads from cutting off an active visitor mid-slide.
* **Why:** Guarantees every visitor gets their full allotted screen time in fair arrival order.

---

## 7. Network & Deployment Context
* **Gap:** Hardware/network topology between visitor devices and the Smart TV is unspecified.
* **Chosen Approach:** Assumes visitor devices (or a reception kiosk) and the Smart TV browser can reach the same Apache/PHP host over the local Wi-Fi/LAN (or a public HTTPS domain). No third-party cloud storage or external API keys are required, allowing zero-cost local setup and offline LAN operation.