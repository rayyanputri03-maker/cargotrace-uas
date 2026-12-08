# CargoTrace — Global Shipment Visibility & Tracking Platform

**CargoTrace** is a Laravel-based maritime and cargo shipment visibility platform built to solve fragmented shipment tracking, opaque delay detection, and disconnected exception handling for logistics operators and customers.

- **Live Deployment (Railway):** https://cargotrace-uas-production-fe619677.up.railway.app
- **GitHub Repository:** https://github.com/rayyanputri03-maker/cargotrace-uas
- **Developer:** Rayyan Putri — Information Systems, Faculty of Engineering, Universitas Malikussaleh

---

## Demo Accounts

All seeded demo accounts use the password **`password`**:

| Role | Email | Password | Capabilities |
|---|---|---|---|
| **Administrator** | `admin@cargotrace.test` | `password` | Full access: manage users, carriers, ports/locations, shipments, exceptions, and view database audit logs. |
| **Logistics Operator** | `operator@cargotrace.test` | `password` | Create shipments, update lifecycle status, add chronological tracking events, and manage exceptions. |
| **Customer** | `rayyan@cargo.test` | `password` | View own shipments only (`user_id` isolated), tracking timeline, interactive route map, ETA/delay evaluation, and in-app notifications. |
| **Customer 2** | `customer2@cargotrace.test` | `password` | Secondary customer account (`SEA-2026-003`) to verify customer ownership isolation (`403 Forbidden` across accounts). |

---

## Problem & Solution

### Problems Addressed
- Shipment statuses and carrier records are scattered and hard to monitor centrally.
- Customers lack real-time visibility into historical journey milestones and current hub locations.
- Delays and customs/weather exceptions are not flagged deterministically.
- Operators need a centralized dashboard with server-side filtering and operational metrics.

### Key Features
- **Role-Based Access Control (RBAC):** Server-side enforcement via Laravel `auth` + `EnsureCargoRole` middleware and **Laravel Sanctum** bearer token authentication for REST APIs. Customers are strictly isolated to their own shipments.
- **Controlled Shipment Lifecycle:** Backend state machine in `ShipmentWorkflowService` (`CREATED → BOOKED → PICKED_UP → IN_TRANSIT → DELIVERED`). Terminal `DELIVERED` shipments cannot revert to earlier states.
- **Chronological Tracking & Geospatial Map:** Historical `tracking_events` with coordinates, actor attribution, chronological timestamp validation, and **Leaflet.js + OpenStreetMap** plotting origin, destination, and all tracking points.
- **Deterministic ETA & Delay Engine:** Compares `estimated_arrival` against `expected_arrival`, calculates delay hours, assigns severity (`LOW`: 0–6h, `MEDIUM`: >6–24h, `HIGH`: >24h), and evaluates against configurable `CARGOTRACE_DELAY_THRESHOLD_HOURS` (default: `12` hours).
- **Exception Management:** Supports `CUSTOMS_HOLD`, `WEATHER_DELAY`, `PORT_CONGESTION`, `DAMAGED`, `MISROUTED`, and `DOCUMENTATION_ISSUE` across `OPEN → INVESTIGATING → RESOLVED` with detection/resolution timestamps.
- **External Weather Integration:** `HubWeatherService` integrates **Open-Meteo API** via Laravel HTTP Client with timeout, retry, and safe fallback handling.
- **Database-Driven Dashboard, Notifications & Audit Log:** Live KPI metrics, Chart.js status/carrier charts, server-side search/filter/sort/pagination, in-app notifications, and persistent `audit_logs`.

---

## Tech Stack

- **Backend:** PHP 8.2+, Laravel 12, Eloquent ORM, Laravel Sanctum
- **Database:** MySQL 8+ (production/local) & SQLite (`:memory:` for automated test suite)
- **Frontend:** Blade Templates, Tailwind CSS (CDN), Vanilla JavaScript + Fetch API, Chart.js, Leaflet.js + OpenStreetMap
- **Testing & Tooling:** PHPUnit 11, Git/GitHub, Postman, Railway

---

## Architecture & Database Documentation

- Detailed **Architecture Diagram**, **Entity Relationship Diagram (ERD)**, cardinality, and **Data Dictionary** are available in [`docs/ARCHITECTURE_AND_ERD.md`](docs/ARCHITECTURE_AND_ERD.md).
- Ready-to-import **Postman Collection** is available in [`docs/CargoTrace.postman_collection.json`](docs/CargoTrace.postman_collection.json).

---

## Local Setup

```bash
# 1. Clone repository
git clone https://github.com/rayyanputri03-maker/cargotrace-uas.git
cd cargotrace-uas

# 2. Install PHP dependencies
composer install

# 3. Configure environment
cp .env.example .env
php artisan key:generate
# Update DB_CONNECTION, DB_HOST, DB_DATABASE, DB_USERNAME, DB_PASSWORD in .env

# 4. Run database migrations and seeders
php artisan migrate --seed

# 5. Start local development server
php artisan serve
```

---

## Running Automated Tests

Automated feature and unit tests use an isolated in-memory SQLite database configured in `phpunit.xml`:

```bash
php artisan test
```

Test coverage includes:
- API authentication (register/login, invalid credentials `401`, unauthenticated rejection `401`).
- Web authentication & role-based route protection (`403` for unauthorized roles).
- Customer ownership isolation across API & tracking endpoints.
- Shipment lifecycle transitions (`CREATED → BOOKED → PICKED_UP → IN_TRANSIT → DELIVERED`) and terminal status lock (`422`).
- Deterministic delay severity calculation & threshold evaluation.
- Exception creation/resolution, audit logging, and in-app notifications.
- External Open-Meteo weather integration success & fallback behavior.
- Database seeding integrity.

---

## REST API Overview

All protected endpoints require `Authorization: Bearer <token>` (obtained from `POST /api/login`).

- **Authentication:** `POST /api/register`, `POST /api/login`, `POST /api/logout`, `GET /api/user`
- **Shipments:** `GET /api/shipments` (supports `search`, `status`, `carrier_id`, `origin_id`, `destination_id`, `delayed`, `date_from`, `date_to`, `sort_by`, `sort_dir`, `per_page`), `POST /api/shipments`, `GET /api/shipments/{id}`, `PUT/PATCH /api/shipments/{id}`, `DELETE /api/shipments/{id}`
- **Tracking & Weather:** `GET /api/shipments/{id}/tracking`, `POST /api/shipments/{id}/tracking`, `GET /api/shipments/{id}/weather`
- **Exceptions:** `GET /api/shipments/{id}/exceptions`, `POST /api/shipments/{id}/exceptions`, `PATCH /api/exceptions/{id}`
- **Master Data & Logs:** `GET/POST /api/carriers`, `GET/POST /api/locations`, `GET /api/notifications`, `PATCH /api/notifications/{id}/read`, `GET /api/audit-logs`

---

## Known Limitations & Future Work

- **Email Notifications:** Currently implemented as persistent in-app notifications (`notifications` table); SMTP email notifications can be added via Laravel Mailable/Queue jobs.
- **Simulated Coordinates:** Vessel transit checkpoints use port coordinates and operator-entered waypoint coordinates rather than live AIS/GPS hardware telemetry.
- **Weather Advisory Scope:** Open-Meteo telemetry provides current port weather advisories for operational awareness and does not claim predictive ML delay modeling.

---

## Attribution

- **Framework & Libraries:** [Laravel Framework](https://laravel.com), [Laravel Sanctum](https://laravel.com/docs/sanctum), [Tailwind CSS](https://tailwindcss.com), [Chart.js](https://www.chartjs.org), [Leaflet.js](https://leafletjs.com).
- **Map Tiles & Telemetry:** [OpenStreetMap](https://www.openstreetmap.org/copyright) contributors (`&copy; OpenStreetMap contributors`), [Open-Meteo Weather API](https://open-meteo.com).
- **AI Engineering Assistance:** Google Gemini and ChatGPT were used as coding and documentation assistants; all architecture, business logic, tests, and database designs were verified and tested by the author.
