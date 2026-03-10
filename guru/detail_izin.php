<?php
// guru/detail_izin.php
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

requireRole('guru');
$user = getCurrentUser();

$id = (int)($_GET['id'] ?? 0);
if (!$id) { header('Location: ' . BASE_URL . '/guru/daftar_izin.php'); exit; }

$db = getDB();
$stmt = $db->prepare("
    SELECT i.*, s.nis, s.jenis_kelamin, u.nama_lengkap, k.nama_kelas, k.tingkat,
           u2.nama_lengkap AS nama_guru,
           DATE_FORMAT(i.tanggal_mulai,  '%d %b %Y') AS fmt_mulai,
           DATE_FORMAT(i.tanggal_selesai,'%d %b %Y') AS fmt_selesai,
           DATE_FORMAT(i.created_at,     '%d %b %Y, %H:%i') AS fmt_created,
           DATE_FORMAT(i.diproses_pada,  '%d %b %Y, %H:%i') AS fmt_proses,
           DATEDIFF(i.tanggal_selesai, i.tanggal_mulai) + 1 AS durasi
    FROM izin i
    JOIN siswa s ON i.siswa_id = s.id
    JOIN users u ON s.user_id = u.id
    JOIN kelas k ON s.kelas_id = k.id
    LEFT JOIN users u2 ON i.diproses_oleh = u2.id
    WHERE i.id = ?
");
$stmt->bind_param('i', $id);
$stmt->execute();
$iz = $stmt->get_result()->fetch_assoc();

if (!$iz) { die('Data tidak ditemukan.'); }

// ── Proses verifikasi (POST) ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $iz['status'] === 'pending') {
    $aksi    = $_POST['aksi'] ?? '';
    $catatan = trim($_POST['catatan'] ?? '');

    if (in_array($aksi, ['disetujui', 'ditolak'])) {
        $uid = $user['id'];
        $now = date('Y-m-d H:i:s');
        $stmt2 = $db->prepare("UPDATE izin SET status=?, catatan_guru=?, diproses_oleh=?, diproses_pada=? WHERE id=?");
        $stmt2->bind_param('ssisi', $aksi, $catatan, $uid, $now, $id);
        $stmt2->execute();
        logActivity('verifikasi_izin', "Izin #{$id} -> {$aksi}");
        flashMessage('success', 'Izin berhasil ' . ($aksi === 'disetujui' ? 'disetujui.' : 'ditolak.'));
        header('Location: ' . BASE_URL . '/guru/daftar_izin.php');
        exit;
    }
}

// ── Pending count for topbar bell ──
$rPend        = $db->query("SELECT COUNT(*) AS c FROM izin WHERE status = 'pending'");
$pendingCount = (int)$rPend->fetch_assoc()['c'];

// ── Helpers ──
$jenisMap = [
    'sakit'              => ['🤒', 'Sakit',            'jb-sakit'],
    'keperluan_keluarga' => ['👨‍👩‍👧', 'Keperluan Keluarga','jb-keluarga'],
    'kegiatan_sekolah'   => ['🏫', 'Kegiatan Sekolah', 'jb-sekolah'],
    'lainnya'            => ['📌', 'Lainnya',           'jb-lainnya'],
];
[$jIco, $jLbl, $jCls] = $jenisMap[$iz['jenis_izin']] ?? ['📌', 'Lainnya', 'jb-lainnya'];

$isExt = in_array(strtolower(pathinfo($iz['bukti_file'] ?? '', PATHINFO_EXTENSION)), ['jpg','jpeg','png']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Izin #<?= $id ?> — SIPES</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,700;0,9..144,900;1,9..144,700&family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

    :root {
        --bg:        #0c0f1a;
        --bg2:       #131728;
        --surface:   #1a1f35;
        --surface2:  #222841;
        --surface3:  #2a3050;
        --border:    rgba(255,255,255,.07);
        --border2:   rgba(255,255,255,.12);
        --text:      #f0f2ff;
        --text2:     #9aa0c4;
        --text3:     #5d6491;
        --lime:      #b8f542;
        --lime2:     #96d425;
        --lime-dim:  rgba(184,245,66,.1);
        --blue:      #4f7cff;
        --amber:     #f59e0b;
        --red:       #ff5c5c;
        --green:     #22c55e;
        --sidebar-w: 240px;
        --topbar-h:  64px;
        --radius-sm: 8px;
        --radius:    12px;
        --radius-lg: 18px;
        --shadow:    0 4px 24px rgba(0,0,0,.35);
        --tr:        .22s cubic-bezier(.4,0,.2,1);
    }

    html { scroll-behavior: smooth; }
    body {
        font-family: 'Outfit', sans-serif;
        background: var(--bg); color: var(--text);
        min-height: 100vh; display: flex; overflow-x: hidden;
    }
    ::-webkit-scrollbar { width: 5px; height: 5px; }
    ::-webkit-scrollbar-track { background: transparent; }
    ::-webkit-scrollbar-thumb { background: var(--surface3); border-radius: 4px; }

    /* ══ SIDEBAR (identik daftar_izin) ══ */
    .sidebar {
        width: var(--sidebar-w); flex-shrink: 0;
        background: var(--surface); border-right: 1px solid var(--border);
        display: flex; flex-direction: column;
        position: fixed; top: 0; left: 0; bottom: 0;
        z-index: 100; transition: transform var(--tr);
    }
    .sidebar-brand {
        height: var(--topbar-h);
        display: flex; align-items: center; gap: 10px;
        padding: 0 20px; border-bottom: 1px solid var(--border);
        font-family: 'Fraunces', serif; font-size: 1.1rem; font-weight: 900;
        letter-spacing: -.03em; color: var(--text); flex-shrink: 0;
    }
    .sidebar-brand .badge {
        background: var(--lime); color: #0c0f1a;
        padding: 2px 7px; border-radius: 5px;
        font-family: 'Outfit', sans-serif; font-size: .6rem; font-weight: 700; letter-spacing: .08em;
    }
    .sidebar-nav { flex: 1; padding: 16px 10px; overflow-y: auto; }
    .nav-section-label {
        font-size: .62rem; font-weight: 700; letter-spacing: .12em;
        text-transform: uppercase; color: var(--text3);
        padding: 8px 10px 6px; margin-top: 8px;
    }
    .nav-item {
        display: flex; align-items: center; gap: 10px;
        padding: 10px 12px; border-radius: var(--radius-sm);
        color: var(--text2); text-decoration: none; font-size: .875rem;
        transition: all var(--tr); position: relative; margin-bottom: 2px;
    }
    .nav-item:hover { background: var(--surface2); color: var(--text); }
    .nav-item.active { background: var(--lime-dim); color: var(--lime); font-weight: 600; }
    .nav-item.active::before {
        content: ''; position: absolute; left: 0; top: 20%; bottom: 20%;
        width: 3px; background: var(--lime); border-radius: 0 2px 2px 0;
    }
    .nav-icon { font-size: 1rem; width: 20px; text-align: center; flex-shrink: 0; }
    .nav-badge {
        margin-left: auto; background: var(--red); color: #fff;
        font-size: .65rem; font-weight: 700; padding: 2px 7px;
        border-radius: 100px; line-height: 1.4;
    }
    .sidebar-footer { padding: 14px 10px; border-top: 1px solid var(--border); flex-shrink: 0; }
    .user-card {
        display: flex; align-items: center; gap: 10px;
        padding: 10px 12px; border-radius: var(--radius-sm);
        background: var(--surface2); border: 1px solid var(--border);
        transition: border-color var(--tr);
    }
    .user-card:hover { border-color: var(--border2); }
    .user-ava {
        width: 32px; height: 32px; border-radius: 50%;
        background: var(--lime-dim); border: 1px solid rgba(184,245,66,.2);
        display: grid; place-items: center; font-size: .9rem; flex-shrink: 0;
    }
    .user-name { font-size: .82rem; font-weight: 600; color: var(--text); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .user-role { font-size: .7rem; color: var(--text3); }

    /* ══ TOPBAR ══ */
    .topbar {
        position: fixed; top: 0; right: 0; left: var(--sidebar-w);
        height: var(--topbar-h);
        background: rgba(12,15,26,.85); backdrop-filter: blur(16px);
        border-bottom: 1px solid var(--border);
        display: flex; align-items: center; justify-content: space-between;
        padding: 0 32px; z-index: 90; transition: left var(--tr);
    }
    .topbar-left { display: flex; align-items: center; gap: 14px; }
    .ham-btn { display: none; flex-direction: column; gap: 5px; background: none; border: none; cursor: pointer; padding: 4px; }
    .ham-btn span { display: block; width: 20px; height: 2px; background: var(--text2); border-radius: 1px; }
    .topbar-title { font-family: 'Fraunces', serif; font-size: 1.1rem; font-weight: 700; letter-spacing: -.03em; color: var(--text); }
    .breadcrumb { display: flex; align-items: center; gap: 6px; font-size: .75rem; color: var(--text3); }
    .breadcrumb a { color: var(--text3); text-decoration: none; transition: color var(--tr); }
    .breadcrumb a:hover { color: var(--lime); }
    .topbar-right { display: flex; align-items: center; gap: 12px; }
    .topbar-icon-btn {
        width: 36px; height: 36px; border-radius: var(--radius-sm);
        background: var(--surface); border: 1px solid var(--border);
        display: grid; place-items: center; cursor: pointer; font-size: .9rem;
        transition: all var(--tr); text-decoration: none; color: var(--text2);
    }
    .topbar-icon-btn:hover { border-color: var(--border2); color: var(--text); }

    /* ══ MAIN ══ */
    .main { margin-left: var(--sidebar-w); padding-top: var(--topbar-h); flex: 1; min-height: 100vh; }
    .content { padding: 32px; max-width: 920px; }

    /* ── Page header ── */
    .page-hdr { display: flex; align-items: flex-start; justify-content: space-between; margin-bottom: 28px; gap: 16px; flex-wrap: wrap; }
    .page-hdr-eyebrow {
        font-size: .68rem; font-weight: 700; letter-spacing: .14em;
        text-transform: uppercase; color: var(--lime);
        display: flex; align-items: center; gap: 6px; margin-bottom: 6px;
    }
    .page-hdr-eyebrow::before { content: ''; display: block; width: 14px; height: 2px; background: var(--lime); border-radius: 1px; }
    .page-hdr-title { font-family: 'Fraunces', serif; font-size: 1.8rem; font-weight: 900; letter-spacing: -.04em; line-height: 1; color: var(--text); }
    .page-hdr-title em { font-style: italic; color: var(--lime); }
    .page-hdr-sub { font-size: .85rem; color: var(--text2); margin-top: 6px; font-weight: 300; }

    /* ── Status badge (topbar) ── */
    .status-badge {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 6px 14px; border-radius: 100px; font-size: .8rem; font-weight: 700; letter-spacing: .04em;
    }
    .sb-pending   { background: rgba(245,158,11,.12); color: var(--amber); border: 1px solid rgba(245,158,11,.25); }
    .sb-disetujui { background: rgba(34,197,94,.1);  color: var(--green); border: 1px solid rgba(34,197,94,.2); }
    .sb-ditolak   { background: rgba(255,92,92,.1);  color: var(--red);   border: 1px solid rgba(255,92,92,.2); }
    .sb-dot { width: 6px; height: 6px; border-radius: 50%; background: currentColor; flex-shrink: 0; }
    @keyframes pulse { 0%,100%{opacity:1} 50%{opacity:.45} }
    .sb-pending .sb-dot { animation: pulse 2s ease infinite; }

    /* ── Detail layout ── */
    .detail-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }

    /* Info card */
    .info-card {
        background: var(--surface); border: 1px solid var(--border);
        border-radius: var(--radius-lg); overflow: hidden;
    }
    .ic-head {
        padding: 18px 22px; border-bottom: 1px solid var(--border);
        background: linear-gradient(to right, var(--surface2), var(--surface));
        display: flex; align-items: center; justify-content: space-between; gap: 12px;
    }
    .ic-head-title { font-family: 'Fraunces', serif; font-size: .9rem; font-weight: 700; color: var(--text); letter-spacing: -.02em; }
    .ic-body { padding: 6px 0; }
    .ic-row {
        display: flex; align-items: flex-start; justify-content: space-between;
        padding: 12px 22px; gap: 16px;
        border-bottom: 1px solid var(--border);
    }
    .ic-row:last-child { border-bottom: none; }
    .ic-key { font-size: .72rem; font-weight: 700; color: var(--text3); text-transform: uppercase; letter-spacing: .06em; flex-shrink: 0; padding-top: 1px; min-width: 110px; }
    .ic-val { font-size: .875rem; color: var(--text); font-weight: 500; text-align: right; }
    .ic-val.mono { font-family: monospace; letter-spacing: .06em; color: var(--text2); }

    /* Student identity card */
    .student-card {
        background: linear-gradient(135deg, var(--surface2) 0%, var(--surface3) 100%);
        border: 1px solid var(--border2); border-radius: var(--radius-lg);
        padding: 22px; position: relative; overflow: hidden;
    }
    .student-card::before {
        content: '👨‍🎓'; position: absolute; right: 16px; bottom: -4px;
        font-size: 4rem; opacity: .06; pointer-events: none;
    }
    .sc-label { font-size: .68rem; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; color: var(--lime); margin-bottom: 10px; display: flex; align-items: center; gap: 6px; }
    .sc-label::before { content: ''; display: block; width: 12px; height: 2px; background: var(--lime); border-radius: 1px; }
    .sc-name { font-family: 'Fraunces', serif; font-size: 1.3rem; font-weight: 900; letter-spacing: -.03em; color: var(--text); line-height: 1; margin-bottom: 10px; }
    .sc-chips { display: flex; gap: 8px; flex-wrap: wrap; }
    .sc-chip { display: inline-flex; align-items: center; gap: 6px; padding: 5px 12px; border-radius: 100px; background: rgba(255,255,255,.05); border: 1px solid var(--border2); font-size: .76rem; color: var(--text2); font-weight: 500; }
    .sc-chip strong { color: var(--text); }

    /* Jenis badge */
    .jenis-badge { display: inline-flex; align-items: center; gap: 6px; padding: 5px 12px; border-radius: 100px; font-size: .8rem; font-weight: 600; }
    .jb-sakit    { background: rgba(255,92,92,.1);    color: #ff9a9a; }
    .jb-keluarga { background: rgba(79,124,255,.1);   color: #7b9fff; }
    .jb-sekolah  { background: rgba(184,245,66,.1);   color: var(--lime); }
    .jb-lainnya  { background: rgba(255,255,255,.05); color: var(--text3); }

    /* Alasan block */
    .alasan-block {
        background: var(--bg2); border: 1px solid var(--border2);
        border-left: 3px solid var(--lime-dim);
        border-radius: var(--radius); padding: 16px 18px;
        font-size: .875rem; color: var(--text2); line-height: 1.75;
        font-weight: 300; font-style: italic;
    }

    /* Catatan guru block */
    .catatan-block {
        border-radius: var(--radius); padding: 16px 18px;
        font-size: .875rem; line-height: 1.7;
    }
    .catatan-block.amber { background: rgba(245,158,11,.07); border: 1px solid rgba(245,158,11,.2); border-left: 3px solid var(--amber); color: #fcd34d; }
    .catatan-block.green { background: rgba(34,197,94,.07);  border: 1px solid rgba(34,197,94,.2);  border-left: 3px solid var(--green); color: #86efac; }
    .catatan-block.red   { background: rgba(255,92,92,.07);  border: 1px solid rgba(255,92,92,.2);  border-left: 3px solid var(--red);   color: #fca5a5; }

    /* Timeline */
    .timeline { display: flex; flex-direction: column; gap: 0; }
    .tl-item { display: flex; gap: 14px; padding: 14px 22px; border-bottom: 1px solid var(--border); position: relative; }
    .tl-item:last-child { border-bottom: none; }
    .tl-item:not(:last-child)::after {
        content: ''; position: absolute; left: 38px; bottom: 0; top: 100%;
        width: 1px; background: var(--border); height: 100%; z-index: 0;
        display: none; /* handled by padding */
    }
    .tl-dot { width: 28px; height: 28px; border-radius: 50%; flex-shrink: 0; display: grid; place-items: center; font-size: .85rem; border: 2px solid var(--border2); margin-top: 2px; }
    .tl-dot.ok   { background: rgba(34,197,94,.12); border-color: rgba(34,197,94,.35); }
    .tl-dot.wait { background: rgba(245,158,11,.12); border-color: rgba(245,158,11,.35); }
    .tl-dot.info { background: rgba(79,124,255,.1);  border-color: rgba(79,124,255,.3); }
    .tl-dot.fail { background: rgba(255,92,92,.1);   border-color: rgba(255,92,92,.3); }
    .tl-label { font-size: .82rem; font-weight: 600; color: var(--text); margin-bottom: 2px; }
    .tl-time  { font-size: .72rem; color: var(--text3); }
    .tl-note  { font-size: .78rem; color: var(--text2); margin-top: 4px; font-style: italic; }

    /* Bukti image */
    .bukti-preview {
        margin-top: 10px; border-radius: var(--radius); overflow: hidden;
        border: 1px solid var(--border2); max-width: 100%;
        background: var(--bg2); cursor: zoom-in;
    }
    .bukti-preview img { width: 100%; display: block; max-height: 300px; object-fit: cover; transition: max-height var(--tr); }
    .bukti-preview.expanded img { max-height: none; }
    .bukti-expand-btn { display: flex; align-items: center; justify-content: center; gap: 6px; padding: 8px; font-size: .74rem; color: var(--text3); cursor: pointer; border-top: 1px solid var(--border); background: none; border: none; border-top: 1px solid var(--border); width: 100%; transition: color var(--tr); }
    .bukti-expand-btn:hover { color: var(--lime); }
    .bukti-link { display: inline-flex; align-items: center; gap: 7px; padding: 8px 16px; border-radius: var(--radius-sm); background: var(--surface2); border: 1px solid var(--border2); color: var(--text2); text-decoration: none; font-size: .8rem; font-weight: 600; transition: all var(--tr); }
    .bukti-link:hover { border-color: var(--lime); color: var(--lime); background: var(--lime-dim); }

    /* Verifikasi form */
    .verify-card {
        background: var(--surface); border: 1px solid var(--border2);
        border-radius: var(--radius-lg); overflow: hidden;
        border-top: 3px solid var(--amber);
    }
    .vc-head { padding: 18px 22px; border-bottom: 1px solid var(--border); background: linear-gradient(to right, rgba(245,158,11,.07), var(--surface)); }
    .vc-title { font-family: 'Fraunces', serif; font-size: .95rem; font-weight: 700; color: var(--text); }
    .vc-sub { font-size: .76rem; color: var(--text3); margin-top: 3px; }
    .vc-body { padding: 22px; }
    .flabel { display: block; font-size: .7rem; font-weight: 700; color: var(--text2); margin-bottom: 8px; letter-spacing: .07em; text-transform: uppercase; }
    .finput {
        width: 100%; padding: 11px 14px;
        background: var(--bg2); border: 1.5px solid var(--border2);
        border-radius: var(--radius); color: var(--text);
        font-size: .875rem; font-family: 'Outfit', sans-serif;
        outline: none; transition: all var(--tr); resize: vertical; min-height: 90px;
    }
    .finput::placeholder { color: var(--text3); }
    .finput:focus { border-color: var(--lime); box-shadow: 0 0 0 3px rgba(184,245,66,.08); background: var(--surface); }
    .action-row { display: flex; gap: 12px; margin-top: 18px; flex-wrap: wrap; }
    .btn-approve {
        flex: 1; padding: 13px 20px;
        background: rgba(34,197,94,.1); border: 1.5px solid rgba(34,197,94,.3);
        color: var(--green); border-radius: var(--radius);
        font-size: .9rem; font-weight: 700; font-family: 'Outfit', sans-serif;
        cursor: pointer; transition: all var(--tr);
        display: flex; align-items: center; justify-content: center; gap: 8px;
    }
    .btn-approve:hover { background: var(--green); color: #0c0f1a; border-color: var(--green); transform: translateY(-1px); box-shadow: 0 4px 20px rgba(34,197,94,.25); }
    .btn-reject {
        flex: 1; padding: 13px 20px;
        background: rgba(255,92,92,.08); border: 1.5px solid rgba(255,92,92,.25);
        color: var(--red); border-radius: var(--radius);
        font-size: .9rem; font-weight: 700; font-family: 'Outfit', sans-serif;
        cursor: pointer; transition: all var(--tr);
        display: flex; align-items: center; justify-content: center; gap: 8px;
    }
    .btn-reject:hover { background: var(--red); color: #fff; border-color: var(--red); transform: translateY(-1px); box-shadow: 0 4px 20px rgba(255,92,92,.25); }
    .btn-back {
        display: inline-flex; align-items: center; gap: 7px;
        padding: 10px 18px; background: var(--surface2); border: 1px solid var(--border2);
        border-radius: var(--radius); color: var(--text2);
        font-size: .84rem; font-weight: 600; font-family: 'Outfit', sans-serif;
        text-decoration: none; transition: all var(--tr);
    }
    .btn-back:hover { border-color: var(--text3); color: var(--text); }

    /* Already-processed notice */
    .processed-notice {
        padding: 18px 22px; border-radius: var(--radius-lg);
        display: flex; align-items: center; gap: 14px;
    }
    .processed-notice.green { background: rgba(34,197,94,.07); border: 1px solid rgba(34,197,94,.2); }
    .processed-notice.red   { background: rgba(255,92,92,.07); border: 1px solid rgba(255,92,92,.2); }
    .pn-ico { font-size: 1.4rem; flex-shrink: 0; }
    .pn-title { font-size: .88rem; font-weight: 700; margin-bottom: 3px; }
    .pn-desc  { font-size: .78rem; color: var(--text2); font-weight: 300; }
    .processed-notice.green .pn-title { color: var(--green); }
    .processed-notice.red   .pn-title { color: var(--red); }

    /* Confirm modal */
    .modal-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.7); z-index: 200; backdrop-filter: blur(6px); align-items: center; justify-content: center; }
    .modal-overlay.show { display: flex; animation: fadeIn .2s ease; }
    @keyframes fadeIn { from{opacity:0} to{opacity:1} }
    .modal { background: var(--surface); border: 1px solid var(--border2); border-radius: var(--radius-lg); padding: 28px; max-width: 420px; width: 90%; text-align: center; animation: slideUp .25s ease; }
    @keyframes slideUp { from{opacity:0;transform:translateY(20px)} to{opacity:1;transform:translateY(0)} }
    .modal-ico { font-size: 2.5rem; margin-bottom: 14px; }
    .modal-title { font-family: 'Fraunces', serif; font-size: 1.2rem; font-weight: 900; color: var(--text); margin-bottom: 8px; letter-spacing: -.03em; }
    .modal-desc  { font-size: .84rem; color: var(--text2); font-weight: 300; line-height: 1.6; margin-bottom: 22px; }
    .modal-actions { display: flex; gap: 10px; }
    .modal-btn { flex: 1; padding: 12px; border: none; border-radius: var(--radius); font-size: .88rem; font-weight: 700; font-family: 'Outfit', sans-serif; cursor: pointer; transition: all var(--tr); }
    .modal-btn.confirm-ok   { background: var(--green); color: #0c0f1a; }
    .modal-btn.confirm-ok:hover   { background: #16a34a; }
    .modal-btn.confirm-bad  { background: var(--red);   color: #fff; }
    .modal-btn.confirm-bad:hover  { background: #dc2626; }
    .modal-btn.cancel  { background: var(--surface2); color: var(--text2); }
    .modal-btn.cancel:hover  { background: var(--surface3); color: var(--text); }

    /* Sidebar overlay */
    .sidebar-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.6); z-index: 99; backdrop-filter: blur(4px); }
    .sidebar-overlay.show { display: block; }

    /* Responsive */
    @media (max-width: 900px) {
        .sidebar { transform: translateX(-100%); }
        .sidebar.open { transform: translateX(0); box-shadow: var(--shadow); }
        .topbar { left: 0; }
        .main { margin-left: 0; }
        .ham-btn { display: flex; }
        .content { padding: 20px 16px; }
        .page-hdr { flex-direction: column; align-items: flex-start; }
        .detail-grid { grid-template-columns: 1fr; }
    }
    @media (max-width: 560px) {
        .action-row { flex-direction: column; }
        .btn-approve, .btn-reject { flex: unset; width: 100%; }
        .sc-chips { gap: 6px; }
    }
    </style>
</head>
<body>

<!-- ══ CONFIRM MODALS ══ -->
<div class="modal-overlay" id="modalApprove">
    <div class="modal">
        <div class="modal-ico">✅</div>
        <div class="modal-title">Setujui Izin Ini?</div>
        <div class="modal-desc">
            Izin dari <strong><?= sanitize($iz['nama_lengkap']) ?></strong> akan disetujui
            dan siswa akan mendapat konfirmasi.
        </div>
        <div class="modal-actions">
            <button class="modal-btn cancel" onclick="closeModal('modalApprove')">Batal</button>
            <button class="modal-btn confirm-ok" onclick="submitForm('disetujui')">Ya, Setujui</button>
        </div>
    </div>
</div>

<div class="modal-overlay" id="modalReject">
    <div class="modal">
        <div class="modal-ico">❌</div>
        <div class="modal-title">Tolak Izin Ini?</div>
        <div class="modal-desc">
            Izin dari <strong><?= sanitize($iz['nama_lengkap']) ?></strong> akan ditolak.
            Pastikan sudah mengisi catatan agar siswa tahu alasannya.
        </div>
        <div class="modal-actions">
            <button class="modal-btn cancel" onclick="closeModal('modalReject')">Batal</button>
            <button class="modal-btn confirm-bad" onclick="submitForm('ditolak')">Ya, Tolak</button>
        </div>
    </div>
</div>

<!-- ══ SIDEBAR ══ -->
<aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">SIPES <span class="badge">BETA</span></div>
    <nav class="sidebar-nav">
        <div class="nav-section-label">Menu Utama</div>
        <a href="<?= BASE_URL ?>/guru/dashboard.php"   class="nav-item"><span class="nav-icon">📊</span> Dashboard</a>
        <a href="<?= BASE_URL ?>/guru/daftar_izin.php" class="nav-item active">
            <span class="nav-icon">📋</span> Daftar Izin
            <?php if ($pendingCount > 0): ?>
            <span class="nav-badge"><?= $pendingCount ?></span>
            <?php endif; ?>
        </a>
        <a href="<?= BASE_URL ?>/guru/riwayat.php"    class="nav-item"><span class="nav-icon">📁</span> Riwayat</a>
        <div class="nav-section-label">Laporan</div>
        <a href="<?= BASE_URL ?>/guru/laporan.php"    class="nav-item"><span class="nav-icon">📈</span> Laporan Bulanan</a>
        <a href="<?= BASE_URL ?>/guru/rekap_siswa.php" class="nav-item"><span class="nav-icon">👥</span> Rekap Siswa</a>
        <div class="nav-section-label">Akun</div>
        <a href="<?= BASE_URL ?>/auth/logout.php"     class="nav-item"><span class="nav-icon">🚪</span> Keluar</a>
    </nav>
    <div class="sidebar-footer">
        <div class="user-card">
            <div class="user-ava">👤</div>
            <div style="min-width:0">
                <div class="user-name"><?= sanitize($_SESSION['nama'] ?? 'Guru') ?></div>
                <div class="user-role">Guru Piket</div>
            </div>
        </div>
    </div>
</aside>
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<!-- ══ TOPBAR ══ -->
<div class="topbar">
    <div class="topbar-left">
        <button class="ham-btn" id="hamBtn"><span></span><span></span><span></span></button>
        <div>
            <div class="topbar-title">Detail Izin</div>
            <div class="breadcrumb">
                <a href="<?= BASE_URL ?>/guru/dashboard.php">Dashboard</a> ›
                <a href="<?= BASE_URL ?>/guru/daftar_izin.php">Daftar Izin</a> ›
                <span>#<?= $id ?></span>
            </div>
        </div>
    </div>
    <div class="topbar-right">
        <?php if ($pendingCount > 0): ?>
        <a href="<?= BASE_URL ?>/guru/daftar_izin.php?status=pending" class="topbar-icon-btn" title="<?= $pendingCount ?> pending">
            🔔<sup style="font-size:.55rem;color:var(--red);vertical-align:super">●</sup>
        </a>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>/guru/daftar_izin.php" class="topbar-icon-btn" title="Kembali">←</a>
    </div>
</div>

<!-- ══ CONTENT ══ -->
<div class="main"><div class="content">

    <!-- Page header -->
    <div class="page-hdr">
        <div>
            <div class="page-hdr-eyebrow">Verifikasi Izin</div>
            <div class="page-hdr-title">Detail <em>#<?= $id ?></em></div>
            <div class="page-hdr-sub">
                <?php
                $statusMap = [
                    'pending'   => ['sb-pending',   'Menunggu Verifikasi'],
                    'disetujui' => ['sb-disetujui', 'Sudah Disetujui'],
                    'ditolak'   => ['sb-ditolak',   'Sudah Ditolak'],
                ];
                [$sCls, $sLbl] = $statusMap[$iz['status']] ?? ['sb-pending','Pending'];
                ?>
                <span class="status-badge <?= $sCls ?>">
                    <span class="sb-dot"></span> <?= $sLbl ?>
                </span>
            </div>
        </div>
        <a href="<?= BASE_URL ?>/guru/daftar_izin.php" class="btn-back">← Kembali ke Daftar</a>
    </div>

    <div class="detail-grid">

        <!-- ── LEFT COLUMN ── -->
        <div style="display:flex;flex-direction:column;gap:20px">

            <!-- Student identity -->
            <div class="student-card">
                <div class="sc-label">Identitas Siswa</div>
                <div class="sc-name"><?= sanitize($iz['nama_lengkap']) ?></div>
                <div class="sc-chips">
                    <div class="sc-chip">🪪 <strong><?= sanitize($iz['nis']) ?></strong></div>
                    <div class="sc-chip">📚 <strong><?= sanitize($iz['nama_kelas']) ?></strong></div>
                    <div class="sc-chip"><?= $iz['jenis_kelamin'] === 'L' ? '👦 Laki-laki' : '👧 Perempuan' ?></div>
                </div>
            </div>

            <!-- Izin details -->
            <div class="info-card">
                <div class="ic-head">
                    <div class="ic-head-title">📋 Detail Izin</div>
                    <span class="jenis-badge <?= $jCls ?>"><?= $jIco ?> <?= $jLbl ?></span>
                </div>
                <div class="ic-body">
                    <div class="ic-row">
                        <span class="ic-key">Tanggal Mulai</span>
                        <span class="ic-val"><?= $iz['fmt_mulai'] ?></span>
                    </div>
                    <div class="ic-row">
                        <span class="ic-key">Tanggal Selesai</span>
                        <span class="ic-val"><?= $iz['fmt_selesai'] ?></span>
                    </div>
                    <div class="ic-row">
                        <span class="ic-key">Durasi</span>
                        <span class="ic-val" style="color:var(--lime);font-weight:700">
                            <?= $iz['durasi'] ?> hari
                        </span>
                    </div>
                    <div class="ic-row">
                        <span class="ic-key">Diajukan</span>
                        <span class="ic-val" style="font-size:.82rem"><?= $iz['fmt_created'] ?></span>
                    </div>
                </div>
            </div>

            <!-- Alasan -->
            <div class="info-card">
                <div class="ic-head">
                    <div class="ic-head-title">✍️ Alasan Izin</div>
                </div>
                <div style="padding:18px 22px">
                    <div class="alasan-block">
                        "<?= nl2br(sanitize($iz['alasan'])) ?>"
                    </div>
                </div>
            </div>

            <!-- Bukti file -->
            <?php if ($iz['bukti_file']): ?>
            <div class="info-card">
                <div class="ic-head">
                    <div class="ic-head-title">📎 Bukti Pendukung</div>
                </div>
                <div style="padding:18px 22px">
                    <?php if ($isExt): ?>
                    <div class="bukti-preview" id="buktiPreview">
                        <img src="<?= BASE_URL ?>/uploads/<?= $iz['bukti_file'] ?>" alt="Bukti izin"
                            onerror="this.parentElement.style.display='none'">
                        <button type="button" class="bukti-expand-btn" id="expandBtn"
                            onclick="toggleBukti()">
                            <span id="expandTxt">🔍 Perbesar</span>
                        </button>
                    </div>
                    <?php endif; ?>
                    <a href="<?= BASE_URL ?>/uploads/<?= $iz['bukti_file'] ?>" target="_blank"
                        class="bukti-link" style="margin-top:<?= $isExt ? '10px' : '0' ?>">
                        📥 Unduh / Lihat File
                    </a>
                </div>
            </div>
            <?php endif; ?>

        </div><!-- /left -->

        <!-- ── RIGHT COLUMN ── -->
        <div style="display:flex;flex-direction:column;gap:20px">

            <!-- Timeline -->
            <div class="info-card">
                <div class="ic-head">
                    <div class="ic-head-title">🕐 Timeline</div>
                </div>
                <div class="timeline">
                    <div class="tl-item">
                        <div class="tl-dot info">📝</div>
                        <div>
                            <div class="tl-label">Izin Diajukan</div>
                            <div class="tl-time"><?= $iz['fmt_created'] ?></div>
                            <div class="tl-note">oleh <?= sanitize($iz['nama_lengkap']) ?></div>
                        </div>
                    </div>

                    <?php if ($iz['status'] === 'pending'): ?>
                    <div class="tl-item">
                        <div class="tl-dot wait">⏳</div>
                        <div>
                            <div class="tl-label" style="color:var(--amber)">Menunggu Verifikasi</div>
                            <div class="tl-time">Belum diproses</div>
                        </div>
                    </div>
                    <?php elseif ($iz['status'] === 'disetujui'): ?>
                    <div class="tl-item">
                        <div class="tl-dot ok">✅</div>
                        <div>
                            <div class="tl-label" style="color:var(--green)">Izin Disetujui</div>
                            <div class="tl-time"><?= $iz['fmt_proses'] ?></div>
                            <div class="tl-note">oleh <?= sanitize($iz['nama_guru'] ?? '-') ?></div>
                        </div>
                    </div>
                    <?php else: ?>
                    <div class="tl-item">
                        <div class="tl-dot fail">❌</div>
                        <div>
                            <div class="tl-label" style="color:var(--red)">Izin Ditolak</div>
                            <div class="tl-time"><?= $iz['fmt_proses'] ?></div>
                            <div class="tl-note">oleh <?= sanitize($iz['nama_guru'] ?? '-') ?></div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Catatan guru (kalau sudah diproses) -->
            <?php if ($iz['catatan_guru']): ?>
            <?php $ctnCls = $iz['status'] === 'disetujui' ? 'green' : 'red'; ?>
            <div class="info-card">
                <div class="ic-head">
                    <div class="ic-head-title">💬 Catatan Guru</div>
                </div>
                <div style="padding:18px 22px">
                    <div class="catatan-block <?= $ctnCls ?>">
                        <?= nl2br(sanitize($iz['catatan_guru'])) ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Verifikasi form (hanya jika pending) -->
            <?php if ($iz['status'] === 'pending'): ?>
            <div class="verify-card">
                <div class="vc-head">
                    <div class="vc-title">⚖️ Verifikasi Izin</div>
                    <div class="vc-sub">Setujui atau tolak pengajuan izin ini</div>
                </div>
                <div class="vc-body">
                    <form method="POST" id="verifyForm">
                        <input type="hidden" name="aksi" id="aksiInput" value="">
                        <div style="margin-bottom:16px">
                            <label class="flabel">
                                Catatan Guru
                                <span style="font-weight:400;text-transform:none;letter-spacing:0;color:var(--text3)">
                                    (opsional untuk setujui · wajib jika ditolak)
                                </span>
                            </label>
                            <textarea name="catatan" class="finput" id="catatanInput"
                                placeholder="Tambahkan catatan atau alasan penolakan…"></textarea>
                        </div>
                        <div class="action-row">
                            <button type="button" class="btn-approve" onclick="openModal('modalApprove')">
                                ✅ Setujui Izin
                            </button>
                            <button type="button" class="btn-reject" onclick="openModal('modalReject')">
                                ❌ Tolak Izin
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <?php else: ?>
            <!-- Already processed notice -->
            <?php $pnCls = $iz['status'] === 'disetujui' ? 'green' : 'red'; ?>
            <div class="processed-notice <?= $pnCls ?>">
                <div class="pn-ico"><?= $iz['status'] === 'disetujui' ? '✅' : '❌' ?></div>
                <div>
                    <div class="pn-title">
                        Izin sudah <?= $iz['status'] === 'disetujui' ? 'disetujui' : 'ditolak' ?>
                    </div>
                    <div class="pn-desc">
                        Diproses oleh <?= sanitize($iz['nama_guru'] ?? '-') ?>
                        pada <?= $iz['fmt_proses'] ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>

        </div><!-- /right -->
    </div><!-- /detail-grid -->

</div></div><!-- /content, main -->

<script>
/* ── Sidebar ── */
const sidebar = document.getElementById('sidebar');
const overlay = document.getElementById('sidebarOverlay');
document.getElementById('hamBtn').addEventListener('click', () =>
    sidebar.classList.contains('open')
        ? (sidebar.classList.remove('open'), overlay.classList.remove('show'))
        : (sidebar.classList.add('open'),    overlay.classList.add('show'))
);
overlay.addEventListener('click', () => {
    sidebar.classList.remove('open');
    overlay.classList.remove('show');
});

/* ── Confirm modals ── */
function openModal(id) { document.getElementById(id).classList.add('show'); }
function closeModal(id) { document.getElementById(id).classList.remove('show'); }

/* Close on overlay click */
document.querySelectorAll('.modal-overlay').forEach(m => {
    m.addEventListener('click', e => { if (e.target === m) m.classList.remove('show'); });
});

/* Submit form with action value */
function submitForm(aksi) {
    const catatan = document.getElementById('catatanInput');
    if (aksi === 'ditolak' && catatan && !catatan.value.trim()) {
        closeModal('modalReject');
        catatan.focus();
        catatan.style.borderColor = 'var(--red)';
        catatan.style.boxShadow   = '0 0 0 3px rgba(255,92,92,.15)';
        catatan.placeholder = '⚠️ Wajib isi catatan jika menolak izin…';
        return;
    }
    document.getElementById('aksiInput').value = aksi;
    document.getElementById('verifyForm').submit();
}

/* ── Bukti image expand ── */
function toggleBukti() {
    const p   = document.getElementById('buktiPreview');
    const txt = document.getElementById('expandTxt');
    if (!p) return;
    p.classList.toggle('expanded');
    txt.textContent = p.classList.contains('expanded') ? '⬆️ Perkecil' : '🔍 Perbesar';
}

/* ── Keyboard shortcut ── */
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        document.querySelectorAll('.modal-overlay.show').forEach(m => m.classList.remove('show'));
    }
});
</script>
</body>
</html>