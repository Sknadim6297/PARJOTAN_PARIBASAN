# Database blueprint

## Implemented in Phase 1

| Table(s) | Purpose |
| --- | --- |
| `users` | Internal numeric key, unique `public_id`, unique email, display name, password hash and framework timestamps. Normal model updates cannot change the public ID. |
| `roles`, `role_user` | Fixed role names `admin`, `master_franchise`, `franchise`; FK-backed assignments with a composite primary key. No HTTP assignment endpoint. |
| `public_id_sequences` | Admin counter only. Row lock, account insert, role assignment and counter advance share one DB transaction. IDs are not reused on user deletion; the four-digit range is not silently expanded. |
| `sessions` | Laravel's encrypted database-backed browser sessions. |
| `password_reset_tokens` | Standard Laravel users-migration infrastructure; no password-reset endpoint, UI or active reset flow in Phase 1. |
| `cache`, `cache_locks` | Database cache and rate-limit state. Tests replace the limiter cache with per-test array state. |
| `activity_logs` | Timestamp, nullable user reference and event type for successful administrator login/logout. No credentials, headers or request bodies. |

Laravel tracks migrations in `migrations`. There is no system-settings table or UI, queue schema, personal access token table, or future business schema in Phase 1.

Main: `parjotan_paribasan`. Tests: `parjotan_paribasan_test`. Both are accessed through Laravel's MySQL driver on the verified XAMPP MariaDB installation. Keep their SQL principals and application keys separate. Main schema changes are additive, and no test resets target it.

## Future architecture (not migrated)

| Area | When implemented |
| --- | --- |
| Network | Separate role profiles and ownership relations; each Franchise references one Master Franchise sponsor, and each Customer references the registering Franchise. Enforce scope by policy and database foreign keys. |
| Packages | Public identifiers and records for Tour, Catering and Event packages managed by Admin only. Choose shared or type-specific detail tables after package requirements are known. |
| Fees and installments | Link the franchise obligation to its tax components and payment entries; use integer paise or fixed-precision decimals instead of floating point. Support both full and partial payment without assuming minimums or due dates. |
| Bookings, invoices and reporting | Add references between customers, packages, bookings and financial records only when workflows and tax/invoice requirements are confirmed. Reports should read real records, not placeholder data. |

Do not add commissions, renewal pricing, expiry blocks or KYC enforcement before requirements are approved.
