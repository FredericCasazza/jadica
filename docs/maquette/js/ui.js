/* Tablée — utilitaires d'interface : formats, icônes, illustrations d'assiettes, dialogues, toasts. */
(function () {
  const T = window.T;
  const { parse, ymd, addDays } = T.date;

  /* ---------- Échappement & formats ---------- */
  T.esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const MOIS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
  const MOIS_L = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
  const JC = ['dim.', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.'];
  const JL = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
  const toD = (x) => (x instanceof Date ? x : typeof x === 'string' && x.length === 10 ? parse(x) : new Date(x));
  T.f = {
    jour: (x) => { const d = toD(x); return JC[d.getDay()] + ' ' + d.getDate() + ' ' + MOIS[d.getMonth()]; },
    jourLong: (x) => { const d = toD(x); return JL[d.getDay()] + ' ' + d.getDate() + ' ' + MOIS_L[d.getMonth()]; },
    jourNom: (x) => JL[toD(x).getDay()],
    jourCourt: (x) => JC[toD(x).getDay()],
    num: (x) => toD(x).getDate(),
    mois: (x) => MOIS[toD(x).getMonth()],
    moisLong: (x) => MOIS_L[toD(x).getMonth()],
    date: (x) => { const d = toD(x); return T.date.pad(d.getDate()) + '/' + T.date.pad(d.getMonth() + 1) + '/' + d.getFullYear(); },
    heure: (x) => { const d = toD(x); return d.getHours() + ' h ' + T.date.pad(d.getMinutes()); },
    dateHeure: (x) => T.f.jour(x) + ' à ' + T.f.heure(x),
    prix: (n) => n.toFixed(2).replace('.', ',') + ' €',
    n: (n) => String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, ' '),
    semaine: (w) => { const a = parse(w), b = addDays(a, 6); return a.getMonth() === b.getMonth() ? 'du ' + a.getDate() + ' au ' + b.getDate() + ' ' + MOIS_L[b.getMonth()] : 'du ' + a.getDate() + ' ' + MOIS[a.getMonth()] + ' au ' + b.getDate() + ' ' + MOIS[b.getMonth()]; },
    relatif: (x) => {
      const ms = toD(x).getTime() - Date.now(); const h = Math.round(ms / 36e5);
      if (ms < 0) return 'clos';
      if (ms < 36e5) return 'dans ' + Math.max(1, Math.round(ms / 6e4)) + ' min';
      if (h < 48) return 'dans ' + h + ' h';
      return 'dans ' + Math.round(h / 24) + ' jours';
    },
    depuis: (x) => {
      const ms = Date.now() - toD(x).getTime(); const h = Math.floor(ms / 36e5);
      if (h < 1) return 'il y a ' + Math.max(1, Math.round(ms / 6e4)) + ' min';
      if (h < 24) return 'il y a ' + h + ' h';
      const d = Math.floor(h / 24); return d === 1 ? 'hier' : 'il y a ' + d + ' jours';
    },
    plur: (n, s, p) => n + ' ' + (n > 1 ? p || s + 's' : s)
  };

  /* ---------- Icônes (trait 1,6) ---------- */
  const P = {
    home: 'M4 10.5 12 4l8 6.5V20a1 1 0 0 1-1 1h-5v-6h-4v6H5a1 1 0 0 1-1-1z',
    cal: 'M5 6h14a1 1 0 0 1 1 1v12a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1Zm-1 4h16M8 3v4m8-4v4',
    bag: 'M5 8h14l-1 12H6zm4 0V6a3 3 0 0 1 6 0v2',
    list: 'M9 6h11M9 12h11M9 18h11M4.5 6h.01M4.5 12h.01M4.5 18h.01',
    user: 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm-7 8a7 7 0 0 1 14 0',
    users: 'M9 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7Zm-6 9a6 6 0 0 1 12 0m1-9a3 3 0 1 0 0-6m2 15h3a5.5 5.5 0 0 0-4-5.3',
    left: 'm15 5-7 7 7 7', right: 'm9 5 7 7-7 7', down: 'm6 9 6 6 6-6', up: 'm6 15 6-6 6 6',
    check: 'm5 12.5 4.5 4.5L19 7.5', x: 'M6 6l12 12M18 6 6 18',
    clock: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Zm0-13v4.5l3 2',
    alert: 'M12 4 2.8 19.5h18.4zm0 6v4m0 3h.01',
    info: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Zm0-10v5m0-8h.01',
    bell: 'M6 16V11a6 6 0 0 1 12 0v5l1.5 2h-15zm4 4h4',
    search: 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14Zm9 2-4-4',
    plus: 'M12 5v14M5 12h14', minus: 'M5 12h14',
    filter: 'M4 5h16l-6 7.5V19l-4 1.5v-8z',
    download: 'M12 4v11m-4.5-4.5L12 15l4.5-4.5M5 20h14',
    building: 'M4 21V5a1 1 0 0 1 1-1h9a1 1 0 0 1 1 1v16m0-11h4a1 1 0 0 1 1 1v10M3 21h18M8 8h3m-3 4h3m-3 4h3',
    plate: 'M12 20a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm0-4a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z',
    chart: 'M4 20h16M7 16v-5m5 5V7m5 9v-8',
    settings: 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Zm7.4-3a7.4 7.4 0 0 0-.1-1.2l2-1.6-2-3.4-2.4 1a7 7 0 0 0-2-1.2L14.5 3h-4l-.4 2.6a7 7 0 0 0-2 1.2l-2.4-1-2 3.4 2 1.6a7.4 7.4 0 0 0 0 2.4l-2 1.6 2 3.4 2.4-1a7 7 0 0 0 2 1.2l.4 2.6h4l.4-2.6a7 7 0 0 0 2-1.2l2.4 1 2-3.4-2-1.6c.1-.4.1-.8.1-1.2Z',
    leaf: 'M5 19c0-8 5-13 14-14-1 9-6 14-14 14Zm0 0 7-7',
    edit: 'M4 20h4L19 9l-4-4L4 16zm9-13 4 4',
    trash: 'M5 7h14m-9 0V4h4v3m-7 0 1 13h8l1-13',
    copy: 'M9 9h10v11H9zM5 15V4h10',
    eye: 'M2.5 12S6 5 12 5s9.5 7 9.5 7-3.5 7-9.5 7-9.5-7-9.5-7Zm9.5 3a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z',
    menu: 'M4 7h16M4 12h16M4 17h16',
    logout: 'M10 5H5v14h5m4-11 4 4-4 4m4-4H9',
    star: 'm12 4 2.4 5 5.4.6-4 3.7 1.1 5.4L12 16l-4.9 2.7 1.1-5.4-4-3.7 5.4-.6z',
    send: 'M4 12 20 4l-6 16-3-7z',
    swap: 'M7 7h12l-3-3m3 13H5l3 3',
    ticket: 'M4 7h16v3a2 2 0 0 0 0 4v3H4v-3a2 2 0 0 0 0-4zm10 0v10',
    pin: 'M12 21s-7-6.5-7-12a7 7 0 0 1 14 0c0 5.5-7 12-7 12Zm0-9a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5Z',
    phone: 'M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a1 1 0 0 1-1 1A16 16 0 0 1 4 5a1 1 0 0 1 1-1Z',
    mail: 'M4 6h16v12H4zm0 0 8 7 8-7',
    doc: 'M6 3h8l4 4v14H6zm8 0v4h4M9 12h6m-6 4h6',
    sun: 'M12 16a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm0-13v2m0 14v2M3 12h2m14 0h2M5.6 5.6 7 7m10 10 1.4 1.4m0-12.8L17 7M7 17l-1.4 1.4',
    moon: 'M19 14.5A8 8 0 0 1 9.5 5a8 8 0 1 0 9.5 9.5Z',
    grid: 'M4 4h7v7H4zm9 0h7v7h-7zM4 13h7v7H4zm9 0h7v7h-7z',
    rows: 'M4 5h16v4H4zm0 5h16v4H4zm0 5h16v4H4z',
    history: 'M4 12a8 8 0 1 0 2.3-5.6L4 8.7M4 4v4.7h4.7M12 8v4l3 2',
    lock: 'M6 11h12v9H6zm2 0V8a4 4 0 0 1 8 0v3'
  };
  T.i = (n, s = 18, cls = '') => '<svg class="ic ' + cls + '" width="' + s + '" height="' + s + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + P[n] + '"/></svg>';

  /* ---------- Logo ---------- */
  T.logo = (inv) => '<span class="logo' + (inv ? ' inv' : '') + '"><svg width="30" height="30" viewBox="0 0 32 32" aria-hidden="true"><circle cx="16" cy="17" r="12" fill="none" stroke="currentColor" stroke-width="1.8"/><circle cx="16" cy="17" r="6.5" fill="var(--terra)"/><path d="M5 5.5h22" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg><b>Tablée</b></span>';

  /* ---------- Illustrations d'assiettes (vue de dessus) ---------- */
  const shade = (hex, k) => {
    const n = parseInt(hex.slice(1), 16); let r = n >> 16, g = (n >> 8) & 255, b = n & 255;
    const f = (v) => Math.max(0, Math.min(255, Math.round(k < 0 ? v * (1 + k) : v + (255 - v) * k)));
    return '#' + ((1 << 24) | (f(r) << 16) | (f(g) << 8) | f(b)).toString(16).slice(1);
  };
  const cache = {};
  T.plate = (dish, cls = '') => {
    if (!dish) return '';
    if (cache[dish.id]) return cache[dish.id].replace('class="plate"', 'class="plate ' + cls + '"');
    let s = 0; for (const ch of dish.id + dish.nom) s = (s * 31 + ch.charCodeAt(0)) % 2147483647; s = s || 7;
    const r = () => (s = (s * 16807) % 2147483647) / 2147483647;
    const [c1, c2, c3] = dish.c; const d1 = shade(c1, -0.22), l1 = shade(c1, 0.35);
    const inR = (R) => { const a = r() * 6.283, d = Math.sqrt(r()) * R; return [100 + Math.cos(a) * d, 100 + Math.sin(a) * d]; };
    const rep = (n, f) => Array.from({ length: n }, (_, i) => f(i)).join('');
    const herbs = (n, R = 50) => rep(n, () => { const [x, y] = inR(R); return '<ellipse cx="' + x.toFixed(1) + '" cy="' + y.toFixed(1) + '" rx="2.6" ry="1.3" fill="' + c3 + '" transform="rotate(' + (r() * 180).toFixed(0) + ' ' + x.toFixed(1) + ' ' + y.toFixed(1) + ')"/>'; });
    const blob = (cx, cy, R, fill, k = 0.18) => { let p = ''; const n = 9; for (let i = 0; i <= n; i++) { const a = (i / n) * 6.283; const rr = R * (1 - k / 2 + r() * k); p += (i ? 'L' : 'M') + (cx + Math.cos(a) * rr).toFixed(1) + ' ' + (cy + Math.sin(a) * rr).toFixed(1); } return '<path d="' + p + 'Z" fill="' + fill + '" stroke="' + fill + '" stroke-width="8" stroke-linejoin="round"/>'; };
    let g = '', bowl = false;
    switch (dish.k) {
      case 'soupe': bowl = true;
        g = '<circle cx="100" cy="100" r="54" fill="' + c1 + '"/><circle cx="100" cy="100" r="54" fill="none" stroke="' + d1 + '" stroke-width="3" opacity=".35"/><path d="M78 104c8-16 30-18 40-6 6 8-2 16-10 12-6-3-4-10 2-10" fill="none" stroke="' + c2 + '" stroke-width="5" stroke-linecap="round" opacity=".9"/>' + herbs(9, 30); break;
      case 'creme': bowl = true;
        g = '<circle cx="100" cy="100" r="48" fill="' + c1 + '"/><ellipse cx="88" cy="88" rx="20" ry="12" fill="' + l1 + '" opacity=".5"/>' + (dish.id === 'd12' ? '<circle cx="100" cy="98" r="24" fill="#fff" opacity=".95"/><path d="M84 92c10-6 24-4 32 4" stroke="' + c3 + '" stroke-width="3" fill="none"/>' : rep(7, () => { const [x, y] = inR(30); return '<circle cx="' + x + '" cy="' + y + '" r="' + (1.5 + r() * 2) + '" fill="' + c3 + '" opacity=".8"/>'; })); break;
      case 'creme_brulee': bowl = true;
        g = '<circle cx="100" cy="100" r="50" fill="' + c1 + '"/>' + rep(9, () => { const [x, y] = inR(34); return '<ellipse cx="' + x + '" cy="' + y + '" rx="' + (6 + r() * 8) + '" ry="' + (4 + r() * 5) + '" fill="' + c2 + '" opacity=".55"/>'; }) + '<path d="M78 84l10 8m14-12 6 10" stroke="' + c3 + '" stroke-width="2" opacity=".7"/>'; break;
      case 'pot':
        g = '<circle cx="100" cy="100" r="40" fill="' + c2 + '"/><circle cx="100" cy="100" r="34" fill="' + c1 + '"/>' + (c3 !== c1 ? '<path d="M84 100c6-10 26-12 32 0" stroke="' + c3 + '" stroke-width="4" fill="none" stroke-linecap="round" opacity=".8"/>' : '') + '<rect x="118" y="112" width="40" height="9" rx="4.5" fill="#C9CCC6" transform="rotate(35 118 112)"/><ellipse cx="116" cy="108" rx="10" ry="7" fill="#D8DBD5" transform="rotate(35 116 108)"/>'; break;
      case 'mijote': bowl = true;
        g = '<circle cx="100" cy="100" r="56" fill="' + c2 + '"/>' + rep(9, () => { const [x, y] = inR(36); return '<rect x="' + (x - 9) + '" y="' + (y - 7) + '" width="' + (14 + r() * 8) + '" height="' + (12 + r() * 6) + '" rx="5" fill="' + (r() > 0.5 ? c1 : d1) + '" transform="rotate(' + (r() * 90).toFixed(0) + ' ' + x + ' ' + y + ')"/>'; }) + rep(6, () => { const [x, y] = inR(40); return '<circle cx="' + x + '" cy="' + y + '" r="' + (4 + r() * 2) + '" fill="' + c3 + '"/>'; }) + herbs(6, 40); break;
      case 'rapee': case 'salade':
        g = blob(100, 102, 44, shade(c1, 0.15)) + rep(dish.k === 'salade' ? 22 : 46, () => { const [x, y] = inR(42); const a = r() * 180; return dish.k === 'salade' ? '<ellipse cx="' + x + '" cy="' + y + '" rx="12" ry="6" fill="' + (r() > 0.5 ? c1 : c2) + '" transform="rotate(' + a + ' ' + x + ' ' + y + ')"/>' : '<rect x="' + (x - 9) + '" y="' + (y - 1.4) + '" width="' + (12 + r() * 9) + '" height="2.8" rx="1.4" fill="' + (r() > 0.4 ? c1 : c2) + '" transform="rotate(' + a + ' ' + x + ' ' + y + ')"/>'; }) + (dish.k === 'salade' ? herbs(10, 40) : rep(4, () => { const [x, y] = inR(26); return '<ellipse cx="' + x + '" cy="' + y + '" rx="5" ry="2.6" fill="' + c3 + '" transform="rotate(' + (r() * 180) + ' ' + x + ' ' + y + ')"/>'; })); break;
      case 'graine': case 'grain':
        g = blob(100, 102, 46, c1) + rep(110, () => { const [x, y] = inR(44); return '<circle cx="' + x.toFixed(1) + '" cy="' + y.toFixed(1) + '" r="' + (1.1 + r() * 1.2).toFixed(1) + '" fill="' + (r() > 0.5 ? c2 : d1) + '"/>'; }) + herbs(14, 38); break;
      case 'puree':
        g = blob(100, 100, 46, c1, 0.12) + '<path d="M70 96c14-14 46-14 60 2M76 112c12-8 34-8 48 0" fill="none" stroke="' + d1 + '" stroke-width="2.5" opacity=".35" stroke-linecap="round"/><rect x="92" y="92" width="14" height="12" rx="2" fill="#F7E7A8" transform="rotate(14 99 98)"/>' + herbs(5, 30); break;
      case 'pates':
        g = blob(100, 102, 44, d1, 0.1) + rep(34, () => { const [x, y] = inR(40); const a = r() * 6.28; return '<path d="M' + x + ' ' + y + 'q' + (Math.cos(a) * 14).toFixed(1) + ' ' + (Math.sin(a) * 14).toFixed(1) + ' ' + (Math.cos(a + 1) * 24).toFixed(1) + ' ' + (Math.sin(a + 1) * 10).toFixed(1) + '" stroke="' + (r() > 0.5 ? c1 : c2) + '" stroke-width="5" fill="none" stroke-linecap="round"/>'; }) + herbs(6, 30); break;
      case 'frites':
        g = rep(24, () => { const [x, y] = inR(40); return '<rect x="' + (x - 14) + '" y="' + (y - 3.5) + '" width="' + (24 + r() * 10) + '" height="7" rx="2.5" fill="' + (r() > 0.4 ? c1 : c2) + '" stroke="' + d1 + '" stroke-width=".8" transform="rotate(' + (r() * 180) + ' ' + x + ' ' + y + ')"/>'; }); break;
      case 'legume_long':
        g = rep(30, () => { const [x, y] = inR(38); return '<rect x="' + (x - 16) + '" y="' + (y - 2.5) + '" width="32" height="5" rx="2.5" fill="' + (r() > 0.4 ? c1 : c2) + '" transform="rotate(' + (20 + r() * 40) + ' ' + x + ' ' + y + ')"/>'; }) + rep(10, () => { const [x, y] = inR(36); return '<circle cx="' + x + '" cy="' + y + '" r="2.4" fill="' + c3 + '"/>'; }); break;
      case 'legume_rond':
        g = rep(60, () => { const [x, y] = inR(42); return '<circle cx="' + x.toFixed(1) + '" cy="' + y.toFixed(1) + '" r="' + (dish.id === 'g6' ? 6 : 4.2) + '" fill="' + (r() > 0.4 ? c1 : c2) + '" stroke="' + d1 + '" stroke-width=".8"/>'; }) + herbs(8, 40); break;
      case 'legume_mix':
        g = rep(36, (i) => { const [x, y] = inR(44); const c = [c1, c2, c3][i % 3]; return i % 2 ? '<circle cx="' + x + '" cy="' + y + '" r="6" fill="' + c + '" stroke="' + shade(c, -0.25) + '"/>' : '<rect x="' + (x - 7) + '" y="' + (y - 5) + '" width="13" height="10" rx="3" fill="' + c + '" stroke="' + shade(c, -0.25) + '" transform="rotate(' + r() * 90 + ' ' + x + ' ' + y + ')"/>'; }); break;
      case 'poisson':
        g = '<ellipse cx="100" cy="112" rx="58" ry="30" fill="' + c2 + '" opacity=".9"/><path d="M48 98c16-24 74-30 104-6 4 4 2 10-2 12-30 18-82 18-100 4-4-3-4-7-2-10Z" fill="' + c1 + '" stroke="' + d1 + '" stroke-width="1.5"/><path d="M70 92c4 10 4 16 0 24M92 88c4 12 4 20 0 30M114 88c4 12 4 20 0 30" stroke="' + d1 + '" stroke-width="1.5" fill="none" opacity=".45"/><circle cx="140" cy="72" r="15" fill="' + c3 + '"/><circle cx="140" cy="72" r="11" fill="' + shade(c3, 0.45) + '"/><path d="M140 61v22M129 72h22M132 64l16 16M148 64l-16 16" stroke="' + c3 + '" stroke-width="1.2"/>' + herbs(6, 46); break;
      case 'viande':
        g = '<ellipse cx="104" cy="116" rx="50" ry="22" fill="' + c2 + '" opacity=".8"/>' + rep(3, (i) => '<ellipse cx="' + (78 + i * 22) + '" cy="' + (96 + i * 4) + '" rx="28" ry="22" fill="' + c1 + '" stroke="' + d1 + '" stroke-width="3"/><path d="M' + (64 + i * 22) + ' ' + (92 + i * 4) + 'l26-6" stroke="' + d1 + '" stroke-width="2" opacity=".4"/>').toString() + herbs(5, 40); break;
      case 'volaille':
        g = '<ellipse cx="104" cy="114" rx="52" ry="26" fill="' + c2 + '" opacity=".55"/><path d="M60 110c-6-30 30-52 58-40 26 10 30 40 6 52-18 9-56 6-64-12Z" fill="' + c1 + '" stroke="' + d1 + '" stroke-width="2"/><path d="M120 120l24 20" stroke="#F3E8D2" stroke-width="9" stroke-linecap="round"/><circle cx="148" cy="143" r="6" fill="#F3E8D2"/>' + rep(8, () => { const [x, y] = inR(22); return '<ellipse cx="' + (x - 8) + '" cy="' + (y - 4) + '" rx="5" ry="3" fill="' + d1 + '" opacity=".5"/>'; }) + '<path d="M62 70l18 8m-14-2 4-6m2 10 4-6" stroke="' + c3 + '" stroke-width="2" stroke-linecap="round"/>'; break;
      case 'boulettes':
        g = '<ellipse cx="128" cy="118" rx="26" ry="18" fill="' + c2 + '"/>' + herbs(6, 14).replace(/cx="(\d+)/g, (m, v) => 'cx="' + (+v + 28)) + rep(5, (i) => { const a = i * 1.25; const x = 88 + Math.cos(a) * 24, y = 92 + Math.sin(a) * 22; return '<circle cx="' + x + '" cy="' + y + '" r="15" fill="' + c1 + '" stroke="' + d1 + '" stroke-width="2"/><circle cx="' + (x - 4) + '" cy="' + (y - 5) + '" r="5" fill="' + l1 + '" opacity=".45"/>'; }); break;
      case 'gratin':
        g = '<rect x="46" y="58" width="108" height="84" rx="16" fill="#8A6A52"/><rect x="52" y="64" width="96" height="72" rx="11" fill="' + c1 + '"/>' + rep(18, () => { const x = 60 + r() * 80, y = 70 + r() * 60; return '<ellipse cx="' + x + '" cy="' + y + '" rx="' + (3 + r() * 6) + '" ry="' + (2 + r() * 4) + '" fill="' + (r() > 0.5 ? c3 : d1) + '" opacity=".75"/>'; }) + (dish.id === 'p6' ? '<path d="M60 86h80M60 112h80" stroke="' + c2 + '" stroke-width="4" opacity=".6"/>' : ''); break;
      case 'tarte': case 'tarte_salee':
        g = '<path d="M100 100 L156 76 A60 60 0 0 1 152 132 Z" fill="' + c2 + '" stroke="' + c3 + '" stroke-width="3"/><path d="M100 100 L60 58 A58 58 0 0 1 154 74Z" fill="' + c1 + '" stroke="' + d1 + '" stroke-width="5" stroke-linejoin="round"/>' + (dish.k === 'tarte' ? rep(5, (i) => '<path d="M' + (76 + i * 13) + ' ' + (66 - i * 2) + 'q8 8 4 20" stroke="' + c3 + '" stroke-width="3" fill="none" opacity=".7"/>') : rep(10, () => { const x = 84 + r() * 50, y = 66 + r() * 22; return '<rect x="' + x + '" y="' + y + '" width="6" height="4" rx="1" fill="' + c3 + '"/>'; })) + '<path d="M60 128c10 6 26 6 34 0" stroke="#6F8A3C" stroke-width="3" fill="none"/>'; break;
      case 'gateau':
        g = '<rect x="64" y="64" width="72" height="72" rx="6" fill="' + c1 + '" transform="rotate(-8 100 100)"/><rect x="70" y="70" width="60" height="60" rx="4" fill="' + c2 + '" transform="rotate(-8 100 100)" opacity=".8"/>' + (dish.id === 'd10' ? rep(6, () => { const [x, y] = inR(22); return '<ellipse cx="' + x + '" cy="' + y + '" rx="5" ry="3.5" fill="' + c3 + '"/>'; }) : '<path d="M120 138c14 4 24 2 30-6" stroke="' + c3 + '" stroke-width="5" stroke-linecap="round" fill="none" opacity=".9"/>' + rep(12, () => { const [x, y] = inR(24); return '<circle cx="' + x + '" cy="' + y + '" r="1.4" fill="' + c3 + '" opacity=".8"/>'; })); break;
      case 'fromage': case 'fromage_rond':
        g = dish.k === 'fromage' ? '<path d="M58 128 L144 70 L150 128 Z" fill="' + c1 + '" stroke="' + c2 + '" stroke-width="6" stroke-linejoin="round"/><path d="M144 70 L150 128" stroke="' + c3 + '" stroke-width="7"/>' : '<circle cx="96" cy="100" r="40" fill="' + c2 + '"/><path d="M96 100 L136 100 A40 40 0 0 1 116 134 Z" fill="' + c1 + '"/><circle cx="96" cy="100" r="40" fill="none" stroke="' + c3 + '" stroke-width="2" opacity=".5"/>' + rep(16, () => { const [x, y] = inR(30); return '<circle cx="' + (x - 4) + '" cy="' + y + '" r="1.5" fill="' + c3 + '" opacity=".4"/>'; }); g += '<path d="M120 148c8-4 18-4 24 2" stroke="#6F8A3C" stroke-width="3" fill="none" stroke-linecap="round"/>'; break;
      case 'fruit_agrume': case 'fruit_pomme': case 'fruit_poire':
        g = rep(dish.k === 'fruit_agrume' ? 3 : 1, (i) => { const x = dish.k === 'fruit_agrume' ? [78, 122, 100][i] : 100, y = dish.k === 'fruit_agrume' ? [88, 92, 126][i] : 102, R = dish.k === 'fruit_agrume' ? 22 : 40; return '<circle cx="' + x + '" cy="' + y + '" r="' + R + '" fill="' + c1 + '" stroke="' + d1 + '" stroke-width="2"/><ellipse cx="' + (x - R * 0.35) + '" cy="' + (y - R * 0.38) + '" rx="' + R * 0.3 + '" ry="' + R * 0.18 + '" fill="' + l1 + '" opacity=".7"/><ellipse cx="' + (x + R * 0.3) + '" cy="' + (y - R * 0.95) + '" rx="9" ry="4.5" fill="' + c3 + '" transform="rotate(-30 ' + (x + R * 0.3) + ' ' + (y - R * 0.95) + ')"/>'; }) + (dish.k === 'fruit_poire' ? '<ellipse cx="100" cy="132" rx="46" ry="14" fill="' + c2 + '" opacity=".5"/>' : ''); break;
      case 'salade_fruits': bowl = true;
        g = '<circle cx="100" cy="100" r="50" fill="#F6E7C6"/>' + rep(26, (i) => { const [x, y] = inR(40); const c = [c1, c2, c3, '#F2C94C'][i % 4]; return '<rect x="' + (x - 6) + '" y="' + (y - 6) + '" width="12" height="12" rx="3.5" fill="' + c + '" transform="rotate(' + r() * 90 + ' ' + x + ' ' + y + ')"/>'; }) + '<ellipse cx="118" cy="80" rx="7" ry="3.5" fill="#4E8A3E" transform="rotate(-30 118 80)"/>'; break;
      case 'oeuf': case 'omelette':
        g = dish.k === 'oeuf' ? rep(3, (i) => { const a = i * 2.09 + 0.4; const x = 100 + Math.cos(a) * 26, y = 100 + Math.sin(a) * 26; return '<ellipse cx="' + x + '" cy="' + y + '" rx="22" ry="16" fill="' + c1 + '" stroke="#E6DCC8" stroke-width="1.5" transform="rotate(' + (a * 57) + ' ' + x + ' ' + y + ')"/><circle cx="' + x + '" cy="' + y + '" r="9" fill="' + c2 + '"/>'; }) + herbs(10, 44) : '<path d="M48 112c0-30 30-44 58-42 30 2 48 20 46 40-2 18-28 28-56 26-28-2-48-10-48-24Z" fill="' + c1 + '" stroke="' + c2 + '" stroke-width="3"/><path d="M64 104c20 6 50 6 74 0" stroke="' + c2 + '" stroke-width="2" fill="none" opacity=".6"/>' + herbs(16, 34); break;
      case 'terrine':
        g = rep(2, (i) => '<rect x="' + (56 + i * 26) + '" y="' + (66 + i * 6) + '" width="56" height="44" rx="5" fill="' + c1 + '" stroke="' + c2 + '" stroke-width="3" transform="rotate(-12 100 100)"/>') + rep(20, () => { const x = 70 + r() * 60, y = 74 + r() * 36; return '<circle cx="' + x + '" cy="' + y + '" r="1.6" fill="' + c2 + '"/>'; }) + rep(3, (i) => '<ellipse cx="' + (78 + i * 22) + '" cy="136" rx="9" ry="4.5" fill="' + c3 + '" transform="rotate(' + (i * 25 - 20) + ' ' + (78 + i * 22) + ' 136)"/>'); break;
      default: g = blob(100, 100, 44, c1);
    }
    const plate = bowl
      ? '<circle cx="104" cy="108" r="84" fill="#000" opacity=".07"/><circle cx="100" cy="100" r="84" fill="#FBF8F1"/><circle cx="100" cy="100" r="84" fill="none" stroke="#E3DACB" stroke-width="1.5"/><circle cx="100" cy="100" r="64" fill="#F1EBDD"/>'
      : '<circle cx="104" cy="108" r="90" fill="#000" opacity=".07"/><circle cx="100" cy="100" r="90" fill="#FBF8F1"/><circle cx="100" cy="100" r="90" fill="none" stroke="#E3DACB" stroke-width="1.5"/><circle cx="100" cy="100" r="66" fill="none" stroke="#ECE4D4" stroke-width="1.5"/>';
    const svg = '<svg class="plate" viewBox="0 0 200 200" role="img" aria-label="Illustration : ' + T.esc(dish.nom) + '">' + plate + g + '</svg>';
    cache[dish.id] = svg;
    return svg.replace('class="plate"', 'class="plate ' + cls + '"');
  };

  /* ---------- Petits composants ---------- */
  T.chip = (txt, tone = '') => '<span class="chip ' + tone + '">' + txt + '</span>';
  T.STATUTS = { attente: ['En attente', 'ochre'], validee: ['Validée', 'green'], servie: ['Servie', 'muted'], annulee: ['Annulée', 'red'] };
  T.statut = (s) => T.chip(T.STATUTS[s][0], T.STATUTS[s][1]);
  T.labels = (d, max = 3) => d.l.slice(0, max).map((l) => '<span class="lab lab-' + l + '">' + (l === 'vege' ? T.i('leaf', 13) : '') + T.LABELS[l] + '</span>').join('');
  T.allergenes = (d) => (d.a.length ? d.a.map((a) => T.ALLERGENES[a]).join(', ') : 'Aucun allergène majeur');
  T.initiales = (u) => (u.prenom[0] + u.nom[0]).toUpperCase();
  T.empty = (icon, titre, texte, action = '') => '<div class="empty">' + '<div class="empty-ic">' + T.i(icon, 28) + '</div><h3>' + titre + '</h3><p>' + texte + '</p>' + action + '</div>';
  T.skeleton = (rows = 6) => '<div class="skel" aria-busy="true" aria-label="Chargement"><div class="sk sk-title"></div><div class="sk-row">' + '<div class="sk sk-card"></div>'.repeat(3) + '</div>' + '<div class="sk sk-line"></div>'.repeat(rows) + '</div>';

  /* ---------- Toasts ---------- */
  T.toast = (msg, tone = 'ok', action) => {
    const box = document.getElementById('toasts');
    const el = document.createElement('div');
    el.className = 'toast ' + tone; el.setAttribute('role', 'status');
    el.innerHTML = T.i(tone === 'err' ? 'alert' : tone === 'info' ? 'info' : 'check', 18) + '<span>' + msg + '</span>' + (action ? '<button class="tlink" type="button">' + action.label + '</button>' : '');
    if (action) el.querySelector('button').onclick = () => { action.fn(); el.remove(); };
    box.appendChild(el);
    setTimeout(() => el.classList.add('out'), 4200);
    setTimeout(() => el.remove(), 4600);
  };

  /* ---------- Dialogue modal & tiroir ---------- */
  T.modal = (html, opts = {}) => {
    const root = document.getElementById('overlay');
    root.innerHTML = '<div class="scrim" data-act="close-modal"></div><div class="' + (opts.drawer ? 'drawer' : 'modal') + (opts.wide ? ' wide' : '') + '" role="dialog" aria-modal="true">' + html + '</div>';
    root.hidden = false; document.body.classList.add('locked');
    const f = root.querySelector('[autofocus], input, select, textarea, button:not(.x)'); if (f) setTimeout(() => f.focus(), 30);
  };
  T.closeModal = () => { const root = document.getElementById('overlay'); root.hidden = true; root.innerHTML = ''; document.body.classList.remove('locked'); };
  T.confirm = (titre, texte, okLabel, fn, danger) => {
    T.modal('<div class="m-head"><h2>' + titre + '</h2><button class="x" data-act="close-modal" aria-label="Fermer">' + T.i('x') + '</button></div><div class="m-body"><p>' + texte + '</p></div><div class="m-foot"><button class="btn ghost" data-act="close-modal">Retour</button><button class="btn ' + (danger ? 'danger' : 'primary') + '" id="confirm-ok">' + okLabel + '</button></div>');
    document.getElementById('confirm-ok').onclick = () => { T.closeModal(); fn(); };
  };
  T.dishModal = (d, extra = '') => {
    const me = T.me; const warn = d.a.filter((a) => me.allergies.includes(a));
    T.modal('<div class="dish-sheet"><div class="ds-pic">' + T.plate(d, 'big') + '</div><div class="ds-body"><button class="x" data-act="close-modal" aria-label="Fermer">' + T.i('x') + '</button><p class="ds-cat">' + T.CATS.find((c) => c.id === d.cat).nom + '</p><h2>' + T.esc(d.nom) + '</h2><p class="ds-desc">' + T.esc(d.desc) + '</p><div class="labs">' + T.labels(d, 5) + '</div>' +
      (warn.length ? '<p class="warn">' + T.i('alert', 16) + 'Contient ' + warn.map((a) => T.ALLERGENES[a].toLowerCase()).join(', ') + ', signalé dans votre profil.</p>' : '') +
      '<h3>Allergènes</h3><ul class="allerg">' + Object.keys(T.ALLERGENES).map((a) => '<li class="' + (d.a.includes(a) ? 'on' : '') + '">' + T.ALLERGENES[a] + '</li>').join('') + '</ul>' +
      '<h3>Valeurs nutritionnelles <small>par portion</small></h3><table class="nutri"><tr><th>Énergie</th><td>' + d.n.kcal + ' kcal</td></tr><tr><th>Protéines</th><td>' + d.n.prot + ' g</td></tr><tr><th>Glucides</th><td>' + d.n.gluc + ' g</td></tr><tr><th>Lipides</th><td>' + d.n.lip + ' g</td></tr><tr><th>Sel</th><td>' + String(d.n.sel).replace('.', ',') + ' g</td></tr></table>' + extra + '</div></div>', { wide: true });
  };

  /* ---------- Export CSV ---------- */
  T.exportCSV = (name, rows) => {
    const csv = rows.map((r) => r.map((c) => '"' + String(c).replace(/"/g, '""') + '"').join(';')).join('\n');
    T.modal('<div class="m-head"><h2>Export prêt</h2><button class="x" data-act="close-modal" aria-label="Fermer">' + T.i('x') + '</button></div><div class="m-body"><p>' + T.f.plur(rows.length - 1, 'ligne') + ' au format CSV (séparateur point-virgule, compatible Excel).</p><textarea class="csv" readonly rows="8">' + T.esc(csv) + '</textarea></div><div class="m-foot"><button class="btn ghost" id="csv-copy">' + T.i('copy', 16) + 'Copier</button><button class="btn primary" id="csv-dl">' + T.i('download', 16) + 'Télécharger ' + T.esc(name) + '</button></div>');
    document.getElementById('csv-copy').onclick = () => { navigator.clipboard.writeText(csv).then(() => T.toast('Export copié dans le presse-papiers'), () => T.toast('Copie refusée par le navigateur', 'err')); };
    document.getElementById('csv-dl').onclick = () => {
      try { const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['﻿' + csv], { type: 'text/csv' })); a.download = name; document.body.appendChild(a); a.click(); a.remove(); T.toast('Téléchargement lancé'); } catch (e) { T.toast('Téléchargement indisponible ici : utilisez « Copier »', 'err'); }
    };
  };
})();
