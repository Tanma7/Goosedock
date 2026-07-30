<?php
/**
 * Helper functions for tender deadline validation
 * Deadlines stored as DATETIME in IST timezone (Asia/Kolkata)
 * Maintains backwards compatibility with legacy DATE format
 */

declare(strict_types=1);

/**
 * Check if a tender deadline has passed (DATETIME aware)
 * @param string|null $deadlineStr DATETIME or DATE string
 * @return bool true if deadline has passed (current time is after deadline)
 */
function isTenderExpired(?string $deadlineStr): bool {
    if (!$deadlineStr) return true;

    try {
        // Assume IST timezone for all deadline comparisons
        $tz = new DateTimeZone('Asia/Kolkata');

        // Parse deadline - handles both DATETIME and DATE formats
        $deadlineTime = DateTime::createFromFormat('Y-m-d H:i:s', $deadlineStr, $tz);
        if (!$deadlineTime) {
            // Try DATE format (YYYY-MM-DD) - set to end of day
            $deadlineTime = DateTime::createFromFormat('Y-m-d', $deadlineStr, $tz);
            if ($deadlineTime) {
                $deadlineTime->setTime(23, 59, 59);
            }
        }
        if (!$deadlineTime) return true; // Invalid format = expired

        $now = new DateTime('now', $tz);
        return $now > $deadlineTime;
    } catch (Throwable $e) {
        return true; // Error = treat as expired (safe fail)
    }
}

/**
 * Check if tender deadline is TODAY (bid window closes at end of day)
 * @param string|null $deadlineStr DATETIME or DATE string
 * @return bool true if today is the deadline date
 */
function isTenderDeadlineToday(?string $deadlineStr): bool {
    if (!$deadlineStr) return false;

    try {
        $tz = new DateTimeZone('Asia/Kolkata');
        $deadlineTime = DateTime::createFromFormat('Y-m-d H:i:s', $deadlineStr, $tz);
        if (!$deadlineTime) {
            $deadlineTime = DateTime::createFromFormat('Y-m-d', $deadlineStr, $tz);
        }
        if (!$deadlineTime) return false;

        $now = new DateTime('now', $tz);
        return $now->format('Y-m-d') === $deadlineTime->format('Y-m-d');
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Check if tender deadline is in the future (not yet reached)
 * @param string|null $deadlineStr DATETIME or DATE string
 * @return bool true if deadline is in the future
 */
function isTenderActive(?string $deadlineStr): bool {
    return !isTenderExpired($deadlineStr);
}

/**
 * Get seconds remaining until tender deadline
 * @param string|null $deadlineStr DATETIME or DATE string
 * @return int number of seconds remaining (negative if expired)
 */
function secondsUntilDeadline(?string $deadlineStr): int {
    if (!$deadlineStr) return -1;

    try {
        $tz = new DateTimeZone('Asia/Kolkata');
        $deadlineTime = DateTime::createFromFormat('Y-m-d H:i:s', $deadlineStr, $tz);
        if (!$deadlineTime) {
            $deadlineTime = DateTime::createFromFormat('Y-m-d', $deadlineStr, $tz);
            if ($deadlineTime) {
                $deadlineTime->setTime(23, 59, 59);
            }
        }
        if (!$deadlineTime) return -1;

        $now = new DateTime('now', $tz);
        return (int)($deadlineTime->getTimestamp() - $now->getTimestamp());
    } catch (Throwable $e) {
        return -1;
    }
}

/**
 * Get days remaining until tender deadline
 * @param string|null $deadlineStr DATETIME or DATE string
 * @return int number of days remaining (negative if expired)
 */
function daysUntilDeadline(?string $deadlineStr): int {
    $seconds = secondsUntilDeadline($deadlineStr);
    return (int)ceil($seconds / 86400);
}

/**
 * Get deadline status label for display
 * @param string|null $deadlineStr DATETIME or DATE string
 * @return string status label ('Deadline Passed', 'Today', or 'N days left')
 */
function getDeadlineStatus(?string $deadlineStr): string {
    if (isTenderExpired($deadlineStr)) {
        return 'Deadline Passed';
    }

    $daysLeft = daysUntilDeadline($deadlineStr);

    if ($daysLeft <= 0) {
        return 'Today';
    } elseif ($daysLeft === 1) {
        return '1 day left';
    } else {
        return "{$daysLeft} days left";
    }
}

/**
 * Get CSS urgency class for deadline display
 * @param string|null $deadlineStr DATETIME or DATE string
 * @return string CSS class ('expired', 'urgent', 'hot', 'warm', or 'cool')
 */
function getDeadlineUrgencyClass(?string $deadlineStr): string {
    if (isTenderExpired($deadlineStr)) {
        return 'expired';
    }

    $daysLeft = daysUntilDeadline($deadlineStr);

    if ($daysLeft <= 1) {
        return 'urgent';
    } elseif ($daysLeft <= 3) {
        return 'hot';
    } elseif ($daysLeft <= 7) {
        return 'warm';
    } else {
        return 'cool';
    }
}

/**
 * Get formatted deadline string for display (date + time if available)
 * @param string|null $deadlineStr DATETIME or DATE string
 * @return string formatted deadline (e.g., "20 May 2026 · 11:59 PM" or "20 May 2026")
 */
function formatDeadlineDisplay(?string $deadlineStr): string {
    if (!$deadlineStr) return '—';

    try {
        $tz = new DateTimeZone('Asia/Kolkata');
        $deadlineTime = DateTime::createFromFormat('Y-m-d H:i:s', $deadlineStr, $tz);
        if ($deadlineTime) {
            // Has time component
            return $deadlineTime->format('d M Y') . ' · ' . $deadlineTime->format('g:i A');
        }

        $deadlineTime = DateTime::createFromFormat('Y-m-d', $deadlineStr, $tz);
        if ($deadlineTime) {
            // Date only
            return $deadlineTime->format('d M Y');
        }
    } catch (Throwable $e) {}

    return '—';
}

/**
 * Format budget for display. If min == max, display as single value.
 * @param float|int|string $min Minimum budget value
 * @param float|int|string $max Maximum budget value
 * @param bool $includeSymbol Whether to prepend the rupee symbol
 * @return string Formatted budget string (e.g. '₹30,000' or '₹20,000–₹30,000')
 */
function formatBudgetRange($min, $max, bool $includeSymbol = true): string {
    $minVal = (float)$min;
    $maxVal = (float)$max;
    $sym = $includeSymbol ? '₹' : '';
    
    if ($minVal === $maxVal) {
        return $sym . number_format($minVal);
    }
    return $sym . number_format($minVal) . '–' . $sym . number_format($maxVal);
}

/**
 * Format budget for display in Lakhs. If min == max, display as single value.
 * @param float|int|string $min Minimum budget value
 * @param float|int|string $max Maximum budget value
 * @param bool $includeSymbol Whether to prepend the rupee symbol
 * @return string Formatted budget string in Lakhs (e.g. '₹1.5L' or '₹1.5L–₹2.0L')
 */
function formatBudgetRangeLakhs($min, $max, bool $includeSymbol = true): string {
    $minVal = (float)$min;
    $maxVal = (float)$max;
    $sym = $includeSymbol ? '₹' : '';
    
    if ($minVal === $maxVal) {
        return $sym . number_format($minVal / 100000, 1) . 'L';
    }
    return $sym . number_format($minVal / 100000, 1) . 'L–' . $sym . number_format($maxVal / 100000, 1) . 'L';
}

/**
 * Calculates the effective total bid amount including platform commission and optional GST.
 *
 * @param float|int|string $quoted_price   The base quoted price.
 * @param int|null         $gst_inclusive  1 if 18% GST should be added on top, 0/null otherwise.
 * @param float            $commissionRate Commission as a decimal fraction (0.01 = 1%, 0.02 = 2%).
 *                                         Pass getAgencyCommissionRate($uid) for accurate per-agency
 *                                         rates; defaults to 2% (Normal plan) for backward compat.
 * @return float The effective total amount.
 */
function calculateEffectiveBidTotal($quoted_price, $gst_inclusive = 0, float $commissionRate = 0.02): float {
    $q      = (float)$quoted_price;
    $gstAdd = (int)$gst_inclusive === 1 ? 1 : 0;

    $gqAmt = $q * 0.18 * $gstAdd;
    $c     = $q * $commissionRate;
    $gc    = $c * 0.18 * $gstAdd;

    return $q + $gqAmt + $c + $gc;
}

/**
 * Parse a tender's `special_req` meta string into structured tender details.
 * Single source of truth used by the admin approval page AND the agency-facing
 * tender pages so the two never drift.
 *
 * Meta format (generated in api/tenders.php):
 *   [Tender-type label] · Food/Stay · GST label
 *   Schedule (N rows, G total guards):
 *    · Row 1: 7 guards × ₹800/day × 14 days (8h shift, 09:00 AM-05:00 PM) [2026-06-17 to 2026-06-30] = ₹78,400
 *    · Row 2: ... [Open-ended · monthly] = ₹84,000 /mo
 *   Total: ₹259,600
 *
 * @return array{
 *   tag:string, chips:string[], scheduleHead:string,
 *   rows:array<int,array<string,string>>, parseOk:bool,
 *   base:float, gst:float, grand:float,
 *   gstIncluded:bool, isMonthly:bool, totalAmt:string
 * }
 */
function parseTenderMeta(?string $sr): array {
    $out = [
        'tag' => '', 'chips' => [], 'scheduleHead' => '',
        'rows' => [], 'parseOk' => false,
        'base' => 0.0, 'gst' => 0.0, 'grand' => 0.0,
        'gstIncluded' => false, 'isMonthly' => false, 'totalAmt' => '',
    ];
    $sr = trim((string)$sr);
    if ($sr === '') return $out;

    // Leading "[...tender type...]" tag
    if (preg_match('/^\[([^\]]+)\]\s*·?\s*/', $sr, $tagM)) {
        $out['tag'] = $tagM[1];
        $rest = trim(substr($sr, strlen($tagM[0])));
    } else {
        $rest = $sr;
    }

    // Split out the "Schedule (...):" heading, the rows, and the Total line
    $headerOnly = $rest;
    $rawRows = [];
    if (preg_match('/Schedule\s*\([^)]*\):/i', $rest, $shM, PREG_OFFSET_CAPTURE)) {
        $out['scheduleHead'] = rtrim($shM[0][0], ':');
        $headerOnly = trim(substr($rest, 0, $shM[0][1]), " \t·\n");
        $afterSched = trim(substr($rest, $shM[0][1] + strlen($shM[0][0])));
        if (preg_match('/Total:\s*₹?[\d,.]+/iu', $afterSched, $tM)) {
            $out['totalAmt'] = $tM[0];
            $afterSched = trim(str_replace($tM[0], '', $afterSched));
        }
        foreach (preg_split('/\r?\n/', $afterSched) as $line) {
            $line = trim($line, " \t·\r\n");
            if (preg_match('/^Row\s+\d+:/i', $line)) $rawRows[] = $line;
        }
    }

    // Header chips (food, GST, etc.)
    $out['chips'] = array_values(array_filter(array_map('trim', preg_split('/\s*·\s*/u', $headerOnly))));

    $fmtDateRange = function(string $raw): string {
        $raw = trim($raw);
        if (preg_match('/(\d{4}-\d{2}-\d{2})\s*to\s*(\d{4}-\d{2}-\d{2})/', $raw, $m)) {
            $a = strtotime($m[1]); $b = strtotime($m[2]);
            $sameYear = date('Y', $a) === date('Y', $b);
            return date($sameYear ? 'j M' : 'j M Y', $a) . ' – ' . date('j M Y', $b);
        }
        if (stripos($raw, 'open-ended') !== false) return 'Open-ended (monthly)';
        return $raw;
    };

    $parseOk = !empty($rawRows);
    foreach ($rawRows as $rline) {
        $row = ['n'=>'','guards'=>'','rate'=>'','duration'=>'','duty'=>'','timing'=>'','period'=>'','total'=>''];
        if (preg_match('/Row\s+(\d+)/i', $rline, $m))                        $row['n'] = $m[1];
        if (preg_match('/(\d[\d,]*)\s*guards?/i', $rline, $m))               $row['guards'] = $m[1];
        if (preg_match('/₹([\d,]+)\s*\/\s*(\w+)/u', $rline, $m))             $row['rate'] = '₹' . $m[1] . ' / ' . $m[2];
        if (preg_match('/×\s*([\d,]+)\s*(days?|mo(?:nths?)?)/i', $rline, $m)) $row['duration'] = $m[1] . ' ' . $m[2];
        if (preg_match('/\(([^)]*)\)/', $rline, $m)) {
            $parts = array_map('trim', explode(',', trim($m[1]), 2));
            $row['duty']   = $parts[0] ?? '';
            $row['timing'] = isset($parts[1]) ? str_replace('-', ' – ', $parts[1]) : 'Round the clock';
        }
        if (preg_match('/\[([^\]]*)\]/', $rline, $m))                        $row['period'] = $fmtDateRange($m[1]);
        if (preg_match('/=\s*(₹[\d,.]+)(\s*\/mo)?/u', $rline, $m))           $row['total'] = $m[1] . (!empty($m[2]) ? ' /mo' : '');
        if ($row['guards'] === '' || $row['total'] === '') $parseOk = false;
        $out['rows'][] = $row;
    }
    $out['parseOk'] = $parseOk;

    // Payment bifurcation — row subtotals are GST-exclusive
    foreach ($out['rows'] as $r) {
        $out['base'] += (float) str_replace(',', '', preg_replace('/[^\d.]/', '', $r['total']));
        if (stripos($r['total'], '/mo') !== false) $out['isMonthly'] = true;
    }
    foreach ($out['chips'] as $c) {
        if (stripos($c, 'GST') !== false && stripos($c, 'Includ') !== false) { $out['gstIncluded'] = true; break; }
    }
    $out['gst']   = $out['gstIncluded'] ? round($out['base'] * 0.18) : 0.0;
    $out['grand'] = $out['base'] + $out['gst'];

    return $out;
}

/**
 * Server-side PIN code lookup via api.postalpincode.in (same proxy logic as api/pincode.php).
 * Returns ['city' => '...', 'state' => '...'] on success, or null on failure / invalid pin.
 * Soft-fails silently if the upstream API is unreachable — callers decide whether to abort.
 */
function gdLookupPincode(string $pin): ?array
{
    $pin = preg_replace('/[^0-9]/', '', $pin);
    if (strlen($pin) !== 6) return null;

    $ch = curl_init('https://api.postalpincode.in/pincode/' . $pin);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 6,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_SSL_VERIFYPEER => false, /* public postal data only — no auth/PII exchanged */
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_USERAGENT      => 'GooseDock/1.0 (server-validation)',
    ]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($body === false || $code !== 200) return null;

    $data = json_decode($body, true);
    if (
        !is_array($data) || empty($data[0]) ||
        ($data[0]['Status'] ?? '') !== 'Success' ||
        empty($data[0]['PostOffice'][0])
    ) return null;

    return [
        'city'  => (string)($data[0]['PostOffice'][0]['District'] ?? ''),
        'state' => (string)($data[0]['PostOffice'][0]['State']    ?? ''),
    ];
}
