<?php
/**
 * GooseDock — Payments API
 * Handles: request_upgrade
 * All POST-only.
 */

declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/mailer.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}

verifyCsrf();
requireLogin();

$action = trim($_POST['action'] ?? '');

match ($action) {
    'request_upgrade' => handleRequestUpgrade(),
    default           => redirect('index.php'),
};

// ── REQUEST UPGRADE ───────────────────────────────────────────────────────────
function handleRequestUpgrade(): never
{
    requireRole('client,agency');

    $db   = getDB();
    $uid  = currentUserId();
    $user = currentUser();
    $role = currentRole();

    // Guard: already premium
    if (isPremium()) {
        setFlash('info', 'Your account is already on the Premium plan.');
        redirect('upgrade.php');
    }

    // Guard: pending request already exists
    $pending = $db->prepare(
        "SELECT id FROM upgrade_requests WHERE user_id = ? AND status = 'pending'"
    );
    $pending->execute([$uid]);
    if ($pending->fetch()) {
        setFlash('warning', 'You already have a pending upgrade request. Team will contact you soon.');
        redirect('upgrade.php');
    }

    $notes = trim($_POST['notes'] ?? '');

    // Insert request
    $db->prepare(
        "INSERT INTO upgrade_requests (user_id, current_plan, notes, status)
         VALUES (?, 'normal', ?, 'pending')"
    )->execute([$uid, $notes ?: null]);

    // Notify admin
    $admin = $db->query("SELECT email FROM users WHERE role='admin' LIMIT 1")->fetchColumn();
    if ($admin) {
        sendMail(
            (string)$admin,
            'Premium Upgrade Request — GooseDock',
            "<p>A user has requested a Premium upgrade.</p>
             <table style='border-collapse:collapse;width:100%;font-size:14px;'>
               <tr><td style='padding:8px;color:#666;width:35%;'>Name</td><td style='padding:8px;'><strong>{$user['name']}</strong></td></tr>
               <tr><td style='padding:8px;color:#666;'>Email</td><td style='padding:8px;'>{$user['email']}</td></tr>
               <tr><td style='padding:8px;color:#666;'>Role</td><td style='padding:8px;'>" . ucfirst($role) . "</td></tr>
               " . ($notes ? "<tr><td style='padding:8px;color:#666;'>Message</td><td style='padding:8px;'>" . htmlspecialchars($notes, ENT_QUOTES, 'UTF-8') . "</td></tr>" : '') . "
             </table>
             <p style='margin-top:16px;'>
               <a href='" . APP_URL . "/admin/users.php' style='background:#0f2d52;color:#fff;padding:10px 22px;border-radius:6px;text-decoration:none;font-weight:600;'>Manage Users</a>
             </p>"
        );
    }

    // Confirm to user
    sendMail(
        (string)$user['email'],
        'Upgrade Request Received — GooseDock',
        "<p>Hi {$user['name']},</p>
         <p>We've received your request to upgrade to <strong>Premium</strong> on GooseDock.</p>
         <p>Our team will contact you within 24 hours with pricing and payment details.</p>
         <p>Questions? Reach us at: <strong>" . ADMIN_WHATSAPP . "</strong> or <strong>" . ADMIN_EMAIL . "</strong></p>"
    );

    setFlash('success', 'Upgrade request submitted! Team will contact you within 24 hours.');
    redirect('upgrade.php');
}
