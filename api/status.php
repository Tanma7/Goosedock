<?php
/**
 * GooseDock — Status API
 * Handles WhatsApp-style status updates
 * Endpoints: create, update, delete, get, list, view, toggle
 */

declare(strict_types=1);
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/auth.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    die(json_encode(['error' => 'Method not allowed']));
}

$action = $_GET['action'] ?? $_POST['action'] ?? null;

match ($action) {
    'create'  => handleCreateStatus(),
    'update'  => handleUpdateStatus(),
    'delete'  => handleDeleteStatus(),
    'get'     => handleGetStatus(),
    'list'    => handleListStatuses(),
    'view'    => handleViewStatus(),
    'toggle'  => handleToggleStatus(),
    default   => http_response_code(400) || die(json_encode(['error' => 'Invalid action']))
};

/**
 * Create a new status (Admin only)
 */
function handleCreateStatus(): never {
    if (!isLoggedIn() || currentRole() !== 'admin') {
        http_response_code(403);
        die(json_encode(['error' => 'Only admins can create status']));
    }

    verifyCsrf();

    /* WhatsApp-style: image is required, caption optional. Title auto-generated. */
    $caption     = trim($_POST['content'] ?? $_POST['caption'] ?? '');
    $status_type = 'announcement';
    $priority    = 'normal';
    $expires_at  = null;

    if (empty($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
        http_response_code(400);
        die(json_encode(['error' => 'Image is required for status']));
    }

    $admin_id  = currentUserId();
    $image_url = handleImageUpload($_FILES['image']);
    if (!$image_url) {
        http_response_code(400);
        die(json_encode(['error' => 'Failed to upload image — check format (JPG/PNG/GIF/WEBP) and size (≤5 MB)']));
    }

    /* Auto title = short caption snippet OR timestamp */
    $title = $caption !== ''
        ? mb_substr($caption, 0, 80)
        : 'Status · ' . date('d M, H:i');
    $content = $caption;

    try {
        $pdo  = getDB();
        $stmt = $pdo->prepare(
            "INSERT INTO status_updates (admin_id, title, content, image_url, status_type, priority, expires_at, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, 1)"
        );

        $expires_at = !empty($expires_at) ? $expires_at : null;
        $stmt->execute([$admin_id, $title, $content, $image_url, $status_type, $priority, $expires_at]);

        http_response_code(201);
        echo json_encode([
            'success'   => true,
            'message'   => 'Status created successfully',
            'status_id' => $pdo->lastInsertId()
        ]);
    } catch (PDOException $e) {
        http_response_code(500);
        die(json_encode(['error' => 'Database error: ' . $e->getMessage()]));
    }
    exit;
}

/**
 * Update existing status (Admin only)
 */
function handleUpdateStatus(): never {
    if (!isLoggedIn() || currentRole() !== 'admin') {
        http_response_code(403);
        die(json_encode(['error' => 'Only admins can update status']));
    }

    verifyCsrf();

    $status_id   = (int)($_POST['status_id'] ?? 0);
    $title       = trim($_POST['title'] ?? '');
    $content     = trim($_POST['content'] ?? '');
    $status_type = trim($_POST['status_type'] ?? '');
    $priority    = trim($_POST['priority'] ?? '');
    $expires_at  = trim($_POST['expires_at'] ?? '');
    $is_active   = isset($_POST['is_active']) ? (int)$_POST['is_active'] : -1;

    if ($status_id <= 0) {
        http_response_code(400);
        die(json_encode(['error' => 'Invalid status ID']));
    }

    $valid_types      = ['announcement', 'update', 'alert', 'info'];
    $valid_priorities = ['low', 'normal', 'high', 'urgent'];

    if (!empty($status_type) && !in_array($status_type, $valid_types)) {
        http_response_code(400);
        die(json_encode(['error' => 'Invalid status type']));
    }
    if (!empty($priority) && !in_array($priority, $valid_priorities)) {
        http_response_code(400);
        die(json_encode(['error' => 'Invalid priority']));
    }

    try {
        $pdo = getDB();

        // Verify status belongs to this admin
        $check = $pdo->prepare("SELECT id FROM status_updates WHERE id = ? AND admin_id = ?");
        $check->execute([$status_id, currentUserId()]);
        if (!$check->fetch()) {
            http_response_code(404);
            die(json_encode(['error' => 'Status not found']));
        }

        $updates = [];
        $params  = [];

        if (!empty($title)) {
            $updates[] = "title = ?";
            $params[]  = $title;
        }
        if (!empty($content)) {
            $updates[] = "content = ?";
            $params[]  = $content;
        }
        if (!empty($status_type)) {
            $updates[] = "status_type = ?";
            $params[]  = $status_type;
        }
        if (!empty($priority)) {
            $updates[] = "priority = ?";
            $params[]  = $priority;
        }
        if ($is_active !== -1) {
            $updates[] = "is_active = ?";
            $params[]  = $is_active;
        }
        // Always update expires_at (can be cleared or set)
        if (array_key_exists('expires_at', $_POST)) {
            $updates[] = "expires_at = ?";
            $params[]  = !empty($expires_at) ? $expires_at : null;
        }

        if (empty($updates)) {
            http_response_code(400);
            die(json_encode(['error' => 'No fields to update']));
        }

        $params[] = $status_id;
        $stmt = $pdo->prepare("UPDATE status_updates SET " . implode(", ", $updates) . " WHERE id = ?");
        $stmt->execute($params);

        echo json_encode([
            'success' => true,
            'message' => 'Status updated successfully'
        ]);
    } catch (PDOException $e) {
        http_response_code(500);
        die(json_encode(['error' => 'Database error: ' . $e->getMessage()]));
    }
    exit;
}

/**
 * Toggle active/inactive (Admin only)
 */
function handleToggleStatus(): never {
    if (!isLoggedIn() || currentRole() !== 'admin') {
        http_response_code(403);
        die(json_encode(['error' => 'Only admins can toggle status']));
    }

    verifyCsrf();

    $status_id = (int)($_POST['status_id'] ?? 0);
    if ($status_id <= 0) {
        http_response_code(400);
        die(json_encode(['error' => 'Invalid status ID']));
    }

    try {
        $pdo  = getDB();
        $stmt = $pdo->prepare(
            "UPDATE status_updates SET is_active = NOT is_active
             WHERE id = ? AND admin_id = ?"
        );
        $stmt->execute([$status_id, currentUserId()]);

        if ($stmt->rowCount() === 0) {
            http_response_code(404);
            die(json_encode(['error' => 'Status not found']));
        }

        // Return new state
        $row = $pdo->prepare("SELECT is_active FROM status_updates WHERE id = ?");
        $row->execute([$status_id]);
        $is_active = (bool)$row->fetchColumn();

        echo json_encode([
            'success'   => true,
            'is_active' => $is_active,
            'message'   => $is_active ? 'Status activated' : 'Status deactivated'
        ]);
    } catch (PDOException $e) {
        http_response_code(500);
        die(json_encode(['error' => 'Database error: ' . $e->getMessage()]));
    }
    exit;
}

/**
 * Delete status (Admin only)
 */
function handleDeleteStatus(): never {
    if (!isLoggedIn() || currentRole() !== 'admin') {
        http_response_code(403);
        die(json_encode(['error' => 'Only admins can delete status']));
    }

    verifyCsrf();

    $status_id = (int)($_POST['status_id'] ?? 0);
    if ($status_id <= 0) {
        http_response_code(400);
        die(json_encode(['error' => 'Invalid status ID']));
    }

    try {
        $pdo  = getDB();
        $stmt = $pdo->prepare("DELETE FROM status_updates WHERE id = ? AND admin_id = ?");
        $stmt->execute([$status_id, currentUserId()]);

        if ($stmt->rowCount() === 0) {
            http_response_code(404);
            die(json_encode(['error' => 'Status not found or permission denied']));
        }

        echo json_encode(['success' => true, 'message' => 'Status deleted successfully']);
    } catch (PDOException $e) {
        http_response_code(500);
        die(json_encode(['error' => 'Database error: ' . $e->getMessage()]));
    }
    exit;
}

/**
 * Get single status — admin can get their own regardless of is_active
 */
function handleGetStatus(): never {
    $status_id = (int)($_GET['id'] ?? 0);
    if ($status_id <= 0) {
        http_response_code(400);
        die(json_encode(['error' => 'Invalid status ID']));
    }

    try {
        $pdo = getDB();

        // Admin: can fetch own status regardless of active state
        if (isLoggedIn() && currentRole() === 'admin') {
            $stmt = $pdo->prepare(
                "SELECT s.*, u.name as admin_name, COUNT(sv.id) as view_count
                 FROM status_updates s
                 LEFT JOIN users u ON s.admin_id = u.id
                 LEFT JOIN status_views sv ON s.id = sv.status_id
                 WHERE s.id = ? AND s.admin_id = ?
                 GROUP BY s.id"
            );
            $stmt->execute([$status_id, currentUserId()]);
        } else {
            // Public/client/agency: only active, non-expired
            $stmt = $pdo->prepare(
                "SELECT s.*, u.name as admin_name, COUNT(sv.id) as view_count
                 FROM status_updates s
                 LEFT JOIN users u ON s.admin_id = u.id
                 LEFT JOIN status_views sv ON s.id = sv.status_id
                 WHERE s.id = ? AND s.is_active = 1
                 AND (s.expires_at IS NULL OR s.expires_at > NOW())
                 GROUP BY s.id"
            );
            $stmt->execute([$status_id]);
        }

        $status = $stmt->fetch();
        if (!$status) {
            http_response_code(404);
            die(json_encode(['error' => 'Status not found']));
        }

        // Normalise image_url: old rows stored '/uploads/...' — prepend APP_URL
        if (!empty($status['image_url']) && str_starts_with($status['image_url'], '/')) {
            $status['image_url'] = APP_URL . $status['image_url'];
        }

        echo json_encode(['success' => true, 'data' => $status]);
    } catch (PDOException $e) {
        http_response_code(500);
        die(json_encode(['error' => 'Database error: ' . $e->getMessage()]));
    }
    exit;
}

/**
 * List all active statuses (for dashboards / home page)
 */
function handleListStatuses(): never {
    $limit  = min((int)($_GET['limit'] ?? 10), 50);
    $offset = (int)($_GET['offset'] ?? 0);

    try {
        $pdo  = getDB();
        $stmt = $pdo->prepare(
            "SELECT s.*, u.name as admin_name, COUNT(sv.id) as view_count
             FROM status_updates s
             LEFT JOIN users u ON s.admin_id = u.id
             LEFT JOIN status_views sv ON s.id = sv.status_id
             WHERE s.is_active = 1
             AND (s.expires_at IS NULL OR s.expires_at > NOW())
             GROUP BY s.id
             ORDER BY s.priority DESC, s.created_at DESC
             LIMIT ? OFFSET ?"
        );
        $stmt->execute([$limit, $offset]);
        $statuses = $stmt->fetchAll();

        // Normalise image_url for ALL rows so the client always gets a fully-qualified URL
        foreach ($statuses as &$row) {
            if (!empty($row['image_url'])) {
                $u = (string)$row['image_url'];
                // Already absolute? leave it
                if (preg_match('#^https?://#i', $u)) {
                    // ok
                } elseif (str_starts_with($u, '/')) {
                    $row['image_url'] = APP_URL . $u;
                } else {
                    // Relative path like "uploads/status_xxx.png" — prefix with APP_URL/
                    $row['image_url'] = APP_URL . '/' . ltrim($u, '/');
                }
            }
        }
        unset($row);

        echo json_encode(['success' => true, 'data' => $statuses, 'count' => count($statuses)]);
    } catch (PDOException $e) {
        http_response_code(500);
        die(json_encode(['error' => 'Database error: ' . $e->getMessage()]));
    }
    exit;
}

/**
 * Record view
 * - Logged-in user: insert into status_views (deduped by UNIQUE KEY)
 * - Logged-out user: silently 200 OK so the public viewer never errors
 */
function handleViewStatus(): never {
    $status_id = (int)($_POST['status_id'] ?? 0);
    if ($status_id <= 0) {
        http_response_code(400);
        die(json_encode(['error' => 'Invalid status ID']));
    }

    // Anonymous viewers — accept silently, don't write to status_views (user_id is NOT NULL)
    if (!isLoggedIn()) {
        echo json_encode(['success' => true, 'anonymous' => true]);
        exit;
    }

    try {
        $pdo   = getDB();
        $check = $pdo->prepare("SELECT id FROM status_updates WHERE id = ? AND is_active = 1");
        $check->execute([$status_id]);
        if (!$check->fetch()) {
            http_response_code(404);
            die(json_encode(['error' => 'Status not found']));
        }

        $stmt = $pdo->prepare("INSERT IGNORE INTO status_views (status_id, user_id) VALUES (?, ?)");
        $stmt->execute([$status_id, currentUserId()]);

        echo json_encode(['success' => true, 'message' => 'View recorded']);
    } catch (PDOException $e) {
        http_response_code(500);
        die(json_encode(['error' => 'Database error: ' . $e->getMessage()]));
    }
    exit;
}

/**
 * Handle image upload
 */
function handleImageUpload(array $file): ?string {
    if ($file['error'] !== UPLOAD_ERR_OK) return null;

    $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    $finfo   = finfo_open(FILEINFO_MIME_TYPE);
    $mime    = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!in_array($mime, $allowed) || $file['size'] > 5 * 1024 * 1024) return null;

    $ext = match($mime) {
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/gif'  => 'gif',
        'image/webp' => 'webp',
        default      => 'jpg'
    };

    $uploadDir = UPLOAD_DIR;
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $filename = 'status_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    if (move_uploaded_file($file['tmp_name'], $uploadDir . $filename)) {
        return APP_URL . '/uploads/' . $filename;
    }

    return null;
}
