<?php
// views/landing.php - Landing Page Publik SIPES
// User bisa submit izin tanpa login, masuk ke dashboard guru otomatis

session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';

$errors   = [];
$success  = false;
$kelasList = getDB()->query("SELECT * FROM kelas ORDER BY tingkat, nama_kelas")->fetch_all(MYSQLI_ASSOC);

// Cari data siswa berdasarkan NIS (AJAX endpoint)
if (isset($_GET['cari_nis'])) {
    header('Content-Type: application/json');
    $nis = trim($_GET['cari_nis']);
    $db  = getDB();
    $stmt = $db->prepare("
        SELECT s.id, s.nis, u.nama_lengkap, k.nama_kelas, k.id as kelas_id
        FROM siswa s
        JOIN users u ON s.user_id = u.id
        JOIN kelas k ON s.kelas_id = k.id
        WHERE s.nis = ?
    ");
    $stmt->bind_param('s', $nis);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    echo json_encode($row ?: ['error' => 'NIS tidak ditemukan']);
    exit;
}

// Proses submit form
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nis       = trim($_POST['nis'] ?? '');
    $siswa_id  = (int)($_POST['siswa_id'] ?? 0);
    $jenis     = $_POST['jenis_izin'] ?? '';
    $tgl_mulai = $_POST['tanggal_mulai'] ?? '';
    $tgl_sel   = $_POST['tanggal_selesai'] ?? '';
    $alasan    = trim($_POST['alasan'] ?? '');

    if (!$siswa_id)     $errors[] = 'NIS tidak valid atau tidak ditemukan.';
    if (empty($jenis))  $errors[] = 'Jenis izin wajib dipilih.';
    if (empty($tgl_mulai)) $errors[] = 'Tanggal mulai wajib diisi.';
    if (empty($tgl_sel))   $errors[] = 'Tanggal selesai wajib diisi.';
    if (empty($alasan))    $errors[] = 'Alasan wajib diisi.';
    if ($tgl_mulai && $tgl_sel && $tgl_sel < $tgl_mulai) $errors[] = 'Tanggal selesai tidak boleh sebelum tanggal mulai.';

    $bukti_file = null;
    if (!empty($_FILES['bukti']['name'])) {
        $up = uploadFile($_FILES['bukti']);
        if (isset($up['error'])) $errors[] = $up['error'];
        else $bukti_file = $up['filename'];
    }

    if (empty($errors)) {
        $db   = getDB();
        $stmt = $db->prepare("INSERT INTO izin (siswa_id, jenis_izin, tanggal_mulai, tanggal_selesai, alasan, bukti_file) VALUES (?,?,?,?,?,?)");
        $stmt->bind_param('isssss', $siswa_id, $jenis, $tgl_mulai, $tgl_sel, $alasan, $bukti_file);
        $stmt->execute();

        $st2  = $db->prepare("SELECT u.nama_lengkap FROM siswa s JOIN users u ON s.user_id=u.id WHERE s.id=?");
        $st2->bind_param('i', $siswa_id);
        $st2->execute();
        $nama_siswa = $st2->get_result()->fetch_assoc()['nama_lengkap'] ?? '';

        $_SESSION['submit_success'] = [
            'nama'   => $nama_siswa,
            'jenis'  => jenisIzinLabel($jenis),
            'tgl'    => formatTanggal($tgl_mulai),
        ];
        header('Location: ' . BASE_URL . '/views/landing.php?submitted=1');
        exit;
    }
}

$submitted = isset($_GET['submitted']) && isset($_SESSION['submit_success']);
$submitData = $submitted ? $_SESSION['submit_success'] : null;
if ($submitted) unset($_SESSION['submit_success']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SIPES — Sistem Informasi Perizinan Siswa</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,300;0,9..144,700;0,9..144,900;1,9..144,300;1,9..144,700&family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

    :root {
        --bg:         #0c0f1a;
        --bg2:        #131728;
        --surface:    #1a1f35;
        --surface2:   #222841;
        --border:     rgba(255,255,255,.08);
        --border2:    rgba(255,255,255,.14);
        --text:       #f0f2ff;
        --text2:      #9aa0c4;
        --text3:      #5d6491;
        --lime:       #b8f542;
        --lime2:      #96d425;
        --blue:       #4f7cff;
        --red:        #ff5c5c;
        --radius-sm:  10px;
        --radius:     16px;
        --radius-lg:  24px;
        --radius-xl:  32px;
        --shadow:     0 4px 32px rgba(0,0,0,.4);
        --shadow-lg:  0 16px 64px rgba(0,0,0,.5);
        --transition: .25s cubic-bezier(.4,0,.2,1);
    }

    html { scroll-behavior: smooth; }

    body {
        font-family: 'Outfit', sans-serif;
        background: var(--bg);
        color: var(--text);
        min-height: 100vh;
        overflow-x: hidden;
        line-height: 1.6;
    }

    /* Icon kalender (Chrome, Edge, Safari) */
/* Icon kalender - lime green */
input[type="date"]::-webkit-calendar-picker-indicator {
    filter: invert(79%)
            sepia(96%)
            saturate(742%)
            hue-rotate(28deg)
            brightness(104%)
            contrast(96%);
    cursor: pointer;
    opacity: 1;
}

    /* ─── SCROLLBAR ─── */
    ::-webkit-scrollbar { width: 6px; }
    ::-webkit-scrollbar-track { background: var(--bg); }
    ::-webkit-scrollbar-thumb { background: var(--surface2); border-radius: 3px; }

    /* ─── NAV ─── */
    nav {
        position: fixed; top: 0; left: 0; right: 0; z-index: 200;
        display: flex; align-items: center; justify-content: space-between;
        padding: 0 48px; height: 68px;
        background: rgba(12,15,26,.8);
        backdrop-filter: blur(20px) saturate(180%);
        border-bottom: 1px solid var(--border);
        transition: var(--transition);
    }
    .nav-logo {
        display: flex; align-items: center; gap: 10px;
        font-family: 'Fraunces', serif;
        font-size: 1.25rem; font-weight: 900;
        color: var(--text); text-decoration: none; letter-spacing: -.02em;
    }
    .logo-badge {
        background: var(--lime); color: #0c0f1a;
        padding: 3px 9px; border-radius: 6px;
        font-family: 'Outfit', sans-serif;
        font-size: .7rem; font-weight: 700; letter-spacing: .08em;
    }
    .nav-center { display: flex; gap: 32px; }
    .nav-center a {
        font-size: .875rem; font-weight: 400; color: var(--text2);
        text-decoration: none; transition: color var(--transition); letter-spacing: .01em;
    }
    .nav-center a:hover { color: var(--text); }
    .nav-end { display: flex; align-items: center; gap: 12px; }
    .btn-ghost {
        padding: 8px 18px; background: transparent;
        border: 1px solid var(--border2); border-radius: 100px;
        color: var(--text2); font-size: .85rem; font-weight: 500;
        text-decoration: none; font-family: 'Outfit', sans-serif;
        transition: all var(--transition); cursor: pointer;
    }
    .btn-ghost:hover { border-color: var(--lime); color: var(--lime); }
    .btn-lime {
        padding: 9px 22px; background: var(--lime); color: #0c0f1a;
        border: none; border-radius: 100px; font-size: .85rem; font-weight: 700;
        text-decoration: none; font-family: 'Outfit', sans-serif;
        transition: all var(--transition); cursor: pointer; letter-spacing: .02em;
    }
    .btn-lime:hover { background: var(--lime2); transform: translateY(-1px); }

    /* hamburger */
    .nav-ham {
        display: none; flex-direction: column; gap: 5px;
        cursor: pointer; padding: 4px; background: none; border: none;
    }
    .nav-ham span {
        display: block; width: 24px; height: 2px;
        background: var(--text); border-radius: 2px;
        transition: var(--transition);
    }
    .nav-ham.open span:nth-child(1) { transform: translateY(7px) rotate(45deg); }
    .nav-ham.open span:nth-child(2) { opacity: 0; }
    .nav-ham.open span:nth-child(3) { transform: translateY(-7px) rotate(-45deg); }

    /* mobile nav drawer */
    .nav-drawer {
        display: none; position: fixed; top: 68px; left: 0; right: 0;
        background: rgba(19,23,40,.97); backdrop-filter: blur(20px);
        border-bottom: 1px solid var(--border);
        padding: 24px; flex-direction: column; gap: 4px; z-index: 199;
    }
    .nav-drawer.open { display: flex; }
    .nav-drawer a {
        padding: 14px 16px; border-radius: var(--radius-sm);
        color: var(--text2); text-decoration: none; font-size: .95rem;
        transition: all var(--transition);
    }
    .nav-drawer a:hover { background: var(--surface); color: var(--text); }
    .nav-drawer-btns { display: flex; gap: 10px; margin-top: 12px; padding-top: 16px; border-top: 1px solid var(--border); }
    .nav-drawer-btns a { flex: 1; text-align: center; }

    /* ─── HERO ─── */
    .hero {
        min-height: 100vh;
        display: grid; place-items: center;
        padding: 120px 48px 80px;
        position: relative; overflow: hidden; text-align: center;
    }
    .hero-noise {
        position: absolute; inset: 0; z-index: 0; opacity: .03;
        background-image: url("data:image/svg+xml,%3Csvg viewBox='0 0 256 256' xmlns='http://www.w3.org/2000/svg'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.9' numOctaves='4' stitchTiles='stitch'/%3E%3C/filter%3E%3Crect width='100%25' height='100%25' filter='url(%23n)'/%3E%3C/svg%3E");
        background-size: 200px;
    }
    .hero-glow-1 {
        position: absolute; width: 700px; height: 700px; border-radius: 50%;
        background: radial-gradient(circle, rgba(184,245,66,.06) 0%, transparent 70%);
        top: -200px; left: -200px; pointer-events: none; z-index: 0;
    }
    .hero-glow-2 {
        position: absolute; width: 600px; height: 600px; border-radius: 50%;
        background: radial-gradient(circle, rgba(79,124,255,.08) 0%, transparent 70%);
        bottom: -100px; right: -100px; pointer-events: none; z-index: 0;
    }
    .hero-inner { position: relative; z-index: 1; max-width: 860px; }
    .hero-chip {
        display: inline-flex; align-items: center; gap: 8px;
        border: 1px solid var(--border2); border-radius: 100px;
        padding: 8px 18px 8px 12px;
        font-size: .78rem; font-weight: 500; color: var(--text2);
        margin-bottom: 32px; letter-spacing: .04em;
        animation: riseIn .7s ease both;
    }
    .chip-dot {
        width: 8px; height: 8px; border-radius: 50%;
        background: var(--lime); box-shadow: 0 0 8px var(--lime);
        animation: breathe 2s ease-in-out infinite;
    }
    @keyframes breathe {
        0%,100% { opacity: 1; transform: scale(1); }
        50%      { opacity: .5; transform: scale(.7); }
    }
    .hero-title {
        font-family: 'Fraunces', serif;
        font-size: clamp(3rem, 8vw, 6.5rem);
        font-weight: 900; line-height: .95; letter-spacing: -.04em;
        color: var(--text); margin-bottom: 28px;
        animation: riseIn .7s .1s ease both;
    }
    .hero-title .em {
        font-style: italic; color: var(--lime);
        display: inline-block;
    }
    .hero-title .outline {
        -webkit-text-stroke: 2px rgba(240,242,255,.3);
        color: transparent;
    }
    .hero-sub {
        font-size: clamp(.95rem, 2vw, 1.15rem); color: var(--text2);
        font-weight: 300; max-width: 560px; margin: 0 auto 40px;
        line-height: 1.7;
        animation: riseIn .7s .2s ease both;
    }
    .hero-actions {
        display: flex; gap: 14px; justify-content: center; flex-wrap: wrap;
        animation: riseIn .7s .3s ease both;
    }
    .hero-actions .btn-primary {
        padding: 16px 36px; background: var(--lime); color: #0c0f1a;
        border: none; border-radius: 100px; font-size: 1rem; font-weight: 700;
        text-decoration: none; font-family: 'Outfit', sans-serif;
        transition: all var(--transition); cursor: pointer;
        box-shadow: 0 0 32px rgba(184,245,66,.25);
        letter-spacing: .01em;
    }
    .hero-actions .btn-primary:hover { background: var(--lime2); transform: translateY(-2px); box-shadow: 0 0 48px rgba(184,245,66,.35); }
    .hero-actions .btn-secondary {
        padding: 16px 36px; background: var(--surface); color: var(--text2);
        border: 1px solid var(--border2); border-radius: 100px; font-size: 1rem; font-weight: 500;
        text-decoration: none; font-family: 'Outfit', sans-serif;
        transition: all var(--transition);
    }
    .hero-actions .btn-secondary:hover { border-color: var(--text3); color: var(--text); background: var(--surface2); }

    /* Scroll indicator */
    .scroll-hint {
        position: absolute; bottom: 32px; left: 50%; transform: translateX(-50%);
        display: flex; flex-direction: column; align-items: center; gap: 6px;
        color: var(--text3); font-size: .72rem; letter-spacing: .1em;
        animation: riseIn 1s .8s ease both;
        z-index: 1;
    }
    .scroll-line {
        width: 1px; height: 40px; background: linear-gradient(var(--text3), transparent);
        animation: scrollPulse 2s ease-in-out infinite;
    }
    @keyframes scrollPulse { 0%,100% { opacity: .4; } 50% { opacity: 1; } }

    /* ─── STATS ─── */
    .stats-bar {
        background: var(--surface);
        border-top: 1px solid var(--border);
        border-bottom: 1px solid var(--border);
        padding: 0 48px;
    }
    .stats-bar-inner {
        max-width: 1100px; margin: 0 auto;
        display: grid; grid-template-columns: repeat(4,1fr);
    }
    .stat-cell {
        padding: 36px 24px; text-align: center;
        border-right: 1px solid var(--border);
        transition: background var(--transition);
    }
    .stat-cell:last-child { border-right: none; }
    .stat-cell:hover { background: var(--surface2); }
    .stat-num {
        font-family: 'Fraunces', serif; font-size: 2.6rem; font-weight: 900;
        color: var(--lime); line-height: 1; letter-spacing: -.04em;
    }
    .stat-lbl { font-size: .8rem; color: var(--text3); margin-top: 6px; letter-spacing: .04em; font-weight: 400; }

    /* ─── SECTION WRAPPER ─── */
    .section-wrap { max-width: 1100px; margin: 0 auto; padding: 100px 48px; }

    .eyebrow {
        display: inline-flex; align-items: center; gap: 8px;
        font-size: .72rem; font-weight: 700; letter-spacing: .14em;
        text-transform: uppercase; color: var(--lime);
        margin-bottom: 18px;
    }
    .eyebrow::before {
        content: ''; display: block; width: 20px; height: 2px;
        background: var(--lime); border-radius: 1px;
    }
    .section-heading {
        font-family: 'Fraunces', serif;
        font-size: clamp(2rem, 5vw, 3.2rem);
        font-weight: 900; letter-spacing: -.04em;
        line-height: 1.05; color: var(--text);
        max-width: 520px;
    }
    .section-heading em { font-style: italic; color: var(--lime); }

    /* ─── FEATURES ─── */
    .features-grid {
        display: grid; grid-template-columns: repeat(3,1fr);
        gap: 16px; margin-top: 56px;
    }
    .feat-card {
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: var(--radius-lg); padding: 28px;
        transition: all var(--transition);
        position: relative; overflow: hidden;
        cursor: default;
    }
    .feat-card::after {
        content: ''; position: absolute; inset: 0;
        background: linear-gradient(135deg, rgba(184,245,66,.04) 0%, transparent 60%);
        opacity: 0; transition: opacity var(--transition);
    }
    .feat-card:hover { border-color: var(--border2); transform: translateY(-4px); box-shadow: var(--shadow); }
    .feat-card:hover::after { opacity: 1; }
    .feat-icon {
        width: 44px; height: 44px; border-radius: 12px;
        display: grid; place-items: center; font-size: 1.3rem;
        margin-bottom: 20px; position: relative; z-index: 1;
    }
    .ic-1 { background: rgba(184,245,66,.12); }
    .ic-2 { background: rgba(79,124,255,.12); }
    .ic-3 { background: rgba(255,170,0,.1); }
    .ic-4 { background: rgba(255,92,92,.1); }
    .ic-5 { background: rgba(0,200,180,.1); }
    .ic-6 { background: rgba(180,100,255,.1); }
    .feat-card h3 {
        font-family: 'Fraunces', serif; font-weight: 700; font-size: 1.1rem;
        color: var(--text); margin-bottom: 8px; letter-spacing: -.02em;
        position: relative; z-index: 1;
    }
    .feat-card p {
        font-size: .85rem; color: var(--text2); line-height: 1.65;
        font-weight: 300; position: relative; z-index: 1;
    }

    /* ─── HOW IT WORKS ─── */
    .how-section {
        background: linear-gradient(180deg, var(--surface) 0%, var(--bg2) 100%);
        border-top: 1px solid var(--border);
        border-bottom: 1px solid var(--border);
    }
    .steps-grid {
        display: grid; grid-template-columns: repeat(4,1fr);
        gap: 0; margin-top: 56px;
        border: 1px solid var(--border); border-radius: var(--radius-lg);
        overflow: hidden;
    }
    .step {
        padding: 36px 28px;
        border-right: 1px solid var(--border);
        position: relative; transition: background var(--transition);
    }
    .step:last-child { border-right: none; }
    .step:hover { background: var(--surface2); }
    .step-num {
        font-family: 'Fraunces', serif; font-size: 3rem; font-weight: 900;
        color: rgba(184,245,66,.12); line-height: 1;
        letter-spacing: -.06em; margin-bottom: 16px;
        display: block;
    }
    .step-icon {
        font-size: 1.5rem; margin-bottom: 12px; display: block;
    }
    .step h4 {
        font-family: 'Fraunces', serif; font-weight: 700; font-size: 1rem;
        color: var(--text); margin-bottom: 8px; letter-spacing: -.02em;
    }
    .step p { font-size: .82rem; color: var(--text3); line-height: 1.6; font-weight: 300; }
    .step-arrow {
        position: absolute; right: 16px; top: 16px;
        font-size: .8rem; color: var(--text3);
    }

    /* ─── FORM SECTION ─── */
    .form-section-bg {
        background: var(--bg); padding: 100px 48px;
    }
    .form-section-inner { max-width: 720px; margin: 0 auto; }

    .form-header-block { text-align: center; margin-bottom: 48px; }

    .form-card {
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: var(--radius-xl);
        overflow: hidden;
        box-shadow: var(--shadow-lg);
    }
    .form-top-bar {
        display: flex; align-items: center; justify-content: space-between;
        padding: 20px 32px;
        background: var(--surface2);
        border-bottom: 1px solid var(--border);
    }
    .form-top-bar-left { display: flex; align-items: center; gap: 12px; }
    .bar-dots { display: flex; gap: 6px; }
    .bar-dot {
        width: 10px; height: 10px; border-radius: 50%;
        background: var(--border2);
    }
    .bar-dot.red   { background: #ff5f57; }
    .bar-dot.amber { background: #febc2e; }
    .bar-dot.green { background: #28c840; }
    .form-top-bar-title {
        font-size: .82rem; color: var(--text3); font-weight: 400;
        letter-spacing: .04em;
    }
    .form-status-badge {
        display: flex; align-items: center; gap: 6px;
        font-size: .72rem; color: var(--lime); font-weight: 600;
        letter-spacing: .06em;
    }
    .form-status-badge::before {
        content: ''; width: 6px; height: 6px; border-radius: 50%;
        background: var(--lime); box-shadow: 0 0 6px var(--lime);
        animation: breathe 2s ease-in-out infinite;
    }
    .form-body { padding: 36px 36px 40px; }

    /* ── Alert Error ── */
    .alert-err {
        display: flex; gap: 14px; align-items: flex-start;
        background: rgba(255,92,92,.08); border: 1px solid rgba(255,92,92,.2);
        border-radius: var(--radius); padding: 16px 20px;
        margin-bottom: 28px;
    }
    .alert-err-icon { font-size: 1.2rem; flex-shrink: 0; margin-top: 1px; }
    .alert-err-body { font-size: .84rem; color: #ff9a9a; }
    .alert-err-body strong { color: #ffb3b3; display: block; margin-bottom: 6px; }
    .alert-err-body ul { padding-left: 16px; }
    .alert-err-body li { margin-bottom: 3px; }

    /* ── Form Groups ── */
    .fg { margin-bottom: 20px; }
    .fg-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 20px; }
    .flabel {
        display: block; font-size: .78rem; font-weight: 600;
        color: var(--text2); margin-bottom: 8px;
        letter-spacing: .06em; text-transform: uppercase;
    }
    .flabel .req { color: var(--lime); }
    .flabel .opt { color: var(--text3); font-weight: 400; text-transform: none; letter-spacing: 0; font-size: .75rem; }
    .finput {
        width: 100%; padding: 13px 16px;
        background: var(--bg2); border: 1.5px solid var(--border2);
        border-radius: var(--radius-sm); color: var(--text);
        font-size: .9rem; font-family: 'Outfit', sans-serif;
        outline: none; transition: all var(--transition);
    }
    .finput::placeholder { color: var(--text3); }
    .finput:focus { border-color: var(--lime); box-shadow: 0 0 0 3px rgba(184,245,66,.1); background: var(--bg); }
    .finput:read-only { color: var(--text2); cursor: default; background: rgba(255,255,255,.02); }
    select.finput { cursor: pointer; appearance: none;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' stroke='%235d6491' stroke-width='1.5' fill='none' stroke-linecap='round'/%3E%3C/svg%3E");
        background-repeat: no-repeat; background-position: right 16px center;
        padding-right: 40px;
    }
    select.finput option { background: var(--surface2); color: var(--text); }
    textarea.finput { resize: vertical; min-height: 110px; line-height: 1.6; }

    /* ── NIS lookup ── */
    .nis-wrap { position: relative; }
    .nis-spin {
        position: absolute; right: 14px; top: 50%; transform: translateY(-50%);
        width: 18px; height: 18px; border: 2px solid var(--border2);
        border-top-color: var(--lime); border-radius: 50%;
        animation: spin .7s linear infinite; display: none;
    }
    @keyframes spin { to { transform: translateY(-50%) rotate(360deg); } }
    .nis-result {
        display: flex; align-items: center; gap: 8px;
        margin-top: 8px; padding: 10px 14px;
        border-radius: var(--radius-sm); font-size: .82rem; display: none;
    }
    .nis-ok   { background: rgba(184,245,66,.08); border: 1px solid rgba(184,245,66,.2); color: #b8f542; }
    .nis-fail { background: rgba(255,92,92,.08);  border: 1px solid rgba(255,92,92,.2);  color: #ff9a9a; }

    /* ── Jenis Izin Pills ── */
    .jenis-grid {
        display: grid; grid-template-columns: repeat(2,1fr); gap: 10px;
    }
    .jenis-pill {
        position: relative;
    }
    .jenis-pill input { position: absolute; opacity: 0; pointer-events: none; }
    .jenis-pill label {
        display: flex; align-items: center; gap: 10px;
        padding: 14px 16px; border: 1.5px solid var(--border2);
        border-radius: var(--radius); cursor: pointer;
        font-size: .875rem; color: var(--text2); font-weight: 500;
        transition: all var(--transition); background: var(--bg2);
        user-select: none;
    }
    .jenis-pill label .pill-icon { font-size: 1.2rem; }
    .jenis-pill input:checked + label {
        border-color: var(--lime); color: var(--lime);
        background: rgba(184,245,66,.07);
        box-shadow: 0 0 0 3px rgba(184,245,66,.08);
    }
    .jenis-pill label:hover { border-color: var(--text3); color: var(--text); }

    /* ── File Drop ── */
    .file-drop {
        border: 2px dashed var(--border2); border-radius: var(--radius);
        padding: 32px 24px; text-align: center; position: relative;
        cursor: pointer; transition: all var(--transition);
        background: var(--bg2);
    }
    .file-drop input { position: absolute; inset: 0; opacity: 0; cursor: pointer; width: 100%; height: 100%; }
    .file-drop:hover { border-color: var(--lime); background: rgba(184,245,66,.03); }
    .file-drop.has-file { border-color: rgba(184,245,66,.4); background: rgba(184,245,66,.04); }
    .file-icon { font-size: 2rem; margin-bottom: 10px; }
    .file-drop p { font-size: .85rem; color: var(--text3); margin-bottom: 4px; }
    .file-drop strong { color: var(--lime); }
    .file-drop .file-note { font-size: .75rem; color: var(--text3); }
    .file-chosen { display: none; margin-top: 12px; }
    .file-chosen-inner {
        display: inline-flex; align-items: center; gap: 8px;
        background: rgba(184,245,66,.1); border: 1px solid rgba(184,245,66,.2);
        border-radius: 100px; padding: 6px 14px;
        font-size: .8rem; color: var(--lime); font-weight: 500;
    }

    /* ── Submit ── */
    .submit-row { margin-top: 28px; }
    .btn-submit {
        width: 100%; padding: 17px; background: var(--lime); color: #0c0f1a;
        border: none; border-radius: var(--radius); font-size: 1rem; font-weight: 700;
        font-family: 'Outfit', sans-serif; cursor: pointer; letter-spacing: .02em;
        transition: all var(--transition);
        box-shadow: 0 0 32px rgba(184,245,66,.2);
        display: flex; align-items: center; justify-content: center; gap: 10px;
    }
    .btn-submit:hover { background: var(--lime2); transform: translateY(-2px); box-shadow: 0 8px 40px rgba(184,245,66,.3); }
    .btn-submit:active { transform: translateY(0); }
    .submit-note {
        text-align: center; margin-top: 14px;
        font-size: .78rem; color: var(--text3);
    }
    .submit-note span { color: var(--text2); }

    /* ─── MODAL ─── */
    .modal-bg {
        display: none; position: fixed; inset: 0; z-index: 999;
        background: rgba(0,0,0,.7); backdrop-filter: blur(10px);
        place-items: center;
    }
    .modal-bg.show { display: grid; }
    .modal {
        background: var(--surface); border: 1px solid var(--border2);
        border-radius: var(--radius-xl); padding: 48px 40px;
        max-width: 460px; width: calc(100% - 40px); text-align: center;
        animation: popUp .4s cubic-bezier(.34,1.56,.64,1) both;
        position: relative;
    }
    @keyframes popUp {
        from { transform: scale(.8) translateY(20px); opacity: 0; }
        to   { transform: scale(1) translateY(0); opacity: 1; }
    }
    .modal-close-x {
        position: absolute; top: 16px; right: 20px;
        background: none; border: none; color: var(--text3);
        font-size: 1.2rem; cursor: pointer; line-height: 1;
        transition: color var(--transition);
    }
    .modal-close-x:hover { color: var(--text); }
    .modal-anim { font-size: 4rem; margin-bottom: 20px; display: block; animation: bounce 1s ease; }
    @keyframes bounce {
        0%,100% { transform: translateY(0); }
        30%      { transform: translateY(-16px); }
        60%      { transform: translateY(-6px); }
    }
    .modal h3 {
        font-family: 'Fraunces', serif; font-size: 1.6rem; font-weight: 900;
        color: var(--text); margin-bottom: 8px; letter-spacing: -.03em;
    }
    .modal > p { color: var(--text2); font-size: .9rem; font-weight: 300; line-height: 1.6; }
    .modal-info {
        background: var(--bg2); border: 1px solid var(--border);
        border-radius: var(--radius); padding: 18px 20px;
        margin: 20px 0; text-align: left;
    }
    .modal-row {
        display: flex; justify-content: space-between; align-items: center;
        padding: 6px 0; font-size: .85rem;
        border-bottom: 1px solid var(--border);
    }
    .modal-row:last-child { border-bottom: none; padding-bottom: 0; }
    .modal-row .mk { color: var(--text3); font-weight: 400; }
    .modal-row .mv { color: var(--text); font-weight: 600; }
    .modal-row .mv.pending { color: #f59e0b; }
    .btn-modal {
        width: 100%; padding: 14px; background: var(--lime); color: #0c0f1a;
        border: none; border-radius: var(--radius); font-size: .95rem; font-weight: 700;
        font-family: 'Outfit', sans-serif; cursor: pointer;
        transition: all var(--transition); margin-top: 4px;
    }
    .btn-modal:hover { background: var(--lime2); }

    /* ─── FOOTER ─── */
    footer {
        background: var(--surface); border-top: 1px solid var(--border);
        padding: 40px 48px;
        display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;
    }
    .foot-brand {
        font-family: 'Fraunces', serif; font-size: 1rem; font-weight: 900;
        color: var(--text2); letter-spacing: -.02em;
    }
    .foot-brand span { color: var(--lime); }
    .foot-text { font-size: .82rem; color: var(--text3); font-weight: 300; }
    .foot-love { color: var(--red); }

    /* ─── ANIMATIONS ─── */
    @keyframes riseIn {
        from { opacity: 0; transform: translateY(20px); }
        to   { opacity: 1; transform: translateY(0); }
    }

    /* ─── RESPONSIVE ─── */
    @media (max-width: 900px) {
        nav { padding: 0 24px; }
        .nav-center, .nav-end { display: none; }
        .nav-ham { display: flex; }

        .hero { padding: 100px 24px 72px; }

        .stats-bar { padding: 0 24px; }
        .stats-bar-inner { grid-template-columns: repeat(2,1fr); }
        .stat-cell:nth-child(2) { border-right: none; }
        .stat-cell:nth-child(3) { border-top: 1px solid var(--border); }
        .stat-cell:nth-child(4) { border-top: 1px solid var(--border); border-right: none; }
        .stat-num { font-size: 2rem; }

        .section-wrap { padding: 72px 24px; }
        .features-grid { grid-template-columns: 1fr 1fr; gap: 12px; }
        .steps-grid { grid-template-columns: 1fr 1fr; }
        .step:nth-child(2) { border-right: none; }
        .step:nth-child(3) { border-top: 1px solid var(--border); }
        .step:nth-child(4) { border-top: 1px solid var(--border); border-right: none; }

        .form-section-bg { padding: 72px 24px; }
        .form-body { padding: 28px 24px; }
        .form-top-bar { padding: 16px 24px; }
        .fg-grid-2 { grid-template-columns: 1fr; gap: 0; }
        .fg-grid-2 .fg { margin-bottom: 20px; }
        .jenis-grid { grid-template-columns: 1fr 1fr; }

        footer { padding: 32px 24px; flex-direction: column; text-align: center; }
    }

    @media (max-width: 560px) {
        .features-grid { grid-template-columns: 1fr; }
        .steps-grid { grid-template-columns: 1fr; }
        .step { border-right: none !important; border-top: none !important; }
        .step + .step { border-top: 1px solid var(--border) !important; }
        .hero-title { font-size: 2.6rem; }
        .jenis-grid { grid-template-columns: 1fr; }
        .modal { padding: 36px 24px; }
    }
    </style>
</head>
<body>

<!-- ══════════ NAVBAR ══════════ -->
<nav id="navbar">
    <a href="#" class="nav-logo">
        SIPES <span class="logo-badge">BETA</span>
    </a>
    <div class="nav-center">
        <a href="#fitur">Fitur</a>
        <a href="#cara-kerja">Cara Kerja</a>
        <a href="#ajukan">Ajukan Izin</a>
    </div>
    <div class="nav-end">
        <a href="<?= BASE_URL ?>/auth/login.php" class="btn-ghost">Login</a>
        <a href="#ajukan" class="btn-lime">Ajukan Izin →</a>
    </div>
    <button class="nav-ham" id="hamBtn" aria-label="Menu">
        <span></span><span></span><span></span>
    </button>
</nav>

<!-- Mobile drawer -->
<div class="nav-drawer" id="navDrawer">
    <a href="#fitur" onclick="closeMenu()">Fitur</a>
    <a href="#cara-kerja" onclick="closeMenu()">Cara Kerja</a>
    <a href="#ajukan" onclick="closeMenu()">Ajukan Izin</a>
    <div class="nav-drawer-btns">
        <a href="<?= BASE_URL ?>/auth/login.php" class="btn-ghost" style="flex:1;text-align:center">Login Staff</a>
        <a href="#ajukan" class="btn-lime" style="flex:1;text-align:center" onclick="closeMenu()">Ajukan →</a>
    </div>
</div>

<!-- ══════════ HERO ══════════ -->
<section class="hero">
    <div class="hero-noise"></div>
    <div class="hero-glow-1"></div>
    <div class="hero-glow-2"></div>

    <div class="hero-inner">
        <div class="hero-chip">
            <span class="chip-dot"></span>
            Sistem aktif &amp; realtime
        </div>

        <h1 class="hero-title">
            Izin Siswa<br>
            <span class="em">Tanpa Ribet,</span><br>
            <span class="outline">Tanpa Kertas</span>
        </h1>

        <p class="hero-sub">
            SIPES mendigitalisasi proses perizinan di sekolah. Ajukan, pantau, dan kelola izin dalam hitungan menit — dari perangkat apapun.
        </p>

        <div class="hero-actions">
            <a href="#ajukan" class="btn-primary">📝 Ajukan Izin Sekarang</a>
            <a href="#cara-kerja" class="btn-secondary">Lihat Cara Kerja ↓</a>
        </div>
    </div>

    <div class="scroll-hint">
        <span>SCROLL</span>
        <div class="scroll-line"></div>
    </div>
</section>

<!-- ══════════ STATS ══════════ -->
<div class="stats-bar">
    <?php
    $db = getDB();
    $total_izin      = $db->query("SELECT COUNT(*) as c FROM izin")->fetch_assoc()['c'];
    $total_siswa     = $db->query("SELECT COUNT(*) as c FROM siswa")->fetch_assoc()['c'];
    $total_disetujui = $db->query("SELECT COUNT(*) as c FROM izin WHERE status='disetujui'")->fetch_assoc()['c'];
    $persen = $total_izin > 0 ? round(($total_disetujui/$total_izin)*100) : 0;
    ?>
    <div class="stats-bar-inner">
        <div class="stat-cell">
            <div class="stat-num"><?= $total_siswa ?>+</div>
            <div class="stat-lbl">Siswa Terdaftar</div>
        </div>
        <div class="stat-cell">
            <div class="stat-num"><?= $total_izin ?>+</div>
            <div class="stat-lbl">Total Pengajuan</div>
        </div>
        <div class="stat-cell">
            <div class="stat-num"><?= $persen ?>%</div>
            <div class="stat-lbl">Tingkat Persetujuan</div>
        </div>
        <div class="stat-cell">
            <div class="stat-num">&lt;5m</div>
            <div class="stat-lbl">Rata-rata Proses</div>
        </div>
    </div>
</div>

<!-- ══════════ FEATURES ══════════ -->
<section id="fitur">
    <div class="section-wrap">
        <div class="eyebrow">Fitur Unggulan</div>
        <h2 class="section-heading">Semua yang kamu butuhkan<br>dalam <em>satu platform</em></h2>

        <div class="features-grid">
            <div class="feat-card">
                <div class="feat-icon ic-1">📝</div>
                <h3>Form Digital</h3>
                <p>Isi form izin kapan saja dari perangkat apapun. Tidak perlu datang ke sekolah hanya untuk menitipkan surat.</p>
            </div>
            <div class="feat-card">
                <div class="feat-icon ic-2">⚡</div>
                <h3>Verifikasi Cepat</h3>
                <p>Guru piket menerima notifikasi langsung. Proses persetujuan dapat dilakukan dalam hitungan menit.</p>
            </div>
            <div class="feat-card">
                <div class="feat-icon ic-3">📎</div>
                <h3>Upload Bukti</h3>
                <p>Lampirkan surat dokter, undangan, atau bukti lainnya langsung dari form. Mendukung JPG, PNG, dan PDF.</p>
            </div>
            <div class="feat-card">
                <div class="feat-icon ic-4">📊</div>
                <h3>Monitoring Admin</h3>
                <p>Admin BK dapat memantau seluruh data izin, melihat laporan bulanan, dan mengidentifikasi pola absen.</p>
            </div>
            <div class="feat-card">
                <div class="feat-icon ic-5">🔍</div>
                <h3>Riwayat Lengkap</h3>
                <p>Setiap pengajuan tercatat rapi. Siswa dan orang tua bisa memantau riwayat izin kapanpun dibutuhkan.</p>
            </div>
            <div class="feat-card">
                <div class="feat-icon ic-6">🔐</div>
                <h3>Aman & Terproteksi</h3>
                <p>Data tersimpan aman dengan enkripsi. Akses dikontrol berdasarkan peran pengguna.</p>
            </div>
        </div>
    </div>
</section>

<!-- ══════════ HOW IT WORKS ══════════ -->
<section class="how-section" id="cara-kerja">
    <div class="section-wrap">
        <div class="eyebrow">Cara Kerja</div>
        <h2 class="section-heading">4 langkah,<br>izin <em>beres</em></h2>

        <div class="steps-grid">
            <div class="step">
                <span class="step-num">01</span>
                <span class="step-icon">📝</span>
                <h4>Isi Form</h4>
                <p>Masukkan NIS, pilih jenis izin, tentukan tanggal, dan tuliskan alasan dengan jelas.</p>
            </div>
            <div class="step">
                <span class="step-num">02</span>
                <span class="step-icon">📎</span>
                <h4>Upload Bukti</h4>
                <p>Lampirkan dokumen pendukung seperti surat dokter atau surat undangan jika ada.</p>
            </div>
            <div class="step">
                <span class="step-num">03</span>
                <span class="step-icon">✅</span>
                <h4>Guru Verifikasi</h4>
                <p>Guru piket memeriksa pengajuan dan memberikan persetujuan atau catatan penolakan.</p>
            </div>
            <div class="step">
                <span class="step-num">04</span>
                <span class="step-icon">🔔</span>
                <h4>Status Live</h4>
                <p>Status izin langsung berubah. Semua pihak dapat memantau perkembangan secara realtime.</p>
            </div>
        </div>
    </div>
</section>

<!-- ══════════ FORM ══════════ -->
<section class="form-section-bg" id="ajukan">
    <div class="form-section-inner">

        <div class="form-header-block">
            <div class="eyebrow" style="justify-content:center">Form Pengajuan</div>
            <h2 class="section-heading" style="max-width:100%;text-align:center;font-size:clamp(1.8rem,4vw,2.8rem)">
                Ajukan Izin <em>Sekarang</em>
            </h2>
            <p style="color:var(--text2);margin-top:12px;font-size:.9rem;font-weight:300;max-width:420px;margin-left:auto;margin-right:auto;line-height:1.6">
                Isi data dengan benar. Izin akan diproses oleh guru piket setelah pengajuan dikirim.
            </p>
        </div>

        <div class="form-card">
            <!-- Window chrome -->
            <div class="form-top-bar">
                <div class="form-top-bar-left">
                    <div class="bar-dots">
                        <div class="bar-dot red"></div>
                        <div class="bar-dot amber"></div>
                        <div class="bar-dot green"></div>
                    </div>
                </div>
                <div class="form-top-bar-title">Form Perizinan Siswa</div>
                <div class="form-status-badge">ONLINE</div>
            </div>

            <div class="form-body">

                <?php if (!empty($errors)): ?>
                <div class="alert-err">
                    <span class="alert-err-icon">⚠️</span>
                    <div class="alert-err-body">
                        <strong>Mohon perbaiki kesalahan berikut:</strong>
                        <ul>
                            <?php foreach ($errors as $e): ?><li><?= sanitize($e) ?></li><?php endforeach; ?>
                        </ul>
                    </div>
                </div>
                <?php endif; ?>

                <form method="POST" enctype="multipart/form-data" id="izinForm" novalidate>
                    <input type="hidden" name="siswa_id" id="siswa_id" value="">

                    <!-- NIS -->
                    <div class="fg">
                        <label class="flabel" for="nis_input">NIS <span class="req">*</span></label>
                        <div class="nis-wrap">
                            <input type="text" name="nis" id="nis_input" class="finput"
                                placeholder="Masukkan Nomor Induk Siswa…"
                                autocomplete="off" maxlength="20"
                                value="<?= sanitize($_POST['nis'] ?? '') ?>">
                            <div class="nis-spin" id="nis_spin"></div>
                        </div>
                        <div class="nis-result nis-ok"  id="nis_ok"></div>
                        <div class="nis-result nis-fail" id="nis_fail">❌ NIS tidak ditemukan dalam sistem</div>
                    </div>

                    <!-- Nama & Kelas (auto fill) -->
                    <div class="fg-grid-2">
                        <div class="fg" style="margin-bottom:0">
                            <label class="flabel">Nama Lengkap</label>
                            <input type="text" id="nama_disp" class="finput" readonly placeholder="Otomatis terisi…">
                        </div>
                        <div class="fg" style="margin-bottom:0">
                            <label class="flabel">Kelas</label>
                            <input type="text" id="kelas_disp" class="finput" readonly placeholder="Otomatis terisi…">
                        </div>
                    </div>

                    <!-- Divider -->
                    <div style="height:1px;background:var(--border);margin:24px 0"></div>

                    <!-- Jenis Izin pills -->
                    <div class="fg">
                        <label class="flabel">Jenis Izin <span class="req">*</span></label>
                        <!-- hidden select for form submission -->
                        <select name="jenis_izin" id="jenis_hidden" style="display:none">
                            <option value="">--</option>
                            <option value="sakit">Sakit</option>
                            <option value="keperluan_keluarga">Keperluan Keluarga</option>
                            <option value="kegiatan_sekolah">Kegiatan Sekolah</option>
                            <option value="lainnya">Lainnya</option>
                        </select>
                        <div class="jenis-grid">
                            <?php
                            $jenisList = [
                                'sakit'              => ['🤒','Sakit'],
                                'keperluan_keluarga' => ['👨‍👩‍👧','Keperluan Keluarga'],
                                'kegiatan_sekolah'   => ['🏫','Kegiatan Sekolah'],
                                'lainnya'            => ['📌','Lainnya'],
                            ];
                            foreach ($jenisList as $val => [$icon, $lbl]):
                                $chk = (($_POST['jenis_izin'] ?? '') === $val) ? 'checked' : '';
                            ?>
                            <div class="jenis-pill">
                                <input type="radio" name="_jenis_pill" id="jp_<?= $val ?>" value="<?= $val ?>" <?= $chk ?>>
                                <label for="jp_<?= $val ?>">
                                    <span class="pill-icon"><?= $icon ?></span> <?= $lbl ?>
                                </label>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Tanggal -->
                    <div class="fg-grid-2">
                        <div class="fg" style="margin-bottom:0">
                            <label class="flabel" for="tgl_mulai">Tanggal Mulai <span class="req">*</span></label>
                            <input type="date" lass="finput dark" name="tanggal_mulai" id="tgl_mulai" class="finput"
                                value="<?= $_POST['tanggal_mulai'] ?? '' ?>" min="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="fg" style="margin-bottom:0">
                            <label class="flabel" for="tgl_sel">Tanggal Selesai <span class="req">*</span></label>
                            <input type="date" lass="finput dark" name="tanggal_selesai" id="tgl_sel" class="finput"
                                value="<?= $_POST['tanggal_selesai'] ?? '' ?>" min="<?= date('Y-m-d') ?>" required>
                        </div>
                    </div>

                    <!-- Divider -->
                    <div style="height:1px;background:var(--border);margin:24px 0"></div>

                    <!-- Alasan -->
                    <div class="fg">
                        <label class="flabel" for="alasan">Alasan Izin <span class="req">*</span></label>
                        <textarea name="alasan" id="alasan" class="finput"
                            placeholder="Jelaskan alasan izin secara detail…" required><?= sanitize($_POST['alasan'] ?? '') ?></textarea>
                    </div>

                    <!-- Upload -->
                    <div class="fg">
                        <label class="flabel">Upload Bukti <span class="opt">(opsional)</span></label>
                        <div class="file-drop" id="fileDrop">
                            <input type="file" name="bukti" id="bukti_input" accept=".jpg,.jpeg,.png,.pdf">
                            <div class="file-icon">📂</div>
                            <p><strong>Klik untuk pilih file</strong> atau seret ke sini</p>
                            <p class="file-note">JPG, PNG, PDF — Maks. 5 MB</p>
                            <div class="file-chosen" id="file_chosen">
                                <div class="file-chosen-inner">
                                    <span>📎</span> <span id="file_name_txt"></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="submit-row">
                        <button type="submit" class="btn-submit" id="submitBtn">
                            <span>📤</span> Kirim Pengajuan Izin
                        </button>
                        <div class="submit-note">Data yang dikirim bersifat <span>aman &amp; terenkripsi</span></div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</section>

<!-- ══════════ FOOTER ══════════ -->
<footer>
    <div class="foot-brand">SIPES <span>●</span></div>
    <div class="foot-text">© <?= date('Y') ?> Sistem Informasi Perizinan Siswa — Dibuat dengan <span class="foot-love">❤</span> untuk kemudahan pendidikan</div>
    <a href="<?= BASE_URL ?>/auth/login.php" class="btn-ghost" style="font-size:.78rem;padding:6px 14px">Login Staff →</a>
</footer>

<!-- ══════════ SUCCESS MODAL ══════════ -->
<div class="modal-bg <?= $submitted ? 'show' : '' ?>" id="successModal">
    <div class="modal">
        <button class="modal-close-x" onclick="closeModal()">✕</button>
        <span class="modal-anim">🎉</span>
        <h3>Izin Terkirim!</h3>
        <p>Pengajuan izin berhasil diterima dan sedang menunggu verifikasi guru piket.</p>

        <?php if ($submitData): ?>
        <div class="modal-info">
            <div class="modal-row">
                <span class="mk">Nama</span>
                <span class="mv"><?= sanitize($submitData['nama']) ?></span>
            </div>
            <div class="modal-row">
                <span class="mk">Jenis Izin</span>
                <span class="mv"><?= sanitize($submitData['jenis']) ?></span>
            </div>
            <div class="modal-row">
                <span class="mk">Tanggal</span>
                <span class="mv"><?= sanitize($submitData['tgl']) ?></span>
            </div>
            <div class="modal-row">
                <span class="mk">Status</span>
                <span class="mv pending">⏳ Menunggu Verifikasi</span>
            </div>
        </div>
        <?php endif; ?>

        <button class="btn-modal" onclick="closeModal()">Tutup &amp; Ajukan Lagi</button>
    </div>
</div>

<script>
// ── Hamburger Menu ──
const hamBtn    = document.getElementById('hamBtn');
const navDrawer = document.getElementById('navDrawer');
hamBtn.addEventListener('click', () => {
    hamBtn.classList.toggle('open');
    navDrawer.classList.toggle('open');
});
function closeMenu() {
    hamBtn.classList.remove('open');
    navDrawer.classList.remove('open');
}

// ── Modal ──
function closeModal() {
    document.getElementById('successModal').classList.remove('show');
}
document.getElementById('successModal').addEventListener('click', function(e) {
    if (e.target === this) closeModal();
});

// ── NIS Lookup ──
let nisTimer;
const nisInput   = document.getElementById('nis_input');
const siswaId    = document.getElementById('siswa_id');
const namaDisp   = document.getElementById('nama_disp');
const kelasDisp  = document.getElementById('kelas_disp');
const spin       = document.getElementById('nis_spin');
const okBox      = document.getElementById('nis_ok');
const failBox    = document.getElementById('nis_fail');

function resetNis() {
    okBox.style.display = failBox.style.display = 'none';
    namaDisp.value = kelasDisp.value = '';
    siswaId.value  = '';
}

nisInput.addEventListener('input', function() {
    clearTimeout(nisTimer);
    resetNis();
    const val = this.value.trim();
    if (val.length < 3) return;
    spin.style.display = 'block';
    nisTimer = setTimeout(() => {
        fetch('?cari_nis=' + encodeURIComponent(val))
            .then(r => r.json())
            .then(d => {
                spin.style.display = 'none';
                if (d.error) {
                    failBox.style.display = 'flex';
                } else {
                    siswaId.value     = d.id;
                    namaDisp.value    = d.nama_lengkap;
                    kelasDisp.value   = d.nama_kelas;
                    okBox.textContent = '✅ Ditemukan: ' + d.nama_lengkap + ' — ' + d.nama_kelas;
                    okBox.style.display = 'flex';
                }
            })
            .catch(() => { spin.style.display = 'none'; });
    }, 600);
});

// ── Jenis Izin Pills → hidden select ──
const jenisHidden = document.getElementById('jenis_hidden');
document.querySelectorAll('.jenis-pill input').forEach(r => {
    r.addEventListener('change', function() {
        jenisHidden.value = this.value;
    });
});
// init on load (if POST error repopulated)
const checkedPill = document.querySelector('.jenis-pill input:checked');
if (checkedPill) jenisHidden.value = checkedPill.value;

// ── File Upload ──
const buktiInput = document.getElementById('bukti_input');
const fileChosen = document.getElementById('file_chosen');
const fileNameTxt= document.getElementById('file_name_txt');
const fileDrop   = document.getElementById('fileDrop');

buktiInput.addEventListener('change', function() {
    if (this.files[0]) {
        fileNameTxt.textContent = this.files[0].name;
        fileChosen.style.display = 'block';
        fileDrop.classList.add('has-file');
    }
});

// ── Date sync ──
const tglMulai = document.getElementById('tgl_mulai');
const tglSel   = document.getElementById('tgl_sel');
tglMulai.addEventListener('change', () => {
    if (tglSel.value && tglSel.value < tglMulai.value) tglSel.value = tglMulai.value;
    tglSel.min = tglMulai.value;
});

// ── Form Submit Validation ──
document.getElementById('izinForm').addEventListener('submit', function(e) {
    if (!siswaId.value) {
        e.preventDefault();
        nisInput.focus();
        failBox.textContent = '❌ Masukkan NIS yang valid terlebih dahulu.';
        failBox.style.display = 'flex';
        nisInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
        return;
    }
    if (!jenisHidden.value) {
        e.preventDefault();
        document.querySelector('.jenis-grid').scrollIntoView({ behavior: 'smooth', block: 'center' });
        alert('Pilih jenis izin terlebih dahulu.');
        return;
    }
    // loading state
    const btn = document.getElementById('submitBtn');
    btn.innerHTML = '<span style="display:inline-block;animation:spin .7s linear infinite;border:2px solid rgba(0,0,0,.2);border-top-color:#0c0f1a;width:18px;height:18px;border-radius:50%"></span> Mengirim…';
    btn.disabled = true;
});

// ── Smooth scroll ──
document.querySelectorAll('a[href^="#"]').forEach(a => {
    a.addEventListener('click', function(e) {
        const t = document.querySelector(this.getAttribute('href'));
        if (t) { e.preventDefault(); t.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
    });
});

// ── Navbar scroll opacity ──
window.addEventListener('scroll', () => {
    document.getElementById('navbar').style.boxShadow =
        window.scrollY > 20 ? '0 4px 40px rgba(0,0,0,.4)' : 'none';
});
</script>
</body>
</html>