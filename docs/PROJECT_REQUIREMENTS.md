# Project requirements

PARJOTAN PARIBASAN is a business management system planned around **Admin → Master Franchise → Franchise → Customer**. The Admin, Master Franchise and Franchise will eventually have separate panels. Only the Admin Panel is implemented in Phase 1.

## Phase 1 acceptance

- Laravel REST API, React/TypeScript/Vite frontend, MySQL-compatible storage, environment-based configuration, repeatable dependency installs and a separate test schema.
- First-party Sanctum sessions for administrators, server-side role checks, rate-limited login, validation, session restoration, logout and no public registration.
- Account provisioning through a private CLI prompt; no default users or passwords.
- Accessible responsive admin shell with a collapsible desktop sidebar, mobile drawer, header, breadcrumb navigation, profile, modal, toast and loading, error and empty states.
- Dashboard figures for the network, customers, packages and registration fees. Until business modules exist, show only zero placeholders and honest empty states.
- Explicit placeholders for Network Management, Package Management, Business Management and Administration modules. Dashboard is the only operational view. No registration actions, CRUD or financial operations.
- Database foundations only: users, roles and assignments, admin public-ID allocation, sessions, cache/rate-limit infrastructure and basic activity logging.
- Brand palette: royal purple `#310575`, golden yellow `#FFBF00`, white `#FFFFFF`, secondary surface `#F7F5FB`. The owner-provided original logo is used in the frontend branding.
- Automated API tests and front-end checks, with separate owner manual acceptance. Do not start Phase 2 without owner approval.

The full confirmed rules and undecided items are in [Business rules](./BUSINESS_RULES.md). The planned data model is in the [database blueprint](./DATABASE_BLUEPRINT.md).
