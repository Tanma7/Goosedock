# Commission System Redesign — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Move commission generation from bid-acceptance to an admin "work started" action, with temporary deals charged once and permanent deals charged monthly, plus an agency "payment due" view.

**Architecture:** A new pure-PHP engine (`config/commissions.php`) lazily generates commission rows from each running deal's admin-selected start date (no cron, idempotent via a unique key). Admins start/stop deals on a repurposed Deal Management page; the commissions ledger and agency dashboard call the engine on load.

**Tech Stack:** PHP 8.2, MySQL/MariaDB (PDO), procedural pages, gd-theme.css design system. No unit-test framework — pure logic is tested with a standalone PHP assertion script; everything else is verified with `php -l`, DB queries, and authenticated `curl` renders.

## Global Constraints

- DB: local `goosedock`, MySQL :3306, user `root`, no password. App at http://localhost:8081.
- Commission rate via `getAgencyCommissionRate(int $agencyUserId): float` ([config/auth.php:264](../../../config/auth.php#L264)) → 0.02 normal / 0.01 premium. Locked at work-start.
- Charge = `rate × bids.quoted_price`. Agency-only (`payer_type='agency'`).
- Temporary tender → one-time charge; permanent → monthly for `duration_months` (0/NULL = until stopped). First charge on the start date itself.
- All dates in app timezone (Asia/Kolkata, already set in config.php).
- Verifying auth pages: mint a session in a temp `_verify_login.php` (see Task 8), curl with a cookie jar, delete the temp file. CLI scripts must set `$_SERVER['HTTP_HOST']='localhost'` BEFORE requiring config, or use raw `mysql` for SQL.
- Spec: [docs/superpowers/specs/2026-06-22-commission-system-redesign-design.md](../specs/2026-06-22-commission-system-redesign-design.md).

---

## File Structure

- **Create** `db-migrations/010_commission_redesign.sql` — schema changes + wipe old commissions.
- **Create** `config/commissions.php` — the engine: `commissionMonthsElapsed`, `generateDueCommissions`, `startDealWork`, `markDealEnded`, `agencyCommissionSummary`.
- **Create** `tests/commission_engine_test.php` — standalone assertion test for `commissionMonthsElapsed`.
- **Modify** `api/bids.php` — remove the accept-time commission INSERT.
- **Rewrite** `admin/approve_deals.php` — Deal Management page (list + Start Work / Stop actions).
- **Modify** `admin/includes/sidebar.php` — point "Deals" nav at the new page; recount.
- **Modify** `admin/commissions.php` — run engine on load; add Type / Period / Month columns.
- **Modify** `agency/dashboard.php` — run engine; add "Commission Due" card.
- **Create** `agency/commissions.php` — agency commission history page.
- **Modify** `agency/includes/sidebar.php` — add "Commissions" nav link.

---

## Task 1: Database migration

**Files:**
- Create: `db-migrations/010_commission_redesign.sql`

**Interfaces:**
- Produces: `accepted_deals` columns `deal_status, work_start_date, work_started_at, work_started_by, rate_pct, ended_at, ended_by`; `commissions` columns `commission_type, period_month, month_index` + `UNIQUE(deal_id, period_month)`.

- [ ] **Step 1: Write the migration file**

```sql
-- 010_commission_redesign.sql — Commission system redesign (2026-06-22)
-- accepted_deals: deal lifecycle + admin work-start fields
ALTER TABLE `accepted_deals`
  ADD COLUMN `deal_status` ENUM('accepted','running','ended') NOT NULL DEFAULT 'accepted' AFTER `agency_id`,
  ADD COLUMN `work_start_date` DATE NULL AFTER `deal_status`,
  ADD COLUMN `work_started_at` DATETIME NULL AFTER `work_start_date`,
  ADD COLUMN `work_started_by` INT NULL AFTER `work_started_at`,
  ADD COLUMN `rate_pct` DECIMAL(5,2) NULL AFTER `work_started_by`,
  ADD COLUMN `ended_at` DATETIME NULL AFTER `rate_pct`,
  ADD COLUMN `ended_by` INT NULL AFTER `ended_at`;

-- Wipe old commission rows (redesign decision: rebuild under new flow)
DELETE FROM `commissions`;

-- commissions: type / billing period / month index + idempotency key
ALTER TABLE `commissions`
  ADD COLUMN `commission_type` ENUM('one_time','monthly') NOT NULL DEFAULT 'one_time' AFTER `rate_pct`,
  ADD COLUMN `period_month` DATE NULL AFTER `commission_type`,
  ADD COLUMN `month_index` INT NULL AFTER `period_month`,
  ADD UNIQUE KEY `uniq_deal_period` (`deal_id`, `period_month`);
```

- [ ] **Step 2: Apply it (raw mysql avoids the CLI=production gotcha)**

Run: `mysql -uroot goosedock < db-migrations/010_commission_redesign.sql`
Expected: no output, exit 0.

- [ ] **Step 3: Verify schema**

Run: `mysql -uroot goosedock -e "SHOW COLUMNS FROM accepted_deals; SHOW COLUMNS FROM commissions; SHOW INDEX FROM commissions WHERE Key_name='uniq_deal_period';"`
Expected: new columns present on both tables; `uniq_deal_period` index listed; `SELECT COUNT(*) FROM commissions` → 0.

- [ ] **Step 4: Commit**

```bash
git add db-migrations/010_commission_redesign.sql
git commit -m "feat(db): commission redesign schema + wipe old commissions"
```

---

## Task 2: Commission engine + test

**Files:**
- Create: `config/commissions.php`
- Test: `tests/commission_engine_test.php`

**Interfaces:**
- Consumes: `getDB()`, `getAgencyCommissionRate()` from `config/auth.php`; Task 1 columns.
- Produces:
  - `commissionMonthsElapsed(string $startYmd, string $todayYmd): int`
  - `generateDueCommissions(PDO $db, ?int $dealId = null): void`
  - `startDealWork(PDO $db, int $dealId, string $startDate, int $adminId): void`
  - `markDealEnded(PDO $db, int $dealId, ?int $adminId): void`
  - `agencyCommissionSummary(PDO $db, int $agencyId): array` → `['pending_total'=>float,'paid_total'=>float,'pending_count'=>int]`

- [ ] **Step 1: Write the failing test for the month-count helper**

```php
<?php
// tests/commission_engine_test.php — run: php tests/commission_engine_test.php
$_SERVER['HTTP_HOST'] = 'localhost';
require __DIR__ . '/../config/commissions.php';

$fail = 0;
function check($label, $got, $exp) {
    global $fail;
    if ($got === $exp) { echo "PASS  $label\n"; }
    else { echo "FAIL  $label — got $got, expected $exp\n"; $GLOBALS['fail']++; }
}

// First charge lands ON the start date (month 1)
check('same day = 1',        commissionMonthsElapsed('2026-06-15','2026-06-15'), 1);
// Before start = 0
check('before start = 0',    commissionMonthsElapsed('2026-06-15','2026-06-10'), 0);
// Day before first anniversary still month 1
check('29 days = 1',         commissionMonthsElapsed('2026-06-15','2026-07-14'), 1);
// On the monthly anniversary = month 2
check('1 month = 2',         commissionMonthsElapsed('2026-06-15','2026-07-15'), 2);
// Multi-month
check('1 yr = 13',           commissionMonthsElapsed('2026-06-15','2027-06-15'), 13);

echo $fail ? "\n$fail FAILED\n" : "\nALL PASS\n";
exit($fail ? 1 : 0);
```

- [ ] **Step 2: Run it to confirm it fails (file not found yet)**

Run: `php tests/commission_engine_test.php`
Expected: FAIL — `require` error, `config/commissions.php` does not exist.

- [ ] **Step 3: Write `config/commissions.php`**

```php
<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php'; // getDB(), getAgencyCommissionRate(), constants

/**
 * Whole months elapsed since $startYmd as of $todayYmd, INCLUSIVE of the
 * start month (start date itself = 1). Never negative.
 */
function commissionMonthsElapsed(string $startYmd, string $todayYmd): int
{
    $s = new DateTime($startYmd);
    $t = new DateTime($todayYmd);
    if ($t < $s) return 0;
    $d = $s->diff($t);
    return $d->y * 12 + $d->m + 1;
}

/** INSERT IGNORE — idempotent via UNIQUE(deal_id, period_month). */
function insertCommissionIfAbsent(PDO $db, int $dealId, int $agencyId, float $amount,
                                  float $ratePct, string $type, string $period, int $monthIndex): void
{
    $db->prepare(
        "INSERT IGNORE INTO commissions
           (deal_id, payer_type, payer_id, agency_id, amount, rate_pct, status,
            commission_type, period_month, month_index, created_at)
         VALUES (?, 'agency', ?, ?, ?, ?, 'pending', ?, ?, ?, NOW())"
    )->execute([$dealId, $agencyId, $agencyId, $amount, $ratePct, $type, $period, $monthIndex]);
}

/** Set a running deal to ended (auto when $adminId is null). */
function markDealEnded(PDO $db, int $dealId, ?int $adminId): void
{
    $db->prepare(
        "UPDATE accepted_deals SET deal_status='ended', ended_at=NOW(), ended_by=?
         WHERE id=? AND deal_status='running'"
    )->execute([$adminId, $dealId]);
}

/**
 * Generate any due commission rows for running deals (all, or one $dealId).
 * Idempotent — safe to call on every page load.
 */
function generateDueCommissions(PDO $db, ?int $dealId = null): void
{
    $sql = "SELECT d.id, d.agency_id, d.work_start_date, d.rate_pct,
                   t.tender_type, t.duration_months, b.quoted_price
            FROM accepted_deals d
            JOIN tenders t ON t.id = d.tender_id
            JOIN bids   b ON b.id = d.bid_id
            WHERE d.deal_status='running' AND d.work_start_date IS NOT NULL";
    $params = [];
    if ($dealId !== null) { $sql .= " AND d.id = ?"; $params[] = $dealId; }
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $today = date('Y-m-d');

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $d) {
        $ratePct = (float)$d['rate_pct'];
        $charge  = round((float)$d['quoted_price'] * $ratePct / 100.0, 2);
        $start   = (string)$d['work_start_date'];

        if ($d['tender_type'] === 'temporary') {
            insertCommissionIfAbsent($db, (int)$d['id'], (int)$d['agency_id'], $charge, $ratePct, 'one_time', $start, 1);
            markDealEnded($db, (int)$d['id'], null);
            continue;
        }

        $elapsed = commissionMonthsElapsed($start, $today);
        $dur     = (int)$d['duration_months'];
        $cap     = $dur > 0 ? min($elapsed, $dur) : $elapsed;
        for ($i = 1; $i <= $cap; $i++) {
            $period = (new DateTime($start))->modify('+' . ($i - 1) . ' months')->format('Y-m-d');
            insertCommissionIfAbsent($db, (int)$d['id'], (int)$d['agency_id'], $charge, $ratePct, 'monthly', $period, $i);
        }
        if ($dur > 0 && $elapsed >= $dur) {
            markDealEnded($db, (int)$d['id'], null);
        }
    }
}

/** Admin marks a deal's work started; locks rate; generates first charge(s). */
function startDealWork(PDO $db, int $dealId, string $startDate, int $adminId): void
{
    $row = $db->prepare("SELECT agency_id FROM accepted_deals WHERE id=? AND deal_status='accepted'");
    $row->execute([$dealId]);
    $deal = $row->fetch(PDO::FETCH_ASSOC);
    if (!$deal) throw new RuntimeException('Deal not found or already started.');

    $ratePct = getAgencyCommissionRate((int)$deal['agency_id']) * 100;
    $db->prepare(
        "UPDATE accepted_deals
         SET deal_status='running', work_start_date=?, work_started_at=NOW(),
             work_started_by=?, rate_pct=?
         WHERE id=? AND deal_status='accepted'"
    )->execute([$startDate, $adminId, $ratePct, $dealId]);

    generateDueCommissions($db, $dealId);
}

/** Summary of an agency's commission position. */
function agencyCommissionSummary(PDO $db, int $agencyId): array
{
    $q = $db->prepare(
        "SELECT
            COALESCE(SUM(CASE WHEN status='pending' THEN amount END),0) AS pending_total,
            COALESCE(SUM(CASE WHEN status='paid'    THEN amount END),0) AS paid_total,
            SUM(status='pending') AS pending_count
         FROM commissions WHERE agency_id=?"
    );
    $q->execute([$agencyId]);
    $r = $q->fetch(PDO::FETCH_ASSOC) ?: [];
    return [
        'pending_total' => (float)($r['pending_total'] ?? 0),
        'paid_total'    => (float)($r['paid_total'] ?? 0),
        'pending_count' => (int)($r['pending_count'] ?? 0),
    ];
}
```

- [ ] **Step 4: Run the test to confirm it passes**

Run: `php tests/commission_engine_test.php`
Expected: all 5 PASS, "ALL PASS", exit 0.

- [ ] **Step 5: Lint**

Run: `php -l config/commissions.php`
Expected: "No syntax errors detected".

- [ ] **Step 6: Commit**

```bash
git add config/commissions.php tests/commission_engine_test.php
git commit -m "feat(commissions): lazy generation engine + start/stop helpers + tests"
```

---

## Task 3: Stop creating commission at bid-acceptance

**Files:**
- Modify: `api/bids.php` (the accept branch, around lines 84-86)

**Interfaces:**
- Consumes: nothing new.
- Produces: bid acceptance now creates only the `accepted_deals` row (`deal_status` defaults to `'accepted'`); no commission row.

- [ ] **Step 1: Remove the commission INSERT**

Delete these lines in [api/bids.php](../../../api/bids.php) (the block at ~84-86):

```php
    // Commission row — only the agency pays the platform
    $db->prepare("INSERT INTO commissions (deal_id, payer_type, payer_id, amount, rate_pct) VALUES (?, 'agency', ?, ?, ?)")
       ->execute([$dealId, $agencyId, $contractValue * $agencyCommRate, $agencyRatePct]);
```

Leave the `accepted_deals` INSERT, tender/bid status updates, and notifications intact. (The `$agencyCommRate`/`$agencyRatePct` vars above may now be unused — leave them; harmless. Optionally update the admin notification link to `/admin/approve_deals.php`.)

- [ ] **Step 2: Lint**

Run: `php -l api/bids.php`
Expected: "No syntax errors detected".

- [ ] **Step 3: Verify no commission is created on accept (DB check)**

Run: `mysql -uroot goosedock -e "SELECT COUNT(*) FROM commissions;"` immediately is unchanged by lint; functional check happens in Task 8 end-to-end. For now confirm the INSERT string is gone:
Run: `grep -c "INSERT INTO commissions" api/bids.php`
Expected: `0`.

- [ ] **Step 4: Commit**

```bash
git add api/bids.php
git commit -m "refactor(bids): no commission at acceptance (moved to admin work-start)"
```

---

## Task 4: Admin Deal Management page + sidebar

**Files:**
- Rewrite: `admin/approve_deals.php`
- Modify: `admin/includes/sidebar.php`

**Interfaces:**
- Consumes: `startDealWork()`, `markDealEnded()`, `generateDueCommissions()` from Task 2; `csrfField()`/`verifyCsrf()` and `requireRole('admin')` from auth.
- Produces: an admin page that lists deals and POSTs `action=start_work` (with `deal_id`, `start_date`) and `action=stop_deal` (with `deal_id`).

- [ ] **Step 1: Write the page**

Rewrite [admin/approve_deals.php](../../../admin/approve_deals.php) as a Deal Management page. Top of file (PHP):

```php
<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/commissions.php';
requireRole('admin');
$db = getDB();
$activeNav = 'deals';

// POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $dealId = (int)($_POST['deal_id'] ?? 0);
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'start_work') {
            $start = $_POST['start_date'] ?? date('Y-m-d');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start)) throw new RuntimeException('Invalid start date.');
            startDealWork($db, $dealId, $start, (int)currentUserId());
            setFlash('success', 'Work started — commission billing has begun.');
        } elseif ($action === 'stop_deal') {
            markDealEnded($db, $dealId, (int)currentUserId());
            setFlash('success', 'Deal marked completed — no further commissions will generate.');
        }
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
    }
    redirect('admin/approve_deals.php');
}

// Catch up any due commissions, then list deals
generateDueCommissions($db);
$deals = $db->query(
    "SELECT d.id, d.deal_status, d.work_start_date, d.rate_pct, d.created_at,
            t.public_id AS tender_pid, t.title, t.tender_type, t.duration_months,
            b.quoted_price, b.public_id AS bid_pid,
            au.name AS agency_name, cu.name AS client_name,
            (SELECT COUNT(*) FROM commissions c WHERE c.deal_id=d.id) AS comm_count,
            (SELECT COALESCE(SUM(amount),0) FROM commissions c WHERE c.deal_id=d.id) AS comm_total
     FROM accepted_deals d
     JOIN tenders t ON t.id=d.tender_id
     JOIN bids   b ON b.id=d.bid_id
     JOIN users au ON au.id=d.agency_id
     JOIN users cu ON cu.id=d.client_id
     ORDER BY FIELD(d.deal_status,'accepted','running','ended'), d.created_at DESC"
)->fetchAll(PDO::FETCH_ASSOC);
$flash = getFlash();
```

Then the HTML: reuse the admin shell + sidebar + topbar pattern from [admin/all_clients.php](../../../admin/all_clients.php) and render a `class="dir-rows grid"` table (include `admin/includes/directory_css.php`) with columns: **Deal, Tender, Type, Agency, Client, Contract Value, Status, Start Date, Commissions, Actions**. Each row:
- Status as a pill (`accepted`/`running`/`ended`).
- For `accepted` deals: an inline POST form with `<input type="date" name="start_date" value="<?= date('Y-m-d') ?>">` + a "Start Work" submit (`name=action value=start_work`, hidden `deal_id`, `csrfField()`).
- For `running` deals: a "Stop / Complete" submit (`action=stop_deal`) with `onclick="return confirm(...)"`, plus show next-due hint.
- For `ended`: show "—".
- Commissions column shows `comm_count` + ₹`comm_total`.

Use exactly the markup conventions from [admin/all_agencies.php](../../../admin/all_agencies.php) (topbar via `dirTopbar()`, `class="dir-rows grid"`, `.action-btn`, `.pill`).

- [ ] **Step 2: Update the sidebar**

In [admin/includes/sidebar.php](../../../admin/includes/sidebar.php): change the deals counter (line ~10) to count startable deals:

```php
$_pendingDeals = (int)$_adb->query("SELECT COUNT(*) FROM accepted_deals WHERE deal_status='accepted'")->fetchColumn();
```

Ensure there's a nav link to `admin/approve_deals.php` labelled "Deals" with `$_activeNav === 'deals'` active state and the `$_pendingDeals` badge (mirror the existing Tender Approvals link markup). If a deals link already exists pointing elsewhere, repoint it here.

- [ ] **Step 3: Lint**

Run: `php -l admin/approve_deals.php && php -l admin/includes/sidebar.php`
Expected: "No syntax errors detected" for both.

- [ ] **Step 4: Render check (authenticated — see Task 8 helper)**

Mint admin session, then:
Run: `curl -s -b "$J" -H "Host: localhost:8081" "http://127.0.0.1:8081/admin/approve_deals.php" -o /tmp/deals.html -w "%{http_code}\n"`
Expected: `200`, and `grep -c 'class="dir-rows grid"' /tmp/deals.html` → ≥1.

- [ ] **Step 5: Commit**

```bash
git add admin/approve_deals.php admin/includes/sidebar.php
git commit -m "feat(admin): Deal Management page — start/stop work, drives commissions"
```

---

## Task 5: Commissions ledger — engine on load + new columns

**Files:**
- Modify: `admin/commissions.php`

**Interfaces:**
- Consumes: `generateDueCommissions()`; new `commissions` columns.
- Produces: ledger reflecting type/period/month; CSV unchanged in shape aside from new columns.

- [ ] **Step 1: Call the engine on load**

Near the top of [admin/commissions.php](../../../admin/commissions.php) (after `requireRole`/`$db` setup, before the SELECT at line ~15), add:

```php
require_once __DIR__ . '/../config/commissions.php';
generateDueCommissions($db);
```

- [ ] **Step 2: Add the new columns to the displayed query**

The main SELECT already does `c.*` (line ~15) so `commission_type`, `period_month`, `month_index` are already fetched — no query change needed.

- [ ] **Step 3: Add table headers**

In the `<thead>` (lines ~393-403), insert after `<th>Rate</th>`:

```php
                <th>Type</th>
                <th>Period</th>
```

- [ ] **Step 4: Add the matching cells**

In the row `<?php foreach ($commissions as $c): ?>` block, after the Rate `<td>`, add:

```php
                <td><?= $c['commission_type'] === 'monthly'
                        ? 'Monthly' . ($c['month_index'] ? ' · #' . (int)$c['month_index'] : '')
                        : 'One-time' ?></td>
                <td><?= $c['period_month'] ? date('M Y', strtotime($c['period_month'])) : '—' ?></td>
```

- [ ] **Step 5: Add the same two fields to the CSV export**

In the CSV `foreach ($commissions as $c)` block (lines ~44-51), add `$c['commission_type']` and `$c['period_month']` to the row array, and add `'Type','Period'` to the CSV header row.

- [ ] **Step 6: Lint + render**

Run: `php -l admin/commissions.php`
Expected: "No syntax errors detected".
Then (authenticated) curl `admin/commissions.php` → expect `200` and `grep -c 'Monthly\|One-time' /tmp/comm.html` ≥ 1 after Task 8 seeds a running deal.

- [ ] **Step 7: Commit**

```bash
git add admin/commissions.php
git commit -m "feat(admin): commissions ledger shows type/period + runs generator on load"
```

---

## Task 6: Agency dashboard "Commission Due" card

**Files:**
- Modify: `agency/dashboard.php`

**Interfaces:**
- Consumes: `generateDueCommissions()`, `agencyCommissionSummary()`.
- Produces: a visible due-summary card for the logged-in agency.

- [ ] **Step 1: Compute the data**

Near the top of [agency/dashboard.php](../../../agency/dashboard.php) (after auth + `$db`), add:

```php
require_once __DIR__ . '/../config/commissions.php';
generateDueCommissions($db);
$commSummary = agencyCommissionSummary($db, (int)currentUserId());
$commDue = $db->prepare(
    "SELECT c.amount, c.status, c.period_month, c.commission_type, c.month_index,
            t.title, t.public_id AS tender_pid
     FROM commissions c
     JOIN accepted_deals d ON d.id=c.deal_id
     JOIN tenders t ON t.id=d.tender_id
     WHERE c.agency_id=? AND c.status='pending'
     ORDER BY c.period_month ASC LIMIT 8"
);
$commDue->execute([(int)currentUserId()]);
$commDueRows = $commDue->fetchAll(PDO::FETCH_ASSOC);
```

- [ ] **Step 2: Render the card**

In the dashboard body, add a card (match the page's existing card markup/classes) showing:
- Headline: `₹<?= number_format($commSummary['pending_total']) ?>` "Commission Due" + `<?= $commSummary['pending_count'] ?> pending`.
- A compact list of `$commDueRows`: tender title, `Monthly · #i` or `One-time`, period `date('M Y', ...)`, amount.
- A "View all" link to `agency/commissions.php` (Task 7).
- If `pending_count === 0`, show an "All settled" empty state.

Use the agency portal's existing card classes (inspect a sibling card in the same file and mirror it).

- [ ] **Step 3: Lint + render**

Run: `php -l agency/dashboard.php`
Then (authenticated as the agency that has a running deal) curl `agency/dashboard.php` → `200`, `grep -c "Commission Due" /tmp/agdash.html` ≥ 1.

- [ ] **Step 4: Commit**

```bash
git add agency/dashboard.php
git commit -m "feat(agency): Commission Due card on dashboard"
```

---

## Task 7: Agency commissions history page + nav

**Files:**
- Create: `agency/commissions.php`
- Modify: `agency/includes/sidebar.php`

**Interfaces:**
- Consumes: `generateDueCommissions()`; agency session.
- Produces: `agency/commissions.php` listing the agency's commissions.

- [ ] **Step 1: Write the page**

Create [agency/commissions.php](../../../agency/commissions.php) mirroring the structure of another agency page (e.g. `agency/my_bids.php`): auth + `requireRole('agency')`, `$activeNav='commissions'`, include the agency sidebar, then:

```php
require_once __DIR__ . '/../config/commissions.php';
generateDueCommissions($db);
$rows = $db->prepare(
    "SELECT c.amount, c.rate_pct, c.status, c.commission_type, c.period_month, c.month_index, c.created_at,
            t.title, t.public_id AS tender_pid
     FROM commissions c
     JOIN accepted_deals d ON d.id=c.deal_id
     JOIN tenders t ON t.id=d.tender_id
     WHERE c.agency_id=?
     ORDER BY c.period_month DESC, c.created_at DESC"
);
$rows->execute([(int)currentUserId()]);
$rows = $rows->fetchAll(PDO::FETCH_ASSOC);
```

Render a table (Tender, Type, Period, Amount, Rate, Status) with the green grid styling used elsewhere in the agency portal, plus a top summary using `agencyCommissionSummary()`.

- [ ] **Step 2: Add the nav link**

In [agency/includes/sidebar.php](../../../agency/includes/sidebar.php), add a nav `<li>` under the Menu section (mirror the dashboard link at line ~132) pointing to `agency/commissions.php`, label "Commissions", icon `percent`, active when `$_activeNav === 'commissions'`.

- [ ] **Step 3: Lint + render**

Run: `php -l agency/commissions.php && php -l agency/includes/sidebar.php`
Then (authenticated agency) curl `agency/commissions.php` → `200`.

- [ ] **Step 4: Commit**

```bash
git add agency/commissions.php agency/includes/sidebar.php
git commit -m "feat(agency): commission history page + nav link"
```

---

## Task 8: End-to-end verification

**Files:** none (verification only)

- [ ] **Step 1: Create the temp session helper**

```bash
cat > _verify_login.php <<'PHP'
<?php
require_once __DIR__.'/config/auth.php'; require_once __DIR__.'/config/db.php';
$role=$argv[1]??'admin'; $email=$argv[2]??null;
$sql="SELECT * FROM users WHERE role=?".($email?" AND email=?":"")." ORDER BY id LIMIT 1";
$st=getDB()->prepare($sql); $st->execute($email?[$role,$email]:[$role]);
loginUser($st->fetch()); echo session_id();
PHP
```
(Run via wrapper so it hits local DB — these cur(l) calls set `Host: localhost:8081` which makes config pick local automatically.)

- [ ] **Step 2: Drive the full flow**

1. Find an `accepted` deal (or accept a bid in the UI). Confirm `mysql -uroot goosedock -e "SELECT COUNT(*) FROM commissions"` is 0 for it.
2. As admin, POST Start Work with `start_date` = today on that deal (via the page or curl with CSRF). Confirm `accepted_deals.deal_status='running'`, `work_start_date` set, `rate_pct` locked.
3. Confirm a commission row now exists: temporary → 1 `one_time` row + deal `ended`; permanent → 1 `monthly` row (`month_index=1`).
4. Backdate a permanent deal's `work_start_date` 3 months in DB, reload `admin/commissions.php`, confirm 4 monthly rows now exist (months 1-4), none duplicated on a second reload (idempotency).
5. As that agency, load `agency/dashboard.php` → "Commission Due" shows the pending total; `agency/commissions.php` lists the rows.
6. Admin "Stop / Complete" a running deal → `deal_status='ended'`; reloading does not add new months.

- [ ] **Step 3: Clean up**

Run: `rm -f _verify_login.php`
Expected: temp file removed (never commit it).

- [ ] **Step 4: Final commit (if any verification fixups were needed)**

```bash
git add -A && git commit -m "test: verify commission redesign end-to-end"
```

---

## Self-Review notes

- **Spec coverage:** §2 model → Tasks 1-2; §3 engine → Task 2; §4 schema → Task 1; §5 bids behaviour → Task 3; §6.1 admin page → Task 4; §6.2 ledger → Task 5; §6.3 agency card → Task 6 + history page Task 7; §7 edge cases (idempotency, temporary one-shot, no-duration, locked rate) → covered in Task 2 engine + Task 8 verification.
- **Idempotency** rests on the `UNIQUE(deal_id, period_month)` key (Task 1) + `INSERT IGNORE` (Task 2) — verified in Task 8 step 2.4.
- **Names consistent** across tasks: `generateDueCommissions`, `startDealWork`, `markDealEnded`, `agencyCommissionSummary`, `commissionMonthsElapsed`.
- **Git note:** this repo's git state is unusual (tracked files showed as deleted; an untracked file failed `git checkout`). Per-task commits target only the named files with `git add <paths>`; if a commit behaves unexpectedly, stop and report rather than `git add -A`.
