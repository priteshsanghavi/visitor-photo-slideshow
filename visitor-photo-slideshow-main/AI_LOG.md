# AI Collaboration & Debugging Log

This log records the key prompts used to design, build, test, and debug the Visitor Photo Slideshow application, including specific cases where AI-generated designs or code were flawed and how they were caught and fixed.

---

## Interaction 1: Requirement Breakdown & Architecture Planning
* **Prompt:** Shared the full Assignment 1 specification and asked how to design the application to cover returning visitor identification, privacy/consent, file validation, concurrent uploads, and all mandatory repository files.
* **AI Output:** Proposed a Node.js + Express + Socket.IO + SQLite architecture with hashed visitor identifiers, EXIF stripping, a FIFO queue, and a 7-commit roadmap.
* **Evaluation & Action:** The core design decisions (salted hash for returning visitors, EXIF stripping, FIFO concurrency) were strong, but I wanted the implementation in my primary stack (**PHP + MySQL on XAMPP**) rather than Node.js so it runs cleanly without external npm build tooling.

---

## Interaction 2: Pivoting the Full Implementation to PHP + MySQL
* **Prompt:** *"UPON PROJECT AS IT IS MAKE IN PHP?"*
* **AI Output:** Translated the full architecture to PHP 8 + MySQL (PDO), replacing Socket.IO with AJAX short-polling against a MySQL `slideshow_queue` table, replacing `sharp` with PHP's GD library for EXIF stripping, adding `finfo` magic-byte checks, `uploads/.htaccess`, and a CLI cURL test script (`tests/api_test.php`).
* **Evaluation & Action:** Reviewed the database schema and transaction logic (`FOR UPDATE` locking) to confirm concurrent uploads would queue safely in FIFO order, then created the files locally in `C:\xampp\htdocs\visitor-photo-slideshow\`.

---

## Interaction 3 (AI Mistake #1): Missing XAMPP/PHP Environment & PHP 8.5 Assumptions
* **Prompt:** Ran the AI's suggested test command (`php tests/api_test.php`) and opened the test script in the browser; reported the two errors back to the AI:
  1. PowerShell: `php : The term 'php' is not recognized...`
  2. Browser: `Fatal error: Uncaught Error: Call to undefined function imagecreatetruecolor()`
* **What the AI Got Wrong:**
  * The AI assumed `php` was already configured in Windows `PATH` and that XAMPP ships with `extension=gd` enabled by default (it is commented out in fresh XAMPP installs).
  * The AI also generated `curl_close()` and `imagedestroy()` calls in `api/upload.php` and `tests/api_test.php`, which are deprecated in PHP 8.5 (flagged with strikethrough diagnostics in VS Code).
* **How I Noticed:** Saw the PowerShell `CommandNotFoundException`, the PHP fatal error on `imagecreatetruecolor()` when running tests, and VS Code's PHP 8.5 deprecation warnings in the editor.
* **How I Fixed It:**
  * Uncommented `extension=gd`, `extension=fileinfo`, and `extension=curl` in `C:\xampp\php\php.ini` and restarted Apache.
  * Executed CLI tests via `& "C:\xampp\php\php.exe" tests/api_test.php`.
  * Documented the exact `php.ini` prerequisites and XAMPP CLI command in `README.md` so evaluators can reproduce the setup without hitting the same error.

---

## Interaction 4 (AI Mistake #2): Background Browser Tab Consuming Queue Before Viewing
* **Prompt:** Uploaded photos successfully on `index.php` (confirmed 5 `.jpg` files appeared inside `uploads/` and the green confirmation banner displayed), then switched to `display.php`—only to see the static *"Welcome Visitors!"* screen with no photos playing. Shared screenshots of VS Code, `index.php`, and `display.php`.
* **What the AI Got Wrong:** The AI's `display.php` polled `api/queue.php` unconditionally every 2 seconds even when the tab was inactive in the background. When testing both `index.php` and `display.php` in the same browser window, `display.php` popped the queue row, marked it `'played'`, and finished the 5-second slideshow invisibly before I switched tabs.
* **How I Noticed:** Verified the files existed in `uploads/` and the API returned `success: true`, proving upload succeeded while playback had already been consumed or missed.
* **How I Fixed It:** Updated `display.php` to skip polling while `document.hidden === true` and added a `visibilitychange` event listener so queued slides start playing the instant the display tab becomes visible.

---

## Interaction 5 (AI Mistake #3): Static Idle Screen After Single-Shot Playback
* **Prompt:** Asked whether uploaded photos only play once, then pointed out that a real lobby Smart TV slideshow should keep playing photos rather than sitting blank/static after 5 seconds.
* **What the AI Got Wrong:** The AI's first implementation treated the display as strictly single-shot—after playing an upload for 5 seconds, it permanently returned to a static *"Welcome Visitors!"* screen until the next upload arrived. That created a poor lobby TV experience.
* **How I Noticed:** During live browser testing, the display reverted to an empty welcome screen seconds after an upload completed, even though multiple valid visitor photos were already stored in MySQL.
* **How I Fixed It:** Redesigned `api/queue.php` and `display.php` into a **two-tier playback system**:
  1. **Ambient Highlights Mode:** Continuously loops up to 15 recent unexpired visitor photos when no new uploads are pending.
  2. **Priority FIFO Mode:** Polls `?priority_only=1` every 2 seconds during ambient playback; when a new upload arrives, it clears the ambient timer and immediately plays the new/returning visitor's priority slideshow before resuming ambient highlights.

---

## Interaction 6: Security Review & Documentation Finalization
* **Prompt:** Audited the project for missing submission artifacts, `.gitignore` safety, and potential security issues before committing to GitHub.
* **AI Output:** Flagged that `index.php` inserted `data.message` (containing the user-entered visitor name) via `statusBox.innerHTML` (a minor self-XSS risk), recommended `.gitignore` rules to block `.env` and test `.jpg` uploads from leaking into Git history, and helped structure staged Git commits and documentation files.
* **Evaluation & Action:** Verified `.gitignore` excludes `.env` and `uploads/*.jpg` prior to making staged commits, and documented all assumptions, architecture diagrams, and test results.