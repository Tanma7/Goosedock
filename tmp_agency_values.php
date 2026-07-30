<?php
require __DIR__ . '/config/db.php';
$db = getDB();
$stmt = $db->query("SELECT u.email, a.contact_email, a.website, a.coverage_areas FROM users u LEFT JOIN agencies a ON a.user_id=u.id WHERE u.role='agency' LIMIT 20");
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    echo $row['email'].'|'.var_export($row['contact_email'], true).'|'.var_export($row['website'], true).'|'.var_export($row['coverage_areas'], true)."\n";
}
