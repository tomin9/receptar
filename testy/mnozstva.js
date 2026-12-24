/* node testy/mnozstva.js – prepočet množstiev musí vyjsť rovnako v prehliadači aj v PHP, a úprava receptu nesmie pokaziť suroviny */
const assert = require('assert'), { execFileSync } = require('child_process'), path = require('path');
const R = require('../assets/app.js');
const pripady = [['250', 2], ['1/2', 2], ['1 1/2', 2], ['2–3', 1.5], ['2-3', 2], ['0,5', 3], ['½', 2], ['1½', 2], ['1 ½', 4], ['štipka', 2], ['', 2], ['asi 3', 2], ['1/3', 1], ['1', 0.33333], ['12,5', 3], ['333', 0.5], ['1/0', 2]];
const js = pripady.map(([m, k]) => R.prepocitaj(m, k));
const php = JSON.parse(execFileSync('php', ['-r', "define('ABSPATH','/');require $argv[1];echo json_encode(array_map(fn($p)=>Rcp_Mnozstvo::prepocitaj($p[0],(float)$p[1]),json_decode($argv[2],true)),JSON_UNESCAPED_UNICODE);", path.join(__dirname, '../includes/mnozstvo.php'), JSON.stringify(pripady)]));
assert.deepStrictEqual(js, php);
assert.strictEqual(js[0], '500'); assert.strictEqual(js[1], '1'); assert.strictEqual(js[2], '3'); assert.strictEqual(js[3], '3–4,5'); assert.strictEqual(js[5], '1,5'); assert.strictEqual(js[7], '3'); assert.strictEqual(js[9], 'štipka');
const t = 'Cesto:\n250 g hladká múka (preosiata)\n1/2 l mlieko\n2 vajcia\nštipka soli\n\nPlnka:\n2-3 PL cukor\n1 1/2 hrnčeka mak\nsoľ';
const s = R.citajSuroviny(t);
assert.deepStrictEqual(s[0], { skupina: 'Cesto', mnozstvo: '250', jednotka: 'g', nazov: 'hladká múka', poznamka: 'preosiata' });
assert.deepStrictEqual([s[1].mnozstvo, s[1].jednotka, s[1].nazov], ['1/2', 'l', 'mlieko']);
assert.deepStrictEqual([s[2].mnozstvo, s[2].jednotka, s[2].nazov], ['2', '', 'vajcia']);
assert.deepStrictEqual([s[3].mnozstvo, s[3].jednotka, s[3].nazov], ['', 'štipka', 'soli']);
assert.deepStrictEqual([s[4].skupina, s[4].mnozstvo, s[4].jednotka], ['Plnka', '2-3', 'PL']);
assert.strictEqual(s[6].skupina, 'Plnka');
assert.deepStrictEqual(R.citajSuroviny(R.pisSuroviny(s)), s);
assert.strictEqual(R.citajSuroviny('250g masla')[0].jednotka, 'g');
assert.strictEqual(R.citajSuroviny('100 ml')[0].nazov, 'ml');
assert.strictEqual(R.norm('Bryndzové Halušky'), 'bryndzove halusky');
/* časovač pri varení: prvý čas v texte kroku, v sekundách */
const casy = [['Peč 20 minút pri 180 °C.', 1200], ['Var 2-3 min.', 120], ['Nechaj kysnúť 1 hodinu', 3600], ['Peč 1,5 hodiny', 5400], ['Odlož na 1/2 hodiny', 1800], ['Dus 1 1/2 hod', 5400], ['Nechaj pol hodiny postáť', 1800],
	['Miešaj 30 sekúnd', 30], ['Pridaj 2 hrnčeky múky a 200 ml mlieka', 0], ['Rozpáľ rúru na 180 stupňov', 0], ['Opekaj 4 minúty, potom otoč a 10 minút nechaj', 240], ['Piecť 45 až 50 minút', 2700], ['', 0]];
casy.forEach(([t, s]) => assert.strictEqual(R.trvanie(t), s, t));
console.log('množstvá, suroviny a časy: v poriadku');
