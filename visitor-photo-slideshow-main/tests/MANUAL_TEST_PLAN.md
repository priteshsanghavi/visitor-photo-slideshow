# Manual & Automated Test Plan

## Test Environment
* **OS:** Windows 11
* **Server Stack:** XAMPP (Apache + MySQL + PHP 8.x with `gd`, `fileinfo`, `curl` enabled)
* **Browser:** Google Chrome (tested with `index.php` and `display.php` open side-by-side)
* **Configuration (`.env`):** `SLIDE_DURATION_MS=5000`, `MAX_FILE_SIZE_MB=5`, `MAX_FILES_PER_UPLOAD=5`, `MAX_SLIDES_PER_BATCH=10`

---

## 1. Automated Test Suite (`tests/api_test.php`)

Run command:
```powershell
& "C:\xampp\php\php.exe" tests/api_test.php
```

| Test Case | Endpoint | Assertion | Status |
| :--- | :--- | :--- | :--- |
| Reject missing consent | `POST api/upload.php` | Returns HTTP `400` when `consent` checkbox value is omitted | PASS |
| Reject spoofed image extension | `POST api/upload.php` | Returns HTTP `415` when a text file renamed to `.jpg` is uploaded | PASS |
| First-time valid visitor upload | `POST api/upload.php` | Returns HTTP `200` with `is_returning: false` and a 32-char `delete_token` | PASS |
| Returning visitor detection | `POST api/upload.php` | Second upload with same identifier returns HTTP `200` with `is_returning: true` | PASS |

---

## 2. Manual Edge-Case Test Plan

| ID | Scenario | Steps | Expected Result | Actual Result | Status |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **TC-01** | **First-time visitor upload & immediate playback** | 1. Open `display.php` and `index.php` side-by-side.<br>2. Enter name, email/phone, select 1 valid JPG, check consent, submit. | Green success message with delete token appears on `index.php`; within 2s, `display.php` shows the photo with a green *"Just Uploaded"* banner for 5 seconds. | Uploaded photo saved to `uploads/` as randomized `.jpg` and displayed live on `display.php`. | PASS |
| **TC-02** | **Returning visitor shows new + previous photos** | 1. Upload 1 new photo using the exact same email/phone from TC-01. | `index.php` responds *"Welcome back..."*; `display.php` shows *"Welcome back! (Visit #2)"* and plays both the new photo and the earlier visit's photo in sequence. | Both photos played in sequence with Visit #2 badge. | PASS |
| **TC-03** | **Same name, different visitor (no collision)** | 1. Upload as *"Jay"* with `jay1@test.com`.<br>2. Upload as *"Jay"* with `jay2@test.com`. | System treats the second upload as a brand-new visitor (`is_returning: false`) and does **not** display `jay1`'s photos. | Treated as separate visitor; zero cross-visitor photo leakage. | PASS |
| **TC-04** | **Consent enforcement (UI + API)** | 1. Attempt submitting `index.php` without checking the consent box.<br>2. Send POST request without `consent=1` via cURL. | Browser blocks form submit; backend rejects request with HTTP `400`. | Blocked on frontend and rejected with HTTP `400` by backend. | PASS |
| **TC-05** | **File size limit (>5 MB)** | 1. Select an image larger than 5 MB and submit. | Upload rejected with HTTP `413` error message; no file saved to `uploads/`. | Rejected cleanly with size-limit message; no orphan file created. | PASS |
| **TC-06** | **File count limit (>5 photos)** | 1. Select 6 valid images in one submission. | Upload rejected with HTTP `400` (*"Maximum 5 photos allowed per upload."*). | Rejected cleanly; database unchanged. | PASS |
| **TC-07** | **Fake image / security validation** | 1. Rename `test.txt` to `malicious.jpg` and upload. | Rejected with HTTP `415` via `finfo` magic-byte check; nothing written to `uploads/`. | Rejected with HTTP `415`; `uploads/` remained clean. | PASS |
| **TC-08** | **Concurrent simultaneous uploads (FIFO)** | 1. Open `index.php` in two windows (Visitor A & Visitor B).<br>2. Submit both within the same second while watching `display.php`. | Visitor A's full slideshow plays uninterrupted first; immediately after it ends, Visitor B's slideshow plays automatically. | Both rows queued atomically in `slideshow_queue` and played back-to-back in FIFO order. | PASS |
| **TC-09** | **Ambient loop & priority interrupt** | 1. Let `display.php` run idle with existing photos.<br>2. Upload a new photo mid-loop. | Display loops recent highlights (blue badge), then interrupts within 2s to play the new upload (green badge), then resumes ambient loop. | Ambient loop interrupted cleanly on new upload and resumed afterward. | PASS |
| **TC-10** | **Privacy EXIF stripping & deletion** | 1. Inspect saved `.jpg` in `uploads/` (Windows Properties -> Details) for camera/GPS metadata.<br>2. Send `POST api/delete.php` with the returned `delete_token`. | Saved JPEG has no GPS/EXIF camera tags; calling `api/delete.php` deletes both DB rows and disk files. | EXIF fields empty after GD re-encode; files and DB rows deleted cleanly via token. | PASS |