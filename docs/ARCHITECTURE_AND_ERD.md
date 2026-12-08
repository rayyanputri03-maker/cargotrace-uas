# CargoTrace — Architecture & Database Design (ERD)

## 1. System Architecture

CargoTrace separates HTTP transport/validation from core business logic via a dedicated Service Layer:

```mermaid
flowchart LR
    Client["Browser / REST Client (Postman)"] --> Routes["Routes (web.php & api.php)"]
    Routes --> AuthMW["Auth / Sanctum + EnsureCargoRole Middleware"]
    AuthMW --> Controllers["Controllers (DashboardController, ShipmentController, CargoApiController)"]
    Controllers --> WorkflowSvc["ShipmentWorkflowService (Transactions, State Machine, Delay Rules, Audit)"]
    Controllers --> WeatherSvc["HubWeatherService (Laravel HTTP Client + Fallback)"]
    WorkflowSvc --> Models["Eloquent Models (User, Shipment, TrackingEvent, ShipmentException, ...)"]
    Models --> DB[("MySQL 8+ Database")]
    WeatherSvc --> OpenMeteo["Open-Meteo External API"]
```

---

## 2. Entity Relationship Diagram (ERD)

```mermaid
erDiagram
    USERS ||--o{ SHIPMENTS : "owns (1:N)"
    USERS ||--o{ TRACKING_EVENTS : "logs (1:N)"
    USERS ||--o{ SHIPMENT_EXCEPTIONS : "reports (1:N)"
    USERS ||--o{ NOTIFICATIONS : "receives (1:N)"
    USERS ||--o{ AUDIT_LOGS : "performs (1:N)"

    CARRIERS ||--o{ SHIPMENTS : "transports (1:N)"

    LOCATIONS ||--o{ SHIPMENTS : "origin_id (1:N)"
    LOCATIONS ||--o{ SHIPMENTS : "destination_id (1:N)"
    LOCATIONS ||--o{ TRACKING_EVENTS : "occurs_at (1:N)"

    SHIPMENTS ||--o{ SHIPMENT_ITEMS : "contains (1:N)"
    SHIPMENTS ||--o{ TRACKING_EVENTS : "has_history (1:N)"
    SHIPMENTS ||--o{ SHIPMENT_EXCEPTIONS : "experiences (1:N)"
    SHIPMENTS ||--o{ NOTIFICATIONS : "triggers (1:N)"

    USERS {
        bigint id PK
        string name
        string email UK
        string password
        string role "admin | operator | customer"
        timestamps created_at_updated_at
    }

    CARRIERS {
        bigint id PK
        string name
        string code UK
        string contact_email
        string phone
        string mode "SEA | AIR | LAND"
        string status "ACTIVE | IN VOYAGE | STANDBY"
    }

    LOCATIONS {
        bigint id PK
        string name
        string city
        string country
        decimal latitude
        decimal longitude
    }

    SHIPMENTS {
        bigint id PK
        string shipment_number UK
        bigint user_id FK
        bigint carrier_id FK
        bigint origin_id FK
        bigint destination_id FK
        string cargo_type
        decimal weight
        decimal volume
        datetime expected_departure
        datetime expected_arrival
        datetime estimated_arrival
        string status "CREATED | BOOKED | PICKED_UP | IN_TRANSIT | DELIVERED"
    }

    SHIPMENT_ITEMS {
        bigint id PK
        bigint shipment_id FK
        string item_name
        string sku
        int quantity
        decimal weight
        decimal volume
    }

    TRACKING_EVENTS {
        bigint id PK
        bigint shipment_id FK
        bigint location_id FK
        bigint user_id FK
        string status
        text description
        decimal latitude
        decimal longitude
        datetime event_time
    }

    SHIPMENT_EXCEPTIONS {
        bigint id PK
        bigint shipment_id FK
        bigint reported_by FK
        string exception_type
        string severity "LOW | MEDIUM | HIGH"
        string status "OPEN | INVESTIGATING | RESOLVED"
        text description
        datetime reported_at
        datetime detected_at
        datetime resolved_at
    }

    NOTIFICATIONS {
        bigint id PK
        bigint user_id FK
        bigint shipment_id FK
        string type
        string title
        text message
        boolean is_read
        datetime read_at
    }

    AUDIT_LOGS {
        bigint id PK
        bigint user_id FK
        string action
        string entity_type
        bigint entity_id
        text details
        string ip_address
    }
```

---

## 3. Design Decisions & Cardinality

1. **`users` → `shipments` (1:N):** Each shipment belongs to one customer owner (`user_id`), enabling strict server-side customer isolation (`WHERE user_id = auth()->id()`).
2. **`locations` → `shipments` (1:N twice via `origin_id` and `destination_id`):** Normalizes port/hub coordinates (`latitude`, `longitude`) once rather than duplicating addresses in `shipments`.
3. **`shipments` → `tracking_events` (1:N, append-only):** Historical milestones are never overwritten; each status change, checkpoint, or exception appends a new event with timestamp, coordinates, and `user_id` actor.
4. **`shipments` → `shipment_items` (1:N):** Supports multi-item cargo manifests inside a single container/waybill.
5. **`shipments` → `shipment_exceptions` (1:N):** Separates disruption workflows (`OPEN → INVESTIGATING → RESOLVED`) and severity tracking from normal transit milestones.
6. **`audit_logs` & `notifications`:** Track accountability for every mutation (`CREATE_SHIPMENT`, `UPDATE_SHIPMENT_STATUS`, `CREATE_EXCEPTION`, `UPDATE_EXCEPTION_STATUS`, `DELETE_SHIPMENT`) and keep customers informed in-app.
