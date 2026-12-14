<?php
/**
 * Redirect Legacy Customers Directory to 100% Lead-Only Leads Directory
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/auth.php';

require_login();
redirect('leads/index.php');
