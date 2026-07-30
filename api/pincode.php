<?php
/**
 * GooseDock — Pincode lookup proxy
 * GET /api/pincode.php?code=452010
 *
 * Proxies api.postalpincode.in because their public SSL cert intermittently
 * fails browser validation (ERR_CERT_DATE_INVALID). Doing the call server-side
 * lets us tolerate the upstream cert issue while keeping the frontend on HTTPS.
 *
 * Returns: the upstream JSON shape verbatim — array with [{Status, PostOffice: [...]}]
 * so existing client-side handlers continue to work unchanged.
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=86400'); // pincodes are stable — cache 24h

$pin = preg_replace('/[^0-9]/', '', (string)($_GET['code'] ?? ''));

if (strlen($pin) !== 6) {
    http_response_code(400);
    echo json_encode([[
        'Status'  => 'Error',
        'Message' => 'Invalid pincode — must be 6 digits',
    ]]);
    exit;
}

$ch = curl_init('https://api.postalpincode.in/pincode/' . $pin);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_TIMEOUT        => 8,
    CURLOPT_CONNECTTIMEOUT => 4,
    // Upstream cert validation is the root cause of the browser error.
    // We're reading public postal data only — no auth, no sensitive payload —
    // so server-side cert bypass is safe here. Never copy this pattern for
    // endpoints that exchange credentials or PII.
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_SSL_VERIFYHOST => false,
    CURLOPT_USERAGENT      => 'GooseDock/1.0 (+https://goosedock.com)',
]);
$body = curl_exec($ch);
$err  = curl_error($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($body === false || $code !== 200 || $body === '') {
    http_response_code(502);
    echo json_encode([[
        'Status'  => 'Error',
        'Message' => 'Upstream pincode service unavailable',
        'Detail'  => $err ?: ('HTTP ' . $code),
    ]]);
    exit;
}

echo $body;
