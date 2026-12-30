# ShiEraChart

A household shopping planner for Indonesia, built with Laravel 13, Livewire 4 and Tailwind CSS 4. It tracks the monthly budget, learns how fast things run out at home, compares prices between stores, and drafts next month's shopping plan. The interface is in Indonesian.

![Dashboard](docs/dashboard.png)

## What it does

- **Budget:** monthly budget minus fixed expenses and purchases. Each month can be adjusted without changing past months.
- **Stock:** estimates how many days an item lasts, from the last 3 purchase cycles.
- **Prices:** compares stores per unit, and matches store product names to your own items automatically.
- **Savings:** compares what you paid with your usual price.
- **Plan:** groups next month's list by the cheapest store, and skips a store when the trip costs more than it saves.

## Run it

Requires PHP 8.3+, Composer and Node.js.

```bash
composer install
npm install && npm run build
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan serve
```

For three months of made-up demo data:

```bash
php artisan migrate:fresh && php artisan db:seed --class=DemoSeeder
```

> **There is no login.** The app is meant for one household on a private machine. Put it behind authentication before exposing it to the internet.

## Store prices

```bash
php artisan promo:scrape              # every store that has a scraper
php artisan promo:scrape indogrosir   # one store
```

| Store | Source |
| --- | --- |
| Indogrosir | Category pages on KlikIndogrosir |
| Superindo | Catalogue images; prices are entered by hand |
| Tip Top | Online store; set `TIPTOP_OUTLET_ID` |
| Hari Hari Swalayan | Promo listings on hemat.id |
| Any other store | schema.org product data from a URL you add |

Requests wait 1.5 seconds between pages and identify themselves as a bot. The app does not try to get past anti-bot checks: if a site blocks automated access, enter the price by hand. Check each site's terms before you turn on its scraper.

To add a store, implement `App\Scrapers\StoreScraper` and register the class in `ScraperRegistry`.

## Tests

```bash
php artisan test
```

HTML fixtures are hand-written samples, not copies of store pages.

## License

[MIT](LICENSE). Store and product names belong to their owners. This project is not affiliated with them.
