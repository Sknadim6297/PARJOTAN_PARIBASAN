# SUPERSEDED — PARJOTAN PARIBASAN Phase 4 Report

> This report reflects the previous fee rules and is retained for audit history only. See [PHASE_4_CORRECTION_REPORT.md](./PHASE_4_CORRECTION_REPORT.md) for the current implementation and corrected ₹59,000 requirements.

## Recommendation

**GO for owner manual acceptance.** The additive financial foundation, payment workflows, approval controls, GST breakdown, membership activation and Admin payment review UI are implemented. Phase 5 is not started.

## Implemented functionality

- Default Franchise registration obligation: ₹50,000 inclusive of 18% GST (base ₹42,372.88; GST ₹7,627.12).
- Transaction-safe obligation and membership creation during every new Franchise registration.
- Admin-confirmed payments are immediately successful; Master Franchise-submitted payments remain pending until Admin approval.
- Partial payments, idempotency protection, overpayment prevention and payment rejection reasons.
- Membership remains inactive until approved payments equal exactly ₹50,000, then becomes active. The configured duration is 36 months; validity start/expiry dates remain unset because no policy was approved for calculating them.
- Payment history, financial summary and receipts (JSON receipt resource) for authorized users.
- Admin dashboard financial counts and live approved/outstanding totals.
- Franchise registration fee breakdown on the Add Franchise screen.
- Admin Payment approvals screen with approve/reject actions and pending/empty/error states.
- Existing Phase 1–3 authentication, role enforcement, sponsor ownership and registration workflows preserved.

## Files created or modified

### Backend

- `backend/database/migrations/2026_12_10_000004_create_franchise_financial_tables.php`
- `backend/app/Models/RegistrationFeeObligation.php`
- `backend/app/Models/Membership.php`
- `backend/app/Models/PaymentTransaction.php`
- `backend/app/Services/FranchiseFinancialService.php`
- `backend/app/Http/Controllers/PaymentController.php`
- `backend/app/Http/Resources/FinancialSummaryResource.php`
- `backend/app/Http/Resources/PaymentTransactionResource.php`
- `backend/app/Models/Franchise.php`
- `backend/app/Http/Controllers/FranchiseController.php`
- `backend/app/Http/Controllers/AdminDashboardController.php`
- `backend/routes/api.php`
- `backend/tests/Feature/FranchiseFinancialTest.php`
- Updated Phase 1 dashboard expectation in `backend/tests/Feature/AdminSessionTest.php`.

### Frontend

- `frontend/src/PaymentPages.tsx`
- Updated `frontend/src/FranchisePages.tsx`, `frontend/src/Application.tsx`, `frontend/src/AdminLayout.tsx`, `frontend/src/api.ts`, `frontend/src/formSchemas.ts`, and `frontend/src/styles.css`.

## Database migration

`2026_12_10_000004_create_franchise_financial_tables` was applied successfully to both the isolated test database and the main `parjotan_paribasan` database. It creates:

- `franchise_registration_fee_obligations`
- `franchise_memberships`
- `franchise_payment_transactions`

Existing Franchise records were backfilled with one unpaid obligation and one inactive membership. No payment records were fabricated and no existing records were deleted. Main database verification: 1 Franchise, 1 obligation, 1 membership and 0 payment transactions at verification time.

## API endpoints

- `GET /api/admin/franchises/{id}/financial-summary`
- `GET /api/admin/franchises/{id}/payments`
- `POST /api/admin/franchises/{id}/payments`
- `GET /api/admin/payments?status=pending_approval`
- `GET /api/admin/payments/{paymentId}`
- `POST /api/admin/payments/{paymentId}/approve`
- `POST /api/admin/payments/{paymentId}/reject`
- `GET /api/admin/payments/{paymentId}/receipt`
- `GET /api/admin/payments/{paymentId}/proof`
- Master Franchise-scoped foundation: `GET/POST /api/master/franchises/{id}/payments` and `GET /api/master/franchises/{id}/financial-summary`.

## Authorization matrix

| Capability | Admin | Master Franchise | Franchise | Guest |
|---|---:|---:|---:|---:|
| Create Franchise obligation | Allowed | Own sponsor only | No | 401 |
| Record payment | Directly approved | Own sponsored Franchise, pending approval | No | 401 |
| Approve/reject payment | Allowed | No | No | 401 |
| View financial details | Allowed | Own sponsored Franchise | No | 401 |

## Automated verification

- Backend: **37 tests passed, 269 assertions** (`php artisan test --compact`).
- Financial tests: **5 passed, 37 assertions**, including registration obligation creation, exact-fee activation, pending approval, approval/rejection, duplicate email and overpayment protection.
- Frontend ESLint: passed.
- TypeScript project build/typecheck: passed.
- Production Vite build: passed. Vite reports only the existing bundle-size advisory (>500 kB).
- Main migration status: all migrations, including Phase 4, `Ran`.

## Manual acceptance checklist

1. Start backend with `cd backend; php artisan serve`.
2. Start frontend with `cd frontend; npm run dev`.
3. Sign in as Admin and open **Network Management → Franchise → Add Franchise**.
4. Confirm the ₹42,372.88 + ₹7,627.12 = ₹50,000 breakdown is visible before submission.
5. Register a Franchise without payment and verify its membership is inactive.
6. Open the Franchise profile, record a partial Admin payment, and verify outstanding balance/history.
7. Record the remaining balance and verify payment status Success and membership Active.
8. Review the Payment approvals screen using a Master Franchise-submitted pending payment; approve or reject it and verify the resulting status.

## Pending decisions and limitations

- No payment gateway integration, online card/UPI capture, GST invoice PDF, or external accounting integration was introduced.
- Payment proof uploads are accepted by the backend as private local-disk files and exposed only through the authorized proof endpoint; the current Admin direct-payment form emphasizes references and remarks, with proof attachment UI reserved for the next UX increment.
- No installment due dates, minimum initial payment, renewal fee, expiry restriction, renewal workflow or validity start-date rule was invented.
- Master Franchise self-service UI/login remains scheduled for Phase 10; the scoped backend endpoints and authorization are available for that phase.
- No commission, customer registration, package management or Phase 5 functionality was started.

## GO / NO-GO

**GO** for owner manual acceptance of Phase 4, subject to confirming the pending financial policy decisions before any future validity/renewal or gateway work.
