<?php
session_start();
require_once __DIR__ . '/../config/db.php';
?><!DOCTYPE html>
<html lang="id">
<head><meta charset="UTF-8"><title>Akses Ditolak</title>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css"></head>
<body style="display:flex;align-items:center;justify-content:center;min-height:100vh;background:var(--bg)">
<div style="text-align:center;padding:40px">
    <div style="font-size:4rem">🚫</div>
    <h2 style="margin:16px 0 8px">Akses Ditolak</h2>
    <p style="color:#64748b">Anda tidak memiliki izin untuk mengakses halaman ini.</p>
    <a href="javascript:history.back()" class="btn btn-primary" style="margin-top:20px">← Kembali</a>
</div>
</body>
</html>
