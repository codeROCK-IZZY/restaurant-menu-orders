# Restaurant Menu & Pickup Orders (WordPress plugin)

A WordPress plugin for restaurant websites: the menu as a block with dietary filters and Google-ready
structured data, an **open-now status that is right after midnight and across daylight saving**, and
**pickup ordering that cannot be underpriced or overbooked**.

[![CI](https://github.com/codeROCK-IZZY/restaurant-menu-orders/actions/workflows/ci.yml/badge.svg)](https://github.com/codeROCK-IZZY/restaurant-menu-orders/actions/workflows/ci.yml)

**Stack:** PHP 8.1+ · WordPress 6.5+ (tested on 7.1) · block.json v3 dynamic blocks · Interactivity API ·
REST API · custom tables with `dbDelta` · PHPUnit 10 + Brain Monkey · WordPress Coding Standards 3 ·
PHPStan level 8 · Docker end-to-end tests on WordPress + MariaDB · GitHub Actions

| The menu block | Pickup orders in the dashboard |
|---|---|
| ![Menu block with open-now status and dietary filters](docs/images/menu.png) | ![Today's pickup orders](docs/images/admin-orders.png) |

## The problems it solves

Restaurant sites are some of the most common small-business websites, and three things on them are
usually wrong:

1. **"Open now" is wrong at night.** The server runs on UTC, the restaurant is in New York, and Friday's
   17:00-01:00 is treated as a same-day range. Customers see "Closed" at 23:30 on a Friday, and holiday
   hours are not supported at all.
2. **Order totals come from the browser.** A checkout that adds up the prices the page sent can be
   edited in developer tools to charge a cent.
3. **Pickup slots overbook.** "Read the count, then write count + 1" lets ten simultaneous orders into a
   slot that holds five.

## What it does

- **Menu content model:** a menu-item post type with prices in cents, sections (with an editable
  position), dietary tags, allergens and a sold-out switch.
- **Menu block** (dynamic, `render.php`) with an open-now badge and dietary filters built on the
  WordPress **Interactivity API**: no page reload and no front-end framework.
- **Structured data:** `Restaurant` with `PostalAddress`, `Menu` > `MenuSection` > `MenuItem`, `Offer`
  with price and availability, `suitableForDiet` (VeganDiet, GlutenFreeDiet...) and
  `openingHoursSpecification` including holiday closures. The JSON is encoded so menu text cannot break
  out of the `<script>` tag.
- **Opening hours** are evaluated in the restaurant's timezone, with ranges past midnight belonging to
  the day they open, date exceptions, and daylight-saving changes.
- **Pickup ordering block:** live quote from the server, pickup slots that respect preparation time and
  closing time, a kitchen email, and a "Pickup orders today" screen with status updates.
- **Server-side pricing:** the browser sends item ids and quantities only. Lines are merged before the
  quantity limit (so the limit cannot be split across lines), sold-out and unknown items are refused,
  and tax is rounded once per order.
- **Atomic slot capacity:** one statement checks and increments under the row lock:
  `INSERT ... ON DUPLICATE KEY UPDATE booked = IF(booked < cap, booked + 1, booked)`. If saving the order
  then fails, the place is given back.
- **Abuse controls:** a REST nonce check (WordPress skips it for anonymous requests, so the plugin does
  it), a honeypot field, and a per-IP rate limit.

## Results

From `php eval/run.php` and `tests/integration/run.sh` ([full report](eval/reports/evaluation.md)). Each
check is compared with the naive approach common in menu plugins.

| check | this plugin | naive approach |
|---|---|---|
| Open/closed correct on 24 hand-labelled moments (overnight, holidays, both DST changes, server in UTC) | **24 / 24** | 11 / 24 |
| Price-tampering orders accepted with a wrong total (10 crafted attacks) | **0 / 10** | 9 / 10 |
| Orders accepted when 60 customers book a 5-place slot at once (real WordPress 7.1 + MariaDB) | **5** (0 over) | 14 (9 over) |

The overbooking count for the naive version changes from run to run because it depends on timing. The
atomic version never exceeds capacity, and CI fails if it does.

The end-to-end test also checks, on a real site: the REST menu, the rendered block and its JSON-LD, that
an order without a nonce is refused, that a honeypot order is not stored, and that a tampered price is
charged at the menu price.

## Quality

- **40 unit tests** (PHPUnit 10 + Brain Monkey): opening hours across DST and midnight, pricing edge
  cases, slot generation, structured data, price parsing.
- **WordPress Coding Standards 3** (WordPress-Extra + Docs, PHPCompatibility 8.1+) with zero violations.
- **PHPStan level 8** with WordPress stubs, zero errors and no suppressions. Queries use `%i`
  identifier placeholders.
- **CI** runs the unit tests on PHP 8.1 to 8.4 and the Docker end-to-end test on WordPress 6.5 and the
  latest release.

## Use it

1. Copy the plugin to `wp-content/plugins/restaurant-menu-orders` and activate it.
2. **Menu items > Settings:** restaurant details, timezone, weekly hours (`fri: 11:30-14:30, 17:00-01:00`),
   holidays (`2026-12-25: closed`), slot capacity, tax.
3. Add menu items with prices, sections and dietary tags.
4. Add the **Restaurant menu** and **Pickup order form** blocks to a page.

## Development

```bash
composer install
composer lint && composer analyse && composer test
composer eval                       # hours and pricing evaluation
bash tests/integration/run.sh       # Docker: real WordPress + MariaDB, concurrency measurement
```

| path | what it is |
|---|---|
| [src/Hours.php](src/Hours.php) | timezone-aware opening hours, overnight ranges, exceptions, schema |
| [src/Pricing.php](src/Pricing.php) | server-side pricing |
| [src/SlotBooker.php](src/SlotBooker.php) | atomic slot capacity |
| [src/Rest.php](src/Rest.php) | menu, slots, quote and order endpoints |
| [src/Schema.php](src/Schema.php) | Restaurant and Menu JSON-LD |
| [blocks/](blocks/) | the menu block (Interactivity API) and the order form block |
| [eval/run.php](eval/run.php) | the evaluation, with naive baselines |
| [tests/integration/run.sh](tests/integration/run.sh) | end-to-end test on WordPress + MariaDB |

## Known limitations

- Pay at pickup only: no online payment.
- Page caches serve one nonce to everyone; with full-page caching, exclude the order page or refresh the
  nonce over AJAX.
- The rate limit is per IP, so customers behind one carrier NAT share it (the limit is filterable:
  `rmo_rate_limit`).
- Opening hours are evaluated per minute; a range cannot close at exactly 24:00 (use 23:59 or 00:00 of
  the next day as an overnight range).
- The admin screen shows today's orders only.

## License

GPL-2.0-or-later
