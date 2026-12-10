# Business rules

## Confirmed model

| Role | Confirmed responsibilities and restrictions |
| --- | --- |
| Admin | Creates Master Franchises, creates Franchises under a selected Master Franchise, creates Tour/Catering/Event packages and monitors the business. Cannot directly register customers. |
| Master Franchise | Has no registration fee. Registers Franchises under its own account without further Admin approval. Cannot register customers or create packages. |
| Franchise | Must have a Master Franchise sponsor. Can register customers. Cannot create packages. |

Franchise registration is **₹59,000.00**, inclusive of **18% GST**. The base fee is **₹50,000.00**, and GST is **₹9,000.00**. Full payment or partial installments are allowed. Franchise validity is **36 months**. This report does not set a validity start trigger or define expiry behavior.

Public IDs are backend-issued, unique, and immutable. They are business identifiers, not secrets or authorization credentials.

| Entity | Starting ID | Phase 1 |
| --- | --- | --- |
| Admin | `PPAD0001` | Issued by CLI provisioning |
| Master Franchise | `PPMF100001` | Reserved format only |
| Franchise | `PPFR100001` | Reserved format only |
| Customer | `PPCU100001` | Reserved format only |
| Tour Package | `PPTR100001` | Reserved format only |
| Catering Package | `PPCT100001` | Reserved format only |
| Event Package | `PPEV100001` | Reserved format only |

## Pending owner decisions

1. Commission calculations.
2. Minimum initial franchise payment.
3. Installment due dates.
4. Master Franchise validity.
5. Franchise renewal fees.
6. Expired account access restrictions.
7. Mandatory KYC document requirements.

No policy defaults, computations, schema fields or operational flows for these decisions are implemented. All confirmed operational rules are documented for later phases; Phase 1 implements only admin identity, authentication and authorization.
