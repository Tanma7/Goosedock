<?php
/**
 * GooseDock — Notification unread count helper.
 * Include after requireRole() in any user-facing page.
 * Sets $notifCount for use in sidebar badge.
 */
declare(strict_types=1);

$notifCount = 0;
if (isLoggedIn()) {
    $uid = currentUserId();
    $db  = getDB();

    $stmt = $db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
    $stmt->execute([$uid]);
    $notifCount = (int)$stmt->fetchColumn();

    /* Add unread admin notifications for clients and agencies */
    if (in_array(currentRole(), ['client', 'agency'])) {
        try {
            $stmt2 = $db->prepare(
                "SELECT COUNT(*) FROM admin_notification_recipients r
                 JOIN admin_notifications n ON n.id = r.notification_id
                 WHERE r.client_id = ? AND r.is_read = 0 AND r.is_dismissed = 0
                   AND n.status = 'sent'
                   AND (n.scheduled_at IS NULL OR n.scheduled_at <= NOW())"
            );
            $stmt2->execute([$uid]);
            $notifCount += (int)$stmt2->fetchColumn();
        } catch (\Exception $e) { /* table may not exist yet */ }
    }
}
