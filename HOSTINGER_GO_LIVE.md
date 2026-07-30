# GooseDock — Hostinger Go-Live Guide

This folder is a **drop-in production build** ready for Hostinger.
Domain: **goosedock.com**
DB: **u571561899_goosedockweb** · SMTP: **info@goosedock.com**

---

## Step 1 — Upload everything

Two paths:

### A) File Manager (browser)
1. `hpanel → Files → File Manager → public_html/`
2. Delete any existing files in `public_html/` (if redeploying)
3. Upload **all contents of this folder** (not the folder itself — its contents)

### B) FTP (faster for bulk)
- Host: `ftp.goosedock.com` (from `hpanel → Files → FTP Accounts`)
- Local: this `_hostinger_deploy/` folder
- Remote: `/public_html/`
- Drag everything → Replace All

After upload, `public_html/` should contain `index.php`, `admin/`, `agency/`, `assets/`, etc.

---

## Step 2 — Permissions

In File Manager, set:
- `uploads/` (and all subfolders) → **755** (write access for PHP)
- `logs/` → **755**

---

## Step 3 — Database

### 3a. First-time setup
phpMyAdmin → select DB `u571561899_goosedockweb` → **Import** in this order:
1. `db-migrations/001_add_status_feature.sql` *(if your base schema doesn't already include the columns)*
2. `db-migrations/002_add_payment_terms.sql`
3. `db-migrations/003_vendor_products.sql`
4. `db-migrations/004_agency_simplified_fields.sql`
5. `db-migrations/005_blogs.sql`

> If you don't have the base `schema.sql` imported yet, get it from your local
> `config/schema.sql` or the latest dev DB export.

### 3b. Wipe to fresh state (keeps admin only)
phpMyAdmin → **Import** → upload `db-migrations/WIPE_FRESH_START.sql` → Go.
Now `SELECT * FROM users` shows just the admin row.

### 3c. Create the admin (if no admin row exists yet)
1. Generate a bcrypt hash on your XAMPP terminal:
   ```bash
   php -r "echo password_hash('YOUR_PASSWORD', PASSWORD_BCRYPT, ['cost'=>12]).PHP_EOL;"
   ```
2. phpMyAdmin → SQL tab:
   ```sql
   INSERT INTO users (name, email, password_hash, role, plan_type, verified, status)
   VALUES ('GooseDock Admin', 'info@goosedock.com',
           '$2y$12$REPLACE_WITH_GENERATED_HASH', 'admin', 'premium', 1, 'active');
   ```

---

## Step 4 — DNS for email deliverability

In `hpanel → Domains → DNS Zone` for `goosedock.com`:

| Type | Name | Value |
|---|---|---|
| MX | @ | `mail.hostinger.com` (priority 0) |
| TXT (SPF) | @ | `v=spf1 include:_spf.mail.hostinger.com ~all` |
| TXT (DKIM) | `<selector>._domainkey` | (from `hpanel → Emails → Email Security → DKIM`) |
| TXT (DMARC) | `_dmarc` | `v=DMARC1; p=quarantine; rua=mailto:info@goosedock.com` |

Wait 30 min for propagation. Verify:
- https://mxtoolbox.com/spf.aspx
- https://www.mail-tester.com (target 9+/10)

---

## Step 5 — Smoke test

Visit `https://goosedock.com` and confirm:
- [ ] Homepage loads — golden eyebrow, tricolor "Made in India" badge in footer
- [ ] Header icons centered (status story / bell / blog) with tooltips on hover
- [ ] Footer contact strip shows `info@goosedock.com` and `+91 99930 99947`
- [ ] Footer Instagram + WhatsApp icons glow
- [ ] `/blogs.php` loads with side rails
- [ ] `/login.php` works → admin login succeeds
- [ ] `/admin/activity_logs.php` shows the unified feed (empty initially after wipe)
- [ ] Test agency registration → confirmation email lands in inbox (not spam)
- [ ] After registration, the new event appears in Activity Logs

---

## Step 6 — Diagnostic helper (one-shot)

If anything looks off, visit `https://goosedock.com/_diag.php` for a full readout (PHP version, file presence, DB connection, SMTP reachability, self-fetch HTTP status).

> ⚠️ **Delete `_diag.php`** from `public_html/` after you're done. It exposes server paths and DB names.

---

## Step 7 — Final cleanup before public launch

- [ ] Delete `_diag.php`
- [ ] Empty `logs/php_errors.log` (any debug noise from setup)
- [ ] Run `WIPE_FRESH_START.sql` one final time (so launch starts at row 0)
- [ ] Confirm `APP_ENV = 'production'` in `config/config.php` (already set)
- [ ] Set up automated daily DB backups in `hpanel → Files → Backups`

---

## Quick reference

| What | Where |
|---|---|
| **Login** | `https://goosedock.com/login.php` (use admin email + password) |
| **Admin panel** | `/admin/dashboard.php` |
| **Activity Logs (NEW)** | `/admin/activity_logs.php` — unified feed, filterable, CSV export |
| **Approve tenders** | `/admin/approve_tenders.php` |
| **Approve deals** | `/admin/approve_deals.php` |
| **Payment proofs** | `/admin/payment_proofs.php` |
| **Blogs CRUD** | `/admin/blogs.php` |
| **Manage status stories** | `/admin/manage_status.php` |

Need help → **info@goosedock.com**
