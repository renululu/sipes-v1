<?php
// guru/daftar_izin.php
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

requireRole('guru');

$db = getDB();
$filter_status = $_GET['status'] ?? 'pending';
$search        = trim($_GET['q'] ?? '');

$query = "
    SELECT i.*, s.nis, u.nama_lengkap, k.nama_kelas
    FROM izin i
    JOIN siswa s ON i.siswa_id = s.id
    JOIN users u ON s.user_id = u.id
    JOIN kelas k ON s.kelas_id = k.id
    WHERE i.status = ?
";
$params = [$filter_status];
$types  = 's';

if ($search !== '') {
    $query   .= " AND (u.nama_lengkap LIKE ? OR s.nis LIKE ?)";
    $like     = "%$search%";
    $params[] = $like;
    $params[] = $like;
    $types   .= 'ss';
}
$query .= " ORDER BY i.created_at DESC";

$stmt = $db->prepare($query);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$izins = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Count per status for badges
$counts = [];
foreach (['pending', 'disetujui', 'ditolak'] as $s) {
    $r = $db->prepare("SELECT COUNT(*) as c FROM izin WHERE status = ?");
    $r->bind_param('s', $s);
    $r->execute();
    $counts[$s] = $r->get_result()->fetch_assoc()['c'];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Izin — SIPES</title>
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

    /* ══ SCROLLBAR ══ */
    ::-webkit-scrollbar { width: 5px; height: 5px; }
    ::-webkit-scrollbar-track { background: transparent; }
    ::-webkit-scrollbar-thumb { background: var(--surface3); border-radius: 4px; }

    /* ══════════════════════════════
       SIDEBAR
    ══════════════════════════════ */
    .sidebar {
        width: var(--sidebar-w);
        flex-shrink: 0;
        background: var(--surface);
        border-right: 1px solid var(--border);
        display: flex; flex-direction: column;
        position: fixed; top: 0; left: 0; bottom: 0;
        z-index: 100;
        transition: transform var(--tr);
    }
    .sidebar-brand {
        height: var(--topbar-h);
        display: flex; align-items: center; gap: 10px;
        padding: 0 20px;
        border-bottom: 1px solid var(--border);
        font-family: 'Fraunces', serif; font-size: 1.1rem; font-weight: 900;
        letter-spacing: -.03em; color: var(--text);
        flex-shrink: 0;
    }
    .sidebar-brand .badge {
        background: var(--lime); color: #0c0f1a;
        padding: 2px 7px; border-radius: 5px;
        font-family: 'Outfit', sans-serif;
        font-size: .6rem; font-weight: 700; letter-spacing: .08em;
    }

    .sidebar-nav {
        flex: 1; padding: 16px 10px;
        overflow-y: auto;
    }
    .nav-section-label {
        font-size: .62rem; font-weight: 700; letter-spacing: .12em;
        text-transform: uppercase; color: var(--text3);
        padding: 8px 10px 6px; margin-top: 8px;
    }
    .nav-item {
        display: flex; align-items: center; gap: 10px;
        padding: 10px 12px; border-radius: var(--radius-sm);
        color: var(--text2); text-decoration: none; font-size: .875rem; font-weight: 400;
        transition: all var(--tr); position: relative; margin-bottom: 2px;
    }
    .nav-item:hover { background: var(--surface2); color: var(--text); }
    .nav-item.active {
        background: var(--lime-dim); color: var(--lime);
        font-weight: 600;
    }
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
    .nav-badge.lime { background: var(--lime); color: #0c0f1a; }

    .sidebar-footer {
        padding: 14px 10px;
        border-top: 1px solid var(--border);
        flex-shrink: 0;
    }
    .user-card {
        display: flex; align-items: center; gap: 10px;
        padding: 10px 12px; border-radius: var(--radius-sm);
        background: var(--surface2); border: 1px solid var(--border);
        cursor: pointer; transition: border-color var(--tr);
    }
    .user-card:hover { border-color: var(--border2); }
    .user-ava {
        width: 32px; height: 32px; border-radius: 50%;
        background: var(--lime-dim); border: 1px solid rgba(184,245,66,.2);
        display: grid; place-items: center; font-size: .9rem; flex-shrink: 0;
    }
    .user-info { flex: 1; min-width: 0; }
    .user-name { font-size: .82rem; font-weight: 600; color: var(--text); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .user-role { font-size: .7rem; color: var(--text3); }

    /* ══════════════════════════════
       TOPBAR
    ══════════════════════════════ */
    .topbar {
        position: fixed; top: 0; right: 0;
        left: var(--sidebar-w);
        height: var(--topbar-h);
        background: rgba(12,15,26,.85);
        backdrop-filter: blur(16px);
        border-bottom: 1px solid var(--border);
        display: flex; align-items: center; justify-content: space-between;
        padding: 0 32px; z-index: 90;
        transition: left var(--tr);
    }
    .topbar-left { display: flex; align-items: center; gap: 14px; }
    .ham-btn {
        display: none; flex-direction: column; gap: 5px;
        background: none; border: none; cursor: pointer; padding: 4px;
    }
    .ham-btn span { display: block; width: 20px; height: 2px; background: var(--text2); border-radius: 1px; transition: var(--tr); }
    .topbar-title {
        font-family: 'Fraunces', serif; font-size: 1.1rem; font-weight: 700;
        letter-spacing: -.03em; color: var(--text);
    }
    .breadcrumb {
        display: flex; align-items: center; gap: 6px;
        font-size: .75rem; color: var(--text3);
    }
    .breadcrumb a { color: var(--text3); text-decoration: none; transition: color var(--tr); }
    .breadcrumb a:hover { color: var(--lime); }
    .breadcrumb span { color: var(--text3); }
    .topbar-right { display: flex; align-items: center; gap: 12px; }
    .topbar-icon-btn {
        width: 36px; height: 36px; border-radius: var(--radius-sm);
        background: var(--surface); border: 1px solid var(--border);
        display: grid; place-items: center; cursor: pointer; font-size: .9rem;
        transition: all var(--tr); text-decoration: none; color: var(--text2);
    }
    .topbar-icon-btn:hover { border-color: var(--border2); color: var(--text); }

    /* ══════════════════════════════
       MAIN CONTENT
    ══════════════════════════════ */
    .main {
        margin-left: var(--sidebar-w);
        padding-top: var(--topbar-h);
        flex: 1; min-height: 100vh;
    }
    .content { padding: 32px; max-width: 1200px; }

    /* ── Page header ── */
    .page-hdr {
        display: flex; align-items: flex-end; justify-content: space-between;
        margin-bottom: 28px; gap: 16px; flex-wrap: wrap;
    }
    .page-hdr-left {}
    .page-hdr-eyebrow {
        font-size: .68rem; font-weight: 700; letter-spacing: .14em;
        text-transform: uppercase; color: var(--lime);
        display: flex; align-items: center; gap: 6px; margin-bottom: 6px;
    }
    .page-hdr-eyebrow::before { content: ''; display: block; width: 14px; height: 2px; background: var(--lime); border-radius: 1px; }
    .page-hdr-title {
        font-family: 'Fraunces', serif; font-size: 1.8rem; font-weight: 900;
        letter-spacing: -.04em; line-height: 1; color: var(--text);
    }
    .page-hdr-title em { font-style: italic; color: var(--lime); }
    .page-hdr-sub { font-size: .85rem; color: var(--text2); margin-top: 6px; font-weight: 300; }

    /* ── Status tabs ── */
    .status-tabs {
        display: flex; gap: 8px; margin-bottom: 24px; flex-wrap: wrap;
    }
    .stab {
        display: inline-flex; align-items: center; gap: 8px;
        padding: 9px 18px; border-radius: 100px;
        border: 1.5px solid var(--border2);
        background: var(--surface); color: var(--text2);
        text-decoration: none; font-size: .82rem; font-weight: 500;
        transition: all var(--tr); cursor: pointer; white-space: nowrap;
    }
    .stab:hover { border-color: var(--text3); color: var(--text); }
    .stab.active { border-color: var(--lime); color: var(--lime); background: var(--lime-dim); font-weight: 600; }
    .stab-count {
        padding: 2px 8px; border-radius: 100px;
        font-size: .68rem; font-weight: 700;
    }
    .stab.active .stab-count { background: var(--lime); color: #0c0f1a; }
    .stab:not(.active) .stab-count { background: var(--surface3); color: var(--text3); }

    /* ── Toolbar (search + filter) ── */
    .toolbar {
        display: flex; gap: 12px; align-items: center;
        margin-bottom: 20px; flex-wrap: wrap;
    }
    .search-wrap {
        flex: 1; min-width: 220px; position: relative;
    }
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

    .toolbar-results {
        font-size: .78rem; color: var(--text3); white-space: nowrap;
        padding: 0 4px;
    }
    .toolbar-results strong { color: var(--text2); }

    /* ── Table card ── */
    .table-card {
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: var(--radius-lg);
        overflow: hidden;
    }

    /* Table */
    .tbl-wrap { overflow-x: auto; }
    table {
        width: 100%; border-collapse: collapse;
        font-size: .85rem;
    }
    thead tr {
        background: var(--surface2);
        border-bottom: 1px solid var(--border);
    }
    th {
        padding: 13px 18px; text-align: left;
        font-size: .68rem; font-weight: 700; letter-spacing: .1em;
        text-transform: uppercase; color: var(--text3);
        white-space: nowrap;
    }
    th:first-child { padding-left: 22px; }
    th:last-child  { padding-right: 22px; text-align: right; }

    tbody tr {
        border-bottom: 1px solid var(--border);
        transition: background var(--tr);
    }
    tbody tr:last-child { border-bottom: none; }
    tbody tr:hover { background: rgba(255,255,255,.02); }

    td {
        padding: 15px 18px; vertical-align: middle;
        color: var(--text2);
    }
    td:first-child { padding-left: 22px; }
    td:last-child  { padding-right: 22px; text-align: right; }

    .td-siswa-name { font-weight: 600; color: var(--text); font-size: .88rem; }
    .td-siswa-nis  { font-size: .75rem; color: var(--text3); margin-top: 2px; font-family: monospace; letter-spacing: .04em; }
    .td-kelas      { display: inline-flex; align-items: center;
                     background: var(--surface2); border: 1px solid var(--border2);
                     border-radius: 6px; padding: 3px 10px;
                     font-size: .75rem; font-weight: 600; color: var(--text2); }
    .td-date       { font-size: .82rem; white-space: nowrap; }
    .td-date-sub   { font-size: .72rem; color: var(--text3); margin-top: 2px; }

    /* Jenis badge */
    .jenis-badge {
        display: inline-flex; align-items: center; gap: 5px;
        padding: 4px 10px; border-radius: 100px; font-size: .74rem; font-weight: 600;
    }
    .jb-sakit    { background: rgba(255,92,92,.1);   color: #ff9a9a; }
    .jb-keluarga { background: rgba(79,124,255,.1);  color: #7b9fff; }
    .jb-sekolah  { background: rgba(184,245,66,.1);  color: var(--lime); }
    .jb-lainnya  { background: rgba(255,255,255,.05); color: var(--text3); }

    /* Status badge */
    .status-badge {
        display: inline-flex; align-items: center; gap: 5px;
        padding: 4px 12px; border-radius: 100px; font-size: .74rem; font-weight: 700;
        letter-spacing: .04em;
    }
    .sb-pending   { background: rgba(245,158,11,.1);  color: #f59e0b; border: 1px solid rgba(245,158,11,.2); }
    .sb-disetujui { background: rgba(34,197,94,.1);   color: var(--green); border: 1px solid rgba(34,197,94,.2); }
    .sb-ditolak   { background: rgba(255,92,92,.1);   color: var(--red);   border: 1px solid rgba(255,92,92,.2); }
    .sb-dot { width: 5px; height: 5px; border-radius: 50%; background: currentColor; }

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
    .empty-state {
        text-align: center; padding: 72px 24px;
    }
    .empty-icon { font-size: 3.5rem; margin-bottom: 16px; opacity: .4; }
    .empty-state h3 {
        font-family: 'Fraunces', serif; font-size: 1.2rem; font-weight: 700;
        color: var(--text2); margin-bottom: 8px; letter-spacing: -.02em;
    }
    .empty-state p { font-size: .875rem; color: var(--text3); font-weight: 300; }

    /* ── Sidebar overlay (mobile) ── */
    .sidebar-overlay {
        display: none; position: fixed; inset: 0; background: rgba(0,0,0,.6);
        z-index: 99; backdrop-filter: blur(4px);
    }
    .sidebar-overlay.show { display: block; }

    /* ══════════════════════════════
       RESPONSIVE
    ══════════════════════════════ */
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
        .status-tabs { gap: 6px; }
        .stab { padding: 8px 14px; font-size: .78rem; }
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
        <a href="<?= BASE_URL ?>/guru/daftar_izin.php" class="nav-item active">
            <span class="nav-icon">📋</span> Daftar Izin
            <?php if ($counts['pending'] > 0): ?>
            <span class="nav-badge"><?= $counts['pending'] ?></span>
            <?php endif; ?>
        </a>
        <a href="<?= BASE_URL ?>/guru/riwayat.php" class="nav-item">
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
            <div class="topbar-title">Daftar Izin</div>
            <div class="breadcrumb">
                <a href="<?= BASE_URL ?>/guru/dashboard.php">Dashboard</a>
                <span>›</span>
                <span>Daftar Izin</span>
            </div>
        </div>
    </div>
    <div class="topbar-right">
        <?php if ($counts['pending'] > 0): ?>
        <a href="?status=pending" class="topbar-icon-btn" title="<?= $counts['pending'] ?> pending">
            🔔<sup style="font-size:.55rem;color:var(--red);vertical-align:super">●</sup>
        </a>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>/auth/logout.php" class="topbar-icon-btn" title="Keluar">🚪</a>
    </div>
</div>

<!-- ══ MAIN CONTENT ══ -->
<div class="main">
    <div class="content">

        <!-- Page Header -->
        <div class="page-hdr">
            <div class="page-hdr-left">
                <div class="page-hdr-eyebrow">Guru Piket</div>
                <div class="page-hdr-title">Pengajuan <em>Izin</em></div>
                <div class="page-hdr-sub">Verifikasi dan kelola semua pengajuan izin siswa</div>
            </div>
        </div>

        <!-- Status Tabs -->
        <div class="status-tabs">
            <?php
            $tabs = [
                'pending'   => ['⏳', 'Menunggu'],
                'disetujui' => ['✅', 'Disetujui'],
                'ditolak'   => ['❌', 'Ditolak'],
            ];
            foreach ($tabs as $val => [$icon, $label]):
                $active = $filter_status === $val ? 'active' : '';
            ?>
            <a href="?status=<?= $val ?><?= $search ? '&q='.urlencode($search) : '' ?>" class="stab <?= $active ?>">
                <?= $icon ?> <?= $label ?>
                <span class="stab-count"><?= $counts[$val] ?></span>
            </a>
            <?php endforeach; ?>
        </div>

        <!-- Toolbar -->
        <div class="toolbar">
            <div class="search-wrap">
                <span class="search-icon">🔍</span>
                <input type="text" class="search-input" id="searchInput"
                    placeholder="Cari nama siswa atau NIS…"
                    value="<?= sanitize($search) ?>">
            </div>
            <div class="toolbar-results">
                Menampilkan <strong><?= count($izins) ?></strong> data
            </div>
        </div>

        <!-- Table Card -->
        <div class="table-card">
            <?php if (empty($izins)): ?>
            <div class="empty-state">
                <div class="empty-icon">📭</div>
                <h3>Tidak Ada Data</h3>
                <p>Belum ada pengajuan izin dengan status ini<?= $search ? ' yang sesuai pencarian' : '' ?>.</p>
            </div>
            <?php else: ?>
            <div class="tbl-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Siswa</th>
                            <th class="hide-sm">Kelas</th>
                            <th>Jenis Izin</th>
                            <th class="hide-sm">Tanggal</th>
                            <th class="hide-sm">Diajukan</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="tableBody">
                    <?php foreach ($izins as $iz):
                        $jenisMap = [
                            'sakit'              => ['jb-sakit',    '🤒', 'Sakit'],
                            'keperluan_keluarga' => ['jb-keluarga', '👨‍👩‍👧', 'Kep. Keluarga'],
                            'kegiatan_sekolah'   => ['jb-sekolah',  '🏫', 'Keg. Sekolah'],
                            'lainnya'            => ['jb-lainnya',  '📌', 'Lainnya'],
                        ];
                        [$jClass, $jIcon, $jLabel] = $jenisMap[$iz['jenis_izin']] ?? ['jb-lainnya','📌','Lainnya'];
                        $statusMap = [
                            'pending'   => ['sb-pending',   '⏳', 'Menunggu'],
                            'disetujui' => ['sb-disetujui', '✅', 'Disetujui'],
                            'ditolak'   => ['sb-ditolak',   '❌', 'Ditolak'],
                        ];
                        [$sClass, $sIcon, $sLabel] = $statusMap[$iz['status']] ?? ['sb-pending','⏳','Menunggu'];
                    ?>
                    <tr data-nama="<?= strtolower(sanitize($iz['nama_lengkap'])) ?>"
                        data-nis="<?= sanitize($iz['nis']) ?>">
                        <td>
                            <div class="td-siswa-name"><?= sanitize($iz['nama_lengkap']) ?></div>
                            <div class="td-siswa-nis"><?= sanitize($iz['nis']) ?></div>
                        </td>
                        <td class="hide-sm">
                            <span class="td-kelas"><?= sanitize($iz['nama_kelas']) ?></span>
                        </td>
                        <td>
                            <span class="jenis-badge <?= $jClass ?>"><?= $jIcon ?> <?= $jLabel ?></span>
                        </td>
                        <td class="hide-sm">
                            <div class="td-date"><?= formatTanggal($iz['tanggal_mulai']) ?></div>
                            <?php if ($iz['tanggal_mulai'] !== $iz['tanggal_selesai']): ?>
                            <div class="td-date-sub">s/d <?= formatTanggal($iz['tanggal_selesai']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="hide-sm">
                            <div class="td-date"><?= date('d/m/Y', strtotime($iz['created_at'])) ?></div>
                            <div class="td-date-sub"><?= date('H:i', strtotime($iz['created_at'])) ?> WIB</div>
                        </td>
                        <td>
                            <span class="status-badge <?= $sClass ?>">
                                <span class="sb-dot"></span><?= $sLabel ?>
                            </span>
                        </td>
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
            <?php endif; ?>
        </div>

    </div>
</div>

<script>
// ── Sidebar toggle ──
const sidebar  = document.getElementById('sidebar');
const overlay  = document.getElementById('sidebarOverlay');
const hamBtn   = document.getElementById('hamBtn');

function openSidebar()  { sidebar.classList.add('open');  overlay.classList.add('show'); }
function closeSidebar() { sidebar.classList.remove('open'); overlay.classList.remove('show'); }

hamBtn.addEventListener('click', () => sidebar.classList.contains('open') ? closeSidebar() : openSidebar());
overlay.addEventListener('click', closeSidebar);

// ── Client-side search ──
const searchInput = document.getElementById('searchInput');
let searchTimer;

searchInput.addEventListener('input', function () {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        const q = this.value.toLowerCase().trim();

        // Use server search if has value (redirect)
        const url = new URL(window.location.href);
        if (q.length > 0) {
            url.searchParams.set('q', this.value);
        } else {
            url.searchParams.delete('q');
        }

        // Client-side filter for instant feel
        const rows = document.querySelectorAll('#tableBody tr');
        let visible = 0;
        rows.forEach(row => {
            const nama = row.dataset.nama || '';
            const nis  = row.dataset.nis  || '';
            const match = nama.includes(q) || nis.includes(q);
            row.style.display = match ? '' : 'none';
            if (match) visible++;
        });

        document.querySelector('.toolbar-results strong').textContent = visible;
    }, 200);
});

// Trigger server search on Enter
searchInput.addEventListener('keydown', function(e) {
    if (e.key === 'Enter') {
        const url = new URL(window.location.href);
        if (this.value.trim()) url.searchParams.set('q', this.value.trim());
        else url.searchParams.delete('q');
        window.location = url.toString();
    }
});
</script>
</body>
</html> 