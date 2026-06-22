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

/** The billing-period date for month N (1-based) of a deal that started on $startYmd,
 *  clamped to the last valid day when the start day doesn't exist in the target month. */
function commissionPeriodForMonth(string $startYmd, int $monthIndex): string
{
    $base     = new DateTime($startYmd);
    $startDay = (int)$base->format('d');
    $target   = (clone $base)->modify('first day of this month')
                             ->modify('+' . ($monthIndex - 1) . ' months');
    $day      = min($startDay, (int)$target->format('t')); // 't' = days in target month
    return $target->format('Y-m-') . str_pad((string)$day, 2, '0', STR_PAD_LEFT);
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
            $period = commissionPeriodForMonth($start, $i);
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
