<?php
/**
 * Lead Profile Redirect
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/auth.php';

require_login();
$leadId = (int)($_GET['id'] ?? 0);
redirect($leadId > 0 ? 'leads/view.php?id=' . $leadId : 'leads/index.php');
