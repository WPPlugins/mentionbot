/* Mentionbot admin card: AI answers and AI-sent visitors for this site, read from the Mentionbot service. */
(function () {
  var cfg = window.mentionbotCard || {};
  var site = cfg.site, base = cfg.api;
  var el = document.getElementById("mentionbot-card");
  if (!site || !base || !el) return;
  function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]; }); }
  function ago(ts) { var s = Math.max(0, (Date.now() - Date.parse(ts)) / 1000);
    return s < 60 ? "just now" : s < 3600 ? Math.round(s / 60) + " min ago" : s < 86400 ? Math.round(s / 3600) + " hr ago" : Math.round(s / 86400) + " d ago"; }
  var css = '.mb{font:14px/1.45 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;color:#1A1A1A;max-width:640px;border:1px solid #DCDCDE;border-radius:10px;background:#fff;padding:18px 20px;box-sizing:border-box}' +
    '.mb h3{margin:0 0 12px;font-size:15px;display:flex;align-items:center;gap:8px}.at{display:inline-grid;place-items:center;width:26px;height:26px;border-radius:50%;background:#11663F;color:#fff;font-weight:700;flex:0 0 26px;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}' +
    '.mb .big{display:flex;gap:28px;margin:4px 0 14px}.mb .big b{display:block;font-size:30px;line-height:1.1}.mb .big span{color:#56565E;font-size:13px}' +
    '.mb h4{margin:14px 0 6px;font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:#56565E}.mb ul{list-style:none;margin:0;padding:0}' +
    '.mb li{display:flex;gap:10px;align-items:center;padding:5px 0;border-top:1px solid #F0F0F1}.mb li .g{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.mb .t{color:#56565E;font-size:12px}' +
    '.p{position:relative;width:9px;height:9px;border-radius:50%;background:#11663F;flex:0 0 9px}.p.on:after{content:"";position:absolute;inset:-4px;border-radius:50%;border:2px solid #11663F;animation:mbp 1.8s ease-out infinite}' +
    '@keyframes mbp{from{transform:scale(.6);opacity:1}to{transform:scale(1.6);opacity:0}}@media (prefers-reduced-motion:reduce){.p.on:after{animation:none}}' +
    '.mb .none{color:#56565E;margin:6px 0}.mb .foot{margin-top:12px;color:#56565E;font-size:12px}.mb .foot a{color:#11663F;font-weight:600;text-decoration:none}' +
    '.x{margin-left:auto;border:0;background:none;font-size:20px;line-height:1;cursor:pointer;color:#56565E;padding:4px}' +
    '.bd{position:fixed;right:16px;bottom:16px;z-index:2147483000;display:flex;align-items:center;gap:8px;background:#fff;border:1px solid #E7E7EC;border-radius:999px;' +
    'padding:4px 12px 4px 4px;cursor:pointer;box-shadow:0 4px 18px rgba(11,31,74,.14);font:600 13px -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;color:#0B0B0C}' +
    '.bd:hover{box-shadow:0 6px 24px rgba(11,31,74,.22)}.bd:focus-visible{outline:3px solid #11663F;outline-offset:2px}.bd .n{color:#11663F}' +
    '.pop{position:fixed;right:16px;bottom:62px;z-index:2147483001;width:min(380px,calc(100vw - 32px))}.pop .mb{box-shadow:0 10px 40px rgba(11,31,74,.16);border-radius:16px}.pop ul{max-height:180px;overflow:auto}.left .bd,.left .pop{right:auto;left:16px}';
  function card(m, p, closable) {
    var pings = (p && p.pings) || [], h = '<div class="mb"><h3><span class="at" aria-hidden="true">@</span>Mentionbot <span style="font-weight:400;color:#56565E">last ' + m.days + ' days</span>' +
      (closable ? '<button class="x" aria-label="Close">&times;</button>' : '') + '</h3>' +
      '<div class="big"><div><b>' + m.answers + '</b><span>used in AI answers</span></div><div><b>' + m.sent + '</b><span>visitors sent by AI</span></div></div>';
    h += '<h4>Latest mentions</h4>';
    if (pings.length) {
      h += '<ul>' + pings.slice(0, 8).map(function (x) {
        var fresh = Date.now() - Date.parse(x.ts) < 600000;
        var what = x.kind === "ai_user" ? esc(x.agent) + " used this page in an answer" : esc(x.agent);
        return '<li><span class="p' + (fresh ? " on" : "") + '" aria-hidden="true"></span><span class="g">' + what + ' <span class="t">' + esc(x.path) + '</span></span><span class="t">' + ago(x.ts) + '</span></li>';
      }).join("") + '</ul>';
    } else h += '<p class="none">No AI mentions yet. Each one shows up here the moment it happens.</p>';
    if (m.engines.length) h += '<h4>By assistant</h4><ul>' + m.engines.map(function (e) {
      return '<li><span class="g">' + esc(e.engine) + '</span><span class="t">' + e.answers + ' answers &middot; ' + e.sent + ' visitors</span></li>'; }).join("") + '</ul>';
    if (m.pages.length) h += '<h4>Top pages</h4><ul>' + m.pages.map(function (x) {
      return '<li><span class="g">' + esc(x.path) + '</span><span class="t">' + x.n + '</span></li>'; }).join("") + '</ul>';
    h += '<div class="foot">Counts what AI assistants say they are and where visitors say they came from. Refreshes every minute.</div></div>';
    return h;
  }
  if (!document.getElementById("mb-css")) { var st = document.createElement("style"); st.id = "mb-css"; st.textContent = css; document.head.appendChild(st); }
  function get(u, d) { return fetch(u, { credentials: "omit" }).then(function (r) { return r.ok ? r.json() : d; }).catch(function () { return d; }); }
  function load() {
    var s = encodeURIComponent(site);
    Promise.all([get(base + "/api/mentions?site=" + s + "&days=7", null),
      get(base + "/api/pings?site=" + s + "&hours=168", { pings: [] })]).then(function (a) {
      if (!a[0]) { el.textContent = "Mentionbot counts could not be loaded right now. Try again in a minute."; return; }
      el.innerHTML = card(a[0], a[1], false);
    });
  }
  load(); setInterval(load, 60000);
})();
