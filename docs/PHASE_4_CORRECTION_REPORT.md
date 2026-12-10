# PARJOTAN PARIBASAN — Phase 4 Financial Correction Report

## Recommendation

**GO for owner manual acceptance of the corrected Phase 4 requirements.** This correction supersedes the previous ₹50,000-total implementation. Phase 5 was not started.

## Corrected financial rules

- Base Franchise fee: **₹50,000.00**
- GST: **18% = ₹9,000.00**
- Total payable: **₹59,000.00**
- Master Franchise registration remains free.
- Partial payments are allowed.
- Admin initial payments are immediately approved.
- Master Franchise-submitted payments remain pending until Admin approval.
- Membership becomes Active only when approved payments total exactly ₹59,000.
- Partial or unpaid balances remain Inactive.
- New Franchise registration requires one fixed full ₹59,000 initial payment; client-supplied partial, zero and overpayment amounts are rejected.
- No payment, renewal, expiry, minimum-installment or validity-start policy was invented.

## Implementation changes

### Backend

- Updated [FranchiseFinancialService.php](../backend/app/Services/FranchiseFinancialService.php) to use 5,000,000 paise base, 900,000 paise GST and 5,900,000 paise total.
- Payment availability and activation now use the obligation’s corrected total, preventing stale hardcoded totals.
- Franchise creation accepts mandatory initial payment details in the same transactional request as profile registration.
- Admin initial full payment creates a successful payment, receipt and Active membership atomically.
- Master-scoped initial payment creates a pending approval transaction.
- Added [2026_12_10_000005_correct_franchise_fee_obligations.php](../backend/database/migrations/2026_12_10_000005_correct_franchise_fee_obligations.php), which updates only existing obligations with zero approved amount. It does not delete records or rewrite approved payment history.
- Payment proof validation/storage remains private on the local disk and receipt resources never expose passwords or proof paths.

### Frontend

- [FranchisePages.tsx](../frontend/src/FranchisePages.tsx) now places fixed-payment details directly in Add Franchise:
  - method
  - conditional reference (hidden for Cash; required for UPI, Bank Transfer and Cheque)
  - payment date
  - optional proof upload
  - remarks
  - Admin full-payment confirmation checkbox
- No editable initial amount input is rendered; the backend derives ₹59,000 authoritatively.
- The fee summary displays ₹50,000 + ₹9,000 GST = ₹59,000.
- The separate Record Payment action was removed from Franchise details.
- Financial details and payment history remain visible after registration.
- Existing React Hook Form/Zod inline validation and server 422 mapping remain active.

## API behavior

- `POST /api/admin/franchises` accepts registration plus mandatory fixed-payment details in one request.
- `POST /api/master/franchises` supports the same scoped creation foundation; the sponsor is always derived from the authenticated Master Franchise.
- `POST /api/admin/franchises/{id}/payments` remains available as an administrative payment API, while the initial Admin UI workflow is single-submit.
- Admin approval endpoints remain:
  - `POST /api/admin/payments/{paymentId}/approve`
  - `POST /api/admin/payments/{paymentId}/reject`
- Financial summaries and receipts use corrected totals.

## Database verification

The additive correction migration ran successfully against the main `parjotan_paribasan` database. Verified existing unpaid obligation values:

| Field | Value |
|---|---:|
| Base | 5,000,000 paise |
| GST | 900,000 paise |
| Total | 5,900,000 paise |
| Approved | 0 paise |

Existing rows were preserved. No destructive migration was used.

## Automated verification

- Backend: **40 tests passed, 292 assertions** using the isolated `parjotan_paribasan_test` database.
- Coverage includes fixed-total enforcement, conditional references, Cash without reference, single-submit full payment activation, historical partial-payment support, pending Master approval, rejection, duplicate email, overpayment and regression tests.
- Frontend ESLint: passed.
- TypeScript check: passed.
- Production Vite build: passed.
- Main migration status: all seven migrations are `Ran`.

## Browser/server verification

- Backend standard command: `php artisan serve` → `http://127.0.0.1:8000` HTTP 200.
- Frontend standard command: `npm run dev` → `http://127.0.0.1:45173` HTTP 200.
- Unauthenticated `/api/user` returns HTTP 401, confirming authentication middleware remains enabled.
- The production bundle was generated successfully after the correction.

## Manual acceptance checklist

1. Start backend with `cd backend; php artisan serve`.
2. Start frontend with `cd frontend; npm run dev`.
3. Sign in as Admin and open **Network Management → Franchise → Add Franchise**.
4. Confirm the fee summary shows ₹50,000 base, ₹9,000 GST and ₹59,000 total.
5. Select Cash and confirm the reference field is hidden; switch to UPI, Bank Transfer and Cheque and verify the correct reference field is shown and required.
6. Confirm the full ₹59,000 Admin payment checkbox and submit; verify the new Franchise is immediately Active with zero outstanding balance.
7. Attempt a manipulated amount through the API and verify HTTP 422.
8. Submit a Master Franchise payment through the scoped API and approve it from **Business Management → Payments**.
9. Confirm payment history, receipt number, dashboard totals and membership status.

## Known limitations

- No external payment gateway, GST invoice PDF, accounting integration, renewal workflow or expiry restriction was added.
- Payment proof is optional. When omitted, the field is not sent at all; when supplied, Laravel validates file type/size and stores it privately.
- Master Franchise self-service UI/login remains scheduled for Phase 10; backend sponsor-scoped authorization is implemented.
- No Phase 5 functionality was started.
