<?php
/**
 * Analytics page — REMOVED from agency portal.
 *
 * Bookmarked links redirect silently to the dashboard. File kept (rather than
 * deleted) to avoid 404s on old links / sidebars cached in HTML.
 */
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
requireRole('agency');

header('Location: ' . APP_URL . '/agency/dashboard.php');
exit;

