/* Tablée — état, routage, coquilles et délégation d'événements. */
(function () {
  const T = window.T;
  const { i, esc, f } = T;

  T.pages = T.pages || {};
  T.act = T.act || {};
  T.on = T.on || {};
  T.afters = T.afters || {};
  T.after = () => { const fn = T.afters[T.route()]; if (fn) fn(); };
  T.S = {
    role: null,
    basket: [],
    ui: { week: T.W0, day: null, service: 'dej', view: 'semaine', etab: 'bel', gTab: {}, ord: { day: 'semaine', etab: '', service: '', statut: '', q: '', page: 1, sel: [] }, menusWeek: T.W0, menusGroupe: 'secours', menuEdit: null, menusTab: 'planning', etabQ: '', etabType: '', userQ: '', userRole: '', userEtab: '' }
  };
  const S = T.S;
  try { const r = sessionStorage.getItem('tablee-role'); if (r) S.role = r; } catch (e) { /* stockage indisponible */ }

  const LOADING = ['client-menus', 'client-commandes', 'gestion-accueil', 'gestion-etablissements', 'gestion-etablissement', 'gestion-menus', 'gestion-commandes', 'gestion-utilisateurs'];
  const TITLES = {
    'client-accueil': 'Accueil', 'client-menus': 'Menus', 'client-jour': 'Composer mon repas', 'client-panier': 'Ma commande', 'client-commandes': 'Mes commandes', 'client-compte': 'Mon compte',
    'gestion-accueil': 'Tableau de bord', 'gestion-etablissements': 'Établissements', 'gestion-etablissement': 'Fiche établissement', 'gestion-menus': 'Menus', 'gestion-commandes': 'Commandes', 'gestion-utilisateurs': 'Utilisateurs'
  };

  T.route = () => (location.hash || '').replace('#', '') || '';
  T.go = (r) => { if (T.route() === r) render(true); else location.hash = r; };
  T.refresh = () => { const m = document.getElementById('page'); if (!m) return render(false); const y = window.scrollY; m.innerHTML = page(T.route()); T.after && T.after(); window.scrollTo(0, y); };

  function page(r) {
    const fn = T.pages[r];
    return fn ? fn() : T.empty('alert', 'Page introuvable', 'Cette page n\'existe pas ou a été déplacée.', '<button class="btn primary" data-go="' + (S.role === 'gestion' ? 'gestion-accueil' : 'client-accueil') + '">Revenir à l\'accueil</button>');
  }

  function render(withLoading) {
    let r = T.route();
    if (!S.role || r === 'connexion' || r === '') { if (S.role && r === '') { location.replace('#' + (S.role === 'gestion' ? 'gestion-accueil' : 'client-accueil')); return; } document.title = 'Connexion · Tablée'; document.getElementById('app').innerHTML = login(); document.body.className = 'is-login'; return; }
    const space = r.split('-')[0];
    if (space !== S.role) { S.role = space === 'gestion' ? 'gestion' : 'client'; saveRole(); }
    document.title = (TITLES[r] || 'Tablée') + ' · Tablée';
    document.body.className = S.role === 'gestion' ? 'is-gestion' : 'is-client';
    const app = document.getElementById('app');
    const shell = S.role === 'gestion' ? gestionShell : clientShell;
    const loading = withLoading && LOADING.includes(r);
    app.innerHTML = shell(r, loading ? T.skeleton() : page(r));
    if (!loading) T.after && T.after();
    window.scrollTo(0, 0);
    if (loading) setTimeout(() => { if (T.route() === r) { document.getElementById('page').innerHTML = page(r); T.after && T.after(); focusTitle(); } }, 340);
    else focusTitle();
  }
  T.render = render;
  function focusTitle() { const h = document.querySelector('#page h1'); if (h) { h.setAttribute('tabindex', '-1'); h.focus({ preventScroll: true }); } }
  function saveRole() { try { sessionStorage.setItem('tablee-role', S.role || ''); } catch (e) { /* ignoré */ } }

  /* ---------- Connexion ---------- */
  function login() {
    const plates = ['p1', 'e1', 'd1', 'g8', 'l1', 'd3', 'p7'].map((id) => T.dishes[id]);
    return '<main class="login">' +
      '<section class="login-art" aria-hidden="true"><div class="table-top">' + plates.map((d, k) => '<div class="lp lp' + k + '">' + T.plate(d) + '</div>').join('') + '</div>' +
      '<div class="login-cap">' + T.logo(true) + '<p>Restauration collective pour les casernes, établissements scolaires et administrations.</p></div></section>' +
      '<section class="login-form"><form id="login-form" novalidate>' +
      '<h1>Connexion</h1><p class="sub">Accédez à vos menus et à vos commandes.</p>' +
      '<div class="field"><label for="lg-email">Adresse e-mail</label><input id="lg-email" type="email" autocomplete="username" placeholder="prenom.nom@exemple.fr"></div>' +
      '<div class="field"><div class="lbl-row"><label for="lg-pass">Mot de passe</label><a href="#connexion" class="small" data-act="forgot">Mot de passe oublié ?</a></div><input id="lg-pass" type="password" autocomplete="current-password"></div>' +
      '<p class="form-err" id="lg-err" role="alert" hidden></p>' +
      '<button class="btn primary block lg" type="submit">Se connecter</button>' +
      '<p class="small muted center">Pas encore de compte ? <a href="#connexion" data-act="forgot">Demander un accès</a> à votre établissement.</p>' +
      '<div class="demo"><p>Maquette : entrez directement dans un espace</p><div class="demo-row">' +
      '<button type="button" class="demo-btn" data-act="enter" data-role="client"><span class="av">CL</span><span><b>Camille Laurent</b><small>Convive · CSP Bellerive</small></span>' + i('right', 16) + '</button>' +
      '<button type="button" class="demo-btn" data-act="enter" data-role="gestion"><span class="av g">SM</span><span><b>Sophie Marchand</b><small>Gestionnaire · Tablée</small></span>' + i('right', 16) + '</button>' +
      '</div></div></form></section></main>';
  }
  T.act.enter = (el) => { S.role = el.dataset.role; saveRole(); T.go(S.role === 'gestion' ? 'gestion-accueil' : 'client-accueil'); };
  T.act.forgot = (el, e) => { e.preventDefault(); T.toast('Fonction de démonstration : un lien de réinitialisation serait envoyé par e-mail.', 'info'); };
  T.act.logout = () => { S.role = null; saveRole(); location.hash = 'connexion'; };
  T.act.switch = () => { T.go(S.role === 'gestion' ? 'client-accueil' : 'gestion-accueil'); };
  document.addEventListener('submit', (e) => {
    if (e.target.id !== 'login-form') return;
    e.preventDefault();
    const em = document.getElementById('lg-email'), pw = document.getElementById('lg-pass'), err = document.getElementById('lg-err');
    [em, pw].forEach((x) => x.classList.remove('invalid'));
    let msg = '';
    if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(em.value.trim())) { msg = 'Saisissez une adresse e-mail valide.'; em.classList.add('invalid'); }
    else if (pw.value.length < 4) { msg = 'Saisissez votre mot de passe.'; pw.classList.add('invalid'); }
    if (msg) { err.textContent = msg; err.hidden = false; return; }
    S.role = /tablee|gestion|admin/.test(em.value) ? 'gestion' : 'client'; saveRole();
    T.go(S.role === 'gestion' ? 'gestion-accueil' : 'client-accueil');
  });

  /* ---------- Coquille client ---------- */
  function clientShell(r, content) {
    const me = T.me, e = T.etab(me.etab);
    const nb = S.basket.length;
    const unread = T.notifications.filter((n) => !n.lu).length;
    const nav = [['client-accueil', 'Accueil', 'home'], ['client-menus', 'Menus', 'cal'], ['client-commandes', 'Mes commandes', 'list'], ['client-compte', 'Mon compte', 'user']];
    const cur = r === 'client-jour' ? 'client-menus' : r === 'client-panier' ? '' : r;
    return '<a class="skip" href="#page">Aller au contenu</a><header class="c-top"><div class="c-top-in">' +
      '<a href="#client-accueil" class="brand">' + T.logo() + '</a>' +
      '<nav class="c-nav" aria-label="Navigation principale">' + nav.slice(0, 3).map(([k, l]) => '<a href="#' + k + '" class="' + (cur === k ? 'on' : '') + '"' + (cur === k ? ' aria-current="page"' : '') + '>' + l + '</a>').join('') + '</nav>' +
      '<div class="c-tools"><span class="c-etab">' + i('pin', 15) + esc(e.court) + '</span>' +
      '<button class="icon-btn" data-act="notifs" aria-label="Notifications' + (unread ? ', ' + unread + ' non lues' : '') + '">' + i('bell') + (unread ? '<span class="dot"></span>' : '') + '</button>' +
      '<button class="basket-btn' + (nb ? ' full' : '') + '" data-go="client-panier" aria-label="Ma commande, ' + nb + ' repas">' + i('bag') + '<span>Ma commande</span>' + (nb ? '<b>' + nb + '</b>' : '') + '</button>' +
      '<button class="avatar" data-act="user-menu" aria-label="Menu du compte">' + T.initiales(me) + '</button></div></div></header>' +
      '<main id="page" class="c-page">' + content + '</main>' +
      '<nav class="tabbar" aria-label="Navigation">' + nav.map(([k, l, ic]) => '<a href="#' + k + '" class="' + (cur === k ? 'on' : '') + '">' + i(ic, 22) + '<span>' + l.replace('Mes commandes', 'Commandes').replace('Mon compte', 'Compte') + '</span></a>').join('') + '</nav>' +
      '<footer class="c-foot"><span>' + T.logo() + '</span><span>Une question sur un repas ? Cuisine centrale : 04 73 00 00 00, du lundi au vendredi de 8 h à 16 h.</span><span class="muted">Maquette, données fictives</span></footer>';
  }
  T.act['user-menu'] = (el) => popover(el, '<div class="pop-head"><b>' + esc(T.me.prenom + ' ' + T.me.nom) + '</b><small>' + esc(T.me.email) + '</small></div><a href="#client-compte">' + i('user', 16) + 'Mon compte</a><a href="#client-commandes">' + i('list', 16) + 'Mes commandes</a><button data-act="switch">' + i('swap', 16) + 'Voir l\'espace gestionnaire</button><button data-act="logout">' + i('logout', 16) + 'Se déconnecter</button>');
  T.act.notifs = (el) => {
    popover(el, '<div class="pop-head row"><b>Notifications</b><button class="tlink" data-act="read-all">Tout marquer comme lu</button></div>' + T.notifications.map((n) => '<div class="notif' + (n.lu ? '' : ' unread') + '"><span class="n-ic ' + n.type + '">' + i(n.type === 'alerte' ? 'alert' : n.type === 'ok' ? 'check' : 'cal', 15) + '</span><div><b>' + esc(n.titre) + '</b><p>' + esc(n.texte) + '</p><small>' + f.jour(n.at) + '</small></div></div>').join(''), 'wide');
  };
  T.act['read-all'] = () => { T.notifications.forEach((n) => (n.lu = true)); closePop(); T.render(false); T.toast('Notifications marquées comme lues'); };

  /* ---------- Coquille gestionnaire ---------- */
  function gestionShell(r, content) {
    const todo = T.orders.filter((o) => o.statut === 'attente').length;
    const cur = r === 'gestion-etablissement' ? 'gestion-etablissements' : r;
    const grp = [
      ['Pilotage', [['gestion-accueil', 'Tableau de bord', 'chart']]],
      ['Activité', [['gestion-commandes', 'Commandes', 'ticket', todo], ['gestion-menus', 'Menus', 'cal']]],
      ['Référentiels', [['gestion-etablissements', 'Établissements', 'building'], ['gestion-utilisateurs', 'Utilisateurs', 'users']]]
    ];
    const m = T.manager;
    return '<a class="skip" href="#page">Aller au contenu</a><div class="g-wrap"><aside class="g-side" id="g-side"><div class="g-brand"><a href="#gestion-accueil">' + T.logo(true) + '</a><span>Gestion</span></div>' +
      grp.map(([t, items]) => '<div class="g-grp"><p>' + t + '</p>' + items.map(([k, l, ic, b]) => '<a href="#' + k + '" class="' + (cur === k ? 'on' : '') + '"' + (cur === k ? ' aria-current="page"' : '') + '>' + i(ic, 18) + '<span>' + l + '</span>' + (b ? '<em>' + f.n(b) + '</em>' : '') + '</a>').join('') + '</div>').join('') +
      '<div class="g-me"><span class="av g">' + T.initiales(m) + '</span><div><b>' + esc(m.prenom + ' ' + m.nom) + '</b><small>' + esc(m.fonction) + '</small></div></div>' +
      '<div class="g-foot"><button data-act="switch">' + i('swap', 16) + 'Espace client</button><button data-act="logout">' + i('logout', 16) + 'Déconnexion</button></div></aside>' +
      '<div class="g-main"><header class="g-top"><button class="icon-btn burger" data-act="side" aria-label="Ouvrir le menu">' + i('menu') + '</button>' +
      '<label class="g-search">' + i('search', 16) + '<input id="g-q" type="search" placeholder="Rechercher un convive, une commande, un plat…" data-on="gsearch" autocomplete="off"></label>' +
      '<span class="g-date">' + f.jourLong(T.TODAY).replace(/^./, (c) => c.toUpperCase()) + '</span></header>' +
      '<main id="page" class="g-page">' + content + '</main></div></div><div class="side-scrim" data-act="side"></div>';
  }
  T.act.side = () => document.body.classList.toggle('side-open');
  T.on.gsearch = (el, e) => {
    if (e.type !== 'keydown' || e.key !== 'Enter') return;
    const q = el.value.trim(); if (!q) return;
    S.ui.ord = { ...S.ui.ord, q, page: 1, day: 'semaine' }; T.go('gestion-commandes');
  };

  /* ---------- Popover ---------- */
  function popover(anchor, html, cls = '') {
    closePop();
    const p = document.createElement('div'); p.className = 'pop ' + cls; p.id = 'pop'; p.innerHTML = html;
    document.body.appendChild(p);
    const r = anchor.getBoundingClientRect();
    p.style.top = r.bottom + window.scrollY + 8 + 'px';
    p.style.right = Math.max(12, document.documentElement.clientWidth - r.right) + 'px';
    setTimeout(() => document.addEventListener('click', outside), 0);
  }
  function outside(e) { const p = document.getElementById('pop'); if (p && !p.contains(e.target)) closePop(); else if (p && e.target.closest('a,[data-act]')) setTimeout(closePop, 0); }
  function closePop() { const p = document.getElementById('pop'); if (p) p.remove(); document.removeEventListener('click', outside); }
  T.closePop = closePop;

  /* ---------- Délégation ---------- */
  document.addEventListener('click', (e) => {
    const g = e.target.closest('[data-go]');
    if (g) { e.preventDefault(); if (g.dataset.day) S.ui.day = g.dataset.day; if (g.dataset.service) S.ui.service = g.dataset.service; if (g.dataset.etab) S.ui.etab = g.dataset.etab; document.body.classList.remove('side-open'); T.closeModal(); T.go(g.dataset.go); return; }
    const a = e.target.closest('[data-act]');
    if (a && T.act[a.dataset.act]) { if (a.tagName === 'A') e.preventDefault(); T.act[a.dataset.act](a, e); }
    if (e.target.closest('.g-side a')) document.body.classList.remove('side-open');
  });
  ['input', 'change', 'keydown'].forEach((type) => document.addEventListener(type, (e) => {
    const el = e.target.closest && e.target.closest('[data-on]');
    if (el && T.on[el.dataset.on]) T.on[el.dataset.on](el, e);
  }));
  T.act['close-modal'] = () => T.closeModal();
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') { T.closeModal(); closePop(); document.body.classList.remove('side-open'); } });
  /* Libellés des cellules pour les tableaux empilés sur mobile */
  const stackObserver = new MutationObserver(() => {
    for (const c of document.querySelectorAll('.stack td:not([data-l])')) { let k = 0, p = c; while ((p = p.previousElementSibling)) k += p.colSpan; const h = c.closest('table').querySelector('thead tr'); c.dataset.l = h && h.cells[k] ? h.cells[k].textContent : ''; }
  });
  stackObserver.observe(document.getElementById('app'), { childList: true, subtree: true });
  window.addEventListener('hashchange', () => { closePop(); T.closeModal(); render(true); });
  window.addEventListener('DOMContentLoaded', () => render(true));
})();
