<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('client');
require_once __DIR__ . '/../config/notif_count.php';

$uid    = currentUserId();
$db     = getDB();
$isPrem = true;  // Clients are all treated as premium — no upgrade, no hidden blocks

/* Overage calculation — 4th tender onwards in a month requires a paid credit */
$_clientPostedThisMonth = clientTendersThisMonth($uid);
$_clientNeedsCredit     = $_clientPostedThisMonth >= CLIENT_FREE_TENDERS;

/* Load paid credits balance */
$_credStmt = $db->prepare("SELECT COALESCE(tender_credits, 0) FROM users WHERE id = ?");
$_credStmt->execute([$uid]);
$_clientCredits = (int)$_credStmt->fetchColumn();

/* Blocked if they need a credit but have none */
$_clientBlocked = $_clientNeedsCredit && $_clientCredits <= 0;

/* Pending proof check — already submitted, awaiting admin review */
$_pendingProof = $db->prepare("SELECT id, uploaded_at FROM tender_credit_proofs WHERE user_id = ? AND status = 'pending' ORDER BY id DESC LIMIT 1");
$_pendingProof->execute([$uid]);
$_pendingProof = $_pendingProof->fetch();

/* Handle upload */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'upload_credit_proof') {
    verifyCsrf();
    $okUpload = false;
    if (!empty($_FILES['proof']['name']) && $_FILES['proof']['error'] === UPLOAD_ERR_OK) {
        $size = (int)$_FILES['proof']['size'];
        $ext  = strtolower(pathinfo($_FILES['proof']['name'], PATHINFO_EXTENSION));
        if ($size > 0 && $size <= 5 * 1024 * 1024 && in_array($ext, ['jpg','jpeg','png','webp','pdf'], true)) {
            $dir = __DIR__ . '/../uploads/tender_credit_proofs/';
            if (!is_dir($dir)) @mkdir($dir, 0750, true);
            $fname = 'tcredit_' . $uid . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
            if (move_uploaded_file($_FILES['proof']['tmp_name'], $dir . $fname)) {
                $rel = 'uploads/tender_credit_proofs/' . $fname;
                $db->prepare("INSERT INTO tender_credit_proofs (user_id, amount, proof_path) VALUES (?, ?, ?)")
                   ->execute([$uid, (float)CLIENT_OVERAGE_FEE, $rel]);
                /* Notify all admins */
                $adminIds = $db->query("SELECT id FROM users WHERE role='admin'")->fetchAll(PDO::FETCH_COLUMN);
                $stm = $db->prepare("INSERT INTO notifications (user_id, message, type, link) VALUES (?, ?, 'payment_due', ?)");
                $payerName = currentUser()['name'] ?? 'Client';
                foreach ($adminIds as $aid) {
                    $stm->execute([$aid, $payerName . ' submitted ₹' . CLIENT_OVERAGE_FEE . ' tender-credit proof. Please verify.', APP_URL.'/admin/payment_proofs.php?filter=tender_credit']);
                }
                $okUpload = true;
                setFlash('success', 'Payment proof uploaded. Admin will verify and unlock your next tender within 24–48 hours.');
            }
        }
        if (!$okUpload) setFlash('danger', 'Upload failed. Please attach JPG/PNG/PDF under 5 MB.');
    } else {
        setFlash('warning', 'Please attach a screenshot or PDF.');
    }
    redirect('client/post_tender.php');
}

$flash     = getFlash();
$activeNav = 'post_tender';
$commPct   = $isPrem ? COMMISSION_PREMIUM_PCT : COMMISSION_NORMAL_PCT;
$minStart  = date('Y-m-d', strtotime('+15 days'));
$minBidDL  = date('Y-m-d', strtotime('+3 days'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Post a Tender — GooseDock</title>
  <link rel="icon" type="image/x-icon" href="<?= APP_URL ?>/favicon.ico">
  <meta name="theme-color" content="#2c6a54">
  <script src="<?= APP_URL ?>/assets/js/lucide.min.js"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/gd-theme.css">
  <style>
    *,*::before,*::after{box-sizing:border-box}
    body{background:#FAF9F5;color:#1a1414;font-family:'Inter',sans-serif;margin:0}
    body::before{content:'';position:fixed;inset:0;background-image:radial-gradient(circle,rgba(26,20,20,.05) 1px,transparent 1px);background-size:40px 40px;z-index:-1;pointer-events:none;opacity:.5}

    .pt-shell{max-width:760px;margin:0 auto;padding:28px 20px 80px;transition:max-width .3s ease;}
    .pt-shell.wide{max-width:940px;}
    .pt-card{
      background:rgba(255,250,240,.95);
      border:1px solid rgba(0,0,0,.12);
      border-top:3px solid #c0654a;
      padding:32px 32px 28px;
      box-shadow:0 22px 60px rgba(44,106,84,.18),0 6px 14px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.8);
      position:relative; /* no overflow:hidden — lets dropdowns escape */
    }
    .pt-card::before{content:'';position:absolute;inset:0;background:transparent;pointer-events:none;z-index:0}
    .pt-card > *{position:relative;z-index:1}

    .pt-brand{display:flex;align-items:center;gap:14px;margin-bottom:22px;padding-bottom:18px;border-bottom:1px dashed rgba(0,0,0,.12)}
    .pt-brand-logo{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.3rem;font-weight:900;color:#1a1414;letter-spacing:-.3px;text-decoration:none}
    .pt-brand-logo em{font-style:normal;color:#c0654a;font-weight:900}
    .pt-brand-meta{flex:1;padding-left:14px;border-left:2px solid rgba(192,101,74,.25);min-width:0}
    .pt-brand-tag{font-family:'Plus Jakarta Sans',sans-serif;font-size:.82rem;font-weight:800;color:#1a1414;letter-spacing:.5px;text-transform:uppercase;line-height:1.1}
    .pt-brand-sub{font-size:.7rem;color:rgba(26,20,20,.52);font-weight:500;margin-top:3px}

    .pt-progress{display:flex;gap:5px;justify-content:center;padding:0 0 18px;flex-wrap:wrap}
    .pt-dot{width:8px;height:8px;background:rgba(0,0,0,.15);transition:all .35s cubic-bezier(.22,1,.36,1)}
    .pt-dot.done{background:#c0654a;box-shadow:0 0 6px rgba(192,101,74,.4)}
    .pt-dot.active{background:#2c6a54;width:24px;box-shadow:0 0 8px rgba(44,106,84,.5)}
    .pt-step-count{text-align:center;font-size:.7rem;color:rgba(26,20,20,.5);font-weight:800;letter-spacing:2px;text-transform:uppercase;margin-bottom:8px}

    .pt-stage{min-height:280px;display:flex;flex-direction:column;justify-content:center;animation:pt-in .45s cubic-bezier(.22,1,.36,1) both}
    @keyframes pt-in{from{opacity:0;transform:translateY(16px)}to{opacity:1;transform:translateY(0)}}
    @keyframes pt-out{from{opacity:1;transform:translateY(0)}to{opacity:0;transform:translateY(-16px)}}
    .pt-stage.leaving{animation:pt-out .28s cubic-bezier(.4,0,1,1) both}

    .pt-q{font-family:'Plus Jakarta Sans',sans-serif;font-size:clamp(1.4rem,2.6vw,1.9rem);font-weight:800;color:#1a1414;line-height:1.15;letter-spacing:-.6px;margin-bottom:8px}
    .pt-q em{font-style:normal;color:#c0654a;font-weight:900}
    .pt-hint{font-size:.82rem;color:rgba(26,20,20,.52);margin-bottom:22px;font-weight:500}

    /* Inputs */
    .pt-field{display:flex;gap:10px;align-items:stretch;margin-bottom:6px}
    .pt-field input, .pt-field select{
      flex:1;height:56px;padding:0 18px;background:#ffffff;
      border:1px solid rgba(0,0,0,.15);border-bottom:2px solid #c0654a;
      font-family:'Inter',sans-serif;font-size:1.02rem;font-weight:500;color:#1a1414;
      outline:none;transition:all .22s cubic-bezier(.4,0,.2,1);
      box-shadow:inset 0 1px 0 rgba(255,255,255,.6),0 1px 2px rgba(0,0,0,.03);
    }
    .pt-field input::placeholder{color:rgba(26,20,20,.3);font-weight:400}
    .pt-field input:focus, .pt-field select:focus{border-color:#c0654a;border-bottom-color:#2c6a54;background:#fff;box-shadow:0 0 0 3px rgba(192,101,74,.15)}
    .pt-field input.has-err{border-color:#dc2626;box-shadow:0 0 0 3px rgba(220,38,38,.15);animation:shake .35s}
    @keyframes shake{10%,90%{transform:translateX(-2px)}20%,80%{transform:translateX(3px)}30%,50%,70%{transform:translateX(-5px)}40%,60%{transform:translateX(5px)}}

    .pt-field-row{display:grid;grid-template-columns:1fr 1fr;gap:10px}

    /* Custom city combobox */
    .pt-city-combo{position:relative}
    .pt-city-trigger{
      display:flex;align-items:center;justify-content:space-between;
      height:56px;padding:0 18px;cursor:pointer;
      background:#ffffff;
      border:1px solid rgba(0,0,0,.15);border-bottom:2px solid #c0654a;
      font-family:'Inter',sans-serif;font-size:1.02rem;font-weight:500;color:#1a1414;
      box-shadow:inset 0 1px 0 rgba(255,255,255,.6),0 1px 2px rgba(0,0,0,.03);
      transition:all .22s;
    }
    .pt-city-trigger:hover{border-color:#c0654a;background:#fff}
    .pt-city-combo.open .pt-city-trigger{border-color:#2c6a54;background:#fff;box-shadow:0 0 0 3px rgba(192,101,74,.15)}
    .pt-city-combo.open .pt-city-trigger svg{transform:rotate(180deg)}
    .pt-city-trigger svg{transition:transform .22s;flex-shrink:0}
    .pt-city-combo.open{z-index:100}
    .pt-city-panel{
      position:absolute;top:calc(100% + 6px);left:0;right:0;
      background:#fff;border:1px solid rgba(0,0,0,.15);border-top:3px solid #c0654a;
      box-shadow:0 22px 50px rgba(44,106,84,.28),0 8px 20px rgba(0,0,0,.15),inset 0 1px 0 rgba(255,255,255,.8);
      z-index:500;max-height:360px;display:flex;flex-direction:column;
      animation:pt-pop .22s cubic-bezier(.22,1,.36,1) both;
    }
    .pt-city-combo.open ~ *, .pt-city-combo.open .pt-next { position:relative; }
    /* Dim the controls bar when city panel is open so it doesn't fight visually */
    body.pt-city-open .pt-controls{opacity:.35;pointer-events:none;transition:opacity .2s}
    @keyframes pt-pop{from{opacity:0;transform:translateY(-6px)}to{opacity:1;transform:translateY(0)}}
    .pt-city-search{display:flex;align-items:center;gap:8px;padding:10px 14px;border-bottom:1px dashed rgba(192,101,74,.25);background:rgba(192,101,74,.04)}
    .pt-city-search input{flex:1;border:none;outline:none;background:transparent;font-family:'Inter',sans-serif;font-size:.92rem;font-weight:500;color:#1a1414;padding:4px 0}
    .pt-city-search input::placeholder{color:rgba(26,20,20,.35)}
    .pt-city-list{flex:1;overflow-y:auto;max-height:300px;min-height:180px;background:#fff}
    .pt-city-list::-webkit-scrollbar{width:6px}
    .pt-city-list::-webkit-scrollbar-thumb{background:rgba(192,101,74,.35)}
    .pt-city-opt{padding:10px 16px;font-family:'Inter',sans-serif;font-size:.92rem;color:#1a1414;cursor:pointer;border-left:3px solid transparent;transition:all .15s}
    .pt-city-opt:hover,.pt-city-opt.hl{background:rgba(192,101,74,.08);border-left-color:#c0654a;color:#2c6a54;font-weight:600}
    .pt-city-opt.sel{background:#2c6a54;color:#fff;border-left-color:#c0654a;font-weight:700}
    .pt-city-opt.sel:hover{background:#2c6a54}
    .pt-city-empty{padding:20px 16px;text-align:center;font-family:'Inter',sans-serif;font-size:.86rem;color:rgba(26,20,20,.45);font-style:italic}
    .pt-city-disabled{padding:20px 16px;text-align:center;font-family:'Inter',sans-serif;font-size:.86rem;color:rgba(26,20,20,.4)}

    /* Choice cards (radio) */
    .pt-choices{display:grid;gap:10px;margin-bottom:6px}
    .pt-choices.cols-2{grid-template-columns:1fr 1fr}
    .pt-choices.cols-3{grid-template-columns:repeat(3,1fr)}
    .pt-choice{
      display:flex;flex-direction:column;align-items:flex-start;justify-content:center;
      padding:14px 16px;background:rgba(255,250,240,.9);
      border:1px solid rgba(0,0,0,.15);border-left:3px solid transparent;
      cursor:pointer;transition:all .22s cubic-bezier(.4,0,.2,1);
      box-shadow:0 4px 10px rgba(0,0,0,.05),inset 0 1px 0 rgba(255,255,255,.6);
    }
    .pt-choice strong{font-family:'Plus Jakarta Sans',sans-serif;font-size:.92rem;font-weight:800;color:#1a1414;letter-spacing:-.2px;margin-bottom:3px}
    .pt-choice span{font-size:.72rem;color:rgba(26,20,20,.55);font-weight:500}
    .pt-choice:hover{transform:translateY(-2px);border-color:#c0654a;box-shadow:0 8px 18px rgba(192,101,74,.18)}
    .pt-choice.selected{border-color:#2c6a54;border-left-color:#2c6a54;background:rgba(192,101,74,.08);box-shadow:0 10px 22px rgba(44,106,84,.2),inset 0 1px 0 rgba(255,255,255,.7)}
    .pt-choice.selected strong{color:#2c6a54}

    /* Quote calculator box */
    .pt-quote-box{
      margin-top:16px;padding:16px 18px;
      background:linear-gradient(135deg,rgba(192,101,74,.08),rgba(44,106,84,.05));
      border:1px solid rgba(192,101,74,.3);border-left:3px solid #c0654a;
    }
    .pt-quote-head{font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:800;letter-spacing:1.6px;text-transform:uppercase;color:#c0654a;margin-bottom:8px;display:flex;align-items:center;gap:6px}
    .pt-quote-row{display:flex;justify-content:space-between;align-items:center;padding:4px 0;font-family:'Inter',sans-serif;font-size:.84rem;color:#1a1414}
    .pt-quote-row span:last-child{font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;color:#2c6a54}
    .pt-quote-total{border-top:1px dashed rgba(192,101,74,.3);padding-top:8px;margin-top:4px;font-size:1.05rem}
    .pt-quote-total span:last-child{font-size:1.2rem;color:#c0654a}

    /* ── Schedule Premium Redesign ──────────────────────────────── */
    .pt-sched-wrap{margin-top:12px;background:#fff;border:1px solid #E8E8E8;border-radius:16px;box-shadow:0 4px 24px rgba(44,106,84,.08),0 1px 4px rgba(0,0,0,.04);overflow:hidden}

    /* Card header */
    .sr-header{display:flex;align-items:center;gap:14px;padding:18px 22px 16px;border-bottom:1px solid #F0EDEA;background:linear-gradient(135deg,rgba(44,106,84,.03),rgba(192,101,74,.02))}
    .sr-header-icon{width:42px;height:42px;border-radius:11px;background:linear-gradient(135deg,#2c6a54,#1f5742);color:#fff;display:flex;align-items:center;justify-content:center;flex-shrink:0;box-shadow:0 5px 14px rgba(44,106,84,.28),inset 0 1px 0 rgba(255,255,255,.2)}
    .sr-header-icon svg{width:20px;height:20px}
    .sr-header-text h3{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.05rem;font-weight:800;color:#1a1414;margin:0 0 2px;letter-spacing:-.2px}
    .sr-header-text p{font-size:.78rem;color:rgba(26,20,20,.52);margin:0;font-weight:500;line-height:1.4}

    /* Table wrapper */
    .sr-table-scroll{overflow-x:auto;-webkit-overflow-scrolling:touch}

    /* Table */
    .pt-sched{width:100%;border-collapse:collapse;font-family:'Inter',sans-serif;font-size:.8rem;table-layout:auto;min-width:680px}

    /* Header */
    .pt-sched thead th{background:linear-gradient(180deg,#2c6a54,#245a47);color:#FAF9F5;font-family:'Plus Jakarta Sans',sans-serif;font-size:.58rem;font-weight:800;letter-spacing:.9px;text-transform:uppercase;padding:11px 12px;text-align:left;border-right:1px solid rgba(255,255,255,.1);white-space:nowrap;position:sticky;top:0;z-index:2}
    .pt-sched thead th:last-child{border-right:none;text-align:center}
    .pt-sched thead th .opt-lbl{display:block;font-size:.5rem;font-weight:700;color:rgba(255,255,255,.6);letter-spacing:.3px;text-transform:none;margin-top:1px}

    /* Rows */
    .pt-sched tbody tr{border-bottom:1px solid rgba(26,20,20,.055);transition:background .12s}
    .pt-sched tbody tr:last-child{border-bottom:none}
    .pt-sched tbody tr:nth-child(even){background:rgba(250,247,240,.45)}
    .pt-sched tbody tr:hover{background:rgba(44,106,84,.04) !important}
    .pt-sched tbody td{padding:9px 9px;vertical-align:middle}
    .sr-row-num{width:36px;text-align:center;font-size:.68rem;font-weight:800;color:rgba(26,20,20,.28);font-family:'Plus Jakarta Sans',sans-serif}

    /* All inputs in table */
    .pt-sched input[type="date"],.pt-sched input[type="time"],.pt-sched input[type="number"]{width:100%;height:42px;padding:0 10px;background:#fff;border:1.5px solid rgba(26,20,20,.14);border-radius:9px;font-family:'Inter',sans-serif;font-size:.8rem;font-weight:500;color:#1a1414;outline:none;transition:border-color .18s,box-shadow .18s;box-sizing:border-box;min-width:0}
    .pt-sched input:focus{border-color:#2c6a54;box-shadow:0 0 0 3px rgba(44,106,84,.12)}
    .pt-sched input[type="number"]{-moz-appearance:textfield;text-align:center}
    .pt-sched input[type="number"]::-webkit-inner-spin-button,.pt-sched input[type="number"]::-webkit-outer-spin-button{-webkit-appearance:none;margin:0}

    /* Duration auto cell */
    .pt-sched-auto{height:42px;display:flex;align-items:center;justify-content:center;background:rgba(26,20,20,.04);border:1.5px solid rgba(26,20,20,.1);border-radius:9px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.74rem;font-weight:700;color:rgba(26,20,20,.45)}

    /* Duty segment control */
    .pt-duty-seg{display:flex;height:42px;border-radius:9px;overflow:hidden;border:1.5px solid rgba(26,20,20,.14);background:rgba(26,20,20,.02)}
    .pt-duty-opt{flex:1;background:transparent;border:none;border-right:1px solid rgba(26,20,20,.1);font-family:'Plus Jakarta Sans',sans-serif;font-size:.68rem;font-weight:800;color:rgba(26,20,20,.45);cursor:pointer;transition:all .18s;letter-spacing:.3px;padding:0}
    .pt-duty-opt:last-child{border-right:none}
    .pt-duty-opt:hover{background:rgba(44,106,84,.08);color:#2c6a54}
    .pt-duty-opt.active{background:linear-gradient(180deg,#2c6a54,#1f5742);color:#fff;box-shadow:inset 0 1px 0 rgba(255,255,255,.2),inset 0 -1px 0 rgba(0,0,0,.08)}

    /* Shift time */
    .pt-shift-sub{font-size:.58rem;font-weight:700;color:#2c6a54;letter-spacing:.1px;line-height:1.3;margin-top:3px;white-space:nowrap;padding-left:2px}

    /* Guards stepper */
    .sr-stepper{display:flex;align-items:center;height:42px;border:1.5px solid rgba(26,20,20,.14);border-radius:9px;overflow:hidden;background:#fff}
    .sr-step-btn{width:34px;height:100%;flex-shrink:0;background:rgba(26,20,20,.04);border:none;border-right:1px solid rgba(26,20,20,.1);font-size:1rem;font-weight:700;color:rgba(26,20,20,.5);cursor:pointer;transition:all .15s;display:flex;align-items:center;justify-content:center;padding:0;line-height:1}
    .sr-step-btn:last-child{border-right:none;border-left:1px solid rgba(26,20,20,.1)}
    .sr-step-btn:hover{background:#2c6a54;color:#fff}
    .sr-stepper input{flex:1;height:100%;border:none !important;border-radius:0 !important;box-shadow:none !important;text-align:center;font-weight:700;font-size:.86rem;padding:0 !important;background:transparent;min-width:0}

    /* Price prefix */
    .sr-price-wrap{display:flex;align-items:center;border:1.5px solid rgba(26,20,20,.14);border-radius:9px;overflow:hidden;background:#fff;height:42px}
    .sr-price-pfx{padding:0 9px;background:rgba(44,106,84,.06);border-right:1px solid rgba(26,20,20,.1);font-family:'Plus Jakarta Sans',sans-serif;font-size:.78rem;font-weight:800;color:#2c6a54;height:100%;display:flex;align-items:center;flex-shrink:0}
    .sr-price-wrap input{flex:1;height:100%;border:none !important;border-radius:0 !important;box-shadow:none !important;padding:0 8px !important;text-align:right;font-weight:600;min-width:0}

    /* Total cell */
    .pt-total-cell{min-width:110px}
    .pt-sched-total{display:flex;align-items:center;justify-content:flex-end;height:42px;padding:0 12px;background:linear-gradient(135deg,rgba(44,106,84,.1),rgba(44,106,84,.06));border:1.5px solid rgba(44,106,84,.2);border-radius:9px;font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;color:#2c6a54;font-size:.86rem;white-space:nowrap}
    .pt-sched-total.is-empty{background:rgba(26,20,20,.03);border-color:rgba(26,20,20,.08);color:rgba(26,20,20,.25)}

    /* Delete button */
    .pt-sched-del{width:34px;height:34px;border-radius:8px;display:inline-flex;align-items:center;justify-content:center;background:transparent;border:1.5px solid rgba(220,38,38,.25);color:rgba(220,38,38,.6);cursor:pointer;transition:all .18s}
    .pt-sched-del:hover{background:#dc2626;color:#fff;border-color:#dc2626}
    .pt-sched-del svg{width:13px;height:13px}

    /* Footer */
    .pt-sched tfoot td{padding:11px 12px;background:linear-gradient(135deg,rgba(44,106,84,.07),rgba(44,106,84,.03));font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;color:#1a1414;font-size:.8rem;border-top:2px solid rgba(44,106,84,.18);text-transform:uppercase;letter-spacing:.5px}
    .pt-sched tfoot .pt-grand{color:#2c6a54;font-size:.92rem}

    /* Actions bar */
    .pt-sched-actions{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:13px 20px;background:rgba(26,20,20,.02);border-top:1px solid rgba(26,20,20,.06)}
    .pt-sched-hint{font-size:.72rem;color:rgba(26,20,20,.48);font-weight:500;max-width:340px;line-height:1.4}
    .pt-sched-addbtn{display:inline-flex;align-items:center;gap:7px;padding:9px 18px;background:linear-gradient(180deg,#2c6a54,#1f5742);color:#FAF9F5;border:none;border-radius:9px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;font-weight:800;letter-spacing:.6px;text-transform:uppercase;cursor:pointer;box-shadow:0 4px 12px rgba(44,106,84,.25),inset 0 1px 0 rgba(255,255,255,.15);transition:transform .15s,box-shadow .15s;border-bottom:2px solid #c0654a}
    .pt-sched-addbtn:hover{transform:translateY(-1px);box-shadow:0 7px 18px rgba(44,106,84,.35)}
    .pt-sched-addbtn svg{width:13px;height:13px}

    /* Summary stats panel */
    .sr-summary{display:grid;grid-template-columns:repeat(4,1fr);gap:0}
    .sr-stat{padding:14px 16px;background:#fff;text-align:center;border-right:1px solid rgba(26,20,20,.06);border-top:1px solid rgba(26,20,20,.06)}
    .sr-stat:last-child{border-right:none}
    .sr-stat-num{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.15rem;font-weight:900;color:#2c6a54;line-height:1;letter-spacing:-.4px;margin-bottom:4px}
    .sr-stat-lbl{font-family:'Plus Jakarta Sans',sans-serif;font-size:.55rem;font-weight:800;color:rgba(26,20,20,.42);letter-spacing:.9px;text-transform:uppercase}

    /* Deadline card */
    .pt-deadline-card{padding:18px 22px;background:linear-gradient(135deg,rgba(192,101,74,.06),rgba(44,106,84,.03));border-top:1px solid rgba(192,101,74,.18);display:flex;align-items:flex-start;justify-content:space-between;gap:18px;flex-wrap:wrap}
    .pt-dl-left{display:flex;align-items:flex-start;gap:12px;flex:1;min-width:180px}
    .pt-dl-ico{width:38px;height:38px;border-radius:9px;background:linear-gradient(135deg,#c0654a,#a14e36);color:#fff;display:flex;align-items:center;justify-content:center;flex-shrink:0;box-shadow:0 4px 12px rgba(192,101,74,.3),inset 0 1px 0 rgba(255,255,255,.2)}
    .pt-dl-ico svg{width:16px;height:16px}
    .pt-dl-title{font-family:'Plus Jakarta Sans',sans-serif;font-size:.88rem;font-weight:800;color:#1a1414;margin-bottom:3px}
    .pt-dl-title em{color:#c0654a;font-style:normal}
    .pt-dl-sub{font-size:.72rem;color:rgba(26,20,20,.52);font-weight:500;line-height:1.4}
    .pt-dl-right{display:flex;flex-direction:column;gap:7px;flex-shrink:0}
    .pt-dl-right input[type="date"]{height:42px;padding:0 13px;background:#fff;border:1.5px solid rgba(26,20,20,.14);border-radius:9px;font-family:'Inter',sans-serif;font-size:.8rem;font-weight:500;color:#1a1414;outline:none;transition:border-color .18s,box-shadow .18s}
    .pt-dl-right input[type="date"]:focus{border-color:#c0654a;box-shadow:0 0 0 3px rgba(192,101,74,.15)}
    .pt-dl-badge{display:inline-flex;align-items:center;justify-content:center;padding:4px 12px;border-radius:999px;background:rgba(44,106,84,.1);color:#2c6a54;font-family:'Plus Jakarta Sans',sans-serif;font-size:.62rem;font-weight:800;letter-spacing:.5px;text-transform:uppercase;text-align:center}
    .pt-dl-badge.warn{background:rgba(220,38,38,.1);color:#dc2626}

    /* Responsive */
    @media(max-width:760px){
      .sr-summary{grid-template-columns:repeat(2,1fr)}
      .sr-stat:nth-child(2){border-right:none}
      .sr-stat:nth-child(3){border-top:1px solid rgba(26,20,20,.06)}
      .pt-deadline-card{flex-direction:column}
      .pt-sched-actions{flex-direction:column;align-items:stretch}
      .pt-sched-addbtn{justify-content:center}
    }

    /* Footer controls */
    .pt-controls{display:flex;gap:10px;align-items:center;margin-top:22px;padding-top:18px;border-top:1px dashed rgba(0,0,0,.12)}
    .pt-helper{flex:1;font-size:.78rem;color:rgba(26,20,20,.45);font-weight:500}
    .pt-helper kbd{background:rgba(0,0,0,.08);border:1px solid rgba(0,0,0,.12);padding:2px 7px;font-family:'Inter',monospace;font-size:.72rem;font-weight:700;color:#1a1414}
    /* Back button — mirror Continue (filled sage with coral underline) */
    .pt-back{
      background:#2c6a54;color:#fff;
      border:1px solid rgba(0,0,0,.15);border-bottom:2px solid #c0654a;
      padding:0 22px;height:44px;cursor:pointer;
      font-family:'Plus Jakarta Sans',sans-serif;
      font-size:.76rem;font-weight:800;
      text-transform:uppercase;letter-spacing:1.2px;
      display:inline-flex;align-items:center;gap:8px;
      transition:all .25s cubic-bezier(.4,0,.2,1);
      box-shadow:0 10px 22px rgba(44,106,84,.35),inset 0 1px 0 rgba(255,255,255,.2);
      position:relative;overflow:hidden;
    }
    .pt-back::before{
      content:'';position:absolute;top:0;left:-100%;width:80%;height:100%;
      background:rgba(255,255,255,.18);transform:skewX(-20deg);transition:left .5s;pointer-events:none;
    }
    .pt-back:hover{background:#2c6a54;color:#fff;transform:translateY(-2px);box-shadow:0 16px 30px rgba(44,106,84,.5)}
    .pt-back:hover::before{left:130%}
    .pt-back svg{width:14px;height:14px;transition:transform .2s}
    .pt-back:hover svg:first-child{transform:translateX(-3px)}
    .pt-next{background:#2c6a54;color:#fff;border:1px solid rgba(0,0,0,.15);border-bottom:2px solid #c0654a;padding:0 22px;height:44px;cursor:pointer;font-family:'Plus Jakarta Sans',sans-serif;font-size:.76rem;font-weight:800;text-transform:uppercase;letter-spacing:1.2px;display:inline-flex;align-items:center;gap:8px;transition:all .25s cubic-bezier(.4,0,.2,1);box-shadow:0 10px 22px rgba(44,106,84,.35),inset 0 1px 0 rgba(255,255,255,.2);position:relative;overflow:hidden}
    .pt-next::before{content:'';position:absolute;top:0;left:-100%;width:80%;height:100%;background:rgba(255,255,255,.18);transform:skewX(-20deg);transition:left .5s;pointer-events:none}
    .pt-next:hover{background:#2c6a54;transform:translateY(-2px);box-shadow:0 16px 30px rgba(44,106,84,.5)}
    .pt-next:hover::before{left:130%}
    .pt-next svg{width:14px;height:14px;transition:transform .2s}
    .pt-next:hover svg:last-child{transform:translateX(3px)}

    /* Review screen */
    .pt-review{display:flex;flex-direction:column;gap:2px;margin-bottom:16px;border:1px solid rgba(0,0,0,.1);background:#fff}
    .pt-rev-row{display:flex;align-items:center;gap:14px;padding:11px 16px;border-bottom:1px solid rgba(0,0,0,.06)}
    .pt-rev-row:last-child{border-bottom:none}
    .pt-rev-ico{width:28px;height:28px;border-radius:50%;background:radial-gradient(circle at 30% 25%,#c0654a,#c0654a 60%,#2c6a54 100%);color:#fff;display:flex;align-items:center;justify-content:center;flex-shrink:0;box-shadow:0 3px 8px rgba(192,101,74,.35),inset 0 1px 0 rgba(255,255,255,.25)}
    .pt-rev-ico i{width:14px;height:14px}
    .pt-rev-lbl{font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;color:#c0654a;font-weight:800;text-transform:uppercase;letter-spacing:1.2px;width:130px;flex-shrink:0}
    .pt-rev-val{font-size:.88rem;color:#1a1414;font-weight:500;flex:1;min-width:0}

    .pt-alert-hi{display:flex;gap:10px;padding:12px 14px;background:rgba(220,38,38,.08);border:1px solid rgba(220,38,38,.3);border-left:3px solid #dc2626;font-size:.84rem;color:#991b1b;margin-bottom:14px}
    .pt-alert-hi a{color:#c0654a;font-weight:800}

    /* Success screen */
    .pt-success{text-align:center;padding:20px 10px 10px;display:none}
    .pt-success.show{display:block}
    .pt-success-icon{display:inline-flex;align-items:center;justify-content:center;width:88px;height:88px;margin-bottom:22px;background:#4d6530;color:#fff;box-shadow:0 20px 40px rgba(77,101,48,.4),inset 0 2px 0 rgba(255,255,255,.3);transform:perspective(300px) rotateX(12deg) rotateY(-12deg);border-radius:50%;animation:stampIn .8s cubic-bezier(.34,1.4,.64,1) .2s both}
    @keyframes stampIn{0%{opacity:0;transform:perspective(300px) rotateX(12deg) rotateY(-12deg) scale(.5)}100%{opacity:1;transform:perspective(300px) rotateX(12deg) rotateY(-12deg) scale(1)}}
    .pt-success-icon svg{width:44px;height:44px}
    .pt-success h2{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.8rem;font-weight:900;color:#1a1414;margin:0 0 10px;letter-spacing:-.6px}
    .pt-success h2 em{font-style:normal;color:#c0654a}
    .pt-success p{font-size:.92rem;color:rgba(26,20,20,.6);line-height:1.6;max-width:400px;margin:0 auto 22px}

    @media(max-width:560px){
      .pt-card{padding:22px 20px 20px}
      .pt-choices.cols-3, .pt-choices.cols-2{grid-template-columns:1fr}
      .pt-field-row{grid-template-columns:1fr}
    }
  </style>
</head>
<body>

<div class="app-shell">
  <?php require_once __DIR__ . '/includes/sidebar.php'; ?>
  <div class="main-content">

    <header class="topbar">
      <div class="topbar-left">
        <button class="topbar-toggle" id="sidebarToggle" aria-label="Toggle menu">
          <i data-lucide="menu" style="width:20px;height:20px;"></i>
        </button>
        <div>
          <div class="topbar-title">Post a Tender</div>
          <div class="topbar-sub">Define your security requirements</div>
        </div>
      </div>
      <div class="topbar-right">
        <a href="<?= APP_URL ?>/client/dashboard.php" class="btn btn-ghost btn-sm" style="font-size:.78rem;color:#c0654a;font-weight:700;text-decoration:none;padding:6px 12px;border:1px solid rgba(192,101,74,.3);border-radius:6px">← Dashboard</a>
        <?php require __DIR__ . '/../includes/topbar-user.php'; ?>
      </div>
    </header>

    <div class="page-content">

<div class="pt-shell">

  <?php if ($flash):
    $_fT = $flash['type'] ?? 'info';
    $_fStyles = [
      'success' => 'background:rgba(5,150,105,.1);border-left:3px solid #059669;color:#065f46;',
      'warning' => 'background:rgba(251,191,36,.12);border-left:3px solid #fbbf24;color:#92400e;',
      'info'    => 'background:rgba(44,106,84,.06);border-left:3px solid #2c6a54;color:#2c6a54;',
      'danger'  => 'background:rgba(220,38,38,.08);border-left:3px solid #dc2626;color:#991b1b;',
    ];
    $_fStyle = $_fStyles[$_fT] ?? $_fStyles['info'];
  ?>
  <div style="<?= $_fStyle ?>padding:11px 14px;font-size:.86rem;margin-bottom:16px;font-weight:500">
    <?= e($flash['message']) ?>
  </div>
  <?php endif; ?>

  <?php if ($_clientBlocked): ?>
  <!-- Paywall — client must pay upfront to post 4th+ tender this month -->
  <div style="background:linear-gradient(135deg,#fffbf2,#f4ede0);border:1px solid rgba(192,101,74,.4);border-left:4px solid #c0654a;padding:24px 28px;margin-bottom:22px;box-shadow:0 8px 22px rgba(192,101,74,.12);position:relative;overflow:hidden">
    <div style="position:absolute;top:-60px;right:-60px;width:200px;height:200px;background:radial-gradient(circle,rgba(192,101,74,.12),transparent 70%);pointer-events:none"></div>
    <div style="display:flex;align-items:flex-start;gap:14px;margin-bottom:16px;position:relative;z-index:1">
      <div style="width:44px;height:44px;background:linear-gradient(135deg,#c0654a,#c0654a);color:#fff;display:flex;align-items:center;justify-content:center;border-radius:10px;box-shadow:0 4px 12px rgba(192,101,74,.3);flex-shrink:0">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:20px;height:20px"><rect width="18" height="11" x="3" y="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
      </div>
      <div style="flex:1">
        <div style="font-family:'Plus Jakarta Sans',sans-serif;font-size:.62rem;font-weight:800;letter-spacing:1.8px;text-transform:uppercase;color:#c0654a;margin-bottom:4px">Monthly Free Quota Used</div>
        <h3 style="font-family:'Plus Jakarta Sans',sans-serif;font-size:1.15rem;font-weight:900;color:#2c6a54;margin:0 0 6px;letter-spacing:-.2px">Pay ₹<?= number_format(CLIENT_OVERAGE_FEE) ?> to post this tender</h3>
        <p style="font-size:.88rem;color:rgba(26,20,20,.68);line-height:1.55;margin:0">You've used all <strong><?= CLIENT_FREE_TENDERS ?> free tenders</strong> for <?= date('F Y') ?>. To post an additional tender, pay ₹<?= number_format(CLIENT_OVERAGE_FEE) ?> via UPI or share the screenshot with admin — we'll unlock your next post instantly.</p>
      </div>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px;margin-bottom:14px;position:relative;z-index:1">
      <div style="background:#fff;border:1px solid rgba(0,0,0,.08);padding:12px 14px">
        <div style="font-size:.62rem;font-weight:800;letter-spacing:1.2px;text-transform:uppercase;color:rgba(26,20,20,.55);margin-bottom:4px">UPI ID</div>
        <div style="font-family:'Inter',monospace;font-size:.9rem;font-weight:700;color:#2c6a54;word-break:break-all"><?= e(ADMIN_UPI) ?></div>
      </div>
      <div style="background:#fff;border:1px solid rgba(0,0,0,.08);padding:12px 14px">
        <div style="font-size:.62rem;font-weight:800;letter-spacing:1.2px;text-transform:uppercase;color:rgba(26,20,20,.55);margin-bottom:4px">WhatsApp</div>
        <div style="font-family:'Inter',sans-serif;font-size:.9rem;font-weight:700;color:#2c6a54"><?= e(ADMIN_WHATSAPP) ?></div>
      </div>
      <div style="background:#fff;border:1px solid rgba(0,0,0,.08);padding:12px 14px">
        <div style="font-size:.62rem;font-weight:800;letter-spacing:1.2px;text-transform:uppercase;color:rgba(26,20,20,.55);margin-bottom:4px">Amount</div>
        <div style="font-family:'Plus Jakarta Sans',sans-serif;font-size:1.1rem;font-weight:900;color:#c0654a;line-height:1">₹<?= number_format(CLIENT_OVERAGE_FEE) ?></div>
      </div>
    </div>

    <!-- ── Inline Payment Proof Upload ── -->
    <div style="position:relative;z-index:1;margin-top:6px">
      <?php if ($_pendingProof): ?>
        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;padding:13px 16px;background:rgba(251,191,36,.12);border:1px solid rgba(251,191,36,.4);border-left:3px solid #fbbf24;font-family:'Inter',sans-serif;font-size:.84rem;color:#1a1414;">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" style="width:16px;height:16px;flex-shrink:0;color:#B45309"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
          <div style="flex:1">
            <strong style="color:#B45309;font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;letter-spacing:.3px">Awaiting verification</strong> · uploaded <?= date('d M, h:i A', strtotime($_pendingProof['uploaded_at'])) ?>.
            Admin typically confirms within 24–48 hours — your next tender will unlock automatically.
          </div>
        </div>
      <?php else: ?>
        <form method="POST" action="post_tender.php" enctype="multipart/form-data" style="display:flex;flex-direction:column;gap:10px">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="upload_credit_proof">
          <label id="ptcDrop" style="display:flex;flex-direction:column;align-items:center;justify-content:center;gap:6px;padding:22px 16px;background:linear-gradient(180deg,rgba(192,101,74,.06),rgba(44,106,84,.03));border:2px dashed rgba(192,101,74,.4);cursor:pointer;text-align:center;transition:all .2s">
            <input type="file" name="proof" id="ptcInput" accept="image/*,.pdf" required style="display:none" onchange="document.getElementById('ptcFileName').textContent=this.files[0]?.name||'';document.getElementById('ptcSubmit').disabled=!this.files[0]">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" style="width:30px;height:30px;color:#c0654a"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
            <div style="font-family:'Plus Jakarta Sans',sans-serif;font-size:.84rem;font-weight:800;color:#2c6a54;letter-spacing:.3px">Upload UPI screenshot</div>
            <div id="ptcFileName" style="font-family:'Inter',sans-serif;font-size:.74rem;color:rgba(26,20,20,.55)">JPG / PNG / PDF · max 5 MB</div>
          </label>
          <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
            <button type="submit" id="ptcSubmit" disabled style="display:inline-flex;align-items:center;gap:7px;padding:10px 20px;background:linear-gradient(180deg,#2c6a54,#2c6a54);color:#fffbf2;font-family:'Plus Jakarta Sans',sans-serif;font-size:.74rem;font-weight:800;letter-spacing:1px;text-transform:uppercase;border:1px solid #2c6a54;border-bottom:2px solid #c0654a;border-radius:0;cursor:pointer;box-shadow:0 6px 14px rgba(44,106,84,.32),inset 0 1px 0 rgba(255,255,255,.18);transition:all .22s">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" style="width:14px;height:14px"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
              Submit Proof
            </button>
            <a href="<?= APP_URL ?>/client/dashboard.php" style="display:inline-flex;align-items:center;gap:7px;padding:10px 18px;background:#fff;color:#2c6a54;border:1px solid rgba(44,106,84,.3);border-radius:0;font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;font-weight:800;letter-spacing:.8px;text-transform:uppercase;text-decoration:none;transition:all .2s">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" style="width:13px;height:13px"><path d="M19 12H5M12 19l-7-7 7-7"/></svg> Back
            </a>
          </div>
        </form>
        <style>#ptcDrop:hover{background:linear-gradient(180deg,rgba(192,101,74,.12),rgba(44,106,84,.06));border-color:#c0654a}#ptcSubmit:hover:not(:disabled){transform:translateY(-1px);box-shadow:0 12px 22px rgba(44,106,84,.45)}#ptcSubmit:disabled{opacity:.4;cursor:not-allowed}</style>
      <?php endif; ?>
    </div>

    <div style="display:flex;align-items:center;gap:7px;margin-top:14px;padding:8px 12px;background:rgba(44,106,84,.05);border:1px solid rgba(44,106,84,.15);font-size:.78rem;color:rgba(26,20,20,.7);position:relative;z-index:1">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:13px;height:13px;color:#2c6a54;flex-shrink:0"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/></svg>
      <span><strong>Your quota resets on the 1st</strong> of next month. Free tenders return automatically.</span>
    </div>
  </div>
  <!-- Form is NOT rendered when paywalled -->
  <?php elseif ($_clientNeedsCredit): ?>
  <!-- Credit available: show notice -->
  <div style="display:flex;align-items:center;gap:10px;padding:11px 16px;background:linear-gradient(135deg,rgba(192,101,74,.14),rgba(192,101,74,.06));border:1px solid rgba(192,101,74,.4);border-left:3px solid #c0654a;color:#c0654a;font-size:.84rem;margin-bottom:16px;font-weight:500">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:16px;height:16px;flex-shrink:0"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="m9 11 3 3L22 4"/></svg>
    <span><strong>1 paid credit available.</strong> This tender will use it. After posting, you'll need another ₹<?= number_format(CLIENT_OVERAGE_FEE) ?> credit for the next.</span>
  </div>
  <?php /* "Free tenders remaining" notice removed — tender posting is unlimited & free,
          so the count is meaningless (was rendering "999999 free tenders remaining"). */ ?>
  <?php endif; ?>

  <?php if (!$_clientBlocked): ?>
  <div class="pt-card">

    <!-- Brand + meta -->
    <div class="pt-brand">
      <a href="<?= APP_URL ?>/client/dashboard.php" class="pt-brand-logo">Goose<em>Dock</em></a>
      <div class="pt-brand-meta">
        <span class="pt-brand-tag">Post a Tender</span>
      </div>
    </div>

    <!-- Form view -->
    <div id="ptForm">
      <div class="pt-progress" id="ptProgress"></div>
      <div class="pt-step-count" id="ptStepCount"></div>
      <div class="pt-stage" id="ptStage"></div>

      <div class="pt-controls">
        <button type="button" class="pt-back" id="ptBack" style="display:none">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg> Back
        </button>
        <span class="pt-helper">Press <kbd>Enter</kbd> to continue</span>
        <button type="button" class="pt-next" id="ptNext">
          Continue
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
        </button>
      </div>
    </div>

    <!-- Success view -->
    <div class="pt-success" id="ptSuccess">
      <div class="pt-success-icon">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
      </div>
      <h2>Tender <em>submitted</em></h2>
      <p>Your tender is under admin review and will go live within a few hours. You'll receive a notification when bidding opens.</p>
      <a href="<?= APP_URL ?>/client/my_tenders.php" class="pt-next" style="text-decoration:none;display:inline-flex">
        View My Tenders
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
      </a>
    </div>
  </div>
  <?php endif; /* !$_clientBlocked */ ?>
</div>

<!-- Hidden form for final submission -->
<form id="ptFinalForm" method="POST" action="<?= APP_URL ?>/api/tenders.php" style="display:none" enctype="multipart/form-data">
  <?= csrfField() ?>
  <input type="hidden" name="action" value="post_tender_direct">
  <input type="hidden" name="payload" id="ptPayload" value="">
</form>

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<script>
(function(){
  const MIN_START = '<?= $minStart ?>';
  const MIN_BID_DL = '<?= $minBidDL ?>';
  const HIGH_TICKET = <?= defined('HIGH_TICKET_THRESHOLD') ? (int)HIGH_TICKET_THRESHOLD : 1000000 ?>;
  const IS_PREM = <?= $isPrem ? 'true' : 'false' ?>;
  const COMM_PCT = <?= $commPct ?>;

  // Question definitions — tender posting flow
  // India: states + major districts (searchable)
  const STATES = ['Andhra Pradesh','Arunachal Pradesh','Assam','Bihar','Chhattisgarh','Goa','Gujarat','Haryana','Himachal Pradesh','Jharkhand','Karnataka','Kerala','Madhya Pradesh','Maharashtra','Manipur','Meghalaya','Mizoram','Nagaland','Odisha','Punjab','Rajasthan','Sikkim','Tamil Nadu','Telangana','Tripura','Uttar Pradesh','Uttarakhand','West Bengal','Delhi','Chandigarh','Puducherry','Jammu & Kashmir','Ladakh','Andaman & Nicobar','Dadra & Nagar Haveli','Lakshadweep'];
  const DISTRICTS = {
    'Andhra Pradesh':['Anantapur','Chittoor','East Godavari','Guntur','Kadapa','Krishna','Kurnool','Nellore','Prakasam','Srikakulam','Visakhapatnam','Vizianagaram','West Godavari','Tirupati','Rajahmundry','Eluru','Ongole','Machilipatnam','Nandyal','Proddatur','Adoni','Madanapalle','Tenali','Chilakaluripet','Hindupur','Bhimavaram','Tadepalligudem','Chirala','Anakapalle','Kavali','Palakollu','Srikalahasti','Yemmiganur','Tadpatri','Puttur','Gudivada'],
    'Arunachal Pradesh':['Itanagar','Tawang','Changlang','East Siang','West Siang','Papum Pare','Lohit','Namsai','Lower Subansiri','Upper Subansiri','West Kameng','East Kameng','Tirap','Anjaw','Dibang Valley','Lower Dibang Valley','Longding','Kra Daadi','Siang','Upper Siang','Kurung Kumey','Kamle','Pakke Kessang','Lepa Rada','Shi Yomi','Leparada'],
    'Assam':['Guwahati','Dibrugarh','Jorhat','Silchar','Tezpur','Nagaon','Tinsukia','Bongaigaon','Dhubri','Barpeta','Kamrup','Sivasagar','Karimganj','Goalpara','Kokrajhar','Cachar','Darrang','Golaghat','Hailakandi','Lakhimpur','Morigaon','Nalbari','Sonitpur','Udalguri','Baksa','Chirang','Dhemaji','Dima Hasao','Karbi Anglong','Majuli','Biswanath','Charaideo','Hojai','South Salmara','West Karbi Anglong'],
    'Bihar':['Patna','Gaya','Bhagalpur','Muzaffarpur','Purnia','Darbhanga','Bihar Sharif','Arrah','Begusarai','Katihar','Munger','Chhapra','Hajipur','Motihari','Samastipur','Siwan','Saharsa','Sasaram','Dehri','Bettiah','Kishanganj','Jamalpur','Buxar','Madhepura','Sitamarhi','Forbesganj','Aurangabad','Jehanabad','Lakhisarai','Nawada','Araria','Arwal','Banka','Bhojpur','Gopalganj','Jamui','Khagaria','Madhubani','Nalanda','Rohtas','Sheikhpura','Sheohar','Supaul','Vaishali','West Champaran','East Champaran','Kaimur','Kishanganj','Purba Champaran','Saran'],
    'Chhattisgarh':['Raipur','Bhilai','Bilaspur','Korba','Durg','Rajnandgaon','Jagdalpur','Raigarh','Ambikapur','Dhamtari','Mahasamund','Kanker','Kawardha','Koriya','Bastar','Balod','Baloda Bazar','Bemetara','Bijapur','Dantewada','Gariaband','Janjgir-Champa','Jashpur','Kabirdham','Kondagaon','Mungeli','Narayanpur','Sukma','Surajpur','Surguja','Balrampur','Gaurela Pendra Marwahi','Khairagarh'],
    'Goa':['Panaji','Margao','Vasco da Gama','Mapusa','Ponda','Bicholim','Canacona','Curchorem','Cuncolim','Sanguem','Pernem','Quepem','Sanquelim','Valpoi'],
    'Gujarat':['Ahmedabad','Surat','Vadodara','Rajkot','Bhavnagar','Jamnagar','Gandhinagar','Junagadh','Gandhidham','Anand','Bharuch','Navsari','Mehsana','Morbi','Nadiad','Surendranagar','Porbandar','Vapi','Valsad','Patan','Veraval','Godhra','Palanpur','Himatnagar','Botad','Deesa','Jetpur','Dahod','Amreli','Kalol','Bharuch','Ankleshwar','Kheda','Dhanera','Vyara','Sabarkantha','Banaskantha','Panchmahal','Kachchh','Narmada','Dang','Tapi','Chhota Udaipur','Aravalli','Mahisagar','Devbhoomi Dwarka','Gir Somnath','Sabarmati'],
    'Haryana':['Gurgaon','Faridabad','Panipat','Ambala','Karnal','Hisar','Rohtak','Yamunanagar','Sonipat','Panchkula','Bhiwani','Jhajjar','Sirsa','Kurukshetra','Kaithal','Rewari','Palwal','Fatehabad','Mahendragarh','Narnaul','Charkhi Dadri','Nuh','Jind','Pehowa','Bahadurgarh','Sohna','Hansi','Narwana','Thanesar','Tohana','Pundri','Samalkha','Kalanwali'],
    'Himachal Pradesh':['Shimla','Dharamshala','Solan','Mandi','Kullu','Manali','Chamba','Hamirpur','Bilaspur','Una','Kangra','Nahan','Nalagarh','Parwanoo','Rampur','Sundernagar','Kinnaur','Lahaul and Spiti','Sirmaur','Palampur','Baddi','Dalhousie','Keylong','McLeodganj','Theog','Jwalamukhi'],
    'Jharkhand':['Ranchi','Jamshedpur','Dhanbad','Bokaro','Hazaribagh','Deoghar','Giridih','Ramgarh','Chaibasa','Dumka','Phusro','Medininagar','Chatra','Godda','Sahibganj','Koderma','Jamtara','Lohardaga','Pakur','Simdega','Khunti','Seraikela','Garhwa','Gumla','Latehar','Palamu','West Singhbhum','East Singhbhum'],
    'Karnataka':['Bangalore','Mysore','Hubli','Mangalore','Belgaum','Gulbarga','Davangere','Bellary','Tumkur','Shimoga','Bijapur','Udupi','Hassan','Raichur','Bagalkot','Dharwad','Chitradurga','Kolar','Mandya','Chikmagalur','Bidar','Hospet','Gadag','Yadgir','Haveri','Koppal','Bengaluru Rural','Chikkaballapur','Chamarajanagar','Dakshina Kannada','Uttara Kannada','Ramanagara','Kodagu','Robertsonpet','Bhadravati','Bhatkal','Sirsi','Sagar','Tiptur','Arsikere','Channapatna','Chintamani','Dandeli','Nippani','Ranebennur','Sira','Gangavathi','Gokak','Ilkal','Jamkhandi','Karwar'],
    'Kerala':['Thiruvananthapuram','Kochi','Kozhikode','Thrissur','Kannur','Kollam','Alappuzha','Palakkad','Malappuram','Kottayam','Kasaragod','Pathanamthitta','Idukki','Ernakulam','Wayanad','Guruvayur','Kayamkulam','Neyyattinkara','Ottappalam','Ponnani','Changanassery','Cherthala','Kunnamkulam','Manjeri','Tirur','Tirurangadi','Perinthalmanna','Chalakudy','Nedumangad','Varkala','Attingal','Kodungallur','Vaikom','Punalur','Muvattupuzha','Koothattukulam','Kanhangad','Payyanur'],
    'Madhya Pradesh':['Bhopal','Indore','Gwalior','Jabalpur','Ujjain','Sagar','Dewas','Satna','Ratlam','Rewa','Singrauli','Chhindwara','Khandwa','Burhanpur','Shivpuri','Morena','Vidisha','Mandsaur','Neemuch','Chhatarpur','Tikamgarh','Damoh','Panna','Katni','Guna','Ashoknagar','Sehore','Raisen','Hoshangabad','Betul','Harda','Balaghat','Seoni','Mandla','Dindori','Jhabua','Alirajpur','Barwani','Dhar','Khargone','Agar Malwa','Shajapur','Rajgarh','Datia','Bhind','Sheopur','Shahdol','Anuppur','Umaria','Sidhi','Narsinghpur'],
    'Maharashtra':['Mumbai','Pune','Nagpur','Thane','Nashik','Aurangabad','Solapur','Amravati','Kolhapur','Navi Mumbai','Akola','Latur','Nanded','Sangli','Jalgaon','Ahmednagar','Chandrapur','Satara','Dhule','Parbhani','Ratnagiri','Wardha','Raigad','Ichalkaranji','Bhiwandi','Kalyan','Dombivli','Ulhasnagar','Ambernath','Panvel','Vasai','Virar','Malegaon','Beed','Yavatmal','Nandurbar','Gondia','Bhandara','Washim','Hingoli','Jalna','Osmanabad','Buldhana','Palghar','Sindhudurg','Barshi','Pandharpur','Shirdi','Lonavala','Alibag','Mahad','Karjat','Khopoli','Roha','Chiplun','Murud','Devrukh','Wai','Mahabaleshwar','Phaltan','Gadhinglaj','Shrirampur','Nandura','Warud','Yawatmal','Gondiya','Sangamner','Pathardi','Shegaon','Paithan'],
    'Manipur':['Imphal','Churachandpur','Bishnupur','Thoubal','Senapati','Ukhrul','Tamenglong','Chandel','Jiribam','Kakching','Kamjong','Kangpokpi','Noney','Pherzawl','Tengnoupal'],
    'Meghalaya':['Shillong','Tura','Jowai','Nongstoin','Williamnagar','Baghmara','Resubelpara','Khliehriat','Nongpoh','Mairang','Mawkyrwat','Amlarem'],
    'Mizoram':['Aizawl','Lunglei','Champhai','Serchhip','Kolasib','Mamit','Lawngtlai','Saiha','Khawzawl','Hnahthial','Saitual'],
    'Nagaland':['Kohima','Dimapur','Mokokchung','Tuensang','Mon','Wokha','Phek','Zunheboto','Longleng','Kiphire','Peren','Noklak'],
    'Odisha':['Bhubaneswar','Cuttack','Rourkela','Berhampur','Sambalpur','Puri','Balasore','Bhadrak','Baripada','Jharsuguda','Jeypore','Paradip','Rayagada','Koraput','Kendujhar','Dhenkanal','Angul','Nayagarh','Bargarh','Boudh','Deogarh','Gajapati','Ganjam','Jagatsinghpur','Jajpur','Kalahandi','Kandhamal','Kendrapara','Khordha','Malkangiri','Mayurbhanj','Nabarangpur','Nuapada','Subarnapur','Sundargarh','Talcher','Keonjhar','Puri','Phulbani','Hirakud','Titlagarh','Balangir','Bhawanipatna','Byasanagar','Dhenkanal','Kochinda','Rajgangpur'],
    'Punjab':['Ludhiana','Amritsar','Jalandhar','Patiala','Bathinda','Mohali','Hoshiarpur','Batala','Pathankot','Moga','Abohar','Malerkotla','Khanna','Phagwara','Muktsar','Barnala','Rajpura','Firozpur','Kapurthala','Gobindgarh','Sangrur','Mansa','Nabha','Sunam','Fazilka','Gurdaspur','Faridkot','Tarn Taran','Nawanshahr','Rupnagar','Fatehgarh Sahib','Mandi Gobindgarh','Sri Muktsar Sahib'],
    'Rajasthan':['Jaipur','Jodhpur','Kota','Bikaner','Ajmer','Udaipur','Bhilwara','Alwar','Bharatpur','Sikar','Pali','Sri Ganganagar','Tonk','Kishangarh','Churu','Beawar','Hanumangarh','Dhaulpur','Gangapur','Sawai Madhopur','Banswara','Dungarpur','Makrana','Nagaur','Sujangarh','Baran','Chittorgarh','Bundi','Jhunjhunu','Rajsamand','Chomu','Jaisalmer','Barmer','Pratapgarh','Sirohi','Karauli','Jalor','Dausa','Jhalawar','Deeg','Nokha','Sardarshahr','Ratangarh','Lachhmangarh','Pilibanga','Mount Abu','Fatehpur','Phalodi','Bayana','Pilani'],
    'Sikkim':['Gangtok','Namchi','Gyalshing','Mangan','Pakyong','Soreng','Rangpo','Jorethang','Ravangla','Lachung','Lachen'],
    'Tamil Nadu':['Chennai','Coimbatore','Madurai','Tiruchirappalli','Salem','Tirunelveli','Tiruppur','Erode','Vellore','Thoothukudi','Dindigul','Thanjavur','Nagercoil','Kanchipuram','Hosur','Karur','Namakkal','Sivaganga','Cuddalore','Pudukkottai','Villupuram','Ariyalur','Virudhunagar','Ramanathapuram','Theni','Krishnagiri','Dharmapuri','Chengalpattu','Tiruvallur','Perambalur','Nagapattinam','Mayiladuthurai','Kallakurichi','Ranipet','Tenkasi','Tirupathur','Tiruvannamalai','Tiruvarur','Thiruvallur','Ooty','Kodaikanal','Rameswaram','Kanyakumari','Chidambaram','Kumbakonam','Tambaram','Avadi','Ambur','Gudiyatham','Arani','Mettupalayam','Pollachi','Rajapalayam','Palani','Tiruchendur','Udumalaipet','Sivakasi'],
    'Telangana':['Hyderabad','Warangal','Nizamabad','Karimnagar','Khammam','Mahbubnagar','Nalgonda','Adilabad','Secunderabad','Ramagundam','Suryapet','Miryalaguda','Mahbubabad','Siddipet','Kothagudem','Bhadrachalam','Jagtial','Nirmal','Peddapalli','Wanaparthy','Gadwal','Vikarabad','Sangareddy','Medak','Kamareddy','Rangareddy','Yadadri','Jayashankar','Jogulamba','Komaram Bheem','Mancherial','Medchal','Mulugu','Nagarkurnool','Narayanpet','Mahabubnagar','Bhongir','Kumuram Bheem'],
    'Tripura':['Agartala','Udaipur','Dharmanagar','Kailasahar','Belonia','Khowai','Ambassa','Sabroom','Sonamura','Teliamura','Melaghar','Bishalgarh','Kamalpur'],
    'Uttar Pradesh':['Lucknow','Kanpur','Ghaziabad','Agra','Meerut','Varanasi','Allahabad','Bareilly','Aligarh','Moradabad','Saharanpur','Gorakhpur','Noida','Firozabad','Jhansi','Muzaffarnagar','Mathura','Rampur','Shahjahanpur','Hapur','Etawah','Sambhal','Mirzapur','Bulandshahr','Sitapur','Faizabad','Maharajganj','Rae Bareli','Orai','Sultanpur','Deoria','Hardoi','Ayodhya','Bahraich','Pratapgarh','Barabanki','Ballia','Banda','Jaunpur','Azamgarh','Chandauli','Ghazipur','Fatehpur','Unnao','Basti','Pilibhit','Budaun','Kanpur Dehat','Baghpat','Hathras','Auraiya','Mainpuri','Etah','Kasganj','Farrukhabad','Kannauj','Amroha','Bijnor','Sant Kabir Nagar','Kushinagar','Siddharthnagar','Lakhimpur','Gonda','Shrawasti','Balrampur','Amethi','Sonbhadra','Bhadohi','Kaushambi','Prayagraj','Gautam Buddha Nagar','Shamli','Mahoba','Chitrakoot','Hamirpur','Lalitpur','Loni','Khurja','Modinagar','Dadri','Greater Noida'],
    'Uttarakhand':['Dehradun','Haridwar','Haldwani','Roorkee','Rudrapur','Kashipur','Rishikesh','Nainital','Almora','Mussoorie','Ramnagar','Pithoragarh','Pauri','Tehri','Chamba','Rudraprayag','Bageshwar','Champawat','Uttarkashi','Chamoli','Srinagar','Kotdwar','Manglaur','Laksar','Doiwala','Jaspur','Sitarganj','Tanakpur','Vikasnagar'],
    'West Bengal':['Kolkata','Howrah','Durgapur','Asansol','Siliguri','Bardhaman','Malda','Baharampur','Habra','Kharagpur','Haldia','Krishnanagar','Medinipur','Jalpaiguri','Bankura','Darjeeling','Alipurduar','Balurghat','Basirhat','Birbhum','Cooch Behar','Hooghly','Kalimpong','Kalyani','Murshidabad','Nadia','North 24 Parganas','Paschim Bardhaman','Paschim Medinipur','Purba Bardhaman','Purba Medinipur','Purulia','Raiganj','South 24 Parganas','South Dinajpur','Uttar Dinajpur','Burdwan','Chinsurah','Serampore','Barasat','Barrackpore','Bongaon','Bhatpara','Chandannagar','Dankuni','Arambagh','Baduria','Bally','Baranagar','Bhadreswar','Bidhannagar','Bishnupur','Bolpur','Contai','Dabgram','Dhulian','Dumdum','English Bazar','Gangarampur','Jhargram','Kalna','Kanchrapara','Katwa','Naihati','Nabadwip','Panihati','Puruliya','Rampurhat','Ranaghat','Raniganj','Siuri','Sonarpur','Suri','Tamluk','Titagarh','Uluberia'],
    'Delhi':['New Delhi','North Delhi','South Delhi','East Delhi','West Delhi','Central Delhi','North East Delhi','North West Delhi','South East Delhi','South West Delhi','Shahdara','Dwarka','Rohini','Karol Bagh','Connaught Place','Saket','Vasant Kunj','Pitampura','Janakpuri','Lajpat Nagar','Mayur Vihar','Nehru Place','Chanakyapuri','Defence Colony','Greater Kailash','Hauz Khas','Kalkaji','Paharganj'],
    'Chandigarh':['Chandigarh','Manimajra','Mauli Jagran','Burail','Khuda Ali Sher','Dhanas','Dadumajra','Maloya','Palsora','Attawa','Sector 17','Sector 22','Sector 35'],
    'Puducherry':['Puducherry','Karaikal','Yanam','Mahe','Oulgaret','Ozhukarai','Villianur','Bahour','Ariyankuppam'],
    'Jammu & Kashmir':['Srinagar','Jammu','Anantnag','Baramulla','Udhampur','Kathua','Kupwara','Pulwama','Budgam','Rajouri','Doda','Kishtwar','Poonch','Ramban','Reasi','Samba','Shopian','Ganderbal','Bandipora','Kulgam'],
    'Ladakh':['Leh','Kargil','Zanskar','Nubra','Drass','Khaltsi','Nyoma'],
    'Andaman & Nicobar':['Port Blair','Car Nicobar','Mayabunder','Diglipur','Rangat','Havelock Island','Bamboo Flat','Hut Bay','Nancowry'],
    'Dadra & Nagar Haveli':['Silvassa','Daman','Diu','Naroli','Dadra','Amli','Khanvel'],
    'Lakshadweep':['Kavaratti','Agatti','Minicoy','Amini','Andrott','Bitra','Chetlat','Kadmat','Kalpeni','Kiltan']
  };

  const Qs = [
    { f:'security_type', t:'select', q:'What type of <em>security</em> do you need?', h:'Pick the primary service category',
      opts:['Unarmed Guard','Armed Guard','VIP Protection','Executive Protection','Event Security','Corporate Security','Retail Security','Bank Security','Industrial Security','Residential Security','Housekeeping'] },
    { f:'tender_type', t:'choice', q:'Is this a <em>permanent</em> or <em>temporary</em> requirement?', h:'Short-term covers events, weddings, one-off projects',
      cols:2, opts:[{v:'permanent',l:'Permanent',s:'Long-term / ongoing'},{v:'temporary',l:'Temporary',s:'Short-term / event'}] },
    { f:'food_accommodation', t:'choice', q:'Is <em>food or accommodation</em> included?', h:'This affects the quote agencies will provide',
      cols:2, opts:[
        {v:'no',           l:'Not Included',      s:'Agency provides'},
        {v:'food',         l:'Food Only',         s:'Meals provided'},
        {v:'accommodation',l:'Accommodation Only',s:'Stay provided'},
        {v:'both',         l:'Food + Stay',       s:'Both provided'}
      ] },
    { f:'__location', t:'location', q:"Where is the <em>deployment</em>?", h:'Enter your area PIN code — city &amp; state are detected automatically' },
    { f:'schedule', t:'schedule', q:"Build your <em>requirement schedule</em>", h:'Add one row per guard group — dates, shift length, count, and rate. Total auto-calculates. Then set the bid deadline below.', min:'<?= $minStart ?>' },
    { f:'add_gst', t:'choice', q:"Include <em>18% GST</em> in the quote?", h:'Prices are GST-exclusive by default. Add GST if you want the total to include it.', cols:2,
      opts:[{v:'no',l:'Do not add GST',s:'Agencies add separately'},{v:'yes',l:'Add GST',s:'18% added to total'}] },
    { f:'payment_terms', t:'choice', q:"When will you <em>release payment</em>?", h:'Sets the payout schedule the agency can expect after the deal closes', cols:2,
      opts:[
        {v:'immediate',     l:'Immediate',         s:'Within 24 hrs of completion'},
        {v:'net_7',         l:'Within 7 Days',     s:'Net-7 — week of completion'},
        {v:'net_15',        l:'Within 15 Days',    s:'Net-15 — fortnightly cycle'},
        {v:'net_30',        l:'Within 30 Days',    s:'Net-30 — most common term'},
        {v:'monthly',       l:'Monthly Billing',   s:'For permanent / long-term'},
        {v:'on_completion', l:'On Completion',     s:'Lump-sum at project end'}
      ] },
    { f:'__review', t:'review', q:"Review &amp; <em>submit</em>", h:'Confirm all details before posting' },
  ];

  const answers = {};
  let idx = 0;
  const stage = document.getElementById('ptStage');
  const progress = document.getElementById('ptProgress');
  const stepCount = document.getElementById('ptStepCount');
  const nextBtn = document.getElementById('ptNext');
  const backBtn = document.getElementById('ptBack');

  function esc(s){ return String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]); }
  function fmt(n){ return '₹' + Math.round(n).toLocaleString('en-IN'); }

  function renderProgress(){
    progress.innerHTML = '';
    for (let i=0; i<Qs.length; i++){
      const d = document.createElement('span');
      d.className = 'pt-dot' + (i<idx?' done':'') + (i===idx?' active':'');
      progress.appendChild(d);
    }
    stepCount.textContent = (idx+1) + ' OF ' + Qs.length;
    backBtn.style.display = idx > 0 ? 'inline-flex' : 'none';
  }

  function daysBetween(s, e){
    if (!s || !e) return 0;
    const d = (new Date(e) - new Date(s)) / 86400000;
    return Math.max(1, Math.ceil(d) + 1);
  }
  function monthsBetween(s, e){
    const d = daysBetween(s, e);
    return d ? Math.max(1, Math.ceil(d / 30)) : 0;
  }
  function isTemporary(){ return answers.tender_type === 'temporary'; }
  function priceUnit(){ return isTemporary() ? 'day' : 'month'; }
  function priceUnitShort(){ return isTemporary() ? 'day' : 'mo'; }
  /* Row-unit logic:
     • Temporary → days between start & end (both required)
     • Permanent → months between start & end · if NO end date, default to 1 month
       (quote is shown as "/ month" so client only quotes the monthly recurring amount) */
  function rowUnits(r){
    if (isTemporary()) return daysBetween(r.start, r.end);
    // permanent
    if (!r.end || !r.start) return r.start ? 1 : 0;
    return monthsBetween(r.start, r.end);
  }
  function rowTotal(r){ return (parseInt(r.num_guards)||0) * (parseFloat(r.price)||0) * rowUnits(r); }
  function scheduleTotals(){
    const rows = answers.rows || [];
    let guards=0, priceSum=0, total=0;
    rows.forEach(r => { guards += parseInt(r.num_guards)||0; priceSum += parseFloat(r.price)||0; total += rowTotal(r); });
    return { guards, priceSum, total };
  }
  function scheduleDateRange(){
    const rows = (answers.rows || []).filter(r => r.start);
    if (!rows.length) return { start:'', end:'' };
    const starts = rows.map(r => r.start).sort();
    // End is optional for permanent — only include rows that have one
    const endsArr = rows.filter(r => r.end).map(r => r.end).sort();
    return {
      start: starts[0],
      end:   endsArr.length ? endsArr[endsArr.length-1] : ''
    };
  }
  // ── Bid-deadline helper (lives on the schedule step) ─────────────────
  function dlInfo(){
    const dl = answers.deadline || '';
    if (!dl) return { txt: 'Min 3 days from today', warn: true };
    const today = new Date(); today.setHours(0,0,0,0);
    const days = Math.ceil((new Date(dl) - today) / 86400000);
    if (dl < MIN_BID_DL) return { txt: 'Too soon — min 3 days', warn: true };
    return { txt: days + '-day bid window', warn: false };
  }

  // ── Shift-timing helpers ──────────────────────────────────────────────
  function addHoursToTime(timeStr, h){
    const [hh, mm] = (timeStr || '09:00').split(':').map(n => parseInt(n)||0);
    let total = (hh * 60 + mm + h * 60) % (24 * 60);
    if (total < 0) total += 24 * 60;
    const eh = Math.floor(total / 60), em = total % 60;
    return String(eh).padStart(2,'0') + ':' + String(em).padStart(2,'0');
  }
  function to12h(timeStr){
    let [hh, mm] = (timeStr || '00:00').split(':').map(n => parseInt(n)||0);
    const ap = hh >= 12 ? 'PM' : 'AM';
    let h12 = hh % 12; if (h12 === 0) h12 = 12;
    return h12 + ':' + String(mm).padStart(2,'0') + ' ' + ap;
  }
  // Per-row shift timing
  function rowShiftStart(r){ return (r && r.shift_start) ? r.shift_start : '09:00'; }
  function rowShiftLen(r){ return (r && r.duty_hours === '12') ? 12 : ((r && r.duty_hours === '24') ? 24 : 8); }
  function rowShiftEnd(r){
    const len = rowShiftLen(r);
    if (len === 24) return rowShiftStart(r);   // round-the-clock
    return addHoursToTime(rowShiftStart(r), len);
  }
  function rowShiftType(r){
    const hh = parseInt(rowShiftStart(r).split(':')[0]) || 0;
    return (hh >= 18 || hh < 6) ? 'night' : 'day';
  }
  function rowTimingLabel(r){
    if (rowShiftLen(r) === 24) return 'Round the clock (24h)';
    return to12h(rowShiftStart(r)) + ' – ' + to12h(rowShiftEnd(r));
  }
  // Review summary — one label if all rows share timing, else per-row list
  function shiftTimingReview(){
    const rows = (answers.rows || []).filter(r => r.start);
    if (!rows.length) return '—';
    const labels = rows.map(r => rowTimingLabel(r) + ' · ' + (rowShiftType(r)==='night'?'Night':'Day'));
    const allSame = labels.every(l => l === labels[0]);
    if (allSame) return labels[0];
    return rows.map((r, i) => 'Row ' + (i+1) + ': ' + labels[i]).join('<br>');
  }

  // Back-compat helpers
  function durationMonths(){ const r = scheduleDateRange(); return monthsBetween(r.start, r.end); }
  function durationDays(){ const r = scheduleDateRange(); return daysBetween(r.start, r.end); }
  function durationUnits(){ return isTemporary() ? durationDays() : durationMonths(); }

  function renderQ(){
    const q = Qs[idx];
    const prev = answers[q.f] ?? '';
    const shell = document.querySelector('.pt-shell');
    if (shell) shell.classList.toggle('wide', q.t === 'schedule' || q.t === 'review');
    let qText = q.q;
    let qHint = q.h;
    if (q.f === 'price_per_guard') {
      qText = `<em>Price</em> per guard (₹/${priceUnit()})?`;
      qHint = isTemporary() ? 'Daily rate per guard — agencies will quote within this baseline' : 'Monthly rate per guard — agencies will quote within this baseline';
    }
    let html = '<div class="pt-q">' + qText + '</div>';
    // qHint may contain trusted inline HTML (<strong>, <em>) authored in the Qs[] config — render as HTML, not escaped text
    html += '<div class="pt-hint">' + qHint + '</div>';

    if (q.t === 'text' || q.t === 'number') {
      const type = q.t === 'number' ? 'number' : 'text';
      const extra = q.t === 'number' ? (q.min !== undefined ? ` min="${q.min}"` : '') + ' inputmode="numeric"' : '';
      html += `<div class="pt-field"><input type="${type}" id="ptIn" placeholder="${esc(q.ph||'')}" value="${esc(prev)}"${extra} autofocus></div>`;
    }
    else if (q.t === 'date') {
      html += `<div class="pt-field"><input type="date" id="ptIn" value="${esc(prev)}"${q.min?` min="${q.min}"`:''} autofocus></div>`;
    }
    else if (q.t === 'select') {
      html += `<div class="pt-field"><select id="ptIn" autofocus><option value="">— Select —</option>`;
      q.opts.forEach(o => { html += `<option value="${esc(o)}"${prev===o?' selected':''}>${esc(o)}</option>`; });
      html += `</select></div>`;
    }
    else if (q.t === 'choice') {
      html += `<div class="pt-choices cols-${q.cols||2}">`;
      q.opts.forEach(o => {
        const sel = prev === o.v ? ' selected' : '';
        html += `<div class="pt-choice${sel}" data-v="${esc(o.v)}"><strong>${esc(o.l)}</strong><span>${esc(o.s)}</span></div>`;
      });
      html += `</div>`;
    }
    else if (q.t === 'timerange') {
      const pv = answers.duty_times || {start:'', end:''};
      html += `<div class="pt-field-row">
        <div class="pt-field"><input type="time" id="ptInStart" value="${esc(pv.start||'')}" autofocus></div>
        <div class="pt-field"><input type="time" id="ptInEnd" value="${esc(pv.end||'')}"></div>
      </div>`;
    }
    else if (q.t === 'location') {
      // PIN-only: city & state are resolved automatically from the PIN code and
      // stored in hidden fields. No manual state/city pickers.
      const hasLoc   = !!(answers.state && answers.city);
      const foundMsg = hasLoc
        ? ('✓ ' + (answers.locality ? esc(answers.locality) + ', ' : '') + esc(answers.city) + ', ' + esc(answers.state))
        : '';
      const foundStyle = hasLoc
        ? 'display:block;margin-top:10px;padding:10px 12px;font-size:.86rem;font-weight:600;background:rgba(77,101,48,.12);color:#4d6530;border-left:3px solid #4d6530'
        : 'display:none;margin-top:10px;padding:10px 12px;font-size:.86rem;font-weight:600';
      html += `
      <div style="padding:14px 16px;background:rgba(192,101,74,.06);border-left:3px solid #c0654a;margin-bottom:14px">
        <div style="display:flex;align-items:center;gap:8px;margin-bottom:8px;font-size:.68rem;font-weight:800;color:#c0654a;text-transform:uppercase;letter-spacing:1.2px">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" style="width:13px;height:13px"><path d="M20 10c0 7-8 13-8 13s-8-6-8-13a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
          Enter your area PIN code
        </div>
        <div style="display:flex;gap:8px">
          <input type="text" id="ptPin" maxlength="6" inputmode="numeric" autofocus placeholder="e.g. 400001" value="${esc(answers.pincode||'')}" style="flex:1;height:46px;padding:0 14px;background:#fff;border:1px solid rgba(0,0,0,.15);font-size:1rem;font-weight:500;outline:none">
          <button type="button" id="ptPinBtn" style="padding:0 18px;height:46px;background:#c0654a;color:#fff;border:1px solid rgba(0,0,0,.15);font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;font-weight:800;letter-spacing:.8px;text-transform:uppercase;cursor:pointer;display:inline-flex;align-items:center;gap:6px">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px"><path d="M20 10c0 7-8 13-8 13s-8-6-8-13a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
            Fetch
          </button>
        </div>
        <div id="ptPinResult" style="${foundStyle}">${foundMsg}</div>
        <div style="margin-top:8px;font-size:.72rem;color:rgba(26,20,20,.5)">City &amp; state are detected automatically from your PIN code.</div>
      </div>
      <input type="hidden" id="ptState" value="${esc(answers.state||'')}">
      <input type="hidden" id="ptCity" value="${esc(answers.city||'')}">`;
    }
    else if (q.t === 'schedule') {
      html += renderSchedule(q);
    }
    else if (q.t === 'review') {
      html += renderReview();
    }

    // Live quote preview
    if (q.f === 'schedule' || q.f === 'add_gst') {
      html += renderQuotePreview();
    }

    stage.innerHTML = html;

    // Attach choice handlers
    if (q.t === 'choice') {
      stage.querySelectorAll('.pt-choice').forEach(el => {
        el.addEventListener('click', () => {
          stage.querySelectorAll('.pt-choice').forEach(x => x.classList.remove('selected'));
          el.classList.add('selected');
          answers[q.f] = el.dataset.v;
          if (q.f === 'add_gst') renderQ(); // re-render to update quote preview
          else setTimeout(() => nextBtn.click(), 250);
        });
      });
    }

    // Auto-focus
    const firstIn = stage.querySelector('#ptIn, #ptInStart, #ptPin');
    if (firstIn) setTimeout(() => firstIn.focus(), 50);

    // Schedule table wiring
    if (q.t === 'schedule') {
      const updateLive = () => {
        // Update derived cells in-place (no re-render — keeps focus on the active input)
        stage.querySelectorAll('.pt-sched tbody tr').forEach(tr => {
          const i = parseInt(tr.dataset.i);
          const r = answers.rows[i];
          if (!r) return;
          const units = rowUnits(r);
          const total = rowTotal(r);
          const durCell = tr.querySelector('.pt-sched-auto');
          if (durCell) durCell.textContent = units ? units + (isTemporary() ? ' day'+(units!==1?'s':'') : ' mo'+(units!==1?'s':'')) : '—';
          const totCell = tr.querySelector('.pt-sched-total');
          if (totCell) {
            totCell.textContent = total ? fmt(total) : '—';
            totCell.classList.toggle('is-empty', !total);
          }
          const subCell = tr.querySelector('.pt-shift-sub');
          if (subCell) subCell.textContent = rowTimingLabel(r) + ' · ' + (rowShiftType(r)==='night'?'Night':'Day');
        });
        // Update footer totals
        const tot = scheduleTotals();
        const tfCells = stage.querySelectorAll('.pt-sched tfoot td');
        if (tfCells.length >= 4) {
          tfCells[1].textContent = tot.guards || '—';
          tfCells[2].textContent = tot.priceSum ? fmt(tot.priceSum) : '—';
          tfCells[3].textContent = tot.total ? fmt(tot.total) : '—';
        }
        // Update summary panel
        const sumPanel = stage.querySelector('#srSummary');
        if (sumPanel) {
          const rows = answers.rows || [];
          const rowCount = rows.filter(r => r.num_guards || r.price).length || rows.length;
          const annual = tot.total ? tot.total * 12 : 0;
          const statNums = sumPanel.querySelectorAll('.sr-stat-num');
          if (statNums.length >= 4) {
            statNums[0].textContent = rowCount;
            statNums[1].textContent = tot.guards || '—';
            statNums[2].textContent = tot.total ? fmt(tot.total) : '—';
            statNums[3].textContent = annual ? fmt(annual) : '—';
          }
        }
        // Update quote preview box
        const qb = stage.querySelector('.pt-quote-box');
        const nq = renderQuotePreview();
        if (qb) {
          if (nq) qb.outerHTML = nq;
          else qb.remove();
        } else if (nq) {
          stage.insertAdjacentHTML('beforeend', nq);
        }
      };
      const fullRerender = () => {
        const qb = stage.querySelector('.pt-quote-box');
        const wrap = stage.querySelector('.pt-sched-wrap');
        if (wrap) wrap.outerHTML = renderSchedule(q);
        if (qb) qb.outerHTML = renderQuotePreview();
        else {
          const nq = renderQuotePreview();
          if (nq) stage.insertAdjacentHTML('beforeend', nq);
        }
        bindSched();
        if (typeof lucide !== 'undefined') lucide.createIcons();
      };
      const bindSched = () => {
        stage.querySelectorAll('.pt-sched tbody tr').forEach(tr => {
          const i = parseInt(tr.dataset.i);
          tr.querySelectorAll('.pt-sched-in').forEach(el => {
            el.addEventListener('input', () => {
              answers.rows[i][el.dataset.k] = el.value;
              updateLive();
            });
          });
          tr.querySelectorAll('.pt-duty-opt').forEach(btn => {
            btn.addEventListener('click', () => {
              answers.rows[i].duty_hours = btn.dataset.v;
              tr.querySelectorAll('.pt-duty-opt').forEach(x => x.classList.remove('active'));
              btn.classList.add('active');
              updateLive();   // refreshes this row's shift end/day-night sub-label too
            });
          });
        });
        stage.querySelectorAll('.sr-step-btn').forEach(btn => {
          btn.addEventListener('click', () => {
            const i = parseInt(btn.dataset.i);
            const input = btn.closest('.sr-stepper')?.querySelector('input');
            if (!input) return;
            const cur = parseInt(input.value) || 0;
            const min = parseInt(input.min) || 1;
            input.value = btn.classList.contains('sr-minus') ? Math.max(min, cur - 1) : cur + 1;
            answers.rows[i][input.dataset.k] = input.value;
            updateLive();
          });
        });
        stage.querySelectorAll('.pt-sched-del').forEach(btn => {
          btn.addEventListener('click', () => {
            const i = parseInt(btn.dataset.i);
            answers.rows.splice(i, 1);
            fullRerender();
          });
        });
        const addBtn = stage.querySelector('#ptSchedAdd');
        if (addBtn) addBtn.addEventListener('click', () => {
          answers.rows.push({ start:'', end:'', duty_hours:'8', shift_start:'09:00', num_guards:'', price:'' });
          fullRerender();
        });
        const dlIn = stage.querySelector('#ptDeadline');
        if (dlIn) dlIn.addEventListener('input', () => {
          answers.deadline = dlIn.value;
          const badge = stage.querySelector('#ptDlBadge');
          if (badge) {
            const d = dlInfo();
            badge.textContent = d.txt;
            badge.classList.toggle('warn', d.warn);
          }
        });
      };
      bindSched();
    }

    // Location-type specific wiring (PIN-only — city/state auto-resolved)
    if (q.t === 'location') {
      const stSel = stage.querySelector('#ptState');   // hidden field
      const cityIn = stage.querySelector('#ptCity');   // hidden field
      const pinIn = stage.querySelector('#ptPin');
      const pinBtn = stage.querySelector('#ptPinBtn');
      const pinRes = stage.querySelector('#ptPinResult');

      // PIN code fetch
      function lookupPin() {
        const pin = (pinIn.value || '').trim();
        if (!/^\d{6}$/.test(pin)) {
          pinRes.style.display = 'block';
          pinRes.style.cssText = 'display:block;margin-top:8px;padding:8px 12px;font-size:.84rem;font-weight:500;background:rgba(220,38,38,.08);color:#dc2626;border-left:3px solid #dc2626';
          pinRes.textContent = 'Enter a valid 6-digit PIN code';
          return;
        }
        pinRes.style.cssText = 'display:block;margin-top:8px;padding:8px 12px;font-size:.84rem;font-weight:500;background:rgba(166,138,74,.12);color:#7a6839;border-left:3px solid #a68a4a';
        pinRes.textContent = 'Looking up…';
        fetch('<?= APP_URL ?>/api/pincode.php?code=' + pin)
          .then(r => r.json())
          .then(data => {
            if (data && data[0] && data[0].Status === 'Success' && data[0].PostOffice && data[0].PostOffice.length) {
              const po = data[0].PostOffice[0];
              // Locality / area name (e.g. "Vijay Nagar"). Skip generic post-office labels
              // that just repeat the district/city ("Indore G.P.O.", "Bombay") so we don't
              // show a redundant "Indore, Indore, Madhya Pradesh".
              const locality = (po.Name || '').trim();
              const district = (po.District || '').trim();
              const cleaned  = locality.replace(/\s*(G\.?P\.?O\.?|H\.?O\.?|S\.?O\.?|B\.?O\.?)\s*$/i, '').trim();
              const showLocality = cleaned && cleaned.toLowerCase() !== district.toLowerCase();

              stSel.value = po.State;
              cityIn.value = po.District;
              answers.state    = po.State;
              answers.city     = po.District;
              answers.pincode  = pin;
              answers.locality = showLocality ? cleaned : '';
              // Also persist a richer "site_area" string so tender data captures the area
              answers.site_area = showLocality
                ? (cleaned + ', ' + district + ', ' + po.State)
                : (district + ', ' + po.State);
              pinRes.style.cssText = 'display:block;margin-top:10px;padding:10px 12px;font-size:.86rem;font-weight:600;background:rgba(77,101,48,.12);color:#4d6530;border-left:3px solid #4d6530';
              pinRes.innerHTML = '✓ '
                + (showLocality ? '<strong>' + esc(cleaned) + '</strong>, ' : '')
                + '<strong>' + esc(district) + '</strong>, ' + esc(po.State);
            } else {
              pinRes.style.cssText = 'display:block;margin-top:8px;padding:8px 12px;font-size:.84rem;font-weight:500;background:rgba(220,38,38,.08);color:#dc2626;border-left:3px solid #dc2626';
              pinRes.textContent = 'Invalid PIN code — please check and try again';
            }
          })
          .catch(() => {
            pinRes.style.cssText = 'display:block;margin-top:8px;padding:8px 12px;font-size:.84rem;font-weight:500;background:rgba(220,38,38,.08);color:#dc2626;border-left:3px solid #dc2626';
            pinRes.textContent = 'Network error — please check your connection and try again';
          });
      }
      pinBtn.addEventListener('click', lookupPin);
      pinIn.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); e.stopPropagation(); lookupPin(); } });
    }

    // Live quote update on input
    const priceIn = stage.querySelector('#ptIn');
    if (priceIn && (q.f === 'num_guards' || q.f === 'price_per_guard')) {
      priceIn.addEventListener('input', () => {
        answers[q.f] = priceIn.value;
        const qb = stage.querySelector('.pt-quote-box');
        if (qb) qb.outerHTML = renderQuotePreview();
      });
    }

    renderProgress();
  }

  function renderSchedule(q){
    if (!Array.isArray(answers.rows) || !answers.rows.length) {
      answers.rows = [{ start:'', end:'', duty_hours:'8', shift_start:'09:00', num_guards:'', price:'' }];
    }
    const minStart = q.min || '';
    const unit = priceUnit();
    const rows = answers.rows;
    const showDuration = isTemporary();
    let rowsHtml = '';
    rows.forEach((r, i) => {
      const units = rowUnits(r);
      const total = rowTotal(r);
      const delBtn = rows.length > 1
        ? `<button type="button" class="pt-sched-del" data-i="${i}" title="Remove row"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/></svg></button>`
        : '<span style="width:34px;display:inline-block"></span>';
      const durationLabel = units ? units + (isTemporary() ? ' day'+(units!==1?'s':'') : ' mo'+(units!==1?'s':'')) : '—';
      const endPlaceholder = isTemporary() ? '' : 'placeholder="Optional"';
      const totalVal = total ? fmt(total) : '—';
      rowsHtml += `<tr data-i="${i}">
        <td class="sr-row-num">${i+1}</td>
        <td style="min-width:130px"><input type="date" class="pt-sched-in" data-k="start" value="${esc(r.start||'')}" min="${esc(minStart)}"></td>
        <td style="min-width:130px"><input type="date" class="pt-sched-in" data-k="end" value="${esc(r.end||'')}" min="${esc(r.start||minStart)}" ${endPlaceholder}></td>
        ${showDuration ? `<td style="min-width:80px"><div class="pt-sched-auto">${durationLabel}</div></td>` : ''}
        <td style="min-width:118px"><div class="pt-duty-seg" data-i="${i}">
          <button type="button" class="pt-duty-opt${r.duty_hours==='8'?' active':''}" data-v="8">8h</button>
          <button type="button" class="pt-duty-opt${r.duty_hours==='12'?' active':''}" data-v="12">12h</button>
          <button type="button" class="pt-duty-opt${r.duty_hours==='24'?' active':''}" data-v="24">24h</button>
        </div></td>
        <td style="min-width:140px">
          <input type="time" class="pt-sched-in pt-shift-cell" data-k="shift_start" value="${esc(r.shift_start||'09:00')}">
          <div class="pt-shift-sub">${rowTimingLabel(r)} · ${rowShiftType(r)==='night'?'Night':'Day'}</div>
        </td>
        <td style="min-width:118px"><div class="sr-stepper">
          <button type="button" class="sr-step-btn sr-minus" data-i="${i}">−</button>
          <input type="number" min="1" class="pt-sched-in" data-k="num_guards" value="${esc(r.num_guards||'')}" placeholder="0">
          <button type="button" class="sr-step-btn sr-plus" data-i="${i}">+</button>
        </div></td>
        <td style="min-width:130px"><div class="sr-price-wrap">
          <span class="sr-price-pfx">₹</span>
          <input type="number" min="1" class="pt-sched-in" data-k="price" value="${esc(r.price||'')}" placeholder="0">
        </div></td>
        <td class="pt-total-cell" style="min-width:118px">
          <div class="pt-sched-total${total ? '' : ' is-empty'}">${totalVal}</div>
        </td>
        <td style="width:46px;text-align:center">${delBtn}</td>
      </tr>`;
    });
    const tot = scheduleTotals();
    // Colspan: row-num + start + end + [dur] + duty + shift = 6 or 5 before guards col
    const totalColspan = showDuration ? 6 : 5;

    // Summary stats
    const sumGroups = rows.filter(r => r.num_guards || r.price).length || rows.length;
    const sumGuards = tot.guards || 0;
    const sumBudget = tot.total || 0;
    const sumAnnual = sumBudget * 12;

    return `<div class="pt-sched-wrap">
      <div class="sr-header">
        <div class="sr-header-icon">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="18" x="3" y="4" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/><path d="M8 14h.01"/><path d="M12 14h.01"/><path d="M16 14h.01"/><path d="M8 18h.01"/><path d="M12 18h.01"/></svg>
        </div>
        <div class="sr-header-text">
          <h3>Requirement Schedule</h3>
          <p>Add one row per guard group — work dates, shift, count &amp; rate. Totals auto-calculate.</p>
        </div>
      </div>
      <div class="sr-table-scroll">
        <table class="pt-sched">
          <colgroup>
            <col style="width:42px">
            <col class="c-date"><col class="c-date">
            ${showDuration ? '<col class="c-dur">' : ''}
            <col class="c-duty"><col class="c-time">
            <col class="c-num"><col class="c-price"><col class="c-total">
            <col style="width:46px">
          </colgroup>
          <thead><tr>
            <th></th>
            <th>Work Start Date</th>
            <th>Work End Date${!isTemporary() ? '<span class="opt-lbl">Optional</span>' : ''}</th>
            ${showDuration ? '<th>Duration</th>' : ''}
            <th>Duty Hours</th>
            <th>Shift Start</th>
            <th>Guards</th>
            <th>Price / ${unit}</th>
            <th>Total Cost</th>
            <th></th>
          </tr></thead>
          <tbody>${rowsHtml}</tbody>
          <tfoot><tr>
            <td colspan="${totalColspan + 1}" style="text-align:right;font-size:.62rem;color:rgba(26,20,20,.45);letter-spacing:1.2px">TOTALS</td>
            <td>${tot.guards || '—'}</td>
            <td>${tot.priceSum ? fmt(tot.priceSum) : '—'}</td>
            <td class="pt-grand">${tot.total ? fmt(tot.total) + (!isTemporary() && rows.some(r => r.start && !r.end) ? '<span style="font-size:.6rem;font-weight:700;color:#c0654a;margin-left:4px">/ mo</span>' : '') : '—'}</td>
            <td></td>
          </tr></tfoot>
        </table>
      </div>
      <div class="pt-sched-actions">
        <span class="pt-sched-hint">${isTemporary()
          ? 'Each row can have different dates, shift length, guards & rate. Duration auto-calculates.'
          : 'Skip End Date for open-ended permanent contracts — total shows per month. Set End Date to fix contract length.'}</span>
        <button type="button" class="pt-sched-addbtn" id="ptSchedAdd">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M12 5v14"/><path d="M5 12h14"/></svg>
          Add Requirement Row
        </button>
      </div>
      <div class="sr-summary" id="srSummary">
        <div class="sr-stat"><div class="sr-stat-num">${sumGroups}</div><div class="sr-stat-lbl">Guard Groups</div></div>
        <div class="sr-stat"><div class="sr-stat-num">${sumGuards || '—'}</div><div class="sr-stat-lbl">Total Guards</div></div>
        <div class="sr-stat"><div class="sr-stat-num">${sumBudget ? fmt(sumBudget) : '—'}</div><div class="sr-stat-lbl">Est. Monthly</div></div>
        <div class="sr-stat"><div class="sr-stat-num">${sumAnnual ? fmt(sumAnnual) : '—'}</div><div class="sr-stat-lbl">Est. Annual</div></div>
      </div>
      ${(() => { const d = dlInfo(); return `
      <div class="pt-deadline-card">
        <div class="pt-dl-left">
          <div class="pt-dl-ico">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="13" r="8"/><path d="M12 9v4l2 2"/><path d="M5 3 2 6"/><path d="m22 6-3-3"/></svg>
          </div>
          <div>
            <div class="pt-dl-title">Bid Deadline <em>*</em></div>
            <div class="pt-dl-sub">Agencies can bid until this date — you can accept a bid only after it passes. Keep it before the work start date.</div>
          </div>
        </div>
        <div class="pt-dl-right">
          <input type="date" id="ptDeadline" value="${esc(answers.deadline||'')}" min="${MIN_BID_DL}">
          <span class="pt-dl-badge${d.warn ? ' warn' : ''}" id="ptDlBadge">${d.txt}</span>
        </div>
      </div>`; })()}
    </div>`;
  }

  function renderQuotePreview(){
    const t = scheduleTotals();
    const gst = answers.add_gst === 'yes';
    if (t.total <= 0) return '';
    const base = t.total;
    const gstAmt = gst ? base * 0.18 : 0;
    const total = base + gstAmt;
    const rows = answers.rows || [];
    const rowCount = rows.filter(r => rowTotal(r) > 0).length;
    // Permanent + no end date set on any row → show "/ month" suffix so client knows
    // the total is the monthly recurring amount (not lump-sum).
    const hasOpenEnded = !isTemporary() && rows.some(r => r.start && !r.end);
    const perMonthSuffix = hasOpenEnded ? ' <em style="font-style:normal;font-size:.7rem;font-weight:700;color:#c0654a;letter-spacing:.3px;margin-left:4px">/ month</em>' : '';
    return `<div class="pt-quote-box">
      <div class="pt-quote-head">₹ Final Quote Preview${hasOpenEnded ? '<span style="margin-left:auto;font-size:.6rem;font-weight:700;color:rgba(26,20,20,.55);text-transform:none;letter-spacing:.4px">Monthly recurring</span>' : ''}</div>
      <div class="pt-quote-row"><span>${rowCount} schedule row${rowCount!==1?'s':''} · ${t.guards} total guards</span><span>${fmt(base)}${perMonthSuffix}</span></div>
      ${gst ? `<div class="pt-quote-row"><span>GST (18%)</span><span>${fmt(gstAmt)}${perMonthSuffix}</span></div>` : ''}
      <div class="pt-quote-row pt-quote-total"><span>Final Quote Price</span><span>${fmt(total)}${perMonthSuffix}</span></div>
    </div>`;
  }

  function renderReview(){
    const t = scheduleTotals();
    const base = t.total;
    const gstOn = answers.add_gst === 'yes';
    const gstAmt = gstOn ? base * 0.18 : 0;
    const total = base + gstAmt;
    const hi = false; // Premium-plan gate removed for clients — high-ticket tenders are always allowed
    const dr = scheduleDateRange();
    const food = {no:'Not Included',food:'Food Only',accommodation:'Accommodation Only',both:'Food + Accommodation'}[answers.food_accommodation || 'no'];
    const sched = (answers.rows||[]);
    const isPerm = !isTemporary();
    const isOpenEnded = isPerm && sched.some(r => r.start && !r.end);

    // Schedule summary — permanent open-ended rows append "/ month", temporary stays as-is
    const schedSummary = sched.map((r,i) => {
      const isRowOpenEnded = isPerm && r.start && !r.end;
      const unit = isPerm ? 'month' : priceUnit();
      const durTxt = isRowOpenEnded
        ? '<strong style="color:#c0654a">per month</strong>'
        : (rowUnits(r) + ' ' + (isTemporary()?'d':'mo'));
      const total = isRowOpenEnded
        ? fmt(rowTotal(r)) + '<strong style="color:#c0654a">/mo</strong>'
        : fmt(rowTotal(r));
      return `Row ${i+1}: ${r.num_guards}G × ₹${parseFloat(r.price||0).toLocaleString('en-IN')}/${unit} × ${durTxt} = ${total}`;
    }).join(' · ');

    let html = '';
    if (hi) {
      html += `<div class="pt-alert-hi"><i data-lucide="lock" style="width:16px;height:16px;flex-shrink:0"></i><div><strong>Premium Required</strong> — Quote above ₹${HIGH_TICKET.toLocaleString('en-IN')} needs a Premium plan. <a href="<?= APP_URL ?>/upgrade.php">Upgrade →</a></div></div>`;
    }

    // End-date label — varies by tender type
    let endDateVal;
    if (dr.end) {
      endDateVal = new Date(dr.end).toLocaleDateString('en-IN',{day:'numeric',month:'short',year:'numeric'});
    } else if (isPerm) {
      endDateVal = '<strong style="color:#c0654a">Open-ended</strong> · billed monthly';
    } else {
      endDateVal = '—';
    }

    // Final-quote label — show /month for permanent open-ended
    const quoteSuffix = isOpenEnded ? '<strong style="color:#c0654a"> / month</strong>' : '';
    const quoteVal = fmt(total) + quoteSuffix + (gstOn ? ' (incl. GST)' : ' (excl. GST)');

    const rows = [
      ['shield', 'Security Type', answers.security_type || '—'],
      ['briefcase', 'Tender Type', (answers.tender_type||'permanent').charAt(0).toUpperCase()+(answers.tender_type||'permanent').slice(1) + (isOpenEnded ? ' <span style="font-size:.62rem;color:#c0654a;font-weight:700;margin-left:4px">· Monthly recurring</span>' : '')],
      ['utensils', 'Food / Stay', food],
      ['map-pin', 'Location', [answers.city, answers.state].filter(Boolean).join(', ') || '—'],
      ['calendar', 'Start Date', dr.start ? new Date(dr.start).toLocaleDateString('en-IN',{day:'numeric',month:'short',year:'numeric'}) : '—'],
      ['calendar-check', 'End Date', endDateVal],
      ['list', 'Schedule Rows', sched.length + ' · ' + schedSummary],
      ['clock', 'Shift Timing', shiftTimingReview()],
      ['users', 'Total Guards', t.guards],
      ['calculator', 'Final Quote', quoteVal],
      ['alarm-clock', 'Bid Deadline', answers.deadline ? new Date(answers.deadline).toLocaleDateString('en-IN',{day:'numeric',month:'short',year:'numeric'}) : '—'],
      ['credit-card', 'Payment Release', ({
          immediate:     'Immediate (within 24 hrs)',
          net_7:         'Within 7 days (Net-7)',
          net_15:        'Within 15 days (Net-15)',
          net_30:        'Within 30 days (Net-30)',
          monthly:       'Monthly Billing',
          on_completion: 'On Completion (lump-sum)'
        })[answers.payment_terms] || 'Within 30 days (Net-30)'],
    ];

    html += '<div class="pt-review">';
    rows.forEach(r => {
      // r[2] may contain trusted inline HTML (<strong>, <span>) for "Open-ended" / "/ month" markers.
      // The values are server-/code-authored, never user-entered raw — safe to render as HTML.
      html += `<div class="pt-rev-row"><div class="pt-rev-ico"><i data-lucide="${r[0]}"></i></div><span class="pt-rev-lbl">${esc(r[1])}</span><span class="pt-rev-val">${r[2]}</span></div>`;
    });
    html += '</div>';

    // Swap next button label later
    setTimeout(() => {
      nextBtn.innerHTML = 'Submit Tender <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 2 11 13"/><path d="m22 2-7 20-4-9-9-4 20-7z"/></svg>';
      nextBtn.dataset.submit = '1';
      if (hi) nextBtn.disabled = true;
      if (typeof lucide !== 'undefined') lucide.createIcons();
    }, 50);

    return html;
  }

  function validate(){
    const q = Qs[idx];
    if (q.t === 'review') return true;

    let val;
    if (q.t === 'choice') {
      val = answers[q.f];
    } else if (q.t === 'timerange') {
      const s = document.getElementById('ptInStart').value;
      const e = document.getElementById('ptInEnd').value;
      if (!s || !e) return flag(document.getElementById('ptInStart'));
      answers.duty_times = { start: s, end: e };
      return true;
    } else if (q.t === 'schedule') {
      const rows = answers.rows || [];
      if (!rows.length) { alert('Add at least one schedule row.'); return false; }
      const isTemp = isTemporary();
      for (let i=0; i<rows.length; i++) {
        const r = rows[i];
        // Start date always required
        if (!r.start) { alert('Row ' + (i+1) + ': fill work start date.'); return false; }
        // End date required only for Temporary tenders. Permanent → optional (open-ended).
        if (isTemp && !r.end) { alert('Row ' + (i+1) + ': fill work end date.'); return false; }
        if (r.start < MIN_START) { alert('Row ' + (i+1) + ': start date must be at least 15 days from today.'); return false; }
        if (r.end && r.end <= r.start) { alert('Row ' + (i+1) + ': end date must be after start date.'); return false; }
        if (!r.duty_hours) { alert('Row ' + (i+1) + ': pick duty hours.'); return false; }
        if ((parseInt(r.num_guards)||0) < 1) { alert('Row ' + (i+1) + ': enter guard count.'); return false; }
        if ((parseFloat(r.price)||0) < 1) { alert('Row ' + (i+1) + ': enter price per guard.'); return false; }
      }
      // Bid deadline (lives on this step)
      const dl = answers.deadline || '';
      const dlEl = document.getElementById('ptDeadline');
      if (!dl) { alert('Set the bid deadline.'); return flag(dlEl); }
      if (dl < MIN_BID_DL) { alert('Bid deadline must be at least 3 days from today.'); return flag(dlEl); }
      const earliestStart = rows.filter(r => r.start).map(r => r.start).sort()[0];
      if (earliestStart && dl >= earliestStart) { alert('Bid deadline must be before the work start date (' + earliestStart + ').'); return flag(dlEl); }
      return true;
    } else if (q.t === 'location') {
      const st = document.getElementById('ptState').value.trim();
      const ct = document.getElementById('ptCity').value.trim();
      const pin = document.getElementById('ptPin').value.trim();
      const pinRes = document.getElementById('ptPinResult');
      const showPinErr = (txt) => {
        if (pinRes) {
          pinRes.style.cssText = 'display:block;margin-top:8px;padding:8px 12px;font-size:.84rem;font-weight:500;background:rgba(220,38,38,.08);color:#dc2626;border-left:3px solid #dc2626';
          pinRes.textContent = txt;
        }
      };
      if (!pin) { showPinErr('PIN code is mandatory — please enter your 6-digit PIN code.'); return flag(document.getElementById('ptPin'), 'Pincode is required'); }
      if (!/^\d{6}$/.test(pin)) { showPinErr('Enter a valid 6-digit PIN code.'); return flag(document.getElementById('ptPin'), 'Invalid PIN'); }
      if (!st || !ct) { showPinErr('Tap Fetch to detect your city & state from the PIN code.'); return flag(document.getElementById('ptPin'), 'Tap Fetch'); }
      answers.pincode = pin;
      answers.state = st;
      answers.city = ct;
      return true;
    } else {
      const el = document.getElementById('ptIn');
      val = el ? el.value.trim() : '';
    }

    if (!val && !q.optional) {
      const el = document.getElementById('ptIn');
      if (el) flag(el);
      return false;
    }

    // Specific validation
    if (q.f === 'start_date') {
      if (val < MIN_START) { flag(document.getElementById('ptIn'), 'Must be at least 15 days from today'); return false; }
    }
    if (q.f === 'end_date') {
      if (answers.start_date && val <= answers.start_date) { flag(document.getElementById('ptIn'), 'End date must be after start date'); return false; }
    }
    if (q.f === 'deadline') {
      if (val < MIN_BID_DL) { flag(document.getElementById('ptIn'), 'Must be at least 3 days from today'); return false; }
    }
    if (q.f === 'num_guards' && parseInt(val) < 1) return flag(document.getElementById('ptIn'));
    if (q.f === 'price_per_guard' && parseFloat(val) < 1) return flag(document.getElementById('ptIn'));

    answers[q.f] = val;
    return true;
  }

  function flag(el, msg){
    if (!el) return false;
    el.classList.add('has-err');
    setTimeout(() => el.classList.remove('has-err'), 700);
    if (msg) console.warn(msg);
    return false;
  }

  function go(dir){
    if (dir === 1 && !validate()) return;
    if (dir === 1 && nextBtn.dataset.submit === '1') { submitTender(); return; }
    stage.classList.add('leaving');
    setTimeout(() => {
      stage.classList.remove('leaving');
      idx = Math.max(0, Math.min(Qs.length-1, idx + dir));
      if (idx < Qs.length-1) { nextBtn.innerHTML = 'Continue <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>'; nextBtn.dataset.submit = ''; nextBtn.disabled = false; }
      renderQ();
      if (typeof lucide !== 'undefined') lucide.createIcons();
    }, 280);
  }

  function submitTender(){
    nextBtn.disabled = true;
    nextBtn.innerHTML = 'Submitting… <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" style="animation:spin 1s linear infinite"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg>';

    // Serialize all answers + computed fields
    const dr = scheduleDateRange();
    const t  = scheduleTotals();
    const firstRow = (answers.rows||[{}])[0] || {};
    const dutyHoursToType = (h) => h === '24' ? 'both' : (h === '12' ? '12h' : '8h');
    const avgPrice = t.guards > 0 ? (t.total / t.guards / Math.max(1, durationUnits())) : 0;
    const payload = {
      security_type: answers.security_type,
      tender_type: answers.tender_type,
      food_accommodation: answers.food_accommodation,
      city: answers.city,
      state: answers.state,
      pincode: answers.pincode,
      location: answers.city || '',
      start_date: dr.start,
      end_date: dr.end,
      duration_months: durationMonths(),
      duration_days: durationDays(),
      duty_type: dutyHoursToType(firstRow.duty_hours || '8'),
      duty_hours: firstRow.duty_hours || '8',
      shift_type: rowShiftType(firstRow),
      duty_start_time: rowShiftStart(firstRow),
      duty_end_time:   rowShiftEnd(firstRow),
      num_guards: t.guards,
      price_per_guard: Math.round(avgPrice),
      schedule_rows: answers.rows || [],
      schedule_total: t.total,
      add_gst: answers.add_gst || 'no',
      deadline: answers.deadline,
      payment_terms: answers.payment_terms || 'net_30',
    };
    document.getElementById('ptPayload').value = JSON.stringify(payload);
    document.getElementById('ptFinalForm').submit();
  }

  nextBtn.addEventListener('click', () => go(1));
  backBtn.addEventListener('click', () => go(-1));
  document.addEventListener('keydown', e => {
    if (e.key === 'Enter' && e.target.tagName !== 'TEXTAREA') {
      e.preventDefault();
      nextBtn.click();
    }
  });

  renderQ();
  if (typeof lucide !== 'undefined') lucide.createIcons();
})();
</script>

    </div><!-- /page-content -->
  </div><!-- /main-content -->
</div><!-- /app-shell -->

</body>
</html>

