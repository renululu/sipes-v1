<?php
// admin/izin.php
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

requireRole('admin');
$db = getDB();

$f_status   = $_GET['status'] ?? '';
$f_kelas    = (int)($_GET['kelas'] ?? 0);
$f_tgl_dari = $_GET['tgl_dari'] ?? '';
$f_tgl_akhir= $_GET['tgl_akhir'] ?? '';
$f_search   = trim($_GET['q'] ?? '');

$where = ['1=1']; $params = []; $types = '';
if ($f_status)    { $where[] = 'i.status=?';             $params[] = $f_status;    $types .= 's'; }
if ($f_kelas > 0) { $where[] = 's.kelas_id=?';           $params[] = $f_kelas;     $types .= 'i'; }
if ($f_tgl_dari)  { $where[] = 'i.tanggal_mulai>=?';     $params[] = $f_tgl_dari;  $types .= 's'; }
if ($f_tgl_akhir) { $where[] = 'i.tanggal_mulai<=?';     $params[] = $f_tgl_akhir; $types .= 's'; }
if ($f_search)    { $where[] = '(u.nama_lengkap LIKE ? OR s.nis LIKE ?)'; $like="%$f_search%"; $params[]=clone_val($like); $params[]=clone_val($like); $types.='ss'; }

function clone_val($v){ return $v; }

$sql = "SELECT i.*, s.nis, u.nama_lengkap, k.nama_kelas, ug.nama_lengkap AS nama_guru
    FROM izin i JOIN siswa s ON i.siswa_id=s.id JOIN users u ON s.user_id=u.id
    JOIN kelas k ON s.kelas_id=k.id LEFT JOIN users ug ON i.diproses_oleh=ug.id
    WHERE ".implode(' AND ',$where)." ORDER BY i.created_at DESC";

if ($params) { $stmt=$db->prepare($sql); $stmt->bind_param($types,...$params); $stmt->execute(); $izins=$stmt->get_result()->fetch_all(MYSQLI_ASSOC); }
else { $izins=$db->query($sql)->fetch_all(MYSQLI_ASSOC); }

$kelasList = $db->query("SELECT * FROM kelas ORDER BY tingkat, nama_kelas")->fetch_all(MYSQLI_ASSOC);
$total_pending = $db->query("SELECT COUNT(*) as c FROM izin WHERE status='pending'")->fetch_assoc()['c'];

// Status counts
$counts = [];
foreach (['','pending','disetujui','ditolak'] as $st) {
    $r = $db->query("SELECT COUNT(*) as c FROM izin".($st ? " WHERE status='$st'" : ""));
    $counts[$st] = $r->fetch_assoc()['c'];
}
?>
<!DOCTYPE html><html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Semua Izin — SIPES Admin</title>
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
.tb-title{font-family:'Fraunces',serif;font-size:1.1rem;font-weight:700;letter-spacing:-.03em;color:var(--text)}.tb-sub{font-size:.7rem;color:var(--text3);margin-top:1px}
.breadcrumb{display:flex;align-items:center;gap:5px;font-size:.7rem;color:var(--text3)}.breadcrumb a{color:var(--text3);text-decoration:none;transition:color var(--tr)}.breadcrumb a:hover{color:var(--lime)}
.tb-right{display:flex;align-items:center;gap:10px}
.tb-chip{display:inline-flex;align-items:center;gap:6px;padding:7px 14px;border-radius:var(--radius);font-size:.78rem;font-weight:600;border:1px solid var(--border2);background:var(--surface);color:var(--text2);text-decoration:none;transition:all var(--tr)}
.tb-chip:hover{border-color:var(--lime);color:var(--lime)}.tb-chip.lime{background:var(--lime);color:#0c0f1a;border-color:transparent;font-weight:700}.tb-chip.lime:hover{background:var(--lime2)}
.main{margin-left:var(--sidebar-w);padding-top:var(--topbar-h);flex:1;min-height:100vh}.content{padding:32px;max-width:1280px}
.eyebrow{font-size:.68rem;font-weight:700;letter-spacing:.14em;text-transform:uppercase;color:var(--lime);display:flex;align-items:center;gap:6px;margin-bottom:6px}
.eyebrow::before{content:'';display:block;width:14px;height:2px;background:var(--lime);border-radius:1px}
.pg-title{font-family:'Fraunces',serif;font-size:1.9rem;font-weight:900;letter-spacing:-.04em;line-height:1;color:var(--text)}.pg-title em{font-style:italic;color:var(--lime)}
.pg-hdr{display:flex;align-items:flex-end;justify-content:space-between;margin-bottom:24px;gap:16px;flex-wrap:wrap}
/* Status tabs */
.stabs{display:flex;gap:8px;margin-bottom:22px;flex-wrap:wrap}
.stab{display:inline-flex;align-items:center;gap:7px;padding:9px 18px;border-radius:100px;border:1.5px solid var(--border2);background:var(--surface);color:var(--text2);text-decoration:none;font-size:.82rem;font-weight:500;transition:all var(--tr)}
.stab:hover{border-color:var(--text3);color:var(--text)}.stab.on{border-color:var(--lime);color:var(--lime);background:var(--lime-dim);font-weight:600}
.stab-n{padding:2px 8px;border-radius:100px;font-size:.68rem;font-weight:700}
.stab.on .stab-n{background:var(--lime);color:#0c0f1a}.stab:not(.on) .stab-n{background:var(--surface3);color:var(--text3)}
/* Filter */
.filter-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius-lg);padding:20px 24px;margin-bottom:20px}
.filter-row{display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end}
.fg{display:flex;flex-direction:column;gap:6px;min-width:120px;flex:1}.fg.auto{flex:none}
.flbl{font-size:.67rem;font-weight:700;color:var(--text2);letter-spacing:.08em;text-transform:uppercase}
.finput{padding:9px 14px;background:var(--bg2);border:1.5px solid var(--border2);border-radius:var(--radius-sm);color:var(--text);font-size:.875rem;font-family:'Outfit',sans-serif;outline:none;transition:all var(--tr)}
.finput::placeholder{color:var(--text3)}.finput:focus{border-color:var(--lime);box-shadow:0 0 0 3px rgba(184,245,66,.1)}
select.finput{cursor:pointer;appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' stroke='%235d6491' stroke-width='1.5' fill='none' stroke-linecap='round'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 12px center;padding-right:34px}
select.finput option{background:var(--surface2)}
.btn{display:inline-flex;align-items:center;gap:6px;padding:9px 18px;border-radius:var(--radius);font-size:.82rem;font-weight:700;font-family:'Outfit',sans-serif;cursor:pointer;border:none;transition:all var(--tr);text-decoration:none}
.btn-lime{background:var(--lime);color:#0c0f1a}.btn-lime:hover{background:var(--lime2)}
.btn-ghost{background:var(--surface);border:1px solid var(--border2);color:var(--text2)}.btn-ghost:hover{border-color:var(--lime);color:var(--lime)}
/* Table */
.tbl-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius-lg);overflow:hidden}
.tbl-head{display:flex;align-items:center;justify-content:space-between;padding:18px 24px;border-bottom:1px solid var(--border)}
.tbl-title{font-family:'Fraunces',serif;font-size:.95rem;font-weight:700;color:var(--text)}
.tbl-count{font-size:.75rem;color:var(--text3)}
table.adm{width:100%;border-collapse:collapse;font-size:.84rem}
table.adm thead tr{background:var(--surface2)}
table.adm th{padding:11px 16px;text-align:left;font-size:.63rem;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:var(--text3);white-space:nowrap}
table.adm th:first-child{padding-left:24px}table.adm th:last-child{padding-right:24px;text-align:right}
table.adm tbody tr{border-bottom:1px solid var(--border);transition:background var(--tr)}
table.adm tbody tr:last-child{border-bottom:none}
table.adm tbody tr:hover{background:rgba(255,255,255,.02)}
table.adm td{padding:12px 16px;color:var(--text2);vertical-align:middle}
table.adm td:first-child{padding-left:24px}table.adm td:last-child{padding-right:24px;text-align:right}
.td-name{font-weight:600;color:var(--text);font-size:.87rem}.td-nis{font-size:.72rem;color:var(--text3);font-family:monospace;margin-top:2px}
.kelas-chip{display:inline-flex;padding:2px 8px;border-radius:6px;background:var(--surface2);border:1px solid var(--border2);font-size:.72rem;font-weight:600;color:var(--text3)}
.jb{display:inline-flex;align-items:center;gap:4px;padding:3px 9px;border-radius:100px;font-size:.72rem;font-weight:600}
.jb-s{background:rgba(255,92,92,.1);color:#ff9a9a}.jb-k{background:rgba(79,124,255,.1);color:#7b9fff}.jb-sk{background:rgba(184,245,66,.1);color:var(--lime)}.jb-l{background:rgba(255,255,255,.05);color:var(--text3)}
.sb{display:inline-flex;align-items:center;gap:4px;padding:3px 10px;border-radius:100px;font-size:.72rem;font-weight:700}
.sb-dot{width:5px;height:5px;border-radius:50%;background:currentColor}
.sb-p{background:rgba(245,158,11,.1);color:var(--amber);border:1px solid rgba(245,158,11,.2)}
.sb-ok{background:rgba(34,197,94,.1);color:var(--green);border:1px solid rgba(34,197,94,.2)}
.sb-x{background:rgba(255,92,92,.1);color:var(--red);border:1px solid rgba(255,92,92,.2)}
.bukti-link{display:inline-flex;align-items:center;gap:4px;padding:5px 10px;border-radius:var(--radius-sm);background:var(--surface2);border:1px solid var(--border2);color:var(--text2);text-decoration:none;font-size:.74rem;transition:all var(--tr)}
.bukti-link:hover{border-color:var(--lime);color:var(--lime)}
.empty-state{text-align:center;padding:64px 24px}
.empty-icon{font-size:3rem;opacity:.3;margin-bottom:14px}
.empty-state h3{font-family:'Fraunces',serif;font-size:1.1rem;color:var(--text2);margin-bottom:8px}
.empty-state p{font-size:.83rem;color:var(--text3)}
@media(max-width:900px){
  .sidebar{transform:translateX(-100%)}.sidebar.open{transform:translateX(0);box-shadow:var(--shadow)}
  .topbar{left:0}.main{margin-left:0}.ham{display:flex}.content{padding:20px 16px}
}
@media(max-width:640px){.hide-sm{display:none}}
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
    <a href="<?= BASE_URL ?>/admin/izin.php" class="nav-a on">
      <span class="nav-ico">📋</span> Semua Izin
      <?php if ($total_pending > 0): ?><span class="nav-bdg"><?= $total_pending ?></span><?php endif; ?>
    </a>
    <div class="nav-lbl">Laporan</div>
    <a href="<?= BASE_URL ?>/admin/laporan.php" class="nav-a"><span class="nav-ico">📈</span> Laporan</a>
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
      <div class="tb-title">Semua Izin</div>
      <div class="breadcrumb"><a href="<?= BASE_URL ?>/admin/dashboard.php">Dashboard</a> › <span>Semua Izin</span></div>
    </div>
  </div>
  <div class="tb-right">
    <a href="?" class="tb-chip">Reset Filter</a>
    <a href="<?= BASE_URL ?>/admin/laporan.php" class="tb-chip lime">📊 Laporan</a>
  </div>
</div>

<div class="main"><div class="content">

  <div class="pg-hdr">
    <div><div class="eyebrow">Admin</div><div class="pg-title">Semua <em>Izin</em></div></div>
  </div>

  <!-- Status tabs -->
  <div class="stabs">
    <?php
    $tabs = [
      '' => ['📋','Semua'],
      'pending'   => ['⏳','Menunggu'],
      'disetujui' => ['✅','Disetujui'],
      'ditolak'   => ['❌','Ditolak'],
    ];
    foreach ($tabs as $val => [$icon,$lbl]):
    ?>
    <a href="?status=<?= $val ?>&q=<?= urlencode($f_search) ?>&kelas=<?= $f_kelas ?>" class="stab <?= $f_status===$val?'on':'' ?>">
      <?= $icon ?> <?= $lbl ?> <span class="stab-n"><?= $counts[$val] ?></span>
    </a>
    <?php endforeach; ?>
  </div>

  <!-- Filter -->
  <div class="filter-card">
    <form method="GET">
      <input type="hidden" name="status" value="<?= sanitize($f_status) ?>">
      <div class="filter-row">
        <div class="fg"><div class="flbl">Cari Siswa</div>
          <div style="position:relative">
            <span style="position:absolute;left:12px;top:50%;transform:translateY(-50%);pointer-events:none">🔍</span>
            <input type="text" name="q" class="finput" style="padding-left:36px" placeholder="Nama atau NIS…" value="<?= sanitize($f_search) ?>">
          </div>
        </div>
        <div class="fg"><div class="flbl">Kelas</div>
          <select name="kelas" class="finput">
            <option value="0">Semua Kelas</option>
            <?php foreach ($kelasList as $kl): ?>
            <option value="<?= $kl['id'] ?>" <?= $f_kelas==$kl['id']?'selected':'' ?>><?= sanitize($kl['nama_kelas']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="fg"><div class="flbl">Dari Tanggal</div><input type="date" name="tgl_dari" class="finput" value="<?= $f_tgl_dari ?>"></div>
        <div class="fg"><div class="flbl">Sampai Tanggal</div><input type="date" name="tgl_akhir" class="finput" value="<?= $f_tgl_akhir ?>"></div>
        <div class="fg auto" style="flex-direction:row;gap:8px;align-self:flex-end">
          <button type="submit" class="btn btn-lime">Filter</button>
          <a href="?" class="btn btn-ghost">Reset</a>
        </div>
      </div>
    </form>
  </div>

  <!-- Table -->
  <div class="tbl-card">
    <div class="tbl-head">
      <div class="tbl-title">Hasil Pencarian</div>
      <div class="tbl-count"><strong style="color:var(--lime)"><?= count($izins) ?></strong> data ditemukan</div>
    </div>
    <?php if (empty($izins)): ?>
    <div class="empty-state">
      <div class="empty-icon">🔍</div>
      <h3>Tidak Ada Data</h3>
      <p>Tidak ada izin yang sesuai dengan filter yang dipilih.</p>
    </div>
    <?php else: ?>
    <div style="overflow-x:auto">
      <table class="adm">
        <thead><tr>
          <th>#</th><th>Siswa</th><th class="hide-sm">Kelas</th><th>Jenis</th>
          <th class="hide-sm">Tanggal Izin</th><th>Status</th>
          <th class="hide-sm">Diproses Oleh</th><th>Bukti</th>
        </tr></thead>
        <tbody>
        <?php
        $jMap = ['sakit'=>['🤒','jb-s','Sakit'],'keperluan_keluarga'=>['👨‍👩‍👧','jb-k','Kep. Keluarga'],'kegiatan_sekolah'=>['🏫','jb-sk','Keg. Sekolah'],'lainnya'=>['📌','jb-l','Lainnya']];
        $sMap = ['pending'=>['sb-p','⏳','Menunggu'],'disetujui'=>['sb-ok','✅','Disetujui'],'ditolak'=>['sb-x','❌','Ditolak']];
        foreach ($izins as $no => $iz):
          [$ji,$jc,$jl] = $jMap[$iz['jenis_izin']] ?? ['📌','jb-l','Lainnya'];
          [$sc,$si,$sl] = $sMap[$iz['status']] ?? ['sb-p','⏳','Menunggu'];
        ?>
        <tr>
          <td style="color:var(--text3);font-size:.8rem"><?= $no+1 ?></td>
          <td><div class="td-name"><?= sanitize($iz['nama_lengkap']) ?></div><div class="td-nis"><?= sanitize($iz['nis']) ?></div></td>
          <td class="hide-sm"><span class="kelas-chip"><?= sanitize($iz['nama_kelas']) ?></span></td>
          <td><span class="jb <?= $jc ?>"><?= $ji ?> <?= $jl ?></span></td>
          <td class="hide-sm">
            <div style="font-size:.83rem"><?= formatTanggal($iz['tanggal_mulai']) ?></div>
            <?php if ($iz['tanggal_mulai']!==$iz['tanggal_selesai']): ?>
            <div style="font-size:.72rem;color:var(--text3)">s/d <?= formatTanggal($iz['tanggal_selesai']) ?></div>
            <?php endif; ?>
          </td>
          <td><span class="sb <?= $sc ?>"><span class="sb-dot"></span><?= $sl ?></span></td>
          <td class="hide-sm" style="font-size:.78rem;color:var(--text3)"><?= sanitize($iz['nama_guru'] ?? '—') ?></td>
          <td>
            <?php if ($iz['bukti_file']): ?>
            <a href="<?= BASE_URL ?>/uploads/<?= $iz['bukti_file'] ?>" target="_blank" class="bukti-link">📎 Lihat</a>
            <?php else: ?>
            <span style="font-size:.75rem;color:var(--text3)">—</span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

</div></div>
<script>
const sb=document.getElementById('sidebar'),ov=document.getElementById('sbOverlay');
document.getElementById('hamBtn').addEventListener('click',()=>{sb.classList.toggle('open');ov.classList.toggle('show')});
ov.addEventListener('click',()=>{sb.classList.remove('open');ov.classList.remove('show')});
</script>
</body></html>