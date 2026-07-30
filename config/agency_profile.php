<?php
/**
 * GooseDock — Agency Profile helpers
 * Completion calculation + data fetcher.
 */
declare(strict_types=1);
require_once __DIR__ . '/db.php';

/**
 * Returns: ['fields'=>{field=>filled}, 'filled'=>N, 'total'=>N, 'pct'=>0-100, 'missing'=>[labels]]
 */
function agencyProfileCompletion(int $userId): array
{
    $db = getDB();
    $stmt = $db->prepare("SELECT * FROM agencies WHERE user_id = ?");
    $stmt->execute([$userId]);
    $a = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    // Gallery count
    $g = $db->prepare("SELECT COUNT(*) FROM agency_gallery WHERE agency_id = ?");
    $g->execute([$userId]);
    $galleryCount = (int)$g->fetchColumn();

    // Simplified checklist matching the new 14-field edit form
    $checks = [
        'Agency Name'         => !empty($a['agency_name']),
        'Business Bio'        => !empty($a['bio']),
        'Team Size'           => !empty($a['employee_count']),
        'City'                => !empty($a['city']),
        'Coverage Areas'      => !empty($a['coverage_areas']),
        'States Served'       => !empty($a['states_served']),
        'Services Offered'    => !empty($a['services_offered']),
        'PSARA License No.'   => !empty($a['license_no']),
        'PSARA Document'      => !empty($a['psara_doc_path'] ?? null) || !empty($a['doc_path']),
        'GST Number'          => !empty($a['gst_no']),
        'Contact Phone'       => !empty($a['contact_phone']),
        'Email or WhatsApp'   => !empty($a['contact_email']) || !empty($a['whatsapp']),
        'Website'             => !empty($a['website']),
        'Logo'                => !empty($a['logo_path']),
    ];

    $total  = count($checks);
    $filled = count(array_filter($checks));
    $pct    = $total > 0 ? (int)round(($filled / $total) * 100) : 0;
    $missing = array_keys(array_filter($checks, fn($v) => !$v));

    return compact('checks','filled','total','pct','missing') + ['data' => $a, 'gallery_count' => $galleryCount];
}

/** Get the agency row + user for display. */
function agencyFullProfile(int $userId): ?array
{
    $db = getDB();
    $stmt = $db->prepare(
        "SELECT u.id, u.public_id, u.agency_pin, u.name, u.email, u.phone, u.plan_type, u.verified, u.created_at,
                a.*
         FROM users u
         LEFT JOIN agencies a ON a.user_id = u.id
         WHERE u.id = ? AND u.role = 'agency'"
    );
    $stmt->execute([$userId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) return null;

    $g = $db->prepare("SELECT id, image_path, caption FROM agency_gallery WHERE agency_id = ? ORDER BY sort_order, id");
    $g->execute([$userId]);
    $row['gallery'] = $g->fetchAll(PDO::FETCH_ASSOC);
    return $row;
}
