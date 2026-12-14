<?php
/**
 * Lead Analytics & Pipeline Reports - 100% Lead-Only CRM
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/auth.php';

require_login();
require_permission('reports', 'view');

$currentUser = current_user();
$pageTitle = 'Lead Pipeline Analytics';
$activePage = 'reports';

$activeReport = $_GET['report'] ?? 'leads'; // leads, regions, counselors
if (!in_array($activeReport, ['leads', 'regions', 'counselors'])) {
    $activeReport = 'leads';
}
$range = $_GET['range'] ?? 'month';

$dateFilter = match($range) {
    'week' => "AND l.created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)",
    'month' => "AND l.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)",
    'fy' => "AND l.created_at >= DATE_FORMAT(CURDATE(), '%Y-04-01')",
    default => ""
};

$scopeClause = get_crm_scope_clause('l', 'assigned_counselor_id', 'branch_id');

// CSV Export
if (isset($_GET['export']) && $_GET['export'] == 'csv') {
    if (!can('reports', 'export')) {
        set_flash('danger', 'Access Denied: You cannot export reports.');
        redirect('reports/index.php');
    }

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="wisgrad_lead_' . $activeReport . '_report_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');

    if ($activeReport === 'regions') {
        fputcsv($out, ['Main Region', 'Total Leads', 'Center Zone Leads', 'Hot Prospectivity', 'Verified Phones', 'Qualified / Converted']);
        $rRows = $pdo->query("
            SELECT COALESCE(l.main_region, 'Central Zone') as main_region,
                   COUNT(l.id) as total_leads,
                   SUM(CASE WHEN l.zone_type = 'Center' THEN 1 ELSE 0 END) as center_leads,
                   SUM(CASE WHEN l.prospectivity = 'Hot' THEN 1 ELSE 0 END) as hot_leads,
                   SUM(CASE WHEN l.is_phone_verified = 1 THEN 1 ELSE 0 END) as verified_phones,
                   SUM(CASE WHEN l.active_status IN ('Prospect Qualified', 'Converted') THEN 1 ELSE 0 END) as qualified_leads
            FROM leads l
            WHERE l.is_archived = 0 AND {$scopeClause} {$dateFilter}
            GROUP BY main_region
            ORDER BY total_leads DESC
        ")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rRows as $rr) fputcsv($out, $rr);

    } elseif ($activeReport === 'counselors') {
        fputcsv($out, ['Staff Name', 'Role', 'Assigned Leads', 'Total Follow-ups', 'Verified Phones', 'Qualified Leads', 'Qualification Rate %']);
        $cRows = $pdo->query("
            SELECT u.name, r.label as role_label,
                   COUNT(l.id) as caseload,
                   COALESCE(SUM(l.followup_count), 0) as total_followups,
                   SUM(CASE WHEN l.is_phone_verified = 1 THEN 1 ELSE 0 END) as verified_count,
                   SUM(CASE WHEN l.active_status IN ('Prospect Qualified', 'Converted') THEN 1 ELSE 0 END) as qualified_count,
                   ROUND((SUM(CASE WHEN l.active_status IN ('Prospect Qualified', 'Converted') THEN 1 ELSE 0 END) / NULLIF(COUNT(l.id), 0)) * 100, 1) as conv_rate
            FROM users u
            JOIN roles r ON u.role_id = r.id
            LEFT JOIN leads l ON u.id = l.assigned_counselor_id AND l.is_archived = 0 {$dateFilter}
            WHERE u.status = 'Active'
            GROUP BY u.id, u.name, r.label
            ORDER BY caseload DESC
        ")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($cRows as $cr) fputcsv($out, $cr);

    } else {
        fputcsv($out, ['Lead Channel Source', 'Total Leads', 'Hot Leads', 'Verified Phones', 'Qualified / Converted', 'Qualification Rate %']);
        $sRows = $pdo->query("
            SELECT COALESCE(l.source, 'Direct Inquiry') as source,
                   COUNT(l.id) as total_leads,
                   SUM(CASE WHEN l.prospectivity = 'Hot' THEN 1 ELSE 0 END) as hot_leads,
                   SUM(CASE WHEN l.is_phone_verified = 1 THEN 1 ELSE 0 END) as verified_leads,
                   SUM(CASE WHEN l.active_status IN ('Prospect Qualified', 'Converted') THEN 1 ELSE 0 END) as qualified_leads,
                   ROUND((SUM(CASE WHEN l.active_status IN ('Prospect Qualified', 'Converted') THEN 1 ELSE 0 END) / NULLIF(COUNT(l.id), 0)) * 100, 1) as yield_rate
            FROM leads l
            WHERE l.is_archived = 0 AND {$scopeClause} {$dateFilter}
            GROUP BY l.source
            ORDER BY total_leads DESC
        ")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($sRows as $sr) fputcsv($out, $sr);
    }
    fclose($out);
    exit;
}

// 1. Lead Source Analytics
$sourceStats = $pdo->query("
    SELECT COALESCE(l.source, 'Direct Inquiry') as source,
           COUNT(l.id) as total_leads,
           SUM(CASE WHEN l.prospectivity = 'Hot' THEN 1 ELSE 0 END) as hot_count,
           SUM(CASE WHEN l.is_phone_verified = 1 THEN 1 ELSE 0 END) as verified_count,
           SUM(CASE WHEN l.active_status IN ('Prospect Qualified', 'Converted') THEN 1 ELSE 0 END) as qualified_count,
           ROUND((SUM(CASE WHEN l.active_status IN ('Prospect Qualified', 'Converted') THEN 1 ELSE 0 END) / NULLIF(COUNT(l.id), 0)) * 100, 1) as conv_pct
    FROM leads l
    WHERE l.is_archived = 0 AND {$scopeClause} {$dateFilter}
    GROUP BY l.source
    ORDER BY total_leads DESC
")->fetchAll();

// 2. Regional Zone Analytics
$regionStats = $pdo->query("
    SELECT COALESCE(l.main_region, 'Central Zone') as main_region,
           COUNT(l.id) as total_leads,
           SUM(CASE WHEN l.zone_type = 'Center' THEN 1 ELSE 0 END) as center_count,
           SUM(CASE WHEN l.zone_type != 'Center' THEN 1 ELSE 0 END) as outer_count,
           SUM(CASE WHEN l.prospectivity = 'Hot' THEN 1 ELSE 0 END) as hot_count,
           SUM(CASE WHEN l.is_phone_verified = 1 THEN 1 ELSE 0 END) as verified_count,
           SUM(CASE WHEN l.active_status IN ('Prospect Qualified', 'Converted') THEN 1 ELSE 0 END) as qualified_count
    FROM leads l
    WHERE l.is_archived = 0 AND {$scopeClause} {$dateFilter}
    GROUP BY main_region
    ORDER BY total_leads DESC
")->fetchAll();

// 3. Counselor Lead Pipeline
$counselorStats = $pdo->query("
    SELECT u.name as counselor_name, r.label as role_label,
           COUNT(l.id) as active_caseload,
           COALESCE(SUM(l.followup_count), 0) as total_followups,
           SUM(CASE WHEN l.is_phone_verified = 1 THEN 1 ELSE 0 END) as verified_phones,
           SUM(CASE WHEN l.active_status IN ('Prospect Qualified', 'Converted') THEN 1 ELSE 0 END) as qualified_leads,
           ROUND((SUM(CASE WHEN l.active_status IN ('Prospect Qualified', 'Converted') THEN 1 ELSE 0 END) / NULLIF(COUNT(l.id), 0)) * 100, 1) as conversion_rate
    FROM users u
    JOIN roles r ON u.role_id = r.id
    LEFT JOIN leads l ON u.id = l.assigned_counselor_id AND l.is_archived = 0 {$dateFilter}
    WHERE u.status = 'Active'
    GROUP BY u.id, u.name, r.label
    ORDER BY active_caseload DESC
")->fetchAll();

$chartLabels = array_column($sourceStats, 'source');
$chartLeadCounts = array_column($sourceStats, 'total_leads');
$chartQualifiedCounts = array_column($sourceStats, 'qualified_count');

include __DIR__ . '/../includes/header.php';
?>

<div class="page-header" style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:1.5rem; flex-wrap:wrap; gap:1rem;">
  <div>
    <h1 style="font-size:1.5rem; font-weight:800; color:var(--text-heading); margin:0 0 0.35rem 0;">Lead Pipeline Reports & Analytics</h1>
    <p style="font-size:0.875rem; color:var(--text-muted); margin:0;">
      Social media lead ingestion yields, regional zone density metrics, phone verification compliance, and counselor caseloads.
    </p>
  </div>
  <div style="display:flex; gap:0.5rem; align-items:center;">
    <div style="background:#e2e8f0; border-radius:8px; padding:3px; display:flex;">
      <a href="<?= base_url('reports/index.php?report=' . $activeReport . '&range=week') ?>" class="btn btn-sm <?= $range === 'week' ? 'btn-primary' : 'btn-ghost' ?>" style="padding:0.35rem 0.75rem; border-radius:6px; font-size:0.75rem;">This Week</a>
      <a href="<?= base_url('reports/index.php?report=' . $activeReport . '&range=month') ?>" class="btn btn-sm <?= $range === 'month' ? 'btn-primary' : 'btn-ghost' ?>" style="padding:0.35rem 0.75rem; border-radius:6px; font-size:0.75rem;">This Month</a>
      <a href="<?= base_url('reports/index.php?report=' . $activeReport . '&range=fy') ?>" class="btn btn-sm <?= $range === 'fy' ? 'btn-primary' : 'btn-ghost' ?>" style="padding:0.35rem 0.75rem; border-radius:6px; font-size:0.75rem;">This FY</a>
      <a href="<?= base_url('reports/index.php?report=' . $activeReport . '&range=all') ?>" class="btn btn-sm <?= $range === 'all' ? 'btn-primary' : 'btn-ghost' ?>" style="padding:0.35rem 0.75rem; border-radius:6px; font-size:0.75rem;">All Time</a>
    </div>

    <?php if (can('reports', 'export')): ?>
      <a href="<?= base_url('reports/index.php?report=' . $activeReport . '&range=' . $range . '&export=csv') ?>" class="btn btn-secondary btn-sm">
        <i class="fa-solid fa-file-csv"></i> Export CSV
      </a>
    <?php endif; ?>
  </div>
</div>

<!-- 3 Lead-Only Report Tabs -->
<div style="display:flex; gap:0.5rem; margin-bottom:1.5rem; overflow-x:auto;">
  <a href="<?= base_url('reports/index.php?report=leads&range=' . $range) ?>" class="btn <?= $activeReport === 'leads' ? 'btn-primary' : 'btn-secondary' ?>" style="font-size:0.85rem; padding:0.45rem 1rem;">
    <i class="fa-solid fa-bullseye"></i> Lead Source Yields
  </a>
  <a href="<?= base_url('reports/index.php?report=regions&range=' . $range) ?>" class="btn <?= $activeReport === 'regions' ? 'btn-primary' : 'btn-secondary' ?>" style="font-size:0.85rem; padding:0.45rem 1rem;">
    <i class="fa-solid fa-map-location-dot"></i> Regional Zone Performance
  </a>
  <a href="<?= base_url('reports/index.php?report=counselors&range=' . $range) ?>" class="btn <?= $activeReport === 'counselors' ? 'btn-primary' : 'btn-secondary' ?>" style="font-size:0.85rem; padding:0.45rem 1rem;">
    <i class="fa-solid fa-chart-line"></i> Counselor Lead Pipeline
  </a>
</div>

<?php if ($activeReport === 'leads'): ?>
  <div style="display:grid; grid-template-columns:1fr 1fr; gap:1.5rem; margin-bottom:1.5rem; align-items:start;">
    <div class="card" style="padding:1.5rem;">
      <h3 style="font-size:1.05rem; font-weight:700; color:var(--text-heading); margin:0 0 1rem 0;">Lead Ingestion Channels</h3>
      <div style="height:260px;">
        <canvas id="leadsChart"></canvas>
      </div>
    </div>
    <div class="card" style="padding:1.5rem;">
      <h3 style="font-size:1.05rem; font-weight:700; color:var(--text-heading); margin:0 0 1rem 0;">Qualification Summary</h3>
      <div style="display:flex; flex-direction:column; gap:0.75rem; font-size:0.85rem;">
        <?php foreach ($sourceStats as $ss): ?>
          <div style="display:flex; justify-content:space-between; align-items:center; padding:0.6rem 0.85rem; background:var(--bg-subtle); border-radius:6px;">
            <div>
              <strong><?= htmlspecialchars($ss['source']) ?></strong>
              <div style="font-size:0.72rem; color:var(--text-muted);"><?= (int)$ss['total_leads'] ?> leads ingested</div>
            </div>
            <div style="text-align:right;">
              <span class="badge badge-success" style="font-weight:700; font-size:0.75rem;"><?= $ss['conv_pct'] ?>% Qualified</span>
              <div style="font-size:0.72rem; color:var(--text-muted); margin-top:2px;"><?= (int)$ss['qualified_count'] ?> qualified</div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="table-responsive">
      <table class="data-table">
        <thead>
          <tr>
            <th>Source Channel</th>
            <th>Total Leads</th>
            <th>Hot Leads</th>
            <th>Verified Phones</th>
            <th>Qualified Leads</th>
            <th>Qualification Rate</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($sourceStats as $row): ?>
            <tr>
              <td><strong><?= htmlspecialchars($row['source']) ?></strong></td>
              <td style="font-weight:700;"><?= (int)$row['total_leads'] ?></td>
              <td><span class="badge badge-danger"><?= (int)$row['hot_count'] ?> Hot</span></td>
              <td><span class="badge badge-success"><?= (int)$row['verified_count'] ?> Verified</span></td>
              <td style="font-weight:700; color:var(--primary);"><?= (int)$row['qualified_count'] ?></td>
              <td><span class="badge badge-primary"><?= $row['conv_pct'] ?>%</span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <script>
  document.addEventListener('DOMContentLoaded', function() {
    new Chart(document.getElementById('leadsChart'), {
      type: 'bar',
      data: {
        labels: <?= json_encode($chartLabels) ?>,
        datasets: [
          { label: 'Total Leads', data: <?= json_encode($chartLeadCounts) ?>, backgroundColor: '#5955D1' },
          { label: 'Qualified Leads', data: <?= json_encode($chartQualifiedCounts) ?>, backgroundColor: '#10b981' }
        ]
      },
      options: { responsive: true, maintainAspectRatio: false }
    });
  });
  </script>

<?php elseif ($activeReport === 'regions'): ?>
  <div class="card">
    <div class="table-responsive">
      <table class="data-table">
        <thead>
          <tr>
            <th>Main Region</th>
            <th>Total Leads</th>
            <th>Center Zone (High Density)</th>
            <th>Sub-Area / Outer Zone</th>
            <th>Hot Prospectivity</th>
            <th>Phone Verified</th>
            <th>Qualified Leads</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($regionStats as $rs): ?>
            <tr>
              <td><strong><?= htmlspecialchars($rs['main_region']) ?></strong></td>
              <td style="font-weight:700;"><?= (int)$rs['total_leads'] ?></td>
              <td><span class="badge badge-primary"><?= (int)$rs['center_count'] ?> Center</span></td>
              <td><?= (int)$rs['outer_count'] ?></td>
              <td><span class="badge badge-danger"><?= (int)$rs['hot_count'] ?> Hot</span></td>
              <td><span class="badge badge-success"><?= (int)$rs['verified_count'] ?> Verified</span></td>
              <td style="font-weight:700; color:#15803d;"><?= (int)$rs['qualified_count'] ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

<?php elseif ($activeReport === 'counselors'): ?>
  <div class="card">
    <div class="table-responsive">
      <table class="data-table">
        <thead>
          <tr>
            <th>Team Member</th>
            <th>Role</th>
            <th>Assigned Leads</th>
            <th>Follow-up Logs</th>
            <th>Phone Verified</th>
            <th>Qualified Leads</th>
            <th>Qualification Rate</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($counselorStats as $cs): ?>
            <tr>
              <td><strong><?= htmlspecialchars($cs['counselor_name']) ?></strong></td>
              <td><span class="badge badge-secondary"><?= htmlspecialchars($cs['role_label']) ?></span></td>
              <td style="font-weight:700;"><?= (int)$cs['active_caseload'] ?> leads</td>
              <td><?= (int)$cs['total_followups'] ?></td>
              <td><span class="badge badge-success"><?= (int)$cs['verified_phones'] ?></span></td>
              <td style="font-weight:700; color:#15803d;"><?= (int)$cs['qualified_leads'] ?></td>
              <td><span class="badge badge-primary"><?= $cs['conversion_rate'] ?>%</span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
