<?php
/**
 * GooseDock — Public ID helper
 * 16-character uppercase alphanumeric IDs used as public-facing identifiers
 * for users (client/agency), tenders, bids, and vendors.
 */
declare(strict_types=1);
require_once __DIR__ . '/db.php';

/** Generate a cryptographically random 16-char uppercase alphanumeric ID. */
function generatePublicId(): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    $out = '';
    for ($i = 0; $i < 16; $i++) {
        $out .= $alphabet[random_int(0, 35)];
    }
    return $out;
}

/**
 * Tender/Bid style: "gdten2026123456" / "gdbid2026123456"
 * prefix (5) + year (4) + 6 random digits = 15 total, lowercase.
 */
function generateTypedId(string $prefix): string
{
    $year = date('Y');
    $n    = '';
    for ($i = 0; $i < 6; $i++) { $n .= (string)random_int(0, 9); }
    return strtolower($prefix) . $year . $n;
}

function generateTenderId(): string { return generateTypedId('gdten'); }
function generateBidId():    string { return generateTypedId('gdbid'); }

/** Ensure a row has a public_id; if not, generate and persist one. Returns the ID. */
function ensurePublicId(string $table, int $id): string
{
    $allowed = ['users','tenders','bids','vendors'];
    if (!in_array($table, $allowed, true)) return '';
    $db = getDB();
    $stmt = $db->prepare("SELECT public_id FROM `{$table}` WHERE id = ?");
    $stmt->execute([$id]);
    $pid = $stmt->fetchColumn();
    if ($pid) return (string)$pid;
    // Pick generator based on table
    $gen = match ($table) {
        'tenders' => 'generateTenderId',
        'bids'    => 'generateBidId',
        default   => 'generatePublicId',
    };
    // Retry loop for uniqueness
    for ($tries = 0; $tries < 5; $tries++) {
        $candidate = $gen();
        try {
            $upd = $db->prepare("UPDATE `{$table}` SET public_id = ? WHERE id = ?");
            $upd->execute([$candidate, $id]);
            return $candidate;
        } catch (Throwable $e) {
            continue;
        }
    }
    return '';
}

/** Resolve a public_id to {table, id} by probing each table. Returns null if not found. */
function resolvePublicId(string $pid): ?array
{
    $pid = trim($pid);
    if (!preg_match('/^[A-Za-z0-9]{10,20}$/', $pid)) return null;
    $db = getDB();
    foreach (['users','tenders','bids','vendors'] as $t) {
        $stmt = $db->prepare("SELECT id FROM `{$t}` WHERE public_id = ? LIMIT 1");
        $stmt->execute([$pid]);
        $id = $stmt->fetchColumn();
        if ($id) return ['table' => $t, 'id' => (int)$id];
    }
    return null;
}

/** Valid public_id check (accepts both 16-char uppercase and gd-prefixed forms). */
function isValidPublicId(string $pid): bool
{
    return (bool)preg_match('/^[A-Za-z0-9]{10,20}$/', trim($pid));
}

/** Fetch public_id for a record; if missing, generate one. */
function pidFor(string $table, int $id): string
{
    return ensurePublicId($table, $id);
}

/** Format a public ID for display. */
function formatPublicId(string $pid): string
{
    $p = trim($pid);
    // Typed IDs (gdten/gdbid/...) → display as-is lowercase
    if (preg_match('/^gd[a-z]{3}\d+$/i', $p)) return strtolower($p);
    $up = strtoupper($p);
    if (strlen($up) === 16) {
        return substr($up, 0, 4) . ' ' . substr($up, 4, 4) . ' ' . substr($up, 8, 4) . ' ' . substr($up, 12, 4);
    }
    return $p;
}

/** Build a profile URL for a given type + public_id. */
function profileUrl(string $type, string $pid): string
{
    $base = defined('APP_URL') ? APP_URL : '';
    $map = [
        'agency' => '/profile/agency.php',
        'client' => '/profile/client.php',
        'vendor' => '/profile/vendor.php',
        'tender' => '/profile/tender.php',
        'bid'    => '/profile/bid.php',
    ];
    $path = $map[$type] ?? '/profile/agency.php';
    return $base . $path . '?id=' . urlencode($pid);
}

// ── Agency PIN ───────────────────────────────────────────────────────────────

/**
 * Generate a unique Agency PIN: "PIN" + 13 random uppercase alphanumeric chars = 16 chars.
 * Format is permanent once stored — never regenerated.
 */
function generateAgencyPin(): string
{
    $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    $pin = 'PIN';
    for ($i = 0; $i < 13; $i++) {
        $pin .= $chars[random_int(0, 35)];
    }
    return $pin;
}

/**
 * Ensure an agency has an agency_pin. Returns the PIN (existing or newly generated).
 * Is a no-op for non-agency roles. Immutable — once set, never overwritten.
 */
function ensureAgencyPin(int $userId): string
{
    $db = getDB();
    $s  = $db->prepare("SELECT agency_pin FROM users WHERE id = ? AND role = 'agency'");
    $s->execute([$userId]);
    $existing = $s->fetchColumn();
    if ($existing) return (string)$existing;

    for ($tries = 0; $tries < 10; $tries++) {
        $candidate = generateAgencyPin();
        try {
            $upd = $db->prepare(
                "UPDATE users SET agency_pin = ? WHERE id = ? AND role = 'agency' AND agency_pin IS NULL"
            );
            $upd->execute([$candidate, $userId]);
            if ($upd->rowCount() > 0) return $candidate;
        } catch (Throwable $e) {
            continue; // duplicate key — retry
        }
    }
    // Fallback: read whatever was set by a concurrent request
    $s2 = $db->prepare("SELECT agency_pin FROM users WHERE id = ?");
    $s2->execute([$userId]);
    return (string)($s2->fetchColumn() ?: '');
}

/** Resolve an agency_pin string to a user id. Returns 0 if not found. */
function resolveAgencyPin(string $pin): int
{
    $pin = strtoupper(trim($pin));
    if (!preg_match('/^PIN[A-Z0-9]{13}$/', $pin)) return 0;
    $db   = getDB();
    $stmt = $db->prepare("SELECT id FROM users WHERE agency_pin = ? AND role = 'agency' LIMIT 1");
    $stmt->execute([$pin]);
    return (int)($stmt->fetchColumn() ?: 0);
}

/** Validate agency_pin format. */
function isValidAgencyPin(string $pin): bool
{
    return (bool)preg_match('/^PIN[A-Z0-9]{13}$/', strtoupper(trim($pin)));
}

/** Render the Agency PIN badge HTML (inline — used in sidebar, profile header, dashboard). */
function agencyPinBadge(string $pin, bool $compact = false): string
{
    if ($pin === '') return '';
    $safe = htmlspecialchars($pin, ENT_QUOTES);
    $sizeAttr = $compact ? ' style="font-size:.64rem;padding:3px 8px 3px 6px"' : '';
    return '<span class="gd-agency-pin-badge" data-pin="' . $safe . '" title="Use this ID when contacting support"' . $sizeAttr . '>'
         . '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" style="width:11px;height:11px;flex-shrink:0"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a4 4 0 0 0-8 0v2"/></svg>'
         . '<span class="gd-pin-text">' . $safe . '</span>'
         . '<button type="button" class="gd-pin-copy" data-clipboard="' . $safe . '" title="Copy Agency ID" aria-label="Copy Agency ID">'
         . '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" style="width:11px;height:11px"><rect x="9" y="9" width="13" height="13" rx="1"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>'
         . '</button>'
         . '</span>';
}

/**
 * Shared CSS + JS for the Agency PIN badge.
 * Call once per page (tracked via define so it won't double-render).
 */
function agencyPinBadgeAssets(): string
{
    static $rendered = false;
    if ($rendered) return '';
    $rendered = true;
    return <<<'HTML'
<style>
.gd-agency-pin-badge{
  display:inline-flex;align-items:center;gap:6px;
  background:rgba(44,106,84,.06);
  border:1px solid rgba(44,106,84,.2);
  border-radius:7px;
  color:#1f5742;
  font-family:'Plus Jakarta Sans',monospace;
  font-size:.72rem;font-weight:700;
  padding:3px 4px 3px 10px;
  user-select:none;line-height:1;
}
.gd-agency-pin-badge:hover{background:rgba(44,106,84,.1);border-color:rgba(44,106,84,.32)}
.gd-agency-pin-badge > svg:first-child{opacity:.6}
.gd-pin-text{letter-spacing:1px;font-weight:800;font-family:'Plus Jakarta Sans',monospace}
.gd-pin-copy{
  display:inline-flex;align-items:center;justify-content:center;
  width:22px;height:22px;
  background:transparent;border:none;border-radius:5px;
  color:#2c6a54;cursor:pointer;transition:background .14s,color .14s;flex-shrink:0;
}
.gd-pin-copy:hover{background:rgba(44,106,84,.16);color:#1f5742}
.gd-pin-copy.gd-pin-copied{background:#16a34a;color:#fff}
</style>
<script>
(function(){
  document.addEventListener('click',function(e){
    var btn=e.target.closest('.gd-pin-copy');
    if(!btn)return;
    var text=btn.dataset.clipboard||'';
    if(!text)return;
    var origInner=btn.innerHTML;
    function flash(){
      btn.classList.add('gd-pin-copied');
      btn.innerHTML='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="width:11px;height:11px"><polyline points="20 6 9 17 4 12"/></svg>';
      setTimeout(function(){btn.classList.remove('gd-pin-copied');btn.innerHTML=origInner;},1800);
    }
    if(navigator.clipboard&&window.isSecureContext){
      navigator.clipboard.writeText(text).then(flash).catch(function(){
        var ta=document.createElement('textarea');ta.value=text;ta.style.cssText='position:fixed;opacity:0';
        document.body.appendChild(ta);ta.select();document.execCommand('copy');document.body.removeChild(ta);flash();
      });
    }else{
      var ta=document.createElement('textarea');ta.value=text;ta.style.cssText='position:fixed;opacity:0';
      document.body.appendChild(ta);ta.select();document.execCommand('copy');document.body.removeChild(ta);flash();
    }
  });
})();
</script>
HTML;
}

/** Render a clickable public-ID chip inline. */
function publicIdChip(string $type, string $pid, string $label = ''): string
{
    if ($pid === '') return '';
    $url = htmlspecialchars(profileUrl($type, $pid), ENT_QUOTES);
    $display = htmlspecialchars($label ?: strtoupper($pid), ENT_QUOTES);
    $title = htmlspecialchars('Public ID · ' . formatPublicId($pid), ENT_QUOTES);
    return "<a href=\"{$url}\" title=\"{$title}\" class=\"gd-pid-chip\" data-pid-type=\"{$type}\">"
         . "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" style=\"width:11px;height:11px\"><circle cx=\"12\" cy=\"12\" r=\"9\"/><path d=\"M9 12l2 2 4-4\"/></svg>"
         . "<span>{$display}</span></a>";
}
