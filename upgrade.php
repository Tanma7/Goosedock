<?php
/**
 * GooseDock — Premium Upgrade Request Page
 * Accessible by both client and agency users.
 */

declare(strict_types=1);
require_once __DIR__ . '/config/auth.php';
requireRole('client,agency');
require_once __DIR__ . '/config/notif_count.php';

/* Clients are treated as premium by default — no upgrade flow needed */
if (currentRole() === 'client') {
    setFlash('info', 'Good news — clients on GooseDock are always on the premium tier. No commission, no subscription. You only pay a small fee if you post more than ' . CLIENT_FREE_TENDERS . ' tenders/month or cancel a deal after accepting.');
    redirect('client/dashboard.php');
}

$db     = getDB();
$uid    = currentUserId();
$user   = currentUser();
$role   = currentRole();
$isPrem = isPremium();

/* ── Existing upgrade request ─────────────────────────────────────────────── */
$existing = $db->prepare(
    "SELECT * FROM upgrade_requests WHERE user_id = ? ORDER BY created_at DESC LIMIT 1"
);
$existing->execute([$uid]);
$existing = $existing->fetch();

$pendingRequest  = $existing && $existing['status'] === 'pending';
$rejectedRequest = $existing && $existing['status'] === 'rejected';

$flash       = getFlash();
$dashUrl     = $role === 'client' ? APP_URL . '/client/dashboard.php' : APP_URL . '/agency/dashboard.php';
$portalLabel = $role === 'client' ? 'Client Portal' : 'Agency Portal';

/* ── Agency bid usage (this page is agency-only after the client redirect) ── */
$monthUsed  = 0;
$bidPct     = 0;
$bidCredits = 0;
if ($role === 'agency' && !$isPrem) {
    $mu = $db->prepare("SELECT COUNT(*) FROM bids WHERE agency_id = ? AND MONTH(created_at)=MONTH(NOW()) AND YEAR(created_at)=YEAR(NOW())");
    $mu->execute([$uid]);
    $monthUsed = (int)$mu->fetchColumn();
    $bidPct    = min(100, (int)round($monthUsed / max(1, NORMAL_BID_LIMIT) * 100));
    try {
        $bcStmt = $db->prepare("SELECT COALESCE(bid_credits,0) FROM users WHERE id = ?");
        $bcStmt->execute([$uid]);
        $bidCredits = (int)$bcStmt->fetchColumn();
    } catch (Throwable $e) { $bidCredits = 0; }
}
$limitReached = ($bidPct >= 100);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Upgrade to Premium — GooseDock</title>
<link rel="icon" type="image/png" href="<?= APP_URL ?>/assets/img/favicon-32.png">
<link rel="icon" type="image/png" sizes="32x32" href="<?= APP_URL ?>/assets/img/favicon-32.png">
<link rel="apple-touch-icon" sizes="180x180" href="<?= APP_URL ?>/assets/img/favicon-192.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/gd-theme.css">
<script src="<?= APP_URL ?>/assets/js/lucide.min.js"></script>
<style>
/* ── Benefit strip ─────────────────────────────────────────── */
.benefit-strip {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 14px;
  margin-bottom: 24px;
}
@media(max-width:720px) { .benefit-strip { grid-template-columns: 1fr 1fr; } }
@media(max-width:420px) { .benefit-strip { grid-template-columns: 1fr; } }

.benefit-tile {
  background: #fff;
  border: 1px solid rgba(26,20,20,.1);
  border-radius: 0;
  padding: 16px 14px;
  text-align: center;
  box-shadow: 0 1px 2px rgba(0,0,0,.03);
  transition: transform .2s, box-shadow .2s, border-color .2s;
}
.benefit-tile:hover { transform: translateY(-2px); border-color:rgba(192,101,74,.28); box-shadow: 0 4px 12px rgba(44,106,84,.08); }
.benefit-tile:nth-child(1){border-left:3px solid #2c6a54}
.benefit-tile:nth-child(2){border-left:3px solid #c0654a}
.benefit-tile:nth-child(3){border-left:3px solid #2c6a54}
.benefit-tile:nth-child(4){border-left:3px solid #c0654a}
.bt-icon {
  width: 40px; height: 40px;
  border-radius: 0;
  background: rgba(44,106,84,.1);
  border: 1px solid rgba(44,106,84,.22);
  display: flex; align-items: center; justify-content: center;
  margin: 0 auto 8px;
}
.benefit-tile:nth-child(2) .bt-icon{background:rgba(192,101,74,.1);border-color:rgba(192,101,74,.22)}
.benefit-tile:nth-child(4) .bt-icon{background:rgba(192,101,74,.1);border-color:rgba(192,101,74,.22)}
.bt-icon svg { width: 20px; height: 20px; color: #2c6a54; stroke-width:2.2; filter:drop-shadow(0 1px 1.5px rgba(0,0,0,.12)); }
.benefit-tile:nth-child(2) .bt-icon svg, .benefit-tile:nth-child(4) .bt-icon svg{color:#c0654a}
.bt-val {
  font-family: var(--font-display);
  font-size: 1.05rem;
  font-weight: 900;
  color: #2c6a54;
  letter-spacing: -.3px;
  margin-bottom: 2px;
}
.benefit-tile:nth-child(2) .bt-val,
.benefit-tile:nth-child(4) .bt-val{color:#c0654a}
.bt-label { font-family:'Plus Jakarta Sans',sans-serif; font-size: .58rem; color: rgba(26,20,20,.55); font-weight: 800; letter-spacing:.9px; text-transform:uppercase; }

/* ── Plan cards ────────────────────────────────────────────── */
.plan-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 18px;
  margin-bottom: 24px;
}
@media(max-width:640px) { .plan-grid { grid-template-columns: 1fr; } }

.plan-card {
  background: #fff;
  border: 1px solid rgba(26,20,20,.1);
  border-radius: 0;
  padding: 0;
  position: relative;
  box-shadow: 0 3px 10px rgba(44,106,84,.06),0 1px 2px rgba(0,0,0,.03);
  overflow: hidden;
}
.plan-card.plan-premium {
  border-color: rgba(192,101,74,.4);
  box-shadow: 0 4px 14px rgba(192,101,74,.12),0 1px 2px rgba(0,0,0,.04);
}
.plan-pill {
  position: absolute;
  top: -10px;
  left: 50%;
  transform: translateX(-50%);
  padding: 4px 14px;
  border-radius: 4px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size: .58rem;
  font-weight: 900;
  text-transform: uppercase;
  letter-spacing: 1px;
  white-space: nowrap;
  display: inline-flex;
  align-items: center;
  gap: 5px;
  z-index:2;
}
.pp-current  { background: rgba(26,20,20,.85); color: #FAF9F5; border:1px solid #1a1414; }
.pp-premium  { background: linear-gradient(180deg,#c0654a,#a14e36); color: #FAF9F5; border:1px solid #8a3d27; box-shadow:0 3px 8px rgba(192,101,74,.3); }

.plan-card-body{padding:26px 26px 22px}
.plan-card.plan-premium .plan-card-body{padding-top:26px}

.plan-name {
  font-family: 'Plus Jakarta Sans',sans-serif;
  font-size: 1.15rem;
  font-weight: 900;
  color: #1a1414;
  letter-spacing:-.3px;
  margin-bottom: 4px;
}
.plan-card.plan-premium .plan-name{color:#c0654a}
.plan-price {
  font-family: 'Plus Jakarta Sans',sans-serif;
  font-size: 1.9rem;
  font-weight: 900;
  color: #2c6a54;
  letter-spacing:-.8px;
  margin: 6px 0 20px;
  line-height:1;
}
.plan-card.plan-premium .plan-price{color:#c0654a}
.plan-price small {
  font-size: .72rem;
  font-weight: 600;
  color: rgba(26,20,20,.5);
  letter-spacing:.3px;
  text-transform:uppercase;
  font-family:'Plus Jakarta Sans',sans-serif;
  margin-left:4px;
}
.feat-list { list-style: none; padding: 0; margin: 0; }
.feat-list li {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 9px 0;
  border-bottom: 1px dashed rgba(26,20,20,.12);
  font-family:'Inter',sans-serif;
  font-size: .82rem;
  color: #1a1414;
  line-height: 1.45;
}
.feat-list li:last-child { border-bottom: none; }
.feat-list svg { flex-shrink: 0; margin-top: 2px; width:15px; height:15px; }
.fi-yes { color: #2c6a54; }
.fi-no  { color: rgba(26,20,20,.3); }

/* ── How it works ──────────────────────────────────────────── */
.how-card {
  background: #fff;
  border: 1px solid rgba(26,20,20,.1);
  border-radius: 0;
  padding: 0;
  margin-bottom: 18px;
  box-shadow: 0 3px 10px rgba(44,106,84,.06),0 1px 2px rgba(0,0,0,.03);
  overflow: hidden;
}
.how-title {
  display: flex;
  align-items: center;
  gap: 8px;
  font-family: 'Plus Jakarta Sans',sans-serif;
  font-size: .7rem;
  font-weight: 800;
  color: #FAF9F5;
  text-transform: uppercase;
  letter-spacing: 1.2px;
  padding:11px 22px;
  background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);
  border-bottom:2px solid #c0654a;
}
.how-title svg { color: #FFD79E; width:14px; height:14px; filter:drop-shadow(0 1px 1.5px rgba(0,0,0,.25)); }
.how-steps {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
  gap: 14px;
  padding: 22px 24px;
}
.how-step { text-align: center; }
.hs-bubble {
  width: 38px; height: 38px;
  border-radius: 50%;
  background: linear-gradient(180deg,#c0654a 0%,#a14e36 100%);
  color: #FAF9F5;
  font-family: 'Plus Jakarta Sans',sans-serif;
  font-weight: 900;
  font-size: .95rem;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  margin-bottom: 8px;
  border:1px solid #8a3d27;
  box-shadow: 0 3px 8px rgba(192,101,74,.3),inset 0 1px 0 rgba(255,255,255,.2);
}
.hs-text { font-family:'Inter',sans-serif; font-size: .78rem; color: rgba(26,20,20,.7); line-height: 1.5; }

/* ── Pending box ───────────────────────────────────────────── */
.pending-card {
  background: #fff;
  border: 1px solid rgba(217,119,6,.3);
  border-left: 3px solid #d97706;
  border-radius: 0;
  padding: 32px 24px;
  text-align: center;
  margin-bottom: 18px;
  box-shadow: 0 3px 10px rgba(44,106,84,.06);
}
.pending-icon {
  width: 56px; height: 56px;
  border-radius: 0;
  background: rgba(217,119,6,.1);
  border: 1px solid rgba(217,119,6,.3);
  display: flex; align-items: center; justify-content: center;
  margin: 0 auto 12px;
}
.pending-icon svg { color: #d97706; width: 26px; height: 26px; }
.pending-card h3 {
  font-family: var(--font-display);
  font-size: 1.1rem;
  font-weight: 700;
  color: var(--ink);
  margin-bottom: 8px;
}
.pending-card p { font-size: .88rem; color: var(--ink-3); max-width: 380px; margin: 0 auto; line-height: 1.6; }

/* ── Request form card ─────────────────────────────────────── */
.request-card {
  background: linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);
  border-radius: 0;
  border: 1px solid #1f5742;
  border-bottom: 3px solid #c0654a;
  padding: 24px 26px;
  color: #FAF9F5;
  margin-bottom: 18px;
  box-shadow: 0 6px 16px rgba(44,106,84,.18);
  position: relative;
  overflow: hidden;
}
.request-card::before {
  content: '';
  position: absolute;
  top: -80px; right: -80px;
  width: 220px; height: 220px;
  border-radius: 50%;
  background: radial-gradient(circle,rgba(192,101,74,.18) 0%,transparent 60%);
  pointer-events: none;
}
.request-card h2 {
  font-family: var(--font-display);
  font-size: 1.25rem;
  font-weight: 700;
  margin-bottom: 6px;
  display: flex;
  align-items: center;
  gap: 10px;
}
.request-card h2 svg { width: 20px; height: 20px; }
.request-card .rc-sub {
  font-size: .86rem;
  opacity: .85;
  margin-bottom: 22px;
  line-height: 1.55;
}
.rc-field { margin-bottom: 16px; }
.rc-label {
  display: block;
  font-size: .8rem;
  color: rgba(255,255,255,.75);
  font-weight: 600;
  margin-bottom: 6px;
}
.rc-input {
  width: 100%;
  padding: 9px 13px;
  border-radius: 0;
  border: 1.5px solid rgba(255,255,255,.22);
  background: rgba(255,255,255,.08);
  color: #FAF9F5;
  font-size: .88rem;
  font-family: 'Inter',sans-serif;
  box-sizing: border-box;
  transition: border-color .2s, background .2s;
}
.rc-input::placeholder { color: rgba(255,255,255,.4); }
.rc-input:focus {
  outline: none;
  border-color: rgba(255,255,255,.55);
  background: rgba(255,255,255,.18);
}
.rc-input:disabled { opacity: .55; cursor: not-allowed; }
textarea.rc-input { resize: vertical; min-height: 90px; }

.btn-submit-upgrade {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  background: #FFD79E;
  color: #1a1414;
  font-family: 'Plus Jakarta Sans',sans-serif;
  font-size: .78rem;
  font-weight: 900;
  letter-spacing:.8px;
  text-transform:uppercase;
  padding: 11px 22px;
  border-radius: 0;
  border: 1px solid #d4a268;
  border-bottom: 3px solid #c0654a;
  cursor: pointer;
  margin-top: 8px;
  box-shadow: 0 4px 12px rgba(255,215,158,.3);
  transition: transform .2s, box-shadow .2s, background .2s;
}
.btn-submit-upgrade:hover { transform: translateY(-2px); background:#FFE2B5; box-shadow: 0 6px 18px rgba(255,215,158,.45); }
.btn-submit-upgrade svg { width: 15px; height: 15px; }

/* ── Already Premium card ──────────────────────────────────── */
.prem-active-card {
  background: linear-gradient(180deg, #2c6a54 0%, #1f5742 100%);
  border: 1px solid #1f5742;
  border-bottom: 3px solid #c0654a;
  border-radius: 0;
  padding: 36px 30px;
  text-align: center;
  color: #FAF9F5;
  margin-bottom: 20px;
  box-shadow: 0 8px 22px rgba(44,106,84,.25);
  position: relative;
  overflow: hidden;
}
.prem-active-card::before {
  content: '';
  position: absolute;
  bottom: -60px; left: -60px;
  width: 200px; height: 200px;
  border-radius: 50%;
  background: radial-gradient(circle,rgba(255,217,158,.12) 0%,transparent 60%);
  pointer-events: none;
}
.pa-crown-icon {
  width: 60px; height: 60px;
  background: rgba(255,217,158,.15);
  border: 1px solid rgba(255,217,158,.35);
  border-radius: 0;
  display: flex; align-items: center; justify-content: center;
  margin: 0 auto 14px;
}
.pa-crown-icon svg { width: 30px; height: 30px; color: #FFD79E; filter:drop-shadow(0 1.5px 2px rgba(0,0,0,.25)); }
.prem-active-card h2 {
  font-family: 'Plus Jakarta Sans',sans-serif;
  font-size: 1.4rem;
  font-weight: 900;
  letter-spacing:-.4px;
  margin-bottom: 6px;
}
.prem-active-card p { opacity: .88; font-family:'Inter',sans-serif; font-size: .88rem; line-height: 1.6; max-width: 420px; margin: 0 auto; }
.prem-perks {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
  gap: 8px;
  margin-top: 22px;
}
.prem-perk {
  background: rgba(255,255,255,.08);
  border: 1px solid rgba(255,255,255,.15);
  border-radius: 0;
  padding: 10px 12px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size: .74rem;
  font-weight:700;
  display: flex;
  align-items: center;
  gap: 8px;
}
.prem-perk svg { width: 14px; height: 14px; color: #FFD79E; flex-shrink: 0; }

/* ── Usage banner (shows monthly bid status) ─────────────── */
.ugd-usage {
  display:flex; align-items:center; gap:14px;
  padding: 12px 18px;
  background: #fff;
  border: 1px solid rgba(26,20,20,.1);
  border-left: 3px solid #c0654a;
  margin-bottom: 18px;
}
.ugd-usage.limit-hit { border-left-color:#dc2626; background:linear-gradient(90deg,rgba(220,38,38,.04),#fff 40%); }
.ugd-usage-ring{
  position:relative; width:50px; height:50px; flex-shrink:0;
}
.ugd-usage-ring svg{width:100%;height:100%}
.ugd-usage-ring-num{
  position:absolute; inset:0;
  display:flex; align-items:center; justify-content:center;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.8rem; font-weight:900; color:#1a1414; letter-spacing:-.3px; line-height:1;
}
.ugd-usage-meta{flex:1;min-width:0}
.ugd-usage-eyebrow{
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.55rem; font-weight:800; letter-spacing:1.2px; text-transform:uppercase;
  color:rgba(26,20,20,.5); margin-bottom:2px;
}
.ugd-usage-msg{
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.92rem; font-weight:800; color:#1a1414; letter-spacing:-.2px; line-height:1.25;
}
.ugd-usage.limit-hit .ugd-usage-msg{color:#dc2626}
.ugd-usage-sub{
  font-family:'Inter',sans-serif;
  font-size:.74rem; color:rgba(26,20,20,.6); margin-top:2px;
}
.ugd-usage-sub strong{color:#c0654a;font-weight:700}

/* ── Section band (dark sage + coral underline, gold icon) ─ */
.ugd-section-band{
  background: linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);
  color: #FAF9F5;
  padding: 11px 22px;
  display: flex; align-items: center; gap: 8px;
  border-bottom: 3px solid #c0654a;
  margin: 22px 0 0;
  font-family: 'Plus Jakarta Sans',sans-serif;
  font-size: .72rem; font-weight: 800; letter-spacing: 1.2px; text-transform: uppercase;
}
.ugd-section-band svg, .ugd-section-band i{
  width:14px; height:14px; color:#FFD79E !important;
  filter:drop-shadow(0 1px 1.5px rgba(0,0,0,.25));
  flex-shrink:0;
}
.ugd-section-band .ugd-band-sub{
  margin-left:auto; font-size:.6rem; font-weight:600; letter-spacing:.4px; text-transform:none;
  color:rgba(250,249,245,.6);
}

/* ── Product cards (Bid Credit + Premium) ─────────────────── */
.ugd-products{
  display:grid; grid-template-columns:1fr 1fr; gap:14px;
  margin-bottom:20px; padding: 18px 0 0;
}
@media(max-width:760px){.ugd-products{grid-template-columns:1fr}}
.ugd-product{
  background:#fff;
  border:1px solid rgba(26,20,20,.1);
  display:flex; flex-direction:column;
  transition: transform .2s, box-shadow .2s, border-color .2s;
  box-shadow: 0 3px 10px rgba(44,106,84,.06),0 1px 2px rgba(0,0,0,.03);
  position:relative;
}
.ugd-product:hover{ transform:translateY(-2px); box-shadow:0 8px 20px rgba(44,106,84,.1); }
.ugd-product.featured{
  border-color: #c0654a;
  box-shadow: 0 6px 18px rgba(192,101,74,.15);
}
.ugd-product.featured:hover{ box-shadow:0 10px 24px rgba(192,101,74,.22); }
.ugd-product-tag{
  position:absolute; top:-1px; right:18px;
  background: linear-gradient(180deg,#c0654a,#a14e36);
  color: #FAF9F5;
  padding: 4px 12px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.55rem; font-weight:900; letter-spacing:1.1px; text-transform:uppercase;
  border:1px solid #8a3d27;
  border-top:none;
  box-shadow:0 2px 6px rgba(192,101,74,.3);
}
.ugd-product-head{
  padding: 22px 24px 14px;
  border-bottom:1px dashed rgba(26,20,20,.12);
}
.ugd-product-kicker{
  display:inline-flex; align-items:center; gap:6px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.58rem; font-weight:800; letter-spacing:1.4px; text-transform:uppercase;
  color:rgba(26,20,20,.55);
  margin-bottom:8px;
}
.ugd-product-kicker svg{width:11px;height:11px;color:#c0654a}
.ugd-product.featured .ugd-product-kicker{color:#c0654a}
.ugd-product-name{
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:1.4rem; font-weight:900; color:#1a1414;
  letter-spacing:-.5px; margin-bottom:8px; line-height:1.1;
}
.ugd-product-price{
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:1.85rem; font-weight:900;
  color:#2c6a54;
  letter-spacing:-.7px; line-height:1; margin-bottom:4px;
}
.ugd-product.featured .ugd-product-price{color:#c0654a;font-size:1.55rem}
.ugd-product-price small{
  font-size:.7rem; font-weight:600; color:rgba(26,20,20,.5);
  letter-spacing:.3px; text-transform:uppercase; margin-left:4px;
  font-family:'Plus Jakarta Sans',sans-serif;
}
.ugd-product-lead{
  font-family:'Inter',sans-serif;
  font-size:.8rem; color:rgba(26,20,20,.7); line-height:1.5; margin-top:6px;
}
.ugd-product-body{
  padding: 16px 24px;
  flex: 1;
}
.ugd-product-feats{
  list-style:none; padding:0; margin:0 0 16px;
  display:flex; flex-direction:column; gap:0;
}
.ugd-product-feats li{
  display:flex; align-items:flex-start; gap:9px;
  padding: 7px 0;
  border-bottom:1px dashed rgba(26,20,20,.1);
  font-family:'Inter',sans-serif;
  font-size:.83rem; color:#1a1414; line-height:1.4;
}
.ugd-product-feats li:last-child{border-bottom:none}
.ugd-product-feats svg{flex-shrink:0;width:14px;height:14px;color:#2c6a54;margin-top:2px}
.ugd-product.featured .ugd-product-feats svg{color:#c0654a}
.ugd-product-feats strong{font-weight:800;color:#2c6a54}
.ugd-product.featured .ugd-product-feats strong{color:#c0654a}
.ugd-product-foot{
  padding: 0 24px 22px;
}
.ugd-product-cta{
  display:inline-flex; align-items:center; justify-content:center; gap:8px;
  width:100%;
  padding: 12px 18px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.75rem; font-weight:900; letter-spacing:.8px; text-transform:uppercase;
  border-radius:0;
  border:1.5px solid #2c6a54;
  border-bottom:3px solid #c0654a;
  background:#fff; color:#2c6a54;
  cursor:pointer; transition:all .2s;
  text-decoration:none;
}
.ugd-product-cta:hover{ background:#2c6a54; color:#FAF9F5; }
.ugd-product.featured .ugd-product-cta{
  background: linear-gradient(180deg,#c0654a 0%,#a14e36 100%);
  color:#FAF9F5; border-color:#8a3d27;
  border-bottom-color:#FFD79E;
  box-shadow:0 4px 12px rgba(192,101,74,.3);
}
.ugd-product.featured .ugd-product-cta:hover{ transform:translateY(-1px); box-shadow:0 6px 16px rgba(192,101,74,.4); }
.ugd-product-cta svg{width:14px;height:14px}

/* ── Intent toggle inside request form ──────────────────── */
.rc-intent{
  display:flex; gap:0; margin-top:4px;
  border:1px solid rgba(255,255,255,.22);
}
.rc-intent label{
  flex:1; cursor:pointer;
  padding: 9px 12px; text-align:center;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.66rem; font-weight:800; letter-spacing:.5px; text-transform:uppercase;
  color:rgba(255,255,255,.7);
  border-right:1px solid rgba(255,255,255,.22);
  position:relative;
  transition:background .2s, color .2s;
}
.rc-intent label:last-child{border-right:none}
.rc-intent label:has(input:checked){
  background: rgba(255,217,158,.18);
  color: #FFD79E;
  font-weight:900;
}
.rc-intent input{position:absolute; opacity:0; pointer-events:none; width:0; height:0}

/* ── Trust strip ─────────────────────────────────────────── */
.ugd-trust{
  display:flex; flex-wrap:wrap; gap:14px 22px;
  padding: 12px 18px;
  background:rgba(44,106,84,.04);
  border:1px solid rgba(44,106,84,.15);
  border-left:3px solid #2c6a54;
  margin-top:18px;
  margin-bottom:18px;
}
.ugd-trust-item{
  display:inline-flex; align-items:center; gap:6px;
  font-family:'Inter',sans-serif;
  font-size:.75rem; color:rgba(26,20,20,.7); font-weight:600;
}
.ugd-trust-item svg{width:14px;height:14px;color:#2c6a54;flex-shrink:0}

/* Rejected alert */
.alert-warn-inline {
  display: flex;
  align-items: flex-start;
  gap: 12px;
  background: rgba(217,119,6,.08);
  border: 1px solid rgba(217,119,6,.3);
  border-left: 3px solid #d97706;
  border-radius: 0;
  padding: 11px 14px;
  font-family:'Inter',sans-serif;
  font-size: .82rem;
  color: #1a1414;
  margin-bottom: 16px;
}
.alert-warn-inline svg { color: #d97706; flex-shrink: 0; margin-top: 2px; }
</style>
</head>
<body class="has-vendor-rail">
<div class="app-shell">

  <!-- ── Sidebar ─────────────────────────────────────────────────────────── -->
  <?php
  if ($role === 'client'):
    require_once __DIR__ . '/client/includes/sidebar.php';
  else:
    require_once __DIR__ . '/agency/includes/sidebar.php';
  endif;
  ?>

  <!-- ── Main content ────────────────────────────────────────────────────── -->
  <div class="main-content">

    <!-- Topbar -->
    <header class="topbar">
      <div style="display:flex;align-items:center;gap:12px;">
        <button class="topbar-toggle" id="sidebarToggle" aria-label="Toggle sidebar">
          <i data-lucide="menu" style="width:20px;height:20px;"></i>
        </button>
        <div>
          <h1 style="font-family:var(--font-display);font-size:1.15rem;font-weight:700;color:var(--ink);">
            <?= $isPrem ? 'Premium Active' : 'Upgrade to Premium' ?>
          </h1>
          <p style="font-size:.76rem;color:var(--ink-3);margin-top:1px;">
            <?= $isPrem ? "You're on the best plan." : 'Unlock unlimited access and save 50% on commissions.' ?>
          </p>
        </div>
      </div>
      <?php if ($isPrem): ?>
      <span style="display:inline-flex;align-items:center;gap:6px;background:rgba(255,217,158,.18);border:1px solid rgba(255,217,158,.45);border-radius:4px;padding:4px 12px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.66rem;font-weight:800;letter-spacing:.6px;text-transform:uppercase;color:#1a1414;">
        <i data-lucide="crown" style="width:12px;height:12px;color:#c0654a;"></i> Premium
      </span>
      <?php endif; ?>
    </header>

    <div class="page-content">

      <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>" style="margin-bottom:18px;"><?= e($flash['message']) ?></div>
      <?php endif; ?>

      <!-- ══════════ Already Premium ════════════════════════════════════════ -->
      <?php if ($isPrem): ?>

      <div class="prem-active-card">
        <div class="pa-crown-icon">
          <i data-lucide="crown" style="width:30px;height:30px;color:#FCD34D;"></i>
        </div>
        <h2>You're on Premium!</h2>
        <p>You enjoy unlimited access, reduced commission rates, and full analytics — on both portals.</p>
        <div class="prem-perks">
          <div class="prem-perk">
            <i data-lucide="infinity" style="width:15px;height:15px;color:#FCD34D;"></i>
            Unlimited <?= $role === 'client' ? 'tenders' : 'bids' ?>
          </div>
          <div class="prem-perk">
            <i data-lucide="percent" style="width:15px;height:15px;color:#FCD34D;"></i>
            1% commission rate
          </div>
          <div class="prem-perk">
            <i data-lucide="zap" style="width:15px;height:15px;color:#FCD34D;"></i>
            High-ticket access
          </div>
          <div class="prem-perk">
            <i data-lucide="bar-chart-2" style="width:15px;height:15px;color:#FCD34D;"></i>
            Full analytics
          </div>
          <div class="prem-perk">
            <i data-lucide="trending-up" style="width:15px;height:15px;color:#FCD34D;"></i>
            Priority listing
          </div>
        </div>
      </div>

      <div style="text-align:center;">
        <a href="<?= $dashUrl ?>" class="btn btn-primary">
          <i data-lucide="layout-dashboard" style="width:15px;height:15px;"></i>
          Go to Dashboard
        </a>
      </div>

      <!-- ══════════ Free Plan ══════════════════════════════════════════════ -->
      <?php else: ?>

      <!-- ── Section band: Choose Your Path ───────────────────── -->
      <div class="ugd-section-band">
        <i data-lucide="package" style="width:14px;height:14px;"></i>
        Choose Your Path
        <span class="ugd-band-sub">Both options · manual UPI · no auto-renew</span>
      </div>

      <!-- ── Two product cards ───────────────────────────────── -->
      <div class="ugd-products">

        <!-- Bid Credit -->
        <div class="ugd-product">
          <div class="ugd-product-head">
            <div class="ugd-product-kicker">
              <i data-lucide="coins"></i> Pay-As-You-Go
            </div>
            <div class="ugd-product-name">Bid Credit</div>
            <div class="ugd-product-price">&#8377;<?= number_format(AGENCY_BID_CREDIT_PRICE) ?><small>/ bid</small></div>
            <p class="ugd-product-lead">Perfect for occasional extras when you've used your free <?= NORMAL_BID_LIMIT ?> for the month.</p>
          </div>
          <div class="ugd-product-body">
            <ul class="ugd-product-feats">
              <li><i data-lucide="check-circle-2"></i> <strong>1 extra bid</strong>, usable anytime</li>
              <li><i data-lucide="check-circle-2"></i> Credit <strong>never expires</strong></li>
              <li><i data-lucide="check-circle-2"></i> Stack with your free monthly bids</li>
              <li><i data-lucide="check-circle-2"></i> Buy as many as you need</li>
              <li><i data-lucide="info"></i> Standard 2% commission still applies</li>
            </ul>
          </div>
          <div class="ugd-product-foot">
            <button type="button" class="ugd-product-cta" data-intent="credit">
              <i data-lucide="key"></i> Buy 1 Credit · &#8377;<?= number_format(AGENCY_BID_CREDIT_PRICE) ?>
            </button>
          </div>
        </div>

        <!-- Premium (featured) -->
        <div class="ugd-product featured">
          <div class="ugd-product-tag">★ Best Value</div>
          <div class="ugd-product-head">
            <div class="ugd-product-kicker">
              <i data-lucide="crown"></i> Annual Subscription
            </div>
            <div class="ugd-product-name">Premium Plan</div>
            <div class="ugd-product-price">&#8377;<?= number_format(AGENCY_PREMIUM_ANNUAL) ?><small>/ year</small></div>
            <p class="ugd-product-lead">For agencies bidding regularly — unlimited bids, half the commission, priority everywhere.</p>
          </div>
          <div class="ugd-product-body">
            <ul class="ugd-product-feats">
              <li><i data-lucide="check-circle-2"></i> <strong>Unlimited</strong> bids per month</li>
              <li><i data-lucide="check-circle-2"></i> <strong>1% commission</strong> — save 50% per deal</li>
              <li><i data-lucide="check-circle-2"></i> Access ₹10L+ high-ticket tenders</li>
              <li><i data-lucide="check-circle-2"></i> Priority listing &amp; visibility</li>
              <li><i data-lucide="check-circle-2"></i> Full analytics dashboard</li>
            </ul>
          </div>
          <div class="ugd-product-foot">
            <button type="button" class="ugd-product-cta" data-intent="premium">
              <i data-lucide="crown"></i> Request Premium
            </button>
          </div>
        </div>

      </div>


      <!-- ── Pending state ─────────────────────────────────────────────── -->
      <?php if ($pendingRequest): ?>

        <div class="pending-card">
          <div class="pending-icon">
            <i data-lucide="clock" style="width:26px;height:26px;color:var(--warn);"></i>
          </div>
          <h3>Request Submitted</h3>
          <p>
            Your upgrade request was received on
            <strong><?= date('d M Y', strtotime($existing['created_at'])) ?></strong>.<br>
            Our team will contact you at <strong><?= e($user['email']) ?></strong> with payment details shortly.
          </p>
        </div>
        <div style="text-align:center;margin-bottom:10px;">
          <a href="<?= $dashUrl ?>" class="btn btn-outline">
            <i data-lucide="arrow-left" style="width:15px;height:15px;"></i>
            Back to Dashboard
          </a>
        </div>

      <?php else: ?>

        <!-- Rejected notice (inline) -->
        <?php if ($rejectedRequest): ?>
          <div class="alert-warn-inline">
            <i data-lucide="triangle-alert" style="width:18px;height:18px;"></i>
            Your previous upgrade request was not approved. You may submit a new one from the buttons above.
          </div>
        <?php endif; ?>

      <?php endif; ?>
      <?php endif; ?>

    </div><!-- /page-content -->
  </div><!-- /main-content -->
</div><!-- /app-shell -->

<?php if (!$isPrem && !$pendingRequest): ?>
<!-- ── Compact Request Modal ────────────────────────────────── -->
<div class="upg-modal" id="upgModal" role="dialog" aria-modal="true" aria-labelledby="upgModalTitle">
  <div class="upg-modal-box">
    <button type="button" class="upg-modal-close" id="upgModalClose" aria-label="Close">&times;</button>

    <div class="upg-modal-head">
      <span class="upg-modal-eyebrow" id="upgModalEyebrow">Request</span>
      <h3 class="upg-modal-title" id="upgModalTitle">Premium Plan</h3>
      <div class="upg-modal-price" id="upgModalPrice">Custom pricing · contact team</div>
    </div>

    <form method="POST" action="<?= APP_URL ?>/api/payments.php" novalidate id="upgradeForm">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="request_upgrade">
      <input type="hidden" name="intent" id="upgIntent" value="premium">

      <div class="upg-modal-field" id="creditQtyField" style="display:none;">
        <label class="upg-modal-label">How many credits?</label>
        <input type="number" name="credit_qty" class="upg-modal-input" value="1" min="1" max="50" step="1" style="max-width:110px;">
      </div>

      <div class="upg-modal-field">
        <label class="upg-modal-label">Your Account</label>
        <div class="upg-modal-account"><?= e($user['name']) ?> · <?= e($user['email']) ?></div>
      </div>

      <div class="upg-modal-field">
        <label class="upg-modal-label">Message <span style="opacity:.55;font-weight:600;">— optional</span></label>
        <textarea name="notes" class="upg-modal-input" rows="3" placeholder="Anything we should know? (contact time, business size, etc.)"></textarea>
      </div>

      <div class="upg-modal-actions">
        <button type="button" class="upg-modal-cancel" id="upgModalCancel">Cancel</button>
        <button type="submit" class="upg-modal-submit" id="upgradeBtn">
          <i data-lucide="send"></i>
          <span id="upgradeBtnLabel">Request Premium</span>
        </button>
      </div>
    </form>
  </div>
</div>
<style>
.upg-modal{
  display:none; position:fixed; inset:0; z-index:1100;
  background:rgba(15,10,10,.6);
  backdrop-filter:blur(6px); -webkit-backdrop-filter:blur(6px);
  align-items:center; justify-content:center; padding:18px;
  animation:upgFade .18s ease;
}
.upg-modal.open{display:flex}
@keyframes upgFade{from{opacity:0}to{opacity:1}}
.upg-modal-box{
  position:relative;
  background:#fff;
  border:1px solid rgba(26,20,20,.1);
  border-top:4px solid #c0654a;
  width:100%; max-width:420px;
  animation:upgIn .2s cubic-bezier(.4,0,.2,1);
  box-shadow:0 20px 50px rgba(0,0,0,.32),0 6px 14px rgba(192,101,74,.15);
}
@keyframes upgIn{from{transform:translateY(-10px) scale(.97);opacity:0}to{transform:translateY(0) scale(1);opacity:1}}
.upg-modal-close{
  position:absolute; top:8px; right:8px;
  width:30px; height:30px;
  background:transparent; border:1px solid rgba(26,20,20,.12);
  font-size:18px; color:rgba(26,20,20,.55); cursor:pointer;
  display:flex; align-items:center; justify-content:center;
  border-radius:0; transition:all .15s; line-height:1;
}
.upg-modal-close:hover{background:#1a1414;color:#fff;border-color:#1a1414}
.upg-modal-head{
  padding:18px 22px 14px;
  border-bottom:1px dashed rgba(26,20,20,.12);
}
.upg-modal-eyebrow{
  display:inline-block;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.55rem; font-weight:800; letter-spacing:1.4px; text-transform:uppercase;
  color:#c0654a; margin-bottom:4px;
}
.upg-modal-title{
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:1.15rem; font-weight:900; color:#1a1414;
  letter-spacing:-.4px; margin:0 0 4px;
}
.upg-modal-price{
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.78rem; font-weight:700; color:#2c6a54;
}
.upg-modal-price.coral{color:#c0654a}
.upg-modal form{padding:14px 22px 16px}
.upg-modal-field{margin-bottom:11px}
.upg-modal-label{
  display:block; font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.6rem; font-weight:800; letter-spacing:1px; text-transform:uppercase;
  color:rgba(26,20,20,.55); margin-bottom:5px;
}
.upg-modal-account{
  font-family:'Inter',sans-serif;
  font-size:.8rem; color:#1a1414; font-weight:600;
  padding:8px 10px; background:rgba(44,106,84,.05);
  border:1px solid rgba(44,106,84,.15);
}
.upg-modal-input{
  width:100%; box-sizing:border-box;
  padding:8px 11px;
  border:1.5px solid rgba(26,20,20,.15);
  border-radius:0;
  background:#fff;
  font-family:'Inter',sans-serif;
  font-size:.84rem; color:#1a1414;
  transition:border-color .15s, box-shadow .15s;
  outline:none;
}
.upg-modal-input:focus{border-color:#c0654a;box-shadow:0 0 0 3px rgba(192,101,74,.12)}
textarea.upg-modal-input{resize:vertical;min-height:60px;font-family:'Inter',sans-serif}
.upg-modal-actions{
  display:flex; gap:8px; justify-content:flex-end; align-items:center;
  margin-top:6px;
}
.upg-modal-cancel{
  padding:9px 14px;
  background:#fff; color:#1a1414;
  border:1px solid rgba(26,20,20,.18); border-radius:0;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.7rem; font-weight:800; letter-spacing:.5px; text-transform:uppercase;
  cursor:pointer; transition:all .15s;
}
.upg-modal-cancel:hover{background:#1a1414;color:#fff;border-color:#1a1414}
.upg-modal-submit{
  display:inline-flex; align-items:center; gap:6px;
  padding:9px 18px;
  background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);
  color:#FAF9F5;
  border:1px solid #1f5742;
  border-bottom:3px solid #c0654a;
  border-radius:0;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.72rem; font-weight:900; letter-spacing:.6px; text-transform:uppercase;
  cursor:pointer; transition:transform .15s, box-shadow .15s;
  box-shadow:0 4px 10px rgba(44,106,84,.25);
}
.upg-modal-submit:hover{transform:translateY(-1px);box-shadow:0 6px 14px rgba(44,106,84,.35)}
.upg-modal-submit svg{width:13px;height:13px}
.upg-modal-submit.credit{background:linear-gradient(180deg,#c0654a 0%,#a14e36 100%);border-color:#8a3d27;border-bottom-color:#FFD79E}
@media(max-width:480px){
  .upg-modal-box{max-width:none}
  .upg-modal-actions{flex-direction:column-reverse}
  .upg-modal-cancel,.upg-modal-submit{width:100%;justify-content:center}
}
</style>
<?php endif; ?>

<script>
lucide.createIcons();

// Sidebar toggle
const _toggle  = document.getElementById('sidebarToggle');
const _sidebar = document.getElementById('sidebar');
const _overlay = document.getElementById('sidebarOverlay');
if (_toggle && _sidebar) {
  _toggle.addEventListener('click', () => {
    _sidebar.classList.toggle('open');
    if (_overlay) _overlay.classList.toggle('open');
  });
}
if (_overlay) {
  _overlay.addEventListener('click', () => {
    _sidebar.classList.remove('open');
    _overlay.classList.remove('open');
  });
}

// ── Modal helpers ─────────────────────────────────────────
const upgModal       = document.getElementById('upgModal');
const upgIntentInput = document.getElementById('upgIntent');
const upgTitle       = document.getElementById('upgModalTitle');
const upgEyebrow     = document.getElementById('upgModalEyebrow');
const upgPrice       = document.getElementById('upgModalPrice');
const upgQtyField    = document.getElementById('creditQtyField');
const upgBtnLabel    = document.getElementById('upgradeBtnLabel');
const upgSubmit      = document.getElementById('upgradeBtn');

const CREDIT_PRICE  = '<?= number_format(AGENCY_BID_CREDIT_PRICE) ?>';
const PREMIUM_PRICE = '<?= number_format(AGENCY_PREMIUM_ANNUAL) ?>';

function openUpgModal(intent){
  if (!upgModal) return;
  if (upgIntentInput) upgIntentInput.value = intent;
  if (intent === 'credit') {
    if (upgEyebrow) upgEyebrow.textContent = 'Request · Pay-As-You-Go';
    if (upgTitle)   upgTitle.textContent   = 'Bid Credit';
    if (upgPrice) { upgPrice.textContent = '₹' + CREDIT_PRICE + ' per bid · never expires'; upgPrice.classList.add('coral'); }
    if (upgQtyField) upgQtyField.style.display = '';
    if (upgBtnLabel) upgBtnLabel.textContent = 'Request Credit';
    if (upgSubmit)   upgSubmit.classList.add('credit');
  } else {
    if (upgEyebrow) upgEyebrow.textContent = 'Request · Annual Plan';
    if (upgTitle)   upgTitle.textContent   = 'Premium Plan';
    if (upgPrice) { upgPrice.textContent = '₹' + PREMIUM_PRICE + ' / year · save 50% commission'; upgPrice.classList.remove('coral'); }
    if (upgQtyField) upgQtyField.style.display = 'none';
    if (upgBtnLabel) upgBtnLabel.textContent = 'Request Premium';
    if (upgSubmit)   upgSubmit.classList.remove('credit');
  }
  upgModal.classList.add('open');
  document.body.style.overflow = 'hidden';
  if (typeof lucide !== 'undefined') lucide.createIcons();
}
function closeUpgModal(){
  if (!upgModal) return;
  upgModal.classList.remove('open');
  document.body.style.overflow = '';
}

// Product CTA → open modal with that intent
document.querySelectorAll('.ugd-product-cta[data-intent]').forEach(function(btn){
  btn.addEventListener('click', function(){
    openUpgModal(btn.dataset.intent);
  });
});

// Close handlers (backdrop, X, Cancel, ESC)
if (upgModal) {
  upgModal.addEventListener('click', function(e){
    if (e.target === upgModal) closeUpgModal();
  });
  const _x = document.getElementById('upgModalClose');
  const _c = document.getElementById('upgModalCancel');
  if (_x) _x.addEventListener('click', closeUpgModal);
  if (_c) _c.addEventListener('click', closeUpgModal);
  document.addEventListener('keydown', function(e){
    if (e.key === 'Escape' && upgModal.classList.contains('open')) closeUpgModal();
  });
}

// Upgrade form loading state
const upgradeForm = document.getElementById('upgradeForm');
if (upgradeForm) {
  upgradeForm.addEventListener('submit', function () {
    if (upgSubmit) {
      upgSubmit.innerHTML = '<i data-lucide="loader-2" style="width:13px;height:13px;animation:spin 1s linear infinite;"></i> Submitting…';
      upgSubmit.disabled = true;
      if (typeof lucide !== 'undefined') lucide.createIcons();
    }
  });
}
</script>
<style>
@keyframes spin { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }
</style>
<?php include __DIR__ . '/includes/vendor-rail.php'; ?>
</body>
</html>
