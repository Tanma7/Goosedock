<?php
/**
 * GooseDock — Deal Status & Payment Confirmation
 * Accessible by both client and agency involved in a deal.
 * Shows: stage tracker → commission due → payment instructions → identity reveal.
 */

declare(strict_types=1);
require_once __DIR__ . '/config/auth.php';
requireRole('client,agency');
require_once __DIR__ . '/config/notif_count.php';

$db   = getDB();
$uid  = currentUserId();
$role = currentRole();

$tenderId = (int)($_GET['tender_id'] ?? 0);
if (!$tenderId) {
    setFlash('danger', 'Invalid deal link.');
    redirect($role === 'client' ? 'client/my_tenders.php' : 'agency/my_bids.php');
}

/* ── Load deal — verify current user is a party ──────────────────────────── */
$deal = $db->prepare(
    "SELECT d.*,
            t.title AS tender_title, t.city, t.state, t.pincode, t.value_min, t.value_max,
            t.security_type, t.num_guards,
            b.quoted_price, b.gst_inclusive,
            cu.name AS client_name, cu.email AS client_email, cu.phone AS client_phone, cu.public_id AS client_pid,
            au.name AS agency_name_contact, au.email AS agency_email, au.phone AS agency_phone, au.public_id AS agency_pid,
            c.company_name, c.contact_person, c.gst_no,
            a.agency_name, a.license_no, a.city AS agency_city
     FROM accepted_deals d
     JOIN tenders t  ON t.id  = d.tender_id
     JOIN bids b     ON b.id  = d.bid_id
     JOIN users cu   ON cu.id = d.client_id
     JOIN users au   ON au.id = d.agency_id
     JOIN clients c  ON c.user_id = d.client_id
     JOIN agencies a ON a.user_id = d.agency_id
     WHERE d.tender_id = ?
       AND (d.client_id = ? OR d.agency_id = ?)
     LIMIT 1"
);
$deal->execute([$tenderId, $uid, $uid]);
$deal = $deal->fetch();

if (!$deal) {
    setFlash('danger', 'Deal not found or you are not a party to it.');
    redirect($role === 'client' ? 'client/my_tenders.php' : 'agency/my_bids.php');
}

/* ── Commission row for this user ────────────────────────────────────────── */
$myComm = $db->prepare("SELECT * FROM commissions WHERE deal_id = ? AND payer_type = ?");
$myComm->execute([$deal['id'], $role]);
$myComm = $myComm->fetch();

/* ── Handle payment-proof upload ─────────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'upload_proof' && $myComm) {
    verifyCsrf();
    $uploadedOk = false;
    if (!empty($_FILES['proof']['name']) && $_FILES['proof']['error'] === UPLOAD_ERR_OK) {
        $size = (int)$_FILES['proof']['size'];
        $ext  = strtolower(pathinfo($_FILES['proof']['name'], PATHINFO_EXTENSION));
        $allowedExt = ['jpg','jpeg','png','webp','pdf'];
        if ($size > 0 && $size <= 5 * 1024 * 1024 && in_array($ext, $allowedExt, true)) {
            $dir = __DIR__ . '/uploads/payment_proofs/';
            if (!is_dir($dir)) @mkdir($dir, 0750, true);
            $fname = 'proof_' . $deal['id'] . '_' . $role . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
            if (move_uploaded_file($_FILES['proof']['tmp_name'], $dir . $fname)) {
                $rel = 'uploads/payment_proofs/' . $fname;
                $db->prepare("UPDATE commissions SET proof_path=?, proof_uploaded_at=NOW(), notes=COALESCE(notes,'') WHERE id=?")
                   ->execute([$rel, (int)$myComm['id']]);

                /* Notify admins */
                $adminIds = $db->query("SELECT id FROM users WHERE role='admin'")->fetchAll(PDO::FETCH_COLUMN);
                $note = ucfirst($role) . ' uploaded payment proof for Deal #' . $deal['id'] . '. Please verify.';
                $stm = $db->prepare("INSERT INTO notifications (user_id,message,type,link) VALUES (?,?,?,?)");
                foreach ($adminIds as $aid) {
                    $stm->execute([$aid, $note, 'payment_due', APP_URL.'/admin/approve_deals.php']);
                }

                $uploadedOk = true;
                setFlash('success', 'Payment proof uploaded. Our team will verify and confirm within a few hours.');
            }
        }
        if (!$uploadedOk) {
            setFlash('danger', 'Upload failed. Please send a JPG/PNG/PDF up to 5 MB.');
        }
    } else {
        setFlash('warning', 'Please attach a screenshot or PDF before submitting.');
    }
    redirect('payment_confirmation.php?tender_id=' . $tenderId);
}

/* ── Stage logic ─────────────────────────────────────────────────────────── */
$revealed      = !empty($deal['revealed_at']);
$adminApproved = (bool)$deal['admin_approved'];
/* Clients no longer pay commission — auto-mark client_paid the moment admin approves the deal */
if ($role === 'client' && $adminApproved && empty($deal['client_paid'])) {
    $db->prepare("UPDATE accepted_deals SET client_paid = 1 WHERE id = ?")->execute([$deal['id']]);
    $deal['client_paid'] = 1;
}

$myPaid        = $role === 'client' ? (bool)$deal['client_paid'] : (bool)$deal['agency_paid'];
$otherPaid     = $role === 'client' ? (bool)$deal['agency_paid'] : (bool)$deal['client_paid'];
$bothPaid      = $deal['client_paid'] && $deal['agency_paid'];

// 1 = pending admin  2 = payment due  3 = waiting other party  4 = revealed
if (!$adminApproved) $stage = 1;
elseif (!$myPaid)    $stage = 2;
elseif (!$otherPaid) $stage = 3;
else                 $stage = 4;

$flash       = getFlash();
$isPrem      = isPremium();
$backUrl     = $role === 'client' ? APP_URL . '/client/my_tenders.php' : APP_URL . '/agency/my_bids.php';
$dashUrl     = $role === 'client' ? APP_URL . '/client/dashboard.php'  : APP_URL . '/agency/dashboard.php';
$portalLabel = $role === 'client' ? 'Client Portal' : 'Agency Portal';
$otherLabel  = $role === 'client' ? 'security agency' : 'client';

$extraCss = <<<CSS
/* ── Payment Confirmation page ───────────────────────────────── */

/* ── Editorial Stage Tracker ─────────────────────────────────────── */
.stage-track{
  position:relative;
  display:flex;align-items:flex-start;
  background:linear-gradient(180deg,#fffbf2 0%,#fff 100%);
  border:1px solid rgba(26,20,20,.08);
  border-left:3px solid #2c6a54;
  padding:24px 28px 20px;margin-bottom:24px;
  box-shadow:0 6px 18px rgba(44,106,84,.08),0 1px 3px rgba(0,0,0,.04),inset 0 1px 0 rgba(255,255,255,.7);
  overflow-x:auto;
}
.stage-track::before{
  content:'';position:absolute;top:0;left:0;right:0;height:3px;
  background:linear-gradient(90deg,#2c6a54 0%,#c0654a 50%,#fbbf24 100%);
}
.stage-step{flex:1;min-width:96px;display:flex;flex-direction:column;align-items:center;position:relative;}
.stage-step:not(:last-child)::after{
  content:'';position:absolute;top:21px;left:calc(50% + 24px);right:calc(-50% + 24px);
  height:3px;background:rgba(26,20,20,.08);
  border-radius:2px;
  box-shadow:inset 0 1px 2px rgba(0,0,0,.06);
  z-index:0;
}
.stage-step.done:not(:last-child)::after{
  background:linear-gradient(90deg,#2c6a54 0%,#c0654a 100%);
  box-shadow:0 0 8px rgba(192,101,74,.35),inset 0 1px 0 rgba(255,255,255,.25);
}

.ss-bubble{
  width:42px;height:42px;border-radius:50%;
  display:flex;align-items:center;justify-content:center;
  font-family:'Plus Jakarta Sans',sans-serif;font-size:.9rem;font-weight:900;
  z-index:1;position:relative;
  background:#fff;color:rgba(26,20,20,.4);
  border:1px solid rgba(26,20,20,.12);
  box-shadow:0 3px 7px rgba(0,0,0,.06),inset 0 1px 0 rgba(255,255,255,.8),inset 0 -1px 0 rgba(0,0,0,.04);
  transition:transform .25s cubic-bezier(.4,0,.2,1);
}

/* DONE — emerald solid 3D */
.stage-step.done .ss-bubble{
  background:radial-gradient(circle at 30% 25%,#1e7456,#2c6a54 60%,#062f23 100%);
  color:#fffbf2;border-color:#2c6a54;
  box-shadow:0 8px 16px rgba(44,106,84,.4),0 2px 4px rgba(0,0,0,.08),inset 0 2px 0 rgba(255,255,255,.22),inset 0 -2px 0 rgba(0,0,0,.18);
  transform:perspective(180px) rotateX(8deg);
}
.stage-step.done .ss-bubble::before{
  content:'';position:absolute;top:4px;left:9px;
  width:10px;height:6px;border-radius:50%;
  background:radial-gradient(ellipse,rgba(255,255,255,.55),rgba(255,255,255,0) 70%);
}
.stage-step.done .ss-bubble i{filter:drop-shadow(0 1px 2px rgba(0,0,0,.35));position:relative;z-index:1}

/* ACTIVE — coral pulsing glow 3D */
.stage-step.active .ss-bubble{
  background:radial-gradient(circle at 30% 25%,#c0654a,#c0654a 60%,#c0654a 100%);
  color:#fffbf2;border-color:#c0654a;
  box-shadow:
    0 0 0 5px rgba(192,101,74,.2),
    0 10px 22px rgba(192,101,74,.5),
    0 2px 4px rgba(0,0,0,.07),
    inset 0 2px 0 rgba(255,255,255,.3),inset 0 -2px 0 rgba(0,0,0,.12);
  transform:perspective(180px) rotateX(8deg) scale(1.08);
  animation:ssActivePulse 2s ease-in-out infinite;
}
.stage-step.active .ss-bubble::before{
  content:'';position:absolute;top:4px;left:11px;
  width:11px;height:6px;border-radius:50%;
  background:radial-gradient(ellipse,rgba(255,255,255,.6),rgba(255,255,255,0) 70%);
}
@keyframes ssActivePulse{
  0%,100%{box-shadow:0 0 0 5px rgba(192,101,74,.2),0 10px 22px rgba(192,101,74,.5),0 2px 4px rgba(0,0,0,.07),inset 0 2px 0 rgba(255,255,255,.3),inset 0 -2px 0 rgba(0,0,0,.12);}
  50%   {box-shadow:0 0 0 10px rgba(192,101,74,.05),0 14px 28px rgba(192,101,74,.6),0 2px 4px rgba(0,0,0,.07),inset 0 2px 0 rgba(255,255,255,.3),inset 0 -2px 0 rgba(0,0,0,.12);}
}

.ss-label{
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.62rem;font-weight:800;letter-spacing:1.2px;text-transform:uppercase;
  color:rgba(26,20,20,.45);
  margin-top:11px;text-align:center;line-height:1.3;
  transition:color .2s;
}
.stage-step.done   .ss-label{color:#2c6a54}
.stage-step.active .ss-label{color:#c0654a}
.stage-step.active .ss-label::after{
  content:'';display:block;width:18px;height:2px;
  background:linear-gradient(90deg,#2c6a54,#c0654a);
  margin:5px auto 0;border-radius:2px;
}

@media(max-width:640px){
  .stage-track{padding:18px 14px 14px}
  .stage-step{min-width:80px}
  .ss-bubble{width:36px;height:36px;font-size:.8rem}
  .stage-step:not(:last-child)::after{top:18px;left:calc(50% + 20px);right:calc(-50% + 20px)}
  .ss-label{font-size:.56rem;letter-spacing:.8px;margin-top:8px}
}

/* ── Editorial Deal Summary ────────────────────────────────────── */
.deal-summary{
  position:relative;
  background:linear-gradient(180deg,#fff 0%,#fffbf2 100%);
  border:1px solid rgba(26,20,20,.08);
  border-left:3px solid #c0654a;
  padding:22px 26px 20px;margin-bottom:22px;
  box-shadow:0 6px 18px rgba(44,106,84,.08),0 1px 3px rgba(0,0,0,.04),inset 0 1px 0 rgba(255,255,255,.7);
  overflow:hidden;
}
.deal-summary::before{
  content:'';position:absolute;top:0;left:0;right:0;height:2px;
  background:linear-gradient(90deg,transparent 0%,rgba(192,101,74,.4) 50%,transparent 100%);
}
.ds-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:18px;padding-bottom:14px;border-bottom:1px dashed rgba(44,106,84,.15);}
.ds-eyebrow{
  display:inline-flex;align-items:center;gap:6px;
  font-family:'Plus Jakarta Sans',sans-serif;font-size:.58rem;font-weight:800;letter-spacing:1.6px;text-transform:uppercase;
  color:#c0654a;margin-bottom:6px;
}
.ds-eyebrow svg{width:11px;height:11px}
.ds-title{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.2rem;font-weight:900;color:#2c6a54;letter-spacing:-.4px;line-height:1.25;}
.deal-id-chip{
  display:inline-flex;align-items:center;gap:5px;
  padding:5px 12px;
  background:linear-gradient(180deg,#2c6a54,#062f23);
  color:#fffbf2;
  font-family:'Inter',monospace;font-size:.7rem;font-weight:800;letter-spacing:.5px;
  border:1px solid rgba(0,0,0,.1);border-bottom:2px solid #c0654a;
  box-shadow:0 4px 10px rgba(44,106,84,.3),inset 0 1px 0 rgba(255,255,255,.15);
  text-transform:uppercase;
}
.ds-grid{
  display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:14px 24px;
}
.ds-item{
  position:relative;
  padding-left:14px;
  border-left:2px solid rgba(44,106,84,.12);
}
.ds-item:nth-child(1){border-left-color:#c0654a}
.ds-item:nth-child(2){border-left-color:#fbbf24}
.ds-item-label{
  display:flex;align-items:center;gap:5px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.58rem;font-weight:800;letter-spacing:1.4px;text-transform:uppercase;
  color:rgba(26,20,20,.5);margin-bottom:5px;
}
.ds-item-label svg{width:10px;height:10px;color:#c0654a}
.ds-item-val{
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.95rem;font-weight:800;color:#1a1414;
  letter-spacing:-.2px;line-height:1.3;
  display:flex;align-items:center;gap:6px;
}
.ds-item-val.ds-money{
  font-size:1.2rem;color:#2c6a54;letter-spacing:-.5px;
}
.ds-item-val .ds-status-pill{
  display:inline-flex;align-items:center;gap:5px;
  padding:3px 10px;border-radius:999px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.66rem;font-weight:800;letter-spacing:.8px;text-transform:uppercase;
  border:1px solid;
}
.ds-status-pill.amber{background:rgba(251,191,36,.12);color:#B45309;border-color:rgba(251,191,36,.4)}
.ds-status-pill.coral{background:rgba(192,101,74,.12);color:#c0654a;border-color:rgba(192,101,74,.4)}
.ds-status-pill.emerald{background:rgba(5,150,105,.12);color:#059669;border-color:rgba(5,150,105,.4)}

/* Wait card */
.wait-card{background:#fff;border:1.5px solid var(--border);border-radius:12px;padding:42px 28px;text-align:center;margin-bottom:22px;}
.wait-icon{font-size:2.8rem;margin-bottom:14px;}
.wait-card h3{font-size:1.05rem;font-weight:700;color:var(--navy);margin-bottom:6px;}
.wait-card p{font-size:.88rem;color:var(--muted);max-width:420px;margin:0 auto;}

/* ── Editorial 3D Payment Box ─────────────────────────────────── */
.pay-box{
  position:relative;
  background:linear-gradient(180deg,#2c6a54 0%,#2c6a54 60%,#062f23 100%);
  color:#fffbf2;
  padding:28px 32px 24px;
  margin-bottom:22px;
  border:1px solid #062f23;
  border-left:3px solid #c0654a;
  box-shadow:0 14px 32px rgba(44,106,84,.3),
             0 4px 8px rgba(0,0,0,.08),
             inset 0 1px 0 rgba(255,255,255,.12),
             inset 0 -1px 0 rgba(0,0,0,.2);
  overflow:hidden;
}
.pay-box::before{
  content:'';position:absolute;top:0;left:0;right:0;height:3px;
  background:linear-gradient(90deg,#c0654a 0%,#fbbf24 50%,#c0654a 100%);
}
.pay-box::after{
  content:'';position:absolute;top:1px;left:0;right:0;height:42%;
  background:linear-gradient(180deg,rgba(255,255,255,.08) 0%,rgba(255,255,255,0) 100%);
  pointer-events:none;
}
.pay-box > *{position:relative;z-index:1;}
.pb-pretitle{
  display:inline-flex;align-items:center;gap:6px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.62rem;font-weight:800;letter-spacing:1.8px;text-transform:uppercase;
  color:#c0654a;
  margin-bottom:8px;
  text-shadow:0 1px 2px rgba(0,0,0,.4);
}
.pb-amount{
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:2.6rem;font-weight:900;
  color:#fbbf24;
  letter-spacing:-1px;line-height:1;
  text-shadow:0 2px 4px rgba(0,0,0,.35);
  margin-bottom:6px;
}
.pb-rate{
  font-family:'Inter',sans-serif;
  font-size:.86rem;color:rgba(255,251,242,.78);
  margin-bottom:20px;line-height:1.55;
}
.pb-rate strong{color:#c0654a;font-weight:800}

/* Payment method tiles — 3D glass chips */
.pay-methods{
  display:grid;
  grid-template-columns:repeat(auto-fit,minmax(190px,1fr));
  gap:12px;margin-top:8px;
}
.pay-method{
  background:linear-gradient(180deg,rgba(255,255,255,.1) 0%,rgba(255,255,255,.04) 100%);
  border:1px solid rgba(255,255,255,.18);
  border-left:2px solid #c0654a;
  padding:14px 16px;
  box-shadow:inset 0 1px 0 rgba(255,255,255,.12),inset 0 -1px 0 rgba(0,0,0,.2);
  transition:transform .22s cubic-bezier(.4,0,.2,1),background .2s,border-color .2s;
}
.pay-method:hover{
  transform:translateY(-2px);
  background:linear-gradient(180deg,rgba(255,255,255,.16) 0%,rgba(255,255,255,.08) 100%);
  border-color:rgba(192,101,74,.5);
}
.pm-icon{
  width:32px;height:32px;
  display:inline-flex;align-items:center;justify-content:center;
  background:radial-gradient(circle at 30% 25%,#c0654a,#c0654a 60%,#c0654a 100%);
  color:#fffbf2;
  border:1px solid rgba(0,0,0,.15);
  border-radius:50%;
  margin-bottom:10px;
  box-shadow:0 4px 10px rgba(192,101,74,.4),inset 0 1px 0 rgba(255,255,255,.3),inset 0 -1px 0 rgba(0,0,0,.15);
  font-size:.95rem;
}
.pm-icon i{filter:drop-shadow(0 1px 2px rgba(0,0,0,.35))}
.pm-label{
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.58rem;font-weight:800;letter-spacing:1.4px;text-transform:uppercase;
  color:#c0654a;margin-bottom:4px;
}
.pm-val{
  font-family:'Inter',sans-serif;
  font-size:.92rem;font-weight:700;
  color:#fffbf2;word-break:break-all;
  letter-spacing:.2px;
}

.pay-steps{background:#fff;border:1.5px solid var(--border);border-radius:10px;padding:20px 22px;margin-bottom:20px;}
.ps-title{font-size:.85rem;font-weight:700;color:var(--navy);margin-bottom:14px;display:flex;align-items:center;gap:6px;}
.ps-list{list-style:none;padding:0;margin:0;display:flex;flex-direction:column;gap:10px;}
.ps-list li{display:flex;gap:12px;font-size:.86rem;color:var(--text);}
.ps-num{width:24px;height:24px;border-radius:50%;background:var(--navy);color:#fff;font-size:.72rem;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;}

/* Reveal card */
/* ── Editorial Reveal Card ───────────────────────────────────────── */
.reveal-card{
  position:relative;
  background:#fff;
  border:1px solid rgba(26,20,20,.08);
  border-left:3px solid #059669;
  margin-bottom:22px;overflow:hidden;
  box-shadow:0 8px 24px rgba(5,150,105,.1),0 1px 3px rgba(0,0,0,.04);
}
.reveal-card::before{
  content:'';position:absolute;top:0;left:0;right:0;height:3px;
  background:linear-gradient(90deg,#059669 0%,#2c6a54 50%,#c0654a 100%);
}
.reveal-head{
  position:relative;
  background:linear-gradient(180deg,#059669 0%,#047857 100%);
  padding:22px 26px;color:#fffbf2;
  border-bottom:2px solid #c0654a;
  box-shadow:inset 0 1px 0 rgba(255,255,255,.18),inset 0 -1px 0 rgba(0,0,0,.15);
}
.reveal-head::after{
  content:'';position:absolute;top:0;left:0;right:0;height:42%;
  background:linear-gradient(180deg,rgba(255,255,255,.08),rgba(255,255,255,0));
  pointer-events:none;
}
.reveal-head > *{position:relative;z-index:1;}
.reveal-head-title{
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:1.15rem;font-weight:900;letter-spacing:-.3px;
  display:flex;align-items:center;gap:10px;
  text-shadow:0 1px 2px rgba(0,0,0,.25);
}
.reveal-head-sub{
  font-family:'Inter',sans-serif;
  font-size:.85rem;color:rgba(255,251,242,.85);
  margin-top:5px;line-height:1.5;
}
.reveal-body{padding:6px 24px 18px;}

/* Contact rows — structured editorial cards instead of plain table */
.contact-table{
  display:grid;grid-template-columns:1fr;gap:0;width:100%;border-collapse:collapse;
}
.contact-table tr{
  display:grid;
  grid-template-columns:160px 1fr;
  align-items:center;
  padding:14px 16px;margin:0 -16px;
  border-radius:0;
  border-left:2px solid transparent;
  transition:all .18s;
}
.contact-table tr:not(:last-child){border-bottom:1px dashed rgba(44,106,84,.1)}
.contact-table tr:hover{
  background:linear-gradient(90deg,rgba(192,101,74,.05),transparent);
  border-left-color:#c0654a;
}
.contact-table td{
  padding:0;border:none !important;vertical-align:middle;
  font-family:'Inter',sans-serif;font-size:.92rem;
}
.contact-table td:first-child{
  display:flex;align-items:center;gap:7px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.62rem;font-weight:800;letter-spacing:1.6px;text-transform:uppercase;
  color:rgba(26,20,20,.5);
  width:auto;padding-right:14px;
}
.contact-table td:first-child::before{
  content:'';width:6px;height:6px;border-radius:50%;
  background:#c0654a;
  box-shadow:0 0 0 2px rgba(192,101,74,.18);
  flex-shrink:0;
}
.contact-table td:last-child{
  font-weight:700;color:#1a1414;letter-spacing:-.1px;
  word-break:break-word;
}
.contact-table td:last-child a{
  display:inline-flex;align-items:center;gap:6px;
  color:#2c6a54;font-weight:800;text-decoration:none;
  padding:4px 10px;border-radius:0;
  background:rgba(44,106,84,.06);
  border:1px solid rgba(44,106,84,.2);
  transition:all .2s;
  font-size:.84rem;
}
.contact-table td:last-child a:hover{
  background:#2c6a54;color:#fffbf2;border-color:#2c6a54;
  transform:translateY(-1px);
  box-shadow:0 5px 12px rgba(44,106,84,.3);
}
@media(max-width:560px){
  .contact-table tr{grid-template-columns:1fr;gap:4px;padding:12px 16px}
  .contact-table td:first-child{margin-bottom:2px}
}

/* Confetti strip */
.deal-complete-strip{
  position:relative;
  background:linear-gradient(180deg,#c0654a 0%,#c0654a 100%);
  color:#fffbf2;
  padding:14px 22px;margin-bottom:22px;
  display:flex;align-items:center;gap:12px;
  font-family:'Inter',sans-serif;font-size:.9rem;line-height:1.5;
  border:1px solid #c0654a;
  border-left:3px solid #fbbf24;
  box-shadow:0 8px 18px rgba(192,101,74,.32),0 2px 4px rgba(0,0,0,.06),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.12);
  overflow:hidden;
}
.deal-complete-strip::after{
  content:'';position:absolute;top:0;left:0;right:0;height:42%;
  background:linear-gradient(180deg,rgba(255,255,255,.12),rgba(255,255,255,0));
  pointer-events:none;
}
.deal-complete-strip > *{position:relative;z-index:1;}
.deal-complete-strip strong{font-family:'Plus Jakarta Sans',sans-serif;font-weight:900;letter-spacing:.2px;text-shadow:0 1px 2px rgba(0,0,0,.25)}
CSS;
?>
<?php
$activeNav = $role === 'client' ? 'my_tenders' : 'my_bids';
$user      = currentUser();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Deal Status — GooseDock</title>
<link rel="icon" type="image/png" href="<?= APP_URL ?>/assets/img/favicon-32.png"><link rel="icon" type="image/png" sizes="32x32" href="<?= APP_URL ?>/assets/img/favicon-32.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/gd-theme.css">
<script src="<?= APP_URL ?>/assets/js/lucide.min.js"></script>
<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"
      crossorigin="anonymous" referrerpolicy="no-referrer">
<style><?= $extraCss ?></style>
</head>
<body>

<div class="app-shell">
  <?php
    if ($role === 'client')      include __DIR__ . '/client/includes/sidebar.php';
    elseif ($role === 'agency')  include __DIR__ . '/agency/includes/sidebar.php';
  ?>

  <div class="main-content">

    <header class="topbar">
      <div class="topbar-left">
        <button class="topbar-toggle" id="sidebarToggle" aria-label="Toggle menu">
          <i data-lucide="menu" style="width:20px;height:20px;"></i>
        </button>
        <?php require __DIR__ . '/includes/topbar-brand.php'; ?>
        <div class="gd-topbar-head">
          <div class="gd-topbar-eyebrow"><span class="gd-eye-dot"></span> Deal Tracker</div>
          <h1 class="gd-topbar-title">Deal Status <span class="gd-topbar-accent">/</span> <em>#<?= $deal['id'] ?> · <?= e($deal['tender_title']) ?></em></h1>
        </div>
      </div>
      <div class="topbar-right">
        <a href="<?= APP_URL ?>/notifications.php" class="topbar-icon-btn" title="Notifications" style="position:relative;">
          <i data-lucide="bell" style="width:20px;height:20px;"></i>
          <?php if ($notifCount > 0): ?>
          <span style="position:absolute;top:4px;right:4px;width:8px;height:8px;background:var(--danger);border-radius:50%;border:2px solid white;"></span>
          <?php endif; ?>
        </a>
        <a href="<?= $backUrl ?>" class="btn btn-outline btn-sm hide-on-mobile">
          <i data-lucide="arrow-left" style="width:14px;height:14px;"></i> Back
        </a>
        <?php require __DIR__ . '/includes/topbar-user.php'; ?>
      </div>
    </header>

    <div class="page-content">

      <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
      <?php endif; ?>

      <!-- ── Stage tracker (simplified 2-step) ──────────────────────────── -->
      <div class="stage-track">
        <?php
        // Simplified flow: just acknowledge that the bid is accepted & awarded.
        // The GooseDock team handles the rest offline (admin approval, payment, reveal).
        $stages = [
            1 => ['label' => 'Bid Accepted', 'icon' => 'fa-circle-check'],
            2 => ['label' => 'Bid Awarded',  'icon' => 'fa-trophy'],
        ];
        foreach ($stages as $n => $s):
          // Step 1 = always done (user has reached this page → bid was accepted).
          // Step 2 = active (final visible state; team contacts user from here).
          $isDone   = ($n === 1);
          $isActive = ($n === 2);
        ?>
          <div class="stage-step <?= $isDone ? 'done' : '' ?> <?= $isActive ? 'active' : '' ?>">
            <div class="ss-bubble">
              <?php if ($isDone): ?>
                <i class="fa-solid fa-check"></i>
              <?php elseif ($n === 2): ?>
                <i class="fa-solid fa-trophy" style="font-size:.95rem"></i>
              <?php else: ?>
                <?= $n ?>
              <?php endif; ?>
            </div>
            <div class="ss-label"><?= $s['label'] ?></div>
          </div>
        <?php endforeach; ?>
      </div>

      <!-- ── Deal summary (always shown) ───────────────────────────────── -->
      <div class="deal-summary">
        <div class="ds-head">
          <div>
            <div class="ds-eyebrow">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
              Tender
            </div>
            <div class="ds-title"><?= e($deal['tender_title']) ?></div>
          </div>
          <span class="deal-id-chip">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" style="width:11px;height:11px"><line x1="4" y1="9" x2="20" y2="9"/><line x1="4" y1="15" x2="20" y2="15"/><line x1="10" y1="3" x2="8" y2="21"/><line x1="16" y1="3" x2="14" y2="21"/></svg>
            Deal <?= $deal['id'] ?>
          </span>
        </div>
        <div class="ds-grid">
          <div class="ds-item">
            <div class="ds-item-label">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
              Location
            </div>
            <div class="ds-item-val">
              <?= e($deal['city']) ?><?= $deal['state'] ? ', ' . e($deal['state']) : '' ?><?= !empty($deal['pincode']) ? ' - ' . e($deal['pincode']) : '' ?>
            </div>
          </div>
          <div class="ds-item">
            <div class="ds-item-label">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12"/><path d="M6 8h12"/><path d="m6 13 8.5 8"/><path d="M6 13h3"/><path d="M9 13c6.667 0 6.667-10 0-10"/></svg>
              Contract Value
            </div>
            <div class="ds-item-val ds-money">
              ₹<?= number_format(calculateEffectiveBidTotal($deal['quoted_price'], $deal['gst_inclusive'] ?? 0)) ?>
            </div>
          </div>
          <?php if ($myComm): ?>
          <div class="ds-item">
            <div class="ds-item-label">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="5" x2="5" y2="19"/><circle cx="6.5" cy="6.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/></svg>
              Your Commission (<?= $myComm['rate_pct'] ?>%)
            </div>
            <div class="ds-item-val">₹<?= number_format((float)$myComm['amount']) ?></div>
          </div>
          <?php endif; ?>
          <div class="ds-item">
            <div class="ds-item-label">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
              Status
            </div>
            <div class="ds-item-val">
              <span class="ds-status-pill emerald">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" style="width:11px;height:11px"><polyline points="20 6 9 17 4 12"/></svg>
                Deal Done
              </span>
            </div>
          </div>
          <?php if ($revealed): ?>
          <div class="ds-item">
            <div class="ds-item-label">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
              Revealed On
            </div>
            <div class="ds-item-val" style="color:#059669">
              <?= date('d M Y', strtotime($deal['revealed_at'])) ?>
            </div>
          </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- ── Award Certificate — celebratory bid-awarded panel ─────────── -->
      <div class="award-card">
        <!-- decorative corner ribbons -->
        <span class="award-corner award-corner-tl"></span>
        <span class="award-corner award-corner-tr"></span>
        <span class="award-corner award-corner-bl"></span>
        <span class="award-corner award-corner-br"></span>

        <!-- top ribbon -->
        <div class="award-ribbon">
          <i class="fa-solid fa-medal"></i>
          <span>Officially Awarded</span>
          <i class="fa-solid fa-medal"></i>
        </div>

        <!-- trophy hero -->
        <div class="award-trophy-wrap">
          <div class="award-trophy-halo"></div>
          <div class="award-trophy">
            <i class="fa-solid fa-trophy"></i>
          </div>
          <div class="award-confetti" aria-hidden="true">
            <span style="--c:#c0654a;--d:-90px;--r:-22deg"></span>
            <span style="--c:#2c6a54;--d:-60px;--r:14deg"></span>
            <span style="--c:#fbbf24;--d:-30px;--r:-8deg"></span>
            <span style="--c:#c0654a;--d:30px;--r:18deg"></span>
            <span style="--c:#2c6a54;--d:60px;--r:-12deg"></span>
            <span style="--c:#fbbf24;--d:90px;--r:24deg"></span>
          </div>
        </div>

        <div class="award-kicker">
          <span class="award-kicker-dot"></span> Deal #<?= (int)$deal['id'] ?> · Awarded
        </div>
        <h2 class="award-title">Congratulations!</h2>
        <p class="award-subtitle">
          Your <?= $role === 'agency' ? 'bid' : 'tender' ?> has been <strong>successfully matched</strong>
          <?php if ($role === 'agency'): ?>and awarded to your agency.<?php else: ?>with the winning agency.<?php endif; ?>
        </p>

        <!-- "What's Next" timeline -->
        <div class="award-next">
          <div class="award-next-head">
            <span class="award-next-bar"></span>
            <span class="award-next-label">What Happens Next</span>
            <span class="award-next-bar"></span>
          </div>
          <div class="award-next-grid">
            <div class="award-next-item">
              <span class="award-next-ico"><i class="fa-solid fa-headset"></i></span>
              <strong>Team Will Reach Out</strong>
              <span>A GooseDock specialist will contact you within 24 hours.</span>
            </div>
            <div class="award-next-item">
              <span class="award-next-ico"><i class="fa-solid fa-handshake-angle"></i></span>
              <strong>Engagement Kickoff</strong>
              <span>We coordinate introductions and contractual handover for both parties.</span>
            </div>
            <div class="award-next-item">
              <span class="award-next-ico"><i class="fa-solid fa-shield-halved"></i></span>
              <strong>Backed by GooseDock</strong>
              <span>Verified, anonymous-to-signed handover &mdash; with full platform protection.</span>
            </div>
          </div>
        </div>

        <!-- contact strip -->
        <div class="award-contact">
          <span class="award-contact-lbl">Need help sooner?</span>
          <a class="award-contact-pill award-contact-wa" href="https://wa.me/<?= preg_replace('/[^0-9]/', '', ADMIN_WHATSAPP) ?>" target="_blank" rel="noopener">
            <i class="fa-brands fa-whatsapp"></i> WhatsApp
          </a>
          <a class="award-contact-pill award-contact-em" href="mailto:<?= e(ADMIN_EMAIL) ?>">
            <i class="fa-solid fa-envelope"></i> <?= e(ADMIN_EMAIL) ?>
          </a>
        </div>
      </div>

      <style>
        /* ── Award certificate — celebratory bid-awarded panel ───────── */
        .award-card{
          position:relative;
          background:
            radial-gradient(circle at 12% 8%, rgba(192,101,74,.08) 0%, transparent 38%),
            radial-gradient(circle at 88% 92%, rgba(44,106,84,.08) 0%, transparent 42%),
            linear-gradient(180deg, #fffbf2 0%, #ffffff 100%);
          border:1px solid rgba(44,106,84,.18);
          border-left:3px solid #2c6a54;
          padding:64px 30px 36px;
          margin-bottom:22px;
          box-shadow:
            0 18px 40px rgba(44,106,84,.12),
            0 4px 10px rgba(0,0,0,.05),
            inset 0 1px 0 rgba(255,255,255,.85);
          overflow:hidden;
          text-align:center;
        }
        .award-card::before{
          content:'';position:absolute;top:0;left:0;right:0;height:4px;
          background:linear-gradient(90deg, #2c6a54 0%, #fbbf24 35%, #c0654a 65%, #2c6a54 100%);
          background-size:200% 100%;
          animation:awardShimmer 8s linear infinite;
        }
        @keyframes awardShimmer{
          0%{background-position:0% 0}
          100%{background-position:200% 0}
        }
        .award-card::after{
          content:'';position:absolute;inset:0;pointer-events:none;
          background-image:
            radial-gradient(circle, rgba(44,106,84,.05) 1px, transparent 1px);
          background-size:22px 22px;
          opacity:.5;
          mask-image:radial-gradient(ellipse at center, rgba(0,0,0,.9) 0%, transparent 75%);
        }
        .award-card > *{position:relative;z-index:1}

        /* decorative corner brackets */
        .award-corner{
          position:absolute;width:22px;height:22px;border:2px solid rgba(192,101,74,.4);
          z-index:2;pointer-events:none;
        }
        .award-corner-tl{top:14px;left:14px;border-right:0;border-bottom:0}
        .award-corner-tr{top:14px;right:14px;border-left:0;border-bottom:0}
        .award-corner-bl{bottom:14px;left:14px;border-right:0;border-top:0}
        .award-corner-br{bottom:14px;right:14px;border-left:0;border-top:0}

        /* top ribbon */
        .award-ribbon{
          position:absolute;top:18px;left:50%;transform:translateX(-50%);
          display:inline-flex;align-items:center;gap:9px;
          padding:5px 18px;
          background:linear-gradient(180deg, #fbbf24 0%, #c89a1c 100%);
          color:#3b2606;
          font-family:'Plus Jakarta Sans',sans-serif;font-size:.62rem;font-weight:900;
          letter-spacing:1.8px;text-transform:uppercase;
          border:1px solid rgba(140,90,10,.4);
          border-radius:0;
          box-shadow:
            0 6px 14px rgba(192,148,30,.45),
            inset 0 1px 0 rgba(255,255,255,.5),
            inset 0 -1px 0 rgba(0,0,0,.18);
          z-index:3;
          white-space:nowrap;
        }
        .award-ribbon i{font-size:.85rem;color:#3b2606;filter:drop-shadow(0 1px 0 rgba(255,255,255,.4))}

        /* trophy hero */
        .award-trophy-wrap{
          position:relative;margin:6px auto 20px;
          width:118px;height:118px;
          display:flex;align-items:center;justify-content:center;
        }
        .award-trophy-halo{
          position:absolute;inset:-10px;border-radius:50%;
          background:radial-gradient(circle, rgba(251,191,36,.45) 0%, rgba(251,191,36,0) 65%);
          animation:awardHaloPulse 3s ease-in-out infinite;
        }
        @keyframes awardHaloPulse{
          0%,100%{transform:scale(1);opacity:.7}
          50%{transform:scale(1.12);opacity:1}
        }
        .award-trophy{
          position:relative;
          width:94px;height:94px;border-radius:50%;
          display:flex;align-items:center;justify-content:center;
          background:
            radial-gradient(circle at 30% 28%, #ffd966 0%, #f4a91d 40%, #b97607 100%);
          color:#5a2f02;
          font-size:2.4rem;
          border:2px solid rgba(91,49,3,.45);
          box-shadow:
            0 16px 32px rgba(192,101,74,.35),
            0 4px 8px rgba(0,0,0,.12),
            inset 0 3px 0 rgba(255,255,255,.45),
            inset 0 -3px 0 rgba(0,0,0,.22);
          transform:perspective(220px) rotateX(8deg);
          animation:awardTrophyIn .9s cubic-bezier(.34,1.42,.64,1) .1s both;
        }
        @keyframes awardTrophyIn{
          0%{opacity:0;transform:perspective(220px) rotateX(8deg) scale(.4) rotate(-12deg)}
          60%{opacity:1;transform:perspective(220px) rotateX(8deg) scale(1.12) rotate(6deg)}
          100%{opacity:1;transform:perspective(220px) rotateX(8deg) scale(1) rotate(0)}
        }
        .award-trophy i{filter:drop-shadow(0 2px 3px rgba(0,0,0,.25));position:relative;z-index:1}
        .award-trophy::before{
          content:'';position:absolute;top:8px;left:18px;
          width:24px;height:14px;border-radius:50%;
          background:radial-gradient(ellipse, rgba(255,255,255,.6) 0%, rgba(255,255,255,0) 70%);
          z-index:0;
        }

        /* confetti dots */
        .award-confetti{position:absolute;inset:0;pointer-events:none}
        .award-confetti span{
          position:absolute;top:50%;left:50%;
          width:8px;height:14px;
          background:var(--c);
          transform:translate(calc(var(--d) - 4px), -7px) rotate(var(--r));
          opacity:0;
          animation:awardConfetti 1.2s cubic-bezier(.4,0,.2,1) .35s forwards;
          border-radius:1px;
        }
        @keyframes awardConfetti{
          0%{opacity:0;transform:translate(-4px, -7px) rotate(0)}
          40%{opacity:1}
          100%{opacity:.85;transform:translate(calc(var(--d) - 4px), calc(-7px - 24px)) rotate(var(--r))}
        }

        /* headings */
        .award-kicker{
          display:inline-flex;align-items:center;gap:7px;
          padding:5px 13px;margin-bottom:14px;
          background:rgba(192,101,74,.08);
          border:1px solid rgba(192,101,74,.3);
          font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:800;
          color:#c0654a;letter-spacing:1.6px;text-transform:uppercase;
        }
        .award-kicker-dot{
          width:6px;height:6px;border-radius:50%;background:#c0654a;
          box-shadow:0 0 8px rgba(192,101,74,.7);
          animation:awardDotPulse 1.6s ease-in-out infinite;
        }
        @keyframes awardDotPulse{
          0%,100%{transform:scale(1);opacity:1}
          50%{transform:scale(1.4);opacity:.6}
        }
        .award-title{
          font-family:'Plus Jakarta Sans',sans-serif;
          font-size:clamp(1.6rem, 3.4vw, 2.2rem);
          font-weight:900;letter-spacing:-.8px;line-height:1.1;
          background:linear-gradient(180deg, #2c6a54 0%, #1d4a3a 100%);
          -webkit-background-clip:text;-webkit-text-fill-color:transparent;
          background-clip:text;color:#2c6a54;
          margin:0 0 10px;
        }
        .award-subtitle{
          font-family:'Inter',sans-serif;
          font-size:1rem;line-height:1.55;
          color:rgba(26,20,20,.7);
          max-width:540px;margin:0 auto 32px;
        }
        .award-subtitle strong{color:#2c6a54;font-weight:700}

        /* "What's Next" */
        .award-next{margin:30px auto 24px;max-width:780px}
        .award-next-head{
          display:flex;align-items:center;gap:14px;
          margin-bottom:20px;
        }
        .award-next-bar{
          flex:1;height:1px;
          background:linear-gradient(90deg, transparent, rgba(44,106,84,.3) 50%, transparent);
        }
        .award-next-label{
          font-family:'Plus Jakarta Sans',sans-serif;font-size:.62rem;font-weight:800;
          letter-spacing:2px;text-transform:uppercase;color:#2c6a54;
          white-space:nowrap;
        }
        .award-next-grid{
          display:grid;grid-template-columns:repeat(3, 1fr);gap:14px;
          text-align:left;
        }
        .award-next-item{
          position:relative;
          background:#fff;
          border:1px solid rgba(44,106,84,.15);
          border-left:3px solid #c0654a;
          padding:16px 16px 14px;
          box-shadow:0 4px 10px rgba(44,106,84,.06), inset 0 1px 0 rgba(255,255,255,.8);
          transition:transform .25s cubic-bezier(.4,0,.2,1), box-shadow .25s;
        }
        .award-next-item:hover{
          transform:translateY(-2px);
          box-shadow:0 8px 18px rgba(44,106,84,.12), inset 0 1px 0 rgba(255,255,255,.8);
        }
        .award-next-item:nth-child(2){border-left-color:#fbbf24}
        .award-next-item:nth-child(3){border-left-color:#2c6a54}
        .award-next-ico{
          display:inline-flex;align-items:center;justify-content:center;
          width:34px;height:34px;
          background:radial-gradient(circle at 30% 28%, #c0654a, #8a3f2a 100%);
          color:#fffbf2;font-size:.92rem;
          margin-bottom:10px;
          box-shadow:0 4px 10px rgba(192,101,74,.35), inset 0 1px 0 rgba(255,255,255,.25);
        }
        .award-next-item:nth-child(2) .award-next-ico{
          background:radial-gradient(circle at 30% 28%, #fbbf24, #b88410 100%);
          color:#3b2606;
          box-shadow:0 4px 10px rgba(192,148,30,.4), inset 0 1px 0 rgba(255,255,255,.35);
        }
        .award-next-item:nth-child(3) .award-next-ico{
          background:radial-gradient(circle at 30% 28%, #2c6a54, #1d4a3a 100%);
          color:#fffbf2;
          box-shadow:0 4px 10px rgba(44,106,84,.4), inset 0 1px 0 rgba(255,255,255,.2);
        }
        .award-next-item strong{
          display:block;
          font-family:'Plus Jakarta Sans',sans-serif;font-size:.86rem;font-weight:800;
          color:#1a1414;letter-spacing:-.2px;
          margin-bottom:4px;
        }
        .award-next-item span{
          display:block;
          font-family:'Inter',sans-serif;font-size:.78rem;line-height:1.5;
          color:rgba(26,20,20,.6);
        }

        /* Contact strip */
        .award-contact{
          display:flex;align-items:center;justify-content:center;gap:10px;flex-wrap:wrap;
          margin-top:22px;padding-top:22px;
          border-top:1px dashed rgba(44,106,84,.18);
        }
        .award-contact-lbl{
          font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;font-weight:700;
          color:rgba(26,20,20,.55);letter-spacing:.5px;
        }
        .award-contact-pill{
          display:inline-flex;align-items:center;gap:7px;
          padding:8px 14px;
          font-family:'Plus Jakarta Sans',sans-serif;font-size:.74rem;font-weight:800;
          letter-spacing:.5px;text-decoration:none;
          border:1px solid;
          transition:all .22s cubic-bezier(.4,0,.2,1);
        }
        .award-contact-pill i{font-size:.92rem}
        .award-contact-wa{
          background:#fff;color:#128c4f;border-color:rgba(18,140,79,.35);
          box-shadow:0 3px 8px rgba(18,140,79,.12);
        }
        .award-contact-wa:hover{
          background:#128c4f;color:#fff;border-color:#128c4f;
          transform:translateY(-1px);
          box-shadow:0 6px 14px rgba(18,140,79,.4);
        }
        .award-contact-em{
          background:#fff;color:#2c6a54;border-color:rgba(44,106,84,.35);
          box-shadow:0 3px 8px rgba(44,106,84,.1);
        }
        .award-contact-em:hover{
          background:#2c6a54;color:#fff;border-color:#2c6a54;
          transform:translateY(-1px);
          box-shadow:0 6px 14px rgba(44,106,84,.35);
        }

        @media (max-width: 640px){
          .award-card{padding:54px 18px 28px}
          .award-ribbon{font-size:.56rem;padding:4px 14px;letter-spacing:1.2px}
          .award-trophy-wrap{width:96px;height:96px;margin-bottom:14px}
          .award-trophy{width:76px;height:76px;font-size:2rem}
          .award-next-grid{grid-template-columns:1fr;gap:10px}
          .award-corner{width:16px;height:16px}
          .award-contact{flex-direction:column;gap:8px}
          .award-contact-pill{width:100%;justify-content:center}
        }
      </style>


    </div><!-- /page-content -->
  </div><!-- /main-content -->
</div><!-- /app-shell -->
<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<script>if (typeof lucide !== 'undefined') lucide.createIcons();</script>
</body>
</html>

