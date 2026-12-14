<?php
/**
 * Legacy Admissions Stage Updater Disabled — 100% Lead-Only CRM
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/auth.php';

require_login();
redirect('leads/index.php');
