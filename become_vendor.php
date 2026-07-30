<?php
/**
 * Legacy alias — vendor registration is now part of register.php (?tab=vendor).
 * Redirect any inbound links/bookmarks to the unified flow.
 */
declare(strict_types=1);
require_once __DIR__ . '/config/config.php';
header('Location: ' . APP_URL . '/register.php?tab=vendor', true, 301);
exit;
