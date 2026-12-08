/* Tablée — espace client (convive). */
(function () {
  const T = window.T;
  const { i, esc, f } = T;
  const { ymd, addDays, parse } = T.date;
  T.pages = T.pages || {}; T.act = T.act || {}; T.on = T.on || {}; T.afters = T.afters || {};
  const S = () => T.S;
  const E = () => T.etab(T.me.etab);
  const now = () => Date.now();
  const mine = () => T.orders.filter((o) => o.user === 'u0');
  const weekDays = (w) => Array.from({ length: 7 }, (_, k) => ymd(addDays(parse(w), k)));
  const cap = (s) => s.charAt(0).toUpperCase() + s.slice(1);

  /* État d'un créneau (jour + service) pour le convive */
  function slot(date, s) {
    const e = E(); const sv = e.services[s];
    if (!sv || !sv.jours.includes(T.date.dow(date))) return { none: true };
    const meal = T.mealFor(e.id, date, s);
    if (!meal || !meal.published) return { unpublished: true };
    const dl = T.deadline(e.id, date, s), start = T.serviceStart(e.id, date, s);
    const order = mine().find((o) => o.date === date && o.service === s && o.statut !== 'annulee');
    const inB = S().basket.find((b) => b.date === date && b.service === s);
    const taken = T.orders.filter((o) => o.meal === meal.id && o.etab === e.id && o.statut !== 'annulee').reduce((a, o) => a + o.qty, 0);
    return { meal, dl, start, open: dl.getTime() > now(), past: start.getTime() < now(), order, inB, rest: Math.max(0, e.capacite - taken) };
  }
  T.slot = slot;
  function slotTag(st) {
    if (st.none) return '<span class="tag none">Pas de service</span>';
    if (st.unpublished) return '<span class="tag none">Menu à venir</span>';
    if (st.order) return '<span class="tag ok">' + i('check', 13) + (st.past ? 'Servi' : 'Commandé') + '</span>';
    if (st.inB) return '<span class="tag cart">' + i('bag', 13) + 'Dans ma commande</span>';
    if (st.open) return st.rest < 6 ? '<span class="tag hot">' + st.rest + ' places</span>' : '<span class="tag open">À commander</span>';
    return '<span class="tag none">' + (st.past ? 'Passé' : 'Clos') + '</span>';
  }
  function nextOpen() {
    for (let k = 0; k < 21; k++) {
      const d = ymd(addDays(new Date(), k));
      for (const s of ['dej', 'din']) { const st = slot(d, s); if (st.meal && st.open && !st.order && !st.inB) return { d, s, st }; }
    }
    return null;
  }

  /* ================= Tableau de bord ================= */
  T.pages['client-accueil'] = () => {
    const me = T.me, e = E();
    const up = mine().filter((o) => o.statut !== 'annulee' && T.serviceStart(o.etab, o.date, o.service).getTime() > now()).sort((a, b) => (a.date + a.service < b.date + b.service ? -1 : 1));
    const next = up[0];
    const no = nextOpen();
    const hour = new Date().getHours();
    const hello = hour < 18 ? 'Bonjour' : 'Bonsoir';
    const wk = weekDays(T.W0);
    const last = mine().filter((o) => T.serviceStart(o.etab, o.date, o.service).getTime() < now()).sort((a, b) => (a.date < b.date ? 1 : -1)).slice(0, 3);

    let hero = '';
    if (next) {
      const pl = T.dishes[next.dishes.find((id) => T.dishes[id].cat === 'plat')] || T.dishes[next.dishes[0]];
      const when = T.serviceStart(next.etab, next.date, next.service);
      const rel = next.date === T.TODAY ? 'Aujourd\'hui' : next.date === ymd(addDays(new Date(), 1)) ? 'Demain' : cap(f.jourNom(next.date));
      hero = '<article class="next-meal"><div class="nm-pic">' + T.plate(pl) + '</div><div class="nm-body"><p class="eyebrow">Votre prochain repas</p><h2>' + rel + ', ' + T.SERVICES[next.service].nom.toLowerCase() + ' <span>' + f.jour(next.date) + ' · ' + f.heure(when) + '</span></h2>' +
        '<ul class="nm-list">' + next.dishes.map((id) => '<li><span>' + T.CATS.find((c) => c.id === T.dishes[id].cat).nom + '</span>' + esc(T.dishes[id].nom) + '</li>').join('') + '</ul>' +
        '<div class="nm-foot">' + T.statut(next.statut) + (next.qty > 1 ? '<span class="muted">' + next.qty + ' plateaux</span>' : '') + (next.retrait === 'panier' ? '<span class="muted">Panier repas à emporter</span>' : '') + '<button class="tlink inv" data-act="order-detail" data-id="' + next.id + '">Détail de la commande</button></div></div></article>';
    } else {
      hero = '<article class="next-meal empty-next"><div class="nm-body"><p class="eyebrow">Votre prochain repas</p><h2>Aucun repas commandé pour les prochains jours</h2><p>Consultez les menus pour réserver votre plateau.</p><button class="btn light" data-go="client-menus">Voir les menus</button></div></article>';
    }
    const dlBox = no ? '<aside class="deadline"><p class="eyebrow">Prochaine clôture</p><p class="dl-when">' + i('clock', 20) + '<span>' + f.relatif(no.st.dl) + '</span></p><p>' + cap(f.jourLong(no.d)) + ', ' + T.SERVICES[no.s].nom.toLowerCase() + '. Commandes acceptées jusqu\'au ' + f.dateHeure(no.st.dl) + '.</p><button class="dl-pdj" data-act="dish" data-id="' + no.st.meal.pdj + '"><span class="tl-pic">' + T.plate(T.dishes[no.st.meal.pdj]) + '</span><span><small>Plat du jour</small>' + esc(T.dishes[no.st.meal.pdj].nom) + '</span></button><button class="btn terra block" data-go="client-jour" data-day="' + no.d + '" data-service="' + no.s + '">Composer ce repas' + i('right', 16) + '</button><p class="small">' + no.st.rest + ' plateaux encore disponibles</p></aside>'
      : '<aside class="deadline"><p class="eyebrow">Prochaine clôture</p><p>Tous les repas ouverts à la commande sont déjà réservés.</p></aside>';

    const strip = wk.map((d) => {
      const a = slot(d, 'dej'), b = slot(d, 'din');
      const isT = d === T.TODAY;
      const can = (a.meal && a.open && !a.order) ? 'dej' : (b.meal && b.open && !b.order) ? 'din' : (a.meal ? 'dej' : b.meal ? 'din' : null);
      return '<button class="day-tile' + (isT ? ' today' : '') + '"' + (can ? ' data-go="client-jour" data-day="' + d + '" data-service="' + can + '"' : ' disabled') + '><span class="dt-d">' + f.jourCourt(d) + '</span><span class="dt-n">' + f.num(d) + '</span>' +
        '<span class="dt-s"><small>Midi</small>' + slotTag(a) + '</span><span class="dt-s"><small>Soir</small>' + slotTag(b) + '</span></button>';
    }).join('');

    const notifs = T.notifications.slice(0, 3).map((n) => '<li class="' + (n.lu ? '' : 'unread') + '"><span class="n-ic ' + n.type + '">' + i(n.type === 'alerte' ? 'alert' : n.type === 'ok' ? 'check' : 'cal', 15) + '</span><div><b>' + esc(n.titre) + '</b><p>' + esc(n.texte) + '</p><small>' + f.jour(n.at) + '</small></div></li>').join('');
    const hist = last.length ? last.map((o) => orderLine(o, true)).join('') : T.empty('list', 'Pas encore d\'historique', 'Vos repas passés apparaîtront ici.');

    return '<section class="hero-band"><div class="wrap hero-grid"><div class="hero-hello"><h1>' + hello + ' ' + esc(me.prenom) + '</h1><p>' + esc(e.nom) + '</p></div>' + hero + dlBox + '</div></section>' +
      '<section class="wrap blk"><div class="sec-head"><h2>Cette semaine</h2><p class="muted">' + f.semaine(T.W0) + '</p><a class="tlink" href="#client-menus">Tous les menus' + i('right', 14) + '</a></div><div class="week-strip">' + strip + '</div></section>' +
      '<section class="wrap blk two-col"><div><div class="sec-head"><h2>Derniers repas</h2><a class="tlink" href="#client-commandes">Historique' + i('right', 14) + '</a></div><div class="order-list">' + hist + '</div></div>' +
      '<div><div class="sec-head"><h2>Informations</h2></div><ul class="notif-list">' + notifs + '</ul></div></section>';
  };

  /* ================= Menus de la semaine ================= */
  T.pages['client-menus'] = () => {
    const u = S().ui, e = E();
    const wk = weekDays(u.week);
    const services = Object.keys(e.services);
    if (!services.includes(u.service)) u.service = 'dej';
    const days = wk.filter((d) => e.services[u.service].jours.includes(T.date.dow(d)));
    const slots = days.map((d) => ({ d, st: slot(d, u.service) }));
    const any = slots.some((x) => x.st.meal);
    const wIdx = Math.round((parse(u.week) - parse(T.W0)) / 6048e5);
    const allergy = T.me.allergies.map((a) => T.ALLERGENES[a].toLowerCase()).join(', ');

    const head = '<div class="page-head wrap"><div><h1>Menus de la semaine</h1><p class="muted">' + cap(f.semaine(u.week)) + ' · ' + esc(e.court) + ' · ' + f.prix(e.tarif) + ' le plateau</p></div>' +
      '<div class="tools"><div class="weeknav" role="group" aria-label="Changer de semaine"><button class="icon-btn" data-act="week" data-d="-1" ' + (wIdx <= -1 ? 'disabled' : '') + ' aria-label="Semaine précédente">' + i('left') + '</button><button class="btn ghost sm" data-act="week" data-d="0">' + (wIdx === 0 ? 'Cette semaine' : wIdx === 1 ? 'Semaine prochaine' : wIdx < 0 ? 'Semaine passée' : 'Dans ' + wIdx + ' semaines') + '</button><button class="icon-btn" data-act="week" data-d="1" ' + (wIdx >= 2 ? 'disabled' : '') + ' aria-label="Semaine suivante">' + i('right') + '</button></div>' +
      (services.length > 1 ? '<div class="seg" role="tablist">' + services.map((s) => '<button role="tab" aria-selected="' + (u.service === s) + '" class="' + (u.service === s ? 'on' : '') + '" data-act="service" data-s="' + s + '">' + T.SERVICES[s].nom + '</button>').join('') + '</div>' : '') +
      '<div class="seg" role="tablist" aria-label="Affichage"><button class="on" aria-selected="true">' + i('grid', 15) + 'Semaine</button><button data-act="to-day">' + i('rows', 15) + 'Jour</button></div></div></div>';

    if (!any) return head + '<div class="wrap">' + T.empty('cal', 'Menus pas encore publiés', 'La cuisine centrale publie les menus le jeudi pour la semaine suivante. Vous recevrez une notification dès leur mise en ligne.', '<button class="btn ghost" data-act="week" data-d="0">Revenir à cette semaine</button>') + '</div>';

    const note = allergy ? '<p class="note wrap">' + i('alert', 16) + '<span>Les plats contenant <b>' + allergy + '</b> sont signalés, selon les préférences de <a href="#client-compte">votre profil</a>.</span></p>' : '';
    const cols = slots.length;
    const grid = '<div class="menu-card" style="--cols:' + cols + '"><div class="mc-corner"></div>' +
      slots.map(({ d, st }) => '<div class="mc-day' + (d === T.TODAY ? ' today' : '') + '"><span class="mc-dn">' + f.jourCourt(d) + '</span><span class="mc-num">' + f.num(d) + '</span>' + slotTag(st) + '</div>').join('') +
      T.CATS.map((c) => '<div class="mc-cat">' + c.pluriel + '</div>' + slots.map(({ d, st }) => '<div class="mc-cell">' + (st.meal ? (st.meal.items[c.id] || []).map((id) => dishLine(id, st.meal.pdj === id)).join('') : '') + '</div>').join('')).join('') +
      '<div class="mc-cat"></div>' + slots.map(({ d, st }) => '<div class="mc-act">' + slotAction(d, st) + '</div>').join('') + '</div>';

    const list = '<div class="menu-list">' + slots.map(({ d, st }) => '<article class="ml-day' + (d === T.TODAY ? ' today' : '') + '"><header><div><b>' + cap(f.jourLong(d)) + '</b>' + slotTag(st) + '</div>' + slotAction(d, st) + '</header>' +
      (st.meal ? T.CATS.map((c) => (st.meal.items[c.id] || []).length ? '<div class="ml-row"><span>' + c.pluriel + '</span><div>' + st.meal.items[c.id].map((id) => dishLine(id, st.meal.pdj === id)).join('') + '</div></div>' : '').join('') : '<p class="muted pad">Pas de service ce jour.</p>') + '</article>').join('') + '</div>';

    return head + note + '<div class="wrap">' + grid + list + '<p class="legend"><span class="pdj-mark">Plat du jour</span> recommandé par le chef · ' + i('leaf', 13) + ' végétarien · ' + i('alert', 13) + ' allergène signalé · Cliquez sur un plat pour voir sa composition.</p></div>';
  };
  function dishLine(id, pdj) {
    const d = T.dishes[id]; const warn = d.a.some((a) => T.me.allergies.includes(a));
    return '<button class="dl' + (pdj ? ' pdj' : '') + (warn ? ' warn' : '') + '" data-act="dish" data-id="' + id + '"><span class="dl-pic">' + T.plate(d) + '</span><span class="dl-name">' + (pdj ? '<span class="pdj-mark">Plat du jour</span>' : '') + esc(d.nom) + (d.l.includes('vege') ? i('leaf', 13, 'vg') : '') + (warn ? i('alert', 13, 'wa') : '') + '</span></button>';
  }
  function slotAction(d, st) {
    if (!st.meal) return '';
    if (st.order) return '<button class="btn ghost sm" data-go="client-jour" data-day="' + d + '" data-service="' + st.meal.service + '">' + (st.open ? 'Modifier' : 'Voir') + '</button>';
    if (st.open) return '<button class="btn primary sm" data-go="client-jour" data-day="' + d + '" data-service="' + st.meal.service + '">' + (st.inB ? 'Modifier' : 'Composer') + '</button>';
    return '<button class="btn ghost sm" data-go="client-jour" data-day="' + d + '" data-service="' + st.meal.service + '">Voir</button>';
  }
  T.act.week = (el) => { const u = S().ui; const dd = +el.dataset.d; u.week = dd === 0 ? T.W0 : ymd(addDays(parse(u.week), 7 * dd)); T.refresh(); };
  T.act.service = (el) => { S().ui.service = el.dataset.s; S().ui.sel = null; T.refresh(); };
  T.act['to-day'] = () => {
    const u = S().ui; const wk = weekDays(u.week);
    u.day = wk.find((d) => slot(d, u.service).meal && slot(d, u.service).open) || wk.find((d) => d >= T.TODAY) || wk[0];
    T.go('client-jour');
  };
  T.act.dish = (el) => T.dishModal(T.dishes[el.dataset.id]);

  /* ================= Détail d'un jour & composition ================= */
  function initSel(date, s, st) {
    const u = S().ui; const key = date + '|' + s;
    if (u.sel && u.sel.key === key) return u.sel;
    const src = st.inB || st.order;
    const d = {};
    if (src) src.dishes.forEach((id) => (d[T.dishes[id].cat] = id));
    u.sel = { key, d, qty: src ? src.qty : 1, retrait: src ? src.retrait : 'place', comment: src ? src.comment : '', err: '' };
    return u.sel;
  }
  T.pages['client-jour'] = () => {
    const u = S().ui, e = E();
    if (!u.day) { const n = nextOpen(); u.day = n ? n.d : T.TODAY; if (n) u.service = n.s; }
    const date = u.day; const services = Object.keys(e.services);
    const wk = weekDays(T.date.ymd(T.date.monday(parse(date))));
    const st = slot(date, u.service);
    const ribbon = '<div class="ribbon wrap"><button class="icon-btn" data-act="day" data-d="-7" aria-label="Semaine précédente">' + i('left') + '</button><div class="rb-days">' + wk.map((d) => { const a = slot(d, u.service); return '<button class="rb' + (d === date ? ' on' : '') + (a.meal ? '' : ' off') + '" data-act="day" data-set="' + d + '" aria-pressed="' + (d === date) + '"><small>' + f.jourCourt(d) + '</small><b>' + f.num(d) + '</b><i class="' + (a.order ? 'ok' : a.inB ? 'cart' : a.meal && a.open ? 'open' : '') + '"></i></button>'; }).join('') + '</div><button class="icon-btn" data-act="day" data-d="7" aria-label="Semaine suivante">' + i('right') + '</button>' +
      (services.length > 1 ? '<div class="seg">' + services.map((s) => '<button class="' + (u.service === s ? 'on' : '') + '" data-act="service" data-s="' + s + '">' + T.SERVICES[s].nom + '</button>').join('') + '</div>' : '') + '<a class="tlink" href="#client-menus">' + i('grid', 15) + 'Vue semaine</a></div>';

    const titre = '<h1>' + cap(f.jourLong(date)) + '<span>' + T.SERVICES[u.service].nom + (st.start ? ' · ' + f.heure(st.start) : '') + '</span></h1>';
    if (!st.meal) return ribbon + '<div class="wrap day-head">' + titre + '</div><div class="wrap">' + T.empty('cal', st.none ? 'Pas de service ce jour-là' : 'Menu pas encore publié', st.none ? 'Votre établissement n\'assure pas ce service ce jour-là. Choisissez une autre date dans le bandeau ci-dessus.' : 'Le menu de ce service sera publié prochainement par la cuisine centrale.') + '</div>';

    const sel = initSel(date, u.service, st);
    const locked = !st.open;
    let banner = '';
    if (st.order && st.open) banner = '<div class="banner ok">' + i('check', 18) + '<div><b>Vous avez déjà commandé ce repas.</b> Vous pouvez le modifier jusqu\'au ' + f.dateHeure(st.dl) + '.</div></div>';
    else if (st.order) banner = '<div class="banner ok">' + i('check', 18) + '<div><b>Repas commandé.</b> ' + (st.past ? 'Ce service est passé.' : 'Les modifications sont closes depuis le ' + f.dateHeure(st.dl) + '.') + '</div></div>';
    else if (locked) banner = '<div class="banner muted">' + i('lock', 18) + '<div><b>Commandes closes.</b> La date limite était le ' + f.dateHeure(st.dl) + '. Pour un besoin exceptionnel, contactez la cuisine centrale.</div></div>';
    else if (st.dl.getTime() - now() < 6 * 36e5) banner = '<div class="banner hot">' + i('clock', 18) + '<div><b>Clôture ' + f.relatif(st.dl) + '.</b> Validez votre commande avant le ' + f.dateHeure(st.dl) + '.</div></div>';

    const meta = '<dl class="day-meta"><div><dt>Prix du plateau</dt><dd>' + f.prix(e.tarif) + '</dd></div><div><dt>Commande jusqu\'au</dt><dd>' + f.dateHeure(st.dl) + '</dd></div><div><dt>Disponibilité</dt><dd>' + (st.rest ? st.rest + ' plateaux' : 'Complet') + '</dd></div></dl>';

    const cats = T.CATS.filter((c) => (st.meal.items[c.id] || []).length).map((c) => {
      const ids = st.meal.items[c.id];
      return '<section class="cat-block"><div class="cb-head"><h2>' + c.nom + '</h2><span class="muted small">' + (c.requis ? 'Obligatoire · 1 choix' : 'Facultatif · 1 choix') + '</span>' + (sel.d[c.id] && !locked ? '<button class="tlink" data-act="unpick" data-cat="' + c.id + '">Retirer</button>' : '') + '</div><div class="picks">' +
        ids.map((id) => { const d = T.dishes[id]; const on = sel.d[c.id] === id; const warn = d.a.filter((a) => T.me.allergies.includes(a)); const pdj = st.meal.pdj === id;
          return '<div class="pick' + (on ? ' on' : '') + (pdj ? ' is-pdj' : '') + '"><button class="pick-main" data-act="pick" data-cat="' + c.id + '" data-id="' + id + '" aria-pressed="' + on + '"' + (locked ? ' disabled' : '') + '><span class="pick-pic">' + T.plate(d) + (pdj ? '<span class="pdj-flag">Plat du jour</span>' : '') + '</span><span class="pick-body"><b>' + esc(d.nom) + '</b><span class="labs">' + T.labels(d, 2) + '</span><span class="meta">' + d.n.kcal + ' kcal · ' + (d.a.length ? d.a.map((a) => T.ALLERGENES[a]).join(', ') : 'Sans allergène majeur') + '</span>' + (warn.length ? '<span class="warn-line">' + i('alert', 14) + 'Contient ' + warn.map((a) => T.ALLERGENES[a].toLowerCase()).join(', ') + '</span>' : '') + '</span><span class="pick-check">' + i('check', 16) + '</span></button><button class="pick-info" data-act="dish" data-id="' + id + '" aria-label="Composition de ' + esc(d.nom) + '">' + i('info', 18) + '</button></div>';
        }).join('') + '</div></section>';
    }).join('');

    const chosen = T.CATS.filter((c) => sel.d[c.id]);
    const kcal = chosen.reduce((a, c) => a + T.dishes[sel.d[c.id]].n.kcal, 0);
    const maxQty = e.type === 'caserne' ? 6 : 1;
    const editing = st.order ? 'order' : st.inB ? 'basket' : 'new';
    const cta = locked ? '' : '<button class="btn primary block lg" data-act="add-meal"' + (st.rest < sel.qty && editing === 'new' ? ' disabled' : '') + '>' + (editing === 'order' ? 'Enregistrer la modification' : editing === 'basket' ? 'Mettre à jour ma commande' : 'Ajouter à ma commande') + '</button>';
    const tray = '<aside class="tray"><div class="tray-in"><h2>Votre plateau</h2>' +
      (chosen.length ? '<ul class="tray-list">' + T.CATS.map((c) => { const id = sel.d[c.id]; return id ? '<li><span class="tl-pic">' + T.plate(T.dishes[id]) + '</span><span><small>' + c.nom + '</small>' + esc(T.dishes[id].nom) + '</span></li>' : (c.requis ? '<li class="miss"><span class="tl-pic"></span><span><small>' + c.nom + '</small>À choisir</span></li>' : ''); }).join('') + '</ul><p class="small muted">' + kcal + ' kcal au total</p>'
        : '<p class="muted">Choisissez vos plats dans la liste, ou laissez le chef composer pour vous.</p>' + (locked ? '' : '<button class="btn ghost block" data-act="chef">' + i('star', 16) + 'Suggestion du chef</button>')) +
      (locked ? '' : '<div class="tray-opts"><div class="field row"><label>Plateaux</label><div class="stepper"><button data-act="qty" data-d="-1" aria-label="Moins" ' + (sel.qty <= 1 ? 'disabled' : '') + '>' + i('minus', 16) + '</button><output>' + sel.qty + '</output><button data-act="qty" data-d="1" aria-label="Plus" ' + (sel.qty >= maxQty ? 'disabled' : '') + '>' + i('plus', 16) + '</button></div></div>' +
        (maxQty > 1 ? '<p class="small muted">Jusqu\'à ' + maxQty + ' plateaux pour l\'équipe de garde.</p>' : '') +
        (e.retrait.length > 1 ? '<fieldset class="field"><legend>Retrait</legend><div class="radios">' + e.retrait.map((r) => '<label class="radio"><input type="radio" name="retrait" value="' + r + '" data-on="retrait"' + (sel.retrait === r ? ' checked' : '') + '><span>' + (r === 'place' ? 'Sur place, au self' : 'Panier repas à emporter') + '</span></label>').join('') + '</div></fieldset>' : '') +
        '<div class="field"><label for="cmt">Remarque pour la cuisine <span class="muted">(facultatif)</span></label><textarea id="cmt" rows="2" maxlength="140" data-on="comment" placeholder="Ex. sans sauce, retour d\'intervention tardif…">' + esc(sel.comment) + '</textarea></div></div>') +
      '<div class="tray-total"><span>Total</span><b>' + f.prix(e.tarif * sel.qty) + '</b></div>' +
      (sel.err ? '<p class="form-err" role="alert">' + i('alert', 16) + sel.err + '</p>' : '') + cta +
      (editing !== 'new' && !locked ? '<button class="btn ghost block danger-txt" data-act="' + (editing === 'order' ? 'cancel-order' : 'remove-basket') + '" data-id="' + (st.order ? st.order.id : '') + '">' + (editing === 'order' ? 'Annuler ce repas' : 'Retirer de ma commande') + '</button>' : '') + '</div></aside>';

    const mobileBar = locked ? '' : '<div class="m-bar"><div><b>' + f.prix(e.tarif * sel.qty) + '</b><small>' + f.plur(chosen.length, 'plat') + ' · ' + f.plur(sel.qty, 'plateau', 'plateaux') + '</small></div><button class="btn primary" data-act="add-meal">' + (editing === 'new' ? 'Ajouter' : 'Enregistrer') + '</button></div>';

    return ribbon + '<div class="wrap day-head">' + titre + meta + '</div><div class="wrap">' + banner + '</div><div class="wrap day-grid"><div class="cats">' + cats + '</div>' + tray + '</div>' + mobileBar;
  };
  T.act.day = (el) => { const u = S().ui; u.day = el.dataset.set || ymd(addDays(parse(u.day), +el.dataset.d)); u.sel = null; T.refresh(); };
  T.act.pick = (el) => { const sel = S().ui.sel; sel.d[el.dataset.cat] = el.dataset.id; sel.err = ''; T.refresh(); };
  T.act.unpick = (el) => { delete S().ui.sel.d[el.dataset.cat]; T.refresh(); };
  T.act.qty = (el) => { const sel = S().ui.sel; sel.qty = Math.max(1, sel.qty + +el.dataset.d); T.refresh(); };
  T.on.retrait = (el) => { S().ui.sel.retrait = el.value; };
  T.on.comment = (el) => { S().ui.sel.comment = el.value; };
  T.act.chef = () => {
    const u = S().ui; const st = slot(u.day, u.service); const sel = u.sel;
    T.CATS.forEach((c) => { const ids = (st.meal.items[c.id] || []).filter((id) => !T.dishes[id].a.some((a) => T.me.allergies.includes(a))); if (ids.length) sel.d[c.id] = c.id === 'plat' && ids.includes(st.meal.pdj) ? st.meal.pdj : ids[0]; });
    T.refresh(); T.toast('Plateau composé selon la suggestion du chef, en tenant compte de vos allergies', 'info');
  };
  T.act['add-meal'] = () => {
    const u = S().ui; const st = slot(u.day, u.service); const sel = u.sel; const e = E();
    if (!st.open) { T.toast('Les commandes sont closes pour ce service.', 'err'); return; }
    if (!sel.d.plat) { sel.err = 'Choisissez au moins un plat principal.'; T.refresh(); const t = document.querySelector('.tray .form-err'); if (t) t.scrollIntoView({ block: 'center', behavior: 'smooth' }); return; }
    const dishes = T.CATS.map((c) => sel.d[c.id]).filter(Boolean);
    if (st.order) {
      Object.assign(st.order, { dishes, qty: sel.qty, retrait: sel.retrait, comment: sel.comment, modified: new Date().toISOString(), statut: 'attente' });
      T.journal.unshift({ at: new Date().toISOString(), order: st.order.id, user: 'u0', etab: e.id, action: 'Modification', detail: 'Composition mise à jour par le convive' });
      T.toast('Modification enregistrée. La cuisine la validera sous peu.');
      T.refresh(); return;
    }
    const item = { date: u.day, service: u.service, meal: st.meal.id, dishes, qty: sel.qty, retrait: sel.retrait, comment: sel.comment };
    const b = S().basket; const k = b.findIndex((x) => x.date === u.day && x.service === u.service);
    if (k >= 0) b[k] = item; else b.push(item);
    b.sort((x, y) => (x.date + x.service < y.date + y.service ? -1 : 1));
    T.render(false);
    T.toast(k >= 0 ? 'Repas mis à jour dans votre commande' : 'Repas ajouté à votre commande', 'ok', { label: 'Voir ma commande', fn: () => T.go('client-panier') });
  };
  T.act['remove-basket'] = () => { const u = S().ui; S().basket = S().basket.filter((x) => !(x.date === u.day && x.service === u.service)); u.sel = null; T.render(false); T.toast('Repas retiré de votre commande'); };

  /* ================= Parcours de commande ================= */
  T.pages['client-panier'] = () => {
    const u = S().ui; const b = S().basket; const e = E();
    const step = u.step || 1;
    const steps = '<ol class="steps" aria-label="Étapes de la commande">' + ['Vos repas', 'Vérification', 'Confirmation'].map((l, k) => '<li class="' + (k + 1 === step ? 'on' : k + 1 < step ? 'done' : '') + '"' + (k + 1 === step ? ' aria-current="step"' : '') + '><span>' + (k + 1 < step ? i('check', 14) : k + 1) + '</span>' + l + '</li>').join('') + '</ol>';
    if (step === 3) return confirmation(steps);
    if (!b.length) return '<div class="wrap narrow page-head"><h1>Ma commande</h1></div><div class="wrap narrow">' + T.empty('bag', 'Votre commande est vide', 'Composez vos plateaux depuis les menus de la semaine : ils s\'ajouteront ici avant validation.', '<button class="btn primary" data-go="client-menus">Voir les menus</button>') + '</div>';
    const total = b.reduce((a, x) => a + x.qty * e.tarif, 0);
    const expired = b.filter((x) => T.deadline(e.id, x.date, x.service).getTime() < now());
    const rows = b.map((x, k) => {
      const dl = T.deadline(e.id, x.date, x.service); const exp = dl.getTime() < now(); const soon = !exp && dl.getTime() - now() < 6 * 36e5;
      return '<article class="bk' + (exp ? ' exp' : '') + '"><div class="bk-date"><b>' + f.num(x.date) + '</b><small>' + f.jourCourt(x.date) + ' ' + f.mois(x.date) + '</small></div><div class="bk-body"><h3>' + T.SERVICES[x.service].nom + ' · ' + cap(f.jourLong(x.date)) + '</h3><div class="bk-plates">' + x.dishes.map((id) => '<span title="' + esc(T.dishes[id].nom) + '">' + T.plate(T.dishes[id]) + '</span>').join('') + '</div><p class="small">' + x.dishes.map((id) => esc(T.dishes[id].nom)).join(' · ') + '</p>' +
        (x.comment ? '<p class="small muted">« ' + esc(x.comment) + ' »</p>' : '') +
        '<p class="bk-dl ' + (exp ? 'err' : soon ? 'hot' : '') + '">' + i(exp ? 'alert' : 'clock', 14) + (exp ? 'Date limite dépassée : retirez ce repas pour valider' : 'À valider avant le ' + f.dateHeure(dl)) + '</p></div>' +
        '<div class="bk-side"><div class="stepper sm"><button data-act="bqty" data-k="' + k + '" data-d="-1" aria-label="Moins" ' + (x.qty <= 1 ? 'disabled' : '') + '>' + i('minus', 14) + '</button><output>' + x.qty + '</output><button data-act="bqty" data-k="' + k + '" data-d="1" aria-label="Plus" ' + (x.qty >= (e.type === 'caserne' ? 6 : 1) ? 'disabled' : '') + '>' + i('plus', 14) + '</button></div><b class="bk-price">' + f.prix(x.qty * e.tarif) + '</b><div class="bk-acts"><button class="tlink" data-go="client-jour" data-day="' + x.date + '" data-service="' + x.service + '">Modifier</button><button class="tlink danger-txt" data-act="bdel" data-k="' + k + '">Retirer</button></div></div></article>';
    }).join('');
    const summary = '<aside class="sum"><h2>Récapitulatif</h2><dl><div><dt>Repas</dt><dd>' + b.length + '</dd></div><div><dt>Plateaux</dt><dd>' + b.reduce((a, x) => a + x.qty, 0) + '</dd></div><div><dt>Prix unitaire</dt><dd>' + f.prix(e.tarif) + '</dd></div><div class="tot"><dt>Total</dt><dd>' + f.prix(total) + '</dd></div></dl><p class="small muted">Facturé à ' + esc(e.court) + ' et imputé sur votre compte convive, selon les conditions de votre établissement.</p>' +
      (step === 1 ? '<button class="btn primary block lg" data-act="step" data-s="2"' + (expired.length ? ' disabled' : '') + '>Vérifier ma commande</button>' : '<button class="btn primary block lg" id="validate" data-act="validate">Valider la commande</button><button class="btn ghost block" data-act="step" data-s="1">Revenir aux repas</button>') +
      (expired.length ? '<p class="form-err">' + i('alert', 16) + f.plur(expired.length, 'repas') + ' ne peu' + (expired.length > 1 ? 'vent' : 't') + ' plus être commandé' + (expired.length > 1 ? 's' : '') + '.</p>' : '') + '<button class="tlink" data-go="client-menus">' + i('plus', 14) + 'Ajouter un autre repas</button></aside>';
    if (step === 2) {
      const recap = '<div class="recap"><h2>Vérifiez avant de valider</h2><table class="tbl"><thead><tr><th>Repas</th><th>Composition</th><th>Retrait</th><th class="num">Plateaux</th><th class="num">Montant</th></tr></thead><tbody>' + b.map((x) => '<tr><td><b>' + cap(f.jour(x.date)) + '</b><br><span class="muted">' + T.SERVICES[x.service].nom + '</span></td><td>' + x.dishes.map((id) => esc(T.dishes[id].nom)).join('<br>') + (x.comment ? '<br><span class="muted">« ' + esc(x.comment) + ' »</span>' : '') + '</td><td>' + (x.retrait === 'panier' ? 'Panier repas' : 'Sur place') + '</td><td class="num">' + x.qty + '</td><td class="num">' + f.prix(x.qty * e.tarif) + '</td></tr>').join('') + '</tbody></table>' +
        '<div class="info-box">' + i('info', 18) + '<p>Vos repas seront transmis à la cuisine centrale, qui confirme chaque commande. Vous pourrez la modifier ou l\'annuler jusqu\'à ' + e.delai + ' h avant le service.</p></div></div>';
      return '<div class="wrap page-head"><h1>Vérification</h1>' + steps + '</div><div class="wrap cart-grid">' + recap + summary + '</div>';
    }
    return '<div class="wrap page-head"><h1>Ma commande</h1>' + steps + '</div><div class="wrap cart-grid"><div class="bk-list">' + rows + '</div>' + summary + '</div>';
  };
  T.act.bqty = (el) => { const x = S().basket[+el.dataset.k]; x.qty = Math.max(1, x.qty + +el.dataset.d); T.refresh(); };
  T.act.bdel = (el) => { const k = +el.dataset.k; const [x] = S().basket.splice(k, 1); T.render(false); T.toast('Repas du ' + f.jour(x.date) + ' retiré', 'ok', { label: 'Annuler', fn: () => { S().basket.splice(k, 0, x); T.render(false); } }); };
  T.act.step = (el) => { S().ui.step = +el.dataset.s; T.refresh(); window.scrollTo(0, 0); };
  T.act.validate = (el) => {
    const e = E(); const b = S().basket;
    if (b.some((x) => T.deadline(e.id, x.date, x.service).getTime() < now())) { S().ui.step = 1; T.refresh(); T.toast('Un repas a dépassé sa date limite pendant votre saisie.', 'err'); return; }
    el.disabled = true; el.innerHTML = '<span class="spin"></span>Envoi à la cuisine…';
    setTimeout(() => {
      const created = [];
      let n = Math.max(...T.orders.map((o) => +o.id.slice(3))) + 1;
      b.forEach((x) => { const o = { id: 'TB-' + n++, user: 'u0', etab: e.id, meal: x.meal, date: x.date, service: x.service, dishes: x.dishes, qty: x.qty, comment: x.comment, retrait: x.retrait, statut: 'attente', created: new Date().toISOString(), modified: null, prix: e.tarif }; T.orders.push(o); created.push(o); });
      S().last = created; S().basket = []; S().ui.step = 3; S().ui.sel = null;
      T.render(false);
    }, 900);
  };
  function confirmation(steps) {
    const c = S().last || []; const e = E();
    const tot = c.reduce((a, o) => a + o.qty * o.prix, 0);
    return '<div class="wrap page-head"><h1 class="sr-only">Commande envoyée</h1>' + steps + '</div><div class="wrap narrow confirm"><div class="cf-mark">' + i('check', 34) + '</div><h2>Commande envoyée à la cuisine</h2><p class="muted">Vous recevrez une notification dès qu\'elle sera validée. Un récapitulatif a été envoyé à ' + esc(T.me.email) + '.</p>' +
      '<div class="ticket"><div class="tk-head">' + T.logo() + '<span>' + esc(e.court) + '</span></div><div class="tk-perf"></div>' + c.map((o) => '<div class="tk-row"><div><b>' + cap(f.jour(o.date)) + ' · ' + T.SERVICES[o.service].nom + '</b><small>' + o.dishes.map((id) => esc(T.dishes[id].nom)).join(', ') + '</small></div><span class="mono">' + o.id + '</span></div>').join('') + '<div class="tk-perf"></div><div class="tk-tot"><span>' + f.plur(c.length, 'repas') + '</span><b>' + f.prix(tot) + '</b></div></div>' +
      '<div class="cf-acts"><button class="btn primary" data-act="after-confirm" data-to="client-commandes">Suivre mes commandes</button><button class="btn ghost" data-act="after-confirm" data-to="client-accueil">Retour à l\'accueil</button></div></div>';
  }
  T.act['after-confirm'] = (el) => { S().ui.step = 1; T.go(el.dataset.to); };

  /* ================= Mes commandes ================= */
  function orderLine(o, compact) {
    const start = T.serviceStart(o.etab, o.date, o.service), dl = T.deadline(o.etab, o.date, o.service);
    const canEdit = o.statut !== 'annulee' && dl.getTime() > now();
    return '<article class="ol' + (o.statut === 'annulee' ? ' cancel' : '') + '"><div class="ol-date"><b>' + f.num(o.date) + '</b><small>' + f.mois(o.date) + '</small></div><button class="ol-body" data-act="order-detail" data-id="' + o.id + '"><span class="ol-t">' + cap(f.jourNom(o.date)) + ' · ' + T.SERVICES[o.service].nom + ' <span class="muted">' + f.heure(start) + '</span></span><span class="ol-d">' + o.dishes.map((id) => esc(T.dishes[id].nom)).join(' · ') + '</span></button>' +
      '<div class="ol-side">' + T.statut(o.statut) + (compact ? '' : '<span class="ol-p">' + (o.qty > 1 ? o.qty + ' × ' : '') + f.prix(o.prix) + '</span>') + (canEdit && !compact ? '<span class="ol-acts"><button class="tlink" data-go="client-jour" data-day="' + o.date + '" data-service="' + o.service + '">Modifier</button><button class="tlink danger-txt" data-act="cancel-order" data-id="' + o.id + '">Annuler</button></span>' : '') + '</div></article>';
  }
  T.pages['client-commandes'] = () => {
    const u = S().ui; const tab = u.cTab || 'avenir';
    const all = mine();
    const isFut = (o) => T.serviceStart(o.etab, o.date, o.service).getTime() > now();
    const sets = { avenir: all.filter((o) => isFut(o) && o.statut !== 'annulee').sort((a, b) => (a.date + a.service < b.date + b.service ? -1 : 1)), passees: all.filter((o) => !isFut(o) && o.statut !== 'annulee').sort((a, b) => (a.date < b.date ? 1 : -1)), annulees: all.filter((o) => o.statut === 'annulee') };
    const list = sets[tab];
    const spent = sets.passees.reduce((a, o) => a + o.qty * o.prix, 0);
    const tabs = '<div class="tabs" role="tablist">' + [['avenir', 'À venir'], ['passees', 'Passées'], ['annulees', 'Annulées']].map(([k, l]) => '<button role="tab" aria-selected="' + (tab === k) + '" class="' + (tab === k ? 'on' : '') + '" data-act="ctab" data-t="' + k + '">' + l + ' <em>' + sets[k].length + '</em></button>').join('') + '</div>';
    const groups = {};
    list.forEach((o) => { const w = ymd(T.date.monday(parse(o.date))); (groups[w] = groups[w] || []).push(o); });
    const body = list.length ? Object.keys(groups).map((w) => '<section class="og"><h2>Semaine ' + f.semaine(w) + '</h2>' + groups[w].map((o) => orderLine(o)).join('') + '</section>').join('')
      : tab === 'avenir' ? T.empty('cal', 'Aucun repas à venir', 'Les menus des prochains jours sont ouverts à la commande.', '<button class="btn primary" data-go="client-menus">Commander un repas</button>') : T.empty('list', tab === 'annulees' ? 'Aucune annulation' : 'Aucun repas passé', tab === 'annulees' ? 'Les repas que vous annulez apparaîtront ici.' : 'Votre historique apparaîtra après votre premier repas.');
    return '<div class="wrap page-head"><div><h1>Mes commandes</h1><p class="muted">' + f.plur(sets.passees.length, 'repas servi') + ' ces trois dernières semaines · ' + f.prix(spent) + '</p></div><button class="btn primary" data-go="client-menus">' + i('plus', 16) + 'Commander</button></div><div class="wrap narrow-l">' + tabs + '<div class="order-list">' + body + '</div></div>';
  };
  T.act.ctab = (el) => { S().ui.cTab = el.dataset.t; T.refresh(); };
  T.act['order-detail'] = (el) => {
    const o = T.orders.find((x) => x.id === el.dataset.id); if (!o) return;
    const start = T.serviceStart(o.etab, o.date, o.service), dl = T.deadline(o.etab, o.date, o.service);
    const canEdit = o.statut !== 'annulee' && dl.getTime() > now();
    const steps = [['Commande passée', o.created, true], o.modified ? ['Modifiée', o.modified, true] : null, ['Validée par la cuisine', null, ['validee', 'servie'].includes(o.statut)], ['Servie', start, o.statut === 'servie']].filter(Boolean);
    T.modal('<div class="m-head"><div><p class="eyebrow">Commande ' + o.id + '</p><h2>' + cap(f.jourLong(o.date)) + ' · ' + T.SERVICES[o.service].nom + '</h2></div><button class="x" data-act="close-modal" aria-label="Fermer">' + i('x') + '</button></div><div class="m-body">' +
      '<div class="od-head">' + T.statut(o.statut) + '<span>' + esc(T.etab(o.etab).court) + ' · ' + f.heure(start) + '</span></div>' +
      '<ul class="od-list">' + o.dishes.map((id) => { const d = T.dishes[id]; return '<li><span class="tl-pic">' + T.plate(d) + '</span><span><small>' + T.CATS.find((c) => c.id === d.cat).nom + '</small>' + esc(d.nom) + '</span></li>'; }).join('') + '</ul>' +
      '<dl class="od-meta"><div><dt>Plateaux</dt><dd>' + o.qty + '</dd></div><div><dt>Retrait</dt><dd>' + (o.retrait === 'panier' ? 'Panier repas' : 'Sur place') + '</dd></div><div><dt>Montant</dt><dd>' + f.prix(o.qty * o.prix) + '</dd></div>' + (o.comment ? '<div class="wide"><dt>Remarque</dt><dd>« ' + esc(o.comment) + ' »</dd></div>' : '') + '</dl>' +
      (o.statut === 'annulee' ? '' : '<h3>Suivi</h3><ol class="timeline">' + steps.map(([l, at, done]) => '<li class="' + (done ? 'done' : '') + '"><b>' + l + '</b>' + (at && done ? '<small>' + f.dateHeure(at) + '</small>' : '') + '</li>').join('') + '</ol>') +
      (canEdit ? '<p class="small muted">Modifiable jusqu\'au ' + f.dateHeure(dl) + '.</p>' : '') + '</div>' +
      (canEdit ? '<div class="m-foot"><button class="btn ghost danger-txt" data-act="cancel-order" data-id="' + o.id + '">Annuler ce repas</button><button class="btn primary" data-go="client-jour" data-day="' + o.date + '" data-service="' + o.service + '">Modifier</button></div>' : ''), { drawer: true });
  };
  T.act['cancel-order'] = (el) => {
    const o = T.orders.find((x) => x.id === el.dataset.id); if (!o) return;
    T.confirm('Annuler ce repas ?', 'Votre ' + T.SERVICES[o.service].nom.toLowerCase() + ' du ' + f.jourLong(o.date) + ' sera annulé et ne vous sera pas facturé.', 'Annuler le repas', () => {
      const prev = o.statut; o.statut = 'annulee';
      T.journal.unshift({ at: new Date().toISOString(), order: o.id, user: o.user, etab: o.etab, action: 'Annulation', detail: 'Commande annulée par le convive' });
      S().ui.sel = null; T.render(false);
      T.toast('Repas du ' + f.jour(o.date) + ' annulé', 'ok', { label: 'Rétablir', fn: () => { o.statut = prev; T.journal.shift(); T.render(false); } });
    }, true);
  };

  /* ================= Mon compte ================= */
  T.pages['client-compte'] = () => {
    const me = T.me, e = E();
    const fld = (id, l, v, t = 'text', ac = '') => '<div class="field"><label for="' + id + '">' + l + '</label><input id="' + id + '" type="' + t + '" value="' + esc(v) + '"' + (ac ? ' autocomplete="' + ac + '"' : '') + '></div>';
    return '<div class="wrap page-head"><div><h1>Mon compte</h1><p class="muted">Convive depuis le ' + f.date(me.depuis) + '</p></div></div><form class="wrap account" id="acc-form" novalidate>' +
      '<section class="acc-sec"><div class="acc-intro"><h2>Identité</h2><p class="muted">Ces informations permettent à la cuisine de vous identifier lors du service.</p></div><div class="acc-fields grid2">' + fld('a-prenom', 'Prénom', me.prenom, 'text', 'given-name') + fld('a-nom', 'Nom', me.nom, 'text', 'family-name') + fld('a-email', 'Adresse e-mail', me.email, 'email', 'email') + fld('a-tel', 'Téléphone mobile', me.tel, 'tel', 'tel') + '</div></section>' +
      '<section class="acc-sec"><div class="acc-intro"><h2>Établissement</h2><p class="muted">Votre rattachement détermine les menus, horaires et tarifs proposés.</p></div><div class="acc-fields"><div class="etab-card"><span class="ec-ic">' + i('building', 22) + '</span><div><b>' + esc(e.nom) + '</b><p>' + esc(e.adresse) + '</p><p class="small muted">' + esc(me.fonction) + ' · ' + f.prix(e.tarif) + ' le plateau · commande ' + e.delai + ' h avant le service</p></div><button type="button" class="btn ghost sm" data-act="ask-change">Demander un changement</button></div></div></section>' +
      '<section class="acc-sec"><div class="acc-intro"><h2>Préférences alimentaires</h2><p class="muted">Les plats concernés sont signalés dans les menus. La cuisine en est informée.</p></div><div class="acc-fields"><div class="field"><label for="a-regime">Régime</label><select id="a-regime">' + [['aucun', 'Aucun régime particulier'], ['vege', 'Végétarien'], ['sans_porc', 'Sans porc'], ['sans_gluten', 'Sans gluten (sur avis médical)']].map(([k, l]) => '<option value="' + k + '"' + (me.regime === k ? ' selected' : '') + '>' + l + '</option>').join('') + '</select></div><fieldset class="field"><legend>Allergies à signaler</legend><div class="checks">' + Object.keys(T.ALLERGENES).map((a) => '<label class="check"><input type="checkbox" name="allerg" value="' + a + '"' + (me.allergies.includes(a) ? ' checked' : '') + '><span>' + T.ALLERGENES[a] + '</span></label>').join('') + '</div></fieldset></div></section>' +
      '<section class="acc-sec"><div class="acc-intro"><h2>Notifications</h2><p class="muted">Par e-mail, à ' + esc(me.email) + '.</p></div><div class="acc-fields">' + [['menus', 'Publication des nouveaux menus'], ['rappel', 'Rappel la veille de la clôture des commandes'], ['validation', 'Validation de mes commandes par la cuisine'], ['sms', 'Recevoir aussi les rappels par SMS']].map(([k, l]) => '<label class="switch"><input type="checkbox" name="notif" value="' + k + '"' + (me.notif[k] ? ' checked' : '') + '><span class="sw"></span><span>' + l + '</span></label>').join('') + '</div></section>' +
      '<div class="acc-foot"><p class="form-err" id="acc-err" hidden></p><button type="button" class="btn ghost" data-act="acc-reset">Annuler les changements</button><button type="submit" class="btn primary">Enregistrer</button></div></form>';
  };
  T.act['ask-change'] = () => T.toast('Demande transmise à la cuisine centrale', 'info');
  T.act['acc-reset'] = () => { T.refresh(); T.toast('Modifications annulées', 'info'); };
  document.addEventListener('submit', (e) => {
    if (e.target.id !== 'acc-form') return;
    e.preventDefault();
    const v = (id) => document.getElementById(id).value.trim();
    const err = document.getElementById('acc-err');
    document.querySelectorAll('#acc-form .invalid').forEach((x) => x.classList.remove('invalid'));
    const bad = [];
    if (!v('a-prenom')) bad.push('a-prenom'); if (!v('a-nom')) bad.push('a-nom');
    if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(v('a-email'))) bad.push('a-email');
    if (bad.length) { bad.forEach((id) => document.getElementById(id).classList.add('invalid')); err.textContent = bad.includes('a-email') ? 'Vérifiez l\'adresse e-mail.' : 'Prénom et nom sont obligatoires.'; err.hidden = false; document.getElementById(bad[0]).focus(); return; }
    Object.assign(T.me, { prenom: v('a-prenom'), nom: v('a-nom'), email: v('a-email'), tel: v('a-tel'), regime: v('a-regime'), allergies: [...document.querySelectorAll('[name=allerg]:checked')].map((x) => x.value) });
    document.querySelectorAll('[name=notif]').forEach((x) => (T.me.notif[x.value] = x.checked));
    T.render(false); T.toast('Profil enregistré');
  });
})();
