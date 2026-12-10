# Phase 2 — Master Franchise Management

**Recommendation: GO for owner acceptance testing. Do not start Phase 3 until the owner accepts Phase 2.**

## Implemented rules

- Only an authenticated Admin can list, register, view or update a Master Franchise. The role check is enforced server-side on every endpoint.
- Registration is free and immediately active; there is no approval flow or financial record. A transaction creates the user, assigns the existing `master_franchise` role, creates the profile, and advances the locked `PPMF` counter. IDs start at `PPMF100001`, are immutable, and are protected by the existing unique users index.
- A unique email is required across all accounts and is normalized to lowercase. Required contact fields are full name, email, mobile, address, city, state, and six-digit PIN. International mobile numbers can include a leading `+`; supported spacing and separators are removed before saving.
- Admin supplies and confirms an initial password. Passwords require at least 12 characters and at most 72 bytes, are hashed using the existing user model, and are never returned. Edits do not accept password changes. The existing sign-in remains Admin-only; no Master Franchise sign-in panel, reset, or credential-delivery flow is introduced.
- The server sets registration date, creator, status, and timestamps. Only name, email and contact fields are editable. There is no suspension or deletion endpoint. No customer, Franchise, or package creation is granted.
- The dashboard now counts real Master Franchise profiles. All other metrics, revenue, and recent-registration data remain unchanged.

## Database and implementation files

Only one additive migration is required: [2026_12_10_000002_create_master_franchises_table.php](../backend/database/migrations/2026_12_10_000002_create_master_franchises_table.php). It adds the one-to-one `master_franchises` profile, the indexed creator reference, and the `PPMF` counter row. Identity, password hash, and unique email remain in `users`; role assignments remain in `role_user`. Registration date uses the application date, and timestamps are returned in UTC. The main migration ran as batch 2 on MariaDB. No destructive main-schema commands were run.

| Area | Created | Modified |
| --- | --- | --- |
| Backend | [MasterFranchise.php](../backend/app/Models/MasterFranchise.php), [MasterFranchiseController.php](../backend/app/Http/Controllers/MasterFranchiseController.php), [MasterFranchiseResource.php](../backend/app/Http/Resources/MasterFranchiseResource.php), [MasterFranchiseTest.php](../backend/tests/Feature/MasterFranchiseTest.php), migration above | [User.php](../backend/app/Models/User.php), [AdminDashboardController.php](../backend/app/Http/Controllers/AdminDashboardController.php), [api.php](../backend/routes/api.php), [cors.php](../backend/config/cors.php) |
| Frontend | [MasterFranchisePages.tsx](../frontend/src/MasterFranchisePages.tsx) | [Application.tsx](../frontend/src/Application.tsx), [AdminLayout.tsx](../frontend/src/AdminLayout.tsx), [Dashboard.tsx](../frontend/src/Dashboard.tsx), [api.ts](../frontend/src/api.ts), [navigation.ts](../frontend/src/navigation.ts), [ui.tsx](../frontend/src/ui.tsx), [styles.css](../frontend/src/styles.css) |
| Docs | This report | [README.md](../README.md) |

No dependencies, Tailwind migration, logo replacement or new roles were added. The Lexend font and existing Admin layout were preserved.

## API reference

All routes use the existing Sanctum first-party session, Admin authorization, and CSRF on writes. Individual resources use `{ "data": { … } }` and include the public ID, contact fields, registration date, status, creator public ID and name, and timestamps. There are no internal IDs, password fields or hashes in responses.

| Method | Endpoint | Success |
| --- | --- | --- |
| GET | `/api/admin/master-franchises` | 200; paginated `data`, `meta` and `links`. Optional `search`, `page` and `per_page` (default 20, maximum 100). Results are newest first; search is partial and covers name, public ID, email, and mobile. |
| POST | `/api/admin/master-franchises` | 201; creates an active account. Send `name`, `email`, `mobile`, `address`, `city`, `state`, `pin_code`, `password`, and `password_confirmation`. |
| GET | `/api/admin/master-franchises/{id}` | 200; profile for a public `PPMF` ID. |
| PUT | `/api/admin/master-franchises/{id}` | 200; send all seven contact fields as on creation, without either password field. |

Missing sessions return 401, non-Admin sessions 403, unknown IDs 404, failed CSRF 419, and field errors 422 with Laravel's `errors` map. Duplicate emails (including a race caught by the database index) return an `email` field error. Identifier-range exhaustion returns 409. The existing dashboard endpoint returns the live count at `data.metrics.master_franchises`.

## Frontend routes

| Route | Purpose |
| --- | --- |
| `/network/master-franchises` | Searchable and paginated listing; accessible from the Admin sidebar |
| `/network/master-franchises/new` | Registration form with initial credentials |
| `/network/master-franchises/:id` | Profile and registration metadata |
| `/network/master-franchises/:id/edit` | Contact details form |

## Verification

- Backend: **27 tests passed, 183 assertions**, including all 16 Phase 1 tests and 11 Phase 2 test cases. Tests ran only on `parjotan_paribasan_test`.
- Frontend: TypeScript check, ESLint, and production build passed.
- Database: The Phase 2 migration ran successfully on the main database and the isolated test schema. No test fixture accounts were created in the main database.
- Browser smoke on the isolated schema: sign-in returned to the protected Add route. Password visibility, create/view/edit, success messages, mobile-width search and empty results, duplicate handling, and the dashboard count were verified.
- Concurrent controller smoke on the isolated schema: two distinct registrations received distinct IDs. Two concurrent registrations with the same email passed the initial uniqueness lookup; the unique index allowed one account and returned an email validation error for the other.

## Manual owner acceptance

1. Start the usual Laravel and Vite servers using the [README](../README.md). Sign in with your existing Admin account. For disposable data, use the isolated test environment rather than the main database.
2. Open **Network Management → Master Franchise**. Confirm the empty state when no profiles exist, and open **Add Master Franchise**.
3. Register an intended account with a unique email and a strong initial password. Verify password visibility, validation, the success notification, the `PPMF` ID, the active status, creator, and registration date.
4. Try the same email with different capitalization. The request must show an email error and leave the count unchanged.
5. Search by partial name, ID, email, and mobile. If there are more than 20 matching records, check the Previous/Next links and search retention. Inspect the table and form at desktop and mobile widths.
6. Open the record from the listing, edit contact details, save, and refresh. Verify the changes are stored and the ID, registration date, creator, and status remain fixed.
7. Check that only Total Master Franchises changes on the dashboard. Confirm no suspension, deletion, fee, or franchise-registration action is exposed.
8. Sign out and revisit the protected routes. They must require Admin sign-in.

To run the checklist with disposable records, provision a test-only Admin with `php artisan admin:create tester@example.test --env=testing` and start Laravel with `php artisan serve --env=testing` instead of the main environment. Use the same frontend address. Automated tests reset this test schema, so do not keep records you need there.

## Pending decisions and security notes

Master Franchise self-service and credential delivery/reset, account suspension/deletion, commissions, renewal, expiry, validity, installment rules, and mandatory KYC remain unimplemented. No Phase 3 workflows were started. Use HTTPS and production settings before deployment; deliver initial credentials privately, not through logs or ordinary shared messages. The case-insensitive substring search is parameterized and paginated; reassess its performance as the dataset grows. No implementation blockers are known. Owner acceptance and production-environment verification remain outstanding.
