<?php
require __DIR__ . '/config/db.php';
$db = getDB();
$stmt = $db->query("SELECT email, failed_attempts, lock_until FROM users WHERE role = 'vendor' LIMIT 20");
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    echo $row['email'] . '|' . $row['failed_attempts'] . '|' . ($row['lock_until'] ?? 'NULL') . "\n";
}
