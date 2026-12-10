# PARJOTAN PARIBASAN — Phase 3 Report

## Recommendation

**GO for owner manual acceptance of Phase 3.** Phase 4 financial activation, payments, installments, GST invoices and membership validity were not implemented.

## Implemented functionality

- Additive Franchise profile and sponsor relationship storage.
- Admin Franchise listing, search, pagination, sponsor filtering, create, view and edit workflows.
- Actual searchable sponsor suggestions sourced from Master Franchise records.
- Transactional Franchise account creation with hashed credentials.
- Immutable `PPFR100001`-style identifiers allocated with row locking.
- Master Franchise-scoped creation endpoint that derives the sponsor from the authenticated user.
- Sponsor relationship display on Franchise profiles and associated Franchise network display on Master Franchise profiles.
- Live dashboard Franchise count, network recent registrations and Add Franchise quick action.
- Existing React Hook Form/Zod inline validation reused for Franchise forms.

## Files created or modified

- `backend/database/migrations/2026_12_10_000003_create_franchises_table.php`
- `backend/app/Models/Franchise.php`
- `backend/app/Http/Controllers/FranchiseController.php`
- `backend/app/Http/Resources/FranchiseResource.php`
- `backend/app/Http/Middleware/RequireRole.php`
- `backend/app/Models/User.php`
- `backend/app/Models/MasterFranchise.php`
- `backend/bootstrap/app.php`
- `backend/routes/api.php`
- `backend/app/Http/Controllers/MasterFranchiseController.php`
- `backend/app/Http/Resources/MasterFranchiseResource.php`
- `backend/app/Http/Controllers/AdminDashboardController.php`
- `frontend/src/FranchisePages.tsx`
- `frontend/src/Application.tsx`
- `frontend/src/navigation.ts`
- `frontend/src/AdminLayout.tsx`
- `frontend/src/api.ts`
- `frontend/src/formSchemas.ts`
- `frontend/src/MasterFranchisePages.tsx`
- `frontend/src/Dashboard.tsx`
- `frontend/src/styles.css`
- `backend/tests/Feature/FranchiseTest.php`
- `backend/tests/Feature/MasterFranchiseTest.php`

## Database migration

`2026_12_10_000003_create_franchises_table` ran successfully in the isolated test database. It adds:

- `franchises.user_id` with a unique constraint.
- `franchises.master_franchise_id` with a restrictive foreign key.
- `franchises.created_by` with a restrictive foreign key.
- Contact/profile fields, registration date and administrative status.
- Sponsor/status and registration indexes.
- `PPFR` public ID sequence starting at `100001`.

## API endpoints

### Admin

- `GET /api/admin/franchises`
- `POST /api/admin/franchises`
- `GET /api/admin/franchises/{PPFR######}`
- `PUT /api/admin/franchises/{PPFR######}`
- `GET /api/admin/master-franchises/options`

### Master Franchise-scoped foundation

- `GET /api/master/franchises/sponsor`
- `POST /api/master/franchises`

The scoped POST endpoint never trusts a client sponsor ID; it uses the authenticated Master Franchise profile. Sponsor reassignment is not exposed.

## Authorization matrix

| Operation | Guest | Admin | Master Franchise | Franchise |
|---|---:|---:|---:|---:|
| Admin Franchise CRUD | 401 | Allowed | 403 | 403 |
| Admin sponsor options | 401 | Allowed | 403 | 403 |
| Master-scoped sponsor lookup | 401 | 403 | Allowed | 403 |
| Master-scoped Franchise creation | 401 | 403 | Own sponsor only | 403 |

## Automated test results

- Backend: **32 passed, 232 assertions**.
- Isolated database guard remained active; tests used `parjotan_paribasan_test`.
- Frontend ESLint: **passed**.
- Frontend TypeScript build: **passed**.
- Frontend production build: **passed**.

Coverage includes sponsor validation, role authorization, sponsor-scoped creation, duplicate prevention, password hashing, sequential IDs, listing/search/pagination/filtering, profile identity protection and Phase 1/2 regressions.

## Browser testing

Verified on the local preview at `http://127.0.0.1:45173`:

- Admin login and dashboard load.
- Add Franchise route is active from dashboard quick actions and sidebar.
- Empty Add Franchise submission displays all inline errors simultaneously and focuses the first invalid field.
- Sponsor field is required and rendered as a searchable datalist-backed field.
- Password fields show inline validation and visibility control.

## Manual acceptance checklist

- [ ] Create a Master Franchise in the existing Master Franchise module.
- [ ] Open **Network Management → Franchise → Add Franchise**.
- [ ] Confirm the sponsor suggestions come from actual Master Franchise records.
- [ ] Submit empty/invalid data and verify inline validation.
- [ ] Register a Franchise and verify the generated ID begins at `PPFR100001` in a clean test database.
- [ ] Verify the Franchise listing, sponsor filter, search and pagination.
- [ ] Open the Franchise details and edit contact fields.
- [ ] Open the sponsoring Master Franchise details and verify the associated Franchise list.
- [ ] Confirm no payment, installment, GST, expiry or renewal status is shown as paid/active membership.

## Pending decisions and limitations

- Registration fee collection, partial payments, installment due dates, GST invoices, validity start dates, renewal and expiry remain Phase 4 decisions.
- Commission rules, KYC requirements and unrestricted sponsor reassignment remain unimplemented.
- Master Franchise self-service UI is intentionally not exposed in this phase; only its authorized backend creation foundation is present.
- Concurrent ID allocation is protected by transactional row locking; a multi-process stress test is not run in the local Windows test pass.

## GO / NO-GO

**GO for owner manual acceptance.** Do not begin Phase 4 until the owner approves the Franchise and sponsor workflows.
