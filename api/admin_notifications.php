<?php
/**
 * GooseDock — Admin Notification API
 * Handles mark_read / dismiss (AJAX, returns JSON)
 * and delete / resend (POST redirect, admin only).
 */
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('login.php');
}

$action = trim($_POST['action'] ?? '');

/* ── AJAX actions (clients — mark read or dismiss) ───────────────── */
if ($action === 'mark_read' || $action === 'dismiss') {
    requireLogin();
    verifyCsrf();

    $db      = getDB();
    $notifId = (int)($_POST['notification_id'] ?? 0);
    $uid     = currentUserId();

    if ($notifId > 0 && $uid > 0) {
        if ($action === 'mark_read') {
            $db->prepare(
                "UPDATE admin_notification_recipients
                 SET is_read = 1, read_at = COALESCE(read_at, NOW())
                 WHERE notification_id = ? AND client_id = ?"
            )->execute([$notifId, $uid]);
        } else {
            $db->prepare(
                "UPDATE admin_notification_recipients
                 SET is_read = 1, is_dismissed = 1, read_at = COALESCE(read_at, NOW())
                 WHERE notification_id = ? AND client_id = ?"
            )->execute([$notifId, $uid]);
        }
    }

    header('Content-Type: application/json');
    echo json_encode(['ok' => true]);
    exit;
}

/* ── Admin-only redirect actions ─────────────────────────────────── */
verifyCsrf();
requireRole('admin');
$db = getDB();

if ($action === 'delete') {
    $id = (int)($_POST['notif_id'] ?? 0);
    if ($id > 0) {
        $db->prepare("DELETE FROM admin_notifications WHERE id = ?")->execute([$id]);
        setFlash('success', 'Notification deleted successfully.');
    }
    redirect('admin/client_notifications.php');
}

if ($action === 'resend') {
    $id = (int)($_POST['notif_id'] ?? 0);
    if ($id > 0) {
        $db->prepare(
            "UPDATE admin_notification_recipients
             SET is_read = 0, is_dismissed = 0, read_at = NULL
             WHERE notification_id = ?"
        )->execute([$id]);
        $db->prepare(
            "UPDATE admin_notifications SET status = 'sent', scheduled_at = NULL WHERE id = ?"
        )->execute([$id]);
        setFlash('success', 'Notification resent — all recipients will see it again.');
    }
    redirect('admin/client_notifications.php');
}

redirect('admin/client_notifications.php');
