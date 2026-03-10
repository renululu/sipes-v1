<?php
// includes/auth_guard.php - Middleware autentikasi

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function requireLogin() {
    if (!isset($_SESSION['user_id'])) {
        header('Location: ' . BASE_URL . '/auth/login.php');
        exit;
    }
}

function requireRole($role) {
    requireLogin();
    if (is_array($role)) {
        if (!in_array($_SESSION['role'], $role)) {
            header('Location: ' . BASE_URL . '/auth/unauthorized.php');
            exit;
        }
    } else {
        if ($_SESSION['role'] !== $role) {
            header('Location: ' . BASE_URL . '/auth/unauthorized.php');
            exit;
        }
    }
}

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function getCurrentUser() {
    return [
        'id'          => $_SESSION['user_id'] ?? null,
        'username'    => $_SESSION['username'] ?? null,
        'nama'        => $_SESSION['nama'] ?? null,
        'role'        => $_SESSION['role'] ?? null,
    ];
}

function logActivity($aksi, $keterangan = '') {
    if (!isset($_SESSION['user_id'])) return;
    $db = getDB();
    $stmt = $db->prepare("INSERT INTO logs (user_id, aksi, keterangan, ip_address) VALUES (?,?,?,?)");
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $stmt->bind_param('isss', $_SESSION['user_id'], $aksi, $keterangan, $ip);
    $stmt->execute();
}

function redirectByRole() {
    switch ($_SESSION['role']) {
        case 'siswa': header('Location: ' . BASE_URL . '/siswa/dashboard.php'); break;
        case 'guru':  header('Location: ' . BASE_URL . '/guru/dashboard.php'); break;
        case 'admin': header('Location: ' . BASE_URL . '/admin/dashboard.php'); break;
    }
    exit;
}
