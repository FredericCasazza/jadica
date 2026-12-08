/* Tablée — données fictives de démonstration.
   Le modèle reprend celui de l'application Symfony existante :
   Meal (date, période, établissements, publié) → Dish (catégorie) → Order (convive, couverts, commentaire, validation). */
(function () {
  const T = (window.T = window.T || {});

  /* ---------- Dates ---------- */
  const pad = (n) => String(n).padStart(2, '0');
  const ymd = (d) => d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
  const parse = (s) => { const [y, m, d] = s.split('-').map(Number); return new Date(y, m - 1, d); };
  const addDays = (d, n) => { const x = new Date(d); x.setDate(x.getDate() + n); return x; };
  const monday = (d) => { const x = new Date(d.getFullYear(), d.getMonth(), d.getDate()); const w = (x.getDay() + 6) % 7; return addDays(x, -w); };
  const dow = (s) => (parse(s).getDay() + 6) % 7 + 1; // 1 = lundi … 7 = dimanche
  T.date = { pad, ymd, parse, addDays, monday, dow };

  const NOW = new Date();
  T.now = () => new Date();
  const TODAY = ymd(NOW);
  const W0 = monday(NOW);
  T.W0 = ymd(W0);

  /* ---------- Hasard reproductible ---------- */
  let seed = 20261207;
  const rnd = () => (seed = (seed * 16807) % 2147483647) / 2147483647;
  const pick = (a) => a[Math.floor(rnd() * a.length)];
  const shuffle = (a) => { const b = a.slice(); for (let i = b.length - 1; i > 0; i--) { const j = Math.floor(rnd() * (i + 1)); [b[i], b[j]] = [b[j], b[i]]; } return b; };
  T.rnd = rnd;

  /* ---------- Référentiels ---------- */
  T.ALLERGENES = {
    gluten: 'Gluten', crustaces: 'Crustacés', oeufs: 'Œufs', poisson: 'Poisson', arachides: 'Arachides',
    soja: 'Soja', lait: 'Lait', fruits_coque: 'Fruits à coque', celeri: 'Céleri', moutarde: 'Moutarde',
    sesame: 'Sésame', sulfites: 'Sulfites', lupin: 'Lupin', mollusques: 'Mollusques'
  };
  T.LABELS = { vege: 'Végétarien', bio: 'Bio', local: 'Producteur local', maison: 'Fait maison', msc: 'Pêche durable' };
  T.CATS = [
    { id: 'entree', nom: 'Entrée', pluriel: 'Entrées', limite: 1 },
    { id: 'plat', nom: 'Plat', pluriel: 'Plats', limite: 1, requis: true },
    { id: 'garniture', nom: 'Accompagnement', pluriel: 'Accompagnements', limite: 1 },
    { id: 'laitage', nom: 'Fromage ou laitage', pluriel: 'Fromages & laitages', limite: 1 },
    { id: 'dessert', nom: 'Dessert', pluriel: 'Desserts', limite: 1 }
  ];
  T.SERVICES = { dej: { nom: 'Déjeuner', court: 'Midi' }, din: { nom: 'Dîner', court: 'Soir' } };
  T.JOURS = ['', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'];
  T.ROLES = { client: 'Client', chef: 'Chef cuisinier', admin: 'Administrateur' };
  T.TYPES = { caserne: 'Caserne', lycee: 'Lycée', college: 'Collège', formation: 'Centre de formation', admin: 'Administration' };

  /* ---------- Catalogue des plats ----------
     k = forme de l'illustration, c = couleurs [principale, secondaire, accent], a = allergènes, l = labels, n = [kcal, protéines, glucides, lipides, sel] */
  const D = [
    // Entrées
    ['e1', 'entree', 'Velouté de potimarron, crème de noisette', 'soupe', ['#E58B3A', '#F7E3C6', '#6F8A3C'], ['lait', 'fruits_coque'], ['vege', 'local', 'maison'], [145, 3, 14, 8, 0.7], 'Potimarron de la ferme du Bois-Joli, mouliné minute et relevé d\'une crème à la noisette torréfiée.'],
    ['e2', 'entree', 'Salade de lentilles vertes, échalotes', 'graine', ['#6E6A3A', '#9C8F55', '#C4623A'], ['moutarde'], ['vege', 'local'], [210, 11, 27, 6, 0.6], 'Lentilles vertes du Puy, vinaigrette à l\'échalote et persil plat.'],
    ['e3', 'entree', 'Carottes râpées au citron et cumin', 'rapee', ['#EE8A2E', '#F4A955', '#5E8C3A'], [], ['vege', 'bio'], [90, 1, 10, 5, 0.3], 'Carottes bio râpées le matin même, citron pressé et une pointe de cumin.'],
    ['e4', 'entree', 'Céleri rémoulade', 'rapee', ['#EDE3C8', '#D9CDA9', '#7C9A4E'], ['celeri', 'oeufs', 'moutarde'], ['vege', 'maison'], [160, 2, 6, 14, 0.8], 'Céleri-rave en julienne, mayonnaise maison à la moutarde à l\'ancienne.'],
    ['e5', 'entree', 'Betteraves vinaigrette à l\'échalote', 'rapee', ['#9E2A4B', '#B83A5E', '#6F8A3C'], ['moutarde'], ['vege', 'local'], [95, 2, 11, 4, 0.5], 'Betteraves cuites au four, vinaigrette douce et ciboulette.'],
    ['e6', 'entree', 'Taboulé aux herbes fraîches', 'graine', ['#E8CF8A', '#D9B865', '#4E8A3E'], ['gluten'], ['vege', 'maison'], [180, 5, 29, 5, 0.6], 'Semoule fine, menthe, persil, tomates et concombre, citron et huile d\'olive.'],
    ['e7', 'entree', 'Œufs mimosa', 'oeuf', ['#FBF5E6', '#F2B632', '#6F8A3C'], ['oeufs', 'moutarde'], ['vege'], [170, 9, 1, 14, 0.5], 'Œufs de plein air, farce au jaune et à la mayonnaise, ciboulette.'],
    ['e8', 'entree', 'Terrine de campagne, cornichons', 'terrine', ['#B9765A', '#8E5440', '#5E7F34'], ['sulfites', 'moutarde'], ['maison'], [240, 13, 2, 20, 1.4], 'Terrine de porc au poivre préparée par notre charcutier, cornichons croquants.'],
    ['e9', 'entree', 'Soupe à l\'oignon gratinée', 'soupe', ['#B9803E', '#E8C66A', '#7A5A2A'], ['gluten', 'lait'], ['maison'], [190, 7, 20, 9, 1.1], 'Oignons longuement confits, croûton et comté gratiné.'],
    ['e10', 'entree', 'Poireaux vinaigrette', 'rapee', ['#9DBF6B', '#E6EDC9', '#C4623A'], ['moutarde'], ['vege', 'local'], [110, 2, 7, 8, 0.4], 'Blancs de poireaux fondants, vinaigrette moutardée et œuf mimosa.'],
    ['e11', 'entree', 'Salade de chou rouge aux pommes', 'salade', ['#7C2E6B', '#A44A8E', '#9DBF5B'], [], ['vege', 'bio'], [100, 2, 12, 5, 0.3], 'Chou rouge émincé, pommes acidulées, graines de courge.'],
    ['e12', 'entree', 'Velouté Dubarry', 'soupe', ['#EFE6CF', '#FFFFFF', '#6F8A3C'], ['lait', 'celeri'], ['vege'], [130, 4, 11, 7, 0.7], 'Chou-fleur et pommes de terre, une touche de crème et de muscade.'],
    ['e13', 'entree', 'Maquereau au vin blanc', 'poisson', ['#C9CFD2', '#E9D9A8', '#E3B23C'], ['poisson', 'sulfites', 'celeri'], ['msc'], [200, 14, 3, 15, 1.0], 'Filets de maquereau marinés au vin blanc, carottes et oignons.'],
    // Plats
    ['p1', 'plat', 'Blanquette de veau à l\'ancienne', 'mijote', ['#EBDDB8', '#D9C48E', '#E58B3A'], ['lait', 'gluten', 'celeri'], ['maison', 'local'], [410, 31, 12, 26, 1.2], 'Veau du Limousin mijoté trois heures, champignons de Paris, sauce crème citronnée.'],
    ['p2', 'plat', 'Bœuf bourguignon', 'mijote', ['#6B2F22', '#8A4632', '#E58B3A'], ['sulfites', 'celeri', 'gluten'], ['maison'], [450, 34, 10, 29, 1.3], 'Paleron de bœuf charolais braisé au vin rouge, lardons et petits oignons.'],
    ['p3', 'plat', 'Filet de lieu, beurre blanc', 'poisson', ['#F3EADB', '#F1E3B4', '#E8CF4A'], ['poisson', 'lait', 'sulfites'], ['msc'], [320, 27, 2, 22, 0.9], 'Lieu noir de ligne, cuit à l\'unilatéral, beurre blanc au muscadet.'],
    ['p4', 'plat', 'Poulet fermier rôti au thym', 'volaille', ['#C9843A', '#E2A65B', '#5E7F34'], [], ['local'], [380, 36, 1, 25, 0.9], 'Cuisse de poulet fermier Label Rouge, rôtie au thym et à l\'ail en chemise.'],
    ['p5', 'plat', 'Dos de cabillaud en croûte d\'herbes', 'poisson', ['#F6EEE2', '#B8CC7A', '#E8CF4A'], ['poisson', 'gluten'], ['msc'], [340, 30, 9, 18, 0.8], 'Cabillaud de pêche durable, chapelure aux herbes fraîches et zeste de citron.'],
    ['p6', 'plat', 'Lasagnes aux épinards et ricotta', 'gratin', ['#E7B652', '#3F6B35', '#C4623A'], ['gluten', 'lait', 'oeufs'], ['vege', 'maison'], [430, 19, 41, 20, 1.1], 'Pâtes fraîches, épinards, ricotta et sauce tomate maison gratinées.'],
    ['p7', 'plat', 'Curry de pois chiches, lait de coco', 'mijote', ['#E2A73A', '#F1D9A0', '#4E8A3E'], [], ['vege'], [390, 14, 45, 16, 0.8], 'Pois chiches, épinards et patate douce mijotés au curry doux et lait de coco.'],
    ['p8', 'plat', 'Sauté de porc au caramel', 'mijote', ['#9A5326', '#C07A3A', '#5E8C3A'], ['soja', 'sesame'], [], [420, 29, 21, 23, 1.5], 'Échine de porc fondante, caramel au gingembre, sésame torréfié.'],
    ['p9', 'plat', 'Hachis parmentier', 'gratin', ['#E9C67A', '#8A4A2E', '#C98F3A'], ['lait', 'celeri'], ['maison'], [460, 26, 35, 23, 1.2], 'Bœuf effiloché, purée de pommes de terre au beurre, gratiné au four.'],
    ['p10', 'plat', 'Quiche lorraine', 'tarte_salee', ['#EDC65E', '#C98F3A', '#B9765A'], ['gluten', 'lait', 'oeufs'], ['maison'], [470, 17, 28, 32, 1.3], 'Pâte brisée pur beurre, appareil crème et œufs, lardons fumés.'],
    ['p11', 'plat', 'Tajine d\'agneau aux abricots', 'mijote', ['#A8582C', '#E59B3A', '#4E8A3E'], ['fruits_coque'], [], [470, 30, 31, 25, 1.0], 'Épaule d\'agneau confite, abricots secs, amandes et coriandre.'],
    ['p12', 'plat', 'Omelette aux fines herbes', 'omelette', ['#F2C94C', '#E8B23A', '#4E8A3E'], ['oeufs', 'lait'], ['vege'], [300, 19, 2, 24, 0.8], 'Œufs de plein air battus minute, ciboulette, cerfeuil et estragon.'],
    ['p13', 'plat', 'Rôti de dinde, jus corsé', 'viande', ['#E5C3A0', '#B07445', '#5E7F34'], ['celeri'], [], [340, 38, 3, 19, 1.0], 'Rôti de dinde française, jus réduit au thym.'],
    ['p14', 'plat', 'Croziflette au reblochon', 'gratin', ['#F0D48A', '#C9A34E', '#B9765A'], ['gluten', 'lait'], ['local'], [480, 20, 44, 25, 1.4], 'Crozets de Savoie, oignons fondants et reblochon fermier.'],
    ['p15', 'plat', 'Steak haché charolais', 'viande', ['#7A3A26', '#9B5236', '#5E8C3A'], [], ['local'], [360, 32, 0, 25, 0.6], 'Bœuf charolais haché du jour, cuisson à point.'],
    ['p16', 'plat', 'Falafels, sauce yaourt-menthe', 'boulettes', ['#9C7A35', '#F4EFE4', '#4E8A3E'], ['sesame', 'lait'], ['vege', 'maison'], [410, 15, 42, 19, 1.0], 'Falafels de pois chiches et herbes, sauce au yaourt grec et menthe.'],
    ['p17', 'plat', 'Pavé de saumon, sauce oseille', 'poisson', ['#F08F68', '#C9D58A', '#E8CF4A'], ['poisson', 'lait'], [], [390, 31, 3, 27, 0.8], 'Saumon d\'Écosse rôti, sauce crème à l\'oseille.'],
    ['p18', 'plat', 'Chili sin carne', 'mijote', ['#A3341F', '#C9562E', '#E8CF4A'], [], ['vege'], [380, 17, 48, 11, 1.0], 'Haricots rouges, maïs et poivrons mijotés aux épices douces.'],
    // Accompagnements
    ['g1', 'garniture', 'Gratin dauphinois', 'gratin', ['#EED596', '#D9B865', '#B98A3E'], ['lait'], ['maison', 'vege'], [260, 6, 27, 14, 0.6], 'Pommes de terre fondantes, crème et pointe d\'ail.'],
    ['g2', 'garniture', 'Riz pilaf', 'grain', ['#F4EEDC', '#E6DCC0', '#6F8A3C'], [], ['vege'], [180, 4, 38, 2, 0.4], 'Riz long grain nacré au beurre, bouillon de légumes.'],
    ['g3', 'garniture', 'Haricots verts persillés', 'legume_long', ['#4F8A35', '#6FA64A', '#E8DDB5'], [], ['vege', 'bio', 'local'], [70, 2, 8, 3, 0.2], 'Haricots verts extra-fins, beurre noisette et persil.'],
    ['g4', 'garniture', 'Purée de patates douces', 'puree', ['#EE8F45', '#F5B06A', '#4E8A3E'], ['lait'], ['vege'], [150, 2, 26, 4, 0.3], 'Patates douces écrasées au beurre et à la muscade.'],
    ['g5', 'garniture', 'Pâtes fraîches au beurre', 'pates', ['#F1D27F', '#E6BE5E', '#4E8A3E'], ['gluten', 'oeufs'], ['vege'], [210, 7, 38, 4, 0.3], 'Tagliatelles aux œufs frais, beurre et parmesan.'],
    ['g6', 'garniture', 'Carottes Vichy', 'legume_rond', ['#EE8A2E', '#F4A955', '#4E8A3E'], ['lait'], ['vege', 'local'], [90, 1, 12, 4, 0.4], 'Carottes glacées au beurre et au sucre, persil plat.'],
    ['g7', 'garniture', 'Semoule aux raisins', 'grain', ['#E8CF8A', '#D9B865', '#6B2F3A'], ['gluten'], ['vege'], [190, 6, 37, 2, 0.3], 'Semoule moyenne, raisins blonds et beurre.'],
    ['g8', 'garniture', 'Poêlée de légumes de saison', 'legume_mix', ['#E58B3A', '#4F8A35', '#E8CF4A'], [], ['vege', 'local'], [95, 2, 11, 4, 0.3], 'Courge, brocoli, panais et carottes du maraîcher.'],
    ['g9', 'garniture', 'Frites au four', 'frites', ['#E9B74E', '#F3CF72', '#C4623A'], [], ['vege'], [280, 4, 36, 13, 0.6], 'Pommes de terre coupées main, cuites au four.'],
    ['g10', 'garniture', 'Lentilles corail au cumin', 'puree', ['#E07A3A', '#EFA266', '#4E8A3E'], [], ['vege'], [170, 11, 26, 2, 0.4], 'Lentilles corail fondantes, cumin et oignon.'],
    ['g11', 'garniture', 'Petits pois à la française', 'legume_rond', ['#7DB04B', '#9DC86A', '#E8DDB5'], [], ['vege'], [120, 7, 14, 4, 0.3], 'Petits pois, laitue et petits oignons.'],
    // Fromages & laitages
    ['l1', 'laitage', 'Comté AOP 12 mois', 'fromage', ['#F1D58A', '#C99A3E', '#9C7A35'], ['lait'], ['local'], [120, 8, 0, 10, 0.3], 'Comté fruité affiné douze mois.'],
    ['l2', 'laitage', 'Yaourt nature fermier', 'pot', ['#FBF8F0', '#E5DDCC', '#6F8A3C'], ['lait'], ['bio', 'local'], [80, 5, 6, 4, 0.1], 'Lait entier de la ferme des Grands-Prés.'],
    ['l3', 'laitage', 'Fromage blanc au miel', 'pot', ['#FAF5EA', '#E8B43A', '#E8B43A'], ['lait'], ['local'], [110, 7, 13, 3, 0.1], 'Fromage blanc battu, miel de fleurs du Bocage.'],
    ['l4', 'laitage', 'Camembert de Normandie', 'fromage_rond', ['#F5EBD3', '#E8DABB', '#C9A34E'], ['lait'], [], [95, 6, 0, 8, 0.4], 'AOP au lait cru, moulé à la louche.'],
    ['l5', 'laitage', 'Tomme de Savoie', 'fromage', ['#EADFB8', '#8E8A78', '#6F6A55'], ['lait'], [], [110, 7, 0, 9, 0.4], 'Tomme à croûte grise, pâte souple.'],
    ['l6', 'laitage', 'Yaourt végétal soja vanille', 'pot', ['#F7F0DE', '#E8DDBF', '#3A2A1A'], ['soja'], ['vege'], [75, 4, 8, 2, 0.1], 'Alternative végétale, vanille Bourbon.'],
    // Desserts
    ['d1', 'dessert', 'Tarte fine aux pommes', 'tarte', ['#E9B95A', '#F2D99A', '#B9762E'], ['gluten', 'lait', 'oeufs'], ['maison'], [260, 3, 36, 12, 0.2], 'Pâte feuilletée pur beurre, pommes Boskoop caramélisées.'],
    ['d2', 'dessert', 'Mousse au chocolat noir', 'creme', ['#4A2A1C', '#6B3E28', '#F4EFE4'], ['oeufs', 'lait'], ['maison'], [240, 5, 20, 16, 0.1], 'Chocolat noir 64 %, montée à la main.'],
    ['d3', 'dessert', 'Clémentines de Corse', 'fruit_agrume', ['#F28C28', '#F5A548', '#3F7A35'], [], ['bio'], [45, 1, 10, 0, 0], 'IGP, récoltées avec leurs feuilles.'],
    ['d4', 'dessert', 'Crème brûlée à la vanille', 'creme_brulee', ['#F3D9A0', '#C9822E', '#FBF4E2'], ['oeufs', 'lait'], ['maison'], [290, 4, 24, 20, 0.1], 'Crème vanillée, caramel craquant brûlé minute.'],
    ['d5', 'dessert', 'Poire pochée au vin épicé', 'fruit_poire', ['#B85A5E', '#8E3A42', '#5E7F34'], ['sulfites'], [], [150, 1, 30, 0, 0], 'Poire Williams pochée au vin rouge, cannelle et badiane.'],
    ['d6', 'dessert', 'Fondant au chocolat', 'gateau', ['#4F2C1E', '#7A4A30', '#F4EFE4'], ['gluten', 'oeufs', 'lait'], ['maison'], [320, 5, 32, 19, 0.2], 'Cœur coulant, cacao intense.'],
    ['d7', 'dessert', 'Pomme Golden du Limousin', 'fruit_pomme', ['#E3CF52', '#C9B23A', '#4E8A3E'], [], ['local'], [70, 0, 16, 0, 0], 'AOP, croquante et juteuse.'],
    ['d8', 'dessert', 'Riz au lait à la cannelle', 'creme', ['#F4EAD2', '#E5D3A8', '#9C5A2E'], ['lait'], ['maison'], [210, 6, 33, 6, 0.1], 'Riz rond cuit lentement dans le lait entier.'],
    ['d9', 'dessert', 'Salade de fruits frais', 'salade_fruits', ['#F28C28', '#9DBF3B', '#C9374E'], [], ['vege'], [90, 1, 21, 0, 0], 'Fruits de saison taillés le matin, sirop léger à la menthe.'],
    ['d10', 'dessert', 'Far breton aux pruneaux', 'gateau', ['#D9A04E', '#B9762E', '#3A2A3A'], ['gluten', 'lait', 'oeufs'], ['maison'], [280, 6, 40, 10, 0.2], 'Recette bretonne, pruneaux d\'Agen.'],
    ['d11', 'dessert', 'Compote pomme-rhubarbe', 'pot', ['#E3C27A', '#D9A0A0', '#9C3A4A'], [], ['vege', 'maison'], [90, 0, 21, 0, 0], 'Sans sucre ajouté.'],
    ['d12', 'dessert', 'Île flottante', 'creme', ['#F5E6B8', '#FFFFFF', '#C9822E'], ['oeufs', 'lait'], ['maison'], [230, 7, 30, 9, 0.1], 'Blancs pochés sur crème anglaise, caramel blond.']
  ];
  T.dishes = {};
  D.forEach(([id, cat, nom, k, c, a, l, n, desc]) => {
    T.dishes[id] = { id, cat, nom, k, c, a, l, n: { kcal: n[0], prot: n[1], gluc: n[2], lip: n[3], sel: n[4] }, desc, actif: true };
  });
  const byCat = (cat) => Object.values(T.dishes).filter((d) => d.cat === cat).map((d) => d.id);

  /* ---------- Établissements ---------- */
  const L5 = [1, 2, 3, 4, 5], L7 = [1, 2, 3, 4, 5, 6, 7];
  T.etabs = [
    { id: 'bel', nom: 'Centre de secours principal de Bellerive', court: 'CSP Bellerive', type: 'caserne', groupe: 'secours', ville: 'Bellerive', adresse: '14 avenue du Commandant-Faure, 63410 Bellerive', contact: 'Lt. Marc Delorme', tel: '04 73 18 22 40', mail: 'restauration.bellerive@sdis-exemple.fr', services: { dej: { jours: L7, heure: '12:00' }, din: { jours: L7, heure: '19:30' } }, delai: 24, capacite: 60, tarif: 6.4, retrait: ['place', 'panier'], marche: 'MP-2023-014', debut: '2023-09-01', fin: '2027-08-31', volume: 31000, actif: true, users: 74 },
    { id: 'scl', nom: 'Caserne de Saint-Clair', court: 'Saint-Clair', type: 'caserne', groupe: 'secours', ville: 'Saint-Clair', adresse: '2 rue des Pompiers, 63420 Saint-Clair', contact: 'Adj. Nadia Ferrand', tel: '04 73 22 51 09', mail: 'cis.saintclair@sdis-exemple.fr', services: { dej: { jours: L7, heure: '12:00' }, din: { jours: L7, heure: '19:30' } }, delai: 24, capacite: 35, tarif: 5.9, retrait: ['place', 'panier'], marche: 'MP-2023-014', debut: '2023-09-01', fin: '2027-08-31', volume: 16500, actif: true, users: 41 },
    { id: 'mtv', nom: 'Centre de secours de Montrevel', court: 'Montrevel', type: 'caserne', groupe: 'secours', ville: 'Montrevel', adresse: '8 route de Clermont, 63430 Montrevel', contact: 'Sgt. Hugo Barret', tel: '04 73 30 14 77', mail: 'cis.montrevel@sdis-exemple.fr', services: { dej: { jours: L7, heure: '12:00' }, din: { jours: L5, heure: '19:30' } }, delai: 24, capacite: 28, tarif: 5.9, retrait: ['place', 'panier'], marche: 'MP-2023-014', debut: '2023-09-01', fin: '2027-08-31', volume: 11200, actif: true, users: 32 },
    { id: 'edf', nom: 'École départementale de formation des sapeurs-pompiers', court: 'École de formation', type: 'formation', groupe: 'secours', ville: 'Les Martres', adresse: 'Domaine de Fontclaire, 63440 Les Martres', contact: 'Cdt. Élise Vasseur', tel: '04 73 41 60 00', mail: 'intendance.edfsp@sdis-exemple.fr', services: { dej: { jours: L5, heure: '12:15' }, din: { jours: [1, 2, 3, 4], heure: '19:15' } }, delai: 48, capacite: 120, tarif: 7.2, retrait: ['place'], marche: 'MP-2024-002', debut: '2024-01-01', fin: '2026-12-31', volume: 38000, actif: true, users: 186 },
    { id: 'tll', nom: 'Lycée polyvalent Les Tilleuls', court: 'Lycée Les Tilleuls', type: 'lycee', groupe: 'scolaire', ville: 'Riom-la-Haute', adresse: '31 boulevard des Tilleuls, 63200 Riom-la-Haute', contact: 'M. Patrick Oudin, gestionnaire', tel: '04 73 64 20 10', mail: 'gestion@lycee-tilleuls.exemple.fr', services: { dej: { jours: L5, heure: '11:45' } }, delai: 48, capacite: 420, tarif: 4.1, retrait: ['place'], marche: 'MP-2022-031', debut: '2022-09-01', fin: '2027-08-31', volume: 68000, actif: true, users: 512 },
    { id: 'brg', nom: 'Lycée agricole de La Bergerie', court: 'Lycée La Bergerie', type: 'lycee', groupe: 'scolaire', ville: 'Marsat', adresse: 'Chemin de la Bergerie, 63200 Marsat', contact: 'Mme Claire Antunes, intendante', tel: '04 73 38 52 00', mail: 'intendance@lycee-bergerie.exemple.fr', services: { dej: { jours: L5, heure: '12:00' }, din: { jours: [1, 2, 3, 4], heure: '19:00' } }, delai: 48, capacite: 260, tarif: 4.3, retrait: ['place'], marche: 'MP-2022-031', debut: '2022-09-01', fin: '2027-08-31', volume: 52000, actif: true, users: 298 },
    { id: 'cfa', nom: 'CFA des métiers du Val', court: 'CFA du Val', type: 'formation', groupe: 'scolaire', ville: 'Cébazat', adresse: '5 rue de l\'Artisanat, 63118 Cébazat', contact: 'M. Yann Le Goff', tel: '04 73 25 77 31', mail: 'vie-scolaire@cfa-val.exemple.fr', services: { dej: { jours: [1, 2, 3, 4], heure: '12:00' } }, delai: 48, capacite: 150, tarif: 5.2, retrait: ['place'], marche: 'CV-2024-008', debut: '2024-09-01', fin: '2027-07-31', volume: 19000, actif: true, users: 164 },
    { id: 'cad', nom: 'Cité administrative Lafayette', court: 'Cité Lafayette', type: 'admin', groupe: 'admin', ville: 'Clermont', adresse: '1 place Lafayette, 63000 Clermont', contact: 'Mme Sandrine Morel, RIE', tel: '04 73 90 11 00', mail: 'rie@cite-lafayette.exemple.fr', services: { dej: { jours: L5, heure: '12:00' } }, delai: 24, capacite: 180, tarif: 8.5, retrait: ['place', 'panier'], marche: 'MP-2025-004', debut: '2025-03-01', fin: '2028-02-29', volume: 36000, actif: true, users: 241 },
    { id: 'agg', nom: 'Maison de l\'Agglomération', court: 'Maison de l\'Agglo', type: 'admin', groupe: 'admin', ville: 'Clermont', adresse: '64 avenue de l\'Europe, 63000 Clermont', contact: 'M. Julien Pradel', tel: '04 73 98 34 00', mail: 'services-generaux@agglo.exemple.fr', services: { dej: { jours: L5, heure: '12:15' } }, delai: 24, capacite: 90, tarif: 8.5, retrait: ['place', 'panier'], marche: 'MP-2025-004', debut: '2025-03-01', fin: '2028-02-29', volume: 17000, actif: true, users: 118 },
    { id: 'pbr', nom: 'Collège Pierre-Brossolette', court: 'Collège Brossolette', type: 'college', groupe: 'scolaire', ville: 'Aubière', adresse: '12 rue du Collège, 63170 Aubière', contact: 'Mme Inès Rocher', tel: '04 73 26 40 18', mail: 'ce.brossolette@exemple.fr', services: { dej: { jours: [1, 2, 4, 5], heure: '11:50' } }, delai: 72, capacite: 300, tarif: 3.6, retrait: ['place'], marche: 'MP-2020-012', debut: '2020-09-01', fin: '2026-07-06', volume: 0, actif: false, users: 0 }
  ];
  T.etab = (id) => T.etabs.find((e) => e.id === id);
  T.GROUPES = { secours: 'Secours & formation', scolaire: 'Scolaire', admin: 'Administrations' };

  /* ---------- Menus (Meal) ---------- */
  T.meals = [];
  let mid = 1;
  const pools = { entree: byCat('entree'), plat: byCat('plat'), garniture: byCat('garniture'), laitage: byCat('laitage'), dessert: byCat('dessert') };
  const vegePlats = pools.plat.filter((id) => T.dishes[id].l.includes('vege'));
  const autresPlats = pools.plat.filter((id) => !T.dishes[id].l.includes('vege'));
  function compose(service) {
    const n = service === 'dej' ? 2 : 1;
    const items = {
      entree: shuffle(pools.entree).slice(0, service === 'dej' ? 3 : 1),
      plat: [pick(autresPlats), pick(vegePlats)],
      garniture: shuffle(pools.garniture).slice(0, n),
      laitage: shuffle(pools.laitage).slice(0, n),
      dessert: shuffle(pools.dessert).slice(0, service === 'dej' ? 3 : 2)
    };
    if (service === 'din') items.plat = [pick(autresPlats), pick(vegePlats)];
    if (rnd() > 0.65) items.plat.push(pick(autresPlats.filter((p) => !items.plat.includes(p))));
    return items;
  }
  const GROUP_DAYS = { secours: L7, scolaire: L5, admin: L5 };
  for (let w = -1; w <= 2; w++) {
    Object.keys(T.GROUPES).forEach((g) => {
      if (w === 2 && g !== 'secours') return; // vacances de Noël : pas de menus scolaires ni administratifs
      if (w === 2 && g === 'secours') return; // semaine à préparer : vide pour la démonstration
      const etabIds = T.etabs.filter((e) => e.groupe === g && e.actif).map((e) => e.id);
      GROUP_DAYS[g].forEach((j) => {
        const date = ymd(addDays(W0, w * 7 + j - 1));
        ['dej', 'din'].forEach((s) => {
          const ids = etabIds.filter((id) => { const sv = T.etab(id).services[s]; return sv && sv.jours.includes(j); });
          if (!ids.length) return;
          const items = compose(s);
          const draft = w === 1 && g === 'scolaire';
          T.meals.push({ id: 'm' + mid++, groupe: g, date, service: s, etabs: ids, items, pdj: items.plat[0], published: !draft, limites: { entree: 1, plat: 1, garniture: 1, laitage: 1, dessert: 1 }, maj: ymd(addDays(W0, w * 7 - 4)) });
        });
      });
    });
  }
  T.mealFor = (etabId, date, service) => T.meals.find((m) => m.date === date && m.service === service && m.etabs.includes(etabId));

  T.serviceStart = (etabId, date, service) => {
    const e = T.etab(etabId); const h = (e.services[service] || { heure: '12:00' }).heure.split(':').map(Number);
    const d = parse(date); d.setHours(h[0], h[1], 0, 0); return d;
  };
  T.deadline = (etabId, date, service) => new Date(T.serviceStart(etabId, date, service).getTime() - T.etab(etabId).delai * 3600e3);

  /* ---------- Personnes ---------- */
  const PRENOMS = ['Lucas', 'Emma', 'Hugo', 'Léa', 'Louis', 'Chloé', 'Nathan', 'Manon', 'Théo', 'Inès', 'Jules', 'Camille', 'Arthur', 'Sarah', 'Raphaël', 'Zoé', 'Tom', 'Lina', 'Paul', 'Jade', 'Maxime', 'Clara', 'Antoine', 'Julie', 'Thomas', 'Margaux', 'Mehdi', 'Anaïs', 'Yanis', 'Elsa', 'Kevin', 'Laura', 'Romain', 'Océane', 'Bastien', 'Pauline'];
  const NOMS = ['Martin', 'Bernard', 'Dubois', 'Thomas', 'Robert', 'Richard', 'Petit', 'Durand', 'Leroy', 'Moreau', 'Simon', 'Laurent', 'Lefebvre', 'Michel', 'Garcia', 'David', 'Bertrand', 'Roux', 'Vincent', 'Fournier', 'Morel', 'Girard', 'André', 'Mercier', 'Dupont', 'Lambert', 'Bonnet', 'François', 'Martinez', 'Legrand', 'Garnier', 'Faure', 'Rousseau', 'Blanc', 'Guerin', 'Muller', 'Henry', 'Roussel', 'Nicolas', 'Perrin', 'Mathieu', 'Clément', 'Gauthier', 'Dumont', 'Lopez', 'Fontaine', 'Chevalier', 'Robin'];
  T.me = { id: 'u0', prenom: 'Camille', nom: 'Laurent', email: 'c.laurent@sdis-exemple.fr', tel: '06 12 48 90 31', etab: 'bel', fonction: 'Sapeur-pompier professionnel, garde B', role: 'client', allergies: ['fruits_coque'], regime: 'aucun', notif: { menus: true, rappel: true, validation: true, sms: false }, depuis: '2024-02-12' };
  T.manager = { id: 'a0', prenom: 'Sophie', nom: 'Marchand', email: 's.marchand@tablee.fr', role: 'admin', fonction: 'Responsable de production' };
  T.users = [ { ...T.me, actif: true, derniere: TODAY } ];
  let uid = 1;
  T.etabs.filter((e) => e.actif).forEach((e) => {
    const n = Math.round(e.capacite * 1.2);
    e.users = n + (e.id === 'bel' ? 1 : 0);
    for (let i = 0; i < n; i++) {
      const prenom = pick(PRENOMS), nom = pick(NOMS);
      const role = i === 0 ? 'chef' : 'client';
      T.users.push({ id: 'u' + uid++, prenom, nom, email: (prenom[0] + '.' + nom).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '') + '@' + e.mail.split('@')[1], etab: e.id, role, actif: rnd() > 0.06, derniere: ymd(addDays(NOW, -Math.floor(rnd() * 20))) });
    }
  });
  T.users.push({ id: 'a0', prenom: 'Sophie', nom: 'Marchand', email: 's.marchand@tablee.fr', etab: null, role: 'admin', actif: true, derniere: TODAY });
  T.users.push({ id: 'a1', prenom: 'Olivier', nom: 'Besson', email: 'o.besson@tablee.fr', etab: null, role: 'chef', actif: true, derniere: TODAY });
  T.users.push({ id: 'a2', prenom: 'Fatou', nom: 'Diallo', email: 'f.diallo@tablee.fr', etab: null, role: 'chef', actif: true, derniere: ymd(addDays(NOW, -1)) });
  const userIndex = new Map();
  T.user = (id) => { let u = userIndex.get(id); if (!u || u.id !== id) { u = T.users.find((x) => x.id === id); if (u) userIndex.set(id, u); } return u; };

  /* ---------- Commandes (Order) ---------- */
  T.orders = [];
  T.journal = [];
  let oid = 24310;
  const choose = (meal) => {
    const pickW = (ids, cat) => (cat === 'plat' && rnd() < 0.55 ? meal.pdj : pick(ids));
    const out = [];
    T.CATS.forEach((c) => { const ids = meal.items[c.id]; if (!ids || !ids.length) return; if (c.id !== 'plat' && rnd() < 0.12) return; out.push(pickW(ids, c.id)); });
    return out;
  };
  const COMMENTS = ['Sans sauce, merci', 'Portion réduite', 'Pain sans gluten si possible', 'Retour d\'intervention vers 13 h', 'Sans fromage râpé', 'Double portion de légumes', 'Allergie aux fruits à coque', 'Retrait en fin de service'];
  const nowT = NOW.getTime();
  T.meals.filter((m) => m.published && m.date <= ymd(addDays(W0, 13))).forEach((m) => {
    m.etabs.forEach((eid) => {
      const e = T.etab(eid);
      const start = T.serviceStart(eid, m.date, m.service).getTime();
      const dl = T.deadline(eid, m.date, m.service).getTime();
      let rate = (m.service === 'din' ? 0.42 : 0.7) + rnd() * 0.18;
      if (dl > nowT) rate *= Math.max(0.25, 1 - (dl - nowT) / (7 * 864e5)); // commandes encore en cours
      if (m.date > ymd(addDays(W0, 6))) rate *= 0.5;
      const pool = shuffle(T.users.filter((u) => u.etab === eid && u.role !== 'admin' && u.id !== 'u0'));
      const n = Math.min(pool.length, Math.round(e.capacite * rate));
      for (let i = 0; i < n; i++) {
        const u = pool[i];
        let statut = start < nowT ? 'servie' : dl < nowT ? 'validee' : rnd() < 0.1 ? 'attente' : 'validee';
        if (rnd() < 0.03) statut = 'annulee';
        const created = statut === 'attente' ? new Date(nowT - rnd() * 20 * 36e5) : new Date(Math.min(dl, nowT) - (6 + rnd() * 100) * 36e5);
        const qty = e.type === 'caserne' && rnd() < 0.12 ? 2 + Math.floor(rnd() * 3) : 1;
        const o = { id: 'TB-' + oid++, user: u.id, etab: eid, meal: m.id, date: m.date, service: m.service, dishes: choose(m), qty, comment: rnd() < 0.04 ? pick(COMMENTS) : '', retrait: e.retrait.includes('panier') && rnd() < 0.1 ? 'panier' : 'place', statut, created: created.toISOString(), modified: null, prix: e.tarif };
        if (rnd() < 0.025 && statut !== 'annulee') { o.modified = new Date(Math.min(nowT - 6e5, created.getTime() + 36e5 * (2 + rnd() * 20))).toISOString(); }
        T.orders.push(o);
        if (o.modified || statut === 'annulee') {
          T.journal.push({ at: o.modified || new Date(created.getTime() + 36e5 * 5).toISOString(), order: o.id, user: u.id, etab: eid, action: statut === 'annulee' ? 'Annulation' : 'Modification', detail: statut === 'annulee' ? 'Commande annulée par le convive' : pick(['Plat remplacé : ' + T.dishes[pick(m.items.plat)].nom, 'Couverts : 1 → 2', 'Dessert retiré', 'Commentaire ajouté', 'Retrait changé : panier repas']) });
        }
      }
    });
  });
  // Commandes de Camille (client de démonstration)
  const camilleDays = [-7, -6, -4, -3, -2, 0, 1, 3, 4, 9].map((d) => ymd(addDays(W0, d)));
  camilleDays.forEach((date, i) => {
    const s = i === 5 || i === 8 ? 'din' : 'dej';
    const m = T.mealFor('bel', date, s); if (!m) return;
    const start = T.serviceStart('bel', date, s).getTime(); const dl = T.deadline('bel', date, s).getTime();
    const dishes = T.CATS.map((c) => (m.items[c.id] || [])[c.id === 'plat' ? 0 : 1] || (m.items[c.id] || [])[0]).filter(Boolean).filter((id) => !T.dishes[id].a.includes('fruits_coque'));
    T.orders.push({ id: 'TB-' + oid++, user: 'u0', etab: 'bel', meal: m.id, date, service: s, dishes, qty: i === 3 ? 2 : 1, comment: i === 3 ? 'Un plateau pour le stagiaire de garde' : '', retrait: i === 6 ? 'panier' : 'place', statut: start < nowT ? 'servie' : dl < nowT ? 'validee' : i === 8 ? 'attente' : 'validee', created: new Date(Math.min(dl, nowT) - 2 * 864e5).toISOString(), modified: null, prix: 6.4 });
  });
  T.journal.sort((a, b) => (a.at < b.at ? 1 : -1));

  /* ---------- Historique hebdomadaire (repas servis) ---------- */
  // La dernière semaine est calculée à partir des commandes ; les précédentes en sont dérivées.
  const W1 = ymd(addDays(W0, -7)), W1e = ymd(addDays(W0, -1));
  const last = { dej: 0, din: 0 };
  T.orders.forEach((o) => { if (o.date >= W1 && o.date <= W1e && o.statut !== 'annulee') last[o.service] += o.qty; });
  T.history = [];
  for (let w = 10; w >= 2; w--) {
    const k = 0.94 + Math.sin(w * 1.7) * 0.04 + rnd() * 0.04 + (w === 7 ? -0.4 : 0); // creux : vacances de la Toussaint
    T.history.push({ week: ymd(addDays(W0, -7 * w)), dej: Math.round(last.dej * k), din: Math.round(last.din * (k + (w === 7 ? 0.25 : 0))) });
  }
  T.history.push({ week: W1, dej: last.dej, din: last.din });

  /* ---------- Notifications ---------- */
  T.notifications = [
    { id: 'n1', at: ymd(addDays(W0, -3)), titre: 'Menus de la semaine prochaine publiés', texte: 'Vous pouvez dès maintenant commander vos repas, jusqu\'à 24 h avant chaque service.', lu: false, type: 'menu' },
    { id: 'n2', at: ymd(addDays(W0, -1)), titre: 'Changement au menu de jeudi', texte: 'Suite à une livraison incomplète, le dos de cabillaud est remplacé par un filet de lieu.', lu: false, type: 'alerte' },
    { id: 'n3', at: ymd(addDays(W0, -2)), titre: 'Commande validée par la cuisine', texte: 'Votre déjeuner du mardi est confirmé.', lu: true, type: 'ok' }
  ];

  T.TODAY = TODAY;
})();
