# Commission System Redesign — Design Spec

**Date:** 2026-06-22
**Status:** Approved (design), pending implementation plan
**Author:** SOLVETAA + Claude

## 1. Problem & Goal

The current commission flow creates the agency commission **immediately at bid-acceptance**
([api/bids.php](../../../api/bids.php) line ~85), calculated on the bid's `quoted_price`. This no
longer matches the real business process.

**New process:**
1. A bid is accepted → the deal is "done" on-platform, but **no commission is charged yet**.
2. Offline, the GooseDock team calls the client and agency and agrees everything — payment terms
   and the work **start date**.
3. Once both parties agree, an **admin records "work started"** from the admin panel and selects a
   **start date**. From that date the commission begins.
4. The commission accrues and the **agency sees a "payment due" view** on its dashboard.
5. The deal ends after the contract duration, or the admin stops it early.

## 2. Commission Model (decisions)

- **Charge basis:** `charge = rate × bid.quoted_price`.
- **Rate:** `getAgencyCommissionRate()` → **2% normal / 1% premium** (plan + premium-expiry aware).
  The rate is **locked at work-start** (an agency upgrading mid-contract does not retroactively
  change an existing deal's rate — predictable ledger).
- **Hybrid by `tender_type`:**
  - **Temporary** → a single **one-time** charge, dated the start date.
  - **Permanent** → a **monthly recurring** charge (rate × quoted_price each month) for
    `duration_months`, beginning on the start date. The **first charge lands on the start date
    itself** (month 1), then one per monthly anniversary.
- **Agency-only:** clients are never charged commission (unchanged).
- **Permanent with no `duration_months`:** recurs until the admin stops the deal (no auto-cap).

## 3. Recurrence Engine (no cron)

A function `generateDueCommissions(PDO $db, ?int $dealId = null): void`:

- Targets `accepted_deals` where `deal_status = 'running'` (optionally a single deal).
- For each deal, loads `tender_type`, `duration_months`, the accepted bid's `quoted_price`, the
  locked `rate_pct`, and `work_start_date`.
- **Temporary:** ensure exactly one `one_time` commission exists (`period_month = work_start_date`);
  then set the deal to `ended`.
- **Permanent:** compute whole months elapsed from `work_start_date` to today (month 1 = start
  date), cap at `duration_months`. For each elapsed month `i`, insert a `monthly` commission for
  `period_month = work_start_date + (i-1) months` (anchored to the start day) with `month_index = i`.
  When elapsed ≥ `duration_months`, set the deal `ended`.
- **Idempotent** via `UNIQUE(deal_id, period_month)` — safe to run on every page load.
- Runs (lazily) on: admin Commissions page load, agency dashboard load, agency commissions page load.
- Wrapped in a transaction; uses app timezone (Asia/Kolkata).

## 4. Schema Changes

**`accepted_deals`** — add:
- `deal_status ENUM('accepted','running','ended') NOT NULL DEFAULT 'accepted'`
- `work_start_date DATE NULL`
- `work_started_at DATETIME NULL`
- `work_started_by INT NULL` (admin user id)
- `rate_pct DECIMAL(5,2) NULL` (locked rate at work-start)
- `ended_at DATETIME NULL`
- `ended_by INT NULL` (NULL = auto-ended after duration; set = admin stopped early)

Existing rows default to `deal_status = 'accepted'`, `work_start_date = NULL`.

**`commissions`** — add:
- `commission_type ENUM('one_time','monthly') NOT NULL DEFAULT 'one_time'`
- `period_month DATE NULL` (billing period the charge covers; for one_time = start date)
- `month_index INT NULL` (1..duration for monthly)
- `UNIQUE KEY uniq_deal_period (deal_id, period_month)`

**Existing data:** all current `commissions` rows are **wiped** (per decision). Existing
`accepted_deals` remain and can be opted into the new flow via the Start Work action.

Migration delivered as a `db-migrations/` SQL file consistent with the repo's existing migrations.

## 5. Behaviour Changes

**[api/bids.php](../../../api/bids.php) (bid acceptance):**
- **Remove** the immediate `INSERT INTO commissions`.
- Still create the `accepted_deals` row (now `deal_status = 'accepted'`, no work-start).
- Notifications adjusted: tell admins to record work-start once parties agree offline.

## 6. UI Changes

### 6.1 Admin Deal Management page (new; repurposes the deprecated `admin/approve_deals.php` slot)
- Lists `accepted_deals`: tender, agency, client (admin sees identities), contract value, status
  (accepted / running / ended), start date, commissions-to-date (count + total).
- Actions:
  - **Start Work** — date picker (defaults today). On submit: set `deal_status='running'`,
    `work_start_date`, `work_started_at`, `work_started_by`, lock `rate_pct`; run
    `generateDueCommissions()` for the deal (creates the first charge); notify the agency.
  - **Stop / Complete** — set `deal_status='ended'`, `ended_at`, `ended_by`. No further months
    generate. Already-generated charges remain.
- Uses the established green grid table styling.
- Sidebar entry updated to point here ("Deals" / "Deal Management").

### 6.2 admin/commissions.php (ledger)
- Runs `generateDueCommissions()` on load.
- Table gains columns: **Type** (One-time / Monthly), **Period** (billing month), **Month #**
  (e.g. 3/12 for monthly).
- Keeps filters (all / pending / paid / disputed), mark-paid (sets `paid_at`), mark-disputed,
  proof upload — existing actions.
- KPI stats updated to reflect the new model. Keeps the green grid table style.

### 6.3 Agency dashboard — "Commission Due" card (new)
- Shows: **total pending** commission across the agency's deals; per-deal breakdown (tender,
  one-time/monthly, current due, status); **next due date** for running permanent deals.
- Links to a simple **agency/commissions.php** history page (full list: period, amount, status).

## 7. Edge Cases

- Re-accepting an already-accepted tender is prevented (existing guard).
- Generation is idempotent (unique key) — repeated page loads never double-charge.
- Temporary deal: single charge, then `ended`.
- Permanent deal without `duration_months`: recurs until admin stops.
- Rate locked at work-start; quoted_price fixed from the accepted bid.
- All date math in Asia/Kolkata.

## 8. Out of Scope

- No client-side commission charges.
- No automated payment collection/gateway — admin marks paid manually (as today).
- No cron; recurrence is lazy on page load.
- No retroactive rate changes on running deals.
