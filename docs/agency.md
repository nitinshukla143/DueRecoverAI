# Agency and enterprise operations · Phase 20

## Upgrade and first use

Back up the database, run `php artisan migrate --no-interaction`, refresh cached configuration, routes and views, and restart long-running workers. The migration adds workspace branding, fee fields and the client portal table. It refuses to roll back over stored agency records. No new dependencies or external credentials are needed for the default host.

1. Sign in as an owner. Open **Agency & workspaces** under the workspace name. The oldest owned business is the billing home and the initial selection at login.
2. Select **New business** and choose a unique name, currency, language and timezone. New agency businesses start with external AI disabled and explicit email consent required. Review these choices under Region & privacy. No contacts, integrations, payments, permissions or members are copied.
3. Use **Switch** to open another owned ledger. The selection applies across this browser session and renews the form token. Refresh other tabs before submitting changes. Team memberships remain separate and cannot select an owner's ledger. Manage each team using its own board. Provider integrations that require a particular workspace ID still require that same mapping.
4. Set the active business's client-facing name, accent color and support email. Add an optional internal reference and monthly fee. The overview groups fees by their original currencies. Fees stay inactive until the billing-home owner enables an [agency revenue agreement](agency-revenue.md). After a currency change, review the stored fee and enter the replacement before saving.
5. The logo, tagline and footer apply to read-only client pages and the invoice portal. Existing invoice documents retain the business identity. Owner screens, provider checkouts and outbound messages retain their own branding.

## Two read-only link types

- **Agency & workspaces → Create private link** shares live outstanding, overdue and received totals by currency across that business. It omits customer identities and individual invoices.
- **Customers → Client portal** shares only that customer's current balances and invoice numbers, due dates, receipts and remaining amounts. Name or email edits revoke that customer's access. Use the separate invoice payment link for checkout.

Links are bearer credentials. Anyone holding one can view the selected scope. Copy the URL from the one-time confirmation and deliver it privately. Do not include URLs in analytics, tickets or screenshots. Mask the URL path in web server and proxy logs. Links last 1–30 days. Reissuing replaces only that scope. Revoke a link from the workspace list. Changing the requested portal hostname revokes every client link in that workspace. These actions do not affect the separate invoice payment link. The client table stores a SHA-256 digest. The full link is flashed briefly to the issuing owner's session.

## Subscription model

The billing home controls the portfolio limit. The first two owned businesses are available by default. A verified Reseller subscription permits ten businesses in total. Enterprise permits fifty. [Billing](billing.md) lists configurable monthly price assumptions and usage limits. The new Stripe price IDs and Razorpay plan IDs belong in protected configuration. New plan checkout is available in the billing home only. A pending order does not change capacity.

Each covered business uses its own quotas and timezone. An existing direct subscription takes precedence for that business and continues to renew separately until cancelled. Review existing subscriptions before upgrading. The billing home counts toward capacity. On expiry, existing workspaces remain accessible, creation is blocked above the current limit, and uncovered businesses revert to their direct subscription or Free. Admin subscription counts refer to direct provider subscriptions. [Agency revenue](agency-revenue.md) handles opt-in client invoices and owner-approved reseller payouts separately from SaaS billing.

## Optional custom client domains

Use a dedicated HTTPS hostname for read-only portals. Owner pages and invoice payments stay on APP_URL. Saving a hostname in the UI requests it. Activation requires both a covered Reseller or Enterprise workspace and an operator mapping.

1. Verify domain ownership outside the app. Confirm the workspace ID from the portfolio. Point the hostname to the deployment, provision its TLS certificate and ensure the app receives the original host and HTTPS scheme. Keep session cookies host-only. Use a canonical APP_URL on a different hostname.
2. Serve the compiled static assets on the portal origin. Route only HTTPS GET requests for the client link path to Laravel on that host. Block the remaining application paths there. The app also restricts mapped hosts. Keep debug mode off.
3. In protected deployment configuration, set `CLIENT_PORTAL_DOMAINS=clients.example.com:42,accounts.example.org:87` with actual verified hostnames and workspace IDs. Do not use paths, ports or wildcards. Repeat mappings fail closed. Rebuild configuration and restart workers. Set the matching hostname in the active business's settings.
4. Confirm **Active**, issue a new link and test without an owner session. Check that the main site cannot serve that custom link and that login is unavailable on the client hostname. An unapproved mapping blocks link issuance. Loss of coverage or mapping disables custom access. Revoke links before reassigning a domain since unexpired links could resume after restoration. Clear the requested host and issue fresh links to return to the default site.

Check `vendor/bin/phpunit --filter AgencyTest` and test real DNS, certificates, proxies and provider sandbox charges separately before customer rollout.
