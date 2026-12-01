<?php
require __DIR__ . '/lib/ratelimit.php';
// Bloqueio estrito para a página do painel
check_rate_limit(5, 60, 3600);
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Autodiscover ETH1 - Status das APIs</title>
  <style>
    :root {
      --bg: #0f172a; --bg-card: #1e293b; --bg-code: #0b1220; --border: #334155;
      --text: #e2e8f0; --muted: #94a3b8; --accent: #38bdf8; --accent-2: #22d3ee;
      --green: #4ade80; --amber: #fbbf24; --red: #f87171; --radius: 14px;
    }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
      background: var(--bg); color: var(--text); line-height: 1.6;
      min-height: 100vh; display: flex; flex-direction: column; }
    main { flex: 1; max-width: 1180px; width: 100%; margin: 0 auto; padding: 2rem 1.5rem 2rem; }
    .section-title { font-size: 1.15rem; font-weight: 650; display: flex; align-items: center;
      gap: 0.6rem; margin-bottom: 1.25rem; }
    .section-title .icon { width: 30px; height: 30px; display: grid; place-items: center;
      background: rgba(56, 189, 248, 0.12); border-radius: 8px; font-size: 1rem; }
    .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 1rem; }
    .card { background: var(--bg-card); border: 1px solid var(--border);
      border-radius: var(--radius); padding: 1.25rem; position: relative; overflow: hidden;
      transition: border-color 0.2s, transform 0.15s; }
    .card:hover { transform: translateY(-2px); }
    .card::before { content: ""; position: absolute; top: 0; left: 0; right: 0;
      height: 3px; background: var(--border); }
    .card.online::before  { background: linear-gradient(90deg, var(--green), transparent); }
    .card.offline::before { background: linear-gradient(90deg, var(--red), transparent); }
    .card.auth::before    { background: linear-gradient(90deg, var(--amber), transparent); }
    .card-head { display: flex; align-items: center; gap: 0.6rem; margin-bottom: 1rem; }
    .card-head h3 { font-size: 1.05rem; font-weight: 650; flex: 1; }
    .dot { width: 10px; height: 10px; border-radius: 50%; background: var(--muted); flex-shrink: 0; }
    .online  .dot { background: var(--green);  box-shadow: 0 0 10px var(--green);  animation: pulse 2s infinite; }
    .auth    .dot { background: var(--amber);  box-shadow: 0 0 10px var(--amber); }
    .offline .dot { background: var(--red);    box-shadow: 0 0 10px var(--red); }
    @keyframes pulse { 0%, 100% { opacity: 1; } 50% { opacity: 0.4; } }
    .pill { font-size: 0.72rem; font-weight: 700; text-transform: uppercase;
      letter-spacing: 0.06em; padding: 0.22rem 0.6rem; border-radius: 999px; border: 1px solid var(--border); }
    .pill.online  { color: var(--green); border-color: rgba(74, 222, 128, 0.4);  background: rgba(74, 222, 128, 0.1); }
    .pill.offline { color: var(--red);   border-color: rgba(248, 113, 113, 0.4); background: rgba(248, 113, 113, 0.1); }
    .pill.auth    { color: var(--amber); border-color: rgba(251, 191, 36, 0.4);  background: rgba(251, 191, 36, 0.1); }
    .rows { display: flex; flex-direction: column; gap: 0.4rem; font-size: 0.88rem; }
    .row { display: flex; justify-content: space-between; align-items: baseline;
      gap: 0.75rem; padding: 0.35rem 0; border-bottom: 1px dashed rgba(51, 65, 85, 0.6); }
    .row:last-child { border-bottom: none; }
    .row .k { color: var(--muted); }
    .row .v { font-family: "SF Mono", Consolas, monospace; font-size: 0.82rem; }
    .row .v.ok   { color: var(--green); }
    .row .v.warn { color: var(--amber); }
    .row .v.bad  { color: var(--red); }
    .row .v.url { max-width: 60%; text-overflow: ellipsis; overflow: hidden;
      white-space: nowrap; color: var(--accent-2); }
    .message { margin-top: 0.75rem; padding: 0.6rem 0.75rem; border-radius: 8px;
      font-size: 0.82rem; background: rgba(15, 23, 42, 0.6); color: var(--muted);
      border-left: 3px solid var(--border); word-break: break-word; }
    .card.online  .message { border-left-color: var(--green); color: #c7f5d9; }
    .card.auth    .message { border-left-color: var(--amber); color: #fde68a; }
    .card.offline .message { border-left-color: var(--red);   color: #fecaca; }
    .skeleton { background: linear-gradient(90deg, #1e293b 25%, #263449 50%, #1e293b 75%);
      background-size: 200% 100%; animation: shimmer 1.4s infinite; border-radius: 8px;
      height: 1rem; margin: 0.4rem 0; }
    @keyframes shimmer { to { background-position: -200% 0; } }
    .error-box { grid-column: 1 / -1; background: rgba(248, 113, 113, 0.1);
      border: 1px solid rgba(248, 113, 113, 0.4); border-radius: var(--radius);
      padding: 1.5rem; color: #fecaca; font-size: 0.92rem; }
    footer { border-top: 1px solid var(--border); padding: 1rem 1.5rem;
      color: var(--muted); font-size: 0.82rem; display: flex; flex-wrap: wrap;
      align-items: center; justify-content: center; gap: 0.75rem; }
    footer code { color: var(--accent-2); background: var(--bg-code);
      padding: 0.1rem 0.35rem; border-radius: 4px; font-family: "SF Mono", Consolas, monospace; font-size: 0.85em; }
    footer .sep { opacity: 0.4; }

    /* Botões do rodapé (Atualizar e Diagnóstico) — visual idêntico */
    .btn {
      display: inline-flex; align-items: center; gap: 0.4rem;
      background: rgba(56, 189, 248, 0.12); border: 1px solid rgba(56, 189, 248, 0.35);
      color: var(--accent); padding: 0.4rem 0.85rem; border-radius: 8px;
      font-size: 0.82rem; font-weight: 500; cursor: pointer; font-family: inherit;
      text-decoration: none; line-height: 1.4;
      transition: background 0.15s, transform 0.1s;
    }
    .btn:hover { background: rgba(56, 189, 248, 0.2); }
    .btn:active { transform: scale(0.97); }
    .btn:disabled { opacity: 0.5; cursor: not-allowed; }
    .btn .spin { display: inline-block; animation: spin 1s linear infinite; }
    @keyframes spin { to { transform: rotate(360deg); } }

    @media (max-width: 640px) {
      main { padding: 1.25rem 1rem 1.25rem; }
      footer { font-size: 0.78rem; gap: 0.5rem; }
    }
  </style>
</head>
<body>
<main>
  <h2 class="section-title"><span class="icon">&#128421;</span> Status das APIs</h2>
  <section class="grid" id="grid">
    <div class="card"><div class="skeleton" style="width:60%"></div><div class="skeleton" style="width:40%"></div><div class="skeleton" style="width:80%"></div></div>
    <div class="card"><div class="skeleton" style="width:60%"></div><div class="skeleton" style="width:40%"></div><div class="skeleton" style="width:80%"></div></div>
    <div class="card"><div class="skeleton" style="width:60%"></div><div class="skeleton" style="width:40%"></div><div class="skeleton" style="width:80%"></div></div>
  </section>
</main>
<footer>
  <span>Autodiscover ETH1</span>
  <span class="sep">&middot;</span>
  <span id="footer-status">carregando...</span>
  <span class="sep">&middot;</span>
  <span>Proxima em <code id="stat-countdown">30</code>s</span>
  <button class="btn" id="refresh-btn" onclick="refresh(true)">
    <span id="refresh-icon">&#8635;</span> Atualizar
  </button>
  <a class="btn" href="diagnostico.php">
    <span>&#128300;</span> Diagnostico
  </a>
</footer>
<script>
(function () {
  const REFRESH_SECONDS = 60;
  let countdown = REFRESH_SECONDS;
  let countdownTimer = null;
  let loading = false;

  const elGrid      = document.getElementById('grid');
  const elFooter    = document.getElementById('footer-status');
  const elCountdown = document.getElementById('stat-countdown');
  const elBtn       = document.getElementById('refresh-btn');
  const elIcon      = document.getElementById('refresh-icon');

  function escapeHtml(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
    });
  }

  function latencyClass(ms) {
    if (ms < 300)  return 'ok';
    if (ms < 1000) return 'warn';
    return 'bad';
  }

  function cardHtml(p) {
    const cls = p.state;
    const pillLabel = { online: 'Online', offline: 'Offline', auth: 'Auth' }[cls] || cls;
    return '' +
      '<div class="card ' + cls + '">' +
        '<div class="card-head">' +
          '<span class="dot"></span>' +
          '<h3>' + escapeHtml(p.name) + '</h3>' +
          '<span class="pill ' + cls + '">' + pillLabel + '</span>' +
        '</div>' +
        '<div class="rows">' +
          '<div class="row"><span class="k">Endpoint</span><span class="v url" title="' + escapeHtml(p.url) + '">' + escapeHtml(p.url) + '</span></div>' +
          '<div class="row"><span class="k">HTTP</span><span class="v ' + (p.http_code === 200 ? 'ok' : 'bad') + '">' + (p.http_code || '-') + '</span></div>' +
          '<div class="row"><span class="k">Latencia</span><span class="v ' + latencyClass(p.latency_ms) + '">' + p.latency_ms + ' ms</span></div>' +
          '<div class="row"><span class="k">Conexao TCP</span><span class="v ' + latencyClass(p.connect_ms) + '">' + p.connect_ms + ' ms</span></div>' +
        '</div>' +
        '<div class="message">' + escapeHtml(p.message || '-') + '</div>' +
      '</div>';
  }

  function renderError(msg) {
    elGrid.innerHTML = '<div class="error-box">Nao foi possivel consultar o endpoint <code>status.php</code>: ' + escapeHtml(msg) + '</div>';
    elFooter.textContent = 'erro na consulta';
  }

  function render(data) {
    const total = data.total || data.panels.length;
    let online = data.online;
    if (typeof online !== 'number') {
      online = data.panels.filter(function (p) { return p.state === 'online'; }).length;
    }

    elFooter.innerHTML = online + '/' + total + ' online &middot; ' + data.elapsed_ms + ' ms &middot; atualizado as ' +
      new Date(data.timestamp).toLocaleTimeString('pt-BR');

    elGrid.innerHTML = data.panels.map(cardHtml).join('');
  }

  async function refresh(manual) {
    if (loading) return;
    loading = true;
    elBtn.disabled = true;
    elIcon.classList.add('spin');

    try {
      const r = await fetch('status.php?t=' + Date.now(), { cache: 'no-store' });
      if (!r.ok) throw new Error('HTTP ' + r.status);
      const data = await r.json();
      render(data);
    } catch (e) {
      renderError(e.message || String(e));
    } finally {
      loading = false;
      elBtn.disabled = false;
      elIcon.classList.remove('spin');
      countdown = REFRESH_SECONDS;
      elCountdown.textContent = countdown;
    }
  }

  function tick() {
    countdown--;
    if (countdown <= 0) {
      countdown = REFRESH_SECONDS;
      refresh(false);
    }
    elCountdown.textContent = countdown;
  }

  refresh(false);
  countdownTimer = setInterval(tick, 1000);

  document.addEventListener('visibilitychange', function () {
    if (document.hidden) {
      clearInterval(countdownTimer);
    } else {
      countdownTimer = setInterval(tick, 1000);
      refresh(false);
    }
  });

  window.refresh = refresh;
})();
</script>
</body>
</html>
