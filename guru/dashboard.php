<?php
// guru/dashboard.php
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

requireRole('guru');
$user = getCurrentUser();
$db   = getDB();

// Statistik
$pending   = $db->query("SELECT COUNT(*) as c FROM izin WHERE status='pending'")->fetch_assoc()['c'];
$disetujui = $db->query("SELECT COUNT(*) as c FROM izin WHERE status='disetujui'")->fetch_assoc()['c'];
$ditolak   = $db->query("SELECT COUNT(*) as c FROM izin WHERE status='ditolak'")->fetch_assoc()['c'];
$total     = $pending + $disetujui + $ditolak;

// Izin per jenis (untuk mini chart)
$jenisData = $db->query("
    SELECT jenis_izin, COUNT(*) as c FROM izin GROUP BY jenis_izin
")->fetch_all(MYSQLI_ASSOC);
$jenisCounts = array_column($jenisData, 'c', 'jenis_izin');

// Aktivitas 7 hari terakhir
$weekly = $db->query("
    SELECT DATE(created_at) as tgl, COUNT(*) as c
    FROM izin
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    GROUP BY DATE(created_at)
    ORDER BY tgl ASC
")->fetch_all(MYSQLI_ASSOC);

// Izin pending terbaru
$izins = $db->query("
    SELECT i.*, s.nis, u.nama_lengkap, k.nama_kelas
    FROM izin i
    JOIN siswa s ON i.siswa_id = s.id
    JOIN users u ON s.user_id = u.id
    JOIN kelas k ON s.kelas_id = k.id
    WHERE i.status = 'pending'
    ORDER BY i.created_at ASC
    LIMIT 8
")->fetch_all(MYSQLI_ASSOC);

// Izin disetujui hari ini (gunakan created_at jika kolom updated_at tidak ada)
$todayApproved = $db->query("
    SELECT COUNT(*) as c FROM izin
    WHERE status='disetujui' AND DATE(created_at) = CURDATE()
")->fetch_assoc()['c'];

$persen = $total > 0 ? round(($disetujui / $total) * 100) : 0;
$jam    = (int)date('H');
$greeting = $jam < 11 ? 'Selamat Pagi' : ($jam < 15 ? 'Selamat Siang' : ($jam < 18 ? 'Selamat Sore' : 'Selamat Malam'));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard — SIPES</title>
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
        --purple:    #a78bfa;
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

    ::-webkit-scrollbar { width: 5px; height: 5px; }
    ::-webkit-scrollbar-track { background: transparent; }
    ::-webkit-scrollbar-thumb { background: var(--surface3); border-radius: 4px; }

    /* ══════════════ SIDEBAR ══════════════ */
    .sidebar {
        width: var(--sidebar-w); flex-shrink: 0;
        background: var(--surface);
        border-right: 1px solid var(--border);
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
        text-decoration: none;
    }
    .sidebar-brand .badge {
        background: var(--lime); color: #0c0f1a;
        padding: 2px 7px; border-radius: 5px;
        font-family: 'Outfit', sans-serif;
        font-size: .6rem; font-weight: 700; letter-spacing: .08em;
    }
    .sidebar-nav { flex: 1; padding: 16px 10px; overflow-y: auto; }
    .nav-label {
        font-size: .62rem; font-weight: 700; letter-spacing: .12em;
        text-transform: uppercase; color: var(--text3);
        padding: 8px 10px 6px; margin-top: 8px;
    }
    .nav-item {
        display: flex; align-items: center; gap: 10px;
        padding: 10px 12px; border-radius: var(--radius-sm);
        color: var(--text2); text-decoration: none;
        font-size: .875rem; font-weight: 400;
        transition: all var(--tr); position: relative; margin-bottom: 2px;
    }
    .nav-item:hover { background: var(--surface2); color: var(--text); }
    .nav-item.active {
        background: var(--lime-dim); color: var(--lime); font-weight: 600;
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
    .sidebar-footer { padding: 14px 10px; border-top: 1px solid var(--border); flex-shrink: 0; }
    .user-card {
        display: flex; align-items: center; gap: 10px;
        padding: 10px 12px; border-radius: var(--radius-sm);
        background: var(--surface2); border: 1px solid var(--border);
    }
    .user-ava {
        width: 34px; height: 34px; border-radius: 50%;
        background: var(--lime-dim); border: 1.5px solid rgba(184,245,66,.25);
        display: grid; place-items: center; font-size: .95rem; flex-shrink: 0;
    }
    .user-name { font-size: .82rem; font-weight: 600; color: var(--text); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .user-role { font-size: .68rem; color: var(--text3); }

    /* ══════════════ TOPBAR ══════════════ */
    .topbar {
        position: fixed; top: 0; right: 0; left: var(--sidebar-w);
        height: var(--topbar-h);
        background: rgba(12,15,26,.85);
        backdrop-filter: blur(18px);
        border-bottom: 1px solid var(--border);
        display: flex; align-items: center; justify-content: space-between;
        padding: 0 32px; z-index: 90; transition: left var(--tr);
    }
    .topbar-left { display: flex; align-items: center; gap: 14px; }
    .ham-btn {
        display: none; flex-direction: column; gap: 5px;
        background: none; border: none; cursor: pointer; padding: 4px;
    }
    .ham-btn span { display: block; width: 20px; height: 2px; background: var(--text2); border-radius: 1px; transition: var(--tr); }
    .topbar-title { font-family: 'Fraunces', serif; font-size: 1.1rem; font-weight: 700; letter-spacing: -.03em; color: var(--text); }
    .topbar-sub   { font-size: .72rem; color: var(--text3); margin-top: 1px; }
    .topbar-right { display: flex; align-items: center; gap: 10px; }
    .topbar-btn {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 8px 16px; border-radius: var(--radius);
        background: var(--surface); border: 1px solid var(--border2);
        color: var(--text2); text-decoration: none;
        font-size: .8rem; font-weight: 500; transition: all var(--tr);
    }
    .topbar-btn:hover { border-color: var(--lime); color: var(--lime); }
    .topbar-btn.lime { background: var(--lime); color: #0c0f1a; border-color: transparent; font-weight: 700; }
    .topbar-btn.lime:hover { background: var(--lime2); color: #0c0f1a; }

    /* ══════════════ MAIN ══════════════ */
    .main { margin-left: var(--sidebar-w); padding-top: var(--topbar-h); flex: 1; min-height: 100vh; }
    .content { padding: 32px; max-width: 1280px; }

    /* ── Greeting banner ── */
    .greeting-banner {
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: var(--radius-lg);
        padding: 28px 32px;
        display: flex; align-items: center; justify-content: space-between;
        gap: 20px; margin-bottom: 28px;
        position: relative; overflow: hidden;
    }
    .greeting-banner::before {
        content: '';
        position: absolute; top: 0; left: 0; right: 0; height: 2px;
        background: linear-gradient(90deg, var(--lime), var(--blue), transparent);
    }
    .greeting-banner::after {
        content: '';
        position: absolute; right: -40px; top: -40px;
        width: 200px; height: 200px; border-radius: 50%;
        background: radial-gradient(circle, rgba(184,245,66,.06) 0%, transparent 70%);
        pointer-events: none;
    }
    .greeting-left { position: relative; z-index: 1; }
    .greeting-time {
        font-size: .72rem; font-weight: 700; letter-spacing: .12em;
        text-transform: uppercase; color: var(--lime); margin-bottom: 8px;
        display: flex; align-items: center; gap: 6px;
    }
    .greeting-time::before { content: ''; display: block; width: 14px; height: 2px; background: var(--lime); border-radius: 1px; }
    .greeting-title {
        font-family: 'Fraunces', serif; font-size: 1.6rem; font-weight: 900;
        letter-spacing: -.04em; color: var(--text); line-height: 1.1;
    }
    .greeting-title em { font-style: italic; color: var(--lime); }
    .greeting-sub { font-size: .875rem; color: var(--text2); margin-top: 6px; font-weight: 300; }
    .greeting-right { display: flex; gap: 12px; flex-shrink: 0; flex-wrap: wrap; }
    .greeting-chip {
        display: flex; align-items: center; gap: 8px;
        background: var(--surface2); border: 1px solid var(--border2);
        border-radius: 100px; padding: 9px 16px;
        font-size: .8rem; color: var(--text2); font-weight: 400;
        white-space: nowrap;
    }
    .greeting-chip .chip-val { font-weight: 700; color: var(--text); }
    .greeting-chip.hi { border-color: rgba(184,245,66,.2); }
    .greeting-chip.hi .chip-val { color: var(--lime); }

    /* ── Stat cards grid ── */
    .stats-grid {
        display: grid; grid-template-columns: repeat(4, 1fr);
        gap: 16px; margin-bottom: 28px;
    }
    .stat-card {
        background: var(--surface); border: 1px solid var(--border);
        border-radius: var(--radius-lg); padding: 22px 24px;
        position: relative; overflow: hidden;
        transition: all var(--tr); cursor: default;
    }
    .stat-card::after {
        content: ''; position: absolute; inset: 0;
        opacity: 0; transition: opacity var(--tr);
        border-radius: var(--radius-lg);
    }
    .stat-card:hover { transform: translateY(-3px); box-shadow: var(--shadow); }
    .stat-card:hover::after { opacity: 1; }
    .sc-top { display: flex; align-items: flex-start; justify-content: space-between; margin-bottom: 16px; }
    .sc-icon {
        width: 42px; height: 42px; border-radius: 12px;
        display: grid; place-items: center; font-size: 1.2rem; flex-shrink: 0;
    }
    .sc-icon.amber  { background: rgba(245,158,11,.12); }
    .sc-icon.green  { background: rgba(34,197,94,.12); }
    .sc-icon.red    { background: rgba(255,92,92,.12); }
    .sc-icon.purple { background: rgba(167,139,250,.12); }
    .sc-trend {
        font-size: .7rem; font-weight: 600; padding: 3px 8px;
        border-radius: 100px; letter-spacing: .02em;
    }
    .trend-up   { background: rgba(34,197,94,.1); color: var(--green); }
    .trend-down { background: rgba(255,92,92,.1); color: var(--red); }
    .trend-neu  { background: var(--surface2); color: var(--text3); }
    .sc-num {
        font-family: 'Fraunces', serif; font-size: 2.4rem; font-weight: 900;
        letter-spacing: -.06em; line-height: 1; color: var(--text);
        margin-bottom: 4px;
    }
    .sc-label { font-size: .78rem; color: var(--text3); font-weight: 400; letter-spacing: .02em; }
    .sc-bar {
        height: 3px; border-radius: 2px;
        background: var(--surface3); margin-top: 16px; overflow: hidden;
    }
    .sc-bar-fill { height: 100%; border-radius: 2px; transition: width 1s ease; }
    .fill-amber  { background: var(--amber); }
    .fill-green  { background: var(--green); }
    .fill-red    { background: var(--red); }
    .fill-purple { background: var(--purple); }

    /* ── Grid bawah ── */
    .bottom-grid {
        display: grid; grid-template-columns: 1fr 340px;
        gap: 20px;
    }

    /* ── Panel card ── */
    .panel {
        background: var(--surface); border: 1px solid var(--border);
        border-radius: var(--radius-lg); overflow: hidden;
    }
    .panel-header {
        display: flex; align-items: center; justify-content: space-between;
        padding: 20px 24px; border-bottom: 1px solid var(--border);
    }
    .panel-header-left { display: flex; align-items: center; gap: 12px; }
    .panel-title {
        font-family: 'Fraunces', serif; font-size: 1rem; font-weight: 700;
        color: var(--text); letter-spacing: -.02em;
    }
    .panel-count {
        background: var(--lime); color: #0c0f1a;
        font-size: .68rem; font-weight: 700; padding: 3px 9px;
        border-radius: 100px; letter-spacing: .04em;
    }
    .panel-count.red { background: var(--red); color: #fff; }
    .panel-link {
        display: inline-flex; align-items: center; gap: 5px;
        font-size: .78rem; font-weight: 600; color: var(--text3);
        text-decoration: none; transition: color var(--tr);
        padding: 6px 12px; border-radius: var(--radius-sm);
        border: 1px solid var(--border);
    }
    .panel-link:hover { border-color: var(--lime); color: var(--lime); }

    /* Table inside panel */
    .ptable { width: 100%; border-collapse: collapse; font-size: .84rem; }
    .ptable thead tr { background: var(--surface2); }
    .ptable th {
        padding: 11px 20px; text-align: left;
        font-size: .65rem; font-weight: 700; letter-spacing: .1em;
        text-transform: uppercase; color: var(--text3); white-space: nowrap;
    }
    .ptable th:first-child { padding-left: 24px; }
    .ptable th:last-child  { padding-right: 24px; text-align: right; }
    .ptable tbody tr {
        border-bottom: 1px solid var(--border);
        transition: background var(--tr);
    }
    .ptable tbody tr:last-child { border-bottom: none; }
    .ptable tbody tr:hover { background: rgba(255,255,255,.02); }
    .ptable td { padding: 14px 20px; color: var(--text2); vertical-align: middle; }
    .ptable td:first-child { padding-left: 24px; }
    .ptable td:last-child  { padding-right: 24px; text-align: right; }

    .td-name { font-weight: 600; color: var(--text); font-size: .88rem; }
    .td-nis  { font-size: .72rem; color: var(--text3); font-family: monospace; letter-spacing: .04em; margin-top: 2px; }
    .td-kelas {
        display: inline-flex; align-items: center;
        background: var(--surface2); border: 1px solid var(--border2);
        border-radius: 6px; padding: 3px 10px;
        font-size: .72rem; font-weight: 600; color: var(--text3);
    }
    .td-alasan {
        max-width: 200px; overflow: hidden; text-overflow: ellipsis;
        white-space: nowrap; font-size: .8rem; color: var(--text3);
    }

    .jenis-badge {
        display: inline-flex; align-items: center; gap: 4px;
        padding: 3px 9px; border-radius: 100px; font-size: .72rem; font-weight: 600;
    }
    .jb-sakit    { background: rgba(255,92,92,.1);   color: #ff9a9a; }
    .jb-keluarga { background: rgba(79,124,255,.1);  color: #7b9fff; }
    .jb-sekolah  { background: rgba(184,245,66,.1);  color: var(--lime); }
    .jb-lainnya  { background: rgba(255,255,255,.05); color: var(--text3); }

    .btn-detail {
        display: inline-flex; align-items: center; gap: 5px;
        padding: 6px 12px; border-radius: var(--radius-sm);
        background: var(--surface2); border: 1px solid var(--border2);
        color: var(--text2); text-decoration: none; font-size: .76rem; font-weight: 600;
        transition: all var(--tr); white-space: nowrap;
    }
    .btn-detail:hover { border-color: var(--lime); color: var(--lime); background: var(--lime-dim); }

    /* Empty state */
    .empty-panel {
        text-align: center; padding: 56px 24px;
    }
    .empty-icon { font-size: 3rem; opacity: .35; margin-bottom: 14px; }
    .empty-panel h3 { font-family: 'Fraunces', serif; font-size: 1.1rem; font-weight: 700; color: var(--text2); margin-bottom: 6px; }
    .empty-panel p  { font-size: .83rem; color: var(--text3); font-weight: 300; }

    /* ── Right sidebar panels ── */
    .right-col { display: flex; flex-direction: column; gap: 20px; }

    /* Mini bar chart */
    .chart-body { padding: 20px 24px; }
    .chart-row {
        display: flex; align-items: center; gap: 12px; margin-bottom: 14px;
    }
    .chart-row:last-child { margin-bottom: 0; }
    .chart-label { font-size: .78rem; color: var(--text2); width: 110px; flex-shrink: 0; white-space: nowrap; }
    .chart-track {
        flex: 1; height: 8px; background: var(--surface3);
        border-radius: 4px; overflow: hidden;
    }
    .chart-fill { height: 100%; border-radius: 4px; transition: width 1.2s cubic-bezier(.4,0,.2,1); }
    .cf-sakit    { background: linear-gradient(90deg, #ff5c5c, #ff8080); }
    .cf-keluarga { background: linear-gradient(90deg, #4f7cff, #7b9fff); }
    .cf-sekolah  { background: linear-gradient(90deg, var(--lime), var(--lime2)); }
    .cf-lainnya  { background: linear-gradient(90deg, var(--surface3), var(--text3)); }
    .chart-val { font-size: .78rem; font-weight: 700; color: var(--text2); width: 28px; text-align: right; flex-shrink: 0; }

    /* Approval rate donut */
    .approval-body { padding: 24px; text-align: center; }
    .donut-wrap { position: relative; display: inline-block; width: 100px; height: 100px; margin-bottom: 16px; }
    .donut-svg { transform: rotate(-90deg); }
    .donut-bg   { fill: none; stroke: var(--surface3); stroke-width: 10; }
    .donut-fill { fill: none; stroke: var(--lime); stroke-width: 10; stroke-linecap: round; transition: stroke-dashoffset 1.5s ease; }
    .donut-center {
        position: absolute; inset: 0; display: flex;
        flex-direction: column; align-items: center; justify-content: center;
    }
    .donut-pct {
        font-family: 'Fraunces', serif; font-size: 1.3rem; font-weight: 900;
        color: var(--lime); letter-spacing: -.04em; line-height: 1;
    }
    .donut-sub { font-size: .6rem; color: var(--text3); font-weight: 400; margin-top: 1px; }
    .approval-label { font-size: .85rem; color: var(--text2); font-weight: 300; }
    .approval-label strong { color: var(--text); }
    .approval-pills { display: flex; gap: 8px; justify-content: center; margin-top: 14px; flex-wrap: wrap; }
    .approval-pill {
        display: flex; align-items: center; gap: 5px;
        font-size: .72rem; color: var(--text3);
    }
    .pill-dot { width: 8px; height: 8px; border-radius: 2px; flex-shrink: 0; }

    /* Activity feed */
    .activity-body { padding: 8px 0; }
    .activity-item {
        display: flex; gap: 12px; align-items: flex-start;
        padding: 12px 24px; border-bottom: 1px solid var(--border);
        transition: background var(--tr);
    }
    .activity-item:last-child { border-bottom: none; }
    .activity-item:hover { background: rgba(255,255,255,.02); }
    .act-dot {
        width: 8px; height: 8px; border-radius: 50%; flex-shrink: 0; margin-top: 5px;
    }
    .act-amber  { background: var(--amber); box-shadow: 0 0 6px var(--amber); }
    .act-green  { background: var(--green); box-shadow: 0 0 6px var(--green); }
    .act-red    { background: var(--red);   box-shadow: 0 0 6px var(--red); }
    .act-body   { flex: 1; min-width: 0; }
    .act-text   { font-size: .82rem; color: var(--text2); line-height: 1.4; }
    .act-text strong { color: var(--text); }
    .act-time   { font-size: .7rem; color: var(--text3); margin-top: 3px; }

    /* ── Sidebar overlay mobile ── */
    .sidebar-overlay {
        display: none; position: fixed; inset: 0; background: rgba(0,0,0,.65);
        z-index: 99; backdrop-filter: blur(4px);
    }
    .sidebar-overlay.show { display: block; }

    /* ══════════════ RESPONSIVE ══════════════ */
    @media (max-width: 1100px) {
        .bottom-grid { grid-template-columns: 1fr; }
        .right-col { display: grid; grid-template-columns: 1fr 1fr; }
        .stats-grid { grid-template-columns: repeat(2, 1fr); }
    }
    @media (max-width: 900px) {
        .sidebar { transform: translateX(-100%); }
        .sidebar.open { transform: translateX(0); box-shadow: 0 0 60px rgba(0,0,0,.6); }
        .topbar { left: 0; }
        .main { margin-left: 0; }
        .ham-btn { display: flex; }
        .content { padding: 20px 16px; }
        .greeting-right { display: none; }
        .greeting-banner { padding: 22px 20px; }
    }
    @media (max-width: 640px) {
        .stats-grid { grid-template-columns: 1fr 1fr; }
        .right-col { grid-template-columns: 1fr; }
        .ptable th.hide-sm, .ptable td.hide-sm { display: none; }
    }
    @media (max-width: 400px) {
        .stats-grid { grid-template-columns: 1fr; }
    }
    </style>
</head>
<body>

<!-- ══ SIDEBAR ══ -->
<aside class="sidebar" id="sidebar">
    <a href="#" class="sidebar-brand">SIPES <span class="badge">BETA</span></a>
    <nav class="sidebar-nav">
        <div class="nav-label">Menu Utama</div>
        <a href="<?= BASE_URL ?>/guru/dashboard.php" class="nav-item active">
            <span class="nav-icon">📊</span> Dashboard
        </a>
        <a href="<?= BASE_URL ?>/guru/daftar_izin.php" class="nav-item">
            <span class="nav-icon">📋</span> Daftar Izin
            <?php if ($pending > 0): ?>
            <span class="nav-badge"><?= $pending ?></span>
            <?php endif; ?>
        </a>
        <a href="<?= BASE_URL ?>/guru/riwayat.php" class="nav-item">
            <span class="nav-icon">📁</span> Riwayat
        </a>
        <div class="nav-label">Laporan</div>
        <a href="<?= BASE_URL ?>/guru/laporan.php" class="nav-item">
            <span class="nav-icon">📈</span> Laporan Bulanan
        </a>
        <a href="<?= BASE_URL ?>/guru/rekap_siswa.php" class="nav-item">
            <span class="nav-icon">👥</span> Rekap Siswa
        </a>
        <div class="nav-label">Akun</div>
        <a href="<?= BASE_URL ?>/auth/logout.php" class="nav-item">
            <span class="nav-icon">🚪</span> Keluar
        </a>
    </nav>
    <div class="sidebar-footer">
        <div class="user-card">
            <div class="user-ava">👤</div>
            <div>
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
            <div class="topbar-title">Dashboard</div>
            <div class="topbar-sub"><?= date('l, d F Y') ?></div>
        </div>
    </div>
    <div class="topbar-right">
        <a href="<?= BASE_URL ?>/guru/daftar_izin.php?status=pending" class="topbar-btn">
            ⏳ <?= $pending ?> Menunggu
        </a>
        <a href="<?= BASE_URL ?>/guru/daftar_izin.php" class="topbar-btn lime">
            Lihat Semua →
        </a>
    </div>
</div>

<!-- ══ MAIN ══ -->
<div class="main">
<div class="content">

    <!-- Greeting -->
    <div class="greeting-banner">
        <div class="greeting-left">
            <div class="greeting-time"><?= $greeting ?></div>
            <div class="greeting-title">
                Halo, <em><?= sanitize(explode(' ', $user['nama_lengkap'] ?? 'Guru')[0]) ?></em> 👋
            </div>
            <div class="greeting-sub">
                <?php if ($pending > 0): ?>
                    Ada <strong style="color:var(--amber)"><?= $pending ?> pengajuan izin</strong> menunggu verifikasimu hari ini.
                <?php else: ?>
                    Semua izin sudah diproses. Tidak ada yang menunggu hari ini!
                <?php endif; ?>
            </div>
        </div>
        <div class="greeting-right">
            <div class="greeting-chip hi">
                <span>✅ Disetujui hari ini</span>
                <span class="chip-val"><?= $todayApproved ?></span>
            </div>
            <div class="greeting-chip">
                <span>📋 Total izin</span>
                <span class="chip-val"><?= $total ?></span>
            </div>
            <div class="greeting-chip">
                <span>🕐</span>
                <span class="chip-val" id="clock">--:--</span>
            </div>
        </div>
    </div>

    <!-- Stat Cards -->
    <div class="stats-grid">
        <?php
        $maxStat = max($pending, $disetujui, $ditolak, $total, 1);
        $cards = [
            ['icon'=>'⏳','label'=>'Menunggu Verifikasi', 'val'=>$pending,   'cls'=>'amber',  'fill'=>'fill-amber',  'bar'=>round(($pending/$maxStat)*100),   'trend'=>'', 'trendcls'=>'trend-neu'],
            ['icon'=>'✅','label'=>'Disetujui',            'val'=>$disetujui, 'cls'=>'green',  'fill'=>'fill-green',  'bar'=>round(($disetujui/$maxStat)*100), 'trend'=>'+'.($todayApproved).' hari ini', 'trendcls'=>'trend-up'],
            ['icon'=>'❌','label'=>'Ditolak',              'val'=>$ditolak,   'cls'=>'red',    'fill'=>'fill-red',    'bar'=>round(($ditolak/$maxStat)*100),   'trend'=>'', 'trendcls'=>'trend-neu'],
            ['icon'=>'📋','label'=>'Total Pengajuan',      'val'=>$total,     'cls'=>'purple', 'fill'=>'fill-purple', 'bar'=>100,                              'trend'=>$persen.'% disetujui', 'trendcls'=>'trend-up'],
        ];
        foreach ($cards as $c): ?>
        <div class="stat-card">
            <div class="sc-top">
                <div class="sc-icon <?= $c['cls'] ?>"><?= $c['icon'] ?></div>
                <?php if ($c['trend']): ?>
                <span class="sc-trend <?= $c['trendcls'] ?>"><?= $c['trend'] ?></span>
                <?php endif; ?>
            </div>
            <div class="sc-num"><?= $c['val'] ?></div>
            <div class="sc-label"><?= $c['label'] ?></div>
            <div class="sc-bar">
                <div class="sc-bar-fill <?= $c['fill'] ?>" style="width:<?= $c['bar'] ?>%"></div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Bottom Grid -->
    <div class="bottom-grid">

        <!-- Tabel pending -->
        <div class="panel">
            <div class="panel-header">
                <div class="panel-header-left">
                    <div class="panel-title">Izin Menunggu Verifikasi</div>
                    <?php if ($pending > 0): ?>
                    <span class="panel-count <?= $pending > 5 ? 'red' : '' ?>"><?= $pending ?> baru</span>
                    <?php endif; ?>
                </div>
                <a href="<?= BASE_URL ?>/guru/daftar_izin.php?status=pending" class="panel-link">Lihat semua →</a>
            </div>

            <?php if (empty($izins)): ?>
            <div class="empty-panel">
                <div class="empty-icon">🎉</div>
                <h3>Semua Beres!</h3>
                <p>Tidak ada izin yang menunggu verifikasi saat ini.</p>
            </div>
            <?php else: ?>
            <div style="overflow-x:auto">
                <table class="ptable">
                    <thead>
                        <tr>
                            <th>Siswa</th>
                            <th class="hide-sm">Kelas</th>
                            <th>Jenis</th>
                            <th class="hide-sm">Alasan</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($izins as $iz):
                        $jenisMap = [
                            'sakit'              => ['jb-sakit',    '🤒','Sakit'],
                            'keperluan_keluarga' => ['jb-keluarga', '👨‍👩‍👧','Keluarga'],
                            'kegiatan_sekolah'   => ['jb-sekolah',  '🏫','Sekolah'],
                            'lainnya'            => ['jb-lainnya',  '📌','Lainnya'],
                        ];
                        [$jCls,$jIcon,$jLbl] = $jenisMap[$iz['jenis_izin']] ?? ['jb-lainnya','📌','Lainnya'];
                    ?>
                    <tr>
                        <td>
                            <div class="td-name"><?= sanitize($iz['nama_lengkap']) ?></div>
                            <div class="td-nis"><?= sanitize($iz['nis']) ?></div>
                        </td>
                        <td class="hide-sm"><span class="td-kelas"><?= sanitize($iz['nama_kelas']) ?></span></td>
                        <td><span class="jenis-badge <?= $jCls ?>"><?= $jIcon ?> <?= $jLbl ?></span></td>
                        <td class="hide-sm">
                            <div class="td-alasan" title="<?= sanitize($iz['alasan']) ?>">
                                <?= sanitize(mb_substr($iz['alasan'], 0, 45)) ?>…
                            </div>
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

        <!-- Right column -->
        <div class="right-col">

            <!-- Approval Rate -->
            <div class="panel">
                <div class="panel-header">
                    <div class="panel-title">Tingkat Persetujuan</div>
                </div>
                <div class="approval-body">
                    <?php
                    $r = 45; $circ = 2 * M_PI * $r;
                    $offset = $circ - ($persen / 100) * $circ;
                    ?>
                    <div class="donut-wrap">
                        <svg class="donut-svg" width="100" height="100" viewBox="0 0 100 100">
                            <circle class="donut-bg"   cx="50" cy="50" r="<?= $r ?>" />
                            <circle class="donut-fill" cx="50" cy="50" r="<?= $r ?>"
                                stroke-dasharray="<?= $circ ?>"
                                stroke-dashoffset="<?= $offset ?>" />
                        </svg>
                        <div class="donut-center">
                            <div class="donut-pct"><?= $persen ?>%</div>
                            <div class="donut-sub">approval</div>
                        </div>
                    </div>
                    <div class="approval-label">
                        <strong><?= $disetujui ?></strong> dari <strong><?= $total ?></strong> pengajuan disetujui
                    </div>
                    <div class="approval-pills">
                        <div class="approval-pill">
                            <div class="pill-dot" style="background:var(--green)"></div>
                            <span>Disetujui <?= $disetujui ?></span>
                        </div>
                        <div class="approval-pill">
                            <div class="pill-dot" style="background:var(--amber)"></div>
                            <span>Pending <?= $pending ?></span>
                        </div>
                        <div class="approval-pill">
                            <div class="pill-dot" style="background:var(--red)"></div>
                            <span>Ditolak <?= $ditolak ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Jenis Izin breakdown -->
            <div class="panel">
                <div class="panel-header">
                    <div class="panel-title">Breakdown Jenis Izin</div>
                </div>
                <div class="chart-body">
                    <?php
                    $jenisBreakdown = [
                        'sakit'              => ['🤒', 'Sakit',       'cf-sakit'],
                        'keperluan_keluarga' => ['👨‍👩‍👧', 'Kep. Keluarga','cf-keluarga'],
                        'kegiatan_sekolah'   => ['🏫', 'Keg. Sekolah','cf-sekolah'],
                        'lainnya'            => ['📌', 'Lainnya',     'cf-lainnya'],
                    ];
                    $maxJenis = max(array_values($jenisCounts) ?: [1]);
                    foreach ($jenisBreakdown as $key => [$icon, $label, $cls]):
                        $val = $jenisCounts[$key] ?? 0;
                        $w   = $maxJenis > 0 ? round(($val/$maxJenis)*100) : 0;
                    ?>
                    <div class="chart-row">
                        <div class="chart-label"><?= $icon ?> <?= $label ?></div>
                        <div class="chart-track">
                            <div class="chart-fill <?= $cls ?>" style="width:<?= $w ?>%"></div>
                        </div>
                        <div class="chart-val"><?= $val ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

        </div><!-- /right-col -->
    </div><!-- /bottom-grid -->

</div>
</div>

<script>
// ── Sidebar ──
const sidebar = document.getElementById('sidebar');
const overlay = document.getElementById('sidebarOverlay');
document.getElementById('hamBtn').addEventListener('click', () => {
    sidebar.classList.toggle('open');
    overlay.classList.toggle('show');
});
overlay.addEventListener('click', () => {
    sidebar.classList.remove('open');
    overlay.classList.remove('show');
});

// ── Live clock ──
function tick() {
    const el = document.getElementById('clock');
    if (el) el.textContent = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
}
tick(); setInterval(tick, 1000);

// ── Bar animations on load ──
document.querySelectorAll('.sc-bar-fill, .chart-fill').forEach(el => {
    const target = el.style.width;
    el.style.width = '0%';
    requestAnimationFrame(() => {
        setTimeout(() => { el.style.width = target; }, 100);
    });
});
</script>
</body>
</html>