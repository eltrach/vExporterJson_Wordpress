(function(){
  const $ = (sel, ctx = document) => ctx.querySelector(sel);
  const $$ = (sel, ctx = document) => Array.from(ctx.querySelectorAll(sel));

  function serializeForm(form){
    const fd = new FormData(form);
    const export_type = (fd.get('export_type') || 'posts');
    const post_types = fd.getAll('post_types[]');
    const post_status = fd.getAll('post_status[]');
    const payload = {
      export_type,
      post_types,
      post_status: post_status.length ? post_status : ['publish'],
      include_meta: !!fd.get('include_meta'),
      include_acf: !!fd.get('include_acf'),
      include_content: !!fd.get('include_content'),
      include_excerpt: !!fd.get('include_excerpt'),
      include_featured: !!fd.get('include_featured'),
      per_page: parseInt(fd.get('per_page') || '100', 10)
    };
    return payload;
  }

  async function postJson(path, body){
    const res = await fetch(epjAdmin.restUrl + path, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-WP-Nonce': epjAdmin.nonce
      },
      body: JSON.stringify(body || {})
    });
    if (!res.ok) {
      const err = new Error('Request failed: ' + res.status);
      err.status = res.status;
      err.retryAfter = parseInt(res.headers.get('Retry-After') || '0', 10) * 1000 || 0;
      throw err;
    }
    return res.json();
  }

  async function getJson(path, params){
    const url = new URL(epjAdmin.restUrl + path);
    if (params) Object.entries(params).forEach(([k,v]) => url.searchParams.set(k, v));
    const res = await fetch(url, { headers: { 'X-WP-Nonce': epjAdmin.nonce } });
    if (!res.ok) throw new Error('Request failed: ' + res.status);
    return res.json();
  }

  function setBusy(form, busy){
    $('.epj-btn-start', form).disabled = busy;
    $('.epj-btn-cancel', form).disabled = !busy;
  }

  function updateProgressUI(container, info){
    const bar = $('.epj-progress-fill', container);
    const counts = $('.epj-counts', container);
    const statusText = $('.epj-status-text', container);
    const res = $('.epj-result', container);
    const pct = Math.max(0, Math.min(100, info.percent || (info.total ? Math.floor((info.processed/info.total)*100) : 0)));
    bar.style.width = pct + '%';
    counts.textContent = `${info.processed || 0} / ${info.total || '?'} (${pct}%)`;
    statusText.textContent = info.status === 'done' ? 'Ready to download' : 'Exporting…';
    if (info.status === 'done' && info.file_url) {
      res.classList.remove('hidden');
      $('.epj-download', container).href = info.file_url;
      $('.epj-view-link', container).href = info.file_url;
    }
  }

  function init(){
    const form = document.getElementById('epj-form');
    if (!form) return;
    const progress = document.getElementById('epj-progress');
    let jobId = null;
    let cancelled = false;
    let backoffMs = 1500; // conservative to avoid 429s

    // Toggle post-only rows when export type changes
    function applyTypeVisibility(){
      const type = (new FormData(form).get('export_type') || 'posts');
      const postOnly = $$('.epj-post-only', form);
      postOnly.forEach(el => {
        if (type === 'users') el.classList.add('hidden'); else el.classList.remove('hidden');
      });
    }
    form.addEventListener('change', (e) => {
      if (e.target && e.target.name === 'export_type') applyTypeVisibility();
    });
    applyTypeVisibility();

    async function loop(){
      if (!jobId || cancelled) return;
      try {
        const info = await postJson('export/process', { job_id: jobId, max_runtime: 5 });
        updateProgressUI(progress, info);
        if (info.status !== 'done') {
          setTimeout(loop, backoffMs);
        } else {
          setBusy(form, false);
        }
      } catch (e) {
        if (e.status === 429) {
          // Throttled by host; exponential backoff, honor Retry-After
          const retry = e.retryAfter && e.retryAfter > 0 ? e.retryAfter : Math.min(backoffMs * 2, 30000);
          backoffMs = retry;
          $('.epj-status-text', progress).textContent = 'Throttled, retrying in ' + Math.round(retry/1000) + 's…';
          setTimeout(loop, backoffMs);
          return;
        }
        setBusy(form, false);
        $('.epj-status-text', progress).textContent = 'Error: ' + e.message;
      }
    }

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      cancelled = false;
      const payload = serializeForm(form);
      if (payload.export_type === 'posts' && !payload.post_types.length) {
        alert('Please select at least one post type.');
        return;
      }
      setBusy(form, true);
      progress.classList.remove('hidden');
      $('.epj-result', progress).classList.add('hidden');
      backoffMs = 1500;
      updateProgressUI(progress, { processed: 0, total: 0, percent: 0, status: 'running' });
      try {
        const start = await postJson('export/start', payload);
        jobId = start.job_id;
        updateProgressUI(progress, start);
        setTimeout(loop, backoffMs);
      } catch (e2) {
        setBusy(form, false);
        $('.epj-status-text', progress).textContent = 'Error: ' + e2.message;
      }
    });

    $('.epj-btn-cancel', form).addEventListener('click', async () => {
      if (!jobId) return;
      cancelled = true;
      setBusy(form, false);
      try { await postJson('export/cancel', { job_id: jobId }); } catch(e){}
      jobId = null;
      $('.epj-status-text', progress).textContent = 'Cancelled';
    });
  }

  document.addEventListener('DOMContentLoaded', init);
})();
