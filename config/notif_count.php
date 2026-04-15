<?php
/**
 * GooseDock — Notification unread count helper.
 * Include after requireRole() in any user-facing page.
 * Sets $notifCount for use in sidebar badge.
 */
declare(strict_types=1);

$notifCount = 0;
if (isLoggedIn()) {
    $stmt = getDB()->prepare(
        "SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0"
    );
    $stmt->execute([currentUserId()]);
    $notifCount = (int)$stmt->fetchColumn();
}
