<?php
/**
 * Redirect Legacy Customer View to 100% Lead-Only Lead Profile
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/auth.php';

require_login();
$id = (int)($_GET['id'] ?? 0);
redirect($id > 0 ? 'leads/view.php?id=' . $id : 'leads/index.php');
