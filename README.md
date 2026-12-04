# pay-system (Payfa)

Off-app payment checkout with modular gateways and a sales admin CRM.

Deploy by pointing the host **document root at this repository root** (no `sysapp/` subfolder).

## What's included

- Public checkout: `pay.php`, status: `check.php`, transfer details: `transfer.php`
- Modular gateways: Squad + Fincra (one active at a time)
- Fixed admin email on all gateway payment creates
- Admin CRM at `/admin/` (overview, sales, projects, link generator, page notices, gateways, callbacks, settings)

## Deploy notes

1. Point the host document root at the **repo root**
2. Open `/admin/` → **Settings** → **Run migration** (safe/additive; will not wipe an existing DB). `sql/migration.sql` is the manual equivalent.
3. Sign in with the password from `config/app.php` (`admin_password`), then change it in Settings
4. Set Fincra keys under **Gateways** before switching active gateway to Fincra
5. Confirm **Settings → Admin email** (default `paypoint@payfa.app`)

Legacy `/app-linker` redirects to `/admin/?page=linker`.

Visiting `/` or `/pay` without valid link data shows a broken-link page (no admin redirect).

Checkout open behaviour and optional page notices are controlled in Admin → Settings / Page content.

Per-gateway callback URLs are listed under Admin → Callbacks. Account-details gateways use `/transfer/{tx}`. Status pages use `/check/{tx}` so provider redirects that append `?reference=` do not break the link.
