<?php require_once __DIR__ . '/config/env.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Visitor Photo Upload</title>
  <style>
    body { font-family: system-ui, sans-serif; background: #0f172a; color: #f8fafc; display: flex; justify-content: center; padding: 2rem 1rem; margin: 0; }
    .card { background: #1e293b; padding: 2rem; border-radius: 12px; width: 100%; max-width: 460px; box-shadow: 0 10px 25px rgba(0,0,0,0.4); }
    h1 { margin-top: 0; font-size: 1.5rem; }
    label { display: block; margin-top: 1rem; font-weight: 600; font-size: 0.9rem; }
    input[type="text"], input[type="file"] { width: 100%; padding: 0.7rem; margin-top: 0.4rem; border-radius: 8px; border: 1px solid #334155; background: #0f172a; color: #fff; box-sizing: border-box; }
    .consent { display: flex; gap: 0.6rem; align-items: flex-start; margin-top: 1.2rem; font-size: 0.85rem; color: #cbd5e1; }
    button { width: 100%; margin-top: 1.5rem; padding: 0.85rem; border: none; border-radius: 8px; background: #3b82f6; color: #fff; font-size: 1rem; font-weight: 600; cursor: pointer; }
    button:disabled { opacity: 0.6; cursor: not-allowed; }
    #status { margin-top: 1rem; padding: 0.8rem; border-radius: 8px; display: none; font-size: 0.9rem; }
    .ok { background: #064e3b; color: #a7f3d0; }
    .err { background: #7f1d1d; color: #fecaca; }
    .note { font-size: 0.8rem; color: #94a3b8; margin-top: 0.3rem; }
  </style>
</head>
<body>
  <div class="card">
    <h1>Welcome! Share Your Photos</h1>
    <form id="uploadForm">
      <label for="name">Your Name</label>
      <input type="text" id="name" name="name" required maxlength="100" placeholder="e.g. Aarav Patel">

      <label for="identifier">Email or Phone Number</label>
      <input type="text" id="identifier" name="identifier" required placeholder="Used only to recognize returning visits">
      <div class="note">Stored as a one-way cryptographic hash. Never shown on screen.</div>

      <label for="photos">Select Photos (Max <?= (int)env('MAX_FILES_PER_UPLOAD', 5) ?>, up to <?= (int)env('MAX_FILE_SIZE_MB', 5) ?>MB each)</label>
      <input type="file" id="photos" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple required>

      <label class="consent">
        <input type="checkbox" id="consent" name="consent" value="1" required>
        <span>I consent to my name and uploaded photos being displayed publicly on the lobby screen. GPS metadata is automatically removed, and photos expire in <?= (int)env('PHOTO_RETENTION_DAYS', 30) ?> days.</span>
      </label>

      <button type="submit" id="submitBtn">Upload to Slideshow</button>
    </form>
    <div id="status"></div>
  </div>

  <script>
    const form = document.getElementById('uploadForm');
    const statusBox = document.getElementById('status');
    const btn = document.getElementById('submitBtn');

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      btn.disabled = true;
      btn.textContent = 'Uploading...';
      statusBox.style.display = 'none';

      try {
        const res = await fetch('api/upload.php', { method: 'POST', body: new FormData(form) });
        const data = await res.json();

        statusBox.style.display = 'block';
        if (res.ok && data.success) {
          statusBox.className = 'ok';
          statusBox.innerHTML = `${data.message}<br><small>Privacy delete code: <strong>${data.delete_token}</strong></small>`;
          form.reset();
        } else {
          statusBox.className = 'err';
          statusBox.textContent = data.error || 'Upload failed.';
        }
      } catch {
        statusBox.style.display = 'block';
        statusBox.className = 'err';
        statusBox.textContent = 'Network error. Please try again.';
      } finally {
        btn.disabled = false;
        btn.textContent = 'Upload to Slideshow';
      }
    });
  </script>
</body>
</html> 