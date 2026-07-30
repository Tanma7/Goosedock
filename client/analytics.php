<?php
/**
 * Analytics page — REMOVED.
 *
 * The Analytics view was retired from the client portal. Any direct hit on
 * this URL just bounces the user back to their dashboard. The file is kept
 * (instead of deleted) so existing bookmarks / cached links don't 404.
 */
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('client');

header('Location: ' . APP_URL . '/client/dashboard.php');
exit;
