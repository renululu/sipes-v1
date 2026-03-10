<?php
// siswa/riwayat.php
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

requireRole('siswa');
$user  = getCurrentUser();
$siswa = getSiswaByUserId($user['id']);

if (!$siswa) die('Data siswa tidak ditemukan. Hubungi admin.');

$db  = getDB();
$sid = $siswa['id'];

// ── Filters ──
$filter = $_GET['status'] ?? 'all';
$search = trim($_GET['q'] ?? '');
$allowed = ['all','pending','disetujui','ditolak'];
if (!in_array($filter, $allowed)) $filter = 'all';

// ── Count per status ──
$cRow = $db->query("
    SELECT
        COUNT(*) AS total,
        SUM(status='pending')   AS pending,
        SUM(status='disetujui') AS disetujui,
        SUM(status='ditolak')   AS ditolak
    FROM izin WHERE siswa_id = $sid
")->fetch_assoc();
$counts = [
    'all'       => (int)$cRow['total'],
    'pending'   => (int)$cRow['pending'],
    'disetujui' => (int)$cRow['disetujui'],
    'ditolak'   => (int)$cRow['ditolak'],
];

// ── Build query ──
$where  = ["i.siswa_id = ?"];
$params = [$sid];
$types  = 'i';

if ($filter !== 'all') {
    $where[]  = "i.status = ?";
    $params[] = $filter;
    $types   .= 's';
}

$sql = "
    SELECT i.*,
           u.nama_lengkap AS nama_guru,
           DATE_FORMAT(i.tanggal_mulai,  '%d %b %Y') AS fmt_mulai,
           DATE_FORMAT(i.tanggal_selesai,'%d %b %Y') AS fmt_selesai,
           DATE_FORMAT(i.created_at,     '%d %b %Y') AS fmt_created,
           DATE_FORMAT(i.diproses_pada,  '%d %b %Y, %H:%i') AS fmt_proses,
           DATEDIFF(i.tanggal_selesai, i.tanggal_mulai) + 1 AS durasi
    FROM izin i
    LEFT JOIN users u ON i.diproses_oleh = u.id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY i.created_at DESC
";
$stmt = $db->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$izins = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$jenisMap = [
    'sakit'              => ['🤒','Sakit',             'jb-sakit'],
    'keperluan_keluarga' => ['👨‍👩‍👧','Keperluan Keluarga','jb-keluarga'],
    'kegiatan_sekolah'   => ['🏫','Kegiatan Sekolah',  'jb-sekolah'],
    'lainnya'            => ['📌','Lainnya',            'jb-lainnya'],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Riwayat Izin — SIPES</title>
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
  --radius:12px;--radius-lg:18px;--radius-sm:8px;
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
.nav-bdg{margin-left:auto;background:var(--amber);color:#0c0f1a;font-size:.62rem;font-weight:800;padding:2px 7px;border-radius:100px}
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
.breadcrumb{display:flex;align-items:center;gap:5px;font-size:.7rem;color:var(--text3)}
.breadcrumb a{color:var(--text3);text-decoration:none;transition:color var(--tr)}.breadcrumb a:hover{color:var(--lime)}
.tb-right{display:flex;align-items:center;gap:10px}
.btn-new{display:inline-flex;align-items:center;gap:7px;padding:9px 16px;background:var(--lime);color:#0c0f1a;border:none;border-radius:var(--radius);font-size:.8rem;font-weight:700;font-family:'Outfit',sans-serif;cursor:pointer;text-decoration:none;transition:all var(--tr)}
.btn-new:hover{background:var(--lime2)}
.tb-icon{width:36px;height:36px;border-radius:var(--radius-sm);background:var(--surface);border:1px solid var(--border);display:grid;place-items:center;cursor:pointer;font-size:.9rem;transition:all var(--tr);text-decoration:none;color:var(--text2)}
.tb-icon:hover{border-color:var(--border2);color:var(--text)}

/* MAIN */
.main{margin-left:var(--sidebar-w);padding-top:var(--topbar-h);flex:1;min-height:100vh}
.content{padding:32px;max-width:1100px}

/* PAGE HEADER */
.page-hdr{display:flex;align-items:flex-end;justify-content:space-between;margin-bottom:28px;gap:16px;flex-wrap:wrap}
.eyebrow{font-size:.68rem;font-weight:700;letter-spacing:.14em;text-transform:uppercase;color:var(--lime);display:flex;align-items:center;gap:6px;margin-bottom:6px}
.eyebrow::before{content:'';display:block;width:14px;height:2px;background:var(--lime);border-radius:1px}
.pg-title{font-family:'Fraunces',serif;font-size:1.8rem;font-weight:900;letter-spacing:-.04em;line-height:1;color:var(--text)}
.pg-title em{font-style:italic;color:var(--lime)}
.pg-sub{font-size:.84rem;color:var(--text2);margin-top:6px;font-weight:300}

/* SUMMARY CHIPS */
.sum-row{display:flex;gap:10px;margin-bottom:22px;flex-wrap:wrap}
.sum-chip{display:inline-flex;align-items:center;gap:8px;padding:9px 16px;border-radius:100px;border:1px solid var(--border2);background:var(--surface);font-size:.8rem;font-weight:500;color:var(--text2)}
.sum-chip .sc-n{font-family:'Fraunces',serif;font-size:1.05rem;font-weight:900}
.sum-chip.lime{border-color:rgba(184,245,66,.2);background:var(--lime-dim)}.sum-chip.lime .sc-n{color:var(--lime)}
.sum-chip.amber{border-color:rgba(245,158,11,.2);background:rgba(245,158,11,.06)}.sum-chip.amber .sc-n{color:var(--amber)}
.sum-chip.green{border-color:rgba(34,197,94,.2);background:rgba(34,197,94,.06)}.sum-chip.green .sc-n{color:var(--green)}
.sum-chip.red{border-color:rgba(255,92,92,.2);background:rgba(255,92,92,.06)}.sum-chip.red .sc-n{color:var(--red)}

/* STATUS TABS */
.status-tabs{display:flex;gap:8px;margin-bottom:18px;flex-wrap:wrap}
.stab{display:inline-flex;align-items:center;gap:7px;padding:9px 18px;border-radius:100px;border:1.5px solid var(--border2);background:var(--surface);color:var(--text2);text-decoration:none;font-size:.82rem;font-weight:500;transition:all var(--tr)}
.stab:hover{border-color:var(--text3);color:var(--text)}
.stab.on{font-weight:600}
.stab-n{padding:2px 8px;border-radius:100px;font-size:.68rem;font-weight:700}
.stab.on .stab-n{background:currentColor}
/* Per-status colors */
.stab-all.on{border-color:var(--lime);color:var(--lime);background:var(--lime-dim)}
.stab-all.on .stab-n{background:var(--lime);color:#0c0f1a}
.stab-pending.on{border-color:rgba(245,158,11,.4);color:var(--amber);background:rgba(245,158,11,.07)}
.stab-pending.on .stab-n{background:var(--amber);color:#0c0f1a}
.stab-ok.on{border-color:rgba(34,197,94,.35);color:var(--green);background:rgba(34,197,94,.07)}
.stab-ok.on .stab-n{background:var(--green);color:#0c0f1a}
.stab-x.on{border-color:rgba(255,92,92,.35);color:var(--red);background:rgba(255,92,92,.07)}
.stab-x.on .stab-n{background:var(--red);color:#fff}
:not(.on) .stab-n{background:var(--surface3);color:var(--text3)}

/* IZIN CARDS (card-style list) */
.izin-list{display:flex;flex-direction:column;gap:12px}

.izin-card{
  background:var(--surface);border:1px solid var(--border);
  border-radius:var(--radius-lg);overflow:hidden;
  transition:all var(--tr);position:relative;
}
.izin-card:hover{border-color:var(--border2);transform:translateY(-1px);box-shadow:0 6px 20px rgba(0,0,0,.25)}

/* Status strip on left */
.izin-card.ic-pending   {border-left:3px solid var(--amber)}
.izin-card.ic-disetujui {border-left:3px solid var(--green)}
.izin-card.ic-ditolak   {border-left:3px solid var(--red)}
@keyframes pulse{0%,100%{opacity:1}50%{opacity:.5}}
.izin-card.ic-pending::before{content:'';position:absolute;left:0;top:0;bottom:0;width:3px;background:var(--amber);animation:pulse 2.5s ease infinite}

.ic-body{padding:18px 22px;display:flex;align-items:flex-start;gap:16px;flex-wrap:wrap}
.ic-main{flex:1;min-width:0}
.ic-row1{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:6px}
.ic-row2{display:flex;align-items:center;gap:12px;flex-wrap:wrap}
.ic-date{font-size:.82rem;color:var(--text2);display:flex;align-items:center;gap:5px}
.ic-dur{font-size:.72rem;color:var(--text3);background:var(--surface2);border:1px solid var(--border);border-radius:5px;padding:2px 8px}
.ic-alasan{font-size:.82rem;color:var(--text2);font-weight:300;font-style:italic;margin-top:8px;padding:10px 14px;background:var(--bg2);border-radius:var(--radius-sm);border-left:2px solid var(--border2);line-height:1.55}
.ic-right{display:flex;flex-direction:column;align-items:flex-end;gap:8px;flex-shrink:0}
.ic-diproses{font-size:.72rem;color:var(--text3);text-align:right}

/* Catatan guru block */
.catatan-block{
  margin:0 22px 16px;padding:12px 16px;border-radius:var(--radius-sm);
  font-size:.8rem;line-height:1.6;
}
.cb-amber{background:rgba(245,158,11,.07);border:1px solid rgba(245,158,11,.18);border-left:3px solid var(--amber);color:#fcd34d}
.cb-green{background:rgba(34,197,94,.07);border:1px solid rgba(34,197,94,.18);border-left:3px solid var(--green);color:#86efac}
.cb-red  {background:rgba(255,92,92,.07);border:1px solid rgba(255,92,92,.18);border-left:3px solid var(--red);color:#fca5a5}
.cb-label{font-size:.65rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;opacity:.7;display:block;margin-bottom:4px}

/* Bukti link */
.bukti-link{display:inline-flex;align-items:center;gap:5px;padding:5px 12px;border-radius:var(--radius-sm);background:var(--surface2);border:1px solid var(--border2);color:var(--text2);text-decoration:none;font-size:.76rem;font-weight:600;transition:all var(--tr)}
.bukti-link:hover{border-color:var(--lime);color:var(--lime);background:var(--lime-dim)}

/* Jenis badge */
.jenis-badge{display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:100px;font-size:.74rem;font-weight:600}
.jb-sakit   {background:rgba(255,92,92,.1);color:#ff9a9a}
.jb-keluarga{background:rgba(79,124,255,.1);color:#7b9fff}
.jb-sekolah {background:rgba(184,245,66,.1);color:var(--lime)}
.jb-lainnya {background:rgba(255,255,255,.05);color:var(--text3)}

/* Status badge */
.status-badge{display:inline-flex;align-items:center;gap:5px;padding:5px 13px;border-radius:100px;font-size:.75rem;font-weight:700;letter-spacing:.03em}
.sb-dot{width:5px;height:5px;border-radius:50%;background:currentColor;flex-shrink:0}
.sb-pending  {background:rgba(245,158,11,.1);color:var(--amber);border:1px solid rgba(245,158,11,.2)}
.sb-disetujui{background:rgba(34,197,94,.1);color:var(--green);border:1px solid rgba(34,197,94,.2)}
.sb-ditolak  {background:rgba(255,92,92,.1);color:var(--red);border:1px solid rgba(255,92,92,.2)}
.sb-pending .sb-dot{animation:pulse 2s ease infinite}

/* Empty state */
.empty-state{text-align:center;padding:72px 24px;background:var(--surface);border:1px solid var(--border);border-radius:var(--radius-lg)}
.es-ico{font-size:3.5rem;opacity:.3;margin-bottom:16px}
.es-title{font-family:'Fraunces',serif;font-size:1.2rem;font-weight:700;color:var(--text2);margin-bottom:8px}
.es-sub{font-size:.84rem;color:var(--text3);font-weight:300}
.btn-go{display:inline-flex;align-items:center;gap:7px;margin-top:20px;padding:11px 22px;background:var(--lime);color:#0c0f1a;border:none;border-radius:var(--radius);font-size:.84rem;font-weight:700;font-family:'Outfit',sans-serif;text-decoration:none;transition:all var(--tr)}
.btn-go:hover{background:var(--lime2);transform:translateY(-1px)}

/* Responsive */
@media(max-width:900px){
  .sidebar{transform:translateX(-100%)}.sidebar.open{transform:translateX(0);box-shadow:0 0 60px rgba(0,0,0,.6)}
  .topbar{left:0}.main{margin-left:0}.ham{display:flex}.content{padding:20px 16px}
  .page-hdr{flex-direction:column;align-items:flex-start}
}
@media(max-width:560px){
  .ic-body{gap:12px}.ic-right{align-items:flex-start}
  .sum-row{gap:7px}
}
</style>
</head>
<body>

<aside class="sidebar" id="sidebar">
  <a href="<?= BASE_URL ?>/siswa/dashboard.php" class="sb-brand">SIPES <span class="bdg">SISWA</span></a>
  <nav class="sb-nav">
    <div class="nav-lbl">Menu</div>
    <a href="<?= BASE_URL ?>/siswa/dashboard.php"   class="nav-a"><span class="nav-ico">📊</span> Dashboard</a>
    <a href="<?= BASE_URL ?>/siswa/ajukan_izin.php" class="nav-a"><span class="nav-ico">📝</span> Ajukan Izin</a>
    <a href="<?= BASE_URL ?>/siswa/riwayat.php"     class="nav-a on"><span class="nav-ico">📋</span> Riwayat Izin
      <?php if ($counts['pending'] > 0): ?><span class="nav-bdg"><?= $counts['pending'] ?></span><?php endif; ?>
    </a>
    <div class="nav-lbl">Akun</div>
    <a href="<?= BASE_URL ?>/auth/logout.php" class="nav-a"><span class="nav-ico">🚪</span> Keluar</a>
  </nav>
  <div class="sb-foot">
    <div class="usr-card">
      <div class="usr-ava">🎓</div>
      <div style="min-width:0">
        <div class="usr-name"><?= sanitize($user['nama'] ?? 'Siswa') ?></div>
        <div class="usr-role">Kelas <?= sanitize($siswa['nama_kelas']) ?></div>
        <div class="usr-kelas">NIS <?= sanitize($siswa['nis']) ?></div>
      </div>
    </div>
  </div>
</aside>
<div class="sb-overlay" id="sbOverlay"></div>

<div class="topbar">
  <div class="tb-left">
    <button class="ham" id="hamBtn"><span></span><span></span><span></span></button>
    <div>
      <div class="tb-title">Riwayat Izin</div>
      <div class="breadcrumb">
        <a href="<?= BASE_URL ?>/siswa/dashboard.php">Dashboard</a> ›
        <span>Riwayat</span>
      </div>
    </div>
  </div>
  <div class="tb-right">
    <a href="<?= BASE_URL ?>/siswa/ajukan_izin.php" class="btn-new">+ Ajukan Baru</a>
  </div>
</div>

<div class="main"><div class="content">

  <!-- Page header -->
  <div class="page-hdr">
    <div>
      <div class="eyebrow">Histori Izin</div>
      <div class="pg-title">Riwayat <em>Pengajuan</em></div>
      <div class="pg-sub">Semua izin yang pernah kamu ajukan, lengkap dengan status dan catatan guru</div>
    </div>
  </div>

  <!-- Summary chips -->
  <div class="sum-row">
    <div class="sum-chip lime">
      <span class="sc-n"><?= $counts['all'] ?></span>
      <span>Total Pengajuan</span>
    </div>
    <div class="sum-chip amber">
      ⏳ <span class="sc-n"><?= $counts['pending'] ?></span>
      <span>Menunggu</span>
    </div>
    <div class="sum-chip green">
      ✅ <span class="sc-n"><?= $counts['disetujui'] ?></span>
      <span>Disetujui</span>
    </div>
    <div class="sum-chip red">
      ❌ <span class="sc-n"><?= $counts['ditolak'] ?></span>
      <span>Ditolak</span>
    </div>
    <?php if ($counts['all'] > 0): ?>
    <div class="sum-chip" style="margin-left:auto;border-color:rgba(34,197,94,.2);background:rgba(34,197,94,.05)">
      <span style="color:var(--text3);font-size:.75rem">Approval rate</span>
      <span class="sc-n" style="color:var(--green)"><?= round(($counts['disetujui']/$counts['all'])*100) ?>%</span>
    </div>
    <?php endif; ?>
  </div>

  <!-- Status filter tabs -->
  <div class="status-tabs">
    <?php
    $tabs = [
      ['all',       'stab-all',     '📋','Semua',      $counts['all']],
      ['pending',   'stab-pending', '⏳','Menunggu',    $counts['pending']],
      ['disetujui', 'stab-ok',      '✅','Disetujui',   $counts['disetujui']],
      ['ditolak',   'stab-x',       '❌','Ditolak',     $counts['ditolak']],
    ];
    foreach ($tabs as [$val,$cls,$ico,$lbl,$cnt]):
    ?>
    <a href="?status=<?= $val ?>" class="stab <?= $cls ?> <?= $filter===$val?'on':'' ?>">
      <?= $ico ?> <?= $lbl ?>
      <span class="stab-n"><?= $cnt ?></span>
    </a>
    <?php endforeach; ?>
  </div>

  <!-- Izin list -->
  <?php if (empty($izins)): ?>
  <div class="empty-state">
    <div class="es-ico">
      <?php
      if ($filter==='pending')   echo '⏳';
      elseif ($filter==='disetujui') echo '✅';
      elseif ($filter==='ditolak')   echo '❌';
      else echo '📭';
      ?>
    </div>
    <div class="es-title">
      <?php if ($filter !== 'all'): ?>
        Tidak ada izin <?= $filter === 'pending' ? 'yang sedang menunggu' : "berstatus <em>$filter</em>" ?>
      <?php else: ?>
        Belum ada pengajuan izin
      <?php endif; ?>
    </div>
    <div class="es-sub">
      <?php if ($filter !== 'all'): ?>
        Coba lihat tab lain atau ajukan izin baru.
      <?php else: ?>
        Kamu belum pernah mengajukan izin. Mulai sekarang yuk!
      <?php endif; ?>
    </div>
    <a href="<?= BASE_URL ?>/siswa/ajukan_izin.php" class="btn-go">📝 Ajukan Izin Baru</a>
  </div>

  <?php else: ?>
  <div class="izin-list" id="izinList">

    <?php foreach ($izins as $iz):
      [$jIco, $jLbl, $jCls] = $jenisMap[$iz['jenis_izin']] ?? ['📌','Lainnya','jb-lainnya'];
      $sameDay = $iz['fmt_mulai'] === $iz['fmt_selesai'];
      $periode = $sameDay ? $iz['fmt_mulai'] : $iz['fmt_mulai'] . ' – ' . $iz['fmt_selesai'];

      $sCls   = 'sb-' . $iz['status'];
      $sLbl   = ['pending'=>'Menunggu', 'disetujui'=>'Disetujui', 'ditolak'=>'Ditolak'][$iz['status']] ?? $iz['status'];
      $icCls  = 'ic-' . $iz['status'];

      $ctnCls = $iz['status']==='disetujui' ? 'cb-green' : ($iz['status']==='ditolak' ? 'cb-red' : 'cb-amber');
      $isImg  = in_array(strtolower(pathinfo($iz['bukti_file']??'', PATHINFO_EXTENSION)), ['jpg','jpeg','png']);
    ?>
    <div class="izin-card <?= $icCls ?>">
      <div class="ic-body">
        <div class="ic-main">
          <!-- Row 1: jenis + status -->
          <div class="ic-row1">
            <span class="jenis-badge <?= $jCls ?>"><?= $jIco ?> <?= $jLbl ?></span>
            <span class="status-badge <?= $sCls ?>">
              <span class="sb-dot"></span><?= $sLbl ?>
            </span>
            <?php if ($iz['durasi'] > 1): ?>
            <span class="ic-dur"><?= $iz['durasi'] ?> hari</span>
            <?php endif; ?>
          </div>

          <!-- Row 2: tanggal + diajukan -->
          <div class="ic-row2">
            <div class="ic-date">📅 <?= $periode ?></div>
            <div style="font-size:.72rem;color:var(--text3)">Diajukan <?= $iz['fmt_created'] ?></div>
          </div>

          <!-- Alasan (truncated) -->
          <div class="ic-alasan">
            "<?= sanitize(mb_substr($iz['alasan'], 0, 120)) . (mb_strlen($iz['alasan']) > 120 ? '…' : '') ?>"
          </div>
        </div>

        <!-- Right: bukti + processed info -->
        <div class="ic-right">
          <?php if ($iz['bukti_file']): ?>
          <a href="<?= BASE_URL ?>/uploads/<?= $iz['bukti_file'] ?>" target="_blank" class="bukti-link">
            <?= $isImg ? '🖼️' : '📄' ?> Bukti
          </a>
          <?php endif; ?>

          <?php if ($iz['diproses_pada']): ?>
          <div class="ic-diproses">
            Diproses<?php if ($iz['nama_guru']): ?><br>oleh <?= sanitize($iz['nama_guru']) ?><?php endif; ?><br>
            <span style="color:var(--text2);font-size:.75rem"><?= $iz['fmt_proses'] ?></span>
          </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- Catatan guru (jika ada) -->
      <?php if ($iz['catatan_guru']): ?>
      <div class="catatan-block <?= $ctnCls ?>">
        <span class="cb-label">💬 Catatan Guru</span>
        <?= nl2br(sanitize($iz['catatan_guru'])) ?>
      </div>
      <?php endif; ?>

    </div>
    <?php endforeach; ?>

  </div>

  <!-- Footer count -->
  <div style="text-align:center;padding:16px 0;font-size:.78rem;color:var(--text3)">
    Menampilkan <?= count($izins) ?> pengajuan
    <?php if ($filter!=='all'): ?>
    · <a href="?status=all" style="color:var(--lime);text-decoration:none">Lihat semua →</a>
    <?php endif; ?>
  </div>
  <?php endif; ?>

</div></div>

<script>
/* Sidebar */
const sb=document.getElementById('sidebar'),ov=document.getElementById('sbOverlay');
document.getElementById('hamBtn').addEventListener('click',()=>{sb.classList.toggle('open');ov.classList.toggle('show')});
ov.addEventListener('click',()=>{sb.classList.remove('open');ov.classList.remove('show')});
</script>
</body>
</html>