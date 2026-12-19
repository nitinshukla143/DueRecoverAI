# Phase 20 · 2026-12-20 IST

The owner requested completion of enterprise SaaS, multiple business workspaces, agency management, white-label branding, custom domains, client portals and reseller plans. Codex used GPT-6 in the existing development session to extend the Laravel application and verify owner, domain and billing boundaries. No effort setting was visible. Starting revision `aad9ff7`. Source, tests and documentation are in `e577731`. The following evidence commit contains this record and four fictional captures. Hosting and publication remain deferred.

## Decisions and implementation

Codex inspected workspace resolution, existing team roles, billing providers and payment links. The ledger now validates the session selection against ownership. The oldest business anchors portfolio billing. Existing team access remains separate. The default capacity of two, Reseller capacity of ten, Enterprise capacity of fifty and monthly prices are product assumptions. The owner can review them in the [billing guide](../docs/billing.md). Client fee records stay separate from receipts and subscriptions.

Business links expose aggregates. Customer links show only that customer's invoices. Operator-approved HTTPS host mappings prevent a hostname entered by a workspace owner from activating on its own. The application keeps the main payment flow on the primary application host. See [operations and limitations](../docs/agency.md).

## Checks

- Nine focused tests passed with 113 assertions. Full SQLite and isolated MySQL runs each passed 148 tests and 1,544 assertions. Coverage included owner switching, form token rotation, plan caps, private branding, link replacement and expiry, cross-owner denial, customer edits, wrong hosts, domain entitlement expiry and paid access.
- Simulated Stripe checkout stayed pending. A signed simulated Razorpay Enterprise payment applied once when replayed. No real charges were made.
- Chrome used a disposable fictional demo. A new EUR workspace showed an empty ledger. Switching back restored the original portfolio. A Juniper Books link showed its own invoices, excluded another customer's invoice and returned 404 after revocation. The last 404 was expected. Both widths passed horizontal overflow checks. The browser walkthrough captured no bearer URLs.
- [Agency desktop](agency-1440.png) · [Agency mobile](agency-390.png) · [Client desktop](client-1440.png) · [Client mobile](client-390.png)
- Vite build, Pint, whitespace checks, isolated framework caches and production preflight passed. The targeted migration ran on local MySQL and the existing SQLite demo. Both local agency routes redirected guests to login.

## Limits

No DNS records, TLS certificates, external payment products or public deployment were provisioned. Real provider and custom-host operation remain unverified. White-label controls cover the client statement and invoice portal header. Client fee tracking does not automatically rebill clients, distribute commissions or issue payouts.
