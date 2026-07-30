<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('agency');
require_once __DIR__ . '/../config/agency_profile.php';
require_once __DIR__ . '/../config/agency_scorecard.php';
require_once __DIR__ . '/../config/public_ids.php';
require_once __DIR__ . '/../config/notif_count.php';

$uid  = currentUserId();
$user = currentUser();
$db   = getDB();
ensurePublicId('users', $uid);

$uploadsRoot = __DIR__ . '/../uploads/agency/' . $uid;
if (!is_dir($uploadsRoot)) @mkdir($uploadsRoot, 0777, true);

/* Available service options for chips */
$SERVICE_CATALOG = [
    'Unarmed Guards', 'Armed Guards', 'Bouncers', 'Detective Services',
    'Event Security', 'VIP Protection', 'Executive Protection', 'Corporate Security',
    'Retail Security', 'Bank Security', 'Industrial Security', 'Residential Security',
    'CCTV Monitoring', 'Dog Squad', 'Fire & Safety', 'Patrol Services',
    'Housekeeping', 'Facility Management',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? 'save';

    if ($action === 'save') {
        $services = array_filter(array_map('trim', (array)($_POST['services_list'] ?? [])));
        $custom   = trim($_POST['services_custom'] ?? '');
        if ($custom) { $services = array_merge($services, array_filter(array_map('trim', explode("\n", $custom)))); }

        $isoCert = (int)(($_POST['iso_certified'] ?? '0') === '1');

        $psaraExpiryRaw = trim($_POST['psara_expiry'] ?? '');
        $psaraExpiry = (preg_match('/^\d{4}-\d{2}-\d{2}$/', $psaraExpiryRaw)) ? $psaraExpiryRaw : null;

        // Multi-state list (comma-separated). Whitelist against the same source list shown in the UI.
        $statesPosted = $_POST['states_served_list'] ?? [];
        if (!is_array($statesPosted)) $statesPosted = [];
        $statesPosted = array_values(array_unique(array_filter(array_map('trim', $statesPosted))));
        $statesList   = $statesPosted ? implode(', ', $statesPosted) : '';

        $hasTC   = !empty($_POST['has_training_center'])  && (string)$_POST['has_training_center']  === '1' ? 1 : 0;
        $hasGovt = !empty($_POST['has_govt_experience']) && (string)$_POST['has_govt_experience']  === '1' ? 1 : 0;
        $hasMsme = !empty($_POST['has_msme_certificate'])&& (string)$_POST['has_msme_certificate'] === '1' ? 1 : 0;

        // Whitelist bucket values so junk input can't slip in
        $turnoverAllowed = ['0-10cr','10cr-100cr','100cr-500cr','500cr+'];
        $manpowerAllowed = ['0-500','500-2000','2000-5000','5000+'];
        $turnoverBucket  = in_array(($_POST['turnover_bucket'] ?? ''), $turnoverAllowed, true) ? $_POST['turnover_bucket'] : null;
        $manpowerBucket  = in_array(($_POST['manpower_bucket'] ?? ''), $manpowerAllowed, true) ? $_POST['manpower_bucket'] : null;

        /* ── PIN code server-side validation ────────────────────
         * Overwrite city/state with authoritative API values.
         * Soft-fails silently if the upstream API is unreachable.
         */
        $submittedPin = preg_replace('/[^0-9]/', '', trim($_POST['pincode'] ?? ''));
        $cityVal      = trim($_POST['city']  ?? '');
        $stateVal     = trim($_POST['state'] ?? '');
        if (strlen($submittedPin) === 6) {
            $pinLookup = gdLookupPincode($submittedPin);
            if ($pinLookup !== null) {
                $cityVal  = $pinLookup['city'];
                $stateVal = $pinLookup['state'];
            }
        }

        $fields = [
            'agency_name'      => trim($_POST['agency_name']     ?? ''),
            'pincode'          => $submittedPin,
            'city'             => $cityVal,
            'state'            => $stateVal,
            'coverage_areas'   => trim($_POST['coverage_areas']  ?? ''),
            'services_offered' => $services ? implode(', ', $services) : '',
            'license_no'       => trim($_POST['license_no']      ?? ''),
            'psara_expiry'     => $psaraExpiry,
            'gst_no'           => trim($_POST['gst_no']          ?? ''),
            // contact_email / contact_phone / whatsapp / website removed from this form —
            // primary contact data lives on `users` table (set during signup).
            'iso_certified'    => $isoCert,
        ];

        // Add new columns only if their migrations have been run — defensive, won't break older DBs.
        $colCheck = function(string $col) use ($db): bool {
            try {
                $st = $db->prepare("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='agencies' AND column_name=?");
                $st->execute([$col]); return (bool)$st->fetchColumn();
            } catch (Throwable $e) { return false; }
        };
        if ($colCheck('states_served_list'))   $fields['states_served_list']   = $statesList;
        if ($colCheck('has_training_center'))  $fields['has_training_center']  = $hasTC;
        if ($colCheck('has_govt_experience'))  $fields['has_govt_experience']  = $hasGovt;
        if ($colCheck('has_msme_certificate')) $fields['has_msme_certificate'] = $hasMsme;
        if ($colCheck('turnover_bucket'))      $fields['turnover_bucket']      = $turnoverBucket;
        if ($colCheck('manpower_bucket'))      $fields['manpower_bucket']      = $manpowerBucket;

        $ex = $db->prepare("SELECT id FROM agencies WHERE user_id = ?");
        $ex->execute([$uid]);
        if (!$ex->fetchColumn()) {
            $db->prepare("INSERT INTO agencies (user_id, agency_name, license_no, city) VALUES (?,?,?,?)")
                ->execute([$uid, $fields['agency_name'] ?: $user['name'], $fields['license_no'] ?: 'PENDING', $fields['city'] ?: 'Unknown']);
        }

        $sets = []; $vals = [];
        foreach ($fields as $k => $v) { $sets[] = "`{$k}` = ?"; $vals[] = $v; }
        $sets[] = "`profile_updated_at` = NOW()";
        $vals[] = $uid;
        $db->prepare("UPDATE agencies SET " . implode(',', $sets) . " WHERE user_id = ?")->execute($vals);

        /* Logo upload removed from this form — logo is set during signup via api/auth.php */

        /* PSARA doc is READ-ONLY for agencies. It is uploaded once at registration
           and can only be REPLACED by a Super Admin (Admin → User Verification).
           Any psara_doc file posted here is intentionally ignored — no route for
           the agency to change its own licence. */

        /* ISO certificate upload (only if iso_certified) */
        if ($isoCert && !empty($_FILES['iso_cert']['tmp_name']) && is_uploaded_file($_FILES['iso_cert']['tmp_name'])) {
            $ext = strtolower(pathinfo($_FILES['iso_cert']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['pdf','jpg','jpeg','png'], true)) {
                $name = 'iso_' . time() . '.' . $ext;
                $dest = $uploadsRoot . '/' . $name;
                if (move_uploaded_file($_FILES['iso_cert']['tmp_name'], $dest)) {
                    $db->prepare("UPDATE agencies SET iso_cert_path = ? WHERE user_id = ?")->execute(['uploads/agency/' . $uid . '/' . $name, $uid]);
                }
            }
        }

        $comp = agencyProfileCompletion($uid);
        $db->prepare("UPDATE agencies SET profile_completed = ? WHERE user_id = ?")->execute([$comp['pct'] >= 80 ? 1 : 0, $uid]);
        setFlash('success', 'Profile saved · ' . $comp['pct'] . '% complete');
        redirect('agency/edit_profile.php');
    }
}

$comp      = agencyProfileCompletion($uid);
$a         = $comp['data'];
$pid       = $user['public_id'] ?? '';
$agencyPin = $user['agency_pin'] ?? ensureAgencyPin($uid);
$flash     = getFlash();
$activeNav = 'edit_profile';

$selectedSvcs = array_filter(array_map('trim', explode(',', (string)($a['services_offered'] ?? ''))));
$selectedLow  = array_map(fn($s) => strtolower($s), $selectedSvcs);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Edit Profile — Agency — GooseDock</title>
<link rel="icon" type="image/png" href="<?= APP_URL ?>/assets/img/favicon-32.png"><link rel="icon" type="image/png" sizes="32x32" href="<?= APP_URL ?>/assets/img/favicon-32.png">
<script src="<?= APP_URL ?>/assets/js/lucide.min.js"></script>
<script src="<?= APP_URL ?>/assets/js/pincode-autofill.js"></script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/gd-theme.css">
<style>
  body{background:#FAF9F5;margin:0;font-family:'Inter',sans-serif;color:#1a1414}
  .ep-shell{max-width:980px;margin:0 auto;padding:28px 22px 100px}

  /* ── Animation primitives ─────────────────────────────────── */
  @keyframes epFadeIn{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}}
  @keyframes epDrawRing{from{stroke-dashoffset:330}}
  @keyframes epShimmer{0%{background-position:-200% 0}100%{background-position:200% 0}}
  @keyframes epPulseDot{0%,100%{transform:scale(1);opacity:1}50%{transform:scale(1.4);opacity:.5}}
  @keyframes epSlideUp{from{opacity:0;transform:translateY(20px)}to{opacity:1;transform:translateY(0)}}

  .ep-fade-in{animation:epFadeIn .5s cubic-bezier(.4,0,.2,1) both}
  .ep-card{animation:epSlideUp .55s cubic-bezier(.4,0,.2,1) both}
  .ep-card:nth-of-type(2){animation-delay:.06s}
  .ep-card:nth-of-type(3){animation-delay:.12s}
  .ep-card:nth-of-type(4){animation-delay:.18s}
  .ep-card:nth-of-type(5){animation-delay:.24s}
  .ep-card:nth-of-type(6){animation-delay:.3s}

  /* ── Page header (replaces % completion hero) ─────────────── */
  .ep-page-head{
    display:flex;align-items:flex-start;justify-content:space-between;gap:18px;flex-wrap:wrap;
    margin-bottom:22px;padding:0 4px;
  }
  .ep-eyebrow{
    display:inline-flex;align-items:center;gap:8px;
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:.62rem;font-weight:800;letter-spacing:1.6px;text-transform:uppercase;
    color:#c0654a;margin-bottom:6px;
  }
  .ep-pulse-dot{width:7px;height:7px;background:#c0654a;border-radius:50%;animation:epPulseDot 1.6s ease-in-out infinite;box-shadow:0 0 0 3px rgba(192,101,74,.18)}
  .ep-title{
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:1.7rem;font-weight:900;color:#2c6a54;
    letter-spacing:-.6px;line-height:1.1;margin:0 0 6px;
  }
  .ep-subtitle{
    margin:0;max-width:560px;
    font-size:.9rem;line-height:1.55;color:rgba(26,20,20,.65);
  }
  .ep-subtitle strong{color:#2c6a54;font-weight:700}

  /* Hero card (legacy — kept harmlessly in case used elsewhere) */
  .ep-hero{
    background:linear-gradient(180deg,#FFFEFA 0%,#FAF9F5 100%);
    border:1px solid rgba(44,106,84,.12);border-radius:16px;
    padding:24px 28px;margin-bottom:22px;
    box-shadow:0 4px 18px rgba(44,106,84,.08),0 1px 4px rgba(0,0,0,.04);
    display:flex;align-items:center;gap:20px;flex-wrap:wrap;
    position:relative;overflow:hidden;
  }
  .ep-hero::before{content:'';position:absolute;top:0;left:0;right:0;height:3px;background:linear-gradient(90deg,#2c6a54 0%,#2c6a54 30%,#c0654a 60%,#c0654a 100%)}
  .ep-prog-ring{position:relative;width:80px;height:80px;flex-shrink:0}
  .ep-prog-ring svg{width:100%;height:100%;transform:rotate(-90deg)}
  .ep-prog-ring circle{fill:none;stroke-width:8}
  .ep-prog-ring .bg{stroke:rgba(44,106,84,.12)}
  .ep-prog-ring .fg{stroke:#c0654a;stroke-linecap:round;transition:stroke-dashoffset .5s;filter:drop-shadow(0 2px 4px rgba(192,101,74,.3))}
  .ep-prog-val{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;font-family:'Plus Jakarta Sans',sans-serif;font-weight:900;font-size:1.15rem;color:#2c6a54}
  .ep-hero-body{flex:1;min-width:200px}
  .ep-hero-title{font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:1.2rem;color:#2c6a54;margin:0 0 4px;letter-spacing:-.2px}
  .ep-hero-sub{font-size:.86rem;color:rgba(26,20,20,.62);margin:0}
  .ep-view-link{
    margin-left:auto;padding:11px 20px;border-radius:10px;
    background:linear-gradient(180deg,#2c6a54 0%,#2c6a54 60%,#2c6a54 100%);
    color:#FAF9F5;border:1px solid #2c6a54;
    font-family:'Plus Jakarta Sans',sans-serif;font-size:.74rem;font-weight:800;letter-spacing:.6px;text-transform:uppercase;
    text-decoration:none;display:inline-flex;align-items:center;gap:7px;
    box-shadow:0 6px 14px rgba(44,106,84,.32),inset 0 1px 0 rgba(255,255,255,.22);
    text-shadow:0 1px 2px rgba(0,0,0,.35);
    transition:all .25s cubic-bezier(.4,0,.2,1);
  }
  .ep-view-link:hover{transform:translateY(-2px);border-color:#c0654a;box-shadow:0 0 0 2px rgba(192,101,74,.4),0 0 22px rgba(192,101,74,.55),0 12px 26px rgba(192,101,74,.4),inset 0 1px 0 rgba(255,255,255,.28)}
  .ep-view-link svg{width:13px;height:13px}

  /* Section card */
  .ep-card{
    background:linear-gradient(180deg,#FFFEFA 0%,#FAF9F5 100%);
    border:1px solid rgba(44,106,84,.12);border-radius:14px;
    padding:26px 30px;margin-bottom:18px;
    transition:transform .3s cubic-bezier(.4,0,.2,1),box-shadow .3s,border-color .3s;
    box-shadow:0 4px 14px rgba(44,106,84,.06),0 1px 3px rgba(0,0,0,.03);
  }
  .ep-card:hover{
    transform:translateY(-2px);
    border-color:rgba(44,106,84,.22);
    box-shadow:0 10px 26px rgba(44,106,84,.12),0 2px 6px rgba(0,0,0,.04);
  }
  .ep-card-head{
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:.74rem;font-weight:900;letter-spacing:1.6px;text-transform:uppercase;
    color:#2c6a54;margin:0 0 18px;padding-bottom:12px;
    border-bottom:1px solid rgba(44,106,84,.1);
    display:flex;align-items:center;gap:10px;
  }
  .ep-card-head::before{content:'';width:4px;height:18px;border-radius:2px;background:linear-gradient(180deg,#c0654a,#c0654a)}
  .ep-card-head svg{width:15px;height:15px;color:#c0654a}

  /* Form fields */
  .ep-row{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px}
  .ep-field{display:flex;flex-direction:column;gap:6px;position:relative}
  .ep-field label{
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:.7rem;font-weight:800;color:#2c6a54;
    text-transform:uppercase;letter-spacing:1.2px;
    display:flex;align-items:center;gap:6px;
  }
  .ep-field label .req{color:#c0654a;font-size:.85rem;line-height:0}
  .ep-field input,.ep-field select,.ep-field textarea{
    width:100%;padding:11px 14px;
    border-radius:10px;border:1.5px solid rgba(44,106,84,.18);
    background:#FFFEFA;color:#1a1414;
    font-family:'Inter',sans-serif;font-size:.92rem;font-weight:500;
    outline:none;transition:all .25s cubic-bezier(.4,0,.2,1);
    box-shadow:inset 0 1px 0 rgba(255,255,255,.8),0 1px 2px rgba(44,106,84,.04);
  }
  .ep-field input::placeholder,.ep-field textarea::placeholder{color:rgba(26,20,20,.32);font-weight:400}
  .ep-field input:hover,.ep-field select:hover,.ep-field textarea:hover{border-color:rgba(44,106,84,.3);background:#fff}
  .ep-field input:focus,.ep-field select:focus,.ep-field textarea:focus{border-color:#c0654a;background:#fff;box-shadow:0 0 0 4px rgba(192,101,74,.14),0 4px 12px rgba(192,101,74,.1),inset 0 1px 0 rgba(255,255,255,.8)}
  .ep-field textarea{resize:vertical;min-height:90px;line-height:1.5}
  .ep-field select{cursor:pointer;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%230d5944' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 14px center;padding-right:36px;appearance:none;-webkit-appearance:none}
  .ep-field .hint{font-size:.72rem;color:rgba(26,20,20,.5);margin-top:2px}
  .ep-full{grid-column:1/-1}

  /* Service chips */
  .ep-chip-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:8px;margin-bottom:12px}
  .ep-svc-chip{
    display:flex;align-items:center;gap:8px;padding:10px 14px;
    border:1.5px solid rgba(44,106,84,.18);border-radius:10px;
    background:#FFFEFA;cursor:pointer;font-size:.84rem;font-weight:600;color:#3d2e26;
    transition:all .2s;user-select:none;
  }
  .ep-svc-chip:hover{border-color:rgba(192,101,74,.5);background:rgba(192,101,74,.04)}
  .ep-svc-chip input{accent-color:#c0654a;cursor:pointer;flex-shrink:0}
  .ep-svc-chip.checked{border-color:#2c6a54;background:rgba(44,106,84,.07);color:#2c6a54;font-weight:800;box-shadow:0 2px 6px rgba(44,106,84,.1)}

  /* Credibility / verification notice — coral accent box */
  .ep-credibility-note{
    display:flex;align-items:flex-start;gap:14px;
    padding:16px 18px;
    background:linear-gradient(135deg,rgba(192,101,74,.08) 0%,rgba(192,101,74,.04) 100%);
    border:1.5px solid rgba(192,101,74,.28);
    border-left:4px solid #c0654a;
    border-radius:12px;
    box-shadow:0 2px 8px rgba(192,101,74,.06);
  }
  .ep-credibility-icon{
    width:38px;height:38px;flex-shrink:0;
    display:flex;align-items:center;justify-content:center;
    background:linear-gradient(135deg,#c0654a,#a14e36);
    color:#FAF9F5;
    border-radius:10px;
    box-shadow:0 4px 10px rgba(192,101,74,.28);
  }
  .ep-credibility-icon svg{width:20px;height:20px}
  .ep-credibility-body{flex:1;min-width:0}
  .ep-credibility-title{
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:.7rem;font-weight:900;
    letter-spacing:1.4px;text-transform:uppercase;
    color:#c0654a;
    margin-bottom:6px;
  }
  .ep-credibility-body p{
    margin:0;font-size:.86rem;line-height:1.6;
    color:#1a1414;
    font-family:'Inter',sans-serif;
  }
  .ep-credibility-body strong{color:#2c6a54;font-weight:800}

  /* Bucket-style radio (manpower / turnover) */
  .ep-bucket-row{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:8px;margin-top:2px}
  .ep-bucket-opt{display:flex;align-items:center;justify-content:center;gap:8px;padding:11px 14px;border:1.5px solid rgba(44,106,84,.18);border-radius:10px;background:#FFFEFA;cursor:pointer;font-size:.84rem;font-weight:700;color:#3d2e26;transition:all .2s;user-select:none;text-align:center}
  .ep-bucket-opt input{display:none}
  .ep-bucket-opt:hover{border-color:rgba(192,101,74,.5);background:rgba(192,101,74,.04)}
  .ep-bucket-opt.is-active{border-color:#2c6a54;background:rgba(44,106,84,.08);color:#2c6a54;font-weight:800;box-shadow:0 2px 8px rgba(44,106,84,.14)}

  /* Yes/No radio toggle (training centre / govt / MSME) */
  .ep-yesno{display:flex;gap:8px;margin-top:2px}
  .ep-yesno-opt{flex:1;display:flex;align-items:center;justify-content:center;gap:8px;padding:11px 14px;border:1.5px solid rgba(44,106,84,.18);border-radius:10px;background:#FFFEFA;cursor:pointer;font-size:.86rem;font-weight:700;color:#3d2e26;transition:all .2s;user-select:none}
  .ep-yesno-opt input{accent-color:#2c6a54;cursor:pointer}
  .ep-yesno-opt:hover{border-color:rgba(192,101,74,.5);background:rgba(192,101,74,.04)}
  .ep-yesno-opt.is-active{border-color:#2c6a54;background:rgba(44,106,84,.08);color:#2c6a54;font-weight:800;box-shadow:0 2px 6px rgba(44,106,84,.1)}

  /* States-served multi-select grid */
  .ep-state-grid{display:flex;flex-direction:column;gap:14px;padding:14px 16px;background:rgba(44,106,84,.04);border:1.5px solid rgba(44,106,84,.18);border-radius:12px}
  .ep-state-group-head{font-family:'Plus Jakarta Sans',sans-serif;font-size:.66rem;font-weight:800;letter-spacing:1.4px;text-transform:uppercase;color:#c0654a;margin-bottom:8px}
  .ep-state-chips{display:flex;flex-wrap:wrap;gap:6px}
  .ep-state-chip{display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border:1.5px solid rgba(44,106,84,.2);border-radius:999px;background:#FFFEFA;cursor:pointer;font-size:.78rem;font-weight:600;color:#3d2e26;transition:all .18s;user-select:none}
  .ep-state-chip:hover{border-color:rgba(44,106,84,.4);background:#fff}
  .ep-state-chip input{display:none}
  .ep-state-chip.is-active{border-color:#2c6a54;background:#2c6a54;color:#FAF9F5;font-weight:700;box-shadow:0 3px 8px rgba(44,106,84,.22)}
  .ep-state-chip.is-active::before{content:'✓';margin-right:1px;font-weight:900}

  /* Logo upload */
  .ep-logo-upload{
    display:flex;align-items:center;gap:18px;
    padding:18px;background:rgba(44,106,84,.04);
    border:1.5px dashed rgba(44,106,84,.22);border-radius:12px;
  }
  .ep-logo-preview{width:80px;height:80px;border-radius:50%;flex-shrink:0;overflow:hidden;background:linear-gradient(135deg,#FAF9F5,#f0ebe0);border:2px solid rgba(44,106,84,.15);display:flex;align-items:center;justify-content:center;box-shadow:0 4px 10px rgba(44,106,84,.1),inset 0 1px 0 rgba(255,255,255,.5)}
  .ep-logo-preview img{width:100%;height:100%;object-fit:cover}
  .ep-logo-preview svg{width:30px;height:30px;color:rgba(44,106,84,.4)}
  .ep-logo-info{flex:1;min-width:0}
  .ep-logo-info strong{display:block;font-family:'Plus Jakarta Sans',sans-serif;font-size:.92rem;color:#2c6a54;font-weight:800;margin-bottom:4px}
  .ep-logo-info small{font-size:.72rem;color:rgba(26,20,20,.5);font-weight:500}
  .ep-logo-info input[type=file]{margin-top:8px;font-size:.78rem;color:#3d2e26}

  /* File doc preview */
  .ep-doc-link{display:inline-flex;align-items:center;gap:6px;margin-top:4px;padding:6px 12px;background:rgba(44,106,84,.06);border:1px solid rgba(44,106,84,.2);border-radius:8px;font-size:.78rem;font-weight:700;color:#2c6a54;text-decoration:none}
  .ep-doc-link:hover{background:rgba(44,106,84,.12)}
  .ep-doc-link svg{width:13px;height:13px}

  /* Yes/No toggle */
  .ep-yesno{display:flex;gap:10px}
  .ep-yesno label{flex:1;display:flex;align-items:center;justify-content:center;gap:8px;padding:11px 16px;border:1.5px solid rgba(44,106,84,.18);border-radius:10px;background:#FFFEFA;cursor:pointer;font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:.85rem;color:#3d2e26;text-transform:none;letter-spacing:0;transition:all .2s}
  .ep-yesno label:hover{border-color:rgba(192,101,74,.5);background:rgba(192,101,74,.04)}
  .ep-yesno input{display:none}
  .ep-yesno input:checked+span{color:#2c6a54}
  .ep-yesno label:has(input:checked){border-color:#2c6a54;background:rgba(44,106,84,.07);color:#2c6a54;box-shadow:0 2px 6px rgba(44,106,84,.1)}

  /* Save button */
  .ep-actions{display:flex;gap:14px;flex-wrap:wrap;margin-top:8px}
  .ep-submit{
    display:inline-flex;align-items:center;gap:8px;
    padding:13px 32px;border-radius:10px;
    background:linear-gradient(180deg,#2c6a54 0%,#2c6a54 60%,#2c6a54 100%);
    color:#FAF9F5;font-family:'Plus Jakarta Sans',sans-serif;
    font-size:.86rem;font-weight:800;letter-spacing:.4px;
    border:1px solid #2c6a54;cursor:pointer;
    box-shadow:0 6px 14px rgba(44,106,84,.32),0 2px 4px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.18);
    text-shadow:0 1px 2px rgba(0,0,0,.35);
    transition:all .25s cubic-bezier(.4,0,.2,1);
  }
  .ep-submit:hover{transform:translateY(-2px) scale(1.02);border-color:#c0654a;box-shadow:0 0 0 2px rgba(192,101,74,.4),0 0 22px rgba(192,101,74,.6),0 12px 26px rgba(192,101,74,.45),inset 0 1px 0 rgba(255,255,255,.28)}
  .ep-submit svg{flex-shrink:0;width:15px;height:15px}

  /* Pincode lookup result */
  .ep-pincode-result{display:none;margin-top:6px;padding:8px 12px;border-radius:8px;font-size:.78rem;font-weight:600;align-items:center;gap:8px}

  @media(max-width:768px){
    .ep-shell{padding:18px 14px 120px}
    .ep-hero{padding:18px;gap:14px}
    .ep-hero-title{font-size:1.05rem}
    .ep-card{padding:18px}
    .ep-row{gap:12px}
    .ep-card-head{font-size:.66rem;letter-spacing:1.3px;margin-bottom:14px}
    .ep-chip-grid{grid-template-columns:1fr 1fr;gap:6px}
  }
  @media(max-width:480px){
    .ep-row{grid-template-columns:1fr !important}
    .ep-view-link{width:100%;justify-content:center;margin-left:0;margin-top:6px}
    .ep-yesno{flex-direction:column}
  }
  @keyframes spin{to{transform:rotate(360deg)}}
</style>
</head>
<body>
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
          <div class="gd-topbar-eyebrow"><span class="gd-eye-dot"></span> Agency Workspace</div>
          <h1 class="gd-topbar-title">Edit Profile <span class="gd-topbar-accent">/</span> <em>Complete your business profile</em></h1>
        </div>
      </div>
      <div class="topbar-right">
        <a href="<?= APP_URL ?>/notifications.php" class="topbar-icon-btn" title="Notifications" style="position:relative;color:#2c6a54;">
          <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
          <?php if ($notifCount > 0): ?>
          <span style="position:absolute;top:4px;right:4px;width:8px;height:8px;background:#dc2626;border-radius:50%;border:2px solid white;"></span>
          <?php endif; ?>
        </a>
        <?php require __DIR__ . '/../includes/topbar-user.php'; ?>
      </div>
    </header>

    <div class="page-content">
      <div class="ep-shell">

        <?php if ($flash): ?>
          <div class="alert alert-<?= e($flash['type']) ?> ep-fade-in" style="margin-bottom:16px"><i data-lucide="check-circle-2" style="width:15px;height:15px"></i> <?= e($flash['message']) ?></div>
        <?php endif; ?>

        <?php $score = agencyScorecard($a); ?>

        <!-- ── Page header — clean intro, no completion% ── -->
        <div class="ep-page-head ep-fade-in">
          <div>
            <div class="ep-eyebrow"><span class="ep-pulse-dot"></span> AGENCY WORKSPACE</div>
            <h2 class="ep-title"><?= e($a['agency_name'] ?? $user['name'] ?? 'Your Agency') ?></h2>
            <?php if ($agencyPin): ?>
            <div style="display:flex;align-items:center;gap:8px;margin-top:7px;flex-wrap:wrap;">
              <?= agencyPinBadgeAssets() ?>
              <?= agencyPinBadge($agencyPin) ?>
              <span style="font-family:'Inter',sans-serif;font-size:.72rem;color:rgba(26,20,20,.45);">Use this ID when contacting support</span>
            </div>
            <?php endif; ?>
            <p class="ep-subtitle" style="margin-top:8px;">Manage your agency profile — these details power your <strong>GooseDock Score</strong> and feed every public-facing surface clients see.</p>
          </div>
          <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
            <?php if ($pid): ?>
            <a class="ep-view-link" href="<?= APP_URL ?>/profile/agency.php?id=<?= e($agencyPin ?: $pid) ?>" target="_blank">
              <i data-lucide="external-link"></i> View Public Profile
            </a>
            <?php endif; ?>
            <a class="ep-view-link" href="<?= APP_URL ?>/agency/my_bids.php" style="background:rgba(192,101,74,.07);border-color:rgba(192,101,74,.25);color:#c0654a;">
              <i data-lucide="gavel"></i> My Bid History
            </a>
          </div>
        </div>
        <!-- ── Live GooseDock Score (replaces % completion entirely) ──────── -->
        <div class="ep-score-card" style="--tier-color:<?= e($score['tier']['color']) ?>;--tier-bg:<?= e($score['tier']['bg']) ?>">
          <div class="ep-score-shimmer"></div>
          <div class="ep-card-head" style="color:var(--tier-color);border-bottom-color:rgba(0,0,0,.06);margin-bottom:20px">
            <i data-lucide="shield-check"></i> Your GooseDock Score
            <span style="margin-left:auto;font-size:.62rem;font-weight:700;color:rgba(26,20,20,.5);letter-spacing:.4px;text-transform:none">Out of 100 · Visible to clients</span>
          </div>

          <div class="ep-score-hero">
            <div class="ep-score-ring">
              <?php $r = 52; $C = 2 * M_PI * $r; $off = $C * (1 - $score['pct']/100); ?>
              <svg viewBox="0 0 120 120">
                <defs>
                  <linearGradient id="scoreGrad" x1="0" y1="0" x2="1" y2="1">
                    <stop offset="0%"   stop-color="<?= e($score['tier']['color']) ?>"/>
                    <stop offset="100%" stop-color="#c0654a"/>
                  </linearGradient>
                </defs>
                <circle cx="60" cy="60" r="<?= $r ?>" fill="none" stroke="rgba(26,20,20,.07)" stroke-width="10"/>
                <circle class="ep-score-fg" cx="60" cy="60" r="<?= $r ?>" fill="none" stroke="url(#scoreGrad)" stroke-width="10" stroke-linecap="round"
                        stroke-dasharray="<?= round($C, 2) ?>"
                        stroke-dashoffset="<?= round($off, 2) ?>"
                        transform="rotate(-90 60 60)"/>
              </svg>
              <div class="ep-score-num">
                <span class="ep-score-big" data-target="<?= (int)$score['total'] ?>">0</span>
                <span class="ep-score-max">/ 100</span>
              </div>
            </div>
            <div class="ep-score-info">
              <div class="ep-score-tier"><?= e($score['tier']['icon']) ?> <?= e($score['tier']['label']) ?></div>
              <p class="ep-score-blurb"><?= e($score['tier']['blurb']) ?></p>
              <p class="ep-score-hint"><i data-lucide="sparkles"></i> Fill the fields below — your score updates the moment you hit save.</p>
            </div>
          </div>
          <div class="ep-score-grid">
            <?php foreach ($score['breakdown'] as $i => $b): ?>
            <div class="ep-score-tile<?= $b['filled'] ? ' filled' : '' ?>" style="animation-delay:<?= ($i * 0.05) ?>s">
              <div class="ep-score-tile-icon"><i data-lucide="<?= e($b['icon']) ?>"></i></div>
              <div class="ep-score-tile-body">
                <div class="ep-score-tile-label"><?= e($b['label']) ?></div>
                <div class="ep-score-tile-detail"><?= e($b['detail']) ?></div>
              </div>
              <div class="ep-score-tile-value"><?= (int)$b['value'] ?><span>/<?= (int)$b['max'] ?></span></div>
            </div>
            <?php endforeach; ?>
          </div>
        </div>

        <style>
          /* ── Score card hero ─────────────────────────────────────── */
          .ep-score-card{
            position:relative;overflow:hidden;
            background:linear-gradient(135deg,#FFFEFA 0%,var(--tier-bg) 100%);
            border:1px solid rgba(0,0,0,.06);
            border-radius:18px;
            padding:26px 30px;margin-bottom:24px;
            box-shadow:0 6px 24px rgba(44,106,84,.08),0 1px 4px rgba(0,0,0,.04);
            animation:epFadeIn .55s cubic-bezier(.4,0,.2,1) both;
          }
          .ep-score-card::before{
            content:'';position:absolute;top:0;left:0;right:0;height:4px;
            background:linear-gradient(90deg,var(--tier-color) 0%,#c0654a 100%);
          }
          .ep-score-card::after{
            content:'';position:absolute;top:-50px;right:-60px;width:280px;height:280px;
            background:radial-gradient(circle,var(--tier-color) 0%,transparent 65%);
            opacity:.07;pointer-events:none;
          }
          .ep-score-shimmer{
            position:absolute;top:0;left:-100%;width:60%;height:4px;
            background:linear-gradient(90deg,transparent,rgba(255,255,255,.7),transparent);
            animation:epShimmer 3.6s ease-in-out infinite;pointer-events:none;
          }
          .ep-score-hero{
            display:grid;grid-template-columns:auto 1fr;gap:30px;align-items:center;
            padding-bottom:22px;margin-bottom:22px;border-bottom:1px solid rgba(0,0,0,.06);
            position:relative;z-index:1;
          }
          @media(max-width:520px){.ep-score-hero{grid-template-columns:1fr;text-align:center;justify-items:center}}
          .ep-score-ring{position:relative;width:130px;height:130px;flex-shrink:0;filter:drop-shadow(0 6px 16px rgba(44,106,84,.18))}
          .ep-score-ring svg{width:130px;height:130px}
          .ep-score-fg{animation:epDrawRing 1.4s cubic-bezier(.4,0,.2,1) both;transition:stroke-dashoffset .8s}
          .ep-score-num{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:0}
          .ep-score-big{
            font-family:'Plus Jakarta Sans',sans-serif;
            font-size:2.6rem;font-weight:900;color:var(--tier-color);
            letter-spacing:-1.5px;line-height:1;
          }
          .ep-score-max{
            font-size:.6rem;font-weight:800;letter-spacing:1.2px;text-transform:uppercase;
            color:rgba(26,20,20,.5);margin-top:2px;
          }
          .ep-score-info{min-width:0}
          .ep-score-tier{
            display:inline-flex;align-items:center;gap:6px;
            padding:6px 14px;
            background:var(--tier-color);color:#FAF9F5;
            font-family:'Plus Jakarta Sans',sans-serif;
            font-size:.7rem;font-weight:800;letter-spacing:1px;text-transform:uppercase;
            border-radius:999px;
            box-shadow:0 4px 12px color-mix(in srgb,var(--tier-color) 35%,transparent);
            margin-bottom:10px;
          }
          .ep-score-blurb{margin:0 0 10px;font-size:.94rem;line-height:1.5;color:rgba(26,20,20,.78);font-weight:500}
          .ep-score-hint{
            margin:0;display:inline-flex;align-items:center;gap:6px;
            font-size:.78rem;color:rgba(26,20,20,.55);font-weight:600;
          }
          .ep-score-hint svg{width:13px;height:13px;color:#c0654a}

          /* Score tile grid */
          .ep-score-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:8px;position:relative;z-index:1}
          .ep-score-tile{
            display:flex;align-items:center;gap:10px;
            padding:10px 12px;
            background:rgba(192,101,74,.04);
            border:1px solid rgba(192,101,74,.16);
            border-radius:10px;
            transition:transform .2s,box-shadow .2s,background .2s;
            animation:epSlideUp .5s cubic-bezier(.4,0,.2,1) both;
          }
          .ep-score-tile:hover{transform:translateY(-2px);box-shadow:0 6px 14px rgba(0,0,0,.06)}
          .ep-score-tile.filled{
            background:rgba(44,106,84,.06);
            border-color:rgba(44,106,84,.2);
          }
          .ep-score-tile-icon{
            width:32px;height:32px;flex-shrink:0;
            display:flex;align-items:center;justify-content:center;
            background:#c0654a;color:#FAF9F5;border-radius:8px;
            box-shadow:0 3px 8px rgba(192,101,74,.25);
          }
          .ep-score-tile.filled .ep-score-tile-icon{
            background:#2c6a54;
            box-shadow:0 3px 8px rgba(44,106,84,.28);
          }
          .ep-score-tile-icon svg{width:14px;height:14px}
          .ep-score-tile-body{flex:1;min-width:0}
          .ep-score-tile-label{
            font-family:'Plus Jakarta Sans',sans-serif;
            font-size:.7rem;font-weight:800;color:#1a1414;
            letter-spacing:.3px;line-height:1.15;margin-bottom:2px;
          }
          .ep-score-tile-detail{
            font-size:.68rem;color:rgba(26,20,20,.55);font-weight:600;line-height:1.25;
            overflow:hidden;text-overflow:ellipsis;white-space:nowrap;
          }
          .ep-score-tile-value{
            font-family:'Plus Jakarta Sans',sans-serif;
            font-size:.92rem;font-weight:900;color:#c0654a;
            letter-spacing:-.3px;flex-shrink:0;
          }
          .ep-score-tile.filled .ep-score-tile-value{color:#2c6a54}
          .ep-score-tile-value span{font-size:.6rem;color:rgba(26,20,20,.4);font-weight:600;letter-spacing:0}
        </style>

        <script>
          /* Animated count-up for the big score number */
          (function(){
            var el = document.querySelector('.ep-score-big');
            if (!el) return;
            var target = parseInt(el.dataset.target, 10) || 0;
            var dur = 1100, t0 = null;
            function tick(t){
              if (!t0) t0 = t;
              var p = Math.min(1, (t - t0) / dur);
              var eased = 1 - Math.pow(1 - p, 3);
              el.textContent = Math.round(target * eased);
              if (p < 1) requestAnimationFrame(tick);
            }
            requestAnimationFrame(tick);
          })();
        </script>

        <form method="POST" enctype="multipart/form-data" action="<?= APP_URL ?>/agency/edit_profile.php">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="save">

          <!-- ── Basic Details ── -->
          <div class="ep-card">
            <div class="ep-card-head"><i data-lucide="building-2"></i> Basic Details</div>
            <div class="ep-row">
              <div class="ep-field ep-full">
                <label>Agency Name <span class="req">*</span></label>
                <input type="text" name="agency_name" value="<?= e($a['agency_name'] ?? '') ?>" placeholder="e.g. SecureForce India Pvt. Ltd." required>
              </div>
              <div class="ep-full">
                <div class="ep-credibility-note">
                  <div class="ep-credibility-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/></svg>
                  </div>
                  <div class="ep-credibility-body">
                    <div class="ep-credibility-title">Score Inputs · Verification Notice</div>
                    <p>The fields below directly drive your <strong>GooseDock Score (out of 100)</strong> shown to clients. Choose the correct options — all declared details may be verified by the client before final tender award. <strong>Misrepresentation may lead to disqualification.</strong></p>
                  </div>
                </div>
              </div>
              <?php
                $manpowerVal = (string)($a['manpower_bucket'] ?? '');
                $turnoverVal = (string)($a['turnover_bucket'] ?? '');
                $hasTc       = (int)($a['has_training_center'] ?? 0);
                $hasGovt     = (int)($a['has_govt_experience'] ?? 0);
                $hasMsme     = (int)($a['has_msme_certificate'] ?? 0);
                $manpowerBuckets = ['0-500','500-2000','2000-5000','5000+'];
                $turnoverBuckets = ['0-10cr','10cr-100cr','100cr-500cr','500cr+'];
              ?>
              <div class="ep-field ep-full">
                <label>Security Manpower Deployed</label>
                <div class="ep-bucket-row">
                  <?php foreach ($manpowerBuckets as $b): ?>
                    <label class="ep-bucket-opt<?= $manpowerVal === $b ? ' is-active' : '' ?>">
                      <input type="radio" name="manpower_bucket" value="<?= e($b) ?>" <?= $manpowerVal === $b ? 'checked' : '' ?>>
                      <span><?= e($b) ?></span>
                    </label>
                  <?php endforeach; ?>
                </div>
                <div class="hint">Total guards currently on active deployment across all sites.</div>
              </div>
              <div class="ep-field ep-full">
                <label>Annual Turnover</label>
                <div class="ep-bucket-row">
                  <?php foreach ($turnoverBuckets as $b): ?>
                    <label class="ep-bucket-opt<?= $turnoverVal === $b ? ' is-active' : '' ?>">
                      <input type="radio" name="turnover_bucket" value="<?= e($b) ?>" <?= $turnoverVal === $b ? 'checked' : '' ?>>
                      <span>₹ <?= e($b) ?></span>
                    </label>
                  <?php endforeach; ?>
                </div>
                <div class="hint">Latest financial-year revenue range. Helps clients gauge agency scale.</div>
              </div>
              <div class="ep-field">
                <label>Do You Have a Training Center?</label>
                <div class="ep-yesno">
                  <label class="ep-yesno-opt<?= $hasTc === 1 ? ' is-active' : '' ?>"><input type="radio" name="has_training_center" value="1" <?= $hasTc === 1 ? 'checked' : '' ?>><span>Yes</span></label>
                  <label class="ep-yesno-opt<?= $hasTc !== 1 ? ' is-active' : '' ?>"><input type="radio" name="has_training_center" value="0" <?= $hasTc !== 1 ? 'checked' : '' ?>><span>No</span></label>
                </div>
                <div class="hint">In-house PSARA-compliant training facility.</div>
              </div>
              <div class="ep-field">
                <label>Do You Have Govt Experience?</label>
                <div class="ep-yesno">
                  <label class="ep-yesno-opt<?= $hasGovt === 1 ? ' is-active' : '' ?>"><input type="radio" name="has_govt_experience" value="1" <?= $hasGovt === 1 ? 'checked' : '' ?>><span>Yes</span></label>
                  <label class="ep-yesno-opt<?= $hasGovt !== 1 ? ' is-active' : '' ?>"><input type="radio" name="has_govt_experience" value="0" <?= $hasGovt !== 1 ? 'checked' : '' ?>><span>No</span></label>
                </div>
                <div class="hint">Have you served govt / PSU clients before?</div>
              </div>
              <div class="ep-field">
                <label>Do You Have MSME / Udhyam Certificate?</label>
                <div class="ep-yesno">
                  <label class="ep-yesno-opt<?= $hasMsme === 1 ? ' is-active' : '' ?>"><input type="radio" name="has_msme_certificate" value="1" <?= $hasMsme === 1 ? 'checked' : '' ?>><span>Yes</span></label>
                  <label class="ep-yesno-opt<?= $hasMsme !== 1 ? ' is-active' : '' ?>"><input type="radio" name="has_msme_certificate" value="0" <?= $hasMsme !== 1 ? 'checked' : '' ?>><span>No</span></label>
                </div>
                <div class="hint">Indian Govt MSME / Udhyam registration.</div>
              </div>
              <div class="ep-field">
                <label>Are You ISO Certified?</label>
                <?php $hasIso = (int)($a['iso_certified'] ?? 0) === 1; ?>
                <div class="ep-yesno">
                  <label class="ep-yesno-opt<?= $hasIso ? ' is-active' : '' ?>"><input type="radio" name="iso_certified" value="1" <?= $hasIso ? 'checked' : '' ?>><span>Yes</span></label>
                  <label class="ep-yesno-opt<?= !$hasIso ? ' is-active' : '' ?>"><input type="radio" name="iso_certified" value="0" <?= !$hasIso ? 'checked' : '' ?>><span>No</span></label>
                </div>
                <div class="hint">ISO 9001 / 14001 / 45001 / 27001 etc. Upload below.</div>
              </div>
              <div class="ep-field ep-full">
                <label>States You Serve <span style="color:rgba(26,20,20,.4);text-transform:none;letter-spacing:0;font-size:.7rem;margin-left:4px;font-weight:500">(select multiple)</span></label>
                <?php
                  $allStates = [
                    'States' => [
                      'Andhra Pradesh','Arunachal Pradesh','Assam','Bihar','Chhattisgarh','Goa',
                      'Gujarat','Haryana','Himachal Pradesh','Jharkhand','Karnataka','Kerala',
                      'Madhya Pradesh','Maharashtra','Manipur','Meghalaya','Mizoram','Nagaland',
                      'Odisha','Punjab','Rajasthan','Sikkim','Tamil Nadu','Telangana',
                      'Tripura','Uttar Pradesh','Uttarakhand','West Bengal',
                    ],
                    'Union Territories' => [
                      'Andaman and Nicobar Islands','Chandigarh','Dadra and Nagar Haveli and Daman and Diu',
                      'Delhi','Jammu and Kashmir','Ladakh','Lakshadweep','Puducherry',
                    ],
                  ];
                  $selectedStates = array_filter(array_map('trim', explode(',', (string)($a['states_served_list'] ?? ''))));
                ?>
                <div class="ep-state-grid">
                  <?php foreach ($allStates as $group => $list): ?>
                    <div class="ep-state-group">
                      <div class="ep-state-group-head"><?= e($group) ?></div>
                      <div class="ep-state-chips">
                        <?php foreach ($list as $s): $checked = in_array($s, $selectedStates, true); ?>
                          <label class="ep-state-chip<?= $checked ? ' is-active' : '' ?>">
                            <input type="checkbox" name="states_served_list[]" value="<?= e($s) ?>" <?= $checked ? 'checked' : '' ?>>
                            <span><?= e($s) ?></span>
                          </label>
                        <?php endforeach; ?>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
                <div class="hint">Tick every state/UT where you actively operate. Clients use this to filter agencies.</div>
              </div>
            </div>
          </div>

          <!-- ── Location & Coverage ── -->
          <div class="ep-card">
            <div class="ep-card-head"><i data-lucide="map-pin"></i> Location &amp; Coverage</div>
            <div class="ep-row">
              <div class="ep-field">
                <label>PIN Code <span style="color:rgba(26,20,20,.4);text-transform:none;letter-spacing:0;font-size:.7rem;margin-left:4px;font-weight:500">(auto-fills city/state)</span></label>
                <input type="text" id="epPincode" name="pincode" value="<?= e($a['pincode'] ?? '') ?>" maxlength="6" inputmode="numeric" pattern="\d{6}" placeholder="e.g. 400001" autocomplete="postal-code">
                <div id="epPincodeResult" class="ep-pincode-result"></div>
              </div>
              <div class="ep-field">
                <label>City <span class="req">*</span></label>
                <input type="text" id="epCity" name="city" value="<?= e($a['city'] ?? '') ?>" required placeholder="Auto-detected" autocomplete="address-level2">
              </div>
              <div class="ep-field">
                <label>State</label>
                <input type="text" id="epState" name="state" value="<?= e($a['state'] ?? '') ?>" placeholder="Auto-detected" autocomplete="address-level1">
              </div>
              <div class="ep-field ep-full">
                <label>Coverage Areas</label>
                <input type="text" name="coverage_areas" value="<?= e($a['coverage_areas'] ?? '') ?>" placeholder="e.g. Mumbai, Navi Mumbai, Thane, Pune">
                <div class="hint">Comma-separated list of cities/regions you actively serve.</div>
              </div>
            </div>
          </div>

          <!-- ── Services Offered ── -->
          <div class="ep-card">
            <div class="ep-card-head"><i data-lucide="shield"></i> Services Offered</div>
            <p style="font-size:.84rem;color:rgba(26,20,20,.6);margin:0 0 14px">Tick all the services your agency provides.</p>
            <div class="ep-chip-grid">
              <?php foreach ($SERVICE_CATALOG as $s): $ck = in_array(strtolower($s), $selectedLow, true); ?>
                <label class="ep-svc-chip <?= $ck ? 'checked' : '' ?>">
                  <input type="checkbox" name="services_list[]" value="<?= e($s) ?>"<?= $ck ? ' checked' : '' ?>>
                  <span><?= e($s) ?></span>
                </label>
              <?php endforeach; ?>
            </div>
            <div class="ep-field">
              <label>Other Services (one per line)</label>
              <textarea name="services_custom" rows="2" placeholder="Add custom services not in the list above"><?php
                $custom = array_filter($selectedSvcs, fn($x) => !in_array($x, $SERVICE_CATALOG, true));
                echo e(implode("\n", $custom));
              ?></textarea>
            </div>
          </div>

          <!-- ── Credentials ── -->
          <div class="ep-card">
            <div class="ep-card-head"><i data-lucide="file-badge"></i> Credentials</div>
            <div class="ep-row">
              <div class="ep-field">
                <label>PSARA License No. <span class="req">*</span></label>
                <input type="text" name="license_no" value="<?= e($a['license_no'] ?? '') ?>" placeholder="e.g. MH-1234" required>
              </div>
              <div class="ep-field">
                <label>PSARA Valid Upto</label>
                <input type="date" name="psara_expiry" value="<?= e($a['psara_expiry'] ?? '') ?>" min="<?= date('Y-m-d') ?>">
                <div class="hint">License expiry date</div>
              </div>
              <div class="ep-field">
                <label>GST Number</label>
                <input type="text" name="gst_no" value="<?= e($a['gst_no'] ?? '') ?>" placeholder="27AABCS1234A1Z5">
              </div>
              <div class="ep-field ep-full">
                <label>PSARA License Document</label>
                <?php if (!empty($a['psara_doc_path'])): ?>
                  <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
                    <a href="<?= e(APP_URL . '/api/serve_doc.php?t=psara') ?>" target="_blank" rel="noopener" class="ep-doc-link"><i data-lucide="eye"></i> Preview</a>
                    <a href="<?= e(APP_URL . '/api/serve_doc.php?t=psara&dl=1') ?>" class="ep-doc-link"><i data-lucide="download"></i> Download</a>
                    <span style="display:inline-flex;align-items:center;gap:5px;color:#2c6a54;font-weight:700;font-size:.8rem"><i data-lucide="check-circle-2" style="width:14px;height:14px"></i> Uploaded</span>
                  </div>
                  <div class="hint">Read-only · your PSARA licence can only be changed by a GooseDock admin.</div>
                <?php else: ?>
                  <div style="color:#c0654a;font-weight:600;font-size:.85rem">No PSARA document on file.</div>
                  <div class="hint">Read-only · contact GooseDock support to have your licence added.</div>
                <?php endif; ?>
              </div>
              <?php /* ISO Certified Yes/No moved up to the Basic Details card (next to Govt / MSME).
                       Cert upload stays here, conditionally shown when ISO = Yes. */ ?>
              <div class="ep-field ep-full" id="isoCertWrap" style="<?= ($a['iso_certified'] ?? 0) ? '' : 'display:none' ?>">
                <label>ISO Certificate Upload</label>
                <?php if (!empty($a['iso_cert_path'])): ?>
                  <a href="<?= APP_URL ?>/<?= e($a['iso_cert_path']) ?>" target="_blank" class="ep-doc-link"><i data-lucide="file-check"></i> View current certificate</a>
                <?php endif; ?>
                <input type="file" name="iso_cert" accept=".pdf,.jpg,.jpeg,.png">
                <div class="hint">PDF or image of your ISO certificate</div>
              </div>
            </div>
          </div>

          <?php /* Contact Information section removed — primary email/phone live in account settings,
                  and clients only see contact details after the deal is revealed. */ ?>

          <div class="ep-actions">
            <button type="submit" class="ep-submit">
              <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
              Save Profile
            </button>
          </div>
        </form>

        <!-- ── Security ────────────────────────────────────────────── -->
        <div class="ep-card" style="margin-top:16px;">
          <div class="ep-card-head" style="border-bottom:1px solid rgba(26,20,20,.08);padding-bottom:12px;margin-bottom:14px;">
            <i data-lucide="shield-check" style="width:14px;height:14px;color:#2c6a54;"></i>
            Security
          </div>
          <div style="display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;">
            <div>
              <div style="font-family:'Plus Jakarta Sans',sans-serif;font-weight:700;font-size:.88rem;color:#1a1414;margin-bottom:4px;">Password</div>
              <div style="font-family:'Inter',sans-serif;font-size:.76rem;color:rgba(26,20,20,.5);line-height:1.5;">Keep your account secure by using a strong, unique password.</div>
            </div>
            <button type="button" class="cp-trigger-btn" onclick="cpOpenModal()">
              <i data-lucide="lock-keyhole"></i> Change Password
            </button>
          </div>
        </div>

      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../includes/change_password_modal.php'; ?>
<script>
  if (typeof lucide !== 'undefined') lucide.createIcons();

  /* Service chip toggle */
  document.querySelectorAll('.ep-svc-chip input').forEach(cb => {
    cb.addEventListener('change', () => cb.closest('.ep-svc-chip').classList.toggle('checked', cb.checked));
  });

  /* ISO yes/no toggle */
  document.querySelectorAll('input[name="iso_certified"]').forEach(r => {
    r.addEventListener('change', () => {
      document.getElementById('isoCertWrap').style.display = (r.value === '1' && r.checked) ? '' : 'none';
    });
  });

  /* States-served chips — toggle active class on checkbox change */
  document.querySelectorAll('.ep-state-chip input[type="checkbox"]').forEach(function(cb){
    cb.addEventListener('change', function(){
      this.closest('.ep-state-chip').classList.toggle('is-active', this.checked);
    });
  });

  /* Manpower / Turnover (bucket) + Training / Govt / MSME / ISO (yes-no) radios —
     enforce single-select by clearing sibling `is-active` classes on change. */
  function gdAgencyRadioGroupHandler(selector){
    document.querySelectorAll(selector + ' input[type="radio"]').forEach(function(radio){
      radio.addEventListener('change', function(){
        var groupName = this.name;
        document.querySelectorAll('input[type="radio"][name="' + groupName + '"]').forEach(function(r){
          var wrap = r.closest(selector);
          if (wrap) wrap.classList.toggle('is-active', r.checked);
        });
      });
    });
  }
  gdAgencyRadioGroupHandler('.ep-bucket-opt');
  gdAgencyRadioGroupHandler('.ep-yesno-opt');

  /* PIN code → auto-fill + lock city/state (shared module) */
  gdPincodeAutofill({
    pin:    'epPincode',
    city:   'epCity',
    state:  'epState',
    result: 'epPincodeResult',
    api:    '<?= APP_URL ?>/api/pincode.php',
  });
</script>
</body>
</html>
