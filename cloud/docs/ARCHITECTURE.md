# QFlow v4.0 local draft
```mermaid
flowchart LR
 Patient --> Cloud
 Cloud --> C[(Cloud DB)]
 Staff --> Intranet
 Intranet --> I[(qflow test)]
 Intranet -->|signed exchange| Cloud
 Intranet --> MockHIMPRO
```
```mermaid
erDiagram
 registration_requests ||--o{ registration_status_history : changes
 registration_requests ||--o{ email_notifications : logical
 reviews ||--o{ review_log : decisions
 service_points ||--o{ service_slots : defines
 service_slots o|--o{ queue_tickets : capacity
 patient_journeys ||--o{ queue_tickets : steps
 queue_tickets o|--o{ queue_events : history
```
No cross-database foreign keys. UUID correlates requests to reviews and journeys to projections. The source of truth for each schema is database/migrations. See intranet/docs/QUEUE_ENGINE.md for keys.
| Entity | Purpose |
|---|---|
|email_verifications|HMAC digest, attempts, expiry, used time|
|registration_requests|Owner digest, encrypted email and profile, unique active key, notice and locale, request and result versions|
|registration_status_history / email_notifications|Lifecycle audit and unique mock delivery receipts|
|reviews / review_log|Encrypted request, approved identity digest, optimistic version and staff decision with encrypted reason|
|outbox / inbox / nonces|Encrypted events and retry lease, processed ids and versions, anti-replay timestamps|
|projections|Token SHA-256 digest and allowlisted read-only queue snapshot with original event time|

POST /api/v1/sync/exchange combines claim, acknowledgements and push. Request HMAC-SHA256 covers request + newline + raw body. Response binds request nonce + newline + raw body. Nonces retained 300 seconds, timestamp tolerance below 90 seconds. At most 100 events, 200 acks. Exponential leases from 10 to 600 seconds. Ten attempts park the item. A full queue snapshot replaces only a lower version. When internet fails queue operations continue locally. QR updates need a completed exchange. The last event timestamp can show stale even if the last exchange succeeded. Loopback only, no direct Cloud database access.
The draft contract reserves additional event types. Only registration request/status/result and queue snapshots and revocations presently travel. See evidence/*-api.txt for implemented paths. Use a fragment and POST for QR so tokens do not enter ordinary URL logs.
