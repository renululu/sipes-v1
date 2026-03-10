<?php
// admin/dashboard.php
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

requireRole('admin');
$db = getDB();

$total_siswa     = $db->query("SELECT COUNT(*) as c FROM siswa")->fetch_assoc()['c'];
$total_kelas     = $db->query("SELECT COUNT(*) as c FROM kelas")->fetch_assoc()['c'];
$total_pending   = $db->query("SELECT COUNT(*) as c FROM izin WHERE status='pending'")->fetch_assoc()['c'];
$total_izin      = $db->query("SELECT COUNT(*) as c FROM izin")->fetch_assoc()['c'];
$total_disetujui = $db->query("SELECT COUNT(*) as c FROM izin WHERE status='disetujui'")->fetch_assoc()['c'];
$total_ditolak   = $db->query("SELECT COUNT(*) as c FROM izin WHERE status='ditolak'")->fetch_assoc()['c'];
$persen = $total_izin > 0 ? round(($total_disetujui / $total_izin) * 100) : 0;

$top_siswa = $db->query("
    SELECT u.nama_lengkap, k.nama_kelas, COUNT(i.id) AS total_izin
    FROM izin i JOIN siswa s ON i.siswa_id=s.id JOIN users u ON s.user_id=u.id JOIN kelas k ON s.kelas_id=k.id
    GROUP BY s.id ORDER BY total_izin DESC LIMIT 5
")->fetch_all(MYSQLI_ASSOC);

$izin_terbaru = $db->query("
    SELECT i.*, u.nama_lengkap, k.nama_kelas
    FROM izin i JOIN siswa s ON i.siswa_id=s.id JOIN users u ON s.user_id=u.id JOIN kelas k ON s.kelas_id=k.id
    ORDER BY i.created_at DESC LIMIT 8
")->fetch_all(MYSQLI_ASSOC);

$jam = (int)date('H');
$greeting = $jam < 11 ? 'Pagi' : ($jam < 15 ? 'Siang' : ($jam < 18 ? 'Sore' : 'Malam'));
?>
<!DOCTYPE html><html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Dashboard Admin — SIPES</title>
<link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,700;0,9..144,900;1,9..144,700&family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<style>
/* ═══ BASE ═══ */
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --bg:#0c0f1a;--bg2:#131728;--surface:#1a1f35;--surface2:#222841;--surface3:#2a3050;
  --border:rgba(255,255,255,.07);--border2:rgba(255,255,255,.12);
  --text:#f0f2ff;--text2:#9aa0c4;--text3:#5d6491;
  --lime:#b8f542;--lime2:#96d425;--lime-dim:rgba(184,245,66,.1);
  --blue:#4f7cff;--amber:#f59e0b;--red:#ff5c5c;--green:#22c55e;--purple:#a78bfa;
  --sidebar-w:240px;--topbar-h:64px;
  --radius-sm:8px;--radius:12px;--radius-lg:18px;
  --shadow:0 4px 24px rgba(0,0,0,.35);--tr:.22s cubic-bezier(.4,0,.2,1);
}
html{scroll-behavior:smooth}
body{font-family:'Outfit',sans-serif;background:var(--bg);color:var(--text);min-height:100vh;display:flex;overflow-x:hidden}
::-webkit-scrollbar{width:5px}::-webkit-scrollbar-track{background:transparent}::-webkit-scrollbar-thumb{background:var(--surface3);border-radius:4px}

/* ═══ SIDEBAR ═══ */
.sidebar{width:var(--sidebar-w);flex-shrink:0;background:var(--surface);border-right:1px solid var(--border);display:flex;flex-direction:column;position:fixed;top:0;left:0;bottom:0;z-index:100;transition:transform var(--tr)}
.sb-brand{height:var(--topbar-h);display:flex;align-items:center;gap:10px;padding:0 20px;border-bottom:1px solid var(--border);font-family:'Fraunces',serif;font-size:1.1rem;font-weight:900;letter-spacing:-.03em;color:var(--text);flex-shrink:0;text-decoration:none}
.sb-brand .bdg{background:var(--lime);color:#0c0f1a;padding:2px 7px;border-radius:5px;font-family:'Outfit',sans-serif;font-size:.6rem;font-weight:700;letter-spacing:.08em}
.sb-nav{flex:1;padding:16px 10px;overflow-y:auto}
.nav-lbl{font-size:.6rem;font-weight:700;letter-spacing:.12em;text-transform:uppercase;color:var(--text3);padding:8px 10px 5px;margin-top:6px}
.nav-a{display:flex;align-items:center;gap:10px;padding:9px 12px;border-radius:var(--radius-sm);color:var(--text2);text-decoration:none;font-size:.875rem;transition:all var(--tr);position:relative;margin-bottom:2px}
.nav-a:hover{background:var(--surface2);color:var(--text)}
.nav-a.on{background:var(--lime-dim);color:var(--lime);font-weight:600}
.nav-a.on::before{content:'';position:absolute;left:0;top:20%;bottom:20%;width:3px;background:var(--lime);border-radius:0 2px 2px 0}
.nav-ico{font-size:.95rem;width:20px;text-align:center;flex-shrink:0}
.nav-bdg{margin-left:auto;background:var(--red);color:#fff;font-size:.62rem;font-weight:700;padding:2px 7px;border-radius:100px}
.sb-foot{padding:12px 10px;border-top:1px solid var(--border);flex-shrink:0}
.usr-card{display:flex;align-items:center;gap:10px;padding:9px 12px;border-radius:var(--radius-sm);background:var(--surface2);border:1px solid var(--border)}
.usr-ava{width:32px;height:32px;border-radius:50%;background:rgba(255,170,0,.12);border:1.5px solid rgba(255,170,0,.25);display:grid;place-items:center;font-size:.9rem;flex-shrink:0}
.usr-name{font-size:.8rem;font-weight:600;color:var(--text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.usr-role{font-size:.66rem;color:var(--text3)}
.sb-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.65);z-index:99;backdrop-filter:blur(4px)}
.sb-overlay.show{display:block}

/* ═══ TOPBAR ═══ */
.topbar{position:fixed;top:0;right:0;left:var(--sidebar-w);height:var(--topbar-h);background:rgba(12,15,26,.85);backdrop-filter:blur(18px);border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;padding:0 32px;z-index:90;transition:left var(--tr)}
.tb-left{display:flex;align-items:center;gap:14px}
.ham{display:none;flex-direction:column;gap:5px;background:none;border:none;cursor:pointer;padding:4px}
.ham span{display:block;width:20px;height:2px;background:var(--text2);border-radius:1px;transition:var(--tr)}
.tb-title{font-family:'Fraunces',serif;font-size:1.1rem;font-weight:700;letter-spacing:-.03em;color:var(--text)}
.tb-sub{font-size:.7rem;color:var(--text3);margin-top:1px}
.tb-right{display:flex;align-items:center;gap:10px}
.tb-chip{display:inline-flex;align-items:center;gap:6px;padding:7px 14px;border-radius:var(--radius);font-size:.78rem;font-weight:600;border:1px solid var(--border2);background:var(--surface);color:var(--text2);text-decoration:none;transition:all var(--tr)}
.tb-chip:hover{border-color:var(--lime);color:var(--lime)}
.tb-chip.amber{border-color:rgba(245,158,11,.3);color:var(--amber);background:rgba(245,158,11,.07)}
.tb-clock{font-family:'Fraunces',serif;font-size:1rem;font-weight:700;color:var(--text3);letter-spacing:-.02em;min-width:48px;text-align:right}

/* ═══ MAIN ═══ */
.main{margin-left:var(--sidebar-w);padding-top:var(--topbar-h);flex:1;min-height:100vh}
.content{padding:32px;max-width:1280px}

/* ═══ COMMON COMPONENTS ═══ */
.eyebrow{font-size:.68rem;font-weight:700;letter-spacing:.14em;text-transform:uppercase;color:var(--lime);display:flex;align-items:center;gap:6px;margin-bottom:6px}
.eyebrow::before{content:'';display:block;width:14px;height:2px;background:var(--lime);border-radius:1px}
.pg-title{font-family:'Fraunces',serif;font-size:1.9rem;font-weight:900;letter-spacing:-.04em;line-height:1.05;color:var(--text)}
.pg-title em{font-style:italic;color:var(--lime)}
.pg-hdr{display:flex;align-items:flex-end;justify-content:space-between;margin-bottom:28px;gap:20px;flex-wrap:wrap}

/* Greeting */
.greeting{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius-lg);padding:26px 32px;display:flex;align-items:center;justify-content:space-between;gap:20px;margin-bottom:28px;position:relative;overflow:hidden}
.greeting::before{content:'';position:absolute;top:0;left:0;right:0;height:2px;background:linear-gradient(90deg,var(--amber),var(--lime),transparent)}
.greeting::after{content:'';position:absolute;right:-40px;top:-40px;width:180px;height:180px;border-radius:50%;background:radial-gradient(circle,rgba(255,170,0,.06),transparent 70%);pointer-events:none}
.gr-left{position:relative;z-index:1}
.gr-chips{display:flex;gap:10px;flex-shrink:0;flex-wrap:wrap}
.g-chip{display:flex;align-items:center;gap:8px;background:var(--surface2);border:1px solid var(--border2);border-radius:100px;padding:8px 16px;font-size:.78rem;color:var(--text2)}
.g-chip strong{font-weight:700;color:var(--text)}
.g-chip strong.lime{color:var(--lime)}

/* Stat cards */
.grid4{display:grid;grid-template-columns:repeat(4,1fr);gap:16px;margin-bottom:28px}
.sc-link{text-decoration:none}
.sc{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius-lg);padding:22px 24px;transition:all var(--tr);cursor:pointer;display:block}
.sc:hover{transform:translateY(-3px);box-shadow:var(--shadow);border-color:var(--border2)}
.sc-top{display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:14px}
.sc-ico{width:42px;height:42px;border-radius:11px;display:grid;place-items:center;font-size:1.1rem}
.sci-blue{background:rgba(79,124,255,.12)}.sci-green{background:rgba(34,197,94,.12)}.sci-amber{background:rgba(245,158,11,.12)}.sci-red{background:rgba(255,92,92,.12)}.sci-purple{background:rgba(167,139,250,.12)}
.sc-arrow{font-size:.75rem;color:var(--text3)}
.sc-num{font-family:'Fraunces',serif;font-size:2.4rem;font-weight:900;letter-spacing:-.06em;line-height:1;color:var(--text);margin-bottom:4px}
.sc-lbl{font-size:.76rem;color:var(--text3)}
.sc-bar{height:3px;border-radius:2px;background:var(--surface3);margin-top:16px;overflow:hidden}
.sc-fill{height:100%;border-radius:2px;transition:width 1s ease}
.fill-blue{background:var(--blue)}.fill-green{background:var(--green)}.fill-amber{background:var(--amber)}.fill-red{background:var(--red)}

/* Panel */
.panel{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius-lg);overflow:hidden;margin-bottom:20px}
.panel-head{display:flex;align-items:center;justify-content:space-between;padding:18px 24px;border-bottom:1px solid var(--border)}
.panel-title{font-family:'Fraunces',serif;font-size:.95rem;font-weight:700;color:var(--text);letter-spacing:-.02em}
.panel-link{font-size:.76rem;font-weight:600;color:var(--text3);text-decoration:none;padding:6px 12px;border-radius:var(--radius-sm);border:1px solid var(--border);transition:all var(--tr)}
.panel-link:hover{border-color:var(--lime);color:var(--lime)}
.panel-count{background:var(--lime);color:#0c0f1a;font-size:.66rem;font-weight:700;padding:2px 8px;border-radius:100px;margin-left:8px}
.panel-count.red{background:var(--red);color:#fff}
.empty-panel{text-align:center;padding:48px 24px}
.empty-icon{font-size:2.5rem;opacity:.3;margin-bottom:12px}
.empty-panel p{font-size:.83rem;color:var(--text3)}

/* Dash 2-col grid */
.grid2{display:grid;grid-template-columns:1fr 1fr;gap:20px}

/* Rank rows */
.rank-row{display:flex;align-items:center;gap:12px;padding:12px 24px;border-bottom:1px solid var(--border);transition:background var(--tr)}
.rank-row:last-child{border-bottom:none}
.rank-row:hover{background:rgba(255,255,255,.02)}
.rank-num{width:24px;height:24px;border-radius:6px;display:grid;place-items:center;font-size:.72rem;font-weight:800;background:var(--surface2);color:var(--text3);flex-shrink:0}
.rank-num.top{background:var(--lime-dim);color:var(--lime)}
.rank-info{flex:1;min-width:0}
.rank-name{font-size:.84rem;font-weight:600;color:var(--text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.rank-meta{font-size:.72rem;color:var(--text3);margin-top:2px}
.rank-bar{height:5px;background:var(--surface3);border-radius:3px;overflow:hidden;width:70px}
.rank-bar-fill{height:100%;border-radius:3px;background:linear-gradient(90deg,var(--lime),var(--lime2));transition:width 1s ease}
.rank-count{font-size:.75rem;font-weight:700;padding:3px 9px;border-radius:100px}
.rb-alert{background:rgba(255,92,92,.1);color:var(--red)}.rb-watch{background:rgba(245,158,11,.1);color:var(--amber)}.rb-normal{background:rgba(34,197,94,.1);color:var(--green)}

/* Izin rows */
.izin-row{display:flex;align-items:center;gap:12px;padding:12px 24px;border-bottom:1px solid var(--border);transition:background var(--tr)}
.izin-row:last-child{border-bottom:none}
.izin-row:hover{background:rgba(255,255,255,.02)}
.ir-name{font-size:.84rem;font-weight:600;color:var(--text)}
.ir-meta{font-size:.72rem;color:var(--text3);margin-top:2px}
.ir-left{flex:1;min-width:0}
.jb,.sb{display:inline-flex;align-items:center;gap:4px;padding:4px 10px;border-radius:100px;font-size:.72rem;font-weight:600;flex-shrink:0}
.jb-s{background:rgba(255,92,92,.1);color:#ff9a9a}.jb-k{background:rgba(79,124,255,.1);color:#7b9fff}.jb-sk{background:rgba(184,245,66,.1);color:var(--lime)}.jb-l{background:rgba(255,255,255,.05);color:var(--text3)}
.sb-p{background:rgba(245,158,11,.1);color:var(--amber)}.sb-ok{background:rgba(34,197,94,.1);color:var(--green)}.sb-x{background:rgba(255,92,92,.1);color:var(--red)}

/* Table shared */
.tbl-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius-lg);overflow:hidden}
.tbl-top{display:flex;align-items:center;justify-content:space-between;padding:18px 24px;border-bottom:1px solid var(--border)}
table.adm{width:100%;border-collapse:collapse;font-size:.84rem}
table.adm thead tr{background:var(--surface2)}
table.adm th{padding:11px 18px;text-align:left;font-size:.63rem;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:var(--text3);white-space:nowrap}
table.adm th:first-child{padding-left:24px}
table.adm th:last-child{padding-right:24px;text-align:right}
table.adm tbody tr{border-bottom:1px solid var(--border);transition:background var(--tr)}
table.adm tbody tr:last-child{border-bottom:none}
table.adm tbody tr:hover{background:rgba(255,255,255,.02)}
table.adm td{padding:13px 18px;color:var(--text2);vertical-align:middle}
table.adm td:first-child{padding-left:24px}
table.adm td:last-child{padding-right:24px;text-align:right}
.td-name{font-weight:600;color:var(--text);font-size:.87rem}
.td-sub{font-size:.72rem;color:var(--text3);font-family:monospace;margin-top:2px}
.td-kelas{display:inline-flex;padding:2px 9px;border-radius:6px;background:var(--surface2);border:1px solid var(--border2);font-size:.72rem;font-weight:600;color:var(--text3)}

/* Buttons */
.btn{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:var(--radius);font-size:.82rem;font-weight:600;font-family:'Outfit',sans-serif;cursor:pointer;border:none;transition:all var(--tr);text-decoration:none}
.btn-lime{background:var(--lime);color:#0c0f1a}
.btn-lime:hover{background:var(--lime2);transform:translateY(-1px)}
.btn-ghost{background:var(--surface);border:1px solid var(--border2);color:var(--text2)}
.btn-ghost:hover{border-color:var(--lime);color:var(--lime)}
.btn-danger{background:rgba(255,92,92,.1);border:1px solid rgba(255,92,92,.2);color:var(--red)}
.btn-danger:hover{background:rgba(255,92,92,.2)}
.btn-warn{background:rgba(245,158,11,.1);border:1px solid rgba(245,158,11,.2);color:var(--amber)}
.btn-warn:hover{background:rgba(245,158,11,.2)}
.btn-sm{padding:6px 12px;font-size:.76rem}

/* Filter / Form */
.filter-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius-lg);padding:22px 28px;margin-bottom:24px}
.filter-card form{display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end}
.fg{display:flex;flex-direction:column;gap:7px;min-width:140px;flex:1}
.fg.fixed{flex:none}
.flbl{font-size:.7rem;font-weight:700;color:var(--text2);letter-spacing:.08em;text-transform:uppercase}
.finput{padding:9px 14px;background:var(--bg2);border:1.5px solid var(--border2);border-radius:var(--radius-sm);color:var(--text);font-size:.875rem;font-family:'Outfit',sans-serif;outline:none;transition:all var(--tr)}
.finput::placeholder{color:var(--text3)}
.finput:focus{border-color:var(--lime);box-shadow:0 0 0 3px rgba(184,245,66,.1)}
select.finput{cursor:pointer;appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' stroke='%235d6491' stroke-width='1.5' fill='none' stroke-linecap='round'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 12px center;padding-right:34px}
select.finput option{background:var(--surface2)}
textarea.finput{resize:vertical;min-height:90px;line-height:1.6}

/* Form card (sidebar form) */
.form-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius-lg);overflow:hidden}
.form-card-head{padding:20px 24px;border-bottom:1px solid var(--border);background:var(--surface2)}
.form-card-title{font-family:'Fraunces',serif;font-size:1rem;font-weight:700;color:var(--text);letter-spacing:-.02em}
.form-card-body{padding:24px}
.fg-mb{margin-bottom:16px}
.flbl-req::after{content:' *';color:var(--lime)}
.alert-err{display:flex;gap:12px;align-items:flex-start;background:rgba(255,92,92,.07);border:1px solid rgba(255,92,92,.2);border-radius:var(--radius);padding:14px 16px;margin-bottom:18px;font-size:.83rem;color:#ff9a9a}
.alert-err ul{padding-left:16px}

/* Split layout */
.split{display:grid;gap:20px;align-items:start}
.split-1-340{grid-template-columns:1fr 340px}
.split-1-380{grid-template-columns:1fr 380px}

/* Jenis / status badges */
.badge-jenis{display:inline-flex;align-items:center;gap:4px;padding:3px 9px;border-radius:100px;font-size:.72rem;font-weight:600}
.badge-status{display:inline-flex;align-items:center;gap:4px;padding:3px 10px;border-radius:100px;font-size:.72rem;font-weight:700}
.bst-dot{width:5px;height:5px;border-radius:50%;background:currentColor}
.bst-pending{background:rgba(245,158,11,.1);color:var(--amber);border:1px solid rgba(245,158,11,.2)}
.bst-ok{background:rgba(34,197,94,.1);color:var(--green);border:1px solid rgba(34,197,94,.2)}
.bst-x{background:rgba(255,92,92,.1);color:var(--red);border:1px solid rgba(255,92,92,.2)}

/* Bukti link */
.bukti-link{display:inline-flex;align-items:center;gap:5px;padding:5px 10px;border-radius:var(--radius-sm);background:var(--surface2);border:1px solid var(--border2);color:var(--text2);text-decoration:none;font-size:.75rem;transition:all var(--tr)}
.bukti-link:hover{border-color:var(--lime);color:var(--lime)}

/* Responsive */
@media(max-width:900px){
  .sidebar{transform:translateX(-100%)}.sidebar.open{transform:translateX(0);box-shadow:0 0 60px rgba(0,0,0,.6)}
  .topbar{left:0}.main{margin-left:0}.ham{display:flex}.content{padding:20px 16px}
  .grid4{grid-template-columns:1fr 1fr}.grid2{grid-template-columns:1fr}.split{grid-template-columns:1fr!important}
  .greeting{flex-direction:column;align-items:flex-start}.gr-chips{display:none}
}
@media(max-width:540px){
  .grid4{grid-template-columns:1fr 1fr}
  .hide-sm{display:none}
}
</style>
</head>
<body>

<!-- ═══ SIDEBAR ═══ -->
<aside class="sidebar" id="sidebar">
  <a href="<?= BASE_URL ?>/admin/dashboard.php" class="sb-brand">SIPES <span class="bdg">ADMIN</span></a>
  <nav class="sb-nav">
    <div class="nav-lbl">Menu Utama</div>
    <a href="<?= BASE_URL ?>/admin/dashboard.php" class="nav-a on"><span class="nav-ico">📊</span> Dashboard</a>
    <a href="<?= BASE_URL ?>/admin/siswa.php" class="nav-a"><span class="nav-ico">👨‍🎓</span> Data Siswa</a>
    <a href="<?= BASE_URL ?>/admin/kelas.php" class="nav-a"><span class="nav-ico">🏫</span> Data Kelas</a>
    <a href="<?= BASE_URL ?>/admin/izin.php" class="nav-a">
      <span class="nav-ico">📋</span> Semua Izin
      <?php if ($total_pending > 0): ?><span class="nav-bdg"><?= $total_pending ?></span><?php endif; ?>
    </a>
    <div class="nav-lbl">Laporan</div>
    <a href="<?= BASE_URL ?>/admin/laporan.php" class="nav-a"><span class="nav-ico">📈</span> Laporan</a>
    <div class="nav-lbl">Akun</div>
    <a href="<?= BASE_URL ?>/auth/logout.php" class="nav-a"><span class="nav-ico">🚪</span> Keluar</a>
  </nav>
  <div class="sb-foot">
    <div class="usr-card">
      <div class="usr-ava">👑</div>
      <div><div class="usr-name">Administrator</div><div class="usr-role">Super Admin</div></div>
    </div>
  </div>
</aside>
<div class="sb-overlay" id="sbOverlay"></div>

<!-- ═══ TOPBAR ═══ -->
<div class="topbar">
  <div class="tb-left">
    <button class="ham" id="hamBtn"><span></span><span></span><span></span></button>
    <div><div class="tb-title">Dashboard</div><div class="tb-sub"><?= date('l, d F Y') ?></div></div>
  </div>
  <div class="tb-right">
    <?php if ($total_pending > 0): ?>
    <a href="<?= BASE_URL ?>/admin/izin.php?status=pending" class="tb-chip amber">⏳ <?= $total_pending ?> Pending</a>
    <?php endif; ?>
    <div class="tb-clock" id="clock">--:--</div>
  </div>
</div>

<!-- ═══ CONTENT ═══ -->
<div class="main"><div class="content">

  <!-- Greeting -->
  <div class="greeting">
    <div class="gr-left">
      <div class="eyebrow">Selamat <?= $greeting ?>, Admin</div>
      <div class="pg-title">Pantau <em>Semua</em> Aktivitas</div>
      <div style="font-size:.875rem;color:var(--text2);margin-top:6px;font-weight:300">Kelola data siswa, kelas, dan perizinan dari satu panel.</div>
    </div>
    <div class="gr-chips">
      <div class="g-chip">📊 Approval Rate <strong class="lime"><?= $persen ?>%</strong></div>
      <div class="g-chip">👨‍🎓 Siswa <strong><?= $total_siswa ?></strong></div>
      <div class="g-chip">🏫 Kelas <strong><?= $total_kelas ?></strong></div>
    </div>
  </div>

  <!-- Stat cards -->
  <div class="grid4">
    <?php
    $cards = [
      ['👨‍🎓','Total Siswa',   $total_siswa,   'sci-blue',  'fill-blue',  BASE_URL.'/admin/siswa.php'],
      ['🏫','Total Kelas',    $total_kelas,   'sci-green', 'fill-green', BASE_URL.'/admin/kelas.php'],
      ['⏳','Izin Pending',   $total_pending, 'sci-amber', 'fill-amber', BASE_URL.'/admin/izin.php?status=pending'],
      ['📋','Total Izin',     $total_izin,    'sci-red',   'fill-red',   BASE_URL.'/admin/izin.php'],
    ];
    $maxCard = max($total_siswa,$total_kelas,$total_pending,$total_izin,1);
    foreach ($cards as [$ico,$lbl,$val,$icoCls,$fillCls,$link]): ?>
    <a href="<?= $link ?>" class="sc-link">
      <div class="sc">
        <div class="sc-top">
          <div class="sc-ico <?= $icoCls ?>"><?= $ico ?></div>
          <span class="sc-arrow">→</span>
        </div>
        <div class="sc-num"><?= number_format($val) ?></div>
        <div class="sc-lbl"><?= $lbl ?></div>
        <div class="sc-bar"><div class="sc-fill <?= $fillCls ?>" style="width:<?= $maxCard>0?round(($val/$maxCard)*100):0 ?>%"></div></div>
      </div>
    </a>
    <?php endforeach; ?>
  </div>

  <!-- Bottom 2-col -->
  <div class="grid2">

    <!-- Top siswa sering izin -->
    <div class="panel">
      <div class="panel-head">
        <div class="panel-title">🏆 Siswa Sering Izin <span style="font-size:.72rem;color:var(--text3);font-weight:400">Top 5</span></div>
        <a href="<?= BASE_URL ?>/admin/izin.php" class="panel-link">Semua →</a>
      </div>
      <?php if (empty($top_siswa)): ?>
      <div class="empty-panel"><div class="empty-icon">📊</div><p>Belum ada data.</p></div>
      <?php else:
        $maxTop = $top_siswa[0]['total_izin'];
        foreach ($top_siswa as $idx => $s):
          $w    = $maxTop > 0 ? round(($s['total_izin']/$maxTop)*100) : 0;
          $risk = $s['total_izin'] >= 5 ? 'rb-alert' : ($s['total_izin'] >= 3 ? 'rb-watch' : 'rb-normal');
      ?>
      <div class="rank-row">
        <div class="rank-num <?= $idx < 3 ? 'top' : '' ?>"><?= $idx+1 ?></div>
        <div class="rank-info">
          <div class="rank-name"><?= sanitize($s['nama_lengkap']) ?></div>
          <div class="rank-meta"><?= sanitize($s['nama_kelas']) ?></div>
        </div>
        <div class="rank-bar"><div class="rank-bar-fill" style="width:<?= $w ?>%"></div></div>
        <span class="rank-count <?= $risk ?>"><?= $s['total_izin'] ?>×</span>
      </div>
      <?php endforeach; endif; ?>
    </div>

    <!-- Izin terbaru -->
    <div class="panel">
      <div class="panel-head">
        <div class="panel-title">📥 Izin Terbaru</div>
        <a href="<?= BASE_URL ?>/admin/izin.php" class="panel-link">Semua →</a>
      </div>
      <?php if (empty($izin_terbaru)): ?>
      <div class="empty-panel"><div class="empty-icon">📭</div><p>Belum ada data.</p></div>
      <?php else:
        $jMap = ['sakit'=>['🤒','jb-s'],'keperluan_keluarga'=>['👨‍👩‍👧','jb-k'],'kegiatan_sekolah'=>['🏫','jb-sk'],'lainnya'=>['📌','jb-l']];
        $sMap = ['pending'=>['sb-p','⏳'],'disetujui'=>['sb-ok','✅'],'ditolak'=>['sb-x','❌']];
        foreach ($izin_terbaru as $iz):
          [$ji,$jc] = $jMap[$iz['jenis_izin']] ?? ['📌','jb-l'];
          [$sc,$si] = $sMap[$iz['status']] ?? ['sb-p','⏳'];
      ?>
      <div class="izin-row">
        <div class="ir-left">
          <div class="ir-name"><?= sanitize($iz['nama_lengkap']) ?></div>
          <div class="ir-meta"><?= sanitize($iz['nama_kelas']) ?> · <?= date('d/m/Y H:i', strtotime($iz['created_at'])) ?></div>
        </div>
        <span class="jb <?= $jc ?>"><?= $ji ?></span>
        <span class="sb <?= $sc ?>"><?= $si ?></span>
      </div>
      <?php endforeach; endif; ?>
    </div>

  </div>
</div></div>

<script>
const sb=document.getElementById('sidebar'),ov=document.getElementById('sbOverlay');
document.getElementById('hamBtn').addEventListener('click',()=>{sb.classList.toggle('open');ov.classList.toggle('show')});
ov.addEventListener('click',()=>{sb.classList.remove('open');ov.classList.remove('show')});
function tick(){const e=document.getElementById('clock');if(e)e.textContent=new Date().toLocaleTimeString('id-ID',{hour:'2-digit',minute:'2-digit'})}
tick();setInterval(tick,1000);
document.querySelectorAll('.sc-fill,.rank-bar-fill').forEach(el=>{const w=el.style.width;el.style.width='0';requestAnimationFrame(()=>setTimeout(()=>{el.style.width=w},100))});
</script>
</body></html>