<?php
// setup_password.php
// ⚠️ HAPUS FILE INI SETELAH DIJALANKAN!
// Akses: http://localhost/sipes/setup_password.php

require_once __DIR__ . '/config/db.php';

$passwords = [
    'admin'      => 'admin123',
    'guru_piket' => 'guru123',
    'siswa01'    => 'siswa123',
    'siswa02'    => 'siswa123',
];

$db = getDB();
$results = [];

foreach ($passwords as $username => $password) {
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $db->prepare("UPDATE users SET password = ? WHERE username = ?");
    $stmt->bind_param('ss', $hash, $username);
    $stmt->execute();
    $results[] = [
        'username' => $username,
        'password' => $password,
        'updated'  => $stmt->affected_rows > 0,
    ];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Setup Password SIPES</title>
<style>
body { font-family: 'Segoe UI', sans-serif; background: #f1f5f9; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; }
.box { background: #fff; border-radius: 12px; box-shadow: 0 4px 24px rgba(0,0,0,.12); padding: 36px; max-width: 500px; width: 100%; }
h2 { color: #1e293b; margin-bottom: 8px; }
p { color: #64748b; font-size: .9rem; margin-bottom: 24px; }
table { width: 100%; border-collapse: collapse; font-size: .9rem; }
th { background: #f8fafc; padding: 10px 12px; text-align: left; color: #64748b; font-weight: 600; border-bottom: 2px solid #e2e8f0; }
td { padding: 10px 12px; border-bottom: 1px solid #f1f5f9; }
.ok  { color: #16a34a; font-weight: 700; }
.err { color: #dc2626; font-weight: 700; }
.warn { background: #fef3c7; border-radius: 8px; padding: 12px 16px; font-size: .85rem; color: #78350f; margin-top: 20px; border-left: 4px solid #d97706; }
.btn { display: inline-block; margin-top: 20px; padding: 10px 24px; background: #2563eb; color: #fff; border-radius: 8px; text-decoration: none; font-weight: 600; }
</style>
</head>
<body>
<div class="box">
    <h2>✅ Setup Password Berhasil</h2>
    <p>Password semua akun telah diperbarui ke database.</p>
    <table>
        <thead><tr><th>Username</th><th>Password Baru</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($results as $r): ?>
            <tr>
                <td><strong><?= htmlspecialchars($r['username']) ?></strong></td>
                <td><code><?= htmlspecialchars($r['password']) ?></code></td>
                <td class="<?= $r['updated'] ? 'ok' : 'err' ?>"><?= $r['updated'] ? '✅ Berhasil' : '❌ Gagal' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <div class="warn">
        ⚠️ <strong>Penting:</strong> Hapus file <code>setup_password.php</code> setelah ini untuk keamanan!
    </div>

    <a href="<?= BASE_URL ?>/auth/login.php" class="btn">🔐 Ke Halaman Login</a>
</div>
</body>
</html>
