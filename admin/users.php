<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/mailer.php';
requireRole('admin');

$db = getDB();

$action = $_GET['action'] ?? '';
$userId = (int)($_GET['id'] ?? 0);

if ($action && $userId) {
    $user = $db->prepare("SELECT * FROM users WHERE id = ? AND role != 'admin'");
    $user->execute([$userId]); $user = $user->fetch();

    if ($user) {
        switch ($action) {
            case 'verify':
                $db->prepare("UPDATE users SET verified=1 WHERE id=?")->execute([$userId]);
                $db->prepare("INSERT INTO audit_log (admin_id,action,target_type,target_id,ip_address) VALUES (?,'verify_user','user',?,?)")->execute([currentUserId(),$userId,$_SERVER['REMOTE_ADDR']]);
                sendMail($user['email'], 'Account Verified — SecureBid',
                    "<p>Hi {$user['name']}, your SecureBid account has been <strong>verified</strong>.</p>
                     <p>You can now " . ($user['role']==='client'?'post tenders':'browse and bid on tenders') . ".</p>
                     <p><a href='" . APP_URL . "/index.php'>Log In Now</a></p>");
                $db->prepare("INSERT INTO notifications (user_id,message,type,link) VALUES (?,'Your account has been verified. You can now log in.','account_verified',?)")->execute([$userId, APP_URL.'/index.php']);
                setFlash('success', "User {$user['name']} verified. Email sent.");
                break;
            case 'suspend':
                $db->prepare("UPDATE users SET status='suspended' WHERE id=?")->execute([$userId]);
                $db->prepare("INSERT INTO audit_log (admin_id,action,target_type,target_id,ip_address) VALUES (?,'suspend_user','user',?,?)")->execute([currentUserId(),$userId,$_SERVER['REMOTE_ADDR']]);
                setFlash('warning', "User {$user['name']} suspended.");
                break;
            case 'ban':
                $db->prepare("UPDATE users SET status='banned' WHERE id=?")->execute([$userId]);
                $db->prepare("INSERT INTO audit_log (admin_id,action,target_type,target_id,ip_address) VALUES (?,'ban_user','user',?,?)")->execute([currentUserId(),$userId,$_SERVER['REMOTE_ADDR']]);
                setFlash('danger', "User {$user['name']} banned.");
                break;
            case 'unban':
                $db->prepare("UPDATE users SET status='active' WHERE id=?")->execute([$userId]);
                $db->prepare("INSERT INTO audit_log (admin_id,action,target_type,target_id,ip_address) VALUES (?,'unban_user','user',?,?)")->execute([currentUserId(),$userId,$_SERVER['REMOTE_ADDR']]);
                setFlash('success', "User {$user['name']} reinstated.");
                break;
            case 'upgrade':
                $db->prepare("UPDATE users SET plan_type='premium' WHERE id=?")->execute([$userId]);
                $db->prepare("INSERT INTO audit_log (admin_id,action,target_type,target_id,ip_address) VALUES (?,'upgrade_user','user',?,?)")->execute([currentUserId(),$userId,$_SERVER['REMOTE_ADDR']]);
                sendMail($user['email'], 'You\'ve Been Upgraded to Premium — SecureBid',
                    "<p>Hi {$user['name']}, your account has been upgraded to <strong>Premium</strong>.</p>
                     <p>You now enjoy unlimited " . ($user['role']==='client'?'tender posting':'bid applications') . ", 1% commission rate, and priority listing.</p>");
                $db->prepare("INSERT INTO notifications (user_id,message,type) VALUES (?,'Your account has been upgraded to Premium!','premium_upgraded')")->execute([$userId]);
                setFlash('success', "User {$user['name']} upgraded to Premium. Email sent.");
                break;
        }
    }
    header('Location: users.php'); exit;
}

$filter = $_GET['filter'] ?? 'all';
$role   = $_GET['role']   ?? 'all';
$search = trim($_GET['search'] ?? '');

$where = "WHERE u.role != 'admin'";
if ($filter === 'pending')   $where .= " AND u.verified = 0";
if ($filter === 'suspended') $where .= " AND u.status = 'suspended'";
if ($filter === 'banned')    $where .= " AND u.status = 'banned'";
if ($filter === 'premium')   $where .= " AND u.plan_type = 'premium'";
if ($role === 'client')      $where .= " AND u.role = 'client'";
if ($role === 'agency')      $where .= " AND u.role = 'agency'";
if ($search) {
    $s = $db->quote('%' . $search . '%');
    $where .= " AND (u.name LIKE $s OR u.email LIKE $s)";
}

$users = $db->query(
    "SELECT u.id, u.name, u.email, u.role, u.plan_type, u.verified, u.status, u.created_at,
            COALESCE(c.company_name, a.agency_name) AS company,
            COALESCE(a.city, '') AS city
     FROM users u
     LEFT JOIN clients  c ON c.user_id = u.id
     LEFT JOIN agencies a ON a.user_id = u.id
     $where
     ORDER BY u.verified ASC, u.created_at DESC"
)->fetchAll();

$pendingCount   = (int)$db->query("SELECT COUNT(*) FROM users WHERE verified=0 AND role!='admin'")->fetchColumn();
$suspendedCount = (int)$db->query("SELECT COUNT(*) FROM users WHERE status='suspended' AND role!='admin'")->fetchColumn();
$totalCount     = (int)$db->query("SELECT COUNT(*) FROM users WHERE role!='admin'")->fetchColumn();
$premiumCount   = (int)$db->query("SELECT COUNT(*) FROM users WHERE plan_type='premium' AND role!='admin'")->fetchColumn();

$flash     = getFlash();
$activeNav = 'users';

$filterTabs = [
    'all'       => ['label' => 'All',       'count' => $totalCount,     'icon' => 'users'],
    'pending'   => ['label' => 'Pending',   'count' => $pendingCount,   'icon' => 'clock'],
    'premium'   => ['label' => 'Premium',   'count' => $premiumCount,   'icon' => 'star'],
    'suspended' => ['label' => 'Suspended', 'count' => $suspendedCount, 'icon' => 'pause-circle'],
    'banned'    => ['label' => 'Banned',    'count' => 0,               'icon' => 'ban'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>User Management — SecureBid Admin</title>
  <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.min.js"></script>
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
</head>
<body>

<div class="app-shell">

  <?php include __DIR__ . '/includes/sidebar.php'; ?>

  <div class="main-content">

    <header class="topbar">
      <div class="topbar-left">
        <button class="topbar-toggle" id="sidebarToggle" aria-label="Toggle menu">
          <i data-lucide="menu" style="width:20px;height:20px;"></i>
        </button>
        <div>
          <div class="topbar-title">User Management</div>
          <div class="topbar-sub"><?= $totalCount ?> total users</div>
        </div>
      </div>
    </header>

    <div class="page-content">

      <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?>" data-auto-dismiss="5000" style="margin-bottom:var(--space-6);">
        <i data-lucide="<?= $flash['type'] === 'success' ? 'check-circle-2' : 'alert-circle' ?>" style="width:16px;height:16px;flex-shrink:0;"></i>
        <?= e($flash['message']) ?>
      </div>
      <?php endif; ?>

      <!-- Filter tabs -->
      <div class="tab-bar" style="margin-bottom:var(--space-5);">
        <?php foreach ($filterTabs as $f => $cfg): ?>
        <a href="?filter=<?= $f ?>" class="tab-item <?= $filter === $f ? 'active' : '' ?>">
          <i data-lucide="<?= $cfg['icon'] ?>" style="width:14px;height:14px;"></i>
          <?= $cfg['label'] ?>
          <?php if ($cfg['count'] > 0 || $f === 'all'): ?>
          <span class="badge <?= $filter === $f ? 'badge-primary' : 'badge-info' ?>" style="font-size:11px;padding:1px 7px;"><?= $cfg['count'] ?></span>
          <?php endif; ?>
        </a>
        <?php endforeach; ?>
      </div>

      <!-- Search bar -->
      <form method="GET" style="display:flex;gap:var(--space-3);margin-bottom:var(--space-5);flex-wrap:wrap;">
        <input type="hidden" name="filter" value="<?= e($filter) ?>">
        <div class="input-with-icon" style="flex:1;min-width:200px;">
          <i data-lucide="search" class="input-icon" style="width:15px;height:15px;"></i>
          <input type="text" name="search" class="form-control" placeholder="Search name or email…" value="<?= e($search) ?>">
        </div>
        <select name="role" class="form-control" style="min-width:140px;">
          <option value="all"    <?= $role==='all'?'selected':'' ?>>All Roles</option>
          <option value="client" <?= $role==='client'?'selected':'' ?>>Clients</option>
          <option value="agency" <?= $role==='agency'?'selected':'' ?>>Agencies</option>
        </select>
        <button type="submit" class="btn btn-primary">
          <i data-lucide="search" style="width:15px;height:15px;"></i> Search
        </button>
        <a href="users.php" class="btn btn-outline">
          <i data-lucide="x" style="width:15px;height:15px;"></i> Reset
        </a>
      </form>

      <?php if (empty($users)): ?>
      <div class="empty-state">
        <div class="empty-icon">
          <i data-lucide="users" style="width:28px;height:28px;"></i>
        </div>
        <div class="empty-title">No users found</div>
        <div class="empty-desc">Try adjusting your search or filter.</div>
      </div>
      <?php else: ?>
      <div class="panel" style="padding:0;overflow:hidden;">
        <div class="data-table-wrap">
          <table class="data-table">
            <thead>
              <tr>
                <th>#</th>
                <th>Name / Company</th>
                <th>Email</th>
                <th>Role</th>
                <th>Plan</th>
                <th>Verified</th>
                <th>Status</th>
                <th>Joined</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($users as $u): ?>
              <tr>
                <td style="color:var(--gray-400);font-family:var(--font-mono);font-size:var(--text-xs);"><?= $u['id'] ?></td>
                <td>
                  <div style="font-weight:600;color:var(--gray-900);"><?= e($u['name']) ?></div>
                  <?php if ($u['company']): ?>
                  <div style="font-size:var(--text-xs);color:var(--gray-400);"><?= e($u['company']) ?><?php if ($u['city']): ?> · <?= e($u['city']) ?><?php endif; ?></div>
                  <?php endif; ?>
                </td>
                <td style="font-size:var(--text-sm);color:var(--gray-600);"><?= e($u['email']) ?></td>
                <td>
                  <span class="badge <?= $u['role'] === 'client' ? 'badge-info' : 'badge-primary' ?>">
                    <?= ucfirst($u['role']) ?>
                  </span>
                </td>
                <td>
                  <?php if ($u['plan_type'] === 'premium'): ?>
                  <span class="badge badge-warning" style="display:inline-flex;align-items:center;gap:3px;">
                    <i data-lucide="star" style="width:11px;height:11px;fill:currentColor;"></i> Premium
                  </span>
                  <?php else: ?>
                  <span class="badge badge-secondary">Normal</span>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ($u['verified']): ?>
                  <span style="display:inline-flex;align-items:center;gap:4px;color:var(--success);font-size:var(--text-xs);font-weight:600;">
                    <i data-lucide="check-circle-2" style="width:13px;height:13px;"></i> Verified
                  </span>
                  <?php else: ?>
                  <span style="display:inline-flex;align-items:center;gap:4px;color:var(--danger);font-size:var(--text-xs);font-weight:600;">
                    <i data-lucide="clock" style="width:13px;height:13px;"></i> Pending
                  </span>
                  <?php endif; ?>
                </td>
                <td>
                  <?php
                    $stBadge = ['active' => 'success', 'suspended' => 'warning', 'banned' => 'danger'];
                    $stBadgeClass = $stBadge[$u['status']] ?? 'info';
                  ?>
                  <span class="badge badge-<?= $stBadgeClass ?>"><?= ucfirst($u['status']) ?></span>
                </td>
                <td style="font-size:var(--text-xs);color:var(--gray-400);white-space:nowrap;"><?= date('d M Y', strtotime($u['created_at'])) ?></td>
                <td>
                  <div style="display:flex;gap:var(--space-2);flex-wrap:wrap;">
                    <?php if (!$u['verified']): ?>
                    <a href="?action=verify&id=<?= $u['id'] ?>"
                       class="btn btn-sm" style="background:var(--accent);color:white;border:none;"
                       onclick="return confirm('Verify <?= e(addslashes($u['name'])) ?>?')">
                      <i data-lucide="check" style="width:13px;height:13px;"></i> Verify
                    </a>
                    <?php endif; ?>
                    <?php if ($u['plan_type'] === 'normal'): ?>
                    <a href="?action=upgrade&id=<?= $u['id'] ?>"
                       class="btn btn-sm btn-primary"
                       onclick="return confirm('Upgrade <?= e(addslashes($u['name'])) ?> to Premium?')">
                      <i data-lucide="star" style="width:13px;height:13px;"></i>
                    </a>
                    <?php endif; ?>
                    <?php if ($u['status'] === 'active'): ?>
                    <a href="?action=suspend&id=<?= $u['id'] ?>"
                       class="btn btn-sm btn-outline"
                       onclick="return confirm('Suspend <?= e(addslashes($u['name'])) ?>?')">
                      <i data-lucide="pause-circle" style="width:13px;height:13px;"></i>
                    </a>
                    <a href="?action=ban&id=<?= $u['id'] ?>"
                       class="btn btn-sm btn-danger"
                       onclick="return confirm('Ban <?= e(addslashes($u['name'])) ?>? This is a serious action.')">
                      <i data-lucide="ban" style="width:13px;height:13px;"></i>
                    </a>
                    <?php else: ?>
                    <a href="?action=unban&id=<?= $u['id'] ?>"
                       class="btn btn-sm btn-primary"
                       onclick="return confirm('Reinstate <?= e(addslashes($u['name'])) ?>?')">
                      <i data-lucide="rotate-ccw" style="width:13px;height:13px;"></i> Reinstate
                    </a>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
      <?php endif; ?>

    </div><!-- /page-content -->
  </div><!-- /main-content -->
</div><!-- /app-shell -->

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
</body>
</html>
