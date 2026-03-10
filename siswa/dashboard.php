<?php
// siswa/dashboard.php
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

requireRole('siswa');
$user  = getCurrentUser(); // returns: id, username, nama, role
$siswa = getSiswaByUserId($user['id']); // returns: nama_lengkap, nis, nama_kelas, email, dll

if (!$siswa) {
    die('Data siswa tidak ditemukan. Hubungi admin.');
}

$db  = getDB();
$sid = $siswa['id'];

// ── Stats ──
$statsRow = $db->query("
    SELECT
        COUNT(*) AS total,
        SUM(status='pending')   AS pending,
        SUM(status='disetujui') AS disetujui,
        SUM(status='ditolak')   AS ditolak
    FROM izin WHERE siswa_id = $sid
")->fetch_assoc();
$total     = (int)$statsRow['total'];
$pending   = (int)$statsRow['pending'];
$disetujui = (int)$statsRow['disetujui'];
$ditolak   = (int)$statsRow['ditolak'];

// ── Latest 10 izin ──
$stmt = $db->prepare("
    SELECT i.*,
           DATE_FORMAT(i.tanggal_mulai,  '%d %b %Y') AS fmt_mulai,
           DATE_FORMAT(i.tanggal_selesai,'%d %b %Y') AS fmt_selesai,
           DATEDIFF(i.tanggal_selesai, i.tanggal_mulai) + 1 AS durasi,
           u.nama_lengkap AS nama_guru
    FROM izin i
    LEFT JOIN users u ON i.diproses_oleh = u.id
    WHERE i.siswa_id = ?
    ORDER BY i.created_at DESC
    LIMIT 10
");
$stmt->bind_param('i', $sid);
$stmt->execute();
$izinList = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// ── Greeting ──
$jam      = (int)date('H');
$greeting = $jam < 11 ? 'Pagi' : ($jam < 15 ? 'Siang' : ($jam < 18 ? 'Sore' : 'Malam'));
$firstName = explode(' ', $user['nama'])[0]; // session key is 'nama'

$jenisLabel = [
    'sakit'              => ['🤒', 'Sakit'],
    'keperluan_keluarga' => ['👨‍👩‍👧', 'Keperluan Keluarga'],
    'kegiatan_sekolah'   => ['🏫', 'Kegiatan Sekolah'],
    'lainnya'            => ['📌', 'Lainnya'],
];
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
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --bg:#0c0f1a;--bg2:#131728;--surface:#1a1f35;--surface2:#222841;--surface3:#2a3050;
  --border:rgba(255,255,255,.07);--border2:rgba(255,255,255,.12);
  --text:#f0f2ff;--text2:#9aa0c4;--text3:#5d6491;
  --lime:#b8f542;--lime2:#96d425;--lime-dim:rgba(184,245,66,.1);
  --blue:#4f7cff;--amber:#f59e0b;--red:#ff5c5c;--green:#22c55e;
  --sidebar-w:240px;--topbar-h:64px;
  --radius:12px;--radius-lg:18px;
  --shadow:0 4px 24px rgba(0,0,0,.35);--tr:.22s cubic-bezier(.4,0,.2,1)
}
html{scroll-behavior:smooth}
body{font-family:'Outfit',sans-serif;background:var(--bg);color:var(--text);min-height:100vh;display:flex;overflow-x:hidden}
::-webkit-scrollbar{width:5px}::-webkit-scrollbar-track{background:transparent}::-webkit-scrollbar-thumb{background:var(--surface3);border-radius:4px}

/* SIDEBAR */
.sidebar{width:var(--sidebar-w);flex-shrink:0;background:var(--surface);border-right:1px solid var(--border);display:flex;flex-direction:column;position:fixed;top:0;left:0;bottom:0;z-index:100;transition:transform var(--tr)}
.sb-brand{height:var(--topbar-h);display:flex;align-items:center;gap:10px;padding:0 20px;border-bottom:1px solid var(--border);font-family:'Fraunces',serif;font-size:1.1rem;font-weight:900;letter-spacing:-.03em;color:var(--text);text-decoration:none;flex-shrink:0}
.sb-brand .bdg{background:var(--lime-dim);color:var(--lime);padding:2px 8px;border-radius:5px;font-family:'Outfit',sans-serif;font-size:.6rem;font-weight:700;letter-spacing:.08em;border:1px solid rgba(184,245,66,.2)}
.sb-nav{flex:1;padding:16px 10px;overflow-y:auto}
.nav-lbl{font-size:.6rem;font-weight:700;letter-spacing:.12em;text-transform:uppercase;color:var(--text3);padding:8px 10px 5px;margin-top:6px}
.nav-a{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:10px;color:var(--text2);text-decoration:none;font-size:.875rem;transition:all var(--tr);position:relative;margin-bottom:2px}
.nav-a:hover{background:var(--surface2);color:var(--text)}
.nav-a.on{background:var(--lime-dim);color:var(--lime);font-weight:600}
.nav-a.on::before{content:'';position:absolute;left:0;top:20%;bottom:20%;width:3px;background:var(--lime);border-radius:0 2px 2px 0}
.nav-ico{font-size:.95rem;width:20px;text-align:center;flex-shrink:0}
.sb-foot{padding:12px 10px;border-top:1px solid var(--border);flex-shrink:0}
.usr-card{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:10px;background:var(--surface2);border:1px solid var(--border)}
.usr-ava{width:34px;height:34px;border-radius:50%;background:var(--lime-dim);border:1.5px solid rgba(184,245,66,.25);display:grid;place-items:center;font-size:1rem;flex-shrink:0}
.usr-name{font-size:.8rem;font-weight:600;color:var(--text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.usr-role{font-size:.66rem;color:var(--text3)}
.usr-kelas{font-size:.64rem;color:var(--lime);margin-top:1px}
.sb-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.65);z-index:99;backdrop-filter:blur(4px)}
.sb-overlay.show{display:block}

/* TOPBAR */
.topbar{position:fixed;top:0;right:0;left:var(--sidebar-w);height:var(--topbar-h);background:rgba(12,15,26,.88);backdrop-filter:blur(18px);border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;padding:0 32px;z-index:90;transition:left var(--tr)}
.tb-left{display:flex;align-items:center;gap:14px}
.ham{display:none;flex-direction:column;gap:5px;background:none;border:none;cursor:pointer;padding:4px}
.ham span{display:block;width:20px;height:2px;background:var(--text2);border-radius:1px}
.tb-title{font-family:'Fraunces',serif;font-size:1.05rem;font-weight:700;letter-spacing:-.03em}
.tb-sub{font-size:.68rem;color:var(--text3);margin-top:1px}
.tb-right{display:flex;align-items:center;gap:10px}
.tb-clock{font-family:'Fraunces',serif;font-size:1rem;font-weight:700;color:var(--text3);letter-spacing:-.02em}
.btn-new{display:inline-flex;align-items:center;gap:7px;padding:9px 18px;background:var(--lime);color:#0c0f1a;border:none;border-radius:var(--radius);font-size:.82rem;font-weight:700;font-family:'Outfit',sans-serif;cursor:pointer;text-decoration:none;transition:all var(--tr);box-shadow:0 0 20px rgba(184,245,66,.18)}
.btn-new:hover{background:var(--lime2);transform:translateY(-1px)}

/* MAIN */
.main{margin-left:var(--sidebar-w);padding-top:var(--topbar-h);flex:1;min-height:100vh}
.content{padding:32px;max-width:1100px}

/* GREETING */
.greeting{
  position:relative;overflow:hidden;
  background:linear-gradient(135deg,var(--surface) 0%,var(--surface2) 100%);
  border:1px solid var(--border2);border-radius:var(--radius-lg);
  padding:28px 32px;margin-bottom:24px;
  display:flex;align-items:center;justify-content:space-between;gap:20px
}
.greeting::before{
  content:'';position:absolute;top:-40px;right:-40px;
  width:200px;height:200px;border-radius:50%;
  background:radial-gradient(circle,rgba(184,245,66,.07) 0%,transparent 70%);pointer-events:none
}
.g-eyebrow{font-size:.7rem;font-weight:700;color:var(--lime);letter-spacing:.12em;text-transform:uppercase;margin-bottom:6px;display:flex;align-items:center;gap:6px}
.g-eyebrow::before{content:'';display:block;width:12px;height:2px;background:var(--lime);border-radius:1px}
.g-name{font-family:'Fraunces',serif;font-size:clamp(1.4rem,3vw,2rem);font-weight:900;letter-spacing:-.04em;color:var(--text);line-height:1;margin-bottom:8px}
.g-name em{font-style:italic;color:var(--lime)}
.g-sub{font-size:.84rem;color:var(--text2);font-weight:300}
.g-chips{display:flex;align-items:center;gap:8px;flex-shrink:0;flex-wrap:wrap;justify-content:flex-end}
.g-chip{display:inline-flex;align-items:center;gap:7px;background:rgba(255,255,255,.04);border:1px solid var(--border2);border-radius:100px;padding:7px 14px;font-size:.78rem;color:var(--text2);font-weight:500}
.g-chip strong{color:var(--text)}

/* PENDING NOTICE */
.pending-notice{
  display:flex;align-items:flex-start;gap:14px;
  background:rgba(245,158,11,.07);border:1px solid rgba(245,158,11,.2);
  border-left:3px solid var(--amber);border-radius:var(--radius);
  padding:16px 20px;margin-bottom:20px;
  animation:slideDown .4s ease
}
@keyframes slideDown{from{opacity:0;transform:translateY(-8px)}to{opacity:1;transform:translateY(0)}}
.pn-ico{font-size:1.3rem;flex-shrink:0;margin-top:1px}
.pn-title{font-size:.84rem;font-weight:700;color:var(--amber);margin-bottom:3px}
.pn-desc{font-size:.78rem;color:var(--text2);font-weight:300;line-height:1.5}

/* STATS */
.stats-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:24px}
.sc{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius-lg);padding:20px 22px;transition:all var(--tr);cursor:default}
.sc:hover{transform:translateY(-2px);box-shadow:var(--shadow)}
.sc-ico{width:38px;height:38px;border-radius:10px;display:grid;place-items:center;font-size:1rem;margin-bottom:14px}
.ico-blue  {background:rgba(79,124,255,.12)}.ico-amber{background:rgba(245,158,11,.12)}
.ico-green {background:rgba(34,197,94,.1)}.ico-red{background:rgba(255,92,92,.1)}
.sc-num{font-family:'Fraunces',serif;font-size:2.2rem;font-weight:900;letter-spacing:-.06em;color:var(--text);line-height:1;margin-bottom:4px}
.sc-num.blue{color:var(--blue)}.sc-num.amber{color:var(--amber)}.sc-num.green{color:var(--green)}.sc-num.red{color:var(--red)}
.sc-lbl{font-size:.72rem;color:var(--text3)}
.sc-bar{height:3px;background:var(--surface3);border-radius:2px;margin-top:14px;overflow:hidden}
.sc-bar-fill{height:100%;border-radius:2px;transition:width 1s ease}
.sbf-blue{background:var(--blue)}.sbf-amber{background:var(--amber)}.sbf-green{background:var(--green)}.sbf-red{background:var(--red)}

/* TWO COLUMN */
.two-col{display:grid;grid-template-columns:1fr 320px;gap:20px;align-items:start}

/* PANEL */
.panel{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius-lg);overflow:hidden;margin-bottom:18px}
.panel:last-child{margin-bottom:0}
.ph{display:flex;align-items:center;justify-content:space-between;padding:18px 24px;border-bottom:1px solid var(--border)}
.ph-title{font-family:'Fraunces',serif;font-size:.95rem;font-weight:700;color:var(--text);letter-spacing:-.02em}
.ph-sub{font-size:.72rem;color:var(--text3);margin-top:2px}
.ph-link{font-size:.75rem;color:var(--text2);text-decoration:none;border:1px solid var(--border2);padding:5px 12px;border-radius:8px;transition:all var(--tr);font-weight:500}
.ph-link:hover{border-color:var(--lime);color:var(--lime)}

/* IZIN LIST */
.izin-item{
  display:flex;align-items:center;gap:14px;
  padding:14px 24px;border-bottom:1px solid var(--border);
  transition:background var(--tr);position:relative
}
.izin-item:last-child{border-bottom:none}
.izin-item:hover{background:rgba(255,255,255,.02)}
.izin-item::before{content:'';position:absolute;left:0;top:15%;bottom:15%;width:3px;border-radius:0 2px 2px 0}
.izin-item.pending::before{background:var(--amber)}
.izin-item.disetujui::before{background:var(--green)}
.izin-item.ditolak::before{background:var(--red)}
@keyframes pulseAmber{0%,100%{box-shadow:0 0 0 0 rgba(245,158,11,0)}50%{box-shadow:0 0 0 4px rgba(245,158,11,.1)}}
.izin-item.pending{animation:pulseAmber 3s ease infinite}
.izin-item.pending:hover{animation:none}
.ii-ico{width:40px;height:40px;border-radius:10px;display:grid;place-items:center;font-size:1.2rem;flex-shrink:0}
.ii-ico.sakit             {background:rgba(255,92,92,.1)}
.ii-ico.keperluan_keluarga{background:rgba(79,124,255,.1)}
.ii-ico.kegiatan_sekolah  {background:rgba(184,245,66,.08)}
.ii-ico.lainnya           {background:rgba(167,139,250,.1)}
.ii-body{flex:1;min-width:0}
.ii-jenis{font-size:.86rem;font-weight:600;color:var(--text);margin-bottom:3px}
.ii-meta{font-size:.73rem;color:var(--text3)}
.ii-right{display:flex;flex-direction:column;align-items:flex-end;gap:5px;flex-shrink:0}
.sbadge{display:inline-flex;align-items:center;gap:5px;padding:4px 11px;border-radius:100px;font-size:.71rem;font-weight:700}
.sbadge-dot{width:5px;height:5px;border-radius:50%;background:currentColor;flex-shrink:0}
.st-pending  {background:rgba(245,158,11,.1);color:var(--amber);border:1px solid rgba(245,158,11,.2)}
.st-disetujui{background:rgba(34,197,94,.1); color:var(--green);border:1px solid rgba(34,197,94,.2)}
.st-ditolak  {background:rgba(255,92,92,.1); color:var(--red);  border:1px solid rgba(255,92,92,.2)}
.ii-guru{font-size:.68rem;color:var(--text3)}
.ii-catatan{
  max-width:200px;font-size:.72rem;color:var(--text3);
  font-style:italic;text-overflow:ellipsis;overflow:hidden;white-space:nowrap;
  background:rgba(255,255,255,.03);border:1px solid var(--border);
  border-radius:6px;padding:3px 8px
}

/* EMPTY STATE */
.empty-state{text-align:center;padding:52px 24px}
.es-ico{font-size:3rem;opacity:.25;margin-bottom:16px}
.es-title{font-family:'Fraunces',serif;font-size:1.1rem;color:var(--text2);margin-bottom:8px}
.es-desc{font-size:.83rem;color:var(--text3);margin-bottom:20px;line-height:1.6}
.btn-ghost{display:inline-flex;align-items:center;gap:7px;padding:10px 20px;border:1.5px solid var(--border2);background:var(--surface);color:var(--text2);border-radius:var(--radius);font-size:.82rem;font-weight:600;font-family:'Outfit',sans-serif;text-decoration:none;transition:all var(--tr)}
.btn-ghost:hover{border-color:var(--lime);color:var(--lime)}

/* RIGHT COLUMN */
.quick-card{
  position:relative;overflow:hidden;
  background:linear-gradient(135deg,var(--surface2) 0%,var(--surface3) 100%);
  border:1px solid var(--border2);border-radius:var(--radius-lg);padding:22px;margin-bottom:18px
}
.quick-card::after{content:'📋';position:absolute;right:14px;bottom:-6px;font-size:3.5rem;opacity:.06;pointer-events:none}
.qc-title{font-family:'Fraunces',serif;font-size:.9rem;font-weight:700;color:var(--text);margin-bottom:6px;letter-spacing:-.02em}
.qc-desc{font-size:.78rem;color:var(--text2);font-weight:300;line-height:1.6;margin-bottom:18px}
.btn-primary{display:flex;align-items:center;justify-content:center;gap:8px;width:100%;padding:12px;background:var(--lime);color:#0c0f1a;border:none;border-radius:var(--radius);font-size:.86rem;font-weight:700;font-family:'Outfit',sans-serif;cursor:pointer;text-decoration:none;transition:all var(--tr);box-shadow:0 0 22px rgba(184,245,66,.2)}
.btn-primary:hover{background:var(--lime2);transform:translateY(-1px);box-shadow:0 4px 28px rgba(184,245,66,.3)}

/* Status legend */
.legend-item{display:flex;align-items:center;gap:12px;padding:11px 0;border-bottom:1px solid var(--border)}
.legend-item:last-child{border-bottom:none}
.legend-item .sbadge{flex-shrink:0}
.legend-desc{font-size:.77rem;color:var(--text2);line-height:1.4}

/* Profile card */
.pc-header{display:flex;align-items:center;gap:13px;margin-bottom:16px;padding-bottom:16px;border-bottom:1px solid var(--border)}
.pc-ava{width:44px;height:44px;border-radius:50%;background:var(--lime-dim);border:2px solid rgba(184,245,66,.2);display:grid;place-items:center;font-size:1.3rem;flex-shrink:0}
.pc-name{font-size:.88rem;font-weight:700;color:var(--text);margin-bottom:2px}
.pc-nis{font-size:.72rem;color:var(--text3);font-family:monospace}
.pc-row{display:flex;align-items:center;justify-content:space-between;padding:7px 0}
.pc-row:not(:last-child){border-bottom:1px solid var(--border)}
.pc-key{font-size:.73rem;color:var(--text3)}
.pc-val{font-size:.76rem;color:var(--text2);font-weight:500}
.pc-val.lime{color:var(--lime)}

/* Timeline */
.tl-item{display:flex;gap:12px;padding-bottom:18px;position:relative}
.tl-item:last-child{padding-bottom:0}
.tl-item:not(:last-child)::before{content:'';position:absolute;left:11px;top:24px;bottom:0;width:1px;background:var(--border)}
.tl-dot{width:24px;height:24px;border-radius:50%;flex-shrink:0;display:grid;place-items:center;font-size:.7rem;border:2px solid var(--border)}
.tl-ok  {background:rgba(34,197,94,.12);border-color:rgba(34,197,94,.3);color:var(--green)}
.tl-wait{background:rgba(245,158,11,.12);border-color:rgba(245,158,11,.3);color:var(--amber)}
.tl-fail{background:rgba(255,92,92,.1); border-color:rgba(255,92,92,.3); color:var(--red)}
.tl-title{font-size:.8rem;font-weight:600;color:var(--text);margin-bottom:2px}
.tl-time {font-size:.69rem;color:var(--text3)}

/* Responsive */
@media(max-width:900px){
  .sidebar{transform:translateX(-100%)}.sidebar.open{transform:translateX(0);box-shadow:0 0 60px rgba(0,0,0,.6)}
  .topbar{left:0}.main{margin-left:0}.ham{display:flex}.content{padding:20px 16px}
  .stats-grid{grid-template-columns:repeat(2,1fr)}.two-col{grid-template-columns:1fr}
}
@media(max-width:560px){
  .greeting{flex-direction:column;align-items:flex-start}.g-chips{justify-content:flex-start}
  .ii-right .ii-guru{display:none}.ii-catatan{display:none}
}
</style>
</head>
<body>

<!-- SIDEBAR -->
<aside class="sidebar" id="sidebar">
  <a href="<?= BASE_URL ?>/siswa/dashboard.php" class="sb-brand">SIPES <span class="bdg">SISWA</span></a>
  <nav class="sb-nav">
    <div class="nav-lbl">Menu</div>
    <a href="<?= BASE_URL ?>/siswa/dashboard.php"   class="nav-a on"><span class="nav-ico">🏠</span> Dashboard</a>
    <a href="<?= BASE_URL ?>/siswa/ajukan_izin.php" class="nav-a"><span class="nav-ico">📝</span> Ajukan Izin</a>
    <a href="<?= BASE_URL ?>/siswa/riwayat.php"     class="nav-a"><span class="nav-ico">📋</span> Riwayat Izin</a>
    <div class="nav-lbl">Akun</div>
    <a href="<?= BASE_URL ?>/auth/logout.php" class="nav-a"><span class="nav-ico">🚪</span> Keluar</a>
  </nav>
  <div class="sb-foot">
    <div class="usr-card">
      <div class="usr-ava">👨‍🎓</div>
      <div style="min-width:0">
        <div class="usr-name"><?= sanitize($user['nama']) ?></div>
        <div class="usr-role">Siswa</div>
        <div class="usr-kelas">📚 <?= sanitize($siswa['nama_kelas']) ?></div>
      </div>
    </div>
  </div>
</aside>
<div class="sb-overlay" id="sbOverlay"></div>

<!-- TOPBAR -->
<div class="topbar">
  <div class="tb-left">
    <button class="ham" id="hamBtn"><span></span><span></span><span></span></button>
    <div>
      <div class="tb-title">Dashboard</div>
      <div class="tb-sub">Selamat <?= $greeting ?>, <?= sanitize($firstName) ?> 👋</div>
    </div>
  </div>
  <div class="tb-right">
    <div class="tb-clock" id="clock">--:--</div>
    <a href="<?= BASE_URL ?>/siswa/ajukan_izin.php" class="btn-new">+ Ajukan Izin</a>
  </div>
</div>

<!-- CONTENT -->
<div class="main"><div class="content">

  <!-- Greeting banner -->
  <div class="greeting">
    <div>
      <div class="g-eyebrow">Selamat <?= $greeting ?></div>
      <div class="g-name"><?= sanitize($firstName) ?> <em>👋</em></div>
      <div class="g-sub">
        <?php if ($pending > 0): ?>
          <strong><?= $pending ?></strong> izin kamu sedang menunggu persetujuan guru.
        <?php elseif ($total == 0): ?>
          Belum ada pengajuan izin. Klik tombol di atas untuk mulai.
        <?php else: ?>
          Semua izin sudah diproses. Lihat riwayat di bawah.
        <?php endif; ?>
      </div>
    </div>
    <div class="g-chips">
      <div class="g-chip">📚 Kelas <strong><?= sanitize($siswa['nama_kelas']) ?></strong></div>
      <div class="g-chip">🪪 NIS <strong><?= sanitize($siswa['nis']) ?></strong></div>
    </div>
  </div>

  <!-- Pending notice -->
  <?php if ($pending > 0): ?>
  <div class="pending-notice">
    <div class="pn-ico">⏳</div>
    <div>
      <div class="pn-title"><?= $pending ?> Izin Sedang Menunggu Persetujuan</div>
      <div class="pn-desc">
        Pengajuan izinmu sedang diproses guru piket.
        Halaman ini auto-refresh tiap 60 detik untuk memperbarui status terbaru.
      </div>
    </div>
  </div>
  <?php endif; ?>

  <!-- Stats -->
  <?php
  $pPnd = $total > 0 ? round(($pending   / $total) * 100) : 0;
  $pDst = $total > 0 ? round(($disetujui / $total) * 100) : 0;
  $pDtl = $total > 0 ? round(($ditolak   / $total) * 100) : 0;
  ?>
  <div class="stats-grid">
    <div class="sc">
      <div class="sc-ico ico-blue">📋</div>
      <div class="sc-num blue"><?= $total ?></div>
      <div class="sc-lbl">Total Izin</div>
      <div class="sc-bar"><div class="sc-bar-fill sbf-blue" style="width:100%"></div></div>
    </div>
    <div class="sc">
      <div class="sc-ico ico-amber">⏳</div>
      <div class="sc-num amber"><?= $pending ?></div>
      <div class="sc-lbl">Menunggu</div>
      <div class="sc-bar"><div class="sc-bar-fill sbf-amber" style="width:<?= $pPnd ?>%"></div></div>
    </div>
    <div class="sc">
      <div class="sc-ico ico-green">✅</div>
      <div class="sc-num green"><?= $disetujui ?></div>
      <div class="sc-lbl">Disetujui</div>
      <div class="sc-bar"><div class="sc-bar-fill sbf-green" style="width:<?= $pDst ?>%"></div></div>
    </div>
    <div class="sc">
      <div class="sc-ico ico-red">❌</div>
      <div class="sc-num red"><?= $ditolak ?></div>
      <div class="sc-lbl">Ditolak</div>
      <div class="sc-bar"><div class="sc-bar-fill sbf-red" style="width:<?= $pDtl ?>%"></div></div>
    </div>
  </div>

  <!-- Two column layout -->
  <div class="two-col">

    <!-- LEFT: Riwayat izin -->
    <div>
      <div class="panel">
        <div class="ph">
          <div>
            <div class="ph-title">Riwayat Izin Terbaru</div>
            <div class="ph-sub">10 pengajuan terakhir</div>
          </div>
          <a href="<?= BASE_URL ?>/siswa/riwayat.php" class="ph-link">Lihat semua →</a>
        </div>

        <?php if (empty($izinList)): ?>
        <div class="empty-state">
          <div class="es-ico">📭</div>
          <div class="es-title">Belum Ada Izin</div>
          <div class="es-desc">Kamu belum pernah mengajukan izin.<br>Mulai dari sini!</div>
          <a href="<?= BASE_URL ?>/siswa/ajukan_izin.php" class="btn-ghost">📝 Ajukan Izin Pertama</a>
        </div>
        <?php else: ?>
        <?php foreach ($izinList as $iz):
          [$jIco, $jLbl] = $jenisLabel[$iz['jenis_izin']] ?? ['📌', ucfirst($iz['jenis_izin'])];
          $sameDay = $iz['fmt_mulai'] === $iz['fmt_selesai'];
          $dateStr = $sameDay ? $iz['fmt_mulai'] : $iz['fmt_mulai'] . ' — ' . $iz['fmt_selesai'];
          $durStr  = $iz['durasi'] > 1 ? " ({$iz['durasi']} hari)" : '';
        ?>
        <div class="izin-item <?= $iz['status'] ?>">
          <div class="ii-ico <?= $iz['jenis_izin'] ?>"><?= $jIco ?></div>
          <div class="ii-body">
            <div class="ii-jenis"><?= $jLbl ?></div>
            <div class="ii-meta">📅 <?= $dateStr . $durStr ?></div>
          </div>
          <div class="ii-right">
            <?php if ($iz['status'] === 'pending'): ?>
            <span class="sbadge st-pending"><span class="sbadge-dot"></span>Menunggu</span>
            <?php elseif ($iz['status'] === 'disetujui'): ?>
            <span class="sbadge st-disetujui"><span class="sbadge-dot"></span>Disetujui</span>
            <?php else: ?>
            <span class="sbadge st-ditolak"><span class="sbadge-dot"></span>Ditolak</span>
            <?php endif; ?>
            <?php if ($iz['nama_guru']): ?>
            <span class="ii-guru">oleh <?= sanitize($iz['nama_guru']) ?></span>
            <?php endif; ?>
            <?php if ($iz['catatan_guru']): ?>
            <span class="ii-catatan" title="<?= sanitize($iz['catatan_guru']) ?>">
              "<?= sanitize(mb_substr($iz['catatan_guru'], 0, 30)) . (mb_strlen($iz['catatan_guru']) > 30 ? '…' : '') ?>"
            </span>
            <?php endif; ?>
          </div>
        </div>
        <?php endforeach; ?>
        <?php if ($total > 10): ?>
        <div style="padding:14px 24px;border-top:1px solid var(--border);text-align:center">
          <a href="<?= BASE_URL ?>/siswa/riwayat.php" class="ph-link">Lihat semua <?= $total ?> izin →</a>
        </div>
        <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>

    <!-- RIGHT: Actions + Info -->
    <div>

      <!-- Quick action -->
      <div class="quick-card">
        <div class="qc-title">Ajukan izin baru</div>
        <div class="qc-desc">Butuh izin hari ini? Isi form dan guru akan memproses secepatnya.</div>
        <a href="<?= BASE_URL ?>/siswa/ajukan_izin.php" class="btn-primary">📝 Ajukan Izin Baru</a>
      </div>

      <!-- Status legend -->
      <div class="panel">
        <div class="ph"><div class="ph-title">Panduan Status</div></div>
        <div style="padding:8px 20px">
          <div class="legend-item">
            <span class="sbadge st-pending"><span class="sbadge-dot"></span>Menunggu</span>
            <span class="legend-desc">Izin diterima, belum diproses guru</span>
          </div>
          <div class="legend-item">
            <span class="sbadge st-disetujui"><span class="sbadge-dot"></span>Disetujui</span>
            <span class="legend-desc">Guru menyetujui pengajuanmu</span>
          </div>
          <div class="legend-item">
            <span class="sbadge st-ditolak"><span class="sbadge-dot"></span>Ditolak</span>
            <span class="legend-desc">Guru menolak — cek catatan guru</span>
          </div>
        </div>
      </div>

      <!-- Profile info -->
      <div class="panel">
        <div class="ph"><div class="ph-title">Profil Saya</div></div>
        <div style="padding:16px 20px">
          <div class="pc-header">
            <div class="pc-ava">👨‍🎓</div>
            <div>
              <div class="pc-name"><?= sanitize($siswa['nama_lengkap']) ?></div>
              <div class="pc-nis"><?= sanitize($siswa['nis']) ?></div>
            </div>
          </div>
          <div class="pc-row"><span class="pc-key">Kelas</span><span class="pc-val lime"><?= sanitize($siswa['nama_kelas']) ?></span></div>
          <div class="pc-row"><span class="pc-key">Username</span><span class="pc-val">@<?= sanitize($user['username']) ?></span></div>
          <?php if ($siswa['email']): ?>
          <div class="pc-row"><span class="pc-key">Email</span><span class="pc-val"><?= sanitize($siswa['email']) ?></span></div>
          <?php endif; ?>
          <div class="pc-row"><span class="pc-key">Total Izin</span><span class="pc-val"><?= $total ?>×</span></div>
        </div>
      </div>

      <!-- Recent activity timeline -->
      <?php if (!empty($izinList)): ?>
      <div class="panel">
        <div class="ph"><div class="ph-title">Aktivitas Terbaru</div></div>
        <div style="padding:18px 20px">
          <?php foreach (array_slice($izinList, 0, 4) as $iz):
            [$jIco] = $jenisLabel[$iz['jenis_izin']] ?? ['📌'];
            $tlCls  = $iz['status'] === 'disetujui' ? 'ok' : ($iz['status'] === 'ditolak' ? 'fail' : 'wait');
            $tlStatusLabel = ['pending'=>'Menunggu','disetujui'=>'Disetujui','ditolak'=>'Ditolak'][$iz['status']] ?? '';
            $tlColor = ['ok'=>'var(--green)','fail'=>'var(--red)','wait'=>'var(--amber)'][$tlCls];
          ?>
          <div class="tl-item">
            <div class="tl-dot tl-<?= $tlCls ?>"><?= $jIco ?></div>
            <div>
              <div class="tl-title">
                <?= $jenisLabel[$iz['jenis_izin']][1] ?? 'Izin' ?> —
                <span style="color:<?= $tlColor ?>"><?= $tlStatusLabel ?></span>
              </div>
              <div class="tl-time"><?= $iz['fmt_mulai'] ?></div>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>

    </div>
  </div><!-- /two-col -->

</div></div><!-- /content, main -->

<script>
/* Sidebar */
const sb=document.getElementById('sidebar'),ov=document.getElementById('sbOverlay');
document.getElementById('hamBtn').addEventListener('click',()=>{sb.classList.toggle('open');ov.classList.toggle('show')});
ov.addEventListener('click',()=>{sb.classList.remove('open');ov.classList.remove('show')});

/* Clock */
function tick(){const el=document.getElementById('clock');if(el)el.textContent=new Date().toLocaleTimeString('id-ID',{hour:'2-digit',minute:'2-digit'})}
tick();setInterval(tick,1000);

/* Animate bars */
document.querySelectorAll('.sc-bar-fill').forEach(el=>{
  const w=el.style.width;el.style.width='0';
  requestAnimationFrame(()=>setTimeout(()=>{el.style.width=w},120));
});

/* Auto-refresh setiap 60 detik untuk cek status terbaru */
<?php if ($pending > 0): ?>
setTimeout(()=>{ location.reload(); }, 60000);
<?php endif; ?>
</script>
</body>
</html>