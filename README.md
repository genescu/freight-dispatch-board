# freight-dispatch-board

![PHP](https://img.shields.io/badge/PHP-8.4-777BB4?logo=php&logoColor=white)
![Symfony](https://img.shields.io/badge/Symfony-7.4-000000?logo=symfony&logoColor=white)
![PostgreSQL](https://img.shields.io/badge/PostgreSQL-17-4169E1?logo=postgresql&logoColor=white)
![Doctrine ORM](https://img.shields.io/badge/Doctrine_ORM-3.8-FC6A31)
![PHPStan](https://img.shields.io/badge/PHPStan-level_max-2A5EA7)
![License](https://img.shields.io/badge/License-MIT-green)

---

## Overview

A freight dispatch board: shipments move through a guarded life cycle, and every change appears live in every open browser.
A compact Symfony 7.4 / PHP 8.4 example of hexagonal architecture with domain events, a REST API with OpenAPI docs, and a full quality pipeline.

![Dispatch board at 1440 px with the demo data](docs/board.png)

| Entry point | Local URL |
|-------------|-----------|
| Dispatch board | <http://localhost:8080/> |
| OpenAPI (Swagger UI) | <http://localhost:8080/api/doc> |
| OpenAPI document | <http://localhost:8080/api/doc.json> |
| Health check | <http://localhost:8080/health> |

A business rule refused over the API, as `application/problem+json`:

```console
$ curl -s -X POST localhost:8080/api/shipments -H 'Content-Type: application/json' \
       -d '{"origin":"Rotterdam","destination":"Milan","weightKg":30000}'
{"id":"01a2a2d0-…","reference":"FD-0032","status":"created","canAssign":true, …}

$ curl -si -X POST localhost:8080/api/shipments/01a2a2d0-…/assign -H 'Content-Type: application/json' \
       -d '{"driverId":"…","vehicleId":"…"}'
HTTP/1.1 409 Conflict
Content-Type: application/problem+json

{"type":"about:blank","title":"Conflict","status":409,"detail":"Vehicle FD 450 carries 21000 kg of 24000 kg; 30000 kg more does not fit."}
```

---

## What it does

- **Guarded life cycle** — created → assigned → picked up → in transit → delivered; anything on its way can fail
  with a reason. An illegal step is refused by the aggregate, never by the controller.
- **Capacity and crew rules** — a vehicle never carries more than its capacity, a driver drives one vehicle at a time,
  a vehicle has one driver at a time (`AssignmentPolicy`).
- **Live board** — each stored change raises a domain event; the event becomes a Turbo Stream sent through Mercure, and
  every open board replaces only the affected columns and the fleet panel. Open forms, typed values and keyboard focus
  survive the update; screen readers hear "FD-0012 moved to In transit."
- **REST API** — the same use cases over JSON, documented with OpenAPI 3; errors are RFC 9457 problem details:
  404 unknown id, 409 rule violation or concurrent change, 422 invalid input with the failing fields.
- **Safe concurrent edits** — optimistic locking (version column): a change made by someone else in between gives a 409,
  never a silent overwrite.
- **Works without JavaScript** — every action is a plain form post with a redirect; Turbo only makes it smoother.
- **Accessible and responsive** — one stylesheet, 390 / 744 / 1440 px layouts, skip link, visible focus ring,
  WCAG 2.2 AA checked with axe-core in the browser tests. No CDN, no map tiles, no external fonts at runtime.
- **One command demo** — `docker compose up` builds the app, migrates PostgreSQL and loads invented demo data
  (8 drivers, 8 vehicles, 19 shipments).

---

## Tech Stack

| Layer | Technology |
|-------|-----------|
| Language | PHP `>=8.4` (`pdo_pgsql`, `intl`) |
| Framework | Symfony `7.4.*` (framework-bundle 7.4.27), Symfony Clock, Uid, Validator, Serializer |
| Persistence | PostgreSQL 17, Doctrine ORM `^3.8` (3.8.0) with XML mapping, Doctrine Migrations `^4.0` |
| Live updates | Mercure (built into FrankenPHP), Symfony UX Turbo `^3.9` (3.9.1), Turbo 8.0.23, Stimulus 3.2.2 |
| Frontend | Twig `3.32`, AssetMapper with importmap (no Node build), plain CSS |
| API docs | NelmioApiDocBundle `^5.14` (5.14.0), Swagger UI served from the bundle |
| Server | FrankenPHP 1.14.1 (Caddy) in Docker |
| Quality | PHPUnit 13.5.4, PHPStan 2.4.0 (+ strict, Symfony, Doctrine, PHPUnit rules), ECS 13.3.26, Rector 2.9.6, Deptrac 4.7.3, Infection 0.35.16 |
| Browser tests | Playwright 1.66.0 (Chromium), axe-core 4.14.1 |

NelmioApiDocBundle instead of API Platform: the HTTP layer stays a thin adapter over the application use cases, so
the hexagonal boundaries remain visible instead of being generated from entities.

---

## Architecture

```
freight-dispatch-board/
├── src/Dispatch/
│   ├── Domain/                    # Pure PHP: no framework, no Doctrine (enforced by Deptrac)
│   │   ├── Shipment/              # Shipment aggregate, ShipmentStatus life cycle, Route, Weight, ids
│   │   ├── Fleet/                 # Driver, Vehicle
│   │   ├── Policy/                # AssignmentPolicy: capacity and crew rules
│   │   ├── Event/                 # ShipmentCreated, ShipmentStatusChanged
│   │   └── Exception/             # Rule violations (409), invalid values (422), not found (404)
│   ├── Application/
│   │   ├── Command/               # One handler per use case: create, assign, advance, fail
│   │   ├── Query/                 # BoardQuery and read-only view objects
│   │   └── Port/                  # Interfaces: repositories, EventPublisher
│   └── Infrastructure/
│       ├── Persistence/Doctrine/  # Repositories + XML mapping of the domain classes
│       ├── Live/                  # MercureBoardPublisher: domain events → Turbo Streams
│       ├── Http/Board/            # HTML board controller (forms, stateless CSRF), keep_last_words filter
│       ├── Http/Api/              # REST controllers, OpenAPI attributes, problem+json listener
│       └── Console/               # app:seed-demo
├── templates/board/               # Board, column, card, fleet, live-update stream
├── assets/                        # app.js, live_board.js (keeps open forms during updates), app.css
├── migrations/                    # PostgreSQL schema + shipment number sequence
├── tests/
│   ├── Unit/                      # Domain and application, in-memory adapters; the text filter
│   ├── Integration/               # Doctrine, HTTP API, board forms, Mercure publisher on PostgreSQL
│   └── e2e/                       # Playwright at 390 / 744 / 1440 px
├── docker/                        # Caddyfile (FrankenPHP + Mercure), entrypoint, php.ini
├── Dockerfile, compose.yaml       # One-command demo
└── deptrac.yaml                   # Layer rules: Domain ← Application ← Infrastructure
```

---

## Requirements

- Docker with Compose v2 — that is all for the demo.
- For development without Docker: PHP 8.4 with `pdo_pgsql`, `intl` (and `pcov` for coverage and mutation testing),
  Composer 2, PostgreSQL 17, a Mercure hub, Node.js 22 for the browser tests.

---

## Installation

### 1. Start everything

```bash
git clone https://github.com/genescu/freight-dispatch-board.git
cd freight-dispatch-board
docker compose up --build --wait
```

The first build takes a few minutes. The app container waits for PostgreSQL, runs the migrations and loads the demo
data once.

### 2. Open the board

Open <http://localhost:8080> in two browser windows side by side. Create, assign or move a shipment in one window: the
other one updates without a reload.

### 3. Try the API

```bash
curl -s localhost:8080/api/shipments?status=in_transit
```

All endpoints, with request and response schemas: <http://localhost:8080/api/doc>.

---

## Docker Setup

| Service | Image | Purpose |
|---------|-------|---------|
| `app` | built from `Dockerfile` (`dunglas/frankenphp:1.14.1-php8.4`) | Symfony app and Mercure hub on one origin, port 8080 |
| `database` | `postgres:17-alpine` | Data, volume `database_data` |

All credentials in `.env` and `compose.yaml` are demo values (`demo_user` / `demo_password`, a demo Mercure key) for a
local machine only. A real deployment sets its own values as environment variables.

---

## Development Commands

| Command | Purpose |
|---------|---------|
| `docker compose up --build --wait` | Build and start the demo on <http://localhost:8080> |
| `docker compose down -v` | Stop and remove the demo data |
| `php bin/console app:seed-demo` | Load the demo data into an empty database |
| `composer test` | PHPUnit, unit and integration suites |
| `composer qa` | ECS, Rector, PHPStan, Deptrac, PHPUnit, Infection — what CI runs |
| `npx playwright test` | Browser tests against `BASE_URL` (default `http://localhost:8080`) |

---

## Code Quality

Every number below is from the newest local run (PHP 8.4.28, PostgreSQL 17.12, 23.12.2026); CI runs the same
commands (`.github/workflows/ci.yml`).

| Tool | Command | Result |
|------|---------|--------|
| PHPStan level max + strict rules | `composer phpstan` | 0 errors in `src/`, `tests/`, `migrations/` |
| ECS (PSR-12, PER-CS, common, clean code) | `composer ecs` | 0 errors |
| Rector (PHP 8.4, Symfony, Doctrine, PHPUnit sets) | `composer rector` | no pending changes |
| Deptrac layer rules | `composer deptrac` | 0 violations, 317 allowed dependencies |
| Infection mutation testing (domain + application) | `composer infection` | 212 mutants, 209 killed, Covered Code MSI 98 %, Mutation Code Coverage 100 % |
| Composer | `composer validate --strict`, `composer audit` | valid, no advisories |

The 3 surviving mutants are in `BoardQuery`: null-safe and `&&` guards on driver and vehicle ids that an active
shipment always has (equivalent mutants).

---

## Testing

| Suite | Command | Result |
|-------|---------|--------|
| Unit (domain, application, the text filter) | `composer test:unit` | 90 tests, 264 assertions |
| Integration (PostgreSQL 17: repositories, REST API, board forms, Mercure publisher) | `composer test:integration` | 27 tests, 268 assertions |
| Both | `composer test` | 117 tests, 532 assertions; line coverage 97.14 % (511 / 526 lines, pcov) |
| Browser (Playwright, Chromium) at 390, 744 and 1440 px | `npx playwright test` | 26 passed, 1 skipped (keyboard test on the phone profile) |

The browser tests check: all six columns and the fleet render with no horizontal scroll and no request to another host;
no axe-core WCAG 2.2 A/AA violation; skip link and focus ring; a full life cycle through the UI; a refused rule shown
as an error; a change made in another browser appearing live; an open form, its values and focus surviving a live
update; the OpenAPI page served by the app itself; no word alone on the last line of a text block, measured line by
line in the browser.

The integration tests need a PostgreSQL database: set `DATABASE_URL` (the test run adds `_test` to the database name).
Not covered by automated tests: the FrankenPHP image itself is exercised only by the CI job that runs
`docker compose up` before the browser tests.

---

## License

MIT — see [LICENSE](LICENSE)
