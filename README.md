# LUNET — designerzonnebrillen

Webshop voor zonnebrillen van de grote modehuizen (Cartier, Dior, Chanel, Prada, Gucci, Celine, Fendi, Miu Miu, Saint Laurent), gebouwd in Symfony.

**Live:** [lunet.onrender.com](https://lunet.onrender.com) · **Video:** [demo.mp4](.github/demo.mp4) (homepage, collectie filteren, productpagina, winkelmand)

![LUNET homepage](.github/demo.gif)

## Wat zit erin

- **Collectie met 301 monturen** met filters voor merk, voor wie, vorm, materiaal, kleur en prijs. Zoeken werkt ook zonder accenten ("panthere" vindt "Panthère"). De URL's zijn deelbaar en de filters werken ook zonder JavaScript.
- **Productpagina** met kleurvarianten, fotogalerij, maten en een korte tekst over het model.
- **Winkelmand en afrekenen via Mollie.** De bestelling wordt opgeslagen en de klant krijgt een bevestiging per e-mail. Verzending gaat naar de 27 EU-landen, met een postcodecontrole per land.
- **Beheerpaneel** (`/admin`) voor prijzen, zichtbaarheid, foto's en kleurvarianten, ook in bulk. De invoer wordt gecontroleerd (geen vreemde foto's, geen HTML, geen onmogelijke prijzen).
- **9 talen**: Nederlands, Engels, Duits, Frans, Italiaans, Spaans, Deens, Noors en Arabisch. Arabisch heeft een rechts-naar-links layout. Alle vertalingen zijn met de hand geschreven, zonder vertaalwidget.
- **Snel**: één stylesheet in productie, lange browsercache, en responsive WebP-foto's in meerdere maten. Mobiel staat de grootste afbeelding binnen ongeveer 2 seconden op het scherm, gemeten op vertraagd 4G.
- **Beveiliging**: Content-Security-Policy en andere beveiligingsheaders, CSRF-tokens op alle formulieren die iets opslaan, en een afgeschermd beheerpaneel.
- **Virtuele paskamer** met Jeeliz en MediaPipe (staat nu uit: `LUNET_TRYON=0`).

## Techniek

Symfony 7.4 · PHP 8.4 · Twig · vanilla JavaScript en CSS · SQLite · Mollie · Docker (Apache) op Render

## Lokaal draaien

Je hebt PHP 8.4 nodig (met pdo_sqlite, mbstring en intl) en Composer.

```powershell
composer install
./scripts/start.ps1
```

Open daarna http://127.0.0.1:8018. Zet voor een eigen installatie een unieke `APP_SECRET` in `.env.local`.

## Tests

```powershell
php bin/console lint:twig templates
php tests/catalog.php
node --test tests/translations.test.js
```

`tests/catalog.php` controleert de catalogus, de filters, het beheer, de bestellingen en de postcoderegels per land. `tests/translations.test.js` controleert dat alle 9 talen volledig zijn en dat de placeholders kloppen.

## Rechten

De merknamen, campagnefoto's en productfoto's zijn van de modehuizen zelf. Ze staan hier alleen om de winkel te laten zien. De code is van mij.
