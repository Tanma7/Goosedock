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

// commissionPeriodForMonth — month-end clamping
check('Jan31 m1 = Jan31',                commissionPeriodForMonth('2026-01-31',1), '2026-01-31');
check('Jan31 m2 = Feb28 (non-leap)',     commissionPeriodForMonth('2026-01-31',2), '2026-02-28');
check('Jan31 m2 = Feb29 (leap 2024)',    commissionPeriodForMonth('2024-01-31',2), '2024-02-29');
check('Jan31 m3 = Mar31',               commissionPeriodForMonth('2026-01-31',3), '2026-03-31');
check('Jan31 m4 = Apr30',               commissionPeriodForMonth('2026-01-31',4), '2026-04-30');
check('Jun15 m2 = Jul15 (normal unchanged)', commissionPeriodForMonth('2026-06-15',2), '2026-07-15');

echo $fail ? "\n$fail FAILED\n" : "\nALL PASS\n";
exit($fail ? 1 : 0);
