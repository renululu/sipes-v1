<?php
// includes/helpers.php - Fungsi bantu

function sanitize($data) {
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

function formatTanggal($date) {
    if (!$date) return '-';
    $bulan = ['', 'Januari','Februari','Maret','April','Mei','Juni',
              'Juli','Agustus','September','Oktober','November','Desember'];
    $d = explode('-', $date);
    return $d[2] . ' ' . $bulan[(int)$d[1]] . ' ' . $d[0];
}

function statusBadge($status) {
    $map = [
        'pending'    => '<span class="badge badge-warning">Pending</span>',
        'disetujui'  => '<span class="badge badge-success">Disetujui</span>',
        'ditolak'    => '<span class="badge badge-danger">Ditolak</span>',
    ];
    return $map[$status] ?? '<span class="badge">-</span>';
}

function jenisIzinLabel($jenis) {
    $map = [
        'sakit'             => 'Sakit',
        'keperluan_keluarga'=> 'Keperluan Keluarga',
        'kegiatan_sekolah'  => 'Kegiatan Sekolah',
        'lainnya'           => 'Lainnya',
    ];
    return $map[$jenis] ?? $jenis;
}

function uploadFile($file, $folder = 'izin') {
    $allowed = ['jpg','jpeg','png','pdf'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    
    if (!in_array($ext, $allowed)) {
        return ['error' => 'Format file tidak diizinkan. Gunakan JPG, PNG, atau PDF.'];
    }
    if ($file['size'] > MAX_FILE_SIZE) {
        return ['error' => 'Ukuran file maksimal 5MB.'];
    }
    
    $dir = UPLOAD_PATH . $folder . '/';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    
    $filename = uniqid() . '_' . time() . '.' . $ext;
    $target = $dir . $filename;
    
    if (move_uploaded_file($file['tmp_name'], $target)) {
        return ['success' => true, 'filename' => $folder . '/' . $filename];
    }
    return ['error' => 'Gagal mengupload file.'];
}

function flashMessage($type, $msg) {
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}

function getFlash() {
    if (isset($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

function renderFlash() {
    $f = getFlash();
    if (!$f) return '';
    return '<div class="alert alert-' . $f['type'] . '">' . sanitize($f['msg']) . '</div>';
}

function getSiswaByUserId($userId) {
    $db = getDB();
    $stmt = $db->prepare("
        SELECT s.*, k.nama_kelas, u.nama_lengkap, u.email
        FROM siswa s
        JOIN users u ON s.user_id = u.id
        JOIN kelas k ON s.kelas_id = k.id
        WHERE s.user_id = ?
    ");
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}
