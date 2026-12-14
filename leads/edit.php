<?php
/**
 * Edit Lead Record - 100% Lead-Only CRM
 * Updates contact details, phone verification, business account completeness, regional segmentation, and lead status.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/auth.php';

require_login();
require_permission('leads', 'edit');

$leadId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$currentUser = current_user();

if ($leadId <= 0 || !can_access_lead($leadId)) {
    set_flash('danger', 'Access Denied: You cannot modify this lead record.');
    redirect('leads/index.php');
}

$stmt = $pdo->prepare("SELECT * FROM leads WHERE id = ? LIMIT 1");
$stmt->execute([$leadId]);
$lead = $stmt->fetch();

if (!$lead) {
    set_flash('danger', 'Lead record not found.');
    redirect('leads/index.php');
}

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token($_POST['csrf_token'] ?? '');

    $fullName = trim($_POST['full_name'] ?? '');
    $rawPhone = trim($_POST['phone'] ?? '');
    $alternatePhone = trim($_POST['alternate_phone'] ?? '');
    $businessName = trim($_POST['business_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $city = trim($_POST['city'] ?? '');

    $regionNumber = trim($_POST['region_number'] ?? 'REG-01');
    $mainRegion = trim($_POST['main_region'] ?? 'Central Zone');
    $subArea = trim($_POST['sub_area'] ?? 'Downtown Central');
    $zoneType = trim($_POST['zone_type'] ?? 'Center');

    $prospectivity = trim($_POST['prospectivity'] ?? 'Warm');
    $priorityMap = ['Hot' => 'High', 'Warm' => 'Moderate', 'Cold' => 'Low', 'High' => 'High', 'Moderate' => 'Moderate', 'Low' => 'Low'];
    $priority = $priorityMap[$prospectivity] ?? 'Moderate';
    $activeStatus = trim($_POST['active_status'] ?? 'New Lead');
    $source = trim($_POST['source'] ?? 'Direct Inquiry');
    $isLongCycle = isset($_POST['is_long_cycle']) ? 1 : 0;
    $isPhoneVerified = isset($_POST['is_phone_verified']) ? 1 : 0;
    $notes = trim($_POST['notes'] ?? '');

    $cleanPhone = normalize_phone($rawPhone);
    if (empty($fullName) || strlen($cleanPhone) < 10) {
        set_flash('danger', 'Please enter a valid Full Name and 10-digit Phone Number.');
    } else {
        $dup = check_phone_duplicate($cleanPhone, $leadId);
        if ($dup) {
            set_flash('danger', "Duplicate Blocked: Phone number {$cleanPhone} is already in use by lead " . htmlspecialchars($dup['full_name']) . " ({$dup['lead_code']}).");
        } else {
            $completeness = 55
                + (!empty($email) ? 15 : 0)
                + (!empty($businessName) ? 15 : 0)
                + (!empty($city) ? 5 : 0)
                + ($isPhoneVerified ? 10 : 0);

            try {
                $updSql = "
                    UPDATE leads 
                    SET full_name = ?, business_name = ?, phone = ?, mobile_number = ?, phone_normalized = ?,
                        alternate_phone = ?, email = ?, city = ?,
                        region_number = ?, main_region = ?, sub_area = ?, zone_type = ?,
                        is_phone_verified = ?, record_completeness = ?,
                        active_status = ?, prospectivity = ?, priority = ?, source = ?, is_long_cycle = ?, notes = ?,
                        updated_at = NOW()
                    WHERE id = ?
                ";
                $updStmt = $pdo->prepare($updSql);
                $updStmt->execute([
                    $fullName, $businessName ?: null, $cleanPhone, $cleanPhone, $cleanPhone,
                    $alternatePhone, $email, $city,
                    $regionNumber, $mainRegion, $subArea, $zoneType,
                    $isPhoneVerified, $completeness,
                    $activeStatus, $prospectivity, $priority, $source, $isLongCycle, $notes,
                    $leadId
                ]);

                log_activity($currentUser['id'], $leadId, 'Lead Updated', "Lead details updated for {$fullName} ({$lead['lead_code']}).");
                set_flash('success', "Lead <strong>" . htmlspecialchars($fullName) . "</strong> updated successfully.");
                redirect('leads/view.php?id=' . $leadId);
            } catch (Exception $e) {
                set_flash('danger', 'Error updating lead: ' . htmlspecialchars($e->getMessage()));
            }
        }
    }
}

$pageTitle = 'Edit Lead: ' . $lead['full_name'];
$activePage = 'leads';

include __DIR__ . '/../includes/header.php';
?>

<div class="page-header" style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:1.5rem; flex-wrap:wrap; gap:1rem;">
  <div>
    <h1 style="font-size:1.5rem; font-weight:800; color:var(--text-heading); margin:0 0 0.35rem 0;">Edit Lead Record</h1>
    <p style="font-size:0.875rem; color:var(--text-muted); margin:0;">
      Updating lead profile for <strong><?= htmlspecialchars($lead['full_name']) ?></strong> (<?= htmlspecialchars($lead['lead_code']) ?>).
    </p>
  </div>
  <div>
    <a href="<?= base_url('leads/view.php?id=' . $lead['id']) ?>" class="btn btn-secondary btn-sm">
      <i class="fa-solid fa-arrow-left"></i> Back to Lead Profile
    </a>
  </div>
</div>

<form method="POST" action="<?= base_url('leads/edit.php?id=' . $lead['id']) ?>">
  <?= csrf_field() ?>

  <!-- Contact & Business Information -->
  <div class="card" style="margin-bottom:1.5rem; padding:1.5rem;">
    <h3 style="font-size:1.1rem; font-weight:800; color:var(--text-heading); margin:0 0 1.25rem 0;">
      <i class="fa-solid fa-user" style="color:var(--primary); margin-right:6px;"></i> Contact & Business Account Details
    </h3>
    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:1.25rem;">
      <div class="form-group">
        <label class="form-label" style="font-weight:700;">Full Name <span style="color:red;">*</span></label>
        <input type="text" name="full_name" class="form-control" value="<?= htmlspecialchars($lead['full_name']) ?>" required>
      </div>
      <div class="form-group">
        <label class="form-label" style="font-weight:700;">Mobile Phone <span style="color:red;">*</span></label>
        <input type="text" name="phone" class="form-control" value="<?= htmlspecialchars($lead['phone']) ?>" required>
      </div>
      <div class="form-group">
        <label class="form-label" style="font-weight:700;">Business / Account Name</label>
        <input type="text" name="business_name" class="form-control" value="<?= htmlspecialchars($lead['business_name'] ?? '') ?>" placeholder="e.g. Nair Global Enterprises">
      </div>
      <div class="form-group">
        <label class="form-label">Secondary / Alternate Phone</label>
        <input type="text" name="alternate_phone" class="form-control" value="<?= htmlspecialchars($lead['alternate_phone'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Email Address</label>
        <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($lead['email'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label class="form-label">City / Address</label>
        <input type="text" name="city" class="form-control" value="<?= htmlspecialchars($lead['city'] ?? '') ?>">
      </div>
    </div>
  </div>

  <!-- Regional Segmentation & Lead Status -->
  <div class="card" style="margin-bottom:1.5rem; padding:1.5rem;">
    <h3 style="font-size:1.1rem; font-weight:800; color:var(--text-heading); margin:0 0 1.25rem 0;">
      <i class="fa-solid fa-map-location-dot" style="color:var(--primary); margin-right:6px;"></i> Regional Segmentation & Classification
    </h3>
    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:1.25rem;">
      <div class="form-group">
        <label class="form-label" style="font-weight:700;">Region Identifier</label>
        <select name="region_number" class="form-control">
          <?php foreach (['REG-01', 'REG-02', 'REG-03', 'REG-04'] as $rn): ?>
            <option value="<?= $rn ?>" <?= ($lead['region_number'] ?? 'REG-01') === $rn ? 'selected' : '' ?>><?= $rn ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label" style="font-weight:700;">Main Region</label>
        <select name="main_region" class="form-control">
          <?php foreach (['Central Zone', 'North Zone', 'South Zone', 'West Zone'] as $mr): ?>
            <option value="<?= $mr ?>" <?= ($lead['main_region'] ?? 'Central Zone') === $mr ? 'selected' : '' ?>><?= $mr ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label">Sub-Area</label>
        <input type="text" name="sub_area" class="form-control" value="<?= htmlspecialchars($lead['sub_area'] ?? 'Downtown Central') ?>">
      </div>
      <div class="form-group">
        <label class="form-label" style="font-weight:700;">Zone Type</label>
        <select name="zone_type" class="form-control">
          <?php foreach (['Center', 'Sub-area', 'Outer Zone'] as $zt): ?>
            <option value="<?= $zt ?>" <?= ($lead['zone_type'] ?? 'Center') === $zt ? 'selected' : '' ?>><?= $zt ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label" style="font-weight:700;">Prospectivity</label>
        <?php $curP = $lead['prospectivity'] ?? $lead['priority'] ?? 'Warm'; ?>
        <select name="prospectivity" class="form-control" required>
          <option value="Hot" <?= ($curP === 'Hot' || $curP === 'High') ? 'selected' : '' ?>>🔥 Hot</option>
          <option value="Warm" <?= ($curP === 'Warm' || $curP === 'Moderate') ? 'selected' : '' ?>>⚡ Warm</option>
          <option value="Cold" <?= ($curP === 'Cold' || $curP === 'Low') ? 'selected' : '' ?>>💤 Cold</option>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label" style="font-weight:700;">Active Status</label>
        <select name="active_status" class="form-control">
          <?php foreach (['New Lead', 'Call In Progress', 'Contacted', 'Follow-up Scheduled', 'Prospect Qualified', 'Escalated to Counselor', 'Converted', 'Disqualified'] as $st): ?>
            <option value="<?= $st ?>" <?= ($lead['active_status'] ?? 'New Lead') === $st ? 'selected' : '' ?>><?= $st ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label">Lead Source</label>
        <select name="source" class="form-control">
          <?php foreach (['Social Media (Meta Ads)', 'Social Media (Instagram)', 'Social Media (Google Ads)', 'Social Media (TikTok Ads)', 'Direct Inquiry', 'Referral'] as $s): ?>
            <option value="<?= $s ?>" <?= ($lead['source'] ?? '') === $s ? 'selected' : '' ?>><?= $s ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div style="display:grid; grid-template-columns:1fr 1fr; gap:1.25rem; margin-top:1.25rem; padding-top:1.25rem; border-top:1px solid var(--border-color);">
      <label style="display:flex; align-items:center; gap:0.5rem; font-weight:700; cursor:pointer; color:var(--text-heading);">
        <input type="checkbox" name="is_phone_verified" value="1" <?= !empty($lead['is_phone_verified']) ? 'checked' : '' ?>>
        <span>Phone Number Verified & Cross-Checked</span>
      </label>
      <label style="display:flex; align-items:center; gap:0.5rem; font-weight:700; cursor:pointer; color:var(--text-heading);">
        <input type="checkbox" name="is_long_cycle" value="1" <?= !empty($lead['is_long_cycle']) ? 'checked' : '' ?>>
        <span>Long-Cycle Follow-Up Lead</span>
      </label>
    </div>
  </div>

  <!-- Current Status / Remarks -->
  <div class="card" style="margin-bottom:2rem; padding:1.5rem;">
    <div class="form-group" style="margin-bottom:1.25rem;">
      <label class="form-label" style="font-weight:700;">Current Status / Interaction Notes</label>
      <textarea name="notes" class="form-control" rows="3"><?= htmlspecialchars($lead['notes'] ?? '') ?></textarea>
    </div>

    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:1rem; border-top:1px solid var(--border-color); padding-top:1.25rem;">
      <a href="<?= base_url('leads/view.php?id=' . $lead['id']) ?>" class="btn btn-secondary">
        <i class="fa-solid fa-times"></i> Cancel
      </a>
      <button type="submit" class="btn btn-primary btn-lg" style="padding:0.65rem 2rem; font-weight:700;">
        <i class="fa-solid fa-check"></i> Save Lead Changes
      </button>
    </div>
  </div>
</form>

<?php include __DIR__ . '/../includes/footer.php'; ?>
