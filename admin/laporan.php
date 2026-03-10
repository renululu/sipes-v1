<?php
// admin/laporan.php
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

requireRole('admin');
$db = getDB();

$f_bulan = str_pad((int)($_GET['bulan'] ?? date('m')), 2, '0', STR_PAD_LEFT);
$f_tahun = (int)($_GET['tahun'] ?? date('Y'));
$bulan_int = (int)$f_bulan;

$bulan_nama = ['01'=>'Januari','02'=>'Februari','03'=>'Maret','04'=>'April','05'=>'Mei','06'=>'Juni','07'=>'Juli','08'=>'Agustus','09'=>'September','10'=>'Oktober','11'=>'November','12'=>'Desember'];
$periode = $bulan_nama[$f_bulan].' '.$f_tahun;

$ringkasan = $db->query("SELECT COUNT(*) as total, SUM(status='pending') as pending, SUM(status='disetujui') as disetujui, SUM(status='ditolak') as ditolak FROM izin WHERE MONTH(created_at)=$bulan_int AND YEAR(created_at)=$f_tahun")->fetch_assoc();
$persen = $ringkasan['total'] > 0 ? round(($ringkasan['disetujui']/$ringkasan['total'])*100) : 0;

$per_jenis = $db->query("SELECT jenis_izin, COUNT(*) as total, SUM(status='disetujui') as disetujui, SUM(status='ditolak') as ditolak, SUM(status='pending') as pending FROM izin WHERE MONTH(created_at)=$bulan_int AND YEAR(created_at)=$f_tahun GROUP BY jenis_izin ORDER BY total DESC")->fetch_all(MYSQLI_ASSOC);

$per_kelas = $db->query("SELECT k.nama_kelas, COUNT(i.id) as total, SUM(i.status='disetujui') as disetujui, SUM(i.status='ditolak') as ditolak FROM izin i JOIN siswa s ON i.siswa_id=s.id JOIN kelas k ON s.kelas_id=k.id WHERE MONTH(i.created_at)=$bulan_int AND YEAR(i.created_at)=$f_tahun GROUP BY k.id ORDER BY total DESC LIMIT 8")->fetch_all(MYSQLI_ASSOC);

$monitoring = $db->query("SELECT u.nama_lengkap, k.nama_kelas, COUNT(*) as total, SUM(i.status='disetujui') as disetujui FROM izin i JOIN siswa s ON i.siswa_id=s.id JOIN users u ON s.user_id=u.id JOIN kelas k ON s.kelas_id=k.id WHERE MONTH(i.created_at)=$bulan_int AND YEAR(i.created_at)=$f_tahun GROUP BY s.id ORDER BY total DESC LIMIT 10")->fetch_all(MYSQLI_ASSOC);

$harian = $db->query("SELECT DAY(created_at) as hari, COUNT(*) as c FROM izin WHERE MONTH(created_at)=$bulan_int AND YEAR(created_at)=$f_tahun GROUP BY DAY(created_at) ORDER BY hari")->fetch_all(MYSQLI_ASSOC);
$harianMap = array_column($harian,'c','hari');
$maxHarian = max(array_values($harianMap)?:[1]);
$daysInMonth = cal_days_in_month(CAL_GREGORIAN, $bulan_int, $f_tahun);

$total_pending = $db->query("SELECT COUNT(*) as c FROM izin WHERE status='pending'")->fetch_assoc()['c'];
?>
<!DOCTYPE html><html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Laporan — SIPES Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,700;0,9..144,900;1,9..144,700&family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{--bg:#0c0f1a;--bg2:#131728;--surface:#1a1f35;--surface2:#222841;--surface3:#2a3050;--border:rgba(255,255,255,.07);--border2:rgba(255,255,255,.12);--text:#f0f2ff;--text2:#9aa0c4;--text3:#5d6491;--lime:#b8f542;--lime2:#96d425;--lime-dim:rgba(184,245,66,.1);--blue:#4f7cff;--amber:#f59e0b;--red:#ff5c5c;--green:#22c55e;--sidebar-w:240px;--topbar-h:64px;--radius-sm:8px;--radius:12px;--radius-lg:18px;--shadow:0 4px 24px rgba(0,0,0,.35);--tr:.22s cubic-bezier(.4,0,.2,1)}
html{scroll-behavior:smooth}body{font-family:'Outfit',sans-serif;background:var(--bg);color:var(--text);min-height:100vh;display:flex;overflow-x:hidden}
::-webkit-scrollbar{width:5px}::-webkit-scrollbar-track{background:transparent}::-webkit-scrollbar-thumb{background:var(--surface3);border-radius:4px}
.sidebar{width:var(--sidebar-w);flex-shrink:0;background:var(--surface);border-right:1px solid var(--border);display:flex;flex-direction:column;position:fixed;top:0;left:0;bottom:0;z-index:100;transition:transform var(--tr)}
.sb-brand{height:var(--topbar-h);display:flex;align-items:center;gap:10px;padding:0 20px;border-bottom:1px solid var(--border);font-family:'Fraunces',serif;font-size:1.1rem;font-weight:900;letter-spacing:-.03em;color:var(--text);flex-shrink:0;text-decoration:none}
.sb-brand .bdg{background:var(--lime);color:#0c0f1a;padding:2px 7px;border-radius:5px;font-family:'Outfit',sans-serif;font-size:.6rem;font-weight:700;letter-spacing:.08em}
.sb-nav{flex:1;padding:16px 10px;overflow-y:auto}
.nav-lbl{font-size:.6rem;font-weight:700;letter-spacing:.12em;text-transform:uppercase;color:var(--text3);padding:8px 10px 5px;margin-top:6px}
.nav-a{display:flex;align-items:center;gap:10px;padding:9px 12px;border-radius:var(--radius-sm);color:var(--text2);text-decoration:none;font-size:.875rem;transition:all var(--tr);position:relative;margin-bottom:2px}
.nav-a:hover{background:var(--surface2);color:var(--text)}.nav-a.on{background:var(--lime-dim);color:var(--lime);font-weight:600}
.nav-a.on::before{content:'';position:absolute;left:0;top:20%;bottom:20%;width:3px;background:var(--lime);border-radius:0 2px 2px 0}
.nav-ico{font-size:.95rem;width:20px;text-align:center;flex-shrink:0}
.nav-bdg{margin-left:auto;background:var(--red);color:#fff;font-size:.62rem;font-weight:700;padding:2px 7px;border-radius:100px}
.sb-foot{padding:12px 10px;border-top:1px solid var(--border);flex-shrink:0}
.usr-card{display:flex;align-items:center;gap:10px;padding:9px 12px;border-radius:var(--radius-sm);background:var(--surface2);border:1px solid var(--border)}
.usr-ava{width:32px;height:32px;border-radius:50%;background:rgba(255,170,0,.12);border:1.5px solid rgba(255,170,0,.25);display:grid;place-items:center;font-size:.9rem;flex-shrink:0}
.usr-name{font-size:.8rem;font-weight:600;color:var(--text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.usr-role{font-size:.66rem;color:var(--text3)}
.sb-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.65);z-index:99;backdrop-filter:blur(4px)}.sb-overlay.show{display:block}
.topbar{position:fixed;top:0;right:0;left:var(--sidebar-w);height:var(--topbar-h);background:rgba(12,15,26,.85);backdrop-filter:blur(18px);border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;padding:0 32px;z-index:90;transition:left var(--tr)}
.tb-left{display:flex;align-items:center;gap:14px}.ham{display:none;flex-direction:column;gap:5px;background:none;border:none;cursor:pointer;padding:4px}
.ham span{display:block;width:20px;height:2px;background:var(--text2);border-radius:1px}
.tb-title{font-family:'Fraunces',serif;font-size:1.1rem;font-weight:700;letter-spacing:-.03em;color:var(--text)}.tb-sub{font-size:.7rem;color:var(--text3)}
.breadcrumb{display:flex;align-items:center;gap:5px;font-size:.7rem;color:var(--text3)}.breadcrumb a{color:var(--text3);text-decoration:none}.breadcrumb a:hover{color:var(--lime)}
.btn-print{display:inline-flex;align-items:center;gap:6px;padding:8px 18px;border-radius:var(--radius);background:var(--lime);border:none;color:#0c0f1a;font-size:.82rem;font-weight:700;font-family:'Outfit',sans-serif;cursor:pointer;transition:all var(--tr)}
.btn-print:hover{background:var(--lime2)}
.main{margin-left:var(--sidebar-w);padding-top:var(--topbar-h);flex:1;min-height:100vh}.content{padding:32px;max-width:1280px}
.eyebrow{font-size:.68rem;font-weight:700;letter-spacing:.14em;text-transform:uppercase;color:var(--lime);display:flex;align-items:center;gap:6px;margin-bottom:6px}
.eyebrow::before{content:'';display:block;width:14px;height:2px;background:var(--lime);border-radius:1px}
.pg-title{font-family:'Fraunces',serif;font-size:1.9rem;font-weight:900;letter-spacing:-.04em;line-height:1;color:var(--text)}.pg-title em{font-style:italic;color:var(--lime)}
.pg-hdr{display:flex;align-items:flex-end;justify-content:space-between;margin-bottom:24px;gap:16px;flex-wrap:wrap}
/* Filter */
.filter-bar{display:flex;align-items:flex-end;gap:12px;flex-wrap:wrap;margin-bottom:24px;background:var(--surface);border:1px solid var(--border);border-radius:var(--radius-lg);padding:20px 24px}
.fg{display:flex;flex-direction:column;gap:6px;min-width:120px}.flbl{font-size:.67rem;font-weight:700;color:var(--text2);letter-spacing:.08em;text-transform:uppercase}
.finput{padding:9px 14px;background:var(--bg2);border:1.5px solid var(--border2);border-radius:var(--radius-sm);color:var(--text);font-size:.875rem;font-family:'Outfit',sans-serif;outline:none;transition:all var(--tr)}
.finput:focus{border-color:var(--lime)}.finput::placeholder{color:var(--text3)}
select.finput{cursor:pointer;appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' stroke='%235d6491' stroke-width='1.5' fill='none' stroke-linecap='round'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 12px center;padding-right:34px}
select.finput option{background:var(--surface2)}
.btn-filter{padding:9px 20px;background:var(--lime);color:#0c0f1a;border:none;border-radius:var(--radius);font-size:.875rem;font-weight:700;font-family:'Outfit',sans-serif;cursor:pointer;transition:all var(--tr);align-self:flex-end}
.btn-filter:hover{background:var(--lime2)}
.periode-badge{display:inline-flex;align-items:center;gap:8px;background:var(--surface2);border:1px solid var(--border2);border-radius:100px;padding:8px 16px;font-size:.8rem;color:var(--text2);align-self:flex-end;white-space:nowrap}
.periode-badge strong{color:var(--lime)}
/* Stat cards */
.grid4{display:grid;grid-template-columns:repeat(4,1fr);gap:16px;margin-bottom:24px}
.sc{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius-lg);padding:20px 22px;transition:all var(--tr)}
.sc:hover{transform:translateY(-3px);box-shadow:var(--shadow)}
.sc-ico{width:40px;height:40px;border-radius:10px;display:grid;place-items:center;font-size:1.1rem;margin-bottom:14px}
.sci-purple{background:rgba(167,139,250,.12)}.sci-green{background:rgba(34,197,94,.12)}.sci-red{background:rgba(255,92,92,.12)}.sci-lime{background:rgba(184,245,66,.1)}
.sc-num{font-family:'Fraunces',serif;font-size:2.2rem;font-weight:900;letter-spacing:-.05em;color:var(--text);line-height:1;margin-bottom:3px}
.sc-num.lime{color:var(--lime)}.sc-num.green{color:var(--green)}.sc-num.red{color:var(--red)}
.sc-lbl{font-size:.75rem;color:var(--text3)}
/* Grid */
.grid2{display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:20px}
/* Panel */
.panel{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius-lg);overflow:hidden;margin-bottom:20px}
.panel-head{display:flex;align-items:center;justify-content:space-between;padding:18px 24px;border-bottom:1px solid var(--border)}
.panel-title{font-family:'Fraunces',serif;font-size:.95rem;font-weight:700;color:var(--text)}
.panel-sub{font-size:.72rem;color:var(--text3);margin-top:1px}
/* Table */
table.adm{width:100%;border-collapse:collapse;font-size:.84rem}
table.adm thead tr{background:var(--surface2)}
table.adm th{padding:10px 18px;text-align:left;font-size:.63rem;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:var(--text3)}
table.adm th:first-child{padding-left:24px}table.adm th:last-child{padding-right:24px;text-align:right}
table.adm tbody tr{border-bottom:1px solid var(--border);transition:background var(--tr)}
table.adm tbody tr:last-child{border-bottom:none}table.adm tbody tr:hover{background:rgba(255,255,255,.02)}
table.adm td{padding:12px 18px;color:var(--text2);vertical-align:middle}
table.adm td:first-child{padding-left:24px}table.adm td:last-child{padding-right:24px;text-align:right}
.td-name{font-weight:600;color:var(--text);font-size:.87rem}
.kelas-chip{display:inline-flex;padding:2px 8px;border-radius:6px;background:var(--surface2);border:1px solid var(--border2);font-size:.72rem;font-weight:600;color:var(--text3)}
.num-ok{color:var(--green);font-weight:700}.num-red{color:var(--red);font-weight:700}.num-amb{color:var(--amber);font-weight:700}
.pct-chip{display:inline-flex;padding:2px 8px;border-radius:100px;font-size:.72rem;font-weight:700}
.pct-hi{background:rgba(34,197,94,.1);color:var(--green)}.pct-mid{background:rgba(245,158,11,.1);color:var(--amber)}.pct-lo{background:rgba(255,92,92,.1);color:var(--red)}
.risk-badge{display:inline-flex;align-items:center;gap:4px;padding:3px 9px;border-radius:100px;font-size:.72rem;font-weight:700}
.rb-alert{background:rgba(255,92,92,.1);color:var(--red)}.rb-watch{background:rgba(245,158,11,.1);color:var(--amber)}.rb-normal{background:rgba(34,197,94,.1);color:var(--green)}
/* Bar chart harian */
.daily-chart{padding:20px 24px}
.daily-bars{display:flex;align-items:flex-end;gap:5px;height:100px}
.dc{flex:1;display:flex;flex-direction:column;align-items:center;gap:4px}
.dc-bar-w{flex:1;width:100%;display:flex;align-items:flex-end}
.dc-bar{width:100%;border-radius:3px 3px 0 0;min-height:3px;background:var(--surface3);transition:background var(--tr);cursor:default;position:relative}
.dc-bar.has{background:linear-gradient(180deg,var(--blue),rgba(79,124,255,.5))}.dc-bar.today{background:linear-gradient(180deg,var(--lime),var(--lime2))}
.dc-bar:hover{background:var(--lime)}
.dc-day{font-size:.58rem;color:var(--text3)}
/* Jenis bars */
.jenis-chart{padding:20px 24px}
.jr{display:flex;align-items:center;gap:12px;margin-bottom:14px}
.jr:last-child{margin-bottom:0}
.jr-icon{font-size:1rem;width:26px;text-align:center;flex-shrink:0}
.jr-info{flex:1}
.jr-label{display:flex;justify-content:space-between;font-size:.8rem;color:var(--text2);margin-bottom:5px}
.jr-label strong{color:var(--text);font-weight:600}
.jr-track{height:7px;background:var(--surface3);border-radius:4px;overflow:hidden}
.jr-fill{height:100%;border-radius:4px;transition:width 1.2s ease}
.jf-s{background:linear-gradient(90deg,#ff5c5c,#ff8080)}.jf-k{background:linear-gradient(90deg,#4f7cff,#7b9fff)}.jf-sk{background:linear-gradient(90deg,var(--lime),var(--lime2))}.jf-l{background:linear-gradient(90deg,var(--surface3),var(--text3))}
.empty-state{text-align:center;padding:60px 24px}
.empty-icon{font-size:3rem;opacity:.3;margin-bottom:14px}
.empty-state h3{font-family:'Fraunces',serif;font-size:1.1rem;color:var(--text2);margin-bottom:8px}
.empty-state p{font-size:.83rem;color:var(--text3)}
@media(max-width:900px){
  .sidebar{transform:translateX(-100%)}.sidebar.open{transform:translateX(0);box-shadow:var(--shadow)}
  .topbar{left:0}.main{margin-left:0}.ham{display:flex}.content{padding:20px 16px}
  .grid4{grid-template-columns:1fr 1fr}.grid2{grid-template-columns:1fr}
}
@media print{.sidebar,.topbar,.filter-bar,.btn-print,.sb-overlay{display:none!important}.main{margin-left:0!important;padding-top:0!important}body{background:#fff;color:#000}.sc,.panel{border:1px solid #ddd!important;background:#fff!important}}
</style>
</head>
<body>

<aside class="sidebar" id="sidebar">
  <a href="<?= BASE_URL ?>/admin/dashboard.php" class="sb-brand">SIPES <span class="bdg">ADMIN</span></a>
  <nav class="sb-nav">
    <div class="nav-lbl">Menu Utama</div>
    <a href="<?= BASE_URL ?>/admin/dashboard.php" class="nav-a"><span class="nav-ico">📊</span> Dashboard</a>
    <a href="<?= BASE_URL ?>/admin/siswa.php" class="nav-a"><span class="nav-ico">👨‍🎓</span> Data Siswa</a>
    <a href="<?= BASE_URL ?>/admin/kelas.php" class="nav-a"><span class="nav-ico">🏫</span> Data Kelas</a>
    <a href="<?= BASE_URL ?>/admin/izin.php" class="nav-a">
      <span class="nav-ico">📋</span> Semua Izin
      <?php if ($total_pending > 0): ?><span class="nav-bdg"><?= $total_pending ?></span><?php endif; ?>
    </a>
    <div class="nav-lbl">Laporan</div>
    <a href="<?= BASE_URL ?>/admin/laporan.php" class="nav-a on"><span class="nav-ico">📈</span> Laporan</a>
    <div class="nav-lbl">Akun</div>
    <a href="<?= BASE_URL ?>/auth/logout.php" class="nav-a"><span class="nav-ico">🚪</span> Keluar</a>
  </nav>
  <div class="sb-foot"><div class="usr-card"><div class="usr-ava">👑</div><div><div class="usr-name">Administrator</div><div class="usr-role">Super Admin</div></div></div></div>
</aside>
<div class="sb-overlay" id="sbOverlay"></div>

<div class="topbar">
  <div class="tb-left">
    <button class="ham" id="hamBtn"><span></span><span></span><span></span></button>
    <div>
      <div class="tb-title">Laporan</div>
      <div class="breadcrumb"><a href="<?= BASE_URL ?>/admin/dashboard.php">Dashboard</a> › <span>Laporan</span></div>
    </div>
  </div>
  <button class="btn-print" onclick="window.print()">🖨️ Cetak</button>
</div>

<div class="main"><div class="content">

  <div class="pg-hdr">
    <div><div class="eyebrow">Admin</div><div class="pg-title">Laporan <em>Bulanan</em></div></div>
  </div>

  <!-- Filter -->
  <form method="GET">
    <div class="filter-bar">
      <div class="fg"><div class="flbl">Bulan</div>
        <select name="bulan" class="finput">
          <?php foreach ($bulan_nama as $k=>$v): ?>
          <option value="<?= $k ?>" <?= $f_bulan===$k?'selected':'' ?>><?= $v ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="fg"><div class="flbl">Tahun</div>
        <select name="tahun" class="finput">
          <?php for ($y=date('Y');$y>=2022;$y--): ?>
          <option value="<?= $y ?>" <?= $f_tahun===$y?'selected':'' ?>><?= $y ?></option>
          <?php endfor; ?>
        </select>
      </div>
      <button type="submit" class="btn-filter">Tampilkan</button>
      <div class="periode-badge">📅 Periode: <strong><?= $periode ?></strong></div>
    </div>
  </form>

  <!-- Summary -->
  <div class="grid4">
    <div class="sc"><div class="sc-ico sci-purple">📋</div><div class="sc-num"><?= $ringkasan['total'] ?></div><div class="sc-lbl">Total Pengajuan</div></div>
    <div class="sc"><div class="sc-ico sci-green">✅</div><div class="sc-num green"><?= $ringkasan['disetujui'] ?></div><div class="sc-lbl">Disetujui</div></div>
    <div class="sc"><div class="sc-ico sci-red">❌</div><div class="sc-num red"><?= $ringkasan['ditolak'] ?></div><div class="sc-lbl">Ditolak</div></div>
    <div class="sc"><div class="sc-ico sci-lime">📊</div><div class="sc-num lime"><?= $persen ?>%</div><div class="sc-lbl">Tingkat Persetujuan</div></div>
  </div>

  <!-- Charts row -->
  <div class="grid2">
    <!-- Daily bars -->
    <div class="panel">
      <div class="panel-head">
        <div><div class="panel-title">Pengajuan Harian</div><div class="panel-sub"><?= $periode ?></div></div>
      </div>
      <div class="daily-chart">
        <div class="daily-bars">
          <?php
          $today = (int)date('j');
          $isCurrent = ($bulan_int==(int)date('m') && $f_tahun==(int)date('Y'));
          for ($d=1;$d<=$daysInMonth;$d++):
            $c = $harianMap[$d] ?? 0;
            $h = $maxHarian>0 ? max(4,round(($c/$maxHarian)*100)) : 4;
            $cls = $c>0?'has':'';
            $cls .= ($isCurrent&&$d===$today)?' today':'';
          ?>
          <div class="dc">
            <div class="dc-bar-w"><div class="dc-bar <?= $cls ?>" style="height:<?= $h ?>px" title="<?= $d ?>/<?= $f_bulan ?>: <?= $c ?> izin"></div></div>
            <div class="dc-day"><?= ($d%7===0||$d===1)?$d:'' ?></div>
          </div>
          <?php endfor; ?>
        </div>
      </div>
    </div>
    <!-- Jenis breakdown -->
    <div class="panel">
      <div class="panel-head">
        <div><div class="panel-title">Breakdown Jenis Izin</div><div class="panel-sub">Distribusi <?= $periode ?></div></div>
      </div>
      <div class="jenis-chart">
        <?php
        $jDef = ['sakit'=>['🤒','Sakit','jf-s'],'keperluan_keluarga'=>['👨‍👩‍👧','Keperluan Keluarga','jf-k'],'kegiatan_sekolah'=>['🏫','Kegiatan Sekolah','jf-sk'],'lainnya'=>['📌','Lainnya','jf-l']];
        $jValMap = array_column($per_jenis,'total','jenis_izin');
        $maxJ = max(array_values($jValMap)?:[1]);
        foreach ($jDef as $key=>[$icon,$lbl,$cls]):
          $val = $jValMap[$key]??0; $w = $maxJ>0?round(($val/$maxJ)*100):0;
        ?>
        <div class="jr">
          <div class="jr-icon"><?= $icon ?></div>
          <div class="jr-info">
            <div class="jr-label"><span><?= $lbl ?></span><strong><?= $val ?></strong></div>
            <div class="jr-track"><div class="jr-fill <?= $cls ?>" style="width:<?= $w ?>%"></div></div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <!-- Per jenis detail table -->
  <div class="panel">
    <div class="panel-head">
      <div><div class="panel-title">Detail Per Jenis Izin</div><div class="panel-sub"><?= $periode ?></div></div>
    </div>
    <?php if (empty($per_jenis)): ?>
    <div class="empty-state"><div class="empty-icon">📊</div><h3>Tidak Ada Data</h3><p>Belum ada pengajuan bulan ini.</p></div>
    <?php else: ?>
    <div style="overflow-x:auto">
      <table class="adm">
        <thead><tr><th>Jenis Izin</th><th>Total</th><th>Disetujui</th><th>Ditolak</th><th>Pending</th><th>% Approval</th></tr></thead>
        <tbody>
        <?php foreach ($per_jenis as $j):
          $jLabel = jenisIzinLabel($j['jenis_izin']);
          $jp = $j['total']>0?round(($j['disetujui']/$j['total'])*100):0;
          $jpc = $jp>=75?'pct-hi':($jp>=40?'pct-mid':'pct-lo');
        ?>
        <tr>
          <td class="td-name"><?= $jLabel ?></td>
          <td><strong><?= $j['total'] ?></strong></td>
          <td class="num-ok"><?= $j['disetujui'] ?></td>
          <td class="num-red"><?= $j['ditolak'] ?></td>
          <td class="num-amb"><?= $j['pending'] ?></td>
          <td><span class="pct-chip <?= $jpc ?>"><?= $jp ?>%</span></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

  <!-- Per kelas & monitoring -->
  <div class="grid2">
    <div class="panel">
      <div class="panel-head"><div><div class="panel-title">Per Kelas</div><div class="panel-sub">Top 8 kelas</div></div></div>
      <?php if (empty($per_kelas)): ?>
      <div class="empty-state"><div class="empty-icon">🏫</div><h3>Tidak Ada Data</h3></div>
      <?php else: ?>
      <div style="overflow-x:auto"><table class="adm">
        <thead><tr><th>Kelas</th><th>Total</th><th>Disetujui</th><th>Ditolak</th><th>Approval</th></tr></thead>
        <tbody>
        <?php foreach ($per_kelas as $row):
          $kp=$row['total']>0?round(($row['disetujui']/$row['total'])*100):0;
          $kpc=$kp>=75?'pct-hi':($kp>=40?'pct-mid':'pct-lo');
        ?>
        <tr>
          <td><span class="kelas-chip"><?= sanitize($row['nama_kelas']) ?></span></td>
          <td><strong><?= $row['total'] ?></strong></td>
          <td class="num-ok"><?= $row['disetujui'] ?></td>
          <td class="num-red"><?= $row['ditolak'] ?></td>
          <td><span class="pct-chip <?= $kpc ?>"><?= $kp ?>%</span></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <?php endif; ?>
    </div>

    <div class="panel">
      <div class="panel-head"><div><div class="panel-title">🔍 Monitoring Siswa</div><div class="panel-sub">Sering izin bulan ini</div></div></div>
      <?php if (empty($monitoring)): ?>
      <div class="empty-state"><div class="empty-icon">👤</div><h3>Tidak Ada Data</h3></div>
      <?php else: ?>
      <?php foreach ($monitoring as $idx=>$m):
        $risk=$m['total']>=5?'rb-alert':($m['total']>=3?'rb-watch':'rb-normal');
      ?>
      <div style="display:flex;align-items:center;gap:12px;padding:12px 24px;border-bottom:1px solid var(--border);transition:background var(--tr)" onmouseenter="this.style.background='rgba(255,255,255,.02)'" onmouseleave="this.style.background=''">
        <div style="width:22px;height:22px;border-radius:6px;background:<?= $idx<3?'var(--lime-dim)':'var(--surface2)' ?>;display:grid;place-items:center;font-size:.7rem;font-weight:800;color:<?= $idx<3?'var(--lime)':'var(--text3)' ?>;flex-shrink:0"><?= $idx+1 ?></div>
        <div style="flex:1;min-width:0">
          <div style="font-size:.84rem;font-weight:600;color:var(--text);overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= sanitize($m['nama_lengkap']) ?></div>
          <div style="font-size:.72rem;color:var(--text3)"><?= sanitize($m['nama_kelas']) ?></div>
        </div>
        <span class="risk-badge <?= $risk ?>"><?= $m['total'] ?>×</span>
      </div>
      <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>

</div></div>
<script>
const sb=document.getElementById('sidebar'),ov=document.getElementById('sbOverlay');
document.getElementById('hamBtn').addEventListener('click',()=>{sb.classList.toggle('open');ov.classList.toggle('show')});
ov.addEventListener('click',()=>{sb.classList.remove('open');ov.classList.remove('show')});
document.querySelectorAll('.jr-fill').forEach(el=>{const w=el.style.width;el.style.width='0';requestAnimationFrame(()=>setTimeout(()=>{el.style.width=w},100))});
</script>
</body></html>