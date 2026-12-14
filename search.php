<?php
/**
 * Global Lead & Call Data Search Hub - 100% Lead-Only CRM
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/helpers.php';
require_once __DIR__ . '/includes/auth.php';

require_login();

$pageTitle = 'Global Lead Search';
$activePage = 'search';
$currentUser = current_user();

$q = trim($_GET['q'] ?? '');
$scopeClause = get_crm_scope_clause('l', 'assigned_counselor_id', 'branch_id');

$matchedLeads = [];
$matchedCalls = [];

if (!empty($q)) {
    $wild = "%{$q}%";

    // 1. Search Active Leads
    if (can('leads', 'view')) {
        $lStmt = $pdo->prepare("
            SELECT l.*, b.name as branch_name, u.name as counselor_name
            FROM leads l
            LEFT JOIN branches b ON l.branch_id = b.id
            LEFT JOIN users u ON l.assigned_counselor_id = u.id
            WHERE l.is_archived = 0 AND {$scopeClause}
              AND (l.full_name LIKE ? OR l.lead_code LIKE ? OR l.phone LIKE ? OR l.email LIKE ? OR l.business_name LIKE ? OR l.region_number LIKE ? OR l.main_region LIKE ? OR l.sub_area LIKE ?)
            ORDER BY l.id DESC
            LIMIT 25
        ");
        $lStmt->execute([$wild, $wild, $wild, $wild, $wild, $wild, $wild, $wild]);
        $matchedLeads = $lStmt->fetchAll();
    }

    // 2. Search Linked Call Data Logs
    try {
        $cStmt = $pdo->prepare("
            SELECT c.*, l.full_name, l.lead_code, l.region_number, u.name as caller_name
            FROM call_logs c
            JOIN leads l ON c.lead_id = l.id
            LEFT JOIN users u ON c.caller_id = u.id
            WHERE l.is_archived = 0 AND {$scopeClause}
              AND (c.phone_dialed LIKE ? OR c.notes LIKE ? OR l.full_name LIKE ? OR l.lead_code LIKE ?)
            ORDER BY c.id DESC
            LIMIT 20
        ");
        $cStmt->execute([$wild, $wild, $wild, $wild]);
        $matchedCalls = $cStmt->fetchAll();
    } catch (Exception $ce) {}
}

$totalMatches = count($matchedLeads) + count($matchedCalls);

include __DIR__ . '/includes/header.php';
?>

<div class="page-header" style="margin-bottom:1.5rem;">
  <h1 style="font-size:1.5rem; font-weight:800; color:var(--text-heading); margin:0 0 0.35rem 0;">
    Global Lead & Call Data Search
  </h1>
  <p style="font-size:0.875rem; color:var(--text-muted); margin:0;">
    <?php if (!empty($q)): ?>
      Showing matches for &ldquo;<strong><?= htmlspecialchars($q) ?></strong>&rdquo; (<?= $totalMatches ?> results found).
    <?php else: ?>
      Search across lead records by region identifier (REG-01), lead ID, name, phone number, business account, or call notes.
    <?php endif; ?>
  </p>
</div>

<!-- Search Input Form -->
<div class="card" style="margin-bottom:1.5rem; padding:1.25rem;">
  <form method="GET" action="<?= base_url('search.php') ?>" style="display:flex; gap:0.75rem;">
    <div style="flex:1; position:relative;">
      <input type="text" name="q" class="form-control" placeholder="Search by region (e.g. REG-01), lead ID, name, phone, business..." value="<?= htmlspecialchars($q) ?>" style="padding-left:2.4rem;">
      <i class="fa-solid fa-magnifying-glass" style="position:absolute; left:12px; top:50%; transform:translateY(-50%); color:var(--text-light);"></i>
    </div>
    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
  </form>
</div>

<?php if (!empty($q)): ?>
  <!-- Active Leads Matches -->
  <div class="card" style="margin-bottom:1.5rem; padding:1.5rem;">
    <h3 style="font-size:1.1rem; font-weight:800; color:var(--text-heading); margin:0 0 1rem 0;">
      <i class="fa-solid fa-users-line" style="color:var(--primary); margin-right:6px;"></i> Matching Leads (<?= count($matchedLeads) ?>)
    </h3>
    <?php if (empty($matchedLeads)): ?>
      <p style="color:var(--text-muted); font-size:0.85rem; margin:0;">No matching leads found.</p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="data-table">
          <thead>
            <tr>
              <th>Lead ID & Name</th>
              <th>Business Account</th>
              <th>Contact Phone</th>
              <th>Region & Zone</th>
              <th>Status & Prospectivity</th>
              <th>Counselor</th>
              <th style="text-align:right;">Action</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($matchedLeads as $ml): ?>
              <tr>
                <td>
                  <a href="<?= base_url('leads/view.php?id=' . $ml['id']) ?>" style="font-weight:700; color:var(--text-heading); text-decoration:none;">
                    <?= htmlspecialchars($ml['full_name']) ?>
                  </a>
                  <div style="font-family:monospace; font-size:0.72rem; color:var(--primary);"><?= htmlspecialchars($ml['lead_code']) ?></div>
                </td>
                <td style="font-size:0.825rem;"><?= htmlspecialchars($ml['business_name'] ?: 'Individual') ?></td>
                <td style="font-family:monospace; font-weight:700;"><?= htmlspecialchars($ml['phone']) ?></td>
                <td>
                  <span class="badge" style="background:#334155; color:#fff; font-size:0.7rem;"><?= htmlspecialchars($ml['region_number'] ?? 'REG-01') ?></span>
                  <span style="font-size:0.78rem; color:var(--text-muted); margin-left:4px;"><?= htmlspecialchars($ml['main_region'] ?? 'Central Zone') ?></span>
                </td>
                <td>
                  <span class="badge badge-primary"><?= htmlspecialchars($ml['active_status'] ?? 'New Lead') ?></span>
                  <span class="badge badge-warning"><?= htmlspecialchars($ml['prospectivity'] ?? 'Warm') ?></span>
                </td>
                <td style="font-size:0.825rem;"><?= htmlspecialchars($ml['counselor_name'] ?? 'Unassigned') ?></td>
                <td style="text-align:right;">
                  <a href="<?= base_url('leads/view.php?id=' . $ml['id']) ?>" class="btn btn-secondary btn-sm">Profile &rarr;</a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <!-- Linked Call Data Matches -->
  <div class="card" style="margin-bottom:1.5rem; padding:1.5rem;">
    <h3 style="font-size:1.1rem; font-weight:800; color:var(--text-heading); margin:0 0 1rem 0;">
      <i class="fa-solid fa-phone-volume" style="color:#0284c7; margin-right:6px;"></i> Matching Call Data Logs (<?= count($matchedCalls) ?>)
    </h3>
    <?php if (empty($matchedCalls)): ?>
      <p style="color:var(--text-muted); font-size:0.85rem; margin:0;">No matching call records found.</p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="data-table">
          <thead>
            <tr>
              <th>Date & Time</th>
              <th>Lead</th>
              <th>Phone Dialed</th>
              <th>Direction & Outcome</th>
              <th>Agent</th>
              <th>Call Notes</th>
              <th style="text-align:right;">Action</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($matchedCalls as $mc): ?>
              <tr>
                <td style="font-size:0.78rem; color:var(--text-muted);"><?= date('d M Y, h:i A', strtotime($mc['created_at'])) ?></td>
                <td>
                  <strong><?= htmlspecialchars($mc['full_name']) ?></strong>
                  <div style="font-family:monospace; font-size:0.7rem; color:var(--primary);"><?= htmlspecialchars($mc['lead_code']) ?></div>
                </td>
                <td style="font-family:monospace; font-weight:700;"><?= htmlspecialchars($mc['phone_dialed']) ?></td>
                <td>
                  <span class="badge badge-secondary"><?= htmlspecialchars($mc['call_direction']) ?></span>
                  <span class="badge <?= $mc['call_status'] === 'Connected' ? 'badge-success' : 'badge-warning' ?>"><?= htmlspecialchars($mc['call_status']) ?></span>
                </td>
                <td style="font-size:0.8rem;"><?= htmlspecialchars($mc['caller_name'] ?? 'Agent') ?></td>
                <td style="font-size:0.8rem; max-width:260px;"><?= htmlspecialchars($mc['notes'] ?? '') ?></td>
                <td style="text-align:right;">
                  <a href="<?= base_url('leads/view.php?id=' . $mc['lead_id']) ?>" class="btn btn-secondary btn-sm">Profile &rarr;</a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
