<?php
/**
 * GooseDock — Vendor Profile helpers
 */
declare(strict_types=1);
require_once __DIR__ . '/db.php';

/** Categories users can pick from — kept in sync with the registration wizard (register.php → vendorQs) */
const VENDOR_CATEGORIES = [
    'Uniform Vendor',
    'Walkie Talkie Supplier',
    'Metal Detector',
    'PSARA Training Centers',
    'Life Insurance Companies',
    'Shoes',
    'Software and Websites',
    'GPS Tracking System',
    'Medical Kits',
    'PF & ESIC Consultants',
    'CA',
    'Stationary Suppliers',
    'ID Card Manufacturing',
    'Attendance Machines',
    'Boom Barriers',
    'Housekeeping Suppliers',
    'Housekeeping Material Suppliers',
    'Alarm Systems',
    'PSARA Consultants',
    'Other',
];

function vendorByUserId(int $userId): ?array
{
    $db = getDB();
    $stmt = $db->prepare("SELECT * FROM vendors WHERE user_id = ? LIMIT 1");
    $stmt->execute([$userId]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function vendorProfileCompletion(int $userId): array
{
    $db = getDB();
    $v = vendorByUserId($userId) ?? [];

    /* Count products instead of gallery — products are the new portfolio */
    $pCount = 0;
    if (!empty($v['id'])) {
        $p = $db->prepare("SELECT COUNT(*) FROM vendor_products WHERE vendor_id = ?");
        $p->execute([(int)$v['id']]);
        $pCount = (int)$p->fetchColumn();
    }

    /* Simplified checklist — only the 9 fields actually shown on the new edit form */
    $checks = [
        'Business Name'     => !empty($v['name']),
        'Category'          => !empty($v['category']),
        'About / Bio'       => !empty($v['bio']),
        'City'              => !empty($v['city']),
        'State'             => !empty($v['state']),
        'Contact Person'    => !empty($v['contact_person']),
        'Phone'             => !empty($v['phone']),
        'Email or WhatsApp' => !empty($v['email']) || !empty($v['whatsapp']),
        'Logo'              => !empty($v['logo_path']),
        'Product or Service'=> $pCount >= 1,
    ];

    $total   = count($checks);
    $filled  = count(array_filter($checks));
    $pct     = $total > 0 ? (int)round(($filled / $total) * 100) : 0;
    $missing = array_keys(array_filter($checks, fn($x) => !$x));
    return compact('checks','filled','total','pct','missing') + ['data' => $v, 'gallery_count' => $pCount];
}

function vendorFullProfile(int $vendorId): ?array
{
    $db = getDB();
    $stmt = $db->prepare("SELECT * FROM vendors WHERE id = ?");
    $stmt->execute([$vendorId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) return null;
    $g = $db->prepare("SELECT id, image_path, caption FROM vendor_gallery WHERE vendor_id = ? ORDER BY sort_order, id");
    $g->execute([$vendorId]);
    $row['gallery'] = $g->fetchAll(PDO::FETCH_ASSOC);
    return $row;
}
