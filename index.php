<?php
// index.php - Entry point
session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth_guard.php';

if (isLoggedIn()) {
    redirectByRole();
} else {
    header('Location: ' . BASE_URL . '/views/landing.php');
    exit;
}
