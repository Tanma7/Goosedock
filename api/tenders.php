<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/mailer.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { redirect('index.php'); }
verifyCsrf();
requireLogin();

$action = trim($_POST['action'] ?? '');

match ($action) {
    'post_tender'        => handlePostTender(),
    'post_tender_direct' => handlePostTenderDirect(),
    'cancel_tender'      => handleCancelTender(),
    default              => redirect('client/dashboard.php'),
};

function handlePostTenderDirect(): never
{
    requireRole('client');
    $uid    = currentUserId();
    $isPrem = isPremium();

    if (!checkTenderLimit($uid)) {
        setFlash('danger', 'Monthly tender limit reached. Upgrade to Premium.');
        redirect('client/post_tender.php');
    }

    $payload = json_decode($_POST['payload'] ?? '{}', true) ?: [];
    // end_date is REQUIRED for temporary tenders, OPTIONAL for permanent (open-ended → monthly recurring).
    $isTemporary = (($payload['tender_type'] ?? '') === 'temporary');
    $req = ['security_type','tender_type','food_accommodation','city','state','pincode','start_date','deadline'];
    if ($isTemporary) $req[] = 'end_date';
    foreach ($req as $k) {
        if (empty($payload[$k])) {
            setFlash('danger', 'Missing field: ' . $k);
            redirect('client/post_tender.php');
        }
    }
    // Validate deadline is at least 3 days away
    if (!empty($payload['deadline']) && $payload['deadline'] < date('Y-m-d', strtotime('+3 days'))) {
        setFlash('danger', 'Bid deadline must be at least 3 days from today.');
        redirect('client/post_tender.php');
    }
    // For permanent open-ended tenders, normalize end_date to NULL so the INSERT/UPDATE doesn't trip on missing key
    if (!$isTemporary && empty($payload['end_date'])) {
        $payload['end_date'] = null;
    }
    $schedRows = $payload['schedule_rows'] ?? [];
    if (!is_array($schedRows) || !count($schedRows)) {
        setFlash('danger', 'Please add at least one schedule row.');
        redirect('client/post_tender.php');
    }

    $ng = (int)($payload['num_guards'] ?? 0);
    $pg = (float)($payload['price_per_guard'] ?? 0);
    $mo = (int)($payload['duration_months'] ?? 1);
    $dd = (int)($payload['duration_days'] ?? 0);
    $isTemp = (strtolower($payload['tender_type'] ?? 'permanent') === 'temporary');
    $units  = $isTemp ? max(1, $dd) : max(1, $mo);
    $unitLbl= $isTemp ? 'days' : 'months';
    $addGst = ($payload['add_gst'] ?? 'no') === 'yes';
    $base   = (float)($payload['schedule_total'] ?? ($pg * $ng * $units));
    $total  = $addGst ? $base * 1.18 : $base;

    $isHighTicket = $total >= HIGH_TICKET_THRESHOLD ? 1 : 0;

    $ttype = ucfirst($payload['tender_type'] ?? 'permanent');
    $tLowerA = strtolower($payload['tender_type'] ?? 'permanent');
    $ttypeStructLabel = $tLowerA === 'temporary'
        ? 'Temporary (Daywise) Payment Structure'
        : 'Permanent Basis (Monthwise) Payment Structure';
    $autoTitle = $ttype . ' · ' . $payload['security_type'] . ' — ' . $payload['city'];

    $foodLbl = [
        'no'=>'Food/Stay: Not Included',
        'food'=>'Food Provided',
        'accommodation'=>'Accommodation Provided',
        'both'=>'Food + Accommodation Provided'
    ][$payload['food_accommodation'] ?? 'no'] ?? 'Food/Stay: Not Included';
    $gstLbl  = $addGst ? 'GST (18%) Included in Quote' : 'GST Excluded (agencies add separately)';
    $unitShort = $isTemp ? 'day' : 'month';
    $schedLines = [];
    foreach ($schedRows as $idx => $r) {
        $rs = $r['start'] ?? ''; $re = $r['end'] ?? '';
        $rg = (int)($r['num_guards'] ?? 0);
        $rp = (float)($r['price'] ?? 0);
        $rd = (int)($r['duty_hours'] ?? 8);
        // Per-row shift timing
        $rStart = $r['shift_start'] ?? '09:00';
        if ($rd === 24) {
            $rTiming = 'round the clock';
        } else {
            $rEndTs  = strtotime($rStart) + $rd * 3600;
            $rTiming = date('h:i A', strtotime($rStart)) . '-' . date('h:i A', $rEndTs);
        }
        // Start always required. End required only for Temporary; Permanent → 1 month if blank.
        if (!$rs || $rg < 1 || $rp < 1) continue;
        if ($isTemp && !$re) continue;
        $isOpenEnded = !$isTemp && !$re;
        if ($isOpenEnded) {
            $rU      = 1;                          // monthly recurring
            $endLbl  = 'Open-ended · monthly';
        } else {
            $rDays   = max(1, (int)ceil((strtotime($re) - strtotime($rs)) / 86400) + 1);
            $rMo     = max(1, (int)ceil($rDays / 30));
            $rU      = $isTemp ? $rDays : $rMo;
            $endLbl  = $rs . ' to ' . $re;
        }
        $rT    = $rg * $rp * $rU;
        $shiftLbl = $rd === 24 ? '24h shift' : "{$rd}h shift, {$rTiming}";
        $schedLines[] = ' · Row ' . ($idx+1) . ": {$rg} guards × ₹" . number_format($rp) . "/{$unitShort} × {$rU} {$unitLbl} ({$shiftLbl}) [{$endLbl}] = ₹" . number_format($rT) . ($isOpenEnded ? ' /mo' : '');
    }
    $metaNote = "[{$ttypeStructLabel}] · {$foodLbl} · {$gstLbl}\n"
              . 'Schedule (' . count($schedLines) . ' rows, ' . $ng . ' total guards):' . "\n"
              . implode("\n", $schedLines)
              . "\nTotal: ₹" . number_format($total);

    /* Validate payment_terms — must be one of the allowed values */
    $allowedPT = ['immediate','net_7','net_15','net_30','monthly','on_completion'];
    $paymentTerms = in_array($payload['payment_terms'] ?? '', $allowedPT, true)
        ? $payload['payment_terms']
        : 'net_30';

    $shiftType = in_array($payload['shift_type'] ?? '', ['day','night'], true) ? $payload['shift_type'] : 'day';

    $db = getDB();
    $stmt = $db->prepare(
        "INSERT INTO tenders (client_id, title, security_type, tender_type, location, city, state, pincode, site_address,
         num_guards, shift_type, duty_type, duty_start_time, duty_end_time, special_req,
         value_min, value_max, start_date, duration_months,
         deadline, payment_terms, is_high_ticket, status, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', NOW())"
    );
    $stmt->execute([
        $uid, $autoTitle, $payload['security_type'],
        strtolower($payload['tender_type'] ?? 'permanent'),
        $payload['location'] ?? $payload['city'], $payload['city'], $payload['state'], $payload['pincode'], null,
        $ng, $shiftType,
        $payload['duty_type'], $payload['duty_start_time'], $payload['duty_end_time'],
        $metaNote,
        $total, $total,
        $payload['start_date'], $mo,
        $payload['deadline'], $paymentTerms, $isHighTicket,
    ]);

    $tenderId = (int)$db->lastInsertId();
    require_once __DIR__ . '/../config/public_ids.php';
    ensurePublicId('tenders', $tenderId);

    /* Decrement overage credit if client was beyond free quota */
    try {
        $_postedBefore = $db->prepare("SELECT COUNT(*) FROM tenders WHERE client_id = ? AND id != ? AND MONTH(created_at)=MONTH(NOW()) AND YEAR(created_at)=YEAR(NOW())");
        $_postedBefore->execute([$uid, $tenderId]);
        if ((int)$_postedBefore->fetchColumn() >= CLIENT_FREE_TENDERS) {
            $db->prepare("UPDATE users SET tender_credits = GREATEST(0, tender_credits - 1) WHERE id = ?")->execute([$uid]);
        }
    } catch (Throwable $e) {}

    // Notify admin (best-effort)
    try {
        $adminStmt = $db->prepare("SELECT email FROM users WHERE role='admin' LIMIT 1");
        $adminStmt->execute();
        $adminEmail = $adminStmt->fetchColumn();
        if ($adminEmail && function_exists('sendMail')) {
            $titleEsc = htmlspecialchars($autoTitle, ENT_QUOTES, 'UTF-8');
            sendMail($adminEmail, 'New Tender Pending Approval — GooseDock',
                "<p>A new tender has been submitted.</p><p><strong>{$titleEsc}</strong><br>Quote: ₹" . number_format($total) . "</p>");
        }
    } catch (Throwable $e) {}

    setFlash('success', 'Tender submitted! It will be live after admin approval.');
    redirect('client/my_tenders.php');
}

function handlePostTender(): never
{
    requireRole('client');
    $uid    = currentUserId();
    $isPrem = isPremium();

    if (!checkTenderLimit($uid)) {
        setFlash('danger', 'Monthly tender limit reached. Upgrade to Premium.');
        redirect('client/post_tender.php?step=1');
    }

    $s1 = $_SESSION['tender_draft']['step1'] ?? [];
    $s2 = $_SESSION['tender_draft']['step2'] ?? [];

    if (empty($s1) || empty($s2)) {
        setFlash('danger', 'Session expired. Please fill the form again.');
        redirect('client/post_tender.php?step=1');
    }

    // Auto-generate title (no user input needed) + tag tender type
    $ttype = ucfirst($s1['tender_type'] ?? 'permanent');
    $tLowerB = strtolower($s1['tender_type'] ?? 'permanent');
    $ttypeStructLabel = $tLowerB === 'temporary'
        ? 'Temporary (Daywise) Payment Structure'
        : 'Permanent Basis (Monthwise) Payment Structure';
    $autoTitle = $ttype . ' · ' . ($s1['security_type'] ?? 'Security') . ' — ' . ($s1['city'] ?? '');

    // Build metadata summary for special_req (stores new fields that don't have DB columns)
    $foodLbl = ['no'=>'Food/Stay: Not Included','food'=>'Food Provided','both'=>'Food + Accommodation Provided'][$s1['food_accommodation'] ?? 'no'] ?? 'Food/Stay: Not Included';
    $gstLbl  = ($s2['add_gst'] ?? 'no') === 'yes' ? 'GST (18%) Included in Quote' : 'GST Excluded (agencies add separately)';
    $metaNote = "[{$ttypeStructLabel}] · {$foodLbl} · {$gstLbl}\n"
              . 'Price: ₹' . number_format((float)($s2['price_per_guard'] ?? 0)) . '/guard × '
              . (int)($s2['num_guards'] ?? 0) . ' guards × ' . (int)($s1['duration_months'] ?? 0) . ' months';

    // Validate required fields
    $errors = [];
    if (empty($s1['security_type']))    $errors[] = 'Security type is required.';
    if (empty($s1['city']))             $errors[] = 'City is required.';
    if (empty($s1['pincode']))          $errors[] = 'Pincode is required.';
    if (empty($s1['start_date']))       $errors[] = 'Start date is required.';
    if ($s1['start_date'] < date('Y-m-d', strtotime('+15 days'))) $errors[] = 'Service start date must be at least 15 days from today.';
    // End date is required ONLY for Temporary tenders. Permanent → optional (open-ended monthly recurring).
    if ($tLowerB === 'temporary' && empty($s1['end_date'])) $errors[] = 'End date is required for temporary tenders.';
    if (empty($s1['duration_months']) && $tLowerB === 'temporary') $errors[] = 'Please set a valid date range.';
    if (empty($s2['price_per_guard']) || (float)$s2['price_per_guard'] <= 0) $errors[] = 'Price per guard is required.';
    if (empty($s2['num_guards']) || (int)$s2['num_guards'] <= 0) $errors[] = 'Number of guards is required.';
    if (empty($s2['deadline']))         $errors[] = 'Deadline is required.';
    if (!empty($s2['deadline']) && $s2['deadline'] < date('Y-m-d', strtotime('+3 days'))) {
        $errors[] = 'Bid deadline must be at least 3 days from today.';
    }
    if (empty($s2['duty_type']))        $errors[] = 'Duty type is required.';
    if (empty($s2['duty_start_time']))  $errors[] = 'Duty start time is required.';
    if (empty($s2['duty_end_time']))    $errors[] = 'Duty end time is required.';
    if ($s2['value_min'] <= 0)          $errors[] = 'Budget minimum is required.';
    if ($s2['value_max'] <= 0)          $errors[] = 'Budget maximum is required.';
    if ($s2['value_max'] < $s2['value_min']) $errors[] = 'Budget maximum must be greater than minimum.';

    if ($errors) {
        setFlash('danger', implode(' ', $errors));
        redirect('client/post_tender.php?step=1');
    }

    $isHighTicket = $s2['value_max'] >= HIGH_TICKET_THRESHOLD ? 1 : 0;

    // Document upload
    $docPath = null;
    if (!empty($_FILES['document']['name'] ?? '')) {
        // not needed here as file was uploaded in step 2 form
    }

    $db = getDB();
    $stmt = $db->prepare(
        "INSERT INTO tenders (client_id, title, security_type, location, city, state, pincode, site_address,
         num_guards, shift_type, duty_type, duty_start_time, duty_end_time, special_req,
         value_min, value_max, start_date, duration_months,
         deadline, is_high_ticket, status, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'day', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', NOW())"
    );
    $stmt->execute([
        $uid,
        $autoTitle,            $s1['security_type'],
        $s1['location'],       $s1['city'],
        $s1['state'],          $s1['pincode'], null,  // site_address removed from form
        $s2['num_guards'],
        $s2['duty_type'],      $s2['duty_start_time'] ?: null,
        $s2['duty_end_time'] ?: null,
        $metaNote,             // special_req repurposed to store tender-type + food/stay + GST meta
        $s2['value_min'],      $s2['value_max'],
        $s1['start_date'],     $s1['duration_months'],
        $s2['deadline'],       $isHighTicket,
    ]);

    $tenderId = (int)$db->lastInsertId();
    require_once __DIR__ . '/../config/public_ids.php';
    ensurePublicId('tenders', $tenderId);

    // Clear draft
    unset($_SESSION['tender_draft']);

    // Notify admin
    $adminStmt = $db->prepare("SELECT name, email FROM users WHERE role='admin' LIMIT 1");
    $adminStmt->execute();
    $admin = $adminStmt->fetch();
    $titleEsc = htmlspecialchars($autoTitle, ENT_QUOTES, 'UTF-8');
    $cityEsc  = htmlspecialchars($s1['city'], ENT_QUOTES, 'UTF-8');
    if ($admin) {
        sendMail($admin['email'], 'New Tender Pending Approval — GooseDock',
            "<p>A new tender has been submitted and requires your approval.</p>
             <p><strong>Title:</strong> {$titleEsc}<br>
                <strong>City:</strong> {$cityEsc}<br>
                <strong>Budget:</strong> " . formatBudgetRange($s2['value_min'], $s2['value_max']) . "</p>
             <p><a href='" . APP_URL . "/admin/approve_tenders.php?id={$tenderId}' class='btn'>Review Tender</a></p>"
        );
    }

    // Notify client
    $clientStmt = $db->prepare("SELECT email FROM users WHERE id = ?");
    $clientStmt->execute([$uid]);
    $clientEmail = $clientStmt->fetchColumn();
    sendMail((string)$clientEmail, 'Tender Submitted — Under Review',
        "<p>Your tender <strong>{$titleEsc}</strong> has been submitted and is under review by Team.</p>
         <p>You will be notified by email once it goes live. Usually reviewed within 24 hours.</p>"
    );

    // Notification in-app
    $notifMsg = "Your tender '" . $autoTitle . "' has been submitted for review.";
    $db->prepare("INSERT INTO notifications (user_id, message, type, link) VALUES (?, ?, 'tender_approved', ?)")
       ->execute([$uid, $notifMsg, APP_URL . '/client/my_tenders.php']);

    setFlash('success', 'Tender submitted successfully! It will go live after Team review.');
    redirect('client/my_tenders.php');
}

function handleCancelTender(): never
{
    requireRole('client');
    $uid      = currentUserId();
    $tenderId = (int)($_POST['tender_id'] ?? 0);

    if (!$tenderId) { setFlash('danger', 'Invalid tender.'); redirect('client/my_tenders.php'); }

    $db   = getDB();
    $stmt = $db->prepare("SELECT id, status, title FROM tenders WHERE id = ? AND client_id = ?");
    $stmt->execute([$tenderId, $uid]);
    $tender = $stmt->fetch();

    if (!$tender || $tender['status'] !== 'pending') {
        setFlash('danger', 'Only pending tenders can be cancelled.');
        redirect('client/my_tenders.php');
    }

    $db->prepare("UPDATE tenders SET status = 'rejected' WHERE id = ?")->execute([$tenderId]);

    setFlash('success', 'Tender cancelled successfully.');
    redirect('client/my_tenders.php');
}
