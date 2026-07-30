<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('client');
require_once __DIR__ . '/../config/notif_count.php';

$db        = getDB();
$uid       = currentUserId();
$user      = currentUser();
$tenderId  = (int)($_GET['tender_id'] ?? 0);

if ($tenderId <= 0) { setFlash('danger', 'Invalid tender.'); redirect('client/my_tenders.php'); }

/* ── Validate the deal exists, is revealed, belongs to this client, not already rated ── */
$stmt = $db->prepare(
    "SELECT d.id AS deal_id, d.agency_id, d.revealed_at, t.id AS tender_id, t.title,
            (SELECT id FROM agency_ratings WHERE deal_id = d.id) AS existing_rating_id,
            COALESCE(a.agency_name, u.name) AS agency_display
     FROM accepted_deals d
     JOIN tenders t ON t.id = d.tender_id
     JOIN users   u ON u.id = d.agency_id
     LEFT JOIN agencies a ON a.user_id = d.agency_id
     WHERE d.tender_id = ? AND d.client_id = ?"
);
$stmt->execute([$tenderId, $uid]);
$deal = $stmt->fetch();

if (!$deal)                       { setFlash('danger', 'Deal not found.'); redirect('client/my_tenders.php'); }
if (empty($deal['revealed_at']))  { setFlash('warning', 'You can rate the agency only after both payments are confirmed and the deal is revealed.'); redirect('client/my_tenders.php'); }
if (!empty($deal['existing_rating_id'])) { setFlash('info', 'You have already rated this agency.'); redirect('client/my_tenders.php'); }

/* ── POST: insert rating + recompute agency average ── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $stars  = (int)($_POST['stars'] ?? 0);
    $review = trim((string)($_POST['review'] ?? ''));
    if ($stars < 1 || $stars > 5) {
        setFlash('danger', 'Please pick a rating between 1 and 5 stars.');
        redirect('client/rate_agency.php?tender_id=' . $tenderId);
    }
    $review = mb_substr($review, 0, 1000);

    $db->prepare(
        "INSERT INTO agency_ratings (deal_id, tender_id, client_id, agency_id, stars, review)
         VALUES (?, ?, ?, ?, ?, ?)"
    )->execute([
        (int)$deal['deal_id'], $tenderId, $uid, (int)$deal['agency_id'],
        $stars, $review !== '' ? $review : null,
    ]);

    /* Recompute aggregate for the agency */
    $agg = $db->prepare(
        "SELECT AVG(stars) AS avg_s, COUNT(*) AS n FROM agency_ratings WHERE agency_id = ?"
    );
    $agg->execute([(int)$deal['agency_id']]);
    $aggRow = $agg->fetch();
    $newAvg = round((float)($aggRow['avg_s'] ?? 0), 2);
    $newCnt = (int)($aggRow['n'] ?? 0);

    $db->prepare("UPDATE agencies SET rating = ?, rating_count = ? WHERE user_id = ?")
       ->execute([$newAvg, $newCnt, (int)$deal['agency_id']]);

    /* Notify the agency */
    $db->prepare(
        "INSERT INTO notifications (user_id, message, type, link)
         VALUES (?, ?, 'bid_accepted', ?)"
    )->execute([
        (int)$deal['agency_id'],
        'A client just rated your service ' . $stars . '-star for tender "' . addslashes($deal['title']) . '".',
        APP_URL . '/agency/dashboard.php',
    ]);

    setFlash('success', 'Thank you! Your rating has been submitted.');
    redirect('client/my_tenders.php?filter=accepted');
}

$flash     = getFlash();
$activeNav = 'my_tenders';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Rate Agency — GooseDock</title>
  <link rel="icon" type="image/png" href="<?= APP_URL ?>/assets/img/favicon-32.png"><link rel="icon" type="image/png" sizes="32x32" href="<?= APP_URL ?>/assets/img/favicon-32.png">
  <script src="<?= APP_URL ?>/assets/js/lucide.min.js"></script>
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/gd-theme.css">
  <style>
    .rate-shell{max-width:640px;margin:0 auto;padding:20px;}
    .rate-card{
      background:#fff;border:1px solid rgba(26,20,20,.1);
      border-left:3px solid #c0654a;
      padding:32px 36px;
      box-shadow:0 8px 24px rgba(44,106,84,.08),0 1px 3px rgba(0,0,0,.04);
    }
    .rate-eyebrow{font-family:'Plus Jakarta Sans',sans-serif;font-size:.62rem;font-weight:800;letter-spacing:1.8px;text-transform:uppercase;color:#c0654a;margin-bottom:8px}
    .rate-title{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.6rem;font-weight:900;color:#2c6a54;letter-spacing:-.5px;margin-bottom:6px}
    .rate-sub{font-size:.88rem;color:rgba(26,20,20,.7);margin-bottom:8px;line-height:1.55}
    .rate-tender{display:inline-flex;align-items:center;gap:6px;padding:5px 11px;background:rgba(44,106,84,.06);border:1px solid rgba(44,106,84,.2);font-size:.74rem;color:#2c6a54;font-weight:700;margin-bottom:24px;border-radius:999px}
    .stars-row{display:flex;gap:6px;justify-content:center;margin:18px 0 8px}
    .star-btn{
      width:54px;height:54px;border:none;background:transparent;cursor:pointer;
      display:flex;align-items:center;justify-content:center;
      transition:transform .15s;
    }
    .star-btn:hover{transform:scale(1.15)}
    .star-btn svg{width:42px;height:42px;color:rgba(26,20,20,.18);transition:color .12s,filter .15s}
    .star-btn.active svg{color:#fbbf24;fill:#fbbf24;filter:drop-shadow(0 3px 6px rgba(251,191,36,.5))}
    .stars-label{text-align:center;font-family:'Plus Jakarta Sans',sans-serif;font-size:.78rem;font-weight:800;letter-spacing:1px;text-transform:uppercase;color:#c0654a;min-height:18px;margin-bottom:18px}
    .rate-textarea{
      width:100%;min-height:110px;padding:12px 14px;
      border:1px solid rgba(26,20,20,.18);background:#FAF9F5;
      font-family:'Inter',sans-serif;font-size:.88rem;color:#1a1414;
      resize:vertical;outline:none;transition:border-color .2s,box-shadow .2s;
    }
    .rate-textarea:focus{border-color:#c0654a;box-shadow:0 0 0 3px rgba(192,101,74,.12)}
    .rate-actions{display:flex;justify-content:space-between;gap:12px;margin-top:20px;flex-wrap:wrap}
    .btn-rate-submit{
      display:inline-flex;align-items:center;gap:7px;
      padding:11px 22px;background:#2c6a54;color:#fffbf2;
      font-family:'Plus Jakarta Sans',sans-serif;font-size:.82rem;font-weight:800;letter-spacing:.8px;text-transform:uppercase;
      border:1px solid #2c6a54;border-bottom:2px solid #c0654a;
      cursor:pointer;
      box-shadow:0 6px 14px rgba(44,106,84,.3),inset 0 1px 0 rgba(255,255,255,.15);
      transition:all .2s;
    }
    .btn-rate-submit:hover{transform:translateY(-1px);box-shadow:0 10px 20px rgba(44,106,84,.45)}
    .btn-rate-submit:disabled{opacity:.4;cursor:not-allowed;transform:none;box-shadow:none}
    .btn-rate-cancel{display:inline-flex;align-items:center;gap:6px;padding:11px 18px;background:transparent;color:#1a1414;border:1px solid rgba(26,20,20,.2);text-decoration:none;font-family:'Plus Jakarta Sans',sans-serif;font-size:.78rem;font-weight:800;letter-spacing:.6px;text-transform:uppercase;}
    .btn-rate-cancel:hover{background:rgba(26,20,20,.05)}
  </style>
</head>
<body>

<div class="app-shell">
  <?php include __DIR__ . '/includes/sidebar.php'; ?>
  <div class="main-content">
    <header class="topbar">
      <div class="topbar-left">
        <button class="topbar-toggle" id="sidebarToggle"><i data-lucide="menu" style="width:20px;height:20px;"></i></button>
        <?php require __DIR__ . '/../includes/topbar-brand.php'; ?>
        <div class="gd-topbar-head">
          <div class="gd-topbar-eyebrow"><span class="gd-eye-dot"></span> Feedback</div>
          <h1 class="gd-topbar-title">Rate Your Agency</h1>
        </div>
      </div>
      <div class="topbar-right">
        <a href="<?= APP_URL ?>/notifications.php" class="topbar-icon-btn"><i data-lucide="bell" style="width:20px;height:20px;"></i></a>
        <?php require __DIR__ . '/../includes/topbar-user.php'; ?>
      </div>
    </header>

    <div class="page-content">
      <div class="rate-shell">
        <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>" style="margin-bottom:18px;"><?= e($flash['message']) ?></div>
        <?php endif; ?>

        <div class="rate-card">
          <div class="rate-eyebrow">★ Service Feedback</div>
          <h2 class="rate-title">How was <?= e((string)($deal['agency_display'] ?? 'the agency')) ?>?</h2>
          <p class="rate-sub">Your honest feedback helps other clients pick the right partners. Ratings are public on the agency's profile.</p>
          <span class="rate-tender"><i data-lucide="file-text" style="width:11px;height:11px;"></i> <?= e((string)$deal['title']) ?></span>

          <form method="POST" action="rate_agency.php?tender_id=<?= $tenderId ?>" id="rateForm">
            <?= csrfField() ?>
            <input type="hidden" name="stars" id="starsInput" value="0">

            <div class="stars-row" id="starsRow">
              <?php for ($i = 1; $i <= 5; $i++): ?>
              <button type="button" class="star-btn" data-stars="<?= $i ?>" aria-label="<?= $i ?> stars">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><polygon points="12,2 15,8.5 22,9.5 17,14.5 18.3,22 12,18.5 5.7,22 7,14.5 2,9.5 9,8.5"/></svg>
              </button>
              <?php endfor; ?>
            </div>
            <div class="stars-label" id="starsLabel">Pick a rating</div>

            <label style="display:block;font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;font-weight:800;letter-spacing:1.2px;text-transform:uppercase;color:rgba(26,20,20,.55);margin-bottom:6px;">Write a review (optional)</label>
            <textarea name="review" class="rate-textarea" placeholder="Share what went well, response time, professionalism, quality of guards…" maxlength="1000"></textarea>

            <div class="rate-actions">
              <a href="my_tenders.php?filter=accepted" class="btn-rate-cancel"><i data-lucide="x" style="width:13px;height:13px;"></i> Cancel</a>
              <button type="submit" class="btn-rate-submit" id="submitBtn" disabled>
                <i data-lucide="send" style="width:14px;height:14px;"></i> Submit Rating
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </div>
</div>

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<script>
(function(){
  const labels = ['Pick a rating','Poor','Fair','Good','Great','Excellent'];
  const btns = document.querySelectorAll('.star-btn');
  const input = document.getElementById('starsInput');
  const lbl = document.getElementById('starsLabel');
  const submit = document.getElementById('submitBtn');
  let chosen = 0;
  function paint(n){ btns.forEach((b,i)=>b.classList.toggle('active', i < n)); lbl.textContent = labels[n] || ''; }
  btns.forEach((b,i)=>{
    b.addEventListener('mouseenter', ()=>paint(i+1));
    b.addEventListener('click', ()=>{
      chosen = i+1; input.value = chosen; paint(chosen); submit.disabled = false;
    });
  });
  document.getElementById('starsRow').addEventListener('mouseleave', ()=>paint(chosen));
})();
</script>
</body>
</html>

