<?php
/**
 * Add New Lead - 100% Lead-Only CRM Registration
 * Captures contact verification details, business account info, regional zone, prospectivity tier, and counselor routing.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/auth.php';

require_login();
require_permission('leads', 'add');

$currentUser = current_user();
$pageTitle = 'Add New Lead';
$activePage = 'add_lead';

$branches = $pdo->query("SELECT id, name, city FROM branches WHERE status = 'Active' ORDER BY name ASC")->fetchAll();
$counselors = $pdo->query("
    SELECT u.id, u.name, u.branch_id, r.label AS role_label
    FROM users u
    JOIN roles r ON u.role_id = r.id
    WHERE u.status = 'Active'
    ORDER BY u.name ASC
")->fetchAll();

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
    $priorityMap = ['Hot' => 'High', 'Warm' => 'Moderate', 'Cold' => 'Low'];
    $priority = $priorityMap[$prospectivity] ?? 'Moderate';
    $activeStatus = trim($_POST['active_status'] ?? 'New Lead');
    $source = trim($_POST['source'] ?? 'Direct Inquiry');
    $isLongCycle = isset($_POST['is_long_cycle']) ? 1 : 0;
    $isPhoneVerified = isset($_POST['is_phone_verified']) ? 1 : 0;
    $notes = trim($_POST['notes'] ?? '');

    // Assignment resolution
    if (is_counselor()) {
        $branchId = (int)($currentUser['branch_id'] ?: 1);
        $counselorId = (int)$currentUser['id'];
    } else {
        $branchId = (int)($_POST['branch_id'] ?? ($currentUser['branch_id'] ?: 1));
        $counselorId = (int)($_POST['counselor_id'] ?? $currentUser['id']);
    }

    if (empty($fullName) || empty($rawPhone)) {
        set_flash('danger', 'Please enter Lead Full Name and Mobile Number.');
    } else {
        $cleanPhone = normalize_phone($rawPhone);
        if (strlen($cleanPhone) < 10) {
            set_flash('danger', 'Please provide a valid 10-digit phone number.');
        } else {
            $duplicateLead = check_phone_duplicate($cleanPhone);
            if ($duplicateLead) {
                set_flash('danger', "Duplicate Blocked: An active lead already exists with phone <strong>{$cleanPhone}</strong> (" . htmlspecialchars($duplicateLead['full_name']) . " - " . htmlspecialchars($duplicateLead['lead_code']) . ").");
            } else {
                $currentYear = date('Y');
                $seq = (int)$pdo->query("SELECT COALESCE(MAX(id), 0) FROM leads")->fetchColumn() + 1;
                $leadCode = sprintf("LED-%s-%04d", $currentYear, $seq);

                $completeness = 55
                    + (!empty($email) ? 15 : 0)
                    + (!empty($businessName) ? 15 : 0)
                    + (!empty($city) ? 5 : 0)
                    + ($isPhoneVerified ? 10 : 0);

                try {
                    $pdo->beginTransaction();

                    $stmt = $pdo->prepare("
                        INSERT INTO leads (
                            lead_code, full_name, business_name, email, phone, mobile_number, phone_normalized, alternate_phone, city,
                            region_number, main_region, sub_area, zone_type,
                            is_phone_verified, phone_verified_at, phone_verified_by,
                            record_completeness, active_status, prospectivity, priority, source, stage, secondary_status,
                            is_long_cycle, branch_id, assigned_counselor_id, notes, assigned_at, created_by
                        ) VALUES (
                            ?, ?, ?, ?, ?, ?, ?, ?, ?,
                            ?, ?, ?, ?,
                            ?, " . ($isPhoneVerified ? "NOW()" : "NULL") . ", " . ($isPhoneVerified ? "?" : "NULL") . ",
                            ?, ?, ?, ?, ?, 'ENQUIRY', 'Active',
                            ?, ?, ?, ?, NOW(), ?
                        )
                    ");

                    $execParams = [
                        $leadCode, $fullName, $businessName ?: null, $email, $cleanPhone, $cleanPhone, $cleanPhone, $alternatePhone, $city,
                        $regionNumber, $mainRegion, $subArea, $zoneType,
                        $isPhoneVerified
                    ];
                    if ($isPhoneVerified) {
                        $execParams[] = $currentUser['id'];
                    }
                    array_push(
                        $execParams,
                        $completeness, $activeStatus, $prospectivity, $priority, $source,
                        $isLongCycle, $branchId, $counselorId, $notes, $currentUser['id']
                    );

                    $stmt->execute($execParams);
                    $newLeadId = $pdo->lastInsertId();

                    if ($counselorId !== (int)$currentUser['id']) {
                        $notifStmt = $pdo->prepare("
                            INSERT INTO notifications (user_id, title, message, link, status)
                            VALUES (?, 'New Lead Assigned to You', ?, ?, 'Not Attended')
                        ");
                        $notifStmt->execute([
                            $counselorId,
                            "Lead {$fullName} ({$regionNumber}) has been registered and routed to your worklist.",
                            "leads/view.php?id={$newLeadId}"
                        ]);
                    }

                    log_activity(
                        $currentUser['id'],
                        $newLeadId,
                        'Lead Created',
                        "Lead {$fullName} ({$cleanPhone}) registered as {$leadCode} in {$regionNumber} ({$mainRegion})."
                    );

                    $pdo->commit();
                    set_flash('success', "Lead <strong>" . htmlspecialchars($fullName) . "</strong> registered successfully with ID <strong>{$leadCode}</strong>.");
                    redirect('leads/view.php?id=' . $newLeadId);
                } catch (Exception $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    set_flash('danger', 'Error saving lead: ' . htmlspecialchars($e->getMessage()));
                }
            }
        }
    }
}

include __DIR__ . '/../includes/header.php';
?>

<div class="page-header" style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:1.5rem; flex-wrap:wrap; gap:1rem;">
  <div>
    <h1 style="font-size:1.5rem; font-weight:800; color:var(--text-heading); margin:0 0 0.35rem 0;">Register New Lead</h1>
    <p style="font-size:0.875rem; color:var(--text-muted); margin:0;">
      Capture lead contact details, business account profile, regional zone allocation, prospectivity tier, and counselor routing.
    </p>
  </div>
  <div style="display:flex; gap:0.5rem; align-items:center;">
    <button type="button" onclick="openQuickLeadModal()" class="btn btn-primary btn-sm" style="background:#7008E7; border-color:#7008E7;">
      <i class="fa-solid fa-bolt"></i> 1-Click Fast Add
    </button>
    <a href="<?= base_url('leads/index.php') ?>" class="btn btn-secondary btn-sm">
      <i class="fa-solid fa-arrow-left"></i> Back to Leads Directory
    </a>
  </div>
</div>

<form method="POST" action="<?= base_url('leads/add.php') ?>">
  <?= csrf_field() ?>

  <div class="card" style="margin-bottom:1.5rem; padding:1.75rem; border:1px solid rgba(89,85,209,0.2); box-shadow:0 4px 14px rgba(89,85,209,0.06);">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1.25rem; border-bottom:1px solid var(--border-color); padding-bottom:0.75rem;">
      <h3 style="font-size:1.15rem; font-weight:800; color:var(--text-heading); margin:0; display:flex; align-items:center; gap:0.5rem;">
        <i class="fa-solid fa-user-plus" style="color:var(--primary);"></i> Lead Contact, Business & Regional Details
      </h3>
      <span class="badge badge-primary" style="font-size:0.72rem; padding:3px 8px;">Lead Registration</span>
    </div>

    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:1.25rem;">
      <!-- Mobile Number -->
      <div class="form-group">
        <label class="form-label" style="font-weight:700;">Mobile Number <span style="color:red;">*</span></label>
        <div style="position:relative;">
          <input type="tel" id="leadAddPhone" name="phone" class="form-control" placeholder="e.g. 8787946896" required value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>" oninput="checkLeadPhoneDuplicate(this.value, 'leadAddPhoneFeedback', 'btn-save-lead-details')">
          <i class="fa-solid fa-phone" style="position:absolute; right:12px; top:50%; transform:translateY(-50%); color:var(--text-light);"></i>
        </div>
        <div id="leadAddPhoneFeedback" style="display:none; margin-top:6px; font-size:0.8rem;"></div>
        <small style="font-size:0.72rem; color:var(--text-muted);">Cross-checked against active lead records for uniqueness.</small>
      </div>

      <!-- Full Name -->
      <div class="form-group">
        <label class="form-label" style="font-weight:700;">Lead Full Name <span style="color:red;">*</span></label>
        <input type="text" name="full_name" class="form-control" placeholder="e.g. Rahul Nair" required value="<?= htmlspecialchars($_POST['full_name'] ?? '') ?>">
      </div>

      <!-- Business / Account Name -->
      <div class="form-group">
        <label class="form-label" style="font-weight:700;">Owner / Business Account Name</label>
        <input type="text" name="business_name" class="form-control" placeholder="e.g. Nair Global Enterprises" value="<?= htmlspecialchars($_POST['business_name'] ?? '') ?>">
      </div>

      <!-- Email Address -->
      <div class="form-group">
        <label class="form-label" style="font-weight:600;">Email Address</label>
        <input type="email" name="email" class="form-control" placeholder="lead@example.com" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
      </div>

      <!-- Secondary Phone -->
      <div class="form-group">
        <label class="form-label" style="font-weight:600;">Secondary / Alternate Phone</label>
        <input type="text" name="alternate_phone" class="form-control" placeholder="e.g. 0495-2345678" value="<?= htmlspecialchars($_POST['alternate_phone'] ?? '') ?>">
      </div>

      <!-- Region Number -->
      <div class="form-group">
        <label class="form-label" style="font-weight:700;">Region Identifier <span style="color:red;">*</span></label>
        <select name="region_number" class="form-control" required>
          <option value="REG-01">REG-01 (Central Hub)</option>
          <option value="REG-02">REG-02 (High Street Commercial)</option>
          <option value="REG-03">REG-03 (North Corridor)</option>
          <option value="REG-04">REG-04 (South / Outer Zone)</option>
        </select>
      </div>

      <!-- Main Region -->
      <div class="form-group">
        <label class="form-label" style="font-weight:700;">Main Region <span style="color:red;">*</span></label>
        <select name="main_region" class="form-control" required>
          <option value="Central Zone" selected>Central Zone (High Density)</option>
          <option value="North Zone">North Zone</option>
          <option value="South Zone">South Zone</option>
          <option value="West Zone">West Zone</option>
        </select>
      </div>

      <!-- Sub-area -->
      <div class="form-group">
        <label class="form-label" style="font-weight:600;">Sub-Area / Locality</label>
        <input type="text" name="sub_area" class="form-control" placeholder="e.g. Downtown Central" value="<?= htmlspecialchars($_POST['sub_area'] ?? 'Downtown Central') ?>">
      </div>

      <!-- Zone Type -->
      <div class="form-group">
        <label class="form-label" style="font-weight:700;">Geographic Zone Type <span style="color:red;">*</span></label>
        <select name="zone_type" class="form-control" required>
          <option value="Center" selected>Center (High Prospectivity)</option>
          <option value="Sub-area">Sub-area</option>
          <option value="Outer Zone">Outer Zone (Regional Expansion)</option>
        </select>
      </div>

      <!-- Prospectivity Level -->
      <div class="form-group">
        <label class="form-label" style="font-weight:700;">Prospectivity Tier <span style="color:red;">*</span></label>
        <select name="prospectivity" class="form-control" required>
          <option value="Hot">🔥 Hot (High Prospectivity)</option>
          <option value="Warm" selected>⚡ Warm (Moderate)</option>
          <option value="Cold">💤 Cold (Low / Awaiting)</option>
        </select>
      </div>

      <!-- Active Status -->
      <div class="form-group">
        <label class="form-label" style="font-weight:700;">Active Status</label>
        <select name="active_status" class="form-control">
          <option value="New Lead" selected>New Lead</option>
          <option value="Call In Progress">Call In Progress</option>
          <option value="Contacted">Contacted</option>
          <option value="Follow-up Scheduled">Follow-up Scheduled</option>
          <option value="Prospect Qualified">Prospect Qualified</option>
          <option value="Escalated to Counselor">Escalated to Counselor</option>
        </select>
      </div>

      <!-- Lead Source -->
      <div class="form-group">
        <label class="form-label" style="font-weight:700;">Lead Ingestion Source</label>
        <select name="source" class="form-control">
          <option value="Social Media (Meta Ads)">Social Media (Meta Ads)</option>
          <option value="Social Media (Instagram)">Social Media (Instagram)</option>
          <option value="Social Media (Google Ads)">Social Media (Google Ads)</option>
          <option value="Social Media (TikTok Ads)">Social Media (TikTok Ads)</option>
          <option value="Direct Inquiry">Direct Inquiry / Inbound Call</option>
          <option value="Referral">Partner / Client Referral</option>
        </select>
      </div>

      <!-- City / Location -->
      <div class="form-group">
        <label class="form-label" style="font-weight:600;">City / Address</label>
        <input type="text" name="city" class="form-control" placeholder="e.g. Kochi / Central Hub" value="<?= htmlspecialchars($_POST['city'] ?? '') ?>">
      </div>

      <!-- Branch / Hub -->
      <?php if (is_super_admin()): ?>
        <div class="form-group">
          <label class="form-label" style="font-weight:700;">Assigned Hub</label>
          <select name="branch_id" class="form-control">
            <?php foreach ($branches as $b): ?>
              <option value="<?= $b['id'] ?>"><?= htmlspecialchars($b['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>

      <!-- Assigned Counselor -->
      <div class="form-group">
        <label class="form-label" style="font-weight:700;">Assign To Counselor / Agent <span style="color:red;">*</span></label>
        <?php if (is_counselor()): ?>
          <input type="hidden" name="counselor_id" value="<?= $currentUser['id'] ?>">
          <input type="text" class="form-control" value="<?= htmlspecialchars($currentUser['name']) ?> (You)" disabled style="background:#f1f5f9;">
        <?php else: ?>
          <select name="counselor_id" class="form-control" required>
            <?php foreach ($counselors as $c): ?>
              <option value="<?= $c['id'] ?>" <?= ($c['id'] == 3) ? 'selected' : '' ?>>
                <?= htmlspecialchars($c['name']) ?> (<?= htmlspecialchars($c['role_label'] ?? 'Staff') ?>)
              </option>
            <?php endforeach; ?>
          </select>
        <?php endif; ?>
      </div>
    </div>

    <!-- Verification & Lifecycle Flags -->
    <div style="display:grid; grid-template-columns:1fr 1fr; gap:1.25rem; margin-top:1.25rem; padding-top:1.25rem; border-top:1px solid var(--border-color);">
      <div style="background:var(--bg-subtle); border-radius:10px; padding:1rem; border:1px solid var(--border-color);">
        <label style="display:flex; align-items:center; gap:0.5rem; font-weight:700; cursor:pointer; color:var(--text-heading);">
          <input type="checkbox" name="is_phone_verified" value="1">
          <span>Phone Number Cross-Checked & Verified</span>
        </label>
        <small style="font-size:0.75rem; color:var(--text-muted); display:block; margin-top:4px;">Check if you already verified the digits aloud with the contact.</small>
      </div>

      <div style="background:var(--bg-subtle); border-radius:10px; padding:1rem; border:1px solid var(--border-color);">
        <label style="display:flex; align-items:center; gap:0.5rem; font-weight:700; cursor:pointer; color:var(--text-heading);">
          <input type="checkbox" name="is_long_cycle" value="1">
          <span>Long-Cycle Follow-Up Lead</span>
        </label>
        <small style="font-size:0.75rem; color:var(--text-muted); display:block; margin-top:4px;">Flag prospects requiring prolonged multi-week nurturing.</small>
      </div>
    </div>

    <!-- Notes -->
    <div class="form-group" style="margin-top:1.25rem;">
      <label class="form-label" style="font-weight:700;">Initial Lead Remarks & Call Notes</label>
      <textarea name="notes" class="form-control" rows="3" placeholder="Summary of initial inquiry, business needs, or next follow-up plan..."></textarea>
    </div>

    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:1rem; border-top:1px solid var(--border-color); padding-top:1.25rem; margin-top:1.25rem;">
      <a href="<?= base_url('leads/index.php') ?>" class="btn btn-secondary">
        <i class="fa-solid fa-times"></i> Cancel
      </a>
      <button type="submit" id="btn-save-lead-details" class="btn btn-primary btn-lg" style="padding:0.65rem 2rem; font-weight:700;">
        <i class="fa-solid fa-check"></i> Save Lead Record
      </button>
    </div>
  </div>
</form>

<?php include __DIR__ . '/../includes/footer.php'; ?>
