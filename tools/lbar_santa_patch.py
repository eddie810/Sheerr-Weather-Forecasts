"""Adds the Santa Tracker ticker line + QR panel and website promo messages to Eddie's L-bar file.
usage: patch.py in.html out.html   (the L-bar file itself holds a key, so it is not kept in the repo)"""
import sys,qrcode
s=open(sys.argv[1],encoding='utf-8',newline='').read()
crlf='\r\n' in s; s=s.replace('\r\n','\n')
def rep(a,b):
    global s
    assert s.count(a)==1,(s.count(a),a[:70]); s=s.replace(a,b)
q=qrcode.QRCode(error_correction=qrcode.constants.ERROR_CORRECT_L,border=0);q.add_data('https://youtu.be/1sDfJeDBeBE');q.make()
m=q.get_matrix();n=len(m);N=n+4
path=''.join(f'M{x+2} {y+2}h1v1h-1z' for y in range(n) for x in range(n) if m[y][x])
svg=f'<svg class="sq" viewBox="0 0 {N} {N}" shape-rendering="crispEdges" xmlns="http://www.w3.org/2000/svg"><path fill="#fff" d="M0 0h{N}v{N}h-{N}z"/><path fill="#000" d="{path}"/></svg>'
rep('    /* ── LOADING / ERROR STATES','''    .rd-tag.santa { background: #d32f2f; color: #fff; }
    .rd-tag.promo { background: #1c8cc4; color: #fff; }

    /* ── SANTA TRACKER PANEL (Dec 24 only; takes the two house-ad turns) ── */
    .ad-slide .santa { display: none; }
    body.santa-on .ad-slide.house { inset: 0; }
    body.santa-on .ad-slide.house > img, body.santa-on .ad-slide.house > video { display: none; }
    body.santa-on .ad-slide.house .santa { display: flex; width: 100%; height: 100%; align-items: stretch;
      background: linear-gradient(100deg, #071a3a, #0d2f63); color: #fff; }
    .santa .st { flex: 1; min-width: 0; display: flex; flex-direction: column; justify-content: center; padding-left: 20px; white-space: nowrap; line-height: 1.08; }
    .santa .live { align-self: flex-start; background: #d32f2f; border-radius: 5px; padding: 2px 10px; font-size: 19px; font-weight: 900; letter-spacing: 1px; }
    .santa .big { font-size: 42px; font-weight: 900; margin-top: 4px; }
    .santa .when { font-size: 24px; font-weight: 800; color: #ffd454; margin-top: 3px; }
    .santa .scan { font-size: 22px; font-weight: 700; margin-top: 3px; }
    .santa .sq { height: 100%; flex-shrink: 0; display: block; }

    /* ── LOADING / ERROR STATES''')
rep('''  // ECCC colour-coded alerts. Warnings carry''','''  // ── PROMO LINES (typed in on sheerrweather.ca; none = nothing shown) ─────
  const PROMO_URL = "https://sheerrweather.ca/wp-json/sw-tv/v1/promo";

  // ── SANTA TRACKER (Dec 24, 2026; switches itself on, over and off) ───────
  const SANTA = {
    enabled: true,
    arrives: Date.parse('2026-12-24T23:00:00-03:30'),   // first stop, St. John's
    ends:    Date.parse('2026-12-25T01:30:00-03:30'),   // back to normal
  };
  // Test a time with ?santa=2026-12-24T23:01 (Newfoundland time)
  const SANTA_SHIFT = (() => { const t = new URLSearchParams(location.search).get('santa'); return t ? Date.parse(t + ':00-03:30') - Date.now() : 0; })();
  function santaPhase() {      // '' | 'before' | 'over'
    const t = Date.now() + SANTA_SHIFT;
    return !SANTA.enabled || t >= SANTA.ends ? '' : t < SANTA.arrives ? 'before' : 'over';
  }

  // ECCC colour-coded alerts. Warnings carry''')
rep('''      slide.appendChild(media);
''','''      slide.appendChild(media);
      if (/SheerrWeather_Ad_/.test(url)) {      // our own ads lend their turn to Santa; paid ads are untouched
        slide.classList.add('house');
        slide.insertAdjacentHTML('beforeend', SANTA_HTML);
      }
''')
rep('''  function buildAds() {''','''  const SANTA_HTML = `<div class="santa"><div class="st"><div class="live">● LIVE NOW</div><div class="big">SANTA TRACKER</div><div class="when"></div><div class="scan">Scan to watch on YouTube</div></div>'''+svg+'''</div>`;
  let santaNow = null;
  function santaTick() {
    const p = santaPhase();
    if (p === santaNow) return;
    santaNow = p;
    document.body.classList.toggle('santa-on', !!p);
    document.querySelectorAll('.santa .when').forEach(e => e.textContent = p === 'over' ? 'He’s over NL right now!' : 'Lands in St. John’s at 11 PM');
    if (lastRoadData) renderRoads(lastRoadData);
  }

  function buildAds() {''')
rep('''    if (prev) prev.classList.remove('active');
    if (next) next.classList.add('active');
''','''    // Santa to Santa: no fade, so the QR code holds still for both turns
    const hold = santaNow && prev && next && prev.classList.contains('house') && next.classList.contains('house');
    if (hold) [prev, next].forEach(e => { e.style.transition = 'none'; setTimeout(() => e.style.transition = '', 200); });
    if (prev) prev.classList.remove('active');
    if (next) next.classList.add('active');
''')
rep('''  let lastRoadKey = '';
''','''  let lastRoadKey = '';
  let lastRoadData = null;
  let promos = [];
  async function fetchPromos() {
    try { const d = await getJSON(PROMO_URL + '?_=' + Date.now()); if (Array.isArray(d.promos)) promos = d.promos; } catch (e) {}
  }
''')
rep('''    try {
      const d = await getJSON(ROAD_CONFIG.feedUrl''','''    await fetchPromos();
    try {
      const d = await getJSON(ROAD_CONFIG.feedUrl''')
rep('''    const entries = [];
    const add = (...parts) => { const e = rdEl('div', 'rd-entry');''','''    lastRoadData = d;
    const entries = [];
    const add = (...parts) => { const e = rdEl('div', 'rd-entry');''')
rep('''    if (!entries.length) {
      ticker.classList.remove('active');''','''    // Promo lines + Santa lead the crawl; Santa comes round again halfway through a long one
    const extra = [];
    const mk = (cls, tag, txt) => { const e = rdEl('div', 'rd-entry'); e.append(rdEl('span', 'rd-tag ' + cls, tag), rdEl('span', 'rd-txt', txt)); return e; };
    const sp = santaPhase();
    const santaLine = () => sp === 'over'
      ? mk('santa', '🎅 Live: Santa Tracker', 'Santa is over Newfoundland and Labrador right now! Watch live: scan the code at the bottom right of your screen, or search “Eddie Sheerr” on YouTube')
      : mk('santa', '🎅 Live: Santa Tracker', 'Follow Santa’s sleigh to Newfoundland and Labrador. He lands in St. John’s at 11:00 PM. Scan the code at the bottom right of your screen, or search “Eddie Sheerr” on YouTube');
    if (sp) extra.push(santaLine());
    promos.forEach(p => { if (p && p.text && (!p.until || p.until * 1000 > Date.now())) extra.push(mk('promo', p.tag || 'Sheerr Weather', p.text)); });
    if (sp && entries.length > 7) entries.splice(Math.ceil(entries.length / 2), 0, santaLine());
    entries.unshift(...extra);

    if (!entries.length) {
      ticker.classList.remove('active');''')
rep('''    buildAds();
    buildCityDots();
''','''    buildAds();
    santaTick();
    setInterval(santaTick, 1000);
    buildCityDots();
''')
if crlf: s=s.replace('\n','\r\n')
open(sys.argv[2],'w',encoding='utf-8',newline='').write(s)
