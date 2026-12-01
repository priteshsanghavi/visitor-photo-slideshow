# Visitor Photo Slideshow

A real-time lobby display web application built with **PHP 8** and **MySQL**. Visitors scan or open the kiosk form, enter their name and contact identifier, give explicit consent, and upload photos. Uploaded photos are immediately queued to play on a full-screen Smart TV/monitor display—and returning visitors automatically see both their new and previous photos together.

## Key Features

* **Returning Visitor Recognition:** Uses a salted `HMAC-SHA256` hash of the visitor's normalized email or phone number to recognize returning guests without exposing raw contact details on screen.
* **Two-Tier Smart TV Slideshow:**
  * **Priority FIFO Queue:** New uploads immediately interrupt the idle display and play in strict First-In, First-Out order so concurrent uploads never overwrite each other.
  * **Ambient Highlights Loop:** When no new uploads are pending, the display continuously cycles through recent consented visitor photos.
* **Privacy & Consent by Design:**
  * Mandatory opt-in consent checkbox with database timestamp logging.
  * Automatic **EXIF / GPS metadata stripping** and image resizing via PHP's GD library.
  * Automatic photo expiry (default: 30 days) and a self-service **privacy delete token** (`api/delete.php`).
* **Strict Upload Validation:** Enforces file count limits, file size limits, real magic-byte verification (`finfo` + `getimagesize`), and Apache script-execution blocking (`uploads/.htaccess`).

## Tech Stack

* **Backend:** PHP 8+ (PDO, GD, Fileinfo, cURL)
* **Database:** MySQL / MariaDB
* **Frontend:** Vanilla HTML5, CSS3, JavaScript (Fetch API short-polling)
* **Web Server:** Apache (XAMPP)

## Prerequisites

* [XAMPP](https://www.apachefriends.org/) (Apache + MySQL + PHP 8.0 or higher)
* Enable the following extensions in `php.ini` (remove the leading `;` and restart Apache):
  ```ini
  extension=curl
  extension=fileinfo
  extension=gd
  ```
* Recommended PHP upload limits in `php.ini`:
  ```ini
  upload_max_filesize=10M
  post_max_size=30M
  ```

## Setup & Run Instructions

1. **Clone the repository** into your Apache web root (e.g., `C:\xampp\htdocs\`):
   ```bash
   git clone [https://github.com/](https://github.com/)<your-username>/visitor-photo-slideshow.git
   cd visitor-photo-slideshow
   ```

2. **Create the database:**
   * Start **Apache** and **MySQL** in the XAMPP Control Panel.
   * Open `http://localhost/phpmyadmin`, go to **Import** (or **SQL**), and run `database.sql`.

3. **Configure environment variables:**
   * Copy `.env.example` to `.env`:
     ```bash
     cp .env.example .env
     ```
   * Edit `.env` with your local MySQL credentials and set a random secret string for `HASH_SALT`.

4. **Open the application** in two browser windows side by side:
   * **Visitor Upload Kiosk:** `http://localhost/visitor-photo-slideshow/index.php`
   * **Smart TV Slideshow Display:** `http://localhost/visitor-photo-slideshow/display.php`

## Running Tests

### Automated API Tests
With Apache and MySQL running, execute the CLI test suite:

```powershell
# If php is in your system PATH:
php tests/api_test.php

# Or on Windows XAMPP directly:
& "C:\xampp\php\php.exe" tests/api_test.php
```

### Manual Edge-Case Tests
See [`tests/MANUAL_TEST_PLAN.md`](tests/MANUAL_TEST_PLAN.md) for the full edge-case test plan and verification results.

## Project Structure

```text
visitor-photo-slideshow/
├── .env.example              # Environment configuration template
├── .gitignore                # Excludes .env and uploaded visitor images
├── database.sql              # MySQL schema (visitors, photos, slideshow_queue)
├── README.md                 # Project overview and setup guide
├── ASSUMPTIONS.md            # Documented requirement gaps and design choices
├── ARCHITECTURE.md           # Tech stack rationale, data model, and diagrams
├── AI_LOG.md                 # AI prompts, mistakes caught, and fixes applied
├── config/
│   ├── env.php               # Lightweight .env file loader
│   └── db.php                # PDO MySQL connection singleton
├── api/
│   ├── upload.php            # Validation, EXIF stripping, hashing, FIFO queueing
│   ├── queue.php             # Priority FIFO & ambient loop JSON feed
│   └── delete.php            # Token-based privacy deletion endpoint
├── uploads/
│   ├── .htaccess             # Disables script execution & directory listing
│   └── .gitkeep
├── index.php                 # Visitor upload form
├── display.php               # Full-screen Smart TV slideshow display
└── tests/
    ├── api_test.php          # Automated cURL test suite
    └── MANUAL_TEST_PLAN.md   # Manual edge-case test plan & results
```

## Live Deployment

* **Status:** Local XAMPP deployment (ready for live demo).