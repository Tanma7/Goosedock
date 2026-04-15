<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/mailer.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { redirect('index.php'); }
verifyCsrf();
requireLogin();

$action = trim($_POST['action'] ?? '');

match ($action) {
    'post_tender'   => handlePostTender(),
    'cancel_tender' => handleCancelTender(),
    default         => redirect('client/dashboard.php'),
};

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

    // Validate required fields
    $errors = [];
    if (empty($s1['title']))        $errors[] = 'Title is required.';
    if (empty($s1['security_type']))$errors[] = 'Security type is required.';
    if (empty($s1['city']))         $errors[] = 'City is required.';
    if (empty($s1['start_date']))   $errors[] = 'Start date is required.';
    if (empty($s1['duration_months'])) $errors[] = 'Duration is required.';
    if (empty($s2['deadline']))     $errors[] = 'Deadline is required.';
    if ($s2['value_min'] <= 0)      $errors[] = 'Budget minimum is required.';
    if ($s2['value_max'] <= 0)      $errors[] = 'Budget maximum is required.';
    if ($s2['value_max'] < $s2['value_min']) $errors[] = 'Budget maximum must be greater than minimum.';

    if ($errors) {
        setFlash('danger', implode(' ', $errors));
        redirect('client/post_tender.php?step=1');
    }

    $isHighTicket = $s2['value_max'] >= HIGH_TICKET_THRESHOLD ? 1 : 0;

    if ($isHighTicket && !$isPrem) {
        setFlash('danger', 'High-ticket tenders (above ₹10L) require a Premium plan.');
        redirect('client/post_tender.php?step=3');
    }

    // Document upload
    $docPath = null;
    if (!empty($_FILES['document']['name'] ?? '')) {
        // not needed here as file was uploaded in step 2 form
    }

    $db = getDB();
    $stmt = $db->prepare(
        "INSERT INTO tenders (client_id, title, security_type, location, city, state, site_address,
         num_guards, shift_type, special_req, value_min, value_max, start_date, duration_months,
         deadline, is_high_ticket, status, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', NOW())"
    );
    $stmt->execute([
        $uid,
        $s1['title'],          $s1['security_type'],
        $s1['location'],       $s1['city'],
        $s1['state'],          $s1['site_address'] ?: null,
        $s2['num_guards'],     $s2['shift_type'],
        $s2['special_req'] ?: null,
        $s2['value_min'],      $s2['value_max'],
        $s1['start_date'],     $s1['duration_months'],
        $s2['deadline'],       $isHighTicket,
    ]);

    $tenderId = (int)$db->lastInsertId();

    // Clear draft
    unset($_SESSION['tender_draft']);

    // Notify admin
    $adminStmt = $db->prepare("SELECT name, email FROM users WHERE role='admin' LIMIT 1");
    $adminStmt->execute();
    $admin = $adminStmt->fetch();
    $titleEsc = htmlspecialchars($s1['title'], ENT_QUOTES, 'UTF-8');
    $cityEsc  = htmlspecialchars($s1['city'],  ENT_QUOTES, 'UTF-8');
    if ($admin) {
        sendMail($admin['email'], 'New Tender Pending Approval — GooseDock',
            "<p>A new tender has been submitted and requires your approval.</p>
             <p><strong>Title:</strong> {$titleEsc}<br>
                <strong>City:</strong> {$cityEsc}<br>
                <strong>Budget:</strong> ₹" . number_format($s2['value_min']) . " – ₹" . number_format($s2['value_max']) . "</p>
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
    $notifMsg = "Your tender '" . $s1['title'] . "' has been submitted for review.";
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
