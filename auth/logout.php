<?php
// auth/logout.php
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';

if (isLoggedIn()) {
    logActivity('logout', 'User logout');
}

session_destroy();
header('Location: ' . BASE_URL . '/auth/login.php');
exit;
