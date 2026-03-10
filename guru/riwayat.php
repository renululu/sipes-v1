<?php
// guru/riwayat.php
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

requireRole('guru');
$user = getCurrentUser();
$db   = getDB();
$uid  = $user['id'];

// ── Filter: status & search ──
$filter = $_GET['status'] ?? 'all';
$search = trim($_GET['q'] ?? '');

// ── Build query ──
$where  = ["i.diproses_oleh = ?"];
$params = [$uid];
$types  = 'i';

if ($filter !== 'all') {
    $where[]  = "i.status = ?";
    $params[] = $filter;
    $types   .= 's';
}
if ($search !== '') {
    $where[]  = "(u.nama_lengkap LIKE ? OR s.nis LIKE ? OR k.nama_kelas LIKE ?)";
    $like     = "%$search%";
    $params[] = $like; $params[] = $like; $params[] = $like;
    $types   .= 'sss';
}

$sql = "
    SELECT i.*, s.nis, u.nama_lengkap, k.nama_kelas,
           DATE_FORMAT(i.tanggal_mulai,  '%d %b %Y') AS fmt_mulai,
           DATE_FORMAT(i.tanggal_selesai,'%d %b %Y') AS fmt_selesai,
           DATE_FORMAT(i.diproses_pada,  '%d %b %Y, %H:%i') AS fmt_proses,
           DATEDIFF(i.tanggal_selesai, i.tanggal_mulai) + 1 AS durasi
    FROM izin i
    JOIN siswa s ON i.siswa_id = s.id
    JOIN users u ON s.user_id = u.id
    JOIN kelas k ON s.kelas_id = k.id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY i.diproses_pada DESC
";

$stmt = $db->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$izins = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// ── Counts per status (for tabs) ──
$counts = [];
foreach (['disetujui', 'ditolak'] as $s) {
    $r = $db->prepare("SELECT COUNT(*) AS c FROM izin WHERE diproses_oleh = ? AND status = ?");
    $r->bind_param('is', $uid, $s);
    $r->execute();
    $counts[$s] = (int)$r->get_result()->fetch_assoc()['c'];
}
$counts['all'] = $counts['disetujui'] + $counts['ditolak'];

// ── Pending count for topbar bell ──
$rPend = $db->query("SELECT COUNT(*) AS c FROM izin WHERE status = 'pending'");
$pendingCount = (int)$rPend->fetch_assoc()['c'];

// ── Jenis label helper ──
$jenisMap = [
    'sakit'              => ['🤒', 'Sakit',             'jb-sakit'],
    'keperluan_keluarga' => ['👨‍👩‍👧', 'Kep. Keluarga',     'jb-keluarga'],
    'kegiatan_sekolah'   => ['🏫', 'Keg. Sekolah',      'jb-sekolah'],
    'lainnya'            => ['📌', 'Lainnya',            'jb-lainnya'],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat Proses — SIPES</title>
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
        background: var(--bg);
        color: var(--text);
        min-height: 100vh;
        display: flex;
        overflow-x: hidden;
    }

    /* ── Scrollbar ── */
    ::-webkit-scrollbar { width: 5px; height: 5px; }
    ::-webkit-scrollbar-track { background: transparent; }
    ::-webkit-scrollbar-thumb { background: var(--surface3); border-radius: 4px; }

    /* ══════════════════════════════
       SIDEBAR  (identik daftar_izin)
    ══════════════════════════════ */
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
        font-family: 'Outfit', sans-serif;
        font-size: .6rem; font-weight: 700; letter-spacing: .08em;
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
    .content { padding: 32px; max-width: 1200px; }

    /* ── Page header ── */
    .page-hdr { display: flex; align-items: flex-end; justify-content: space-between; margin-bottom: 28px; gap: 16px; flex-wrap: wrap; }
    .page-hdr-eyebrow {
        font-size: .68rem; font-weight: 700; letter-spacing: .14em;
        text-transform: uppercase; color: var(--lime);
        display: flex; align-items: center; gap: 6px; margin-bottom: 6px;
    }
    .page-hdr-eyebrow::before { content: ''; display: block; width: 14px; height: 2px; background: var(--lime); border-radius: 1px; }
    .page-hdr-title { font-family: 'Fraunces', serif; font-size: 1.8rem; font-weight: 900; letter-spacing: -.04em; line-height: 1; color: var(--text); }
    .page-hdr-title em { font-style: italic; color: var(--lime); }
    .page-hdr-sub { font-size: .85rem; color: var(--text2); margin-top: 6px; font-weight: 300; }

    /* ── Summary chips ── */
    .summary-row { display: flex; gap: 10px; margin-bottom: 24px; flex-wrap: wrap; }
    .sum-chip {
        display: inline-flex; align-items: center; gap: 8px;
        padding: 9px 16px; border-radius: 100px;
        border: 1px solid var(--border2); background: var(--surface);
        font-size: .8rem; font-weight: 500; color: var(--text2);
        transition: all var(--tr);
    }
    .sum-chip .sc-num { font-family: 'Fraunces', serif; font-size: 1rem; font-weight: 900; }
    .sum-chip.green { border-color: rgba(34,197,94,.25); background: rgba(34,197,94,.06); }
    .sum-chip.green .sc-num { color: var(--green); }
    .sum-chip.red   { border-color: rgba(255,92,92,.25); background: rgba(255,92,92,.06); }
    .sum-chip.red   .sc-num { color: var(--red); }
    .sum-chip.total { border-color: rgba(184,245,66,.2); background: var(--lime-dim); }
    .sum-chip.total .sc-num { color: var(--lime); }

    /* ── Status tabs ── */
    .status-tabs { display: flex; gap: 8px; margin-bottom: 20px; flex-wrap: wrap; }
    .stab {
        display: inline-flex; align-items: center; gap: 8px;
        padding: 9px 18px; border-radius: 100px;
        border: 1.5px solid var(--border2);
        background: var(--surface); color: var(--text2);
        text-decoration: none; font-size: .82rem; font-weight: 500;
        transition: all var(--tr); white-space: nowrap;
    }
    .stab:hover { border-color: var(--text3); color: var(--text); }
    .stab.active { border-color: var(--lime); color: var(--lime); background: var(--lime-dim); font-weight: 600; }
    .stab-count { padding: 2px 8px; border-radius: 100px; font-size: .68rem; font-weight: 700; }
    .stab.active .stab-count { background: var(--lime); color: #0c0f1a; }
    .stab:not(.active) .stab-count { background: var(--surface3); color: var(--text3); }

    /* ── Toolbar ── */
    .toolbar { display: flex; gap: 12px; align-items: center; margin-bottom: 20px; flex-wrap: wrap; }
    .search-wrap { flex: 1; min-width: 220px; position: relative; }
    .search-icon { position: absolute; left: 13px; top: 50%; transform: translateY(-50%); font-size: .9rem; pointer-events: none; }
    .search-input {
        width: 100%; padding: 10px 14px 10px 38px;
        background: var(--surface); border: 1.5px solid var(--border2);
        border-radius: var(--radius); color: var(--text);
        font-size: .875rem; font-family: 'Outfit', sans-serif;
        outline: none; transition: all var(--tr);
    }
    .search-input::placeholder { color: var(--text3); }
    .search-input:focus { border-color: var(--lime); box-shadow: 0 0 0 3px rgba(184,245,66,.1); }
    .toolbar-results { font-size: .78rem; color: var(--text3); white-space: nowrap; padding: 0 4px; }
    .toolbar-results strong { color: var(--text2); }

    /* ── Table card ── */
    .table-card { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); overflow: hidden; }
    .tbl-wrap { overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; font-size: .85rem; }
    thead tr { background: var(--surface2); border-bottom: 1px solid var(--border); }
    th {
        padding: 13px 18px; text-align: left;
        font-size: .68rem; font-weight: 700; letter-spacing: .1em;
        text-transform: uppercase; color: var(--text3); white-space: nowrap;
    }
    th:first-child { padding-left: 22px; }
    th:last-child  { padding-right: 22px; text-align: right; }
    tbody tr { border-bottom: 1px solid var(--border); transition: background var(--tr); }
    tbody tr:last-child { border-bottom: none; }
    tbody tr:hover { background: rgba(255,255,255,.02); }
    td { padding: 15px 18px; vertical-align: middle; color: var(--text2); }
    td:first-child { padding-left: 22px; }
    td:last-child  { padding-right: 22px; text-align: right; }

    .td-siswa-name { font-weight: 600; color: var(--text); font-size: .88rem; }
    .td-siswa-nis  { font-size: .75rem; color: var(--text3); margin-top: 2px; font-family: monospace; letter-spacing: .04em; }
    .td-kelas      { display: inline-flex; align-items: center; background: var(--surface2); border: 1px solid var(--border2); border-radius: 6px; padding: 3px 10px; font-size: .75rem; font-weight: 600; color: var(--text2); }
    .td-date       { font-size: .82rem; white-space: nowrap; }
    .td-date-sub   { font-size: .72rem; color: var(--text3); margin-top: 2px; }

    /* Status strip on row */
    tbody tr.row-disetujui { border-left: 3px solid rgba(34,197,94,.4); }
    tbody tr.row-ditolak   { border-left: 3px solid rgba(255,92,92,.3); }

    /* Jenis badge */
    .jenis-badge { display: inline-flex; align-items: center; gap: 5px; padding: 4px 10px; border-radius: 100px; font-size: .74rem; font-weight: 600; }
    .jb-sakit    { background: rgba(255,92,92,.1);    color: #ff9a9a; }
    .jb-keluarga { background: rgba(79,124,255,.1);   color: #7b9fff; }
    .jb-sekolah  { background: rgba(184,245,66,.1);   color: var(--lime); }
    .jb-lainnya  { background: rgba(255,255,255,.05); color: var(--text3); }

    /* Status badge */
    .status-badge { display: inline-flex; align-items: center; gap: 5px; padding: 4px 12px; border-radius: 100px; font-size: .74rem; font-weight: 700; letter-spacing: .04em; }
    .sb-disetujui { background: rgba(34,197,94,.1);  color: var(--green); border: 1px solid rgba(34,197,94,.2); }
    .sb-ditolak   { background: rgba(255,92,92,.1);  color: var(--red);   border: 1px solid rgba(255,92,92,.2); }
    .sb-dot { width: 5px; height: 5px; border-radius: 50%; background: currentColor; }

    /* Catatan pill */
    .catatan-pill {
        max-width: 180px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        font-size: .73rem; color: var(--text3); font-style: italic;
        background: var(--surface2); border: 1px solid var(--border);
        border-radius: 6px; padding: 3px 8px; display: inline-block;
        cursor: help;
    }

    /* Action btn */
    .btn-detail {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 7px 14px; border-radius: var(--radius-sm);
        background: var(--surface2); border: 1px solid var(--border2);
        color: var(--text2); text-decoration: none; font-size: .78rem; font-weight: 600;
        transition: all var(--tr); white-space: nowrap;
    }
    .btn-detail:hover { border-color: var(--lime); color: var(--lime); background: var(--lime-dim); }

    /* Empty state */
    .empty-state { text-align: center; padding: 72px 24px; }
    .empty-icon  { font-size: 3.5rem; margin-bottom: 16px; opacity: .4; }
    .empty-state h3 { font-family: 'Fraunces', serif; font-size: 1.2rem; font-weight: 700; color: var(--text2); margin-bottom: 8px; }
    .empty-state p  { font-size: .875rem; color: var(--text3); font-weight: 300; }
    .btn-go { display: inline-flex; align-items: center; gap: 7px; margin-top: 20px; padding: 10px 20px; background: var(--lime); color: #0c0f1a; border: none; border-radius: var(--radius); font-size: .84rem; font-weight: 700; font-family: 'Outfit', sans-serif; text-decoration: none; transition: all var(--tr); }
    .btn-go:hover { background: var(--lime2); transform: translateY(-1px); }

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
        .content { padding: 24px 16px; }
        .page-hdr { flex-direction: column; align-items: flex-start; }
    }
    @media (max-width: 640px) {
        th.hide-sm, td.hide-sm { display: none; }
        .toolbar { flex-direction: column; align-items: stretch; }
        .search-wrap { min-width: unset; }
        .summary-row { gap: 8px; }
    }
    </style>
</head>
<body>

<!-- ══ SIDEBAR ══ -->
<aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
        SIPES <span class="badge">BETA</span>
    </div>

    <nav class="sidebar-nav">
        <div class="nav-section-label">Menu Utama</div>
        <a href="<?= BASE_URL ?>/guru/dashboard.php" class="nav-item">
            <span class="nav-icon">📊</span> Dashboard
        </a>
        <a href="<?= BASE_URL ?>/guru/daftar_izin.php" class="nav-item">
            <span class="nav-icon">📋</span> Daftar Izin
            <?php if ($pendingCount > 0): ?>
            <span class="nav-badge"><?= $pendingCount ?></span>
            <?php endif; ?>
        </a>
        <a href="<?= BASE_URL ?>/guru/riwayat.php" class="nav-item active">
            <span class="nav-icon">📁</span> Riwayat
        </a>

        <div class="nav-section-label">Laporan</div>
        <a href="<?= BASE_URL ?>/guru/laporan.php" class="nav-item">
            <span class="nav-icon">📈</span> Laporan Bulanan
        </a>
        <a href="<?= BASE_URL ?>/guru/rekap_siswa.php" class="nav-item">
            <span class="nav-icon">👥</span> Rekap Siswa
        </a>

        <div class="nav-section-label">Akun</div>
        <a href="<?= BASE_URL ?>/auth/logout.php" class="nav-item">
            <span class="nav-icon">🚪</span> Keluar
        </a>
    </nav>

    <div class="sidebar-footer">
        <div class="user-card">
            <div class="user-ava">👤</div>
            <div class="user-info">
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
        <button class="ham-btn" id="hamBtn" aria-label="Menu">
            <span></span><span></span><span></span>
        </button>
        <div>
            <div class="topbar-title">Riwayat Proses</div>
            <div class="breadcrumb">
                <a href="<?= BASE_URL ?>/guru/dashboard.php">Dashboard</a>
                <span>›</span>
                <span>Riwayat</span>
            </div>
        </div>
    </div>
    <div class="topbar-right">
        <?php if ($pendingCount > 0): ?>
        <a href="<?= BASE_URL ?>/guru/daftar_izin.php?status=pending" class="topbar-icon-btn" title="<?= $pendingCount ?> izin pending">
            🔔<sup style="font-size:.55rem;color:var(--red);vertical-align:super">●</sup>
        </a>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>/auth/logout.php" class="topbar-icon-btn" title="Keluar">🚪</a>
    </div>
</div>

<!-- ══ MAIN CONTENT ══ -->
<div class="main">
    <div class="content">

        <!-- Page header -->
        <div class="page-hdr">
            <div>
                <div class="page-hdr-eyebrow">Riwayat Aktivitas</div>
                <div class="page-hdr-title">Izin yang Telah <em>Diproses</em></div>
                <div class="page-hdr-sub">Semua izin yang sudah kamu setujui atau tolak</div>
            </div>
            <a href="<?= BASE_URL ?>/guru/daftar_izin.php" class="btn-detail" style="font-size:.84rem;padding:10px 18px">
                ← Kembali ke Daftar Izin
            </a>
        </div>

        <!-- Summary chips -->
        <div class="summary-row">
            <div class="sum-chip total">
                <span class="sc-num"><?= $counts['all'] ?></span>
                <span>Total Diproses</span>
            </div>
            <div class="sum-chip green">
                <span>✅</span>
                <span class="sc-num"><?= $counts['disetujui'] ?></span>
                <span>Disetujui</span>
            </div>
            <div class="sum-chip red">
                <span>❌</span>
                <span class="sc-num"><?= $counts['ditolak'] ?></span>
                <span>Ditolak</span>
            </div>
            <?php if ($counts['all'] > 0): ?>
            <div class="sum-chip" style="margin-left:auto">
                <span style="color:var(--lime)">✅ Rate:</span>
                <span style="font-weight:700;color:var(--text)">
                    <?= round(($counts['disetujui'] / $counts['all']) * 100) ?>%
                </span>
                <span>disetujui</span>
            </div>
            <?php endif; ?>
        </div>

        <!-- Status filter tabs -->
        <div class="status-tabs">
            <?php
            $tabs = [
                'all'       => ['Semua', $counts['all']],
                'disetujui' => ['✅ Disetujui', $counts['disetujui']],
                'ditolak'   => ['❌ Ditolak',   $counts['ditolak']],
            ];
            foreach ($tabs as $val => [$lbl, $cnt]):
                $qs = http_build_query(['status' => $val, 'q' => $search]);
            ?>
            <a href="?<?= $qs ?>" class="stab <?= $filter === $val ? 'active' : '' ?>">
                <?= $lbl ?>
                <span class="stab-count"><?= $cnt ?></span>
            </a>
            <?php endforeach; ?>
        </div>

        <!-- Toolbar: search -->
        <div class="toolbar">
            <div class="search-wrap">
                <span class="search-icon">🔍</span>
                <input type="text" class="search-input" id="searchInput"
                    placeholder="Cari nama siswa, NIS, atau kelas…"
                    value="<?= sanitize($search) ?>">
            </div>
            <div class="toolbar-results" id="resultsCount">
                Menampilkan <strong><?= count($izins) ?></strong> data
            </div>
        </div>

        <!-- Table -->
        <div class="table-card">
            <?php if (empty($izins)): ?>
            <div class="empty-state">
                <div class="empty-icon">📭</div>
                <h3>Belum Ada Riwayat</h3>
                <p>
                    <?php if ($search): ?>
                        Tidak ada izin yang cocok dengan pencarian "<strong><?= sanitize($search) ?></strong>".
                    <?php elseif ($filter !== 'all'): ?>
                        Belum ada izin berstatus <strong><?= $filter ?></strong> yang kamu proses.
                    <?php else: ?>
                        Kamu belum pernah memproses izin apapun.
                    <?php endif; ?>
                </p>
                <a href="<?= BASE_URL ?>/guru/daftar_izin.php" class="btn-go">📋 Lihat Izin Pending</a>
            </div>
            <?php else: ?>
            <div class="tbl-wrap">
                <table id="mainTable">
                    <thead>
                        <tr>
                            <th>Siswa</th>
                            <th class="hide-sm">Kelas</th>
                            <th>Jenis</th>
                            <th class="hide-sm">Periode Izin</th>
                            <th>Status</th>
                            <th class="hide-sm">Catatan</th>
                            <th>Diproses</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody id="tableBody">
                    <?php foreach ($izins as $iz):
                        [$jIco, $jLbl, $jCls] = $jenisMap[$iz['jenis_izin']] ?? ['📌', 'Lainnya', 'jb-lainnya'];
                        $sameDay = $iz['fmt_mulai'] === $iz['fmt_selesai'];
                        $periodeStr = $sameDay
                            ? $iz['fmt_mulai']
                            : $iz['fmt_mulai'] . ' – ' . $iz['fmt_selesai'];
                        $durasiStr = $iz['durasi'] > 1 ? $iz['durasi'] . ' hari' : '1 hari';
                    ?>
                    <tr class="row-<?= $iz['status'] ?>"
                        data-name="<?= strtolower(sanitize($iz['nama_lengkap'])) ?>"
                        data-nis="<?= strtolower(sanitize($iz['nis'])) ?>"
                        data-kelas="<?= strtolower(sanitize($iz['nama_kelas'])) ?>">

                        <!-- Siswa -->
                        <td>
                            <div class="td-siswa-name"><?= sanitize($iz['nama_lengkap']) ?></div>
                            <div class="td-siswa-nis"><?= sanitize($iz['nis']) ?></div>
                        </td>

                        <!-- Kelas -->
                        <td class="hide-sm">
                            <span class="td-kelas"><?= sanitize($iz['nama_kelas']) ?></span>
                        </td>

                        <!-- Jenis izin -->
                        <td>
                            <span class="jenis-badge <?= $jCls ?>">
                                <?= $jIco ?> <?= $jLbl ?>
                            </span>
                        </td>

                        <!-- Periode -->
                        <td class="hide-sm">
                            <div class="td-date"><?= $periodeStr ?></div>
                            <div class="td-date-sub">📅 <?= $durasiStr ?></div>
                        </td>

                        <!-- Status -->
                        <td>
                            <?php if ($iz['status'] === 'disetujui'): ?>
                            <span class="status-badge sb-disetujui">
                                <span class="sb-dot"></span> Disetujui
                            </span>
                            <?php else: ?>
                            <span class="status-badge sb-ditolak">
                                <span class="sb-dot"></span> Ditolak
                            </span>
                            <?php endif; ?>
                        </td>

                        <!-- Catatan guru -->
                        <td class="hide-sm">
                            <?php if ($iz['catatan_guru']): ?>
                            <span class="catatan-pill" title="<?= sanitize($iz['catatan_guru']) ?>">
                                "<?= sanitize(mb_substr($iz['catatan_guru'], 0, 30)) . (mb_strlen($iz['catatan_guru']) > 30 ? '…' : '') ?>"
                            </span>
                            <?php else: ?>
                            <span style="color:var(--text3);font-size:.75rem">—</span>
                            <?php endif; ?>
                        </td>

                        <!-- Diproses pada -->
                        <td>
                            <div class="td-date" style="font-size:.78rem">
                                <?= $iz['fmt_proses'] ?? '—' ?>
                            </div>
                        </td>

                        <!-- Action -->
                        <td>
                            <a href="<?= BASE_URL ?>/guru/detail_izin.php?id=<?= $iz['id'] ?>" class="btn-detail">
                                👁 Detail
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Table footer -->
            <div style="padding:13px 22px;border-top:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px">
                <span id="footCount" style="font-size:.78rem;color:var(--text3)">
                    <?= count($izins) ?> data ditampilkan
                </span>
                <?php if ($counts['all'] > count($izins)): ?>
                <a href="?status=all" style="font-size:.78rem;color:var(--lime);text-decoration:none">Tampilkan semua →</a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>

    </div><!-- /content -->
</div><!-- /main -->

<script>
/* ── Sidebar toggle ── */
const sidebar = document.getElementById('sidebar');
const overlay = document.getElementById('sidebarOverlay');
function openSidebar()  { sidebar.classList.add('open');    overlay.classList.add('show'); }
function closeSidebar() { sidebar.classList.remove('open'); overlay.classList.remove('show'); }
document.getElementById('hamBtn').addEventListener('click', () =>
    sidebar.classList.contains('open') ? closeSidebar() : openSidebar()
);
overlay.addEventListener('click', closeSidebar);

/* ── Live search (client-side, instant) ── */
const searchInput  = document.getElementById('searchInput');
const tableBody    = document.getElementById('tableBody');
const resultsCount = document.getElementById('resultsCount');
const footCount    = document.getElementById('footCount');

function doSearch() {
    const q = searchInput.value.trim().toLowerCase();
    let visible = 0;
    if (!tableBody) return;
    tableBody.querySelectorAll('tr').forEach(row => {
        const name  = row.dataset.name  || '';
        const nis   = row.dataset.nis   || '';
        const kelas = row.dataset.kelas || '';
        const match = !q || name.includes(q) || nis.includes(q) || kelas.includes(q);
        row.style.display = match ? '' : 'none';
        if (match) visible++;
    });
    const label = `Menampilkan <strong>${visible}</strong> data`;
    if (resultsCount) resultsCount.innerHTML = label;
    if (footCount)    footCount.textContent   = `${visible} data ditampilkan`;
}

if (searchInput) {
    searchInput.addEventListener('input', doSearch);

    /* Debounce URL update (push to history without reload) */
    let debounce;
    searchInput.addEventListener('input', () => {
        clearTimeout(debounce);
        debounce = setTimeout(() => {
            const url = new URL(window.location.href);
            if (searchInput.value.trim()) {
                url.searchParams.set('q', searchInput.value.trim());
            } else {
                url.searchParams.delete('q');
            }
            history.replaceState(null, '', url.toString());
        }, 600);
    });
}
</script>
</body>
</html>