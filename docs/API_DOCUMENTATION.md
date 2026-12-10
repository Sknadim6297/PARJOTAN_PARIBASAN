# Phase 1 API

Local browser origin: `http://127.0.0.1:45173`. Vite proxies relative requests to Laravel at `http://127.0.0.1:8000`. In production use one HTTPS origin. JSON requests should send `Accept: application/json`; stateful SPA requests must come from an allowed Sanctum host and include an `Origin` or `Referer`. Direct cross-origin browser calls are restricted by the exact CORS origin allowlist.

| Method | Endpoint | Access | Success |
| --- | --- | --- | --- |
| GET | `/sanctum/csrf-cookie` | Public | 204, initializes the CSRF/session cookies |
| POST | `/api/login` | First-party session and valid CSRF context | 200, administrator profile and rotated session |
| GET | `/api/user` | Administrator session | 200, administrator profile |
| POST | `/api/logout` | Administrator session and valid CSRF context | 204, invalidated server-side session |
| GET | `/api/admin/dashboard` | Administrator session | 200, zero-value dashboard data |
| GET | `/up` | Public | 200, Laravel liveness; not a database readiness check |

## Session flow

1. Request `/sanctum/csrf-cookie` with credentials enabled.
2. Submit `{"email":"owner@example.com","password":"<entered password>"}` to login. The email is case-normalized. Do not send a role or ID; the server controls both.
3. Send the session cookie with each protected request. Axios sends the decoded `XSRF-TOKEN` cookie value in the `X-XSRF-TOKEN` header; the authentication cookie is HttpOnly and JavaScript does not read it.
4. A refresh requests `/api/user` to restore the UI. Logout invalidates the existing server-side session and rotates the CSRF token. Bearer token and public registration flows are unavailable.

Login and user responses use the same envelope:

```json
{
  "data": {
    "id": "PPAD0001",
    "name": "System Administrator",
    "email": "owner@example.com",
    "role": "admin"
  }
}
```

Dashboard response:

```json
{
  "data": {
    "business_modules_available": false,
    "metrics": {
      "master_franchises": 0,
      "franchises": 0,
      "active_franchises": 0,
      "expired_franchises": 0,
      "customers": 0,
      "packages": 0,
      "registration_fee_collections_paise": 0,
      "outstanding_registration_fees_paise": 0
    },
    "currency": "INR",
    "revenue": [],
    "recent_registrations": []
  }
}
```

| HTTP status | Meaning |
| --- | --- |
| 401 | Invalid credentials or missing/invalid authentication. Unknown emails and incorrect passwords get the same login message. |
| 403 | Authenticated account lacks the administrator role, including on otherwise valid non-admin login attempts. |
| 419 | Missing first-party session context or failed CSRF verification. Request a fresh CSRF cookie and retry as appropriate. |
| 422 | Invalid fields; JSON has a human-readable `message` and an `errors` object keyed by field name. |
| 429 | Login throttle exceeded: five requests per normalized email/IP and 30 per IP per minute; inspect `Retry-After`. |

Other API errors also return JSON with a `message`; production runs with debug disabled. Successful `204` responses have no body.
