<?php
// guru/laporan.php
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

requireRole('guru');
$user = getCurrentUser();
$db   = getDB();

$bulan  = (int)($_GET['bulan'] ?? date('m'));
$tahun  = (int)($_GET['tahun'] ?? date('Y'));
$bulan  = max(1, min(12, $bulan));
$tahun  = max(2020, min((int)date('Y'), $tahun));

$bulanStr = str_pad($bulan, 2, '0', STR_PAD_LEFT);
$periodeLabel = DateTime::createFromFormat('!m', $bulan)->format('F') . ' ' . $tahun;

// Statistik bulan ini
$stats = $db->query("
    SELECT
        COUNT(*) as total,
        SUM(status='pending')   as pending,
        SUM(status='disetujui') as disetujui,
        SUM(status='ditolak')   as ditolak
    FROM izin
    WHERE MONTH(created_at)=$bulan AND YEAR(created_at)=$tahun
")->fetch_assoc();

// Per jenis izin
$jenisStats = $db->query("
    SELECT jenis_izin, COUNT(*) as c
    FROM izin
    WHERE MONTH(created_at)=$bulan AND YEAR(created_at)=$tahun
    GROUP BY jenis_izin
    ORDER BY c DESC
")->fetch_all(MYSQLI_ASSOC);

// Harian dalam bulan
$harian = $db->query("
    SELECT DAY(created_at) as hari, COUNT(*) as c
    FROM izin
    WHERE MONTH(created_at)=$bulan AND YEAR(created_at)=$tahun
    GROUP BY DAY(created_at)
    ORDER BY hari ASC
")->fetch_all(MYSQLI_ASSOC);
$harianMap = array_column($harian, 'c', 'hari');
$maxHarian = max(array_values($harianMap) ?: [1]);

// Per kelas
$kelasStats = $db->query("
    SELECT k.nama_kelas, COUNT(*) as total,
           SUM(i.status='disetujui') as disetujui,
           SUM(i.status='ditolak') as ditolak
    FROM izin i
    JOIN siswa s ON i.siswa_id = s.id
    JOIN kelas k ON s.kelas_id = k.id
    WHERE MONTH(i.created_at)=$bulan AND YEAR(i.created_at)=$tahun
    GROUP BY k.id, k.nama_kelas
    ORDER BY total DESC
    LIMIT 8
")->fetch_all(MYSQLI_ASSOC);

// Detail semua izin bulan ini
$detail = $db->query("
    SELECT i.*, s.nis, u.nama_lengkap, k.nama_kelas
    FROM izin i
    JOIN siswa s ON i.siswa_id = s.id
    JOIN users u ON s.user_id = u.id
    JOIN kelas k ON s.kelas_id = k.id
    WHERE MONTH(i.created_at)=$bulan AND YEAR(i.created_at)=$tahun
    ORDER BY i.created_at DESC
")->fetch_all(MYSQLI_ASSOC);

$persen = ($stats['total'] > 0) ? round(($stats['disetujui'] / $stats['total']) * 100) : 0;

// Daftar bulan & tahun untuk dropdown
$namaBulan = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
$tahunList = range(date('Y'), 2022);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Bulanan — SIPES</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,700;0,9..144,900;1,9..144,700&family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    :root {
        --bg: #0c0f1a; --bg2: #131728; --surface: #1a1f35; --surface2: #222841; --surface3: #2a3050;
        --border: rgba(255,255,255,.07); --border2: rgba(255,255,255,.12);
        --text: #f0f2ff; --text2: #9aa0c4; --text3: #5d6491;
        --lime: #b8f542; --lime2: #96d425; --lime-dim: rgba(184,245,66,.1);
        --blue: #4f7cff; --amber: #f59e0b; --red: #ff5c5c; --green: #22c55e;
        --sidebar-w: 240px; --topbar-h: 64px;
        --radius-sm: 8px; --radius: 12px; --radius-lg: 18px;
        --shadow: 0 4px 24px rgba(0,0,0,.35);
        --tr: .22s cubic-bezier(.4,0,.2,1);
    }
    html { scroll-behavior: smooth; }
    body { font-family: 'Outfit', sans-serif; background: var(--bg); color: var(--text); min-height: 100vh; display: flex; overflow-x: hidden; }
    ::-webkit-scrollbar { width: 5px; height: 5px; }
    ::-webkit-scrollbar-track { background: transparent; }
    ::-webkit-scrollbar-thumb { background: var(--surface3); border-radius: 4px; }

    /* ── Sidebar ── */
    .sidebar { width: var(--sidebar-w); flex-shrink: 0; background: var(--surface); border-right: 1px solid var(--border); display: flex; flex-direction: column; position: fixed; top: 0; left: 0; bottom: 0; z-index: 100; transition: transform var(--tr); }
    .sidebar-brand { height: var(--topbar-h); display: flex; align-items: center; gap: 10px; padding: 0 20px; border-bottom: 1px solid var(--border); font-family: 'Fraunces', serif; font-size: 1.1rem; font-weight: 900; letter-spacing: -.03em; color: var(--text); flex-shrink: 0; text-decoration: none; }
    .sidebar-brand .badge { background: var(--lime); color: #0c0f1a; padding: 2px 7px; border-radius: 5px; font-family: 'Outfit', sans-serif; font-size: .6rem; font-weight: 700; letter-spacing: .08em; }
    .sidebar-nav { flex: 1; padding: 16px 10px; overflow-y: auto; }
    .nav-label { font-size: .62rem; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; color: var(--text3); padding: 8px 10px 6px; margin-top: 8px; }
    .nav-item { display: flex; align-items: center; gap: 10px; padding: 10px 12px; border-radius: var(--radius-sm); color: var(--text2); text-decoration: none; font-size: .875rem; font-weight: 400; transition: all var(--tr); position: relative; margin-bottom: 2px; }
    .nav-item:hover { background: var(--surface2); color: var(--text); }
    .nav-item.active { background: var(--lime-dim); color: var(--lime); font-weight: 600; }
    .nav-item.active::before { content: ''; position: absolute; left: 0; top: 20%; bottom: 20%; width: 3px; background: var(--lime); border-radius: 0 2px 2px 0; }
    .nav-icon { font-size: 1rem; width: 20px; text-align: center; flex-shrink: 0; }
    .nav-badge { margin-left: auto; background: var(--red); color: #fff; font-size: .65rem; font-weight: 700; padding: 2px 7px; border-radius: 100px; }
    .sidebar-footer { padding: 14px 10px; border-top: 1px solid var(--border); flex-shrink: 0; }
    .user-card { display: flex; align-items: center; gap: 10px; padding: 10px 12px; border-radius: var(--radius-sm); background: var(--surface2); border: 1px solid var(--border); }
    .user-ava { width: 34px; height: 34px; border-radius: 50%; background: var(--lime-dim); border: 1.5px solid rgba(184,245,66,.25); display: grid; place-items: center; font-size: .95rem; flex-shrink: 0; }
    .user-name { font-size: .82rem; font-weight: 600; color: var(--text); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .user-role { font-size: .68rem; color: var(--text3); }
    .sidebar-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.65); z-index: 99; backdrop-filter: blur(4px); }
    .sidebar-overlay.show { display: block; }

    /* ── Topbar ── */
    .topbar { position: fixed; top: 0; right: 0; left: var(--sidebar-w); height: var(--topbar-h); background: rgba(12,15,26,.85); backdrop-filter: blur(18px); border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; padding: 0 32px; z-index: 90; transition: left var(--tr); }
    .topbar-left { display: flex; align-items: center; gap: 14px; }
    .ham-btn { display: none; flex-direction: column; gap: 5px; background: none; border: none; cursor: pointer; padding: 4px; }
    .ham-btn span { display: block; width: 20px; height: 2px; background: var(--text2); border-radius: 1px; }
    .topbar-title { font-family: 'Fraunces', serif; font-size: 1.1rem; font-weight: 700; letter-spacing: -.03em; color: var(--text); }
    .breadcrumb { display: flex; align-items: center; gap: 6px; font-size: .72rem; color: var(--text3); }
    .breadcrumb a { color: var(--text3); text-decoration: none; transition: color var(--tr); }
    .breadcrumb a:hover { color: var(--lime); }
    .topbar-right { display: flex; align-items: center; gap: 10px; }
    .btn-print { display: inline-flex; align-items: center; gap: 6px; padding: 8px 18px; border-radius: var(--radius); background: var(--lime); border: none; color: #0c0f1a; font-size: .82rem; font-weight: 700; font-family: 'Outfit', sans-serif; cursor: pointer; transition: all var(--tr); }
    .btn-print:hover { background: var(--lime2); transform: translateY(-1px); }

    /* ── Main ── */
    .main { margin-left: var(--sidebar-w); padding-top: var(--topbar-h); flex: 1; min-height: 100vh; }
    .content { padding: 32px; max-width: 1280px; }

    /* ── Page header ── */
    .page-hdr { display: flex; align-items: flex-end; justify-content: space-between; margin-bottom: 28px; gap: 20px; flex-wrap: wrap; }
    .eyebrow { font-size: .68rem; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; color: var(--lime); display: flex; align-items: center; gap: 6px; margin-bottom: 6px; }
    .eyebrow::before { content: ''; display: block; width: 14px; height: 2px; background: var(--lime); border-radius: 1px; }
    .page-title { font-family: 'Fraunces', serif; font-size: 1.9rem; font-weight: 900; letter-spacing: -.04em; line-height: 1.05; color: var(--text); }
    .page-title em { font-style: italic; color: var(--lime); }

    /* ── Filter bar ── */
    .filter-bar { display: flex; align-items: center; gap: 10px; margin-bottom: 28px; flex-wrap: wrap; }
    .filter-bar form { display: flex; gap: 10px; flex-wrap: wrap; }
    .fselect { padding: 9px 14px; background: var(--surface); border: 1.5px solid var(--border2); border-radius: var(--radius); color: var(--text); font-size: .875rem; font-family: 'Outfit', sans-serif; outline: none; transition: all var(--tr); cursor: pointer; appearance: none;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' stroke='%235d6491' stroke-width='1.5' fill='none' stroke-linecap='round'/%3E%3C/svg%3E");
        background-repeat: no-repeat; background-position: right 12px center; padding-right: 34px;
    }
    .fselect:focus { border-color: var(--lime); }
    .fselect option { background: var(--surface2); }
    .btn-filter { padding: 9px 20px; background: var(--lime); color: #0c0f1a; border: none; border-radius: var(--radius); font-size: .875rem; font-weight: 700; font-family: 'Outfit', sans-serif; cursor: pointer; transition: all var(--tr); }
    .btn-filter:hover { background: var(--lime2); }
    .periode-badge { display: inline-flex; align-items: center; gap: 8px; background: var(--surface); border: 1px solid var(--border2); border-radius: 100px; padding: 8px 18px; font-size: .82rem; color: var(--text2); margin-left: 8px; }
    .periode-badge strong { color: var(--lime); }

    /* ── Summary cards ── */
    .summary-grid { display: grid; grid-template-columns: repeat(4,1fr); gap: 16px; margin-bottom: 28px; }
    .sum-card { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); padding: 22px 24px; transition: all var(--tr); }
    .sum-card:hover { transform: translateY(-3px); box-shadow: var(--shadow); }
    .sum-top { display: flex; align-items: center; justify-content: space-between; margin-bottom: 14px; }
    .sum-icon { width: 40px; height: 40px; border-radius: 10px; display: grid; place-items: center; font-size: 1.1rem; }
    .si-total  { background: rgba(167,139,250,.12); }
    .si-ok     { background: rgba(34,197,94,.12); }
    .si-tolak  { background: rgba(255,92,92,.12); }
    .si-pct    { background: rgba(184,245,66,.1); }
    .sum-pct-chip { font-size: .72rem; font-weight: 700; padding: 3px 8px; border-radius: 100px; }
    .sum-num { font-family: 'Fraunces', serif; font-size: 2.2rem; font-weight: 900; letter-spacing: -.05em; color: var(--text); line-height: 1; margin-bottom: 4px; }
    .sum-num.lime { color: var(--lime); }
    .sum-num.green { color: var(--green); }
    .sum-num.red   { color: var(--red); }
    .sum-label { font-size: .76rem; color: var(--text3); }

    /* ── Chart grid ── */
    .chart-row { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 24px; }

    /* ── Panel ── */
    .panel { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); overflow: hidden; }
    .panel-head { display: flex; align-items: center; justify-content: space-between; padding: 18px 24px; border-bottom: 1px solid var(--border); }
    .panel-title { font-family: 'Fraunces', serif; font-size: .95rem; font-weight: 700; color: var(--text); letter-spacing: -.02em; }
    .panel-sub { font-size: .75rem; color: var(--text3); margin-top: 1px; }

    /* Harian bar chart */
    .daily-chart { padding: 20px 24px 24px; }
    .daily-bars { display: flex; align-items: flex-end; gap: 6px; height: 110px; }
    .daily-col { flex: 1; display: flex; flex-direction: column; align-items: center; gap: 4px; }
    .daily-bar-wrap { flex: 1; width: 100%; display: flex; align-items: flex-end; }
    .daily-bar { width: 100%; border-radius: 4px 4px 0 0; background: var(--surface3); transition: height 1s ease, background var(--tr); cursor: default; min-height: 3px; position: relative; }
    .daily-bar:hover { background: var(--lime); }
    .daily-bar .tooltip { position: absolute; bottom: calc(100% + 6px); left: 50%; transform: translateX(-50%); background: var(--surface3); border: 1px solid var(--border2); border-radius: 6px; padding: 4px 8px; font-size: .7rem; color: var(--text); white-space: nowrap; opacity: 0; pointer-events: none; transition: opacity .2s; }
    .daily-bar:hover .tooltip { opacity: 1; }
    .daily-day { font-size: .62rem; color: var(--text3); }
    .daily-bar.has-data { background: linear-gradient(180deg, var(--blue), rgba(79,124,255,.5)); }
    .daily-bar.today { background: linear-gradient(180deg, var(--lime), var(--lime2)); }

    /* Jenis pie-like */
    .jenis-chart { padding: 20px 24px; }
    .jenis-row { display: flex; align-items: center; gap: 12px; margin-bottom: 14px; }
    .jenis-row:last-child { margin-bottom: 0; }
    .jenis-icon { font-size: 1.1rem; width: 28px; text-align: center; flex-shrink: 0; }
    .jenis-info { flex: 1; }
    .jenis-label { font-size: .82rem; color: var(--text2); margin-bottom: 5px; display: flex; justify-content: space-between; }
    .jenis-label strong { color: var(--text); font-weight: 600; }
    .jenis-track { height: 7px; background: var(--surface3); border-radius: 4px; overflow: hidden; }
    .jenis-fill { height: 100%; border-radius: 4px; transition: width 1.2s ease; }
    .jf-sakit    { background: linear-gradient(90deg,#ff5c5c,#ff8080); }
    .jf-keluarga { background: linear-gradient(90deg,#4f7cff,#7b9fff); }
    .jf-sekolah  { background: linear-gradient(90deg,var(--lime),var(--lime2)); }
    .jf-lainnya  { background: linear-gradient(90deg,var(--surface3),var(--text3)); }

    /* ── Per kelas table ── */
    .panel-kelas { margin-bottom: 24px; }
    .kt { width: 100%; border-collapse: collapse; font-size: .84rem; }
    .kt thead tr { background: var(--surface2); }
    .kt th { padding: 10px 20px; text-align: left; font-size: .65rem; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; color: var(--text3); }
    .kt th:first-child { padding-left: 24px; }
    .kt th:last-child  { padding-right: 24px; text-align: right; }
    .kt tbody tr { border-bottom: 1px solid var(--border); transition: background var(--tr); }
    .kt tbody tr:last-child { border-bottom: none; }
    .kt tbody tr:hover { background: rgba(255,255,255,.02); }
    .kt td { padding: 12px 20px; color: var(--text2); }
    .kt td:first-child { padding-left: 24px; color: var(--text); font-weight: 600; }
    .kt td:last-child  { padding-right: 24px; text-align: right; }
    .pct-pill { display: inline-block; padding: 2px 8px; border-radius: 100px; font-size: .72rem; font-weight: 700; }
    .pct-hi  { background: rgba(34,197,94,.1); color: var(--green); }
    .pct-mid { background: rgba(245,158,11,.1); color: var(--amber); }
    .pct-low { background: rgba(255,92,92,.1);  color: var(--red); }

    /* ── Detail table ── */
    .dt { width: 100%; border-collapse: collapse; font-size: .83rem; }
    .dt thead tr { background: var(--surface2); }
    .dt th { padding: 10px 18px; text-align: left; font-size: .63rem; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; color: var(--text3); white-space: nowrap; }
    .dt th:first-child { padding-left: 24px; }
    .dt th:last-child  { padding-right: 24px; }
    .dt tbody tr { border-bottom: 1px solid var(--border); transition: background var(--tr); }
    .dt tbody tr:last-child { border-bottom: none; }
    .dt tbody tr:hover { background: rgba(255,255,255,.02); }
    .dt td { padding: 12px 18px; color: var(--text2); vertical-align: middle; }
    .dt td:first-child { padding-left: 24px; }
    .dt td:last-child  { padding-right: 24px; }
    .td-name { font-weight: 600; color: var(--text); }
    .td-nis  { font-size: .72rem; color: var(--text3); font-family: monospace; }
    .td-kelas-chip { display: inline-flex; padding: 2px 9px; border-radius: 6px; background: var(--surface2); border: 1px solid var(--border2); font-size: .72rem; font-weight: 600; color: var(--text3); }
    .jenis-badge { display: inline-flex; align-items: center; gap: 4px; padding: 3px 9px; border-radius: 100px; font-size: .72rem; font-weight: 600; }
    .jb-sakit    { background: rgba(255,92,92,.1); color: #ff9a9a; }
    .jb-keluarga { background: rgba(79,124,255,.1); color: #7b9fff; }
    .jb-sekolah  { background: rgba(184,245,66,.1); color: var(--lime); }
    .jb-lainnya  { background: rgba(255,255,255,.05); color: var(--text3); }
    .status-badge { display: inline-flex; align-items: center; gap: 4px; padding: 3px 9px; border-radius: 100px; font-size: .72rem; font-weight: 700; }
    .sb-pending   { background: rgba(245,158,11,.1); color: var(--amber); }
    .sb-disetujui { background: rgba(34,197,94,.1);  color: var(--green); }
    .sb-ditolak   { background: rgba(255,92,92,.1);  color: var(--red); }
    .sb-dot { width: 5px; height: 5px; border-radius: 50%; background: currentColor; }
    .empty-state { text-align: center; padding: 60px 24px; }
    .empty-icon  { font-size: 3rem; opacity: .3; margin-bottom: 14px; }
    .empty-state h3 { font-family: 'Fraunces', serif; font-size: 1.1rem; font-weight: 700; color: var(--text2); margin-bottom: 6px; }
    .empty-state p  { font-size: .83rem; color: var(--text3); font-weight: 300; }

    /* ── Responsive ── */
    @media (max-width: 900px) {
        .sidebar { transform: translateX(-100%); }
        .sidebar.open { transform: translateX(0); box-shadow: var(--shadow); }
        .topbar { left: 0; } .main { margin-left: 0; } .ham-btn { display: flex; }
        .content { padding: 20px 16px; } .chart-row { grid-template-columns: 1fr; }
        .summary-grid { grid-template-columns: 1fr 1fr; }
    }
    @media (max-width: 560px) {
        .summary-grid { grid-template-columns: 1fr 1fr; }
        .dt th.hide-sm, .dt td.hide-sm { display: none; }
    }

    /* Print */
    @media print {
        .sidebar, .topbar, .filter-bar, .ham-btn, .btn-print, .sidebar-overlay { display: none !important; }
        .main { margin-left: 0 !important; padding-top: 0 !important; }
        body { background: #fff; color: #000; }
        .panel, .sum-card { border: 1px solid #ddd !important; background: #fff !important; }
        .sum-num, .page-title { color: #000 !important; }
    }
    </style>
</head>
<body>

<!-- ══ SIDEBAR ══ -->
<aside class="sidebar" id="sidebar">
    <a href="<?= BASE_URL ?>/guru/dashboard.php" class="sidebar-brand">SIPES <span class="badge">BETA</span></a>
    <nav class="sidebar-nav">
        <div class="nav-label">Menu Utama</div>
        <a href="<?= BASE_URL ?>/guru/dashboard.php" class="nav-item"><span class="nav-icon">📊</span> Dashboard</a>
        <a href="<?= BASE_URL ?>/guru/daftar_izin.php" class="nav-item">
            <span class="nav-icon">📋</span> Daftar Izin
            <?php
            $pCount = $db->query("SELECT COUNT(*) as c FROM izin WHERE status='pending'")->fetch_assoc()['c'];
            if ($pCount > 0): ?><span class="nav-badge"><?= $pCount ?></span><?php endif; ?>
        </a>
        <a href="<?= BASE_URL ?>/guru/riwayat.php" class="nav-item"><span class="nav-icon">📁</span> Riwayat</a>
        <div class="nav-label">Laporan</div>
        <a href="<?= BASE_URL ?>/guru/laporan.php" class="nav-item active"><span class="nav-icon">📈</span> Laporan Bulanan</a>
        <a href="<?= BASE_URL ?>/guru/rekap_siswa.php" class="nav-item"><span class="nav-icon">👥</span> Rekap Siswa</a>
        <div class="nav-label">Akun</div>
        <a href="<?= BASE_URL ?>/auth/logout.php" class="nav-item"><span class="nav-icon">🚪</span> Keluar</a>
    </nav>
    <div class="sidebar-footer">
        <div class="user-card">
            <div class="user-ava">👤</div>
            <div><div class="user-name"><?= sanitize($_SESSION['nama'] ?? 'Guru') ?></div><div class="user-role">Guru Piket</div></div>
        </div>
    </div>
</aside>
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<!-- ══ TOPBAR ══ -->
<div class="topbar">
    <div class="topbar-left">
        <button class="ham-btn" id="hamBtn"><span></span><span></span><span></span></button>
        <div>
            <div class="topbar-title">Laporan Bulanan</div>
            <div class="breadcrumb">
                <a href="<?= BASE_URL ?>/guru/dashboard.php">Dashboard</a>
                <span>›</span><span>Laporan Bulanan</span>
            </div>
        </div>
    </div>
    <div class="topbar-right">
        <button class="btn-print" onclick="window.print()">🖨️ Cetak Laporan</button>
    </div>
</div>

<!-- ══ MAIN ══ -->
<div class="main"><div class="content">

    <!-- Header -->
    <div class="page-hdr">
        <div>
            <div class="eyebrow">Laporan</div>
            <div class="page-title">Laporan <em>Bulanan</em></div>
        </div>
    </div>

    <!-- Filter -->
    <div class="filter-bar">
        <form method="GET">
            <select name="bulan" class="fselect">
                <?php foreach ($namaBulan as $i => $nm): ?>
                <option value="<?= $i+1 ?>" <?= ($bulan===$i+1)?'selected':'' ?>><?= $nm ?></option>
                <?php endforeach; ?>
            </select>
            <select name="tahun" class="fselect">
                <?php foreach ($tahunList as $y): ?>
                <option value="<?= $y ?>" <?= ($tahun===$y)?'selected':'' ?>><?= $y ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn-filter">Tampilkan</button>
        </form>
        <div class="periode-badge">📅 Periode: <strong><?= $periodeLabel ?></strong></div>
    </div>

    <!-- Summary cards -->
    <div class="summary-grid">
        <div class="sum-card">
            <div class="sum-top"><div class="sum-icon si-total">📋</div></div>
            <div class="sum-num"><?= $stats['total'] ?></div>
            <div class="sum-label">Total Pengajuan</div>
        </div>
        <div class="sum-card">
            <div class="sum-top"><div class="sum-icon si-ok">✅</div></div>
            <div class="sum-num green"><?= $stats['disetujui'] ?></div>
            <div class="sum-label">Disetujui</div>
        </div>
        <div class="sum-card">
            <div class="sum-top"><div class="sum-icon si-tolak">❌</div></div>
            <div class="sum-num red"><?= $stats['ditolak'] ?></div>
            <div class="sum-label">Ditolak</div>
        </div>
        <div class="sum-card">
            <div class="sum-top"><div class="sum-icon si-pct">📊</div></div>
            <div class="sum-num lime"><?= $persen ?>%</div>
            <div class="sum-label">Tingkat Persetujuan</div>
        </div>
    </div>

    <!-- Charts -->
    <div class="chart-row">
        <!-- Daily bar chart -->
        <div class="panel">
            <div class="panel-head">
                <div><div class="panel-title">Pengajuan Harian</div><div class="panel-sub"><?= $periodeLabel ?></div></div>
            </div>
            <div class="daily-chart">
                <?php
                $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $bulan, $tahun);
                $today = (int)date('j');
                $isCurrentMonth = ($bulan == (int)date('m') && $tahun == (int)date('Y'));
                ?>
                <div class="daily-bars">
                    <?php for ($d = 1; $d <= $daysInMonth; $d++):
                        $c  = $harianMap[$d] ?? 0;
                        $h  = $maxHarian > 0 ? max(4, round(($c / $maxHarian) * 100)) : 4;
                        $cls = $c > 0 ? 'has-data' : '';
                        $cls .= ($isCurrentMonth && $d === $today) ? ' today' : '';
                    ?>
                    <div class="daily-col">
                        <div class="daily-bar-wrap">
                            <div class="daily-bar <?= $cls ?>" style="height:<?= $h ?>px">
                                <?php if ($c > 0): ?><div class="tooltip"><?= $d ?>/<?= $bulanStr ?>: <?= $c ?> izin</div><?php endif; ?>
                            </div>
                        </div>
                        <?php if ($d % 5 === 0 || $d === 1): ?><div class="daily-day"><?= $d ?></div><?php else: ?><div class="daily-day">&nbsp;</div><?php endif; ?>
                    </div>
                    <?php endfor; ?>
                </div>
            </div>
        </div>

        <!-- Jenis breakdown -->
        <div class="panel">
            <div class="panel-head">
                <div><div class="panel-title">Breakdown Jenis Izin</div><div class="panel-sub">Distribusi berdasarkan jenis</div></div>
            </div>
            <div class="jenis-chart">
                <?php
                $jenisBreakdown = [
                    'sakit'              => ['🤒','Sakit',          'jf-sakit'],
                    'keperluan_keluarga' => ['👨‍👩‍👧','Keperluan Keluarga','jf-keluarga'],
                    'kegiatan_sekolah'   => ['🏫','Kegiatan Sekolah','jf-sekolah'],
                    'lainnya'            => ['📌','Lainnya',         'jf-lainnya'],
                ];
                $jMap  = array_column($jenisStats, 'c', 'jenis_izin');
                $maxJ  = max(array_values($jMap) ?: [1]);
                foreach ($jenisBreakdown as $key => [$icon, $label, $cls]):
                    $val = $jMap[$key] ?? 0; $w = $maxJ > 0 ? round(($val/$maxJ)*100) : 0;
                ?>
                <div class="jenis-row">
                    <div class="jenis-icon"><?= $icon ?></div>
                    <div class="jenis-info">
                        <div class="jenis-label"><span><?= $label ?></span><strong><?= $val ?></strong></div>
                        <div class="jenis-track"><div class="jenis-fill <?= $cls ?>" style="width:<?= $w ?>%"></div></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Per kelas -->
    <?php if (!empty($kelasStats)): ?>
    <div class="panel panel-kelas">
        <div class="panel-head">
            <div><div class="panel-title">Pengajuan per Kelas</div><div class="panel-sub">Top kelas berdasarkan jumlah pengajuan</div></div>
        </div>
        <div style="overflow-x:auto">
            <table class="kt">
                <thead><tr><th>Kelas</th><th>Total</th><th>Disetujui</th><th>Ditolak</th><th>Tingkat Persetujuan</th></tr></thead>
                <tbody>
                <?php foreach ($kelasStats as $row):
                    $p  = $row['total'] > 0 ? round(($row['disetujui']/$row['total'])*100) : 0;
                    $pc = $p >= 75 ? 'pct-hi' : ($p >= 40 ? 'pct-mid' : 'pct-low');
                ?>
                <tr>
                    <td><?= sanitize($row['nama_kelas']) ?></td>
                    <td><?= $row['total'] ?></td>
                    <td style="color:var(--green)"><?= $row['disetujui'] ?></td>
                    <td style="color:var(--red)"><?= $row['ditolak'] ?></td>
                    <td><span class="pct-pill <?= $pc ?>"><?= $p ?>%</span></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- Detail semua izin -->
    <div class="panel">
        <div class="panel-head">
            <div><div class="panel-title">Detail Semua Izin</div><div class="panel-sub"><?= count($detail) ?> record ditemukan</div></div>
        </div>
        <?php if (empty($detail)): ?>
        <div class="empty-state">
            <div class="empty-icon">📭</div>
            <h3>Tidak Ada Data</h3>
            <p>Belum ada pengajuan izin pada periode ini.</p>
        </div>
        <?php else: ?>
        <div style="overflow-x:auto">
            <table class="dt">
                <thead>
                    <tr>
                        <th>Siswa</th>
                        <th class="hide-sm">Kelas</th>
                        <th>Jenis</th>
                        <th class="hide-sm">Tanggal Izin</th>
                        <th>Status</th>
                        <th class="hide-sm">Diajukan</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($detail as $row):
                    $jMap2 = ['sakit'=>['jb-sakit','🤒','Sakit'],'keperluan_keluarga'=>['jb-keluarga','👨‍👩‍👧','Keluarga'],'kegiatan_sekolah'=>['jb-sekolah','🏫','Sekolah'],'lainnya'=>['jb-lainnya','📌','Lainnya']];
                    [$jc,$ji,$jl] = $jMap2[$row['jenis_izin']] ?? ['jb-lainnya','📌','Lainnya'];
                    $sMap = ['pending'=>['sb-pending','Menunggu'],'disetujui'=>['sb-disetujui','Disetujui'],'ditolak'=>['sb-ditolak','Ditolak']];
                    [$sc,$sl] = $sMap[$row['status']] ?? ['sb-pending','Menunggu'];
                ?>
                <tr>
                    <td><div class="td-name"><?= sanitize($row['nama_lengkap']) ?></div><div class="td-nis"><?= sanitize($row['nis']) ?></div></td>
                    <td class="hide-sm"><span class="td-kelas-chip"><?= sanitize($row['nama_kelas']) ?></span></td>
                    <td><span class="jenis-badge <?= $jc ?>"><?= $ji ?> <?= $jl ?></span></td>
                    <td class="hide-sm"><?= formatTanggal($row['tanggal_mulai']) ?><?php if ($row['tanggal_mulai'] !== $row['tanggal_selesai']): ?><br><small style="color:var(--text3)">s/d <?= formatTanggal($row['tanggal_selesai']) ?></small><?php endif; ?></td>
                    <td><span class="status-badge <?= $sc ?>"><span class="sb-dot"></span><?= $sl ?></span></td>
                    <td class="hide-sm" style="font-size:.78rem;color:var(--text3)"><?= date('d/m/Y H:i', strtotime($row['created_at'])) ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

</div></div>

<script>
const sidebar = document.getElementById('sidebar');
const overlay = document.getElementById('sidebarOverlay');
document.getElementById('hamBtn').addEventListener('click', () => { sidebar.classList.toggle('open'); overlay.classList.toggle('show'); });
overlay.addEventListener('click', () => { sidebar.classList.remove('open'); overlay.classList.remove('show'); });

// Animate bars on load
document.querySelectorAll('.jenis-fill').forEach(el => {
    const w = el.style.width; el.style.width = '0';
    requestAnimationFrame(() => setTimeout(() => { el.style.width = w; }, 120));
});
</script>
</body>
</html>