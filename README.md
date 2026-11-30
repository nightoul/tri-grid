# Tri-Grid web

Web firmy Tri-Grid s.r.o. (React + Vite, čeština a angličtina), běží na hostingu Forpsi na tri-grid.cz.

## Nasazení

Po pushi do `master` GitHub Actions (`.github/workflows/deploy.yml`) web zkontroluje, otestuje, sestaví a nahraje přes FTP na Forpsi do složky `www/`. Za minutu či dvě je změna na tri-grid.cz. Průběh je na kartě Actions v repozitáři; když lint nebo testy selžou, nic se nenahraje.

Přístup na FTP je v Settings → Secrets and variables → Actions: `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`.

Hosting je Windows (IIS). Oba soubory v `public/` se při buildu zkopírují do `dist/`:
- `web.config` — přesměrování na HTTPS (SSL certifikát zdarma je aktivní v administraci Forpsi u webhostingu)
- `.htaccess` — přímé odkazy na podstránky (např. `/cs/reference`)
- `send.php` — odesílání poptávek z kontaktního formuláře (viz níže)

## Kontaktní formulář

Formulář na úvodní stránce posílá data na `send.php` (PHP 8.1 na Forpsi) a ten pošle e-mail přes `smtp.forpsi.com` — odesílá i přijímá schránka `info@tri-grid.cz`. Přístup ke schránce je v souboru `data/kontakt-config.php` na Forpsi — **mimo Git** (repozitář je veřejný) a mimo `www/`, takže není dostupný z webu. Vzor je v `server/kontakt-config.example.php`: zkopírovat, doplnit heslo a nahrát do složky `data/` přes WebFTP v administraci Forpsi. Při změně hesla schránky je potřeba soubor aktualizovat.

Ochrana proti spamu: skryté pole, minimální doba vyplnění a nejvýš 5 poptávek za hodinu z jedné IP. Lokálně (`npm run dev`) PHP neběží, odeslání tam skončí chybovou hláškou.

FTP na Forpsi je povolené jen z vybraných zemí (CZ, SK, US — GitHub Actions běží v USA). Když nasazení skončí chybou `530 User cannot log in`, zkontrolovat FTP log v administraci Forpsi (Webhosting → tri-grid.cz → FTP).

Ruční nahrání (jen v nouzi): `npm run build` a obsah složky `dist/` včetně skrytého `.htaccess` nahrát do `www/` na Forpsi.

## Příkazy

```bash
npm install      # instalace závislostí
npm run dev      # vývojový server
npm test         # testy (překlady, data divizí, vykreslení stránek)
npm run lint     # kontrola kódu
npm run build    # produkční build do dist/
```

## Kde co je

- `src/i18n/locales/{cs,en}/translation.json` — všechny texty webu (projekty na stránce Reference jsou v `referencesPage.projects`, ikony k nim v `PROJECT_ICONS` v `src/pages/ReferencesPage.jsx`)
- `src/i18n/i18n.js` — nastavení jazyků; v češtině automaticky drží jednopísmenná slova (k, s, v, z, o, u, a, i) na řádku s dalším slovem
- `src/data/divisions.js` — divize: fotky, ikony, barvy
- `src/assets/images/` — fotky, název = `stránka-sekce-popis` (např. `kovovyroba-ukazky-praci-balkonove-zabradli.webp`; stránky `uvodni-stranka`, `elektrotechnika`, `kovovyroba`, `stavebnictvi`, `o-nas`, `reference`; sekce: `hero`, `co-pro-vas-udelame`, `nase-sluzby`, `ukazky-praci`, `proc-tri-grid`)
- `src/pages/` — stránky: úvodní, divize (`DivisionPage.jsx`, společná pro všechny divize), O nás, Reference
- `src/components/ContactCta.jsx` — závěrečná výzva „Máte projekt?“ na konci stránek
- `src/styles/` — styly (pořadí importů v `src/App.css`)
- `tests/` — testy
