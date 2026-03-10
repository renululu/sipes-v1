<?php
// includes/header.php - Template header
$user = getCurrentUser();
$role_label = ['siswa' => 'Siswa', 'guru' => 'Guru Piket', 'admin' => 'Admin / BK'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $page_title ?? 'SIPES' ?> - SIPES</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
</head>
<body>
<div class="wrapper">
    <nav class="sidebar">
        <div class="sidebar-brand">
            <h2>🎓 SIPES</h2>
            <small>Perizinan Siswa</small>
        </div>
        <div class="sidebar-user">
            <div class="avatar"><?= strtoupper(substr($user['nama'], 0, 1)) ?></div>
            <div>
                <strong><?= sanitize($user['nama']) ?></strong>
                <small><?= $role_label[$user['role']] ?></small>
            </div>
        </div>
        <ul class="nav-links">
            <?php if ($user['role'] === 'siswa'): ?>
                <li><a href="<?= BASE_URL ?>/siswa/dashboard.php" <?= strpos($_SERVER['PHP_SELF'],'dashboard')!==false?'class="active"':'' ?>>🏠 Dashboard</a></li>
                <li><a href="<?= BASE_URL ?>/siswa/ajukan_izin.php" <?= strpos($_SERVER['PHP_SELF'],'ajukan')!==false?'class="active"':'' ?>>📝 Ajukan Izin</a></li>
                <li><a href="<?= BASE_URL ?>/siswa/riwayat.php" <?= strpos($_SERVER['PHP_SELF'],'riwayat')!==false?'class="active"':'' ?>>📋 Riwayat Izin</a></li>
            <?php elseif ($user['role'] === 'guru'): ?>
                <li><a href="<?= BASE_URL ?>/guru/dashboard.php" <?= strpos($_SERVER['PHP_SELF'],'dashboard')!==false?'class="active"':'' ?>>🏠 Dashboard</a></li>
                <li><a href="<?= BASE_URL ?>/guru/daftar_izin.php" <?= strpos($_SERVER['PHP_SELF'],'daftar')!==false?'class="active"':'' ?>>📋 Daftar Izin</a></li>
                <li><a href="<?= BASE_URL ?>/guru/riwayat.php" <?= strpos($_SERVER['PHP_SELF'],'riwayat')!==false?'class="active"':'' ?>>🕐 Riwayat Proses</a></li>
                <li><a href="<?= BASE_URL ?>/views/landing.php" target="_blank">🌐 Landing Page</a></li>
            <?php elseif ($user['role'] === 'admin'): ?>
                <li><a href="<?= BASE_URL ?>/admin/dashboard.php" <?= strpos($_SERVER['PHP_SELF'],'dashboard')!==false?'class="active"':'' ?>>🏠 Dashboard</a></li>
                <li><a href="<?= BASE_URL ?>/admin/izin.php" <?= strpos($_SERVER['PHP_SELF'],'/admin/izin')!==false?'class="active"':'' ?>>📋 Semua Izin</a></li>
                <li><a href="<?= BASE_URL ?>/admin/siswa.php" <?= strpos($_SERVER['PHP_SELF'],'admin/siswa')!==false?'class="active"':'' ?>>👨‍🎓 Data Siswa</a></li>
                <li><a href="<?= BASE_URL ?>/admin/kelas.php" <?= strpos($_SERVER['PHP_SELF'],'kelas')!==false?'class="active"':'' ?>>🏫 Data Kelas</a></li>
                <li><a href="<?= BASE_URL ?>/admin/laporan.php" <?= strpos($_SERVER['PHP_SELF'],'laporan')!==false?'class="active"':'' ?>>📊 Laporan</a></li>
            <?php endif; ?>
        </ul>
        <div class="sidebar-footer">
            <a href="<?= BASE_URL ?>/auth/logout.php" class="btn-logout">🚪 Logout</a>
        </div>
    </nav>
    <main class="content">
        <div class="topbar">
            <h1><?= $page_title ?? 'Dashboard' ?></h1>
            <span><?= date('l, d F Y') ?></span>
        </div>
        <div class="main-content">
            <?= renderFlash() ?>
