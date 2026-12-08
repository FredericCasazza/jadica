/* Tablée — espace gestionnaire. */
(function () {
  const T = window.T;
  const { i, esc, f } = T;
  const { ymd, addDays, parse } = T.date;
  T.pages = T.pages || {}; T.act = T.act || {}; T.on = T.on || {}; T.afters = T.afters || {};
  const S = () => T.S;
  const U = () => T.S.ui;
  const week = (w) => Array.from({ length: 7 }, (_, k) => ymd(addDays(parse(w), k)));
  const cap = (s) => s.charAt(0).toUpperCase() + s.slice(1);
  const live = (o) => o.statut !== 'annulee';
  const sumQ = (a) => a.reduce((n, o) => n + o.qty, 0);
  const inWeek = (o, w) => o.date >= w && o.date <= ymd(addDays(parse(w), 6));
  const actifs = () => T.etabs.filter((e) => e.actif);
  const head = (title, sub, right = '') => '<div class="g-head"><div><h1>' + title + '</h1>' + (sub ? '<p class="muted">' + sub + '</p>' : '') + '</div>' + (right ? '<div class="tools">' + right + '</div>' : '') + '</div>';
  const DOW = ['L', 'M', 'M', 'J', 'V', 'S', 'D'];
  const joursTxt = (j) => (j.length === 7 ? '7 j/7' : j.length === 5 && j[4] === 5 && j[0] === 1 ? 'lun.–ven.' : j.map((d) => DOW[d - 1]).join(' '));
  const pager = (n, page, per, act) => { const pages = Math.max(1, Math.ceil(n / per)); return '<div class="pager"><span class="muted">' + (n ? ((page - 1) * per + 1) + '–' + Math.min(n, page * per) + ' sur ' + f.n(n) : '0 résultat') + '</span><div><button class="icon-btn" data-act="' + act + '" data-p="' + (page - 1) + '" ' + (page <= 1 ? 'disabled' : '') + ' aria-label="Page précédente">' + i('left', 16) + '</button><span>' + page + ' / ' + pages + '</span><button class="icon-btn" data-act="' + act + '" data-p="' + (page + 1) + '" ' + (page >= pages ? 'disabled' : '') + ' aria-label="Page suivante">' + i('right', 16) + '</button></div></div>'; };

  /* ================= Tableau de bord ================= */
  T.pages['gestion-accueil'] = () => {
    const W0 = T.W0, Wp = ymd(addDays(parse(W0), -7)), Wn = ymd(addDays(parse(W0), 7));
    const cur = T.orders.filter((o) => inWeek(o, W0) && live(o));
    const tot = sumQ(cur);
    const prevH = T.history[T.history.length - 1]; const prev = prevH.dej + prevH.din;
    const sample = tot;
    const open = T.orders.some((o) => inWeek(o, W0) && T.deadline(o.etab, o.date, o.service) > Date.now());
    const todo = T.orders.filter((o) => o.statut === 'attente');
    const pubCur = T.meals.filter((m) => inWeek(m, W0));
    const nextMeals = T.meals.filter((m) => inWeek(m, Wn));
    const drafts = nextMeals.filter((m) => !m.published);
    const today = T.orders.filter((o) => o.date === T.TODAY && live(o));
    const tomorrow = ymd(addDays(new Date(), 1));
    const prodDay = today.length ? T.TODAY : tomorrow;
    const prod = T.orders.filter((o) => o.date === prodDay && o.service === 'dej' && live(o));
    const byEtab = actifs().map((e) => ({ e, n: sumQ(prod.filter((o) => o.etab === e.id)) })).filter((x) => x.n).sort((a, b) => b.n - a.n);
    const maxE = Math.max(1, ...byEtab.map((x) => x.n));

    // Échéances : clôtures dans les 48 h, brouillons, contrats
    const soon = [];
    actifs().forEach((e) => Object.keys(e.services).forEach((s) => {
      for (let k = 0; k < 4; k++) {
        const d = ymd(addDays(new Date(), k)); const m = T.mealFor(e.id, d, s); if (!m) continue;
        const dl = T.deadline(e.id, d, s); const ms = dl - Date.now();
        if (ms > 0 && ms < 48 * 36e5) soon.push({ at: dl, titre: 'Clôture ' + e.court, sub: T.SERVICES[s].nom + ' du ' + f.jour(d) + ' · ' + f.n(sumQ(T.orders.filter((o) => o.meal === m.id && o.etab === e.id && live(o)))) + ' plateaux commandés', tone: ms < 6 * 36e5 ? 'e-hot' : '' });
      }
    }));
    soon.sort((a, b) => a.at - b.at);
    const ech = soon.slice(0, 4).map((x) => '<li class="' + x.tone + '"><span class="ech-t">' + f.relatif(x.at) + '</span><div><b>' + esc(x.titre) + '</b><small>' + x.sub + '</small></div></li>').join('') +
      (drafts.length ? '<li class="e-warn"><span class="ech-t">jeudi</span><div><b>' + drafts.length + ' menus scolaires en brouillon</b><small>Semaine ' + f.semaine(Wn) + ' · à publier avant jeudi midi</small></div><a class="tlink" href="#gestion-menus" data-act="menus-goto" data-w="' + Wn + '" data-g="scolaire">Ouvrir</a></li>' : '') +
      T.etabs.filter((e) => e.actif && (parse(e.fin) - Date.now()) < 90 * 864e5).map((e) => '<li class="e-warn"><span class="ech-t">' + f.date(e.fin) + '</span><div><b>Fin de contrat · ' + esc(e.court) + '</b><small>Marché ' + e.marche + ' · renouvellement à préparer</small></div><button class="tlink" data-go="gestion-etablissement" data-etab="' + e.id + '">Fiche</button></li>').join('');

    const kpi = (l, v, sub, go, tone = '') => '<' + (go ? 'button data-go="' + go + '"' : 'div') + ' class="kpi ' + tone + '"><span class="k-l">' + l + '</span><b class="k-v">' + v + '</b><span class="k-s">' + sub + '</span></' + (go ? 'button' : 'div') + '>';
    return head(f.n(sample) + ' repas commandés cette semaine', 'Semaine ' + f.semaine(W0) + ' · ' + f.n(prev) + ' repas servis la semaine dernière' + (open ? ' · commandes encore ouvertes pour les prochains jours' : ''), '<button class="btn ghost" data-go="gestion-menus">' + i('cal', 16) + 'Menus</button><button class="btn primary" data-go="gestion-commandes">' + i('ticket', 16) + 'Commandes à valider</button>') +
      '<div class="kpis">' + kpi('Commandes à valider', f.n(todo.length), 'en attente de la cuisine', 'gestion-commandes', todo.length ? 'accent' : '') + kpi('Plateaux aujourd\'hui', f.n(sumQ(today)), 'tous services confondus', 'gestion-commandes') + kpi('Établissements actifs', actifs().length + '<small> / ' + T.etabs.length + '</small>', (() => { const n = actifs().filter((e) => parse(e.fin) - Date.now() < 90 * 864e5).length; return n ? f.plur(n, 'contrat') + ' à renouveler' : 'contrats à jour'; })(), 'gestion-etablissements') + kpi('Menus publiés', pubCur.filter((m) => m.published).length + '<small> / ' + pubCur.length + '</small>', drafts.length + ' brouillons la semaine prochaine', 'gestion-menus') + '</div>' +
      '<div class="dash"><section class="panel chart-panel"><div class="p-head"><h2>Repas servis par semaine</h2><div class="legend-i"><span class="sw1"></span>Déjeuner<span class="sw2"></span>Dîner<span class="sw3"></span>Semaine en cours</div></div><div class="fig" id="fig-weeks"><svg></svg></div><p class="small muted">Creux de la semaine du ' + f.jour(T.history[3].week) + ' : vacances de la Toussaint, établissements scolaires fermés.</p></section>' +
      '<section class="panel"><div class="p-head"><h2>Prochaines échéances</h2></div><ul class="ech">' + (ech || '<li><div><b>Rien d\'urgent</b><small>Aucune clôture dans les 48 prochaines heures.</small></div></li>') + '</ul></section>' +
      '<section class="panel kitchen"><div class="p-head"><h2>Déjeuner ' + (prodDay === T.TODAY ? 'd\'aujourd\'hui' : 'de demain') + '</h2><button class="tlink" data-act="to-synth" data-d="' + prodDay + '">Fiche de production' + i('right', 14) + '</button></div><p class="big-n">' + f.n(sumQ(prod)) + '<small> plateaux · ' + byEtab.length + ' sites</small></p><div class="bars">' + byEtab.map((x) => '<div class="bar-row"><span>' + esc(x.e.court) + '</span><div class="bar"><i style="width:' + (x.n / maxE) * 100 + '%"></i></div><b>' + x.n + '</b></div>').join('') + '</div></section>' +
      '<section class="panel"><div class="p-head"><h2>Plats les plus choisis cette semaine</h2></div>' + topDishes(cur) + '</section></div>';
  };
  function topDishes(list) {
    const c = {}; list.forEach((o) => o.dishes.forEach((id) => { if (T.dishes[id].cat === 'plat') c[id] = (c[id] || 0) + o.qty; }));
    const top = Object.entries(c).sort((a, b) => b[1] - a[1]).slice(0, 5); const tot = Object.values(c).reduce((a, b) => a + b, 0) || 1;
    return '<ol class="top">' + top.map(([id, n]) => '<li><span class="tl-pic">' + T.plate(T.dishes[id]) + '</span><span class="top-n">' + esc(T.dishes[id].nom) + '</span><b>' + Math.round((n / tot) * 100) + ' %</b></li>').join('') + '</ol>';
  }
  T.afters['gestion-accueil'] = () => {
    const box = document.getElementById('fig-weeks'); if (!box) return;
    const s = box.querySelector('svg');
    const cur = T.orders.filter((o) => inWeek(o, T.W0) && live(o));
    const data = T.history.concat([{ week: T.W0, dej: sumQ(cur.filter((o) => o.service === 'dej')), din: sumQ(cur.filter((o) => o.service === 'din')), cur: true }]);
    const top = Math.max(...data.map((d) => d.dej + d.din));
    const step = top > 6000 ? 2000 : top > 3000 ? 1000 : 500;
    const max = Math.ceil((top * 1.08) / step) * step;
    const ticks = []; for (let v = 0; v <= max; v += step) ticks.push(v);
    const draw = () => {
      const W = s.clientWidth, H = s.clientHeight; if (!W) return;
      const m = { l: 52, r: 8, t: 22, b: 28 }; const iw = W - m.l - m.r, ih = H - m.t - m.b;
      const bw = iw / data.length; const y = (v) => m.t + ih - (v / max) * ih;
      let g = '';
      ticks.forEach((v) => { g += '<line x1="' + m.l + '" x2="' + (W - m.r) + '" y1="' + y(v) + '" y2="' + y(v) + '" class="grid"/><text x="' + (m.l - 8) + '" y="' + (y(v) + 4) + '" text-anchor="end" class="ax">' + f.n(v) + '</text>'; });
      data.forEach((d, k) => {
        const x = m.l + k * bw + bw * 0.18, w = bw * 0.64;
        g += '<rect x="' + x + '" y="' + y(d.dej) + '" width="' + w + '" height="' + (ih - (y(0) - y(d.dej)) < 0 ? 0 : y(0) - y(d.dej)) + '" class="' + (d.cur ? 'b-cur' : 'b-dej') + '"/>';
        g += '<rect x="' + x + '" y="' + y(d.dej + d.din) + '" width="' + w + '" height="' + (y(d.dej) - y(d.dej + d.din)) + '" class="' + (d.cur ? 'b-cur2' : 'b-din') + '"/>';
        if (W > 520 || k % 2 === 0 || d.cur) g += '<text x="' + (x + w / 2) + '" y="' + (H - 8) + '" text-anchor="middle" class="ax' + (d.cur ? ' strong' : '') + '">' + (d.cur ? 'Cette sem.' : f.num(d.week) + ' ' + f.mois(d.week)) + '</text>';
        if (d.cur) g += '<text x="' + (x + w / 2) + '" y="' + (y(d.dej + d.din) - 6) + '" text-anchor="middle" class="val">' + f.n(d.dej + d.din) + '</text>';
      });
      s.innerHTML = g;
    };
    const ro = new ResizeObserver(draw); ro.observe(s);
  };
  T.act['to-synth'] = (el) => { const o = U().ord; o.day = el.dataset.d; o.service = 'dej'; U().ordTab = 'synthese'; T.go('gestion-commandes'); };

  /* ================= Établissements ================= */
  function etabStats(e) {
    const w = T.orders.filter((o) => o.etab === e.id && inWeek(o, T.W0));
    const days = new Set(w.map((o) => o.date)).size || 1;
    const k = 1;
    return { couverts: Math.round((sumQ(w.filter(live)) * k) / days), annul: w.length ? Math.round((w.filter((o) => o.statut === 'annulee').length / w.length) * 1000) / 10 : 0, commandes: Math.round(w.filter(live).length * k) };
  }
  T.pages['gestion-etablissements'] = () => {
    const u = U(); const q = u.etabQ.toLowerCase();
    const list = T.etabs.filter((e) => (!q || (e.nom + e.ville + e.contact).toLowerCase().includes(q)) && (!u.etabType || e.type === u.etabType) && (!u.etabSt || (u.etabSt === 'on' ? e.actif : !e.actif)));
    const rows = list.map((e) => {
      const s = etabStats(e); const days = (parse(e.fin) - Date.now()) / 864e5;
      return '<tr class="row-link" data-go="gestion-etablissement" data-etab="' + e.id + '" tabindex="0"><td><b>' + esc(e.nom) + '</b><small class="muted d-block">' + esc(e.ville) + '</small></td><td>' + T.TYPES[e.type] + '</td><td>' + Object.keys(e.services).map((k) => '<span class="svc">' + T.SERVICES[k].court + ' <small>' + joursTxt(e.services[k].jours) + '</small></span>').join('') + '</td><td class="num">' + e.delai + ' h</td><td class="num">' + (e.actif ? f.n(s.couverts) : '–') + '</td><td class="num">' + f.prix(e.tarif) + '</td><td class="nowrap' + (e.actif && days < 90 ? ' hot-txt' : '') + '">' + f.date(e.fin) + (e.actif && days < 90 ? ' ' + i('alert', 14) : '') + '</td><td>' + (e.actif ? T.chip('Actif', 'green') : T.chip('Inactif', 'muted')) + '</td></tr>';
    }).join('');
    return head('Établissements', actifs().length + ' sous contrat actif · ' + f.n(actifs().reduce((a, e) => a + e.users, 0)) + ' convives inscrits', '<button class="btn primary" data-act="new-etab">' + i('plus', 16) + 'Nouvel établissement</button>') +
      '<div class="filters"><label class="search">' + i('search', 16) + '<input type="search" placeholder="Nom, ville, contact…" value="' + esc(u.etabQ) + '" data-on="etabq" id="etab-q"></label>' +
      '<select data-on="etabtype" aria-label="Type"><option value="">Tous les types</option>' + Object.entries(T.TYPES).map(([k, l]) => '<option value="' + k + '"' + (u.etabType === k ? ' selected' : '') + '>' + l + '</option>').join('') + '</select>' +
      '<div class="seg">' + [['', 'Tous'], ['on', 'Actifs'], ['off', 'Inactifs']].map(([k, l]) => '<button class="' + ((u.etabSt || '') === k ? 'on' : '') + '" data-act="etabst" data-v="' + k + '">' + l + '</button>').join('') + '</div></div>' +
      (list.length ? '<div class="panel flush scroll"><table class="tbl dense stack"><thead><tr><th>Établissement</th><th>Type</th><th>Services</th><th class="num">Délai</th><th class="num">Couverts / jour</th><th class="num">Tarif</th><th>Fin de contrat</th><th>Statut</th></tr></thead><tbody>' + rows + '</tbody></table></div>'
        : T.empty('search', 'Aucun établissement ne correspond', 'Modifiez la recherche ou les filtres.', '<button class="btn ghost" data-act="etab-clear">Réinitialiser les filtres</button>'));
  };
  T.on.etabq = (el) => { U().etabQ = el.value; T.refresh(); const x = document.getElementById('etab-q'); x.focus(); x.setSelectionRange(x.value.length, x.value.length); };
  T.on.etabtype = (el, e) => { if (e.type === 'change') { U().etabType = el.value; T.refresh(); } };
  T.act.etabst = (el) => { U().etabSt = el.dataset.v; T.refresh(); };
  T.act['etab-clear'] = () => { Object.assign(U(), { etabQ: '', etabType: '', etabSt: '' }); T.refresh(); };
  document.addEventListener('keydown', (e) => { if (e.key === 'Enter' && e.target.matches('tr.row-link')) e.target.click(); });

  T.act['new-etab'] = () => {
    T.modal('<form id="ne-form" novalidate><div class="m-head"><h2>Nouvel établissement</h2><button type="button" class="x" data-act="close-modal" aria-label="Fermer">' + i('x') + '</button></div><div class="m-body form-grid">' +
      '<div class="field span2"><label for="ne-nom">Nom de l\'établissement <span class="req">*</span></label><input id="ne-nom" placeholder="Ex. Lycée Blaise-Pascal"></div>' +
      '<div class="field"><label for="ne-type">Type</label><select id="ne-type">' + Object.entries(T.TYPES).map(([k, l]) => '<option value="' + k + '">' + l + '</option>').join('') + '</select></div>' +
      '<div class="field"><label for="ne-ville">Ville <span class="req">*</span></label><input id="ne-ville"></div>' +
      '<div class="field span2"><label for="ne-contact">Référent sur site</label><input id="ne-contact" placeholder="Nom et fonction"></div>' +
      '<fieldset class="field span2"><legend>Services assurés</legend><div class="checks inline"><label class="check"><input type="checkbox" id="ne-dej" checked><span>Déjeuner</span></label><label class="check"><input type="checkbox" id="ne-din"><span>Dîner</span></label></div></fieldset>' +
      '<div class="field"><label for="ne-delai">Délai de commande</label><select id="ne-delai"><option value="24">24 h avant le service</option><option value="48" selected>48 h avant le service</option><option value="72">72 h avant le service</option></select></div>' +
      '<div class="field"><label for="ne-tarif">Tarif du plateau (€) <span class="req">*</span></label><input id="ne-tarif" inputmode="decimal" placeholder="4,50"></div>' +
      '<div class="field"><label for="ne-cap">Capacité par service</label><input id="ne-cap" type="number" min="1" value="100"></div>' +
      '<p class="form-err span2" id="ne-err" hidden></p></div><div class="m-foot"><button type="button" class="btn ghost" data-act="close-modal">Annuler</button><button class="btn primary" type="submit">Créer l\'établissement</button></div></form>', { drawer: true });
  };
  document.addEventListener('submit', (ev) => {
    if (ev.target.id !== 'ne-form') return; ev.preventDefault();
    const v = (id) => document.getElementById(id).value.trim(); const err = document.getElementById('ne-err');
    const bad = []; if (!v('ne-nom')) bad.push('ne-nom'); if (!v('ne-ville')) bad.push('ne-ville');
    const tarif = parseFloat(v('ne-tarif').replace(',', '.')); if (!(tarif > 0 && tarif < 30)) bad.push('ne-tarif');
    if (!document.getElementById('ne-dej').checked && !document.getElementById('ne-din').checked) bad.push('ne-dej');
    document.querySelectorAll('#ne-form .invalid').forEach((x) => x.classList.remove('invalid'));
    if (bad.length) { bad.forEach((id) => document.getElementById(id).classList.add('invalid')); err.textContent = bad.includes('ne-tarif') ? 'Indiquez un tarif valide, par exemple 4,50.' : bad.includes('ne-dej') ? 'Sélectionnez au moins un service.' : 'Renseignez les champs obligatoires.'; err.hidden = false; return; }
    const id = 'n' + Date.now().toString(36);
    const services = {}; if (document.getElementById('ne-dej').checked) services.dej = { jours: [1, 2, 3, 4, 5], heure: '12:00' }; if (document.getElementById('ne-din').checked) services.din = { jours: [1, 2, 3, 4, 5], heure: '19:00' };
    const fin = ymd(addDays(new Date(), 365 * 3));
    T.etabs.unshift({ id, nom: v('ne-nom'), court: v('ne-nom').slice(0, 22), type: v('ne-type'), groupe: v('ne-type') === 'caserne' ? 'secours' : v('ne-type') === 'admin' ? 'admin' : 'scolaire', ville: v('ne-ville'), adresse: v('ne-ville'), contact: v('ne-contact') || 'À renseigner', tel: '', mail: '', services, delai: +v('ne-delai'), capacite: +v('ne-cap') || 100, tarif, retrait: ['place'], marche: 'À attribuer', debut: T.TODAY, fin, volume: 0, actif: true, users: 0 });
    T.closeModal(); U().etab = id; U().eTab = 'fonctionnement'; T.go('gestion-etablissement'); T.toast('Établissement créé. Complétez son paramétrage.');
  });

  /* ---------- Fiche ---------- */
  T.pages['gestion-etablissement'] = () => {
    const e = T.etab(U().etab) || T.etabs[0]; U().etab = e.id;
    const tab = U().eTab || 'apercu';
    const s = etabStats(e);
    const tabs = [['apercu', 'Vue d\'ensemble'], ['contrat', 'Contrat'], ['fonctionnement', 'Fonctionnement'], ['utilisateurs', 'Utilisateurs']];
    let body = '';
    if (tab === 'apercu') {
      const slots = [];
      for (let k = 0; k < 6 && slots.length < 5; k++) { const d = ymd(addDays(new Date(), k)); Object.keys(e.services).forEach((sv) => { const m = T.mealFor(e.id, d, sv); if (m && T.serviceStart(e.id, d, sv) > Date.now()) slots.push({ d, sv, m }); }); }
      body = '<div class="kpis sm">' + [['Couverts / jour', f.n(s.couverts)], ['Commandes cette semaine', f.n(s.commandes)], ['Taux d\'annulation', String(s.annul).replace('.', ',') + ' %'], ['Convives inscrits', f.n(e.users)]].map(([l, v]) => '<div class="kpi"><span class="k-l">' + l + '</span><b class="k-v">' + v + '</b></div>').join('') + '</div>' +
        '<div class="fiche-grid"><section class="panel"><div class="p-head"><h2>Prochains services</h2><button class="tlink" data-act="etab-orders">Toutes les commandes' + i('right', 14) + '</button></div><table class="tbl"><thead><tr><th>Service</th><th>Clôture</th><th class="num">Plateaux</th><th>Menu</th></tr></thead><tbody>' +
        (slots.slice(0, 5).map(({ d, sv, m }) => { const dl = T.deadline(e.id, d, sv); return '<tr><td><b>' + cap(f.jour(d)) + '</b> · ' + T.SERVICES[sv].nom + '</td><td class="nowrap ' + (dl < Date.now() ? 'muted' : 'hot-txt') + '">' + (dl < Date.now() ? 'Close' : f.relatif(dl)) + '</td><td class="num">' + f.n(sumQ(T.orders.filter((o) => o.meal === m.id && o.etab === e.id && live(o)))) + '</td><td>' + (m.published ? T.chip('Publié', 'green') : T.chip('Brouillon', 'ochre')) + '</td></tr>'; }).join('') || '<tr><td colspan="4" class="muted">Aucun service planifié.</td></tr>') + '</tbody></table></section>' +
        '<section class="panel"><div class="p-head"><h2>Contact sur site</h2></div><dl class="contact"><div>' + i('user', 16) + '<span>' + esc(e.contact) + '</span></div><div>' + i('phone', 16) + '<span>' + esc(e.tel || '–') + '</span></div><div>' + i('mail', 16) + '<span>' + esc(e.mail || '–') + '</span></div><div>' + i('pin', 16) + '<span>' + esc(e.adresse) + '</span></div></dl>' +
        '<h3 class="h3">Fonctionnement</h3><ul class="plain">' + Object.keys(e.services).map((k) => '<li>' + T.SERVICES[k].nom + ' à ' + e.services[k].heure.replace(':', ' h ') + ', ' + joursTxt(e.services[k].jours) + '</li>').join('') + '<li>Commande jusqu\'à ' + e.delai + ' h avant le service</li><li>Capacité : ' + e.capacite + ' plateaux par service</li></ul></section></div>';
    } else if (tab === 'contrat') {
      const days = Math.round((parse(e.fin) - Date.now()) / 864e5);
      body = '<form class="panel form-panel" id="ct-form" novalidate><div class="form-grid three"><div class="field"><label for="ct-num">N° de marché</label><input id="ct-num" value="' + esc(e.marche) + '"></div><div class="field"><label for="ct-type">Nature</label><select id="ct-type"><option>Marché public à bons de commande</option><option>Convention de prestation</option><option>Accord-cadre</option></select></div><div class="field"><label for="ct-ref">Référent client</label><input id="ct-ref" value="' + esc(e.contact) + '"></div>' +
        '<div class="field"><label for="ct-debut">Début</label><input id="ct-debut" type="date" value="' + e.debut + '"></div><div class="field"><label for="ct-fin">Fin</label><input id="ct-fin" type="date" value="' + e.fin + '"><small class="' + (days < 90 ? 'hot-txt' : 'muted') + '">' + (days < 0 ? 'Contrat échu' : 'Échéance dans ' + f.plur(days, 'jour')) + '</small></div><div class="field"><label for="ct-recond">Reconduction</label><select id="ct-recond"><option>Tacite, 1 an</option><option>Expresse</option><option>Aucune</option></select></div>' +
        '<div class="field"><label for="ct-tarif">Prix du plateau HT (€)</label><input id="ct-tarif" inputmode="decimal" value="' + String(e.tarif.toFixed(2)).replace('.', ',') + '"></div><div class="field"><label for="ct-vol">Volume annuel estimé</label><input id="ct-vol" type="number" value="' + e.volume + '"><small class="muted">repas par an</small></div><div class="field"><label>Montant annuel estimé</label><p class="calc">' + f.prix(e.volume * e.tarif).replace(',00', '') + ' HT</p></div></div>' +
        '<div class="form-foot"><p class="form-err" id="ct-err" hidden></p><button class="btn primary" type="submit">Enregistrer le contrat</button></div></form>';
    } else if (tab === 'fonctionnement') {
      const ex = Object.keys(e.services)[0] || 'dej';
      body = '<form class="panel form-panel" id="fn-form" novalidate>' +
        ['dej', 'din'].map((k) => { const sv = e.services[k]; return '<fieldset class="svc-set' + (sv ? '' : ' off') + '"><legend><label class="switch"><input type="checkbox" id="fn-' + k + '"' + (sv ? ' checked' : '') + ' data-on="fn-svc"><span class="sw"></span><span><b>' + T.SERVICES[k].nom + '</b></span></label></legend><div class="svc-body"><div class="field"><span class="lbl">Jours de service</span><div class="days">' + DOW.map((d, n) => '<label class="day-chk"><input type="checkbox" name="fn-' + k + '-j" value="' + (n + 1) + '"' + (sv && sv.jours.includes(n + 1) ? ' checked' : '') + '><span title="' + T.JOURS[n + 1] + '">' + d + '</span></label>').join('') + '</div></div><div class="field"><label for="fn-' + k + '-h">Heure de service</label><input type="time" id="fn-' + k + '-h" value="' + (sv ? sv.heure : k === 'dej' ? '12:00' : '19:00') + '" data-on="fn-prev"></div></div></fieldset>'; }).join('') +
        '<div class="form-grid three"><div class="field"><label for="fn-delai">Délai de commande</label><select id="fn-delai" data-on="fn-prev">' + [12, 24, 36, 48, 72].map((h) => '<option value="' + h + '"' + (e.delai === h ? ' selected' : '') + '>' + h + ' h avant le service</option>').join('') + '</select></div><div class="field"><label for="fn-cap">Capacité par service</label><input id="fn-cap" type="number" min="1" value="' + e.capacite + '"></div><div class="field"><label for="fn-tarif">Prix du plateau convive (€)</label><input id="fn-tarif" inputmode="decimal" value="' + e.tarif.toFixed(2).replace('.', ',') + '"></div></div>' +
        '<fieldset class="field"><legend>Modalités de retrait</legend><div class="checks inline"><label class="check"><input type="checkbox" name="fn-r" value="place"' + (e.retrait.includes('place') ? ' checked' : '') + '><span>Sur place, au self</span></label><label class="check"><input type="checkbox" name="fn-r" value="panier"' + (e.retrait.includes('panier') ? ' checked' : '') + '><span>Panier repas à emporter</span></label></div></fieldset>' +
        '<p class="preview" id="fn-prev">' + i('info', 16) + '<span>' + preview(e.delai, (e.services[ex] || { heure: '12:00' }).heure, ex) + '</span></p>' +
        '<div class="form-foot"><p class="form-err" id="fn-err" hidden></p><button class="btn primary" type="submit">Enregistrer le paramétrage</button></div></form>';
    } else {
      const us = T.users.filter((x) => x.etab === e.id);
      body = '<div class="panel flush"><div class="p-head pad"><h2>' + f.plur(us.length, 'compte') + ' rattaché' + (us.length > 1 ? 's' : '') + '</h2><button class="btn ghost sm" data-act="invite" data-etab="' + e.id + '">' + i('plus', 14) + 'Rattacher un utilisateur</button></div>' + (us.length ? '<div class="scroll"><table class="tbl dense stack"><thead><tr><th>Nom</th><th>E-mail</th><th>Rôle</th><th>Dernière activité</th><th>Statut</th></tr></thead><tbody>' + us.map(userRow).join('') + '</tbody></table></div>' : T.empty('users', 'Aucun utilisateur', 'Invitez le référent et les convives de cet établissement.')) + '</div>';
    }
    return '<a class="back" href="#gestion-etablissements">' + i('left', 16) + 'Établissements</a>' +
      head(esc(e.nom), T.TYPES[e.type] + ' · ' + esc(e.ville) + ' · marché ' + esc(e.marche), (e.actif ? T.chip('Actif', 'green') : T.chip('Inactif', 'muted')) + '<button class="btn ghost" data-act="etab-toggle">' + (e.actif ? 'Suspendre' : 'Réactiver') + '</button><button class="btn primary" data-act="etab-orders">' + i('ticket', 16) + 'Commandes</button>') +
      '<div class="tabs" role="tablist">' + tabs.map(([k, l]) => '<button role="tab" aria-selected="' + (tab === k) + '" class="' + (tab === k ? 'on' : '') + '" data-act="etab-tab" data-t="' + k + '">' + l + '</button>').join('') + '</div>' + body;
  };
  function preview(delai, heure, sv) {
    const [h, m] = heure.split(':').map(Number); const d = new Date(2026, 0, 8, h, m); const dl = new Date(d.getTime() - delai * 36e5);
    return 'Exemple : pour le ' + T.SERVICES[sv].nom.toLowerCase() + ' du jeudi à ' + f.heure(d) + ', les convives peuvent commander jusqu\'au ' + f.jourNom(dl) + ' à ' + f.heure(dl) + '.';
  }
  T.on['fn-prev'] = () => { const sv = document.getElementById('fn-dej').checked ? 'dej' : 'din'; document.querySelector('#fn-prev span').textContent = preview(+document.getElementById('fn-delai').value, document.getElementById('fn-' + sv + '-h').value || '12:00', sv); };
  T.on['fn-svc'] = (el) => { el.closest('fieldset').classList.toggle('off', !el.checked); };
  T.act['etab-tab'] = (el) => { U().eTab = el.dataset.t; T.refresh(); };
  T.act['etab-orders'] = () => { Object.assign(U().ord, { etab: U().etab, day: 'semaine', page: 1, statut: '', q: '' }); U().ordTab = 'liste'; T.go('gestion-commandes'); };
  T.act['etab-toggle'] = () => {
    const e = T.etab(U().etab);
    T.confirm(e.actif ? 'Suspendre cet établissement ?' : 'Réactiver cet établissement ?', e.actif ? 'Les convives de ' + esc(e.court) + ' ne pourront plus commander. Les commandes déjà validées sont conservées.' : 'Les convives pourront de nouveau commander dès la publication des menus.', e.actif ? 'Suspendre' : 'Réactiver', () => { e.actif = !e.actif; T.refresh(); T.toast(e.actif ? 'Établissement réactivé' : 'Établissement suspendu'); }, e.actif);
  };
  document.addEventListener('submit', (ev) => {
    const id = ev.target.id; if (id !== 'fn-form' && id !== 'ct-form') return; ev.preventDefault();
    const e = T.etab(U().etab); const v = (x) => document.getElementById(x).value.trim();
    const err = document.getElementById(id === 'fn-form' ? 'fn-err' : 'ct-err'); err.hidden = true;
    document.querySelectorAll('#' + id + ' .invalid').forEach((x) => x.classList.remove('invalid'));
    const fail = (fid, msg) => { document.getElementById(fid).classList.add('invalid'); err.textContent = msg; err.hidden = false; document.getElementById(fid).focus(); };
    if (id === 'fn-form') {
      const tarif = parseFloat(v('fn-tarif').replace(',', '.')); if (!(tarif > 0 && tarif < 30)) return fail('fn-tarif', 'Le tarif doit être compris entre 0 et 30 €.');
      if (!(+v('fn-cap') > 0)) return fail('fn-cap', 'Indiquez une capacité supérieure à zéro.');
      const services = {};
      for (const k of ['dej', 'din']) { if (!document.getElementById('fn-' + k).checked) continue; const j = [...document.querySelectorAll('[name=fn-' + k + '-j]:checked')].map((x) => +x.value); if (!j.length) return fail('fn-' + k, 'Choisissez au moins un jour pour le ' + T.SERVICES[k].nom.toLowerCase() + '.'); services[k] = { jours: j, heure: v('fn-' + k + '-h') }; }
      if (!Object.keys(services).length) return fail('fn-dej', 'Activez au moins un service.');
      const r = [...document.querySelectorAll('[name=fn-r]:checked')].map((x) => x.value); if (!r.length) { err.textContent = 'Choisissez au moins une modalité de retrait.'; err.hidden = false; return; }
      Object.assign(e, { services, delai: +v('fn-delai'), capacite: +v('fn-cap'), tarif, retrait: r });
    } else {
      const tarif = parseFloat(v('ct-tarif').replace(',', '.')); if (!(tarif > 0)) return fail('ct-tarif', 'Indiquez un prix valide.');
      if (v('ct-fin') <= v('ct-debut')) return fail('ct-fin', 'La date de fin doit suivre la date de début.');
      Object.assign(e, { marche: v('ct-num'), contact: v('ct-ref'), debut: v('ct-debut'), fin: v('ct-fin'), tarif, volume: +v('ct-vol') || 0 });
    }
    T.refresh(); T.toast(id === 'fn-form' ? 'Paramétrage enregistré · appliqué aux prochaines commandes' : 'Contrat mis à jour');
  });

  /* ================= Menus ================= */
  T.act['menus-goto'] = (el, e) => { e.preventDefault(); U().menusWeek = el.dataset.w; U().menusGroupe = el.dataset.g; U().menusTab = 'planning'; T.go('gestion-menus'); };
  T.pages['gestion-menus'] = () => {
    const u = U(); const tab = u.menusTab;
    const tabs = '<div class="tabs" role="tablist">' + [['planning', 'Planning des menus'], ['catalogue', 'Fiches plats']].map(([k, l]) => '<button role="tab" aria-selected="' + (tab === k) + '" class="' + (tab === k ? 'on' : '') + '" data-act="menus-tab" data-t="' + k + '">' + l + '</button>').join('') + '</div>';
    if (tab === 'catalogue') return catalogue(tabs);
    const g = u.menusGroupe, w = u.menusWeek; const days = week(w);
    const etabsG = T.etabs.filter((e) => e.groupe === g && e.actif);
    const meals = T.meals.filter((m) => m.groupe === g && inWeek(m, w));
    const drafts = meals.filter((m) => !m.published);
    const services = ['dej', 'din'].filter((s) => etabsG.some((e) => e.services[s]));
    const wIdx = Math.round((parse(w) - parse(T.W0)) / 6048e5);
    const grid = '<div class="planner" style="--n:7"><div></div>' + days.map((d) => '<div class="pl-day' + (d === T.TODAY ? ' today' : '') + '"><span>' + f.jourCourt(d) + '</span><b>' + f.num(d) + '</b></div>').join('') +
      services.map((s) => '<div class="pl-svc">' + T.SERVICES[s].nom + '</div>' + days.map((d) => {
        const m = meals.find((x) => x.date === d && x.service === s);
        const served = etabsG.some((e) => e.services[s] && e.services[s].jours.includes(T.date.dow(d)));
        if (!served) return '<div class="pl-cell none"><span>Pas de service</span></div>';
        if (!m) return '<div class="pl-cell empty"><button class="pl-add" data-act="menu-new" data-d="' + d + '" data-s="' + s + '">' + i('plus', 16) + 'Créer</button></div>';
        const n = Object.values(m.items).reduce((a, x) => a + x.length, 0);
        return '<button class="pl-cell ' + (m.published ? 'pub' : 'draft') + '" data-act="menu-edit" data-id="' + m.id + '"><span class="pl-st">' + (m.published ? 'Publié' : 'Brouillon') + '</span><span class="pl-pdj">' + esc(T.dishes[m.pdj].nom) + '</span><span class="pl-meta">' + n + ' plats · ' + f.plur(m.etabs.length, 'site') + '</span></button>';
      }).join('')).join('') + '</div>';
    const prevHas = T.meals.some((m) => m.groupe === g && inWeek(m, ymd(addDays(parse(w), -7))));
    const content = meals.length ? grid : '<div class="panel">' + T.empty('cal', 'Aucun menu pour cette semaine', (g === 'secours' ? 'Partez des menus de la semaine précédente puis ajustez-les, ou créez chaque service depuis le planning.' : 'Cette semaine correspond aux vacances scolaires : aucun service n\'est prévu pour ce groupe.'), (prevHas ? '<button class="btn primary" data-act="dup-week">' + i('copy', 16) + 'Dupliquer la semaine précédente</button>' : '') + '<button class="btn ghost" data-act="show-grid">Créer depuis le planning</button>') + '</div>';
    const forced = u.forceGrid && !meals.length ? grid : content;
    return head('Menus', cap(f.semaine(w)) + ' · ' + T.GROUPES[g] + ' · ' + etabsG.map((e) => esc(e.court)).join(', '), (drafts.length ? '<button class="btn primary" data-act="pub-week">Publier ' + f.plur(drafts.length, 'brouillon') + '</button>' : meals.length ? '<span class="chip green">' + i('check', 14) + 'Semaine publiée</span>' : '')) + tabs +
      '<div class="filters"><div class="seg">' + Object.entries(T.GROUPES).map(([k, l]) => '<button class="' + (g === k ? 'on' : '') + '" data-act="menus-g" data-g="' + k + '">' + l + '</button>').join('') + '</div>' +
      '<div class="weeknav"><button class="icon-btn" data-act="menus-w" data-d="-1" aria-label="Semaine précédente" ' + (wIdx <= -1 ? 'disabled' : '') + '>' + i('left') + '</button><span class="wk-l">' + (wIdx === 0 ? 'Cette semaine' : wIdx === 1 ? 'Semaine prochaine' : wIdx < 0 ? 'Semaine dernière' : 'Dans ' + wIdx + ' semaines') + '</span><button class="icon-btn" data-act="menus-w" data-d="1" aria-label="Semaine suivante" ' + (wIdx >= 3 ? 'disabled' : '') + '>' + i('right') + '</button></div>' +
      '<p class="legend-i small"><span class="dot-pub"></span>Publié, visible des convives<span class="dot-draft"></span>Brouillon</p></div>' + forced;
  };
  T.act['menus-tab'] = (el) => { U().menusTab = el.dataset.t; T.refresh(); };
  T.act['menus-g'] = (el) => { U().menusGroupe = el.dataset.g; U().forceGrid = false; T.refresh(); };
  T.act['menus-w'] = (el) => { U().menusWeek = ymd(addDays(parse(U().menusWeek), 7 * +el.dataset.d)); U().forceGrid = false; T.refresh(); };
  T.act['show-grid'] = () => { U().forceGrid = true; T.refresh(); };
  T.act['pub-week'] = () => {
    const u = U(); const d = T.meals.filter((m) => m.groupe === u.menusGroupe && inWeek(m, u.menusWeek) && !m.published);
    T.confirm('Publier ' + f.plur(d.length, 'menu') + ' ?', 'Les convives de ' + T.etabs.filter((e) => e.groupe === u.menusGroupe && e.actif).length + ' établissements pourront commander et seront notifiés par e-mail.', 'Publier', () => { d.forEach((m) => (m.published = true)); T.refresh(); T.toast(f.plur(d.length, 'menu publié', 'menus publiés') + ' · convives notifiés'); });
  };
  T.act['dup-week'] = () => {
    const u = U(); const prevW = ymd(addDays(parse(u.menusWeek), -7));
    const src = T.meals.filter((m) => m.groupe === u.menusGroupe && inWeek(m, prevW));
    src.forEach((m) => T.meals.push({ ...JSON.parse(JSON.stringify(m)), id: 'm' + Date.now().toString(36) + Math.random().toString(36).slice(2, 5), date: ymd(addDays(parse(m.date), 7)), published: false }));
    T.refresh(); T.toast(f.plur(src.length, 'menu dupliqué', 'menus dupliqués') + ' en brouillon');
  };
  T.act['menu-new'] = (el) => {
    const u = U(); const ids = T.etabs.filter((e) => e.groupe === u.menusGroupe && e.actif && e.services[el.dataset.s] && e.services[el.dataset.s].jours.includes(T.date.dow(el.dataset.d))).map((e) => e.id);
    u.menuEdit = { id: null, groupe: u.menusGroupe, date: el.dataset.d, service: el.dataset.s, etabs: ids, items: { entree: [], plat: [], garniture: [], laitage: [], dessert: [] }, pdj: null, published: false, limites: { entree: 1, plat: 1, garniture: 1, laitage: 1, dessert: 1 } };
    editor();
  };
  T.act['menu-edit'] = (el) => { U().menuEdit = JSON.parse(JSON.stringify(T.meals.find((m) => m.id === el.dataset.id))); editor(); };
  function editor() {
    const m = U().menuEdit; const q = U().menuQ || {};
    const etabsG = T.etabs.filter((e) => e.groupe === m.groupe && e.actif);
    const allA = new Set(); Object.values(m.items).flat().forEach((id) => T.dishes[id].a.forEach((a) => allA.add(a)));
    const html = '<div class="m-head"><div><p class="eyebrow">' + (m.id ? (m.published ? 'Menu publié' : 'Brouillon') : 'Nouveau menu') + '</p><h2>' + cap(f.jourLong(m.date)) + ' · ' + T.SERVICES[m.service].nom + '</h2></div><button class="x" data-act="close-modal" aria-label="Fermer">' + i('x') + '</button></div><div class="m-body ed">' +
      '<div class="field"><span class="lbl">Servi dans</span><div class="toggles">' + etabsG.map((e) => '<button type="button" class="tgl' + (m.etabs.includes(e.id) ? ' on' : '') + '" data-act="ed-etab" data-id="' + e.id + '" aria-pressed="' + m.etabs.includes(e.id) + '">' + (m.etabs.includes(e.id) ? i('check', 14) : '') + esc(e.court) + '</button>').join('') + '</div></div>' +
      T.CATS.map((c) => '<section class="ed-cat"><div class="ed-ch"><h3>' + c.pluriel + '</h3><span class="muted small">' + f.plur(m.items[c.id].length, 'option') + '</span><label class="lim">Choix par convive <select data-on="ed-lim" data-cat="' + c.id + '">' + [1, 2].map((n) => '<option' + (m.limites[c.id] === n ? ' selected' : '') + '>' + n + '</option>').join('') + '</select></label></div>' +
        '<ul class="ed-list">' + m.items[c.id].map((id) => { const d = T.dishes[id]; return '<li><span class="tl-pic">' + T.plate(d) + '</span><span class="ed-n"><b>' + esc(d.nom) + '</b><small>' + (d.a.length ? d.a.map((a) => T.ALLERGENES[a]).join(', ') : 'Sans allergène majeur') + '</small></span>' + (c.id === 'plat' ? '<button class="pdj-btn' + (m.pdj === id ? ' on' : '') + '" data-act="ed-pdj" data-id="' + id + '" aria-pressed="' + (m.pdj === id) + '" title="Plat du jour">' + i('star', 16) + '<span>Plat du jour</span></button>' : '') + '<button class="icon-btn sm" data-act="ed-rm" data-cat="' + c.id + '" data-id="' + id + '" aria-label="Retirer ' + esc(d.nom) + '">' + i('x', 16) + '</button></li>'; }).join('') + '</ul>' +
        '<div class="ed-add"><label class="search sm">' + i('plus', 15) + '<input type="search" placeholder="Ajouter ' + (c.id === 'entree' ? 'une entrée' : c.id === 'plat' ? 'un plat' : c.id === 'garniture' ? 'un accompagnement' : c.id === 'laitage' ? 'un fromage ou laitage' : 'un dessert') + '…" data-on="ed-q" data-cat="' + c.id + '" value="' + esc(q[c.id] || '') + '" id="edq-' + c.id + '"></label>' + suggestions(c.id, m, q[c.id]) + '</div></section>').join('') +
      '<div class="ed-allerg"><span class="lbl">Allergènes présents dans ce menu</span><p>' + (allA.size ? [...allA].map((a) => '<span class="chip">' + T.ALLERGENES[a] + '</span>').join('') : '<span class="muted">Aucun</span>') + '</p></div>' +
      '<p class="form-err" id="ed-err" hidden></p></div><div class="m-foot spread">' + (m.id ? '<button class="btn ghost danger-txt" data-act="ed-del">' + i('trash', 16) + 'Supprimer</button>' : '<span></span>') + '<div class="row-g">' + (m.published ? '<button class="btn ghost" data-act="ed-save" data-pub="0">Dépublier</button><button class="btn primary" data-act="ed-save" data-pub="1">Enregistrer</button>' : '<button class="btn ghost" data-act="ed-save" data-pub="0">Enregistrer le brouillon</button><button class="btn primary" data-act="ed-save" data-pub="1">Publier</button>') + '</div></div>';
    const open = document.querySelector('#overlay .drawer');
    if (open) { const sc = open.querySelector('.m-body').scrollTop; open.innerHTML = html; open.querySelector('.m-body').scrollTop = sc; }
    else T.modal(html, { drawer: true, wide: true });
  }
  function suggestions(cat, m, q) {
    if (!q) return '';
    const n = q.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
    const r = Object.values(T.dishes).filter((d) => d.cat === cat && d.actif && !m.items[cat].includes(d.id) && d.nom.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').includes(n)).slice(0, 5);
    return '<ul class="sugg" role="listbox">' + (r.length ? r.map((d) => '<li><button data-act="ed-add" data-cat="' + cat + '" data-id="' + d.id + '"><span class="tl-pic">' + T.plate(d) + '</span>' + esc(d.nom) + T.labels(d, 1) + '</button></li>').join('') : '<li class="muted pad">Aucun plat trouvé. <button class="tlink" data-act="new-dish" data-cat="' + cat + '" data-nom="' + esc(q) + '">Créer « ' + esc(q) + ' »</button></li>') + '</ul>';
  }
  T.on['ed-q'] = (el, e) => {
    if (e.type !== 'input') return;
    U().menuQ = { [el.dataset.cat]: el.value }; editor();
    const x = document.getElementById('edq-' + el.dataset.cat); x.focus(); x.setSelectionRange(x.value.length, x.value.length);
  };
  T.on['ed-lim'] = (el, e) => { if (e.type === 'change') U().menuEdit.limites[el.dataset.cat] = +el.value; };
  T.act['ed-add'] = (el) => { const m = U().menuEdit; m.items[el.dataset.cat].push(el.dataset.id); if (el.dataset.cat === 'plat' && !m.pdj) m.pdj = el.dataset.id; U().menuQ = {}; editor(); };
  T.act['ed-rm'] = (el) => { const m = U().menuEdit; m.items[el.dataset.cat] = m.items[el.dataset.cat].filter((x) => x !== el.dataset.id); if (m.pdj === el.dataset.id) m.pdj = m.items.plat[0] || null; editor(); };
  T.act['ed-pdj'] = (el) => { U().menuEdit.pdj = el.dataset.id; editor(); };
  T.act['ed-etab'] = (el) => { const m = U().menuEdit; m.etabs = m.etabs.includes(el.dataset.id) ? m.etabs.filter((x) => x !== el.dataset.id) : m.etabs.concat(el.dataset.id); editor(); };
  T.act['ed-save'] = (el) => {
    const m = U().menuEdit; const pub = el.dataset.pub === '1'; const err = document.getElementById('ed-err');
    if (pub && !m.items.plat.length) { err.textContent = 'Ajoutez au moins un plat avant de publier.'; err.hidden = false; return; }
    if (pub && !m.etabs.length) { err.textContent = 'Sélectionnez au moins un établissement.'; err.hidden = false; return; }
    m.published = pub; if (!m.pdj) m.pdj = m.items.plat[0] || null;
    if (m.id) { const k = T.meals.findIndex((x) => x.id === m.id); T.meals[k] = m; } else { m.id = 'm' + Date.now().toString(36); T.meals.push(m); }
    if (!m.pdj) { m.pdj = null; }
    T.closeModal(); U().forceGrid = true; T.refresh();
    T.toast(pub ? 'Menu publié · visible des convives' : 'Brouillon enregistré');
  };
  T.act['ed-del'] = () => {
    const m = U().menuEdit; const n = T.orders.filter((o) => o.meal === m.id && live(o)).length;
    T.confirm('Supprimer ce menu ?', n ? f.plur(n, 'commande') + ' déjà passée' + (n > 1 ? 's' : '') + ' sur ce menu seront annulées et les convives prévenus.' : 'Ce menu n\'a encore reçu aucune commande.', 'Supprimer', () => {
      T.meals = T.meals.filter((x) => x.id !== m.id); T.orders.filter((o) => o.meal === m.id).forEach((o) => (o.statut = 'annulee')); T.refresh(); T.toast('Menu supprimé');
    }, true);
  };

  function catalogue(tabs) {
    const u = U(); const q = (u.dishQ || '').toLowerCase(); const cat = u.dishCat || '';
    const uses = {}; T.meals.forEach((m) => Object.values(m.items).flat().forEach((id) => (uses[id] = (uses[id] || 0) + 1)));
    const list = Object.values(T.dishes).filter((d) => (!cat || d.cat === cat) && (!q || d.nom.toLowerCase().includes(q)));
    return head('Menus', f.plur(Object.keys(T.dishes).length, 'fiche plat', 'fiches plats') + ' · allergènes et valeurs nutritionnelles', '<button class="btn primary" data-act="new-dish">' + i('plus', 16) + 'Nouvelle fiche plat</button>') + tabs +
      '<div class="filters"><label class="search">' + i('search', 16) + '<input type="search" id="dish-q" placeholder="Rechercher un plat…" value="' + esc(u.dishQ || '') + '" data-on="dishq"></label><div class="seg">' + [['', 'Tous']].concat(T.CATS.map((c) => [c.id, c.pluriel])).map(([k, l]) => '<button class="' + (cat === k ? 'on' : '') + '" data-act="dishcat" data-c="' + k + '">' + l + '</button>').join('') + '</div></div>' +
      (list.length ? '<div class="panel flush scroll"><table class="tbl dense stack"><thead><tr><th>Plat</th><th>Catégorie</th><th>Allergènes</th><th>Labels</th><th class="num">kcal</th><th class="num">Menus</th></tr></thead><tbody>' + list.map((d) => '<tr class="row-link" data-act="dish-g" data-id="' + d.id + '" tabindex="0"><td><span class="cell-dish"><span class="tl-pic">' + T.plate(d) + '</span><b>' + esc(d.nom) + '</b></span></td><td>' + T.CATS.find((c) => c.id === d.cat).nom + '</td><td>' + (d.a.length ? d.a.map((a) => T.ALLERGENES[a]).join(', ') : '<span class="muted">Aucun</span>') + '</td><td><span class="labs">' + T.labels(d, 3) + '</span></td><td class="num">' + d.n.kcal + '</td><td class="num">' + (uses[d.id] || 0) + '</td></tr>').join('') + '</tbody></table></div>'
        : T.empty('search', 'Aucun plat trouvé', 'Essayez un autre mot-clé ou créez une nouvelle fiche.', '<button class="btn primary" data-act="new-dish" data-nom="' + esc(u.dishQ || '') + '">Créer la fiche</button>'));
  }
  T.on.dishq = (el) => { U().dishQ = el.value; T.refresh(); const x = document.getElementById('dish-q'); x.focus(); x.setSelectionRange(x.value.length, x.value.length); };
  T.act.dishcat = (el) => { U().dishCat = el.dataset.c; T.refresh(); };
  T.act['dish-g'] = (el) => T.dishModal(T.dishes[el.dataset.id]);
  T.act['new-dish'] = (el) => {
    const back = U().menuEdit && document.querySelector('#overlay .drawer') ? true : false;
    U().newDishBack = back;
    T.modal('<form id="nd-form" novalidate><div class="m-head"><h2>Nouvelle fiche plat</h2><button type="button" class="x" data-act="close-modal" aria-label="Fermer">' + i('x') + '</button></div><div class="m-body form-grid">' +
      '<div class="field span2"><label for="nd-nom">Intitulé <span class="req">*</span></label><input id="nd-nom" value="' + esc(el.dataset.nom || '') + '" placeholder="Ex. Parmentier de canard"></div>' +
      '<div class="field"><label for="nd-cat">Catégorie</label><select id="nd-cat">' + T.CATS.map((c) => '<option value="' + c.id + '"' + (el.dataset.cat === c.id ? ' selected' : '') + '>' + c.nom + '</option>').join('') + '</select></div><div class="field"><label for="nd-kcal">Énergie par portion (kcal)</label><input id="nd-kcal" type="number" min="0" value="300"></div>' +
      '<div class="field span2"><label for="nd-desc">Description pour les convives</label><textarea id="nd-desc" rows="2"></textarea></div>' +
      '<fieldset class="field span2"><legend>Allergènes (règlement INCO) <span class="req">*</span></legend><div class="checks">' + Object.entries(T.ALLERGENES).map(([k, l]) => '<label class="check"><input type="checkbox" name="nd-a" value="' + k + '"><span>' + l + '</span></label>').join('') + '<label class="check"><input type="checkbox" id="nd-none"><span><b>Aucun allergène majeur</b></span></label></div></fieldset>' +
      '<fieldset class="field span2"><legend>Labels</legend><div class="checks inline">' + Object.entries(T.LABELS).map(([k, l]) => '<label class="check"><input type="checkbox" name="nd-l" value="' + k + '"><span>' + l + '</span></label>').join('') + '</div></fieldset>' +
      '<p class="form-err span2" id="nd-err" hidden></p></div><div class="m-foot"><button type="button" class="btn ghost" data-act="close-modal">Annuler</button><button class="btn primary" type="submit">Créer la fiche</button></div></form>');
  };
  document.addEventListener('submit', (ev) => {
    if (ev.target.id !== 'nd-form') return; ev.preventDefault();
    const nom = document.getElementById('nd-nom').value.trim(); const err = document.getElementById('nd-err');
    const a = [...document.querySelectorAll('[name=nd-a]:checked')].map((x) => x.value); const none = document.getElementById('nd-none').checked;
    if (!nom) { document.getElementById('nd-nom').classList.add('invalid'); err.textContent = 'L\'intitulé est obligatoire.'; err.hidden = false; return; }
    if (!a.length && !none) { err.textContent = 'Déclarez les allergènes, ou cochez « Aucun allergène majeur ».'; err.hidden = false; return; }
    const cat = document.getElementById('nd-cat').value; const id = 'x' + Date.now().toString(36);
    const pal = { entree: ['#9DBF6B', '#E6EDC9', '#C4623A'], plat: ['#B9803E', '#E8C66A', '#4E8A3E'], garniture: ['#E8CF8A', '#D9B865', '#4E8A3E'], laitage: ['#F1D58A', '#C99A3E', '#9C7A35'], dessert: ['#E9B95A', '#F2D99A', '#B9762E'] }[cat];
    const kind = { entree: 'salade', plat: 'mijote', garniture: 'grain', laitage: 'fromage', dessert: 'gateau' }[cat];
    T.dishes[id] = { id, cat, nom, k: kind, c: pal, a, l: [...document.querySelectorAll('[name=nd-l]:checked')].map((x) => x.value), n: { kcal: +document.getElementById('nd-kcal').value || 0, prot: 0, gluc: 0, lip: 0, sel: 0 }, desc: document.getElementById('nd-desc').value.trim() || 'Recette de la cuisine centrale.', actif: true };
    if (U().newDishBack && U().menuEdit) { U().menuEdit.items[cat].push(id); U().menuQ = {}; T.closeModal(); editor(); T.toast('Fiche créée et ajoutée au menu'); return; }
    T.closeModal(); T.refresh(); T.toast('Fiche plat créée');
  });

  /* ================= Commandes ================= */
  function filtered() {
    const o = U().ord; const w = T.W0; const q = (o.q || '').toLowerCase();
    return T.orders.filter((x) => (o.day === 'semaine' ? inWeek(x, w) : x.date === o.day) && (!o.etab || x.etab === o.etab) && (!o.service || x.service === o.service) && (!o.statut || x.statut === o.statut) &&
      (!q || (x.id + ' ' + T.user(x.user).prenom + ' ' + T.user(x.user).nom + ' ' + x.dishes.map((id) => T.dishes[id].nom).join(' ')).toLowerCase().includes(q)))
      .sort((a, b) => (a.date + a.service + a.created < b.date + b.service + b.created ? -1 : 1));
  }
  T.pages['gestion-commandes'] = () => {
    const u = U(); const o = u.ord; const tab = u.ordTab || 'liste';
    const week0 = week(T.W0);
    const all = filtered(); const todo = T.orders.filter((x) => x.statut === 'attente').length;
    const filters = '<div class="filters"><label class="search">' + i('search', 16) + '<input type="search" id="ord-q" placeholder="Convive, n° de commande, plat…" value="' + esc(o.q) + '" data-on="ordq"></label>' +
      '<select data-on="ordf" data-k="day" aria-label="Jour"><option value="semaine">Toute la semaine</option>' + week0.map((d) => '<option value="' + d + '"' + (o.day === d ? ' selected' : '') + '>' + cap(f.jour(d)) + (d === T.TODAY ? ' (aujourd\'hui)' : '') + '</option>').join('') + '</select>' +
      '<select data-on="ordf" data-k="service" aria-label="Service"><option value="">Tous services</option><option value="dej"' + (o.service === 'dej' ? ' selected' : '') + '>Déjeuner</option><option value="din"' + (o.service === 'din' ? ' selected' : '') + '>Dîner</option></select>' +
      '<select data-on="ordf" data-k="etab" aria-label="Établissement"><option value="">Tous les établissements</option>' + actifs().map((e) => '<option value="' + e.id + '"' + (o.etab === e.id ? ' selected' : '') + '>' + esc(e.court) + '</option>').join('') + '</select>' +
      (tab === 'liste' ? '<div class="seg">' + [['', 'Tous'], ['attente', 'En attente'], ['validee', 'Validées'], ['servie', 'Servies'], ['annulee', 'Annulées']].map(([k, l]) => '<button class="' + (o.statut === k ? 'on' : '') + '" data-act="ordst" data-v="' + k + '">' + l + '</button>').join('') + '</div>' : '') +
      ((o.q || o.etab || o.service || o.statut || o.day !== 'semaine') ? '<button class="tlink" data-act="ord-clear">Effacer les filtres</button>' : '') + '</div>';
    const tabs = '<div class="tabs" role="tablist">' + [['liste', 'Liste des commandes'], ['synthese', 'Synthèse de production'], ['suivi', 'Modifications & annulations']].map(([k, l]) => '<button role="tab" aria-selected="' + (tab === k) + '" class="' + (tab === k ? 'on' : '') + '" data-act="ordtab" data-t="' + k + '">' + l + (k === 'suivi' ? ' <em>' + T.journal.filter((j) => inWeek({ date: j.at.slice(0, 10) }, ymd(addDays(parse(T.W0), -7)))).length + '</em>' : '') + '</button>').join('') + '</div>';
    const h = head('Commandes', f.n(todo) + ' en attente de validation · ' + f.n(sumQ(all.filter(live))) + ' plateaux sur la sélection', '<button class="btn ghost" data-act="ord-export">' + i('download', 16) + 'Exporter</button>' + (todo ? '<button class="btn primary" data-act="validate-all">Tout valider</button>' : ''));
    let body = '';
    if (tab === 'liste') {
      const per = 20; const pages = Math.max(1, Math.ceil(all.length / per)); o.page = Math.min(o.page, pages);
      const rows = all.slice((o.page - 1) * per, o.page * per);
      const sel = o.sel; const allSel = rows.length && rows.every((x) => sel.includes(x.id));
      body = (sel.length ? '<div class="bulk">' + f.plur(sel.length, 'commande sélectionnée', 'commandes sélectionnées') + '<button class="btn light sm" data-act="bulk-val">' + i('check', 14) + 'Valider</button><button class="btn light sm" data-act="bulk-exp">' + i('download', 14) + 'Exporter</button><button class="tlink inv" data-act="bulk-clear">Désélectionner</button></div>' : '') +
        (rows.length ? '<div class="panel flush scroll"><table class="tbl dense stack orders"><thead><tr><th class="ck"><label class="check solo"><input type="checkbox" data-on="ck-all"' + (allSel ? ' checked' : '') + ' aria-label="Tout sélectionner"><span></span></label></th><th>N°</th><th>Convive</th><th>Établissement</th><th>Service</th><th>Composition</th><th class="num">Plat.</th><th>Statut</th><th></th></tr></thead><tbody>' +
          rows.map((x) => { const us = T.user(x.user); return '<tr class="' + (sel.includes(x.id) ? 'sel' : '') + (x.statut === 'annulee' ? ' cancel' : '') + '"><td class="ck"><label class="check solo"><input type="checkbox" data-on="ck" value="' + x.id + '"' + (sel.includes(x.id) ? ' checked' : '') + ' aria-label="Sélectionner ' + x.id + '"><span></span></label></td><td class="mono">' + x.id + '</td><td><b>' + esc(us.prenom + ' ' + us.nom) + '</b>' + (x.comment ? '<small class="d-block muted">« ' + esc(x.comment) + ' »</small>' : '') + '</td><td>' + esc(T.etab(x.etab).court) + '</td><td class="nowrap">' + cap(f.jour(x.date)) + '<small class="d-block muted">' + T.SERVICES[x.service].nom + (x.retrait === 'panier' ? ' · panier' : '') + '</small></td><td class="comp">' + x.dishes.map((id) => esc(T.dishes[id].nom)).join(', ') + '</td><td class="num">' + x.qty + '</td><td>' + T.statut(x.statut) + (x.modified ? '<small class="d-block muted">modifiée</small>' : '') + '</td><td class="nowrap">' + (x.statut === 'attente' ? '<button class="btn ghost xs" data-act="ord-val" data-id="' + x.id + '">Valider</button>' : '') + '</td></tr>'; }).join('') + '</tbody></table></div>' + pager(all.length, o.page, per, 'ordpage')
          : '<div class="panel">' + T.empty('ticket', 'Aucune commande', 'Aucune commande ne correspond à ces filtres.', '<button class="btn ghost" data-act="ord-clear">Effacer les filtres</button>') + '</div>');
    } else if (tab === 'synthese') {
      const day = o.day === 'semaine' ? (week0.includes(T.TODAY) ? T.TODAY : week0[0]) : o.day;
      const svs = o.service ? [o.service] : ['dej', 'din'];
      const groups = [];
      svs.forEach((sv) => {
        const all = T.orders.filter((x) => x.date === day && x.service === sv && live(x) && (!o.etab || x.etab === o.etab));
        [...new Set(all.map((x) => x.meal))].forEach((mid) => groups.push({ sv, meal: T.meals.find((m) => m.id === mid), set: all.filter((x) => x.meal === mid) }));
      });
      body = groups.map(({ sv, meal, set }) => {
        if (!set.length) return '';
        const es = [...new Set(set.map((x) => x.etab))].map((id) => T.etab(id));
        const counts = {}; set.forEach((x) => x.dishes.forEach((id) => { counts[id] = counts[id] || { t: 0 }; counts[id].t += x.qty; counts[id][x.etab] = (counts[id][x.etab] || 0) + x.qty; }));
        const comments = set.filter((x) => x.comment);
        return '<section class="prod"><div class="prod-head"><div><p class="eyebrow">Fiche de production · ' + (meal ? T.GROUPES[meal.groupe] : '') + '</p><h2>' + cap(f.jourLong(day)) + ' · ' + T.SERVICES[sv].nom + '</h2></div><p class="big-n">' + f.n(sumQ(set)) + '<small> plateaux</small></p></div><div class="scroll"><table class="tbl prod-t"><thead><tr><th>Plat</th>' + es.map((e) => '<th class="num" title="' + esc(e.nom) + '">' + esc(e.court) + '</th>').join('') + '<th class="num tot">Total</th></tr></thead><tbody>' +
          T.CATS.map((c) => { const ids = Object.keys(counts).filter((id) => T.dishes[id].cat === c.id).sort((a, b) => counts[b].t - counts[a].t); return ids.length ? '<tr class="cat-row"><th colspan="' + (es.length + 2) + '">' + c.pluriel + '</th></tr>' + ids.map((id) => '<tr><td>' + esc(T.dishes[id].nom) + '</td>' + es.map((e) => '<td class="num">' + (counts[id][e.id] || '<span class="muted">–</span>') + '</td>').join('') + '<td class="num tot">' + counts[id].t + '</td></tr>').join('') : ''; }).join('') +
          '<tr class="sum-row"><td>Plateaux</td>' + es.map((e) => '<td class="num">' + sumQ(set.filter((x) => x.etab === e.id)) + '</td>').join('') + '<td class="num tot">' + sumQ(set) + '</td></tr><tr><td class="muted">dont paniers repas</td>' + es.map((e) => '<td class="num muted">' + (sumQ(set.filter((x) => x.etab === e.id && x.retrait === 'panier')) || '–') + '</td>').join('') + '<td class="num muted">' + sumQ(set.filter((x) => x.retrait === 'panier')) + '</td></tr></tbody></table></div>' +
          (comments.length ? '<details class="remarks"><summary>' + f.plur(comments.length, 'remarque') + ' des convives</summary><ul>' + comments.map((x) => '<li><b>' + esc(T.etab(x.etab).court) + '</b> · ' + esc(T.user(x.user).prenom + ' ' + T.user(x.user).nom) + ' : « ' + esc(x.comment) + ' »</li>').join('') + '</ul></details>' : '') + '</section>';
      }).join('') || '<div class="panel">' + T.empty('plate', 'Rien à produire pour ce jour', 'Aucune commande pour la sélection. Choisissez un autre jour dans les filtres.') + '</div>';
      body = '<p class="note">' + i('info', 16) + '<span>Quantités consolidées par plat et par site, prêtes pour l\'allotissement. Changez de jour avec le filtre ci-dessus.</span></p>' + body;
    } else {
      const j = T.journal.filter((x) => (!o.etab || x.etab === o.etab)).slice(0, 40);
      body = j.length ? '<div class="panel flush scroll"><table class="tbl dense stack"><thead><tr><th>Date</th><th>Commande</th><th>Convive</th><th>Établissement</th><th>Action</th><th>Détail</th></tr></thead><tbody>' + j.map((x) => { const us = T.user(x.user); return '<tr><td class="nowrap">' + f.depuis(x.at) + '<small class="d-block muted">' + f.dateHeure(x.at) + '</small></td><td class="mono">' + x.order + '</td><td>' + esc(us.prenom + ' ' + us.nom) + '</td><td>' + esc(T.etab(x.etab).court) + '</td><td>' + T.chip(x.action, x.action === 'Annulation' ? 'red' : 'ochre') + '</td><td>' + esc(x.detail) + '</td></tr>'; }).join('') + '</tbody></table></div>' : '<div class="panel">' + T.empty('history', 'Aucune modification', 'Les modifications et annulations des convives apparaîtront ici.') + '</div>';
    }
    return h + tabs + filters + body;
  };
  T.on.ordq = (el) => { U().ord.q = el.value; U().ord.page = 1; T.refresh(); const x = document.getElementById('ord-q'); x.focus(); x.setSelectionRange(x.value.length, x.value.length); };
  T.on.ordf = (el, e) => { if (e.type !== 'change') return; U().ord[el.dataset.k] = el.value; U().ord.page = 1; U().ord.sel = []; T.refresh(); };
  T.act.ordst = (el) => { U().ord.statut = el.dataset.v; U().ord.page = 1; U().ord.sel = []; T.refresh(); };
  T.act.ordtab = (el) => { U().ordTab = el.dataset.t; T.refresh(); };
  T.act.ordpage = (el) => { U().ord.page = +el.dataset.p; T.refresh(); document.querySelector('.g-head').scrollIntoView(); };
  T.act['ord-clear'] = () => { Object.assign(U().ord, { day: 'semaine', etab: '', service: '', statut: '', q: '', page: 1, sel: [] }); T.refresh(); };
  T.on.ck = (el, e) => { if (e.type !== 'change') return; const s = U().ord.sel; if (el.checked) s.push(el.value); else s.splice(s.indexOf(el.value), 1); T.refresh(); };
  T.on['ck-all'] = (el, e) => { if (e.type !== 'change') return; const o = U().ord; const rows = filtered().slice((o.page - 1) * 20, o.page * 20).map((x) => x.id); o.sel = el.checked ? [...new Set(o.sel.concat(rows))] : o.sel.filter((id) => !rows.includes(id)); T.refresh(); };
  T.act['bulk-clear'] = () => { U().ord.sel = []; T.refresh(); };
  const validate = (ids) => { let n = 0; ids.forEach((id) => { const x = T.orders.find((o) => o.id === id); if (x && x.statut === 'attente') { x.statut = 'validee'; n++; } }); return n; };
  T.act['ord-val'] = (el) => { validate([el.dataset.id]); T.render(false); T.toast('Commande ' + el.dataset.id + ' validée'); };
  T.act['bulk-val'] = () => { const n = validate(U().ord.sel); U().ord.sel = []; T.render(false); T.toast(n ? f.plur(n, 'commande validée', 'commandes validées') : 'Aucune commande en attente dans la sélection', n ? 'ok' : 'info'); };
  T.act['validate-all'] = () => {
    const ids = T.orders.filter((x) => x.statut === 'attente').map((x) => x.id);
    T.confirm('Valider ' + f.plur(ids.length, 'commande') + ' en attente ?', 'Les convives recevront une confirmation. Les commandes restent modifiables par eux jusqu\'à la clôture.', 'Tout valider', () => { const n = validate(ids); T.render(false); T.toast(f.plur(n, 'commande validée', 'commandes validées')); });
  };
  const csvRows = (list) => [['N°', 'Date', 'Service', 'Établissement', 'Convive', 'Composition', 'Plateaux', 'Retrait', 'Statut', 'Remarque']].concat(list.map((x) => [x.id, f.date(x.date), T.SERVICES[x.service].nom, T.etab(x.etab).court, T.user(x.user).prenom + ' ' + T.user(x.user).nom, x.dishes.map((id) => T.dishes[id].nom).join(' + '), x.qty, x.retrait === 'panier' ? 'Panier repas' : 'Sur place', T.STATUTS[x.statut][0], x.comment]));
  T.act['ord-export'] = () => T.exportCSV('commandes-' + T.TODAY + '.csv', csvRows(filtered()));
  T.act['bulk-exp'] = () => T.exportCSV('selection-' + T.TODAY + '.csv', csvRows(T.orders.filter((x) => U().ord.sel.includes(x.id))));

  /* ================= Utilisateurs ================= */
  function userRow(us) {
    return '<tr><td><span class="cell-user"><span class="av sm' + (us.role === 'admin' ? ' g' : us.role === 'chef' ? ' t' : '') + '">' + T.initiales(us) + '</span><b>' + esc(us.prenom + ' ' + us.nom) + '</b></span></td><td class="muted">' + esc(us.email) + '</td>' + (U().usersPage ? '<td>' + (us.etab ? esc(T.etab(us.etab).court) : '<span class="muted">Tablée, siège</span>') + '</td>' : '') + '<td><select class="sel-sm" data-on="role" data-id="' + us.id + '" aria-label="Rôle de ' + esc(us.prenom + ' ' + us.nom) + '"' + (us.id === 'a0' ? ' disabled' : '') + '>' + Object.entries(T.ROLES).map(([k, l]) => '<option value="' + k + '"' + (us.role === k ? ' selected' : '') + '>' + l + '</option>').join('') + '</select></td><td class="nowrap">' + (us.derniere === T.TODAY ? 'Aujourd\'hui' : f.depuis(us.derniere)) + '</td><td><label class="switch sm"><input type="checkbox" data-on="uact" data-id="' + us.id + '"' + (us.actif ? ' checked' : '') + (us.id === 'a0' ? ' disabled' : '') + '><span class="sw"></span><span>' + (us.actif ? 'Actif' : 'Désactivé') + '</span></label></td></tr>';
  }
  T.pages['gestion-utilisateurs'] = () => {
    const u = U(); const q = (u.userQ || '').toLowerCase();
    const list = T.users.filter((x) => (!q || (x.prenom + ' ' + x.nom + ' ' + x.email).toLowerCase().includes(q)) && (!u.userRole || x.role === u.userRole) && (!u.userEtab || x.etab === u.userEtab || (u.userEtab === 'siege' && !x.etab)));
    const per = 15; u.uPage = Math.min(u.uPage || 1, Math.max(1, Math.ceil(list.length / per)));
    u.usersPage = true;
    const counts = Object.keys(T.ROLES).map((k) => T.users.filter((x) => x.role === k).length);
    const out = head('Utilisateurs', f.n(T.users.length) + ' comptes · ' + counts[0] + ' convives, ' + counts[1] + ' chefs, ' + counts[2] + ' administrateurs', '<button class="btn primary" data-act="invite">' + i('plus', 16) + 'Inviter un utilisateur</button>') +
      '<div class="filters"><label class="search">' + i('search', 16) + '<input type="search" id="user-q" placeholder="Nom ou e-mail…" value="' + esc(u.userQ || '') + '" data-on="userq"></label><select data-on="userf" data-k="userRole" aria-label="Rôle"><option value="">Tous les rôles</option>' + Object.entries(T.ROLES).map(([k, l]) => '<option value="' + k + '"' + (u.userRole === k ? ' selected' : '') + '>' + l + '</option>').join('') + '</select><select data-on="userf" data-k="userEtab" aria-label="Établissement"><option value="">Tous les rattachements</option><option value="siege"' + (u.userEtab === 'siege' ? ' selected' : '') + '>Tablée, siège</option>' + actifs().map((e) => '<option value="' + e.id + '"' + (u.userEtab === e.id ? ' selected' : '') + '>' + esc(e.court) + '</option>').join('') + '</select></div>' +
      '<div class="users-grid"><div>' + (list.length ? '<div class="panel flush scroll"><table class="tbl dense stack"><thead><tr><th>Nom</th><th>E-mail</th><th>Rattachement</th><th>Rôle</th><th>Dernière activité</th><th>Statut</th></tr></thead><tbody>' + list.slice((u.uPage - 1) * per, u.uPage * per).map(userRow).join('') + '</tbody></table></div>' + pager(list.length, u.uPage, per, 'upage') : '<div class="panel">' + T.empty('users', 'Aucun utilisateur trouvé', 'Modifiez la recherche ou les filtres.') + '</div>') + '</div>' +
      '<aside class="panel perms"><h2>Rôles et permissions</h2><table class="tbl perm-t"><thead><tr><th></th><th>Client</th><th>Chef</th><th>Admin</th></tr></thead><tbody>' + [['Commander ses repas', 1, 1, 1], ['Voir les commandes du site', 0, 1, 1], ['Valider les commandes', 0, 1, 1], ['Créer et publier les menus', 0, 1, 1], ['Gérer les établissements', 0, 0, 1], ['Gérer les utilisateurs', 0, 0, 1]].map(([l, ...v]) => '<tr><td>' + l + '</td>' + v.map((x) => '<td class="c">' + (x ? i('check', 16, 'ok') : '<span class="muted">–</span>') + '</td>').join('') + '</tr>').join('') + '</tbody></table></aside></div>';
    u.usersPage = false;
    return out;
  };
  T.on.userq = (el) => { U().userQ = el.value; U().uPage = 1; T.refresh(); const x = document.getElementById('user-q'); x.focus(); x.setSelectionRange(x.value.length, x.value.length); };
  T.on.userf = (el, e) => { if (e.type !== 'change') return; U()[el.dataset.k] = el.value; U().uPage = 1; T.refresh(); };
  T.act.upage = (el) => { U().uPage = +el.dataset.p; T.refresh(); };
  T.on.role = (el, e) => { if (e.type !== 'change') return; const us = T.user(el.dataset.id); us.role = el.value; T.toast(us.prenom + ' ' + us.nom + ' est désormais ' + T.ROLES[el.value].toLowerCase()); };
  T.on.uact = (el, e) => { if (e.type !== 'change') return; const us = T.user(el.dataset.id); us.actif = el.checked; el.nextElementSibling.nextElementSibling.textContent = us.actif ? 'Actif' : 'Désactivé'; T.toast('Compte de ' + us.prenom + ' ' + us.nom + (us.actif ? ' réactivé' : ' désactivé')); };
  T.act.invite = (el) => {
    const pre = el.dataset.etab || '';
    T.modal('<form id="inv-form" novalidate><div class="m-head"><h2>Inviter un utilisateur</h2><button type="button" class="x" data-act="close-modal" aria-label="Fermer">' + i('x') + '</button></div><div class="m-body form-grid"><div class="field"><label for="iv-p">Prénom <span class="req">*</span></label><input id="iv-p" autocomplete="off"></div><div class="field"><label for="iv-n">Nom <span class="req">*</span></label><input id="iv-n" autocomplete="off"></div><div class="field span2"><label for="iv-e">Adresse e-mail <span class="req">*</span></label><input id="iv-e" type="email" autocomplete="off"><small class="muted">Un lien d\'activation valable 7 jours sera envoyé.</small></div><div class="field"><label for="iv-r">Rôle</label><select id="iv-r">' + Object.entries(T.ROLES).map(([k, l]) => '<option value="' + k + '">' + l + '</option>').join('') + '</select></div><div class="field"><label for="iv-et">Établissement</label><select id="iv-et"><option value="">Tablée, siège</option>' + actifs().map((e) => '<option value="' + e.id + '"' + (pre === e.id ? ' selected' : '') + '>' + esc(e.court) + '</option>').join('') + '</select></div><p class="form-err span2" id="iv-err" hidden></p></div><div class="m-foot"><button type="button" class="btn ghost" data-act="close-modal">Annuler</button><button class="btn primary" type="submit">' + i('send', 16) + 'Envoyer l\'invitation</button></div></form>');
  };
  document.addEventListener('submit', (ev) => {
    if (ev.target.id !== 'inv-form') return; ev.preventDefault();
    const v = (id) => document.getElementById(id).value.trim(); const err = document.getElementById('iv-err');
    document.querySelectorAll('#inv-form .invalid').forEach((x) => x.classList.remove('invalid'));
    const bad = ['iv-p', 'iv-n'].filter((id) => !v(id)); if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(v('iv-e'))) bad.push('iv-e');
    if (!bad.length && T.users.some((x) => x.email.toLowerCase() === v('iv-e').toLowerCase())) { document.getElementById('iv-e').classList.add('invalid'); err.textContent = 'Un compte existe déjà avec cette adresse.'; err.hidden = false; return; }
    if (bad.length) { bad.forEach((id) => document.getElementById(id).classList.add('invalid')); err.textContent = bad.length > 1 ? 'Renseignez les champs obligatoires.' : bad.includes('iv-e') ? 'Saisissez une adresse e-mail valide.' : 'Prénom et nom sont obligatoires.'; err.hidden = false; return; }
    const nu = { id: 'u' + Date.now().toString(36), prenom: v('iv-p'), nom: v('iv-n'), email: v('iv-e'), etab: v('iv-et') || null, role: v('iv-r'), actif: true, derniere: T.TODAY };
    T.users.unshift(nu);
    const e = nu.etab && T.etab(nu.etab); if (e) e.users++;
    T.closeModal(); T.refresh(); T.toast('Invitation envoyée à ' + esc(nu.email));
  });
})();
