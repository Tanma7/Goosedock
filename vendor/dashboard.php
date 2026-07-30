<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('vendor');
require_once __DIR__ . '/../config/vendor_profile.php';
require_once __DIR__ . '/../config/public_ids.php';
require_once __DIR__ . '/../config/notif_count.php';

$uid    = currentUserId();
$user   = currentUser();
$vendor = vendorByUserId($uid);
$comp   = vendorProfileCompletion($uid);
$pid    = ensurePublicId('users', $uid);
$vpid   = $vendor ? ensurePublicId('vendors', (int)$vendor['id']) : '';
$activeNav = 'dashboard';
$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Vendor Dashboard — GooseDock</title>
<link rel="icon" type="image/png" href="<?= APP_URL ?>/assets/img/favicon-32.png"><link rel="icon" type="image/png" sizes="32x32" href="<?= APP_URL ?>/assets/img/favicon-32.png">
<script src="<?= APP_URL ?>/assets/js/lucide.min.js"></script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/gd-theme.css">
<style>
  body{background:#FAF9F5;margin:0;font-family:'Inter',sans-serif;color:#1a1414}

  /* ══ Vendor Profile Card — 4-Zone Layout ══ */
  .vn-card{display:flex;align-items:stretch;background:#fff;border:1px solid rgba(26,20,20,.09);border-left:0;border-radius:0;box-shadow:0 4px 20px rgba(44,106,84,.08),0 1px 4px rgba(0,0,0,.04);overflow:hidden;position:relative;transition:box-shadow .3s;margin-bottom:20px}
  .vn-card::before{content:'';position:absolute;left:0;top:0;bottom:0;width:4px;background:linear-gradient(180deg,#c0654a 0%,#2c6a54 48%,#d4a017 100%);z-index:3}
  .vn-card:hover{box-shadow:0 8px 30px rgba(44,106,84,.11),0 2px 6px rgba(0,0,0,.05)}

  .vn-identity{display:flex;align-items:center;gap:14px;padding:16px 20px 16px 26px;background:linear-gradient(145deg,#0c0e14 0%,#141620 45%,#080c10 100%);border-right:1px solid rgba(255,255,255,.06);min-width:220px;max-width:265px;flex-shrink:0;position:relative;overflow:hidden;z-index:1}
  .vn-id-glow-t{position:absolute;top:-50px;right:-20px;width:150px;height:150px;background:radial-gradient(circle,rgba(192,101,74,.22) 0%,transparent 65%);pointer-events:none}
  .vn-id-glow-b{position:absolute;bottom:-40px;left:10px;width:120px;height:120px;background:radial-gradient(circle,rgba(44,106,84,.18) 0%,transparent 65%);pointer-events:none}
  .vn-avatar{flex-shrink:0;width:52px;height:52px;border-radius:8px;background:linear-gradient(135deg,#c0654a 0%,#2c6a54 55%,#8a3d27 100%);display:flex;align-items:center;justify-content:center;font-family:'Plus Jakarta Sans',sans-serif;font-weight:900;font-size:1.5rem;color:#fff;letter-spacing:-1px;box-shadow:0 0 0 2px rgba(192,101,74,.28),0 6px 18px rgba(192,101,74,.4),inset 0 1.5px 0 rgba(255,255,255,.22);border-bottom:3px solid #5a2a1a;transition:transform .25s cubic-bezier(.4,0,.2,1);z-index:1;user-select:none}
  .vn-avatar:hover{transform:scale(1.06) rotate(-1deg)}
  .vn-info{display:flex;flex-direction:column;gap:2px;min-width:0;position:relative;z-index:1}
  .vn-info-eyebrow{display:inline-flex;align-items:center;gap:4px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.52rem;font-weight:800;color:#e08060;letter-spacing:1.4px;text-transform:uppercase;line-height:1;margin-bottom:1px}
  .vn-info-eyebrow i{width:9px;height:9px}
  .vn-name{font-family:'Plus Jakarta Sans',sans-serif;font-size:1rem;font-weight:900;color:#FAF9F5;letter-spacing:-.3px;line-height:1.2;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:170px}
  .vn-meta{display:inline-flex;align-items:center;gap:4px;font-family:'Inter',sans-serif;font-size:.6rem;font-weight:500;color:rgba(250,249,245,.38);margin-top:1px}
  .vn-meta i{width:9px;height:9px;color:#2c6a54}
  .vn-badges{display:flex;flex-wrap:wrap;gap:4px;margin-top:5px}
  .vn-badge{display:inline-flex;align-items:center;gap:3px;padding:2.5px 8px;background:rgba(26,20,20,.25);border:1px solid rgba(255,255,255,.1);border-radius:0;font-family:'Plus Jakarta Sans',sans-serif;font-size:.54rem;font-weight:800;color:rgba(250,249,245,.55);letter-spacing:.7px;text-transform:uppercase;white-space:nowrap}
  .vn-badge i{width:8px;height:8px}
  .vn-badge-active{background:rgba(44,106,84,.28);border-color:rgba(44,106,84,.4);color:rgba(160,220,190,.9)}
  .vn-pid{display:inline-flex;align-items:center;gap:4px;margin-top:6px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.56rem;font-weight:700;color:rgba(250,249,245,.28);letter-spacing:.5px}
  .vn-pid i{width:9px;height:9px}
  .vn-since{display:inline-flex;align-items:center;gap:5px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.56rem;font-weight:600;color:rgba(250,249,245,.28);letter-spacing:.3px}
  .vn-since i{width:9px;height:9px}

  /* ── ② Stats 2×2 ── */
  .vn-stats{display:grid;grid-template-columns:1fr 1fr;grid-template-rows:1fr 1fr;flex:1;border-right:1px solid rgba(26,20,20,.08);position:relative;z-index:1}
  .vn-stat{display:flex;align-items:center;justify-content:center;border-right:1px solid rgba(26,20,20,.07);border-bottom:1px solid rgba(26,20,20,.07);padding:11px 12px;transition:background .18s;position:relative;overflow:hidden}
  .vn-stat:nth-child(even){border-right:0}
  .vn-stat:nth-child(3),.vn-stat:nth-child(4){border-bottom:0}
  .vn-stat::before{content:'';position:absolute;top:0;left:0;right:0;height:3px;transition:height .22s,opacity .22s}
  .vn-stat:hover::before{height:100%;opacity:.05}
  .vn-s-coral::before{background:#c0654a}.vn-s-sage::before{background:#2c6a54}.vn-s-green::before{background:#059669}.vn-s-gold::before{background:#d97706}
  .vn-stat-inner{display:flex;flex-direction:column;align-items:center;gap:2px;position:relative;z-index:1}
  .vn-stat-ico{width:14px;height:14px;flex-shrink:0;opacity:.3;transition:opacity .15s;margin-bottom:1px}
  .vn-stat:hover .vn-stat-ico{opacity:.85}
  .vn-stat-num{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.45rem;font-weight:900;color:#1a1414;line-height:1;letter-spacing:-.5px}
  .vn-stat-lbl{font-family:'Plus Jakarta Sans',sans-serif;font-size:.52rem;font-weight:800;color:rgba(26,20,20,.4);text-transform:uppercase;letter-spacing:.7px;white-space:nowrap;text-align:center}

  /* ── ③ Checklist summary ── */
  .vn-checks{display:flex;flex-direction:column;border-right:1px solid rgba(26,20,20,.08);min-width:155px;max-width:185px;flex-shrink:0;position:relative;z-index:1;overflow:hidden}
  .vn-checks-hd{display:flex;align-items:center;gap:7px;padding:10px 14px 9px;background:rgba(44,106,84,.04);border-bottom:1px solid rgba(44,106,84,.1);font-family:'Plus Jakarta Sans',sans-serif;font-size:.58rem;font-weight:800;color:rgba(26,20,20,.48);letter-spacing:.9px;text-transform:uppercase}
  .vn-checks-hd i{width:12px;height:12px;flex-shrink:0}
  .vn-checks-body{display:flex;flex-direction:column;gap:4px;padding:10px 14px;flex:1}
  .vn-pct-row{display:flex;align-items:baseline;gap:3px}
  .vn-pct-big{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.6rem;font-weight:900;color:#2c6a54;line-height:1;letter-spacing:-.5px}
  .vn-pct-lbl{font-family:'Plus Jakarta Sans',sans-serif;font-size:.54rem;font-weight:700;color:rgba(26,20,20,.4);text-transform:uppercase;letter-spacing:.7px}
  .vn-pct-sub{font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:600;color:rgba(26,20,20,.38)}
  .vn-pct-bar-wrap{height:4px;background:rgba(26,20,20,.08);border-radius:0;margin:4px 0;overflow:hidden}
  .vn-pct-bar{height:100%;background:linear-gradient(90deg,#2c6a54,#4ea888);transition:width .4s}
  .vn-chk-list{display:flex;flex-direction:column;gap:3px;margin-top:2px}
  .vn-chk-item{display:flex;align-items:center;gap:5px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.58rem;font-weight:600;color:rgba(26,20,20,.5);line-height:1.3;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:100%}
  .vn-chk-item i{width:9px;height:9px;flex-shrink:0}
  .vn-chk-item.done{color:#2c6a54}.vn-chk-item.miss{color:rgba(26,20,20,.35)}

  /* ── ④ Actions ── */
  .vn-actions{display:flex;flex-direction:column;align-items:stretch;justify-content:center;gap:6px;padding:14px 16px;flex-shrink:0;position:relative;z-index:1;min-width:152px}
  .vn-cta{display:inline-flex;align-items:center;gap:8px;padding:9px 14px;background:linear-gradient(180deg,#2c6a54 0%,#1f5742 100%);color:#FAF9F5 !important;text-decoration:none !important;border-radius:0;border:1px solid #1f5742;border-bottom:3px solid #c0654a;font-family:'Plus Jakarta Sans',sans-serif;font-size:.66rem;font-weight:900;letter-spacing:.5px;text-transform:uppercase;box-shadow:0 3px 10px rgba(44,106,84,.3);transition:transform .15s,box-shadow .15s;white-space:nowrap}
  .vn-cta:hover{transform:translateY(-1px);box-shadow:0 5px 16px rgba(44,106,84,.42)}
  .vn-cta i[data-lucide]{width:12px;height:12px;flex-shrink:0}
  .vn-cta-arr{opacity:.7;margin-left:auto;transition:transform .15s}
  .vn-cta:hover .vn-cta-arr{transform:translateX(2px)}
  .vn-cta-ghost{display:inline-flex;align-items:center;gap:7px;padding:7px 14px;background:transparent;color:rgba(26,20,20,.6) !important;text-decoration:none !important;border-radius:0;border:1px solid rgba(26,20,20,.12);font-family:'Plus Jakarta Sans',sans-serif;font-size:.64rem;font-weight:800;letter-spacing:.4px;text-transform:uppercase;transition:all .15s;white-space:nowrap}
  .vn-cta-ghost:hover{background:rgba(26,20,20,.04);color:#1a1414 !important;border-color:rgba(26,20,20,.22)}
  .vn-cta-ghost i[data-lucide]{width:12px;height:12px;flex-shrink:0}

  /* ── Checklist section below card ── */
  .vd-steps{background:#fff;border:1px solid rgba(26,20,20,.1);padding:22px 26px;margin-bottom:24px}
  .vd-steps-head{font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;font-weight:800;letter-spacing:1.6px;text-transform:uppercase;color:#2c6a54;margin-bottom:14px;padding-bottom:10px;border-bottom:1px solid rgba(44,106,84,.1);display:flex;align-items:center;gap:8px}
  .vd-steps-head svg{width:14px;height:14px;color:#c0654a}
  .vd-checklist{display:flex;flex-wrap:wrap;gap:6px}
  .vd-chk{display:inline-flex;align-items:center;gap:5px;padding:3px 9px;border:1px solid rgba(0,0,0,.1);font-size:.72rem;font-weight:600}
  .vd-chk.done{background:rgba(44,106,84,.08);border-color:rgba(44,106,84,.25);color:#2c6a54}
  .vd-chk.miss{color:rgba(26,20,20,.45)}
  .vd-chk svg{width:11px;height:11px}

  /* ── Responsive ── */
  @media(max-width:1100px){.vn-identity{min-width:195px}.vn-checks{min-width:140px}}
  @media(max-width:900px){.vn-card{flex-wrap:wrap}.vn-identity{min-width:0;flex:1;max-width:none;border-bottom:1px solid rgba(255,255,255,.07)}.vn-checks{min-width:0;flex:1;max-width:none;border-right:0;border-bottom:1px solid rgba(26,20,20,.08)}.vn-actions{border-bottom:1px solid rgba(26,20,20,.08);flex-direction:row;min-width:0;width:100%}.vn-cta,.vn-cta-ghost{flex:1;justify-content:center}.vn-stats{order:4;width:100%;border-right:0;border-top:1px solid rgba(26,20,20,.07)}}
  @media(max-width:580px){.vn-card{flex-direction:column;flex-wrap:nowrap}.vn-identity,.vn-checks,.vn-actions{width:100%;max-width:none;border-right:0;order:unset}.vn-actions{flex-direction:column}.vn-cta,.vn-cta-ghost{justify-content:flex-start}.vn-stats{order:unset;grid-template-columns:1fr 1fr 1fr 1fr;grid-template-rows:1fr}.vn-stat{border-bottom:0 !important;border-right:1px solid rgba(26,20,20,.07) !important}.vn-stat:last-child{border-right:0 !important}}
  @media(max-width:420px){.vn-stats{grid-template-columns:1fr 1fr;grid-template-rows:1fr 1fr}.vn-stat{border-right:1px solid rgba(26,20,20,.07) !important;border-bottom:1px solid rgba(26,20,20,.07) !important}.vn-stat:nth-child(even){border-right:0 !important}.vn-stat:nth-child(3),.vn-stat:nth-child(4){border-bottom:0 !important}.vn-stat-ico{display:none}.vn-stat-num{font-size:1.15rem}}
  @media(max-width:768px){.vd-steps{padding:16px 16px}.vd-steps-head{font-size:.62rem;letter-spacing:1.2px}}
</style>
</head>
<body class="has-vendor-rail">
<div class="app-shell">
  <?php require_once __DIR__ . '/includes/sidebar.php'; ?>
  <div class="main-content">
    <header class="topbar">
      <div class="topbar-left">
        <button class="topbar-toggle" id="sidebarToggle" aria-label="Toggle menu">
          <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="4" y1="6" x2="20" y2="6"/><line x1="4" y1="12" x2="20" y2="12"/><line x1="4" y1="18" x2="20" y2="18"/></svg>
        </button>
        <?php require __DIR__ . '/../includes/topbar-brand.php'; ?>
        <div class="gd-topbar-head">
          <div class="gd-topbar-eyebrow"><span class="gd-eye-dot"></span> Vendor Workspace</div>
          <h1 class="gd-topbar-title">Dashboard <span class="gd-topbar-accent">/</span> <em>Welcome, <?= e(explode(' ', $user['name'])[0]) ?></em></h1>
        </div>
      </div>
      <div class="topbar-right">
        <?php require __DIR__ . '/../includes/topbar-user.php'; ?>
      </div>
    </header>

    <div class="page-content">
      <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>" style="margin-bottom:16px"><i data-lucide="check-circle-2" style="width:15px;height:15px"></i> <?= e($flash['message']) ?></div>
      <?php endif; ?>

      <!-- ── Vendor Profile Card ──────────────────────────── -->
      <div class="vn-card">

        <!-- ① Identity -->
        <div class="vn-identity">
          <div class="vn-id-glow-t"></div>
          <div class="vn-id-glow-b"></div>
          <div class="vn-avatar"><?= strtoupper(substr((string)($vendor['name'] ?? $user['name'] ?? 'V'), 0, 1)) ?></div>
          <div class="vn-info">
            <div class="vn-info-eyebrow"><i data-lucide="zap"></i> Vendor Profile</div>
            <div class="vn-name"><?= e((string)($vendor['name'] ?? $user['name'] ?? '')) ?></div>
            <?php if (!empty($vendor['category']) || !empty($vendor['city'])): ?>
            <div class="vn-meta">
              <i data-lucide="briefcase"></i>
              <?= e((string)($vendor['category'] ?? 'No category'))  ?><?= !empty($vendor['city']) ? ' · ' . e((string)$vendor['city']) : '' ?>
            </div>
            <?php endif; ?>
            <div class="vn-badges">
              <span class="vn-badge vn-badge-active"><i data-lucide="check-circle-2"></i> Active Listing</span>
            </div>
            <?php if ($vpid): ?>
            <div class="vn-pid"><i data-lucide="hash"></i> <?= e(formatPublicId($vpid)) ?></div>
            <?php endif; ?>
            <?php if (!empty($user['created_at'])): ?>
            <div class="vn-since"><i data-lucide="calendar"></i> Since <?= date('d M Y', strtotime($user['created_at'])) ?></div>
            <?php endif; ?>
          </div>
        </div>

        <!-- ② Stats 2×2 -->
        <div class="vn-stats">
          <a href="<?= APP_URL ?>/vendor/edit_profile.php" class="vn-stat vn-s-coral" title="Improve your profile completion" style="text-decoration:none;color:inherit">
            <div class="vn-stat-inner">
              <i data-lucide="bar-chart-2" class="vn-stat-ico" style="color:#c0654a"></i>
              <div class="vn-stat-num" style="color:#c0654a"><?= $comp['pct'] ?><span style="font-size:.55em;font-weight:700;color:rgba(26,20,20,.4)">%</span></div>
              <div class="vn-stat-lbl">Profile Done</div>
            </div>
          </a>
          <a href="<?= APP_URL ?>/vendor/edit_profile.php#gallery" class="vn-stat vn-s-sage" title="Add gallery photos" style="text-decoration:none;color:inherit">
            <div class="vn-stat-inner">
              <i data-lucide="image" class="vn-stat-ico" style="color:#2c6a54"></i>
              <div class="vn-stat-num"><?= $comp['gallery_count'] ?></div>
              <div class="vn-stat-lbl">Gallery Photos</div>
            </div>
          </a>
          <div class="vn-stat vn-s-green">
            <div class="vn-stat-inner">
              <i data-lucide="list-checks" class="vn-stat-ico" style="color:#059669"></i>
              <div class="vn-stat-num"><?= $comp['filled'] ?><span style="font-size:.5em;font-weight:700;letter-spacing:0;color:rgba(26,20,20,.4)">/<?= $comp['total'] ?></span></div>
              <div class="vn-stat-lbl">Sections Filled</div>
            </div>
          </div>
          <?php if ($vpid): ?>
          <a href="<?= APP_URL ?>/profile/vendor.php?id=<?= e($vpid) ?>" class="vn-stat vn-s-gold" title="View your public page" target="_blank" style="text-decoration:none;color:inherit">
            <div class="vn-stat-inner">
              <i data-lucide="external-link" class="vn-stat-ico" style="color:#d97706"></i>
              <div class="vn-stat-num" style="font-size:.65rem;font-weight:800;color:#d97706;letter-spacing:.2px;font-family:'Inter',monospace"><?= e(substr($vpid,0,4).' '.substr($vpid,4,4)) ?></div>
              <div class="vn-stat-lbl">Public ID</div>
            </div>
          </a>
          <?php else: ?>
          <div class="vn-stat vn-s-gold">
            <div class="vn-stat-inner">
              <i data-lucide="hash" class="vn-stat-ico" style="color:#d97706"></i>
              <div class="vn-stat-num">—</div>
              <div class="vn-stat-lbl">Public ID</div>
            </div>
          </div>
          <?php endif; ?>
        </div>

        <!-- ③ Checklist summary -->
        <div class="vn-checks">
          <div class="vn-checks-hd">
            <i data-lucide="list-checks"></i>
            <span>Profile Checklist</span>
          </div>
          <div class="vn-checks-body">
            <div class="vn-pct-row">
              <div class="vn-pct-big"><?= $comp['pct'] ?>%</div>
              <div class="vn-pct-lbl">Complete</div>
            </div>
            <div class="vn-pct-bar-wrap"><div class="vn-pct-bar" style="width:<?= $comp['pct'] ?>%"></div></div>
            <div class="vn-pct-sub"><?= $comp['filled'] ?> of <?= $comp['total'] ?> sections filled</div>
            <div class="vn-chk-list">
              <?php $shown = 0; foreach ($comp['checks'] as $label => $ok): if ($shown >= 4) break; ?>
              <div class="vn-chk-item <?= $ok ? 'done' : 'miss' ?>">
                <i data-lucide="<?= $ok ? 'check-circle-2' : 'circle' ?>"></i>
                <span><?= e($label) ?></span>
              </div>
              <?php $shown++; endforeach; ?>
            </div>
          </div>
        </div>

        <!-- ④ Actions -->
        <div class="vn-actions">
          <a href="<?= APP_URL ?>/vendor/edit_profile.php" class="vn-cta">
            <i data-lucide="edit-3"></i>
            <span>Edit Profile</span>
            <i data-lucide="arrow-right" class="vn-cta-arr"></i>
          </a>
          <?php if ($vpid): ?>
          <a href="<?= APP_URL ?>/profile/vendor.php?id=<?= e($vpid) ?>" class="vn-cta-ghost" target="_blank">
            <i data-lucide="external-link"></i>
            <span>Public Page</span>
          </a>
          <?php if ($vpid): ?>
          <a href="#" onclick="navigator.clipboard.writeText('<?= e($vpid) ?>');this.textContent='Copied!';setTimeout(()=>this.textContent='Copy ID',1500);return false" class="vn-cta-ghost">
            <i data-lucide="copy"></i>
            <span>Copy ID</span>
          </a>
          <?php endif; ?>
          <?php endif; ?>
        </div>

      </div>

      <div class="vd-steps">
        <div class="vd-steps-head"><i data-lucide="list-checks"></i> Profile Checklist</div>
        <div class="vd-checklist">
          <?php foreach ($comp['checks'] as $label => $ok): ?>
            <span class="vd-chk <?= $ok ? 'done' : 'miss' ?>"><i data-lucide="<?= $ok ? 'check' : 'circle' ?>"></i> <?= e($label) ?></span>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- My Payments -->
      <div style="margin-top:24px">
        <?php include __DIR__ . '/../includes/my-payments.php'; ?>
      </div>

    </div>
  </div>
</div>
<script>if (typeof lucide !== 'undefined') lucide.createIcons();</script>
<?php include __DIR__ . '/../includes/vendor-rail.php'; ?>
</body>
</html>

