// Mockup only: a dark theme applied to the real page. Tokens first, then a pass that maps the light colours still written
// directly in the screens' CSS to their dark counterparts (what the real change would do with tokens).
window.__dark = function () {
  const st = document.createElement('style');
  st.textContent = `
  .ews-app.wfo-app{--wfo-bg:#0F1220;--wfo-surface:#181C2E;--wfo-ink:#E9EBF5;--wfo-muted:#9AA0BC;--wfo-line:#262B42;
    --wfo-pri:#8B7BFF;--wfo-pri-dark:#7262F0;--wfo-pri-soft:#2A2550;--wfo-shadow:0 8px 24px rgba(0,0,0,.35);
    --wfo-hero:linear-gradient(135deg,#0B1330 0%,#1E1B4B 55%,#3B2C8F 100%)}
  html,body{background:#0F1220 !important}
  input,select,textarea{background:#12162A !important;color:#E9EBF5 !important;border-color:#2C3250 !important;color-scheme:dark}`;
  document.head.appendChild(st);
  const lum = c => { const m = c.match(/rgba?\(([\d.]+),\s*([\d.]+),\s*([\d.]+)(?:,\s*([\d.]+))?/); if (!m) return null; const a = m[4] === undefined ? 1 : +m[4]; return { r: +m[1], g: +m[2], b: +m[3], a, l: (0.2126 * m[1] + 0.7152 * m[2] + 0.0722 * m[3]) / 255, s: (Math.max(m[1], m[2], m[3]) - Math.min(m[1], m[2], m[3])) / 255 }; };
  document.querySelectorAll('.wfo-app *, .wfo-app').forEach(el => {
    const cs = getComputedStyle(el);
    const bg = lum(cs.backgroundColor);
    if (bg && bg.a > 0.05 && !cs.backgroundImage.includes('gradient')) {
      if (bg.l > 0.9 && bg.s < 0.08) el.style.setProperty('background-color', '#181C2E', 'important');        // white / near-white surfaces
      else if (bg.l > 0.8 && bg.s < 0.12) el.style.setProperty('background-color', '#20253A', 'important');   // light grey fills
      else if (bg.l > 0.78 && bg.s < 0.5) el.style.setProperty('background-color', `rgba(${bg.r},${bg.g},${bg.b},.16)`, 'important'); // pastel chips: tinted
    }
    const fg = lum(cs.color);
    if (fg && fg.l < 0.35 && fg.s < 0.35) el.style.setProperty('color', fg.l < 0.2 ? '#E9EBF5' : '#B8BDD6', 'important');   // dark ink → light
    else if (fg && fg.l < 0.45 && fg.s >= 0.35) el.style.setProperty('color', `rgb(${Math.min(255, fg.r + 110)},${Math.min(255, fg.g + 110)},${Math.min(255, fg.b + 110)})`, 'important'); // dark coloured text → lighter
    ['borderTopColor', 'borderBottomColor', 'borderLeftColor', 'borderRightColor'].forEach(k => { const b = lum(cs[k]); if (b && b.l > 0.8 && parseFloat(cs[k.replace('Color', 'Width')]) > 0) el.style.setProperty(k.replace(/[A-Z]/g, m => '-' + m.toLowerCase()), '#262B42', 'important'); });
    if (cs.boxShadow && cs.boxShadow !== 'none') el.style.setProperty('box-shadow', '0 6px 18px rgba(0,0,0,.35)', 'important');
  });
};
