<?php
declare(strict_types=1);
/**
 * Secure document-serving endpoint.
 *
 * Usage:
 *   GET /api/serve_doc.php?t=psara&uid=5
 *   GET /api/serve_doc.php?t=agency_doc&uid=5
 *   GET /api/serve_doc.php?t=client_doc&uid=7
 *
 * ?uid  — the user_id of the owner. Admins/staff may pass any uid;
 *          non-admins may only access their own (uid must equal current user).
 *          Omitting uid is equivalent to passing the current user's id.
 *
 * Security: path is always resolved from the DB — the caller never
 * controls the file path, only the document type and owner id.
 */

require_once __DIR__ . '/../config/auth.php';
requireLogin();

$type = trim($_GET['t'] ?? '');
$uid  = (int)($_GET['uid'] ?? 0);
if (!$uid) $uid = currentUserId();

$myId    = currentUserId();
$isAdmin = in_array(currentRole(), ['admin', 'manager'], true);

// Non-admins may only serve their own documents
if (!$isAdmin && $uid !== $myId) {
    http_response_code(403);
    exit('Access denied.');
}

$db      = getDB();
$docPath = '';

switch ($type) {
    case 'psara':
        $r = $db->prepare("SELECT psara_doc_path FROM agencies WHERE user_id = ?");
        $r->execute([$uid]);
        $row = $r->fetch();
        $docPath = $row ? (string)($row['psara_doc_path'] ?? '') : '';
        break;

    case 'agency_doc':
        $r = $db->prepare("SELECT doc_path FROM agencies WHERE user_id = ?");
        $r->execute([$uid]);
        $row = $r->fetch();
        $docPath = $row ? (string)($row['doc_path'] ?? '') : '';
        break;

    case 'client_doc':
        // Clients only access their own doc; admins may access any
        if (!$isAdmin) requireRole('client');
        $r = $db->prepare("SELECT doc_path FROM clients WHERE user_id = ?");
        $r->execute([$uid]);
        $row = $r->fetch();
        $docPath = $row ? (string)($row['doc_path'] ?? '') : '';
        break;

    default:
        http_response_code(400);
        exit('Unknown document type.');
}

if ($docPath === '') {
    _docNotFound('No document has been uploaded yet.');
}

// Resolve to absolute filesystem path. Historically two path formats exist in
// the DB for the same logical location under /uploads:
//   • "uploads/agency/1/file.pdf"  — profile-edit uploads (with prefix)
//   • "agency/abcdef.pdf"          — REGISTRATION uploads via handleUpload()
//                                     (bare subfolder/file, NO "uploads/" prefix)
// serve_doc previously only handled the first form, so registration-uploaded
// PSARA/verification docs 404'd. Try both so every stored doc resolves, and
// tolerate a stray leading slash or an accidental double "uploads/uploads/".
$rel  = ltrim($docPath, '/');
$root = __DIR__ . '/..';
$candidates = [
    $root . '/' . $rel,
    $root . '/uploads/' . preg_replace('#^uploads/#', '', $rel),
];
$absPath = false;
foreach ($candidates as $cand) {
    $rp = realpath($cand);
    if ($rp !== false && is_file($rp)) { $absPath = $rp; break; }
}

if ($absPath === false) {
    // The record exists but the file is gone — log it and surface a clear error
    error_log("serve_doc: file missing for uid={$uid} type={$type} path={$docPath}");
    _docNotFound('Document file not found on server. Please re-upload the file.');
}

// Only allow files inside the uploads directory (path-traversal guard)
$uploadsDir = realpath(__DIR__ . '/../uploads');
if ($uploadsDir === false || !str_starts_with($absPath, $uploadsDir . DIRECTORY_SEPARATOR)) {
    http_response_code(403);
    exit('Access denied.');
}

$ext = strtolower(pathinfo($absPath, PATHINFO_EXTENSION));
$mimeMap = [
    'pdf'  => 'application/pdf',
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png',
    'webp' => 'image/webp',
    'gif'  => 'image/gif',
    'doc'  => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
];
if (!isset($mimeMap[$ext])) {
    http_response_code(415);
    exit('Unsupported file type.');
}

// ?dl=1 forces a download (Content-Disposition: attachment); default is inline preview.
$disposition = isset($_GET['dl']) && $_GET['dl'] !== '0' ? 'attachment' : 'inline';
// Present a friendly filename to the user (the stored name is a random hash).
$niceName = [
    'psara'      => 'PSARA-License',
    'agency_doc' => 'Agency-Document',
    'client_doc' => 'Address-Proof',
][$type] ?? 'document';
$niceName .= '.' . $ext;

// Stream the file — clear the GA output buffer first so binary content is not buffered in memory
while (ob_get_level()) ob_end_clean();
header('Content-Type: '        . $mimeMap[$ext]);
header('Content-Disposition: ' . $disposition . '; filename="' . rawurlencode($niceName) . '"');
header('Content-Length: '      . (string)filesize($absPath));
header('Cache-Control: private, max-age=3600');
header('X-Content-Type-Options: nosniff');
readfile($absPath);
exit;

// ── helpers ──────────────────────────────────────────────────────────────────

function _docNotFound(string $msg): void
{
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
       . '<title>Document Not Found</title>'
       . '<style>body{font-family:sans-serif;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;background:#f8f8f8}'
       . '.box{text-align:center;padding:48px 32px;background:#fff;border-radius:12px;box-shadow:0 2px 12px rgba(0,0,0,.08);max-width:480px}'
       . 'h2{color:#1a1414;margin-bottom:10px}p{color:#64748b;font-size:.95rem}a{color:#2c6a54;font-weight:700}'
       . '</style></head><body>'
       . '<div class="box"><h2>Document Not Found</h2><p>' . htmlspecialchars($msg, ENT_QUOTES) . '</p>'
       . '<p><a href="javascript:history.back()">← Go back</a></p></div>'
       . '</body></html>';
    exit;
}
