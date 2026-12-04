# Payfa pay-system

Off-app payment checkout with modular gateways and a sales admin CRM.

## What's included

- Public checkout: `pay.php`, status: `check.php`
- Modular gateways: Squad + Fincra (one active at a time)
- Fixed admin email on all gateway payment creates
- Admin CRM at `/admin/` (overview, sales, projects, link generator, page notices, gateways, settings)

## Deploy notes

1. Point the host document root at `sysapp/`
2. Run `sql/migration.sql` (or let the app auto-create `settings` + add columns when DB user allows ALTER)
3. Open `/admin/` and sign in with the password from `config/app.php` (`admin_password`)
4. Set Fincra keys under **Gateways** before switching active gateway to Fincra
5. Confirm **Settings → Admin email** (default `paypoint@payfa.app`)

Legacy `/app-linker` redirects to `/admin/?page=linker`.
