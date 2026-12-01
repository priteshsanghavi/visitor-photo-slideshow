<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Visitor Slideshow Display</title>
  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { background: #000; color: #fff; font-family: system-ui, sans-serif; overflow: hidden; height: 100vh; width: 100vw; }
    #idle { display: flex; flex-direction: column; align-items: center; justify-content: center; height: 100%; text-align: center; background: radial-gradient(circle, #1e293b, #020617); }
    #idle h1 { font-size: 3.5rem; margin-bottom: 1rem; }
    #idle p { font-size: 1.5rem; color: #94a3b8; }
    #stage { display: none; position: relative; width: 100%; height: 100%; }
    #slideImg { width: 100%; height: 100%; object-fit: contain; background: #000; }
    .banner { position: absolute; bottom: 2rem; left: 2rem; background: rgba(15, 23, 42, 0.85); padding: 1rem 1.8rem; border-radius: 12px; backdrop-filter: blur(8px); border-left: 4px solid #38bdf8; }
    .banner.priority { border-left-color: #22c55e; }
    .banner h2 { font-size: 2rem; }
    .badge { display: inline-block; margin-top: 0.3rem; font-size: 1rem; color: #38bdf8; font-weight: 600; }
    .banner.priority .badge { color: #4ade80; }
  </style>
</head>
<body>
  <div id="idle">
    <h1>Welcome Visitors!</h1>
    <p>Upload your photos at the kiosk to see them live on screen.</p>
  </div>

  <div id="stage">
    <img id="slideImg" alt="Visitor Photo">
    <div class="banner" id="banner">
      <h2 id="visitorName"></h2>
      <div class="badge" id="visitBadge"></div>
    </div>
  </div>

  <script>
    const idleEl   = document.getElementById('idle');
    const stageEl  = document.getElementById('stage');
    const imgEl    = document.getElementById('slideImg');
    const nameEl   = document.getElementById('visitorName');
    const badgeEl  = document.getElementById('visitBadge');
    const bannerEl = document.getElementById('banner');

    let currentMode = 'idle'; // 'idle' | 'ambient' | 'priority'
    let slideTimer  = null;

    function clearSlideTimer() {
      if (slideTimer) {
        clearTimeout(slideTimer);
        slideTimer = null;
      }
    }

    async function fetchNext(priorityOnly = false) {
      // Skip polling if tab is hidden or a priority batch is already playing
      if (document.hidden || currentMode === 'priority') return;

      try {
        const url = priorityOnly ? 'api/queue.php?priority_only=1' : 'api/queue.php';
        const res = await fetch(url);
        const data = await res.json();

        if (data.mode === 'priority' && data.photos.length > 0) {
          clearSlideTimer();
          playPriorityBatch(data);
        } else if (!priorityOnly && data.mode === 'ambient' && data.photos.length > 0) {
          clearSlideTimer();
          playAmbientLoop(data);
        } else if (!priorityOnly && data.mode === 'idle') {
          showIdle();
        }
      } catch (err) {
        console.error('Poll failed:', err);
      }
    }

    function showIdle() {
      currentMode = 'idle';
      stageEl.style.display = 'none';
      idleEl.style.display = 'flex';
    }

    function playPriorityBatch(batch) {
      currentMode = 'priority';
      idleEl.style.display = 'none';
      stageEl.style.display = 'block';
      bannerEl.classList.add('priority');
      nameEl.textContent = batch.visitor_name;

      let idx = 0;
      function showNext() {
        if (idx >= batch.photos.length) {
          currentMode = 'idle';
          fetchNext(false); // Immediately check next FIFO visitor or resume ambient loop
          return;
        }
        imgEl.src = batch.photos[idx].file_path;
        badgeEl.textContent = batch.is_returning
          ? `Welcome back! (Visit #${batch.visit_count}) • Photo ${idx + 1} of ${batch.photos.length}`
          : `Just Uploaded • Photo ${idx + 1} of ${batch.photos.length}`;
        idx++;
        slideTimer = setTimeout(showNext, batch.duration_ms);
      }
      showNext();
    }

    function playAmbientLoop(data) {
      currentMode = 'ambient';
      idleEl.style.display = 'none';
      stageEl.style.display = 'block';
      bannerEl.classList.remove('priority');

      let idx = 0;
      function showNext() {
        if (currentMode !== 'ambient') return;
        if (idx >= data.photos.length) {
          // Refresh ambient list from DB so newly added or deleted photos stay in sync
          currentMode = 'idle';
          fetchNext(false);
          return;
        }
        const photo = data.photos[idx];
        imgEl.src = photo.file_path;
        nameEl.textContent = photo.visitor_name;
        badgeEl.textContent = `Recent Visitor Highlights • ${idx + 1} of ${data.photos.length}`;
        idx++;
        slideTimer = setTimeout(showNext, data.duration_ms);
      }
      showNext();
    }

    // Background check every 2 seconds:
    // - If idle, check for priority OR ambient photos
    // - If playing ambient, check only for a priority interrupt
    setInterval(() => {
      if (currentMode === 'idle') fetchNext(false);
      else if (currentMode === 'ambient') fetchNext(true);
    }, 2000);

    document.addEventListener('visibilitychange', () => {
      if (!document.hidden && currentMode !== 'priority') {
        fetchNext(currentMode === 'ambient');
      }
    });

    // Initial load
    fetchNext(false);
  </script>
</body>
</html>