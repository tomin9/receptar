/* Rodinný receptár – webová kuchárka. Bez knižníc; všetok text ide do stránky cez textContent, nikdy ako HTML. */
(function () {
'use strict';

/* ------------------------------------------------------------------ množstvá a suroviny (testované v testy/) */

var ZLOMKY = { '½': 0.5, '¼': 0.25, '¾': 0.75, '⅓': 0.33333333, '⅔': 0.66666667, '⅛': 0.125 };

function cislo(v) {
	var s = v.toFixed(v >= 100 ? 0 : v >= 10 ? 1 : 2).replace('.', ',');
	return s.indexOf(',') > -1 ? s.replace(/0+$/, '').replace(/,$/, '') : s;
}
/* rovnaký postup ako includes/mnozstvo.php */
function prepocitaj(m, k) {
	if (!m || Math.abs(k - 1) < 0.0001) return m || '';
	return m.replace(/(\d+)\s+(\d+)\/(\d+)|(\d+)\/(\d+)|(\d+)?\s*([½¼¾⅓⅔⅛])|(\d+(?:[.,]\d+)?)/g, function (x, a, b, c, d, e, f, g, h) {
		var v;
		if (h !== undefined) v = parseFloat(h.replace(',', '.'));
		else if (g !== undefined) v = (f ? +f : 0) + ZLOMKY[g];
		else if (e !== undefined) v = +e ? d / e : 0;
		else v = +a + (+c ? b / c : 0);
		return cislo(v * k);
	});
}

var JEDNOTKY = ['kg', 'dkg', 'dag', 'deka', 'g', 'mg', 'ml', 'cl', 'dcl', 'dl', 'l', 'liter', 'litre', 'litra', 'litrov', 'pl', 'čl', 'kl', 'ks', 'kus', 'kusy', 'kusov',
	'lyžica', 'lyžice', 'lyžíc', 'lyžička', 'lyžičky', 'lyžičiek', 'hrnček', 'hrnčeky', 'hrnčekov', 'hrnček', 'hrnca', 'pohár', 'poháre', 'pohárov', 'šálka', 'šálky', 'šálok',
	'štipka', 'štipku', 'štipky', 'hrsť', 'hrste', 'hrstí', 'strúčik', 'strúčiky', 'strúčikov', 'balíček', 'balíčky', 'balíčkov', 'balenie', 'balenia', 'plátok', 'plátky', 'plátkov',
	'konzerva', 'konzervy', 'konzerv', 'téglik', 'tégliky', 'téglikov', 'kocka', 'kocky', 'kociek', 'zväzok', 'zväzky', 'vetvička', 'vetvičky', 'vetvičiek', 'list', 'listy', 'listov', 'kvapka', 'kvapky', 'kvapiek', 'žufanka', 'žufanky'];
var CISLO = '(?:\\d+\\s+\\d+\\/\\d+|\\d+\\/\\d+|\\d+\\s*[½¼¾⅓⅔⅛]|[½¼¾⅓⅔⅛]|\\d+(?:[.,]\\d+)?)';
var RE_MNOZSTVO = new RegExp('^((?:cca |asi )?' + CISLO + '(?:\\s*[-–]\\s*' + CISLO + ')?)\\s*(.*)$', 'i');

/* „250 g hladká múka (preosiata)“ → časti; riadok končiaci dvojbodkou je názov skupiny */
function citajSuroviny(text) {
	var skupina = '', out = [];
	text.split('\n').forEach(function (r) {
		r = r.trim().replace(/^[-•*]\s+/, '');
		if (!r) return;
		if (/:$/.test(r)) { skupina = r.slice(0, -1).trim(); return; }
		var s = { skupina: skupina, mnozstvo: '', jednotka: '', nazov: r, poznamka: '' }, m = r.match(RE_MNOZSTVO);
		if (m && m[2]) { s.mnozstvo = m[1].trim(); s.nazov = m[2].trim(); }
		var w = s.nazov.match(/^([^\s\d]+?)\.?\s+(.+)$/);
		if (w && JEDNOTKY.indexOf(w[1].toLowerCase()) > -1) { s.jednotka = w[1]; s.nazov = w[2]; }
		var p = s.nazov.match(/^(.*\S)\s*\(([^()]+)\)$/);
		if (p) { s.nazov = p[1]; s.poznamka = p[2].trim(); }
		out.push(s);
	});
	return out;
}
function riadokSuroviny(s, k) {
	return [prepocitaj(s.mnozstvo, k || 1), s.jednotka, s.nazov].filter(Boolean).join(' ') + (s.poznamka ? ' (' + s.poznamka + ')' : '');
}
function pisSuroviny(list) {
	var g = '', out = [];
	/* suroviny bez skupiny idú prvé, inak by po uložení pripadli k predošlej skupine */
	list.filter(function (s) { return !s.skupina; }).concat(list.filter(function (s) { return s.skupina; })).forEach(function (s) {
		if (s.skupina !== g) { if (out.length) out.push(''); g = s.skupina; if (g) out.push(g + ':'); }
		out.push(riadokSuroviny(s));
	});
	return out.join('\n');
}
function norm(s) { return String(s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/\s+/g, ' ').trim(); }
/* prvý čas spomenutý v kroku („piecť 20–25 minút“) v sekundách, pri rozsahu ten kratší; 0 = krok čas neuvádza */
function trvanie(text) {
	var t = String(text || ''), m = t.match(/(\d+\s+\d+\/\d+|\d+\/\d+|\d+(?:[.,]\d+)?)(?:\s*(?:[-–]|až)\s*\d+(?:[.,]\d+)?)?\s*(hod[a-zíáúý]*|h|min[a-zíúý]*|sek[a-zú]*)(?![a-záäčďéíľĺňóôŕšťúýž])/i), n;
	if (!m) return /štvrť\s*hodin/i.test(t) ? 900 : /pol\s+hodin/i.test(t) ? 1800 : 0;
	var z = m[1].match(/^(?:(\d+)\s+)?(\d+)\/(\d+)$/);
	n = z ? (+z[1] || 0) + (+z[3] ? z[2] / z[3] : 0) : parseFloat(m[1].replace(',', '.'));
	n = Math.round(n * (/^h/i.test(m[2]) ? 3600 : /^m/i.test(m[2]) ? 60 : 1));
	return n > 0 && n <= 86400 ? n : 0;
}

if (typeof module !== 'undefined' && module.exports) { module.exports = { prepocitaj: prepocitaj, cislo: cislo, citajSuroviny: citajSuroviny, pisSuroviny: pisSuroviny, norm: norm, trvanie: trvanie }; return; }

/* ------------------------------------------------------------------ základ */

var C = JSON.parse(document.getElementById('rcp-data').textContent);
var D = { recepty: C.recepty, varenia: C.varenia, skeny: C.skeny, pripojenia: C.pripojenia };
var app = document.getElementById('app');
var filter = { q: '', kat: '', zorad: 'nazov' };
var neulozene = false, koniec = null, scroll = {};

function h(tag, p) {
	var t = tag.split('.'), e = document.createElement(t[0] || 'div'), i;
	if (t.length > 1) e.className = t.slice(1).join(' ');
	for (var k in p || {}) {
		var v = p[k];
		if (v === null || v === undefined || v === false) continue;
		if (k.slice(0, 2) === 'on') e.addEventListener(k.slice(2), v);
		else if (k === 'value' || k === 'checked' || k === 'disabled') e[k] = v;
		else e.setAttribute(k, v === true ? '' : v);
	}
	for (i = 2; i < arguments.length; i++) pridaj(e, arguments[i]);
	return e;
}
function pridaj(e, x) {
	if (x === null || x === undefined || x === false || x === '') return;
	if (Array.isArray(x)) x.forEach(function (y) { pridaj(e, y); });
	else e.appendChild(x.nodeType ? x : document.createTextNode(String(x)));
}
function a(cesta, cls, x) {
	return h('a' + (cls ? '.' + cls : ''), { href: C.zaklad + cesta, onclick: function (ev) { if (ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.button) return; ev.preventDefault(); chod(cesta); } }, x);
}
function btn(text, fn, cls) { return h('button.btn' + (cls ? '.' + cls : ''), { type: 'button', onclick: fn }, text); }
function ik(meno) { return h('span.ik.ik-' + meno, { 'aria-hidden': 'true' }); }
function slovo(n, a1, a2, a5) { return n === 1 ? a1 : n > 1 && n < 5 ? a2 : a5; }
function najdi(id) { return D.recepty.filter(function (r) { return r.id === id; })[0]; }
function vareniaK(id) { return D.varenia.filter(function (v) { return v.recept_id === id; }); }
function datum(s) { var p = s.split('-'); return +p[2] + '. ' + +p[1] + '. ' + p[0]; }
function datumT(t) { return new Date(t * 1000).toLocaleString('sk-SK', { day: 'numeric', month: 'numeric', year: 'numeric', hour: '2-digit', minute: '2-digit' }); }
function minuty(n) { return n < 60 ? n + ' min' : Math.floor(n / 60) + ' h' + (n % 60 ? ' ' + n % 60 + ' min' : ''); }
function obrazok(id, v) { return C.zaklad + 'subor/' + id + (v ? '?v=' + v : ''); }
function sklon(n, a1, a2, a5) { return n + ' ' + slovo(n, a1, a2, a5); }
function hviezdy(n) { return h('span.hviezdy', { role: 'img', 'aria-label': 'Hodnotenie ' + String(n).replace('.', ',') + ' z 5' }, '★★★★★'.slice(0, Math.round(n)), h('span.prazdne', null, '★★★★★'.slice(Math.round(n)))); }
function priemer(id) { var x = vareniaK(id).map(function (v) { return v.hodnotenie; }).filter(Boolean); return x.length ? x.reduce(function (p, q) { return p + q; }, 0) / x.length : 0; }

function oznam(text, chyba, akcia) {
	var stary = document.querySelector('.oznam'); if (stary) stary.remove();
	var o = h('div.oznam' + (chyba ? '.chyba' : ''), { role: chyba ? 'alert' : 'status' }, h('span', null, text), akcia);
	document.body.appendChild(o);
	setTimeout(function () { o.remove(); }, chyba || akcia ? 9000 : 3500);
}

function api(cesta, metoda, telo, znova) {
	var f = telo instanceof FormData;
	return fetch(C.api + cesta, { method: metoda || 'GET', credentials: 'same-origin', headers: Object.assign({ 'X-WP-Nonce': C.nonce }, telo && !f ? { 'Content-Type': 'application/json' } : {}), body: telo ? (f ? telo : JSON.stringify(telo)) : undefined })
		.catch(function () { throw new Error('Nie je spojenie so serverom. Skús to znova.'); })
		.then(function (r) {
			return r.json().catch(function () { return null; }).then(function (j) {
				if (r.ok) return j;
				/* stránka bola dlho otvorená: vypýta si nový kľúč a požiadavku raz zopakuje */
				if (!znova && (r.status === 401 || r.status === 403)) {
					return fetch(C.zaklad + 'nonce', { credentials: 'same-origin' }).then(function (n) { return n.ok ? n.json() : null; }).then(function (n) {
						if (!n || !n.nonce) throw new Error('Prihlásenie vypršalo. Otvor receptár na novej karte, prihlás sa a potom to skús znova.');
						C.nonce = n.nonce;
						return api(cesta, metoda, telo, true);
					});
				}
				var e = new Error(j && j.message ? j.message : r.status === 413 ? 'Súbor je pre tento server priveľký.' : 'Niečo sa nepodarilo (chyba ' + r.status + ').');
				e.stav = r.status;
				throw e;
			});
		});
}
function obnovData() { return api('/vsetko').then(function (x) { D = x; }); }
function chyba(e) { oznam(e.message, true); }
/* tlačidlo počas ukladania nejde stlačiť druhý raz */
function pocas(b, slub) { b.disabled = true; return slub.then(function (x) { b.disabled = false; return x; }, function (e) { b.disabled = false; throw e; }); }

/* ------------------------------------------------------------------ adresy */

function cesta() {
	var p = decodeURIComponent(location.pathname);
	return p.indexOf(C.zaklad) === 0 ? p.slice(C.zaklad.length).replace(/\/$/, '') : '';
}
function smiemOdist() { return !neulozene || confirm('Úpravy nie sú uložené. Naozaj odísť?'); }
function chod(c, nahrad) {
	if (!smiemOdist()) return;
	neulozene = false;
	scroll[history.state && history.state.k || 'x'] = window.scrollY;
	history[nahrad ? 'replaceState' : 'pushState']({ k: Date.now() }, '', C.zaklad + c);
	kresli(); window.scrollTo(0, 0);
}
window.addEventListener('popstate', function () {
	if (neulozene && !smiemOdist()) { history.pushState({ k: Date.now() }, '', poslednaCesta); return; }
	neulozene = false; kresli();
	window.scrollTo(0, scroll[history.state && history.state.k || 'x'] || 0);
});
window.addEventListener('beforeunload', function (e) { if (neulozene) { e.preventDefault(); e.returnValue = ''; } });

var poslednaCesta = '';
function kresli() {
	if (koniec) { koniec(); koniec = null; }
	poslednaCesta = location.pathname;
	var c = cesta(), m, v;
	if (c === '') v = zoznam();
	else if (c === 'novy') v = formular(null);
	else if (c === 'skeny') v = skeny();
	else if (c === 'claude') v = claude();
	else if (c === 'kos') v = kos();
	else if ((m = c.match(/^(\d+)$/)) && najdi(+m[1])) v = recept(najdi(+m[1]));
	else if ((m = c.match(/^(\d+)\/upravit$/)) && najdi(+m[1])) v = formular(najdi(+m[1]));
	else if ((m = c.match(/^(\d+)\/varit$/)) && najdi(+m[1])) v = varenie(najdi(+m[1]));
	else if ((m = c.match(/^(\d+)\/verzie$/)) && najdi(+m[1])) v = verzie(najdi(+m[1]));
	else v = ram('Toto tu nie je', h('p', null, 'Recept bol možno presunutý do koša.'), h('p', null, a('', 'btn', 'Všetky recepty')));
	app.replaceChildren(v);
	var t = v.querySelector('h1');
	document.title = (c && t ? t.textContent + ' – ' : '') + C.web;
}
function ram(titul) {
	var m = h('main', null, h('h1', null, titul));
	for (var i = 1; i < arguments.length; i++) pridaj(m, arguments[i]);
	return h('div.obal', null, hlavicka(), m);
}
/* svetlý alebo tmavý vzhľad: bez voľby podľa zariadenia, voľba sa pamätá v prehliadači (načíta ju assets/tema.js ešte pred vykreslením) */
function tmava() { var t = document.documentElement.getAttribute('data-tema'); return t ? t === 'tmava' : !!(window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches); }
function prepniTemu(b) {
	var t = tmava() ? 'svetla' : 'tmava';
	document.documentElement.setAttribute('data-tema', t);
	try { localStorage.setItem('rcp-tema', t); } catch (e) {}
	Array.prototype.forEach.call(document.querySelectorAll('meta[name=theme-color]'), function (m) { m.content = t === 'tmava' ? '#0e1411' : '#ffffff'; });
	b.setAttribute('aria-checked', String(t === 'tmava'));
}
function hlavicka() {
	var c = cesta();
	function o(kam, ikona, text, n, cls) {
		var x = a(kam, cls || '', [ik(ikona), h('span', null, text), n ? h('span.pocet', null, n) : null]);
		if (c === kam || (kam === '' && /^\d+(\/|$)/.test(c))) x.setAttribute('aria-current', 'page');
		return x;
	}
	return h('header.hore', null,
		a('', 'logo', [h('span.znak', null, ik('klobuk')), 'recepty']),
		h('nav', { 'aria-label': 'Hlavná ponuka' }, o('', 'klobuk', 'Recepty'), o('skeny', 'sken', 'Skeny', D.skeny.length), o('novy', 'plus', ['Pridať', h('span.dlhe', null, ' recept')], 0, 'pridat')),
		h('details.ja', null, h('summary', { 'aria-label': 'Účet ' + C.ja }, h('span.avatar', { 'aria-hidden': 'true' }, (C.ja || '?').charAt(0).toUpperCase()), h('span.meno', null, C.ja), ik('dole')),
			h('div.ponuka', null, h('button.prepinac', { type: 'button', role: 'switch', 'aria-checked': String(tmava()), onclick: function () { prepniTemu(this); } }, 'Tmavý režim', h('i')), a('claude', '', 'Pripojenie Claude'), a('kos', '', 'Kôš'), C.nastavenia ? h('a', { href: C.nastavenia }, 'Nastavenia a záloha') : null, h('a', { href: C.odhlasit }, 'Odhlásiť sa'))));
}
document.addEventListener('click', function (e) { var d = document.querySelector('.ja[open]'); if (d && !d.contains(e.target)) d.open = false; });

/* ------------------------------------------------------------------ zoznam */

function nahlad(r) { return h('span.obr', null, r.fotka ? h('img', { src: obrazok(r.fotka, 'nahlad'), alt: '', loading: 'lazy' }) : ik('miska')); }
function udaje(r) {
	var cas = (r.cas_pripravy || 0) + (r.cas_varenia || 0);
	return h('span.meta', null, cas ? h('span', null, ik('hodiny'), minuty(cas)) : null, r.od_koho ? h('span', null, r.od_koho) : null, r.overit.length ? h('span.cervene', null, 'treba overiť') : null);
}
function polozka(r) {
	var p = priemer(r.id), o = nahlad(r);
	if (p) o.appendChild(h('span.znamka', null, ik('hviezda'), h('span.skryte', null, 'Hodnotenie '), p.toFixed(1).replace('.', ',')));
	return h('li', null, a(String(r.id), 'karta', [o, h('span.nazov', null, r.nazov), udaje(r)]));
}
/* tip na dnes: každý deň iný recept s fotkou, celý deň ten istý */
function tip() {
	var f = D.recepty.filter(function (r) { return r.fotka; });
	if (!f.length) return null;
	var r = f[Math.floor(Date.parse(C.dnes) / 86400000) % f.length];
	return [h('div.riadok', null, h('h2', null, 'Tip na dnes')),
		a(String(r.id), 'hlavna', [h('span.obr', null, h('img', { src: obrazok(r.fotka), alt: '' })), h('span.text', null, h('span.nazov', null, r.nazov), udaje(r), h('span.btn', null, 'Zobraziť recept', ik('sipka')))])];
}
/* súhrn: koľko receptov už rodina varila, čoho je najviac a čo sa varilo naposledy */
function prehlad() {
	var n = D.recepty.length, varene = D.recepty.filter(function (r) { return vareniaK(r.id).length; }).length, kat = {}, videne = {}, posl = [];
	D.recepty.forEach(function (r) { kat[r.kategoria] = (kat[r.kategoria] || 0) + 1; });
	var top = Object.keys(kat).sort(function (x, y) { return kat[y] - kat[x] || x.localeCompare(y, 'sk'); }).slice(0, 3);
	D.varenia.forEach(function (v) { var r = najdi(v.recept_id); if (r && !videne[r.id] && posl.length < 4) { videne[r.id] = 1; posl.push([r, v]); } });
	return h('aside.bok', null,
		h('div.prehlad', null,
			h('div.cisla', null,
				h('div', null, h('b', null, varene), h('span', null, slovo(varene, 'varený', 'varené', 'varených'))),
				h('div.graf', { style: '--p:' + Math.round(100 * varene / n), role: 'img', 'aria-label': sklon(n, 'recept', 'recepty', 'receptov') + ', z toho ' + varene + ' už varených' }, h('b', null, n), h('span', null, slovo(n, 'recept', 'recepty', 'receptov'))),
				a('skeny', '', [h('b', null, D.skeny.length), h('span', null, 'na prepis')])),
			top.length > 1 ? h('ul.pruhy', null, top.map(function (k) {
				return h('li', null, h('button', { type: 'button', 'aria-label': k + ': ' + sklon(kat[k], 'recept', 'recepty', 'receptov') + ', zobraziť', onclick: function () { filter.kat = k; filter.q = ''; kresli(); } }, h('b', null, k), h('i', { style: '--w:' + Math.round(100 * kat[k] / kat[top[0]]) }), h('span', null, kat[k])));
			})) : null),
		posl.length ? [h('h2', null, 'Naposledy varené'), h('ul.naposledy', null, posl.map(function (x) {
			return h('li', null, a(String(x[0].id), '', [nahlad(x[0]), h('span.text', null, h('b', null, x[0].nazov), h('span.drobne', null, datum(x[1].datum) + (x[1].kto ? ' · ' + x[1].kto : '')), x[1].hodnotenie ? hviezdy(x[1].hodnotenie) : null), h('span.kruh', null, ik('sipka'))]));
		}))] : null);
}
function zoznam() {
	var telo = h('div'), hore = h('div'), pocet = h('h2');
	var hladat = h('input', { type: 'search', id: 'hladat', placeholder: 'Hľadať recept alebo surovinu', value: filter.q, autocomplete: 'off', oninput: function () { filter.q = this.value; vypis(); } });
	var kat = C.kategorie.filter(function (k) { return D.recepty.some(function (r) { return r.kategoria === k; }); });
	if (filter.kat && kat.indexOf(filter.kat) < 0) filter.kat = '';
	var cipy = h('div.cipy', { role: 'group', 'aria-label': 'Kategória' });
	function vypisCipy() {
		cipy.replaceChildren();
		if (kat.length < 2) return;
		[''].concat(kat).forEach(function (k) { cipy.appendChild(h('button', { type: 'button', 'aria-pressed': String(filter.kat === k), onclick: function () { filter.kat = k; vypisCipy(); vypis(); } }, k || 'Všetky')); });
	}
	var zorad = h('select', { id: 'zorad', 'aria-label': 'Zoradiť', onchange: function () { filter.zorad = this.value; vypis(); } }, [['nazov', 'Podľa abecedy'], ['nove', 'Od najnovších'], ['varene', 'Naposledy varené'], ['hodnotenie', 'Najlepšie hodnotené']].map(function (x) { return h('option', { value: x[0], selected: filter.zorad === x[0] }, x[1]); }));
	function vypis() {
		var slova = norm(filter.q).split(' ').filter(Boolean);
		var r = D.recepty.filter(function (x) {
			if (filter.kat && x.kategoria !== filter.kat) return false;
			var t = norm([x.nazov, x.kategoria, x.od_koho, x.poznamka, x.stitky.join(' '), x.suroviny.map(function (s) { return s.nazov; }).join(' ')].join(' '));
			return slova.every(function (s) { return t.indexOf(s) > -1; });
		});
		var abc = function (x, y) { return x.nazov.localeCompare(y.nazov, 'sk'); };
		var posl = function (x) { var v = vareniaK(x.id)[0]; return v ? v.datum : ''; };
		r.sort(filter.zorad === 'nove' ? function (x, y) { return y.vytvorene - x.vytvorene || y.id - x.id; } : filter.zorad === 'varene' ? function (x, y) { return posl(y).localeCompare(posl(x)) || abc(x, y); } : filter.zorad === 'hodnotenie' ? function (x, y) { return priemer(y.id) - priemer(x.id) || abc(x, y); } : abc);
		var vsetky = !slova.length && !filter.kat;
		hore.replaceChildren(); if (vsetky) pridaj(hore, tip());
		pocet.textContent = vsetky ? 'Všetky recepty' : (filter.kat || 'Nájdené') + ' (' + r.length + ')';
		telo.replaceChildren(r.length ? h('ul.karty', null, r.map(polozka)) : h('p.nic', null, 'Nič také tu nie je. Skús kratšie slovo, napríklad „halušk“.'));
	}
	if (!D.recepty.length) {
		return ram('Rodinné recepty',
			h('p', null, 'Zatiaľ je tu prázdno. Prvý recept pridáš takto:'),
			h('ul.zaciatok', null,
				h('li', null, a('skeny', '', 'Nahraj skeny'), ' starých receptov a Claude ich prepíše.'),
				h('li', null, a('claude', '', 'Pripoj Claude'), ' a nadiktuj mu recept v chate.'),
				h('li', null, a('novy', '', 'Napíš recept'), ' ručne.')));
	}
	vypisCipy(); vypis();
	return h('div.obal', null, hlavicka(), h('main.domov', null, h('h1.nadpis', null, 'Rodinné recepty'),
		h('div.stlpce', null,
			h('div.hlavny', null, h('div.hladanie', null, h('label.skryte', { 'for': 'hladat' }, 'Hľadať'), hladat, cipy), hore, h('div.riadok', null, pocet, zorad), telo),
			prehlad())));
}

/* ------------------------------------------------------------------ recept */

var porcieMap = {};
function nasobok(r) { return porcieMap[r.id] ? (r.porcie ? porcieMap[r.id] / r.porcie : porcieMap[r.id]) : 1; }

function volicPorcii(r, zmena) {
	var ma = !!r.porcie, akt = porcieMap[r.id] || (ma ? r.porcie : 1), krok = ma && r.porcie > 2 ? 1 : 0.5, txt = h('b');
	function nastav(v) {
		akt = Math.max(krok, Math.min(1000, Math.round(v * 100) / 100)); porcieMap[r.id] = akt;
		txt.textContent = ma ? cislo(akt) + ' ' + (r.jednotka_porcii || (akt === 1 ? 'porcia' : akt > 1 && akt < 5 && akt % 1 === 0 ? 'porcie' : 'porcií')) : cislo(akt) + '× množstvo';
		zmena();
	}
	var e = h('div.porcie', { role: 'group', 'aria-label': 'Počet porcií' }, h('button', { type: 'button', 'aria-label': 'Menej', onclick: function () { nastav(akt - krok); } }, '−'), h('span', { 'aria-live': 'polite' }, txt), h('button', { type: 'button', 'aria-label': 'Viac', onclick: function () { nastav(akt + krok); } }, '+'));
	nastav(akt);
	return e;
}
function zoznamSurovin(r) {
	var k = nasobok(r), g = null, out = [], ul = null;
	r.suroviny.forEach(function (s) {
		if (s.skupina !== g || !ul) { g = s.skupina; if (g) out.push(h('h3', null, g)); ul = h('ul.suroviny'); out.push(ul); }
		ul.appendChild(h('li', null, h('label', null, h('input', { type: 'checkbox' }), h('span', null, h('b', null, [prepocitaj(s.mnozstvo, k), s.jednotka].filter(Boolean).join(' ')), ' ', s.nazov, s.poznamka ? h('span.drobne', null, ' ' + s.poznamka) : null))));
	});
	return out;
}
function recept(r) {
	var sur = h('div'), v = vareniaK(r.id), nab = v.filter(function (x) { return x.nabuduce; })[0], p = priemer(r.id);
	var volic = r.suroviny.length ? volicPorcii(r, function () { sur.replaceChildren.apply(sur, zoznamSurovin(r)); }) : null;
	var dlg = h('div');
	return h('div.obal', null, hlavicka(), h('main.recept', null,
		h('p.spat.netlac', null, a('', 'kruh', ik('spat')), a('', '', 'Recepty')),
		h('div.uvod' + (r.fotka ? '.sfotkou' : ''), null,
			r.fotka ? h('img.fotka', { src: obrazok(r.fotka), alt: r.nazov }) : null,
			h('div', null,
				h('p.stitok', null, r.kategoria), h('h1', null, r.nazov),
				r.od_koho ? h('p.od', null, 'od: ' + r.od_koho) : null,
				h('p.meta', null,
					r.cas_pripravy ? h('span', null, ik('hodiny'), 'príprava ' + minuty(r.cas_pripravy)) : null,
					r.cas_varenia ? h('span', null, r.cas_pripravy ? null : ik('hodiny'), 'varenie ' + minuty(r.cas_varenia)) : null,
					p ? h('span', null, hviezdy(p), ' ' + sklon(v.length, 'varenie', 'varenia', 'varení')) : null,
					r.stitky.length ? h('span', null, r.stitky.join(', ')) : null),
				nab ? h('p.pero', null, h('b', null, 'Nabudúce: '), nab.nabuduce, h('span', null, ' (' + nab.kto + ', ' + datum(nab.datum) + ')')) : null,
				r.overit.length ? h('div.pero', null, h('b', null, 'Treba overiť:'), h('ul', null, r.overit.map(function (x) { return h('li', null, x); }))) : null,
				h('p.tlacidla.netlac', null, a(r.id + '/varit', 'btn.hlavne', ['Variť krok za krokom', ik('sipka')])))),
		r.poznamka ? h('p.pribeh', null, r.poznamka) : null,
		h('div.dvojstrana', null,
			h('section.box', null, h('h2', null, 'Suroviny'), volic, r.suroviny.length ? sur : h('p.nic', null, 'Suroviny zatiaľ chýbajú.')),
			h('section', null, h('h2', null, 'Postup'), r.postup.length ? h('ol.postup', null, r.postup.map(function (x) { return h('li', null, x); })) : h('p.nic', null, 'Postup zatiaľ chýba.'))),
		h('section', null, h('h2', null, 'Ako to dopadlo'), v.length ? h('ul.dennik', null, v.map(function (x) {
			return h('li', null, h('p.drobne', null, datum(x.datum) + ', ' + x.kto + (x.porcie ? ', ' + x.porcie : '') + ' ', x.hodnotenie ? hviezdy(x.hodnotenie) : null,
				h('button.odkaz.netlac', { type: 'button', onclick: function () { if (confirm('Zmazať tento záznam z varenia?')) api('/varenia/' + x.id, 'DELETE').then(obnovData).then(kresli).catch(chyba); } }, 'Zmazať')),
				x.poznamka ? h('p.rukou', null, x.poznamka) : null, x.nabuduce ? h('p.rukou', null, h('b', null, 'Nabudúce: '), x.nabuduce) : null);
		})) : h('p.nic', null, 'Tento recept ste ešte nehodnotili.'), dlg,
			h('p.netlac', null, btn('Zapísať varenie', function () { this.parentNode.hidden = true; dlg.replaceChildren(poVareni(r)); dlg.querySelector('textarea').focus(); }))),
		r.skeny.length ? h('section.netlac', null, h('h2', null, 'Originál'), h('div.skeny', null, r.skeny.map(function (s, i) { return h('a', { href: obrazok(s), target: '_blank' }, h('img', { src: obrazok(s, 'nahlad'), alt: 'Originál receptu, strana ' + (i + 1), loading: 'lazy' })); }))) : null,
		h('p.tlacidla.netlac', null, a(r.id + '/upravit', 'btn', 'Upraviť'), btn('Vytlačiť', function () { window.print(); }), r.verzia > 1 ? a(r.id + '/verzie', 'btn', 'Staršie verzie') : null, btn('Do koša', function () {
			api('/recepty/' + r.id, 'DELETE').then(obnovData).then(function () {
				chod('');
				oznam('Recept je v koši.', false, h('button.odkaz', { type: 'button', onclick: function () { api('/recepty/' + r.id + '/obnov', 'POST').then(obnovData).then(function () { chod(String(r.id)); }).catch(chyba); } }, 'Vrátiť späť'));
			}).catch(chyba);
		})),
		h('p.drobne', null, 'Naposledy upravené ' + datumT(r.upravene) + (r.upravil ? ', ' + r.upravil : ''))));
}

function poVareni(r, hotovo) {
	var n = 0, hv = h('div.volba', { role: 'group', 'aria-label': 'Hodnotenie' });
	function kresliH() { hv.replaceChildren.apply(hv, [1, 2, 3, 4, 5].map(function (i) { return h('button', { type: 'button', 'aria-label': i + ' z 5', 'aria-pressed': String(i === n), 'class': i <= n ? 'plna' : null, onclick: function () { n = n === i ? 0 : i; kresliH(); hv.children[i - 1].focus(); } }, '★'); })); }
	kresliH();
	var p = h('textarea', { id: 'pv-p', rows: 3 }), nb = h('textarea', { id: 'pv-n', rows: 2 }), d = h('input', { type: 'date', id: 'pv-d', value: C.dnes });
	return h('form.formular', { onsubmit: function (e) {
		e.preventDefault();
		if (!n && !p.value.trim() && !nb.value.trim()) { oznam('Daj hodnotenie alebo napíš pár slov.', true); return; }
		pocas(this.querySelector('[type=submit]'), api('/recepty/' + r.id + '/varenia', 'POST', { hodnotenie: n, poznamka: p.value, nabuduce: nb.value, datum: d.value, porcie: r.porcie ? cislo(porcieMap[r.id] || r.porcie) + ' ' + (r.jednotka_porcii || 'porcií') : '' }).then(obnovData)).then(function () { oznam('Zapísané.'); (hotovo || kresli)(); }).catch(chyba);
	} }, h('span.popis', null, 'Ako chutilo?'), hv, h('label', { 'for': 'pv-p' }, 'Ako to dopadlo'), p, h('label', { 'for': 'pv-n' }, 'Čo nabudúce inak'), nb, h('label', { 'for': 'pv-d' }, 'Kedy'), d, h('p.tlacidla', null, h('button.btn.hlavne', { type: 'submit' }, 'Uložiť')));
}

/* ------------------------------------------------------------------ varenie krok za krokom */

function dveCifry(n) { return (n < 10 ? '0' : '') + n; }
function hodinky(s) { var hd = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60); return (hd ? hd + ':' + dveCifry(m) : dveCifry(m)) + ':' + dveCifry(s % 60); }

function varenie(r) {
	var i = 0, zamok = null, telo = h('div'), pokrok = h('div.pokrok', { 'aria-hidden': 'true' }), kroky = r.postup.length;
	/* časovač beží ďalej aj po prechode na iný krok; naraz je len jeden */
	var cas = null, tik = null, zvuk = null;
	function drz() { if (navigator.wakeLock && document.visibilityState === 'visible') navigator.wakeLock.request('screen').then(function (z) { if (koniec) zamok = z; else z.release(); }).catch(function () {}); }
	function klaves(e) { if (/^(INPUT|TEXTAREA|BUTTON|A|SUMMARY)$/.test(e.target.tagName)) return; if (e.key === 'ArrowRight') posun(1); if (e.key === 'ArrowLeft') posun(-1); }
	document.addEventListener('visibilitychange', drz); document.addEventListener('keydown', klaves);
	setTimeout(drz, 0);
	koniec = function () { document.removeEventListener('visibilitychange', drz); document.removeEventListener('keydown', klaves); clearInterval(tik); if (zvuk) zvuk.close().catch(function () {}); if (zamok) zamok.release().catch(function () {}); };
	function posun(o) { var n = i + o; if (n < 0 || n > kroky + 1) return; i = n; krok(); window.scrollTo(0, 0); var t = telo.querySelector('h2'); if (t) t.focus(); }

	function zostava() { return cas.koniec ? Math.max(0, Math.ceil((cas.koniec - Date.now()) / 1000)) : cas.zvysok; }
	function zvon() {
		if (navigator.vibrate) navigator.vibrate([300, 150, 300, 150, 300]);
		if (!zvuk) return;
		[0, 0.4, 0.8].forEach(function (t) {
			var o = zvuk.createOscillator(), g = zvuk.createGain(), od = zvuk.currentTime + t;
			o.frequency.value = 880; o.connect(g); g.connect(zvuk.destination);
			g.gain.setValueAtTime(0.001, od); g.gain.exponentialRampToValueAtTime(0.4, od + 0.03); g.gain.exponentialRampToValueAtTime(0.001, od + 0.32);
			o.start(od); o.stop(od + 0.35);
		});
	}
	function tikni() {
		if (cas && cas.koniec && zostava() === 0) {
			cas.koniec = 0; cas.zvysok = 0; cas.hotovo = true; clearInterval(tik); zvon();
			if (cas.krok !== i) oznam('Čas pri kroku ' + cas.krok + ' vypršal.');
			krok(true); return;
		}
		Array.prototype.forEach.call(telo.querySelectorAll('[data-cas]'), function (e) { e.textContent = hodinky(zostava()); });
	}
	function spusti(k, sek) {
		var A = window.AudioContext || window.webkitAudioContext;
		try { zvuk = zvuk || (A ? new A() : null); if (zvuk && zvuk.state === 'suspended') zvuk.resume(); } catch (e) { zvuk = null; }
		if (!cas || cas.krok !== k || cas.hotovo) cas = { krok: k, zvysok: sek, koniec: 0 };
		cas.koniec = Date.now() + cas.zvysok * 1000;
		clearInterval(tik); tik = setInterval(tikni, 250);
	}
	function casovac(k, sek) {
		var moj = cas && cas.krok === k ? cas : null, bezi = !!(moj && moj.koniec), hotovo = !!(moj && moj.hotovo);
		var b = h('button.kruh', { type: 'button', 'aria-label': bezi ? 'Zastaviť časovač' : hotovo ? 'Spustiť časovač znova' : 'Spustiť časovač', onclick: function () {
			if (bezi) { cas.zvysok = zostava(); cas.koniec = 0; clearInterval(tik); } else spusti(k, sek);
			krok(true);
		} }, ik(bezi ? 'pauza' : 'hraj'));
		return h('div.casovac' + (hotovo ? '.dobehol' : ''), { role: 'timer' }, ik('stopky'), h('b', moj && !hotovo ? { 'data-cas': '' } : null, hotovo ? 'Čas vypršal' : hodinky(moj ? zostava() : sek)),
			moj && !bezi && !hotovo && moj.zvysok < sek ? h('button.odkaz', { type: 'button', onclick: function () { cas = null; krok(true); } }, 'Od začiatku') : null, b);
	}

	var suroviny = h('div');
	var volic = r.suroviny.length ? volicPorcii(r, function () { suroviny.replaceChildren.apply(suroviny, zoznamSurovin(r)); }) : null;
	var prip = h('div', null, volic, suroviny);
	function krok(ostan) {
		var nab = vareniaK(r.id).filter(function (x) { return x.nabuduce; })[0], cast, sek, zameranie = ostan && document.activeElement && document.activeElement.getAttribute('aria-label');
		pokrok.replaceChildren.apply(pokrok, r.postup.map(function (x, n) { return h('i' + (n < i ? '.bolo' : '')); }));
		if (i === 0) cast = [r.fotka ? h('img.fotka', { src: obrazok(r.fotka), alt: '' }) : null, h('h2', { tabindex: -1 }, 'Priprav si'), nab ? h('p.pero', null, h('b', null, 'Minule ste si poznačili: '), nab.nabuduce) : null, r.suroviny.length ? prip : h('p.nic', null, 'Suroviny v recepte chýbajú.')];
		else if (i <= kroky) { sek = trvanie(r.postup[i - 1]); cast = [h('h2', { tabindex: -1 }, 'Krok ' + i + ' z ' + kroky), h('p.velky', null, r.postup[i - 1]), sek ? casovac(i, sek) : null, r.suroviny.length ? h('details', null, h('summary', null, 'Suroviny'), prip) : null]; }
		else cast = [h('h2', { tabindex: -1 }, 'Dobrú chuť!'), h('p', null, 'Ako to dopadlo? Poznámka „nabudúce“ sa ukáže hore pri recepte.'), poVareni(r, function () { chod(String(r.id)); })];
		telo.replaceChildren();
		if (cas && cas.krok !== i && (cas.koniec || cas.hotovo)) pridaj(telo, h('button.bezi', { type: 'button', onclick: function () { i = cas.krok; krok(); } }, ik('stopky'), 'Krok ' + cas.krok + ' · ', h('span', cas.hotovo ? null : { 'data-cas': '' }, cas.hotovo ? 'čas vypršal' : hodinky(zostava()))));
		pridaj(telo, cast);
		var spat = i > 0 ? h('button.kruh', { type: 'button', 'aria-label': 'Predošlý krok', onclick: function () { posun(-1); } }, ik('spat')) : null;
		pridaj(telo, h('div.listovanie', null, spat, i <= kroky ? btn([i === 0 && kroky ? 'Začať variť' : i < kroky ? 'Ďalší krok' : 'Hotovo', ik('sipka')], function () { posun(1); }, 'hlavne') : null));
		if (zameranie) { var z = telo.querySelector('.casovac .kruh'); if (z) z.focus(); }
	}
	krok();
	var zavriet = a(String(r.id), 'kruh', ik('krizik')); zavriet.setAttribute('aria-label', 'Zavrieť varenie');
	return h('div.obal.kuchyna', null, h('header.hore', null, zavriet, h('h1', null, r.nazov), h('i')), pokrok, h('main', null, telo));
}

/* ------------------------------------------------------------------ pridanie a úprava */

function formular(r) {
	var q = new URLSearchParams(location.search), novy = !r;
	var x = r || { nazov: '', kategoria: 'Iné', stitky: [], od_koho: '', porcie: null, jednotka_porcii: '', cas_pripravy: null, cas_varenia: null, suroviny: [], postup: [], poznamka: '', overit: [], fotka: 0, skeny: (q.get('skeny') || '').split(',').map(Number).filter(Boolean) };
	var fotka = x.fotka, sk = x.skeny.slice(), P = {}, nahravam = 0;
	function pole(id, popis, el, pomoc) { P[id] = el; el.id = 'f-' + id; if (pomoc) el.setAttribute('aria-describedby', 'p-' + id); return h('div.pole', null, h('label', { 'for': 'f-' + id }, popis), pomoc ? h('p.drobne', { id: 'p-' + id }, pomoc) : null, el); }
	function vstup(v, o) { return h('input', Object.assign({ type: 'text', value: v === null ? '' : v }, o || {})); }
	function plocha(v, n) { return h('textarea', { rows: n, value: v }); }
	var obr = h('div.skeny'), orig = h('div.skeny');
	function kresliObr() {
		obr.replaceChildren(); orig.replaceChildren();
		if (fotka) pridaj(obr, h('div', null, h('img', { src: obrazok(fotka, 'nahlad'), alt: 'Fotka jedla' }), h('button.odkaz', { type: 'button', onclick: function () { fotka = 0; neulozene = true; kresliObr(); } }, 'Odobrať')));
		sk.forEach(function (s, i) { pridaj(orig, h('div', null, h('a', { href: obrazok(s), target: '_blank' }, h('img', { src: obrazok(s, 'nahlad'), alt: 'Originál, strana ' + (i + 1) })), h('button.odkaz', { type: 'button', onclick: function () { sk.splice(i, 1); neulozene = true; kresliObr(); } }, 'Odobrať'))); });
	}
	kresliObr();
	function vyber(popis, typ, viac, hotovo) {
		var stav = h('span.drobne', { role: 'status' });
		var inp = h('input', { type: 'file', accept: typ === 'sken' ? 'image/jpeg,image/png,image/webp,application/pdf' : 'image/jpeg,image/png,image/webp', multiple: viac, onchange: function () {
			var f = Array.from(inp.files); if (!f.length) return; nahravam++;
			nahrajVsetko(f, typ, function (t) { stav.textContent = t; }).then(function (ids) { stav.textContent = ''; if (ids.length) { neulozene = true; hotovo(ids); kresliObr(); } }).catch(chyba).then(function () { inp.value = ''; nahravam--; });
		} });
		return h('p', null, h('label.btn.subor', null, popis, inp), ' ', stav);
	}
	return h('div.obal', null, hlavicka(), h('main', null, h('h1', null, novy ? 'Nový recept' : 'Upraviť recept'), h('form.formular', {
		oninput: function () { neulozene = true; },
		onsubmit: function (e) {
			e.preventDefault();
			if (nahravam) { oznam('Počkaj, kým sa obrázky nahrajú.', true); return; }
			var t = { nazov: P.nazov.value, kategoria: P.kategoria.value, od_koho: P.od_koho.value, porcie: P.porcie.value, jednotka_porcii: P.jednotka.value, cas_pripravy: P.pripr.value, cas_varenia: P.var_.value,
				suroviny: citajSuroviny(P.suroviny.value), postup: P.postup.value.split(/\n+/).map(function (s) { return s.trim().replace(/^\d+[.)]\s+/, ''); }).filter(Boolean),
				poznamka: P.poznamka.value, stitky: P.stitky.value.split(','), overit: P.overit ? P.overit.value.split('\n') : x.overit, fotka: fotka, skeny: sk };
			if (r) t.verzia = r.verzia;
			var ulozene;
			pocas(this.querySelector('[type=submit]'), api('/recepty' + (r ? '/' + r.id : ''), 'POST', t).then(function (y) { ulozene = y; return obnovData(); })).then(function () { neulozene = false; delete porcieMap[ulozene.id]; chod(String(ulozene.id), true); oznam('Uložené.'); }).catch(chyba);
		} },
		pole('nazov', 'Názov', vstup(x.nazov, { required: true, maxlength: 200, autocomplete: 'off' })),
		h('div.vedla', null,
			pole('kategoria', 'Kategória', h('select', null, C.kategorie.map(function (k) { return h('option', { value: k, selected: k === x.kategoria }, k); }))),
			pole('od_koho', 'Od koho', vstup(x.od_koho, { placeholder: 'babka, teta, z knihy…', list: 'f-ludia' })), h('datalist', { id: 'f-ludia' }, Array.from(new Set(D.recepty.map(function (y) { return y.od_koho; }).filter(Boolean))).map(function (o) { return h('option', { value: o }); }))),
		h('div.vedla', null,
			pole('porcie', 'Počet', vstup(x.porcie === null ? '' : cislo(x.porcie), { inputmode: 'decimal', placeholder: '4' })),
			pole('jednotka', 'Čoho', vstup(x.jednotka_porcii, { placeholder: 'porcií' })),
			pole('pripr', 'Príprava (min)', vstup(x.cas_pripravy, { inputmode: 'numeric' })),
			pole('var_', 'Varenie (min)', vstup(x.cas_varenia, { inputmode: 'numeric' }))),
		pole('suroviny', 'Suroviny', plocha(pisSuroviny(x.suroviny), 10), 'Každá na nový riadok, napríklad „250 g hladká múka“. Časť receptu začni riadkom s dvojbodkou, napríklad „Plnka:“.'),
		pole('postup', 'Postup', plocha(x.postup.map(function (k) { return k.replace(/\n+/g, ' '); }).join('\n\n'), 10), 'Každý krok na nový riadok.'),
		pole('poznamka', 'Poznámka alebo príbeh', plocha(x.poznamka, 4)),
		x.overit.length ? pole('overit', 'Treba overiť', plocha(x.overit.join('\n'), 3), 'Keď je to vyriešené, riadok zmaž.') : null,
		pole('stitky', 'Štítky', vstup(x.stitky.join(', '), { placeholder: 'Vianoce, bez múky' }), 'Oddeľ ich čiarkou.'),
		h('div.pole', null, h('span.popis', null, 'Fotka jedla'), obr, vyber('Vybrať fotku', 'fotka', false, function (ids) { fotka = ids[0]; })),
		h('div.pole', null, h('span.popis', null, 'Originál receptu'), orig, vyber('Pridať sken', 'sken', true, function (ids) { sk = sk.concat(ids); })),
		h('p.tlacidla.lepkave', null, h('button.btn.hlavne', { type: 'submit' }, 'Uložiť recept'), a(r ? String(r.id) : '', 'btn', 'Zrušiť')))));
}

/* ------------------------------------------------------------------ nahrávanie obrázkov */

function naJpeg(zdroj, w, v) {
	var k = Math.min(1, 2600 / Math.max(w, v)), c = document.createElement('canvas');
	c.width = Math.round(w * k); c.height = Math.round(v * k);
	var g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height); g.drawImage(zdroj, 0, 0, c.width, c.height);
	return new Promise(function (ok, zle) { c.toBlob(function (b) { b ? ok(b) : zle(new Error('Obrázok sa nepodarilo spracovať.')); }, 'image/jpeg', 0.88); });
}
function zObrazka(f) {
	return new Promise(function (ok, zle) {
		var u = URL.createObjectURL(f), i = new Image();
		i.onload = function () { naJpeg(i, i.naturalWidth, i.naturalHeight).then(ok, zle).then(function () { URL.revokeObjectURL(u); }); };
		i.onerror = function () { URL.revokeObjectURL(u); zle(new Error('Súbor „' + f.name + '“ neviem otvoriť. Ulož ho ako JPG alebo PDF.')); };
		i.src = u;
	});
}
var pdfjs = null;
function zPdf(f, strana) {
	pdfjs = pdfjs || import(C.pdf + 'pdf.min.js').then(function (m) { m.GlobalWorkerOptions.workerSrc = C.pdf + 'pdf.worker.min.js'; return m; });
	return Promise.all([pdfjs, f.arrayBuffer()]).then(function (x) { return x[0].getDocument({ data: x[1], isEvalSupported: false, wasmUrl: C.pdf }).promise; }).catch(function () { pdfjs = null; throw new Error('PDF „' + f.name + '“ sa nepodarilo otvoriť.'); }).then(function (pdf) {
		if (pdf.numPages > 40) throw new Error('PDF „' + f.name + '“ má viac ako 40 strán. Rozdeľ ho na menšie.');
		var n = 1;
		function dalsia() {
			if (n > pdf.numPages) return pdf.destroy();
			return pdf.getPage(n).then(function (s) {
				var z = s.getViewport({ scale: 1 }), p = s.getViewport({ scale: 2400 / Math.max(z.width, z.height) }), c = document.createElement('canvas');
				c.width = Math.round(p.width); c.height = Math.round(p.height);
				return s.render({ canvas: c, canvasContext: c.getContext('2d'), viewport: p }).promise.then(function () { return naJpeg(c, c.width, c.height); });
			}).then(function (b) { return strana(b, n, pdf.numPages); }).then(function () { n++; return dalsia(); });
		}
		return dalsia();
	});
}
/* súbory idú po jednom; chybný súbor sa ohlási a ostatné pokračujú */
function nahrajVsetko(subory, typ, stav) {
	var ids = [], chyby = [];
	function posli(blob, meno) { var d = new FormData(); d.append('subor', blob, 'obrazok.jpg'); d.append('typ', typ); d.append('nazov', meno); return api('/subory', 'POST', d).then(function (x) { ids.push(x.id); }); }
	return subory.reduce(function (p, f, i) {
		return p.then(function () {
			var kde = subory.length > 1 ? ' ' + (i + 1) + ' z ' + subory.length : '', meno = f.name.replace(/\.[^.]+$/, '');
			stav('Nahrávam' + kde + '…');
			if (f.type === 'application/pdf' || /\.pdf$/i.test(f.name)) return zPdf(f, function (b, n, z) { stav('Nahrávam' + kde + ', strana ' + n + ' z ' + z + '…'); return posli(b, meno + (z > 1 ? ', strana ' + n : '')); });
			return zObrazka(f).then(function (b) { return posli(b, meno); });
		}).catch(function (e) { chyby.push(e.message); });
	}, Promise.resolve()).then(function () { stav(''); if (chyby.length) oznam(chyby.join(' '), true); return ids; });
}

/* ------------------------------------------------------------------ skeny */

function skeny() {
	var stav = h('p.drobne', { role: 'status' }), vybrane = {};
	var inp = h('input', { type: 'file', multiple: true, accept: 'image/jpeg,image/png,image/webp,application/pdf', onchange: function () {
		var f = Array.from(inp.files); if (!f.length) return; inp.disabled = true;
		nahrajVsetko(f, 'sken', function (t) { stav.textContent = t; }).then(function (ids) { return obnovData().then(function () { if (cesta() === 'skeny') kresli(); if (ids.length) oznam(ids.length === 1 ? 'Sken je nahraný.' : 'Nahrané skeny: ' + ids.length + '.'); }); }).catch(function (e) { inp.disabled = false; chyba(e); });
	} });
	var rucne = h('p.tlacidla', { hidden: true }, btn('Prepísať vybrané ručne', function () { chod('novy?skeny=' + Object.keys(vybrane).join(',')); }));
	return ram('Skeny na prepis',
		h('p', null, 'Odfoť alebo naskenuj staré recepty a nahraj ich sem. Fotky aj PDF, pokojne viac naraz.'),
		h('p', null, h('label.btn.hlavne.subor', null, 'Nahrať skeny', inp)), stav,
		D.skeny.length ? [
			h('p', null, 'Potom napíš v Claude: ', h('b', null, 'Prepíš nové skeny do receptára.'), ' ', kopiruj('Prepíš nové skeny do receptára.')),
			h('div.skeny.velke', null, D.skeny.map(function (s) {
				return h('div', null, h('a', { href: obrazok(s.id), target: '_blank' }, h('img', { src: obrazok(s.id, 'nahlad'), alt: s.nazov || 'Sken ' + s.id, loading: 'lazy' })),
					h('label', null, h('input', { type: 'checkbox', onchange: function () { if (this.checked) vybrane[s.id] = 1; else delete vybrane[s.id]; rucne.hidden = !Object.keys(vybrane).length; } }), ' ', s.nazov || 'Sken ' + s.id),
					h('button.odkaz', { type: 'button', onclick: function () { if (confirm('Natrvalo zmazať tento sken?')) api('/subory/' + s.id, 'DELETE').then(obnovData).then(kresli).catch(chyba); } }, 'Zmazať'));
			})), rucne] : h('p.nic', null, 'Žiadny sken nečaká na prepis. Prepísané originály nájdeš pri receptoch.'));
}

/* ------------------------------------------------------------------ Claude */

function kopiruj(text) {
	return btn('Kopírovať', function () {
		var b = this;
		(navigator.clipboard ? navigator.clipboard.writeText(text) : Promise.reject()).then(function () { b.textContent = 'Skopírované'; setTimeout(function () { b.textContent = 'Kopírovať'; }, 2000); }).catch(function () { prompt('Skopíruj si text:', text); });
	});
}
function claude() {
	return ram('Varenie s Claude',
		h('p', null, 'Claude vie v receptári hľadať, viesť ťa pri varení, zapísať, ako to dopadlo, a prepísať skeny.'),
		D.pripojenia ? h('p', null, h('b', null, 'Tvoj účet je pripojený.'), ' ', btn('Odpojiť', function () { if (confirm('Odpojiť Claude od tvojho účtu?')) api('/pripojenia', 'DELETE').then(obnovData).then(kresli).catch(chyba); })) : null,
		h('h2', null, 'Ako ho pripojiť'),
		h('ol.postup', null,
			h('li', null, 'V Claude na počítači otvor ', h('b', null, 'Nastavenia'), ' a ', h('b', null, 'Konektory'), ', potom ', h('b', null, 'Pridať vlastný konektor'), '.'),
			h('li', null, 'Vlož túto adresu:', h('p.adresa', null, h('code', null, C.konektor), ' ', kopiruj(C.konektor))),
			h('li', null, 'Klikni na ', h('b', null, 'Pripojiť'), ', prihlás sa svojím účtom z tohto webu a potvrď ', h('b', null, 'Povoliť'), '. Potom funguje aj v mobile.')),
		h('h2', null, 'Čo mu môžeš napísať'),
		h('ul.vety', null, ['Varíme dnes halušky pre šiestich, veď ma krok za krokom.', 'Čo sa dá uvariť zo zemiakov a kapusty?', 'Prepíš nové skeny do receptára.', 'Ulož tento recept: …', 'Koláč vyšiel dobre, nabudúce dáme menej cukru.'].map(function (v) { return h('li', null, v); })),
		C.spravca ? [h('h2', null, 'Ďalší člen rodiny'), h('p', null, 'Vytvor mu účet s rolou ', h('b', null, 'Rodina'), '. Uvidí len recepty a do svojho Claude sa pripojí rovnako.'), h('p.tlacidla', null, h('a.btn', { href: C.spravca }, 'Pridať účet'), h('a.btn', { href: C.nastavenia }, 'Nastavenia a záloha'))] : null);
}

/* ------------------------------------------------------------------ staršie verzie a kôš */

function verzie(r) {
	var telo = h('div', null, h('p.nacitavam', null, 'Načítavam…'));
	api('/recepty/' + r.id + '/verzie').then(function (list) {
		telo.replaceChildren.apply(telo, list.map(function (v) {
			return h('details.verzia', null, h('summary', null, 'Verzia ' + v.verzia + ', ' + datumT(v.upravene) + (v.upravil ? ', ' + v.upravil : '')),
				h('h3', null, v.data.nazov), h('pre', null, pisSuroviny(v.data.suroviny)), h('pre', null, v.data.postup.map(function (k, i) { return (i + 1) + '. ' + k; }).join('\n')), v.data.poznamka ? h('pre', null, v.data.poznamka) : null,
				btn('Vrátiť túto verziu', function () { pocas(this, api('/recepty/' + r.id + '/verzie/' + v.verzia, 'POST').then(obnovData)).then(function () { chod(String(r.id)); oznam('Verzia ' + v.verzia + ' je späť.'); }).catch(chyba); }));
		}));
	}).catch(chyba);
	return ram('Staršie verzie', h('p', null, a(String(r.id), '', r.nazov)), telo);
}
function kos() {
	var telo = h('div', null, h('p.nacitavam', null, 'Načítavam…'));
	api('/kos').then(function (list) {
		telo.replaceChildren(list.length ? h('ul.register', null, list.map(function (r) {
			return h('li.vkosi', null, h('span.text', null, h('span.nazov', null, r.nazov), h('span.drobne', null, 'v koši od ' + datumT(r.zmazane))),
				btn('Vrátiť', function () { pocas(this, api('/recepty/' + r.id + '/obnov', 'POST').then(obnovData)).then(function () { chod(String(r.id)); }).catch(chyba); }),
				btn('Zmazať natrvalo', function () { if (confirm('Natrvalo zmazať „' + r.nazov + '“ aj s poznámkami z varenia?')) pocas(this, api('/recepty/' + r.id + '/natrvalo', 'DELETE').then(obnovData)).then(kresli).catch(chyba); }));
		})) : h('p.nic', null, 'Kôš je prázdny.'));
	}).catch(chyba);
	return ram('Kôš', telo);
}

/* po návrate na kartu sa doťahnú zmeny (napr. recept, ktorý medzitým uložil Claude) */
var naposledy = Date.now();
document.addEventListener('visibilitychange', function () {
	if (document.visibilityState !== 'visible' || Date.now() - naposledy < 5000) return;
	naposledy = Date.now();
	if (!/^(\d+|skeny|claude)?$/.test(cesta())) return;
	var pred = JSON.stringify(D);
	obnovData().then(function () { if (JSON.stringify(D) !== pred && !document.querySelector('form')) kresli(); }).catch(function () {});
});

history.replaceState({ k: 'x' }, '', location.href);
kresli();
})();
