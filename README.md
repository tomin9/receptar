# Rodinný receptár

WordPress plugin: súkromná rodinná kuchárka s vlastným konektorom pre Claude a ChatGPT.

- Recepty bežia na adrese `/recepty/`, úvodnej stránky webu sa plugin nedotýka. Vidí ich len prihlásený správca a účty s rolou **Rodina**.
- Claude (konektor) vie hľadať, viesť pri varení, zapísať spätnú väzbu, uložiť a upraviť recept a prepísať skeny. Mazať nevie.
- Pri každej úprave sa odloží staršia verzia, zmazané recepty idú do koša.
- **Denník**: každý člen rodiny si zapisuje jedlá (z receptára alebo vlastné) a vidí prijaté kalórie, bielkoviny, sacharidy a tuky oproti svojim cieľom. Recept môže mať výživové hodnoty na porciu; podľa nich denník ponúka, čo sa ešte zmestí.
- **Nákup**: spoločný nákupný zoznam, suroviny sa naň dajú poslať priamo z receptu. **Štatistiky**: kalórie za 7 alebo 30 dní a prehľad varenia. Srdiečkom si každý značí obľúbené recepty.
- Claude vie cez konektor aj zapísať jedlo do denníka, povedať, koľko dnes ostáva, a pridať veci na nákup.
- Skeny sú v `wp-content/uploads/receptar`, priečinok je pre web zavretý. Zálohu (ZIP) stiahneš v Nastavenia → Receptár; je v nej aj denník a nákup.
- Odinštalovanie pluginu recepty nezmaže, zostanú v tabuľkách `*_rcp_*`.

## Inštalácia

1. Cez **Sync plug**: repozitár `tomin9/receptar`, vetva `main`, cesta prázdna, cieľový priečinok **`receptar`**, zapnúť Auto-aktivovať, uložiť a Synchronizovať teraz. (Alebo ručne: Pluginy → Pridať → Nahrať plugin → ZIP.)
2. Adresa konektora je v receptári pod účtom v časti **Pripojenie Claude a ChatGPT** (`https://web/wp-json/receptar/v1/mcp`). Je tam aj postup pre obe aplikácie.
3. Ďalší člen rodiny: Používatelia → Pridať, rola **Rodina**.

## Vývoj

Bez zostavovania, web je `assets/app.js` a `assets/app.css`. Verzia sa mení v `receptar.php` na dvoch miestach, vždy o 0.0.1.
Kontrola prepočtu množstiev: `node testy/mnozstva.js`.

Pribalené: pdf.js (Apache 2.0), OpenJPEG (BSD), písma Jost a Platypi (OFL).
