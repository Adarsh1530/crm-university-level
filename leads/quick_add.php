<?php
/**
 * Fast Lead Registration Handler - 100% Lead-Only CRM
 * Aligned with Regional Segmentation, Business Completeness, and Phone Cross-Checking.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/auth.php';

require_login();
require_permission('leads', 'add');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('leads/index.php');
}

verify_csrf_token($_POST['csrf_token'] ?? '');

$currentUser = current_user();

$fullName = trim($_POST['full_name'] ?? '');
$rawPhone = trim($_POST['phone'] ?? '');
$businessName = trim($_POST['business_name'] ?? '');
$email = trim($_POST['email'] ?? '');
$regionNumber = trim($_POST['region_number'] ?? 'REG-01');
$mainRegion = trim($_POST['main_region'] ?? 'Central Zone');
$subArea = trim($_POST['sub_area'] ?? ($mainRegion === 'Central Zone' ? 'Downtown Central' : 'Regional Hub'));
$zoneType = trim($_POST['zone_type'] ?? ($mainRegion === 'Central Zone' ? 'Center' : 'Sub-area'));
$prospectivity = trim($_POST['prospectivity'] ?? 'Warm');
$source = trim($_POST['source'] ?? 'Direct Inquiry');
$notes = trim($_POST['notes'] ?? '');
$scheduleNext = trim($_POST['next_followup_date'] ?? '');

$priorityMap = ['Hot' => 'High', 'Warm' => 'Moderate', 'Cold' => 'Low'];
$priority = $priorityMap[$prospectivity] ?? 'Moderate';

// Assignment resolution
if (is_counselor()) {
    $branchId = (int)($currentUser['branch_id'] ?: 1);
    $counselorId = (int)$currentUser['id'];
} else {
    $counselorId = !empty($_POST['counselor_id']) ? (int)$_POST['counselor_id'] : (int)$currentUser['id'];
    $stmtC = $pdo->prepare("SELECT branch_id FROM users WHERE id = ?");
    $stmtC->execute([$counselorId]);
    $branchId = (int)($stmtC->fetchColumn() ?: 1);
}

// Validation
if (empty($fullName) || empty($rawPhone)) {
    set_flash('danger', 'Lead Name and Phone Number are required.');
    redirect($_SERVER['HTTP_REFERER'] ?? base_url('leads/index.php'));
}

$cleanPhone = normalize_phone($rawPhone);
if (strlen($cleanPhone) < 10) {
    set_flash('danger', 'Please enter a valid 10-digit mobile number.');
    redirect($_SERVER['HTTP_REFERER'] ?? base_url('leads/index.php'));
}

// Duplicate Phone Check
$duplicate = check_phone_duplicate($cleanPhone);
if ($duplicate) {
    set_flash('warning', "Duplicate Record: A lead with phone {$cleanPhone} already exists: <a href='" . base_url('leads/view.php?id=' . $duplicate['id']) . "'><strong>" . htmlspecialchars($duplicate['full_name']) . "</strong> (" . htmlspecialchars($duplicate['lead_code']) . ")</a>.");
    redirect(base_url('leads/view.php?id=' . $duplicate['id']));
}

// Generate Lead Code (e.g. LED-2026-0015)
$currentYear = date('Y');
$stmtCount = $pdo->query("SELECT COALESCE(MAX(id), 0) FROM leads");
$seq = (int)$stmtCount->fetchColumn() + 1;
$leadCode = sprintf("LED-%s-%04d", $currentYear, $seq);

$completeness = 60 + (!empty($email) ? 15 : 0) + (!empty($businessName) ? 15 : 0) + (!empty($notes) ? 10 : 0);

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        INSERT INTO leads (
            lead_code, full_name, business_name, email, phone, mobile_number, phone_normalized,
            region_number, main_region, sub_area, zone_type,
            prospectivity, priority, active_status, source, stage, secondary_status,
            record_completeness, is_phone_verified,
            branch_id, assigned_counselor_id, assigned_at,
            notes, created_by, created_at
        ) VALUES (
            ?, ?, ?, ?, ?, ?, ?,
            ?, ?, ?, ?,
            ?, ?, 'New Lead', ?, 'ENQUIRY', 'Active',
            ?, 0,
            ?, ?, NOW(),
            ?, ?, NOW()
        )
    ");
    $stmt->execute([
        $leadCode, $fullName, $businessName ?: null, $email, $cleanPhone, $cleanPhone, $cleanPhone,
        $regionNumber, $mainRegion, $subArea, $zoneType,
        $prospectivity, $priority, $source,
        $completeness,
        $branchId, $counselorId,
        $notes, $currentUser['id']
    ]);
    $leadId = (int)$pdo->lastInsertId();

    // Schedule initial follow-up task if date given
    if (!empty($scheduleNext)) {
        $insTask = $pdo->prepare("
            INSERT INTO followups (
                lead_id, counselor_id, interaction_type, scheduled_date, scheduled_time, status, notes
            ) VALUES (
                ?, ?, 'Initial Call', ?, '10:00:00', 'Pending', ?
            )
        ");
        $insTask->execute([
            $leadId, $counselorId, $scheduleNext,
            $notes ? "Initial discussion: {$notes}" : "First follow-up call scheduled"
        ]);

        $pdo->prepare("UPDATE leads SET next_followup_date = ? WHERE id = ?")->execute([$scheduleNext, $leadId]);
    }

    log_activity($currentUser['id'], $leadId, 'Lead Created', "Quick registered lead: {$fullName} ({$leadCode}) in {$regionNumber} ({$mainRegion}).");

    $pdo->commit();

    set_flash('success', "Lead <strong>" . htmlspecialchars($fullName) . "</strong> ({$leadCode}) successfully captured!");
    redirect(base_url("leads/view.php?id={$leadId}"));

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    set_flash('danger', 'Failed to register lead: ' . htmlspecialchars($e->getMessage()));
    redirect($_SERVER['HTTP_REFERER'] ?? base_url('leads/index.php'));
}
