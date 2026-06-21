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
