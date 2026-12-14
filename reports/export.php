<?php
/**
 * CSV Export Controller - 100% Lead-Only CRM Reports
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/auth.php';

require_login();

$type = $_GET['type'] ?? 'leads';
if (!can('reports', 'export')) {
    set_flash('danger', 'You do not have permission to export this report data.');
    redirect('reports/index.php');
}

$filename = "wisgrad_crm_{$type}_report_" . date('Ymd_His') . ".csv";

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

$output = fopen('php://output', 'w');

if ($type === 'followups') {
    fputcsv($output, ['ID', 'Lead Name', 'Mobile', 'Region', 'Follow-up Date', 'Time', 'Channel', 'Title / Outcome', 'Notes', 'Next Date', 'Counselor']);

    $stmt = $pdo->query("
        SELECT f.id,
               l.full_name AS lead_name, l.phone, l.region_number,
               f.followup_date, f.followup_time, f.interaction_type,
               it.title as interaction_title,
               f.notes, f.next_followup_date, u.name AS counselor_name
        FROM followups f
        JOIN leads l ON f.lead_id = l.id
        LEFT JOIN interaction_titles it ON f.interaction_title_id = it.id
        LEFT JOIN users u ON f.counselor_id = u.id
        ORDER BY f.followup_date DESC
    ");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        fputcsv($output, array_values($row));
    }
} else {
    fputcsv($output, ['Lead Code', 'Full Name', 'Business Name', 'Email', 'Mobile', 'Phone Verified', 'Region Number', 'Main Region', 'Zone Type', 'Prospectivity', 'Active Status', 'Source', 'Counselor', 'Created Date']);

    $stmt = $pdo->query("
        SELECT l.lead_code, l.full_name, l.business_name, l.email, l.phone,
               CASE WHEN l.is_phone_verified = 1 THEN 'Verified' ELSE 'Pending' END as phone_verified,
               l.region_number, l.main_region, l.zone_type,
               COALESCE(l.prospectivity, 'Warm') as prospect,
               COALESCE(l.active_status, 'New Lead') as active_status,
               l.source, u.name AS counselor_name, l.created_at
        FROM leads l
        LEFT JOIN users u ON l.assigned_counselor_id = u.id
        WHERE l.is_archived = 0
        ORDER BY l.id DESC
    ");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        fputcsv($output, array_values($row));
    }
}

fclose($output);
exit;
