<?php
/**
 * Legacy Invoice Route Disabled — 100% Lead-Only CRM
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/auth.php';

require_login();
$leadId = (int)($_GET['lead_id'] ?? 0);
redirect($leadId > 0 ? 'leads/view.php?id=' . $leadId : 'leads/index.php');
