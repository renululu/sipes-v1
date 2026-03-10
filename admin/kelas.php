<?php
// admin/kelas.php
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

requireRole('admin');
$db = getDB();
$errors = []; $edit_data = null; $flash = '';

if (isset($_GET['hapus'])) {
    $hid = (int)$_GET['hapus'];
    $cek = $db->prepare("SELECT COUNT(*) as c FROM siswa WHERE kelas_id=?");
    $cek->bind_param('i',$hid); $cek->execute();
    if ($cek->get_result()->fetch_assoc()['c'] > 0) {
        $flash = 'err:Kelas tidak bisa dihapus karena masih ada siswa terdaftar.';
    } else {
        $stmt = $db->prepare("DELETE FROM kelas WHERE id=?"); $stmt->bind_param('i',$hid); $stmt->execute();
        $flash = 'ok:Kelas berhasil dihapus.';
    }
}

if (isset($_GET['edit'])) {
    $eid = (int)$_GET['edit'];
    $stmt = $db->prepare("SELECT * FROM kelas WHERE id=?"); $stmt->bind_param('i',$eid); $stmt->execute();
    $edit_data = $stmt->get_result()->fetch_assoc();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $mode    = $_POST['mode'] ?? 'tambah';
    $nama    = trim($_POST['nama_kelas'] ?? '');
    $tingkat = $_POST['tingkat'] ?? '';
    $jurusan = trim($_POST['jurusan'] ?? '');
    if (empty($nama))    $errors[] = 'Nama kelas wajib diisi.';
    if (empty($tingkat)) $errors[] = 'Tingkat wajib dipilih.';
    if (empty($errors)) {
        if ($mode === 'tambah') {
            $stmt = $db->prepare("INSERT INTO kelas (nama_kelas,tingkat,jurusan) VALUES (?,?,?)");
            $stmt->bind_param('sss',$nama,$tingkat,$jurusan); $stmt->execute();
            $flash = 'ok:Kelas berhasil ditambahkan.';
        } else {
            $kid = (int)$_POST['kelas_id'];
            $stmt = $db->prepare("UPDATE kelas SET nama_kelas=?,tingkat=?,jurusan=? WHERE id=?");
            $stmt->bind_param('sssi',$nama,$tingkat,$jurusan,$kid); $stmt->execute();
            $flash = 'ok:Kelas berhasil diperbarui.';
        }
        header('Location: '.$_SERVER['PHP_SELF'].'?flash='.urlencode($flash)); exit;
    }
}
if (isset($_GET['flash'])) $flash = urldecode($_GET['flash']);

$kelasList = $db->query("SELECT k.*,COUNT(s.id) AS jml FROM kelas k LEFT JOIN siswa s ON k.id=s.kelas_id GROUP BY k.id ORDER BY k.tingkat,k.nama_kelas")->fetch_all(MYSQLI_ASSOC);
$total_pending = $db->query("SELECT COUNT(*) as c FROM izin WHERE status='pending'")->fetch_assoc()['c'];
?>
<!DOCTYPE html><html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Data Kelas — SIPES Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,700;0,9..144,900;1,9..144,700&family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{--bg:#0c0f1a;--bg2:#131728;--surface:#1a1f35;--surface2:#222841;--surface3:#2a3050;--border:rgba(255,255,255,.07);--border2:rgba(255,255,255,.12);--text:#f0f2ff;--text2:#9aa0c4;--text3:#5d6491;--lime:#b8f542;--lime2:#96d425;--lime-dim:rgba(184,245,66,.1);--amber:#f59e0b;--red:#ff5c5c;--green:#22c55e;--sidebar-w:240px;--topbar-h:64px;--radius-sm:8px;--radius:12px;--radius-lg:18px;--shadow:0 4px 24px rgba(0,0,0,.35);--tr:.22s cubic-bezier(.4,0,.2,1)}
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
.main{margin-left:var(--sidebar-w);padding-top:var(--topbar-h);flex:1;min-height:100vh}.content{padding:32px;max-width:1200px}
.eyebrow{font-size:.68rem;font-weight:700;letter-spacing:.14em;text-transform:uppercase;color:var(--lime);display:flex;align-items:center;gap:6px;margin-bottom:6px}
.eyebrow::before{content:'';display:block;width:14px;height:2px;background:var(--lime);border-radius:1px}
.pg-title{font-family:'Fraunces',serif;font-size:1.9rem;font-weight:900;letter-spacing:-.04em;line-height:1;color:var(--text)}.pg-title em{font-style:italic;color:var(--lime)}
.pg-hdr{margin-bottom:24px}
/* Flash */
.flash{display:flex;align-items:center;gap:10px;padding:14px 18px;border-radius:var(--radius);margin-bottom:20px;font-size:.85rem}
.flash-ok{background:rgba(34,197,94,.08);border:1px solid rgba(34,197,94,.2);color:var(--green)}
.flash-err{background:rgba(255,92,92,.08);border:1px solid rgba(255,92,92,.2);color:var(--red)}
/* Layout */
.split{display:grid;grid-template-columns:1fr 340px;gap:20px;align-items:start}
/* Panel/table */
.panel{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius-lg);overflow:hidden}
.panel-head{display:flex;align-items:center;justify-content:space-between;padding:18px 24px;border-bottom:1px solid var(--border)}
.panel-title{font-family:'Fraunces',serif;font-size:.95rem;font-weight:700;color:var(--text)}
.panel-count{font-size:.75rem;color:var(--text3)}
table.adm{width:100%;border-collapse:collapse;font-size:.84rem}
table.adm thead tr{background:var(--surface2)}
table.adm th{padding:10px 18px;text-align:left;font-size:.63rem;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:var(--text3)}
table.adm th:first-child{padding-left:24px}table.adm th:last-child{padding-right:24px;text-align:right}
table.adm tbody tr{border-bottom:1px solid var(--border);transition:background var(--tr)}
table.adm tbody tr:last-child{border-bottom:none}table.adm tbody tr:hover{background:rgba(255,255,255,.02)}
table.adm td{padding:12px 18px;color:var(--text2);vertical-align:middle}
table.adm td:first-child{padding-left:24px}table.adm td:last-child{padding-right:24px;text-align:right}
.tingkat-chip{display:inline-flex;padding:3px 9px;border-radius:6px;background:var(--lime-dim);border:1px solid rgba(184,245,66,.2);font-size:.72rem;font-weight:700;color:var(--lime)}
.siswa-chip{display:inline-flex;padding:3px 9px;border-radius:6px;background:var(--surface2);border:1px solid var(--border2);font-size:.72rem;font-weight:600;color:var(--text2)}
/* Form card */
.form-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius-lg);overflow:hidden}
.form-card-head{padding:18px 24px;border-bottom:1px solid var(--border);background:var(--surface2);display:flex;align-items:center;justify-content:space-between}
.form-card-title{font-family:'Fraunces',serif;font-size:.95rem;font-weight:700;color:var(--text)}
.form-card-body{padding:24px}
.fg{margin-bottom:16px}
.flbl{display:block;font-size:.67rem;font-weight:700;color:var(--text2);letter-spacing:.08em;text-transform:uppercase;margin-bottom:7px}
.flbl-req::after{content:' *';color:var(--lime)}
.finput{width:100%;padding:10px 14px;background:var(--bg2);border:1.5px solid var(--border2);border-radius:var(--radius-sm);color:var(--text);font-size:.875rem;font-family:'Outfit',sans-serif;outline:none;transition:all var(--tr)}
.finput::placeholder{color:var(--text3)}.finput:focus{border-color:var(--lime);box-shadow:0 0 0 3px rgba(184,245,66,.1)}
select.finput{cursor:pointer;appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' stroke='%235d6491' stroke-width='1.5' fill='none' stroke-linecap='round'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 12px center;padding-right:34px}
select.finput option{background:var(--surface2)}
.btn{display:inline-flex;align-items:center;gap:6px;padding:10px 20px;border-radius:var(--radius);font-size:.85rem;font-weight:700;font-family:'Outfit',sans-serif;cursor:pointer;border:none;transition:all var(--tr);text-decoration:none}
.btn-lime{background:var(--lime);color:#0c0f1a}.btn-lime:hover{background:var(--lime2)}
.btn-ghost{background:var(--surface);border:1px solid var(--border2);color:var(--text2)}.btn-ghost:hover{border-color:var(--text3);color:var(--text)}
.btn-sm{padding:6px 12px;font-size:.74rem}
.btn-warn{background:rgba(245,158,11,.1);border:1px solid rgba(245,158,11,.2);color:var(--amber)}.btn-warn:hover{background:rgba(245,158,11,.18)}
.btn-danger{background:rgba(255,92,92,.1);border:1px solid rgba(255,92,92,.2);color:var(--red)}.btn-danger:hover{background:rgba(255,92,92,.18)}
.btn-row{display:flex;gap:10px;margin-top:4px}
.alert-err{background:rgba(255,92,92,.07);border:1px solid rgba(255,92,92,.2);border-radius:var(--radius);padding:14px 16px;margin-bottom:16px;font-size:.83rem;color:#ff9a9a}
.alert-err ul{padding-left:16px;margin-top:6px}
.empty-panel{text-align:center;padding:48px 24px}
.empty-icon{font-size:2.8rem;opacity:.3;margin-bottom:12px}
.empty-panel p{font-size:.83rem;color:var(--text3)}
@media(max-width:900px){
  .sidebar{transform:translateX(-100%)}.sidebar.open{transform:translateX(0);box-shadow:var(--shadow)}
  .topbar{left:0}.main{margin-left:0}.ham{display:flex}.content{padding:20px 16px}
  .split{grid-template-columns:1fr!important}
}
</style>
</head>
<body>

<aside class="sidebar" id="sidebar">
  <a href="<?= BASE_URL ?>/admin/dashboard.php" class="sb-brand">SIPES <span class="bdg">ADMIN</span></a>
  <nav class="sb-nav">
    <div class="nav-lbl">Menu Utama</div>
    <a href="<?= BASE_URL ?>/admin/dashboard.php" class="nav-a"><span class="nav-ico">📊</span> Dashboard</a>
    <a href="<?= BASE_URL ?>/admin/siswa.php" class="nav-a"><span class="nav-ico">👨‍🎓</span> Data Siswa</a>
    <a href="<?= BASE_URL ?>/admin/kelas.php" class="nav-a on"><span class="nav-ico">🏫</span> Data Kelas</a>
    <a href="<?= BASE_URL ?>/admin/izin.php" class="nav-a">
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
      <div class="tb-title">Data Kelas</div>
      <div class="breadcrumb"><a href="<?= BASE_URL ?>/admin/dashboard.php">Dashboard</a> › <span>Data Kelas</span></div>
    </div>
  </div>
</div>

<div class="main"><div class="content">

  <div class="pg-hdr"><div class="eyebrow">Admin</div><div class="pg-title">Data <em>Kelas</em></div></div>

  <?php if ($flash): [$ft,$fm] = explode(':',urldecode($flash),2); ?>
  <div class="flash flash-<?= $ft==='ok'?'ok':'err' ?>">
    <?= $ft==='ok'?'✅':'⚠️' ?> <?= sanitize($fm) ?>
  </div>
  <?php endif; ?>

  <div class="split">

    <!-- Table -->
    <div class="panel">
      <div class="panel-head">
        <div class="panel-title">Daftar Kelas</div>
        <div class="panel-count"><?= count($kelasList) ?> kelas terdaftar</div>
      </div>
      <?php if (empty($kelasList)): ?>
      <div class="empty-panel"><div class="empty-icon">🏫</div><p>Belum ada data kelas.</p></div>
      <?php else: ?>
      <div style="overflow-x:auto">
        <table class="adm">
          <thead><tr><th>#</th><th>Nama Kelas</th><th>Tingkat</th><th>Jurusan</th><th>Siswa</th><th>Aksi</th></tr></thead>
          <tbody>
          <?php foreach ($kelasList as $i => $k): ?>
          <tr>
            <td style="color:var(--text3);font-size:.8rem"><?= $i+1 ?></td>
            <td style="font-weight:600;color:var(--text)"><?= sanitize($k['nama_kelas']) ?></td>
            <td><span class="tingkat-chip">Kelas <?= $k['tingkat'] ?></span></td>
            <td><?= sanitize($k['jurusan'] ?: '—') ?></td>
            <td><span class="siswa-chip">👤 <?= $k['jml'] ?></span></td>
            <td>
              <div style="display:flex;gap:6px;justify-content:flex-end">
                <a href="?edit=<?= $k['id'] ?>" class="btn btn-sm btn-warn">✏️ Edit</a>
                <a href="?hapus=<?= $k['id'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Hapus kelas <?= sanitize($k['nama_kelas']) ?>?')">🗑️</a>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>

    <!-- Form -->
    <div class="form-card">
      <div class="form-card-head">
        <div class="form-card-title"><?= $edit_data ? '✏️ Edit Kelas' : '➕ Tambah Kelas' ?></div>
        <?php if ($edit_data): ?><a href="?" style="font-size:.75rem;color:var(--text3);text-decoration:none">← Batal</a><?php endif; ?>
      </div>
      <div class="form-card-body">
        <?php if (!empty($errors)): ?>
        <div class="alert-err">⚠️ <div><ul><?php foreach ($errors as $e): ?><li><?= sanitize($e) ?></li><?php endforeach; ?></ul></div></div>
        <?php endif; ?>
        <form method="POST">
          <input type="hidden" name="mode" value="<?= $edit_data ? 'edit' : 'tambah' ?>">
          <?php if ($edit_data): ?><input type="hidden" name="kelas_id" value="<?= $edit_data['id'] ?>"><?php endif; ?>
          <div class="fg">
            <label class="flbl flbl-req">Nama Kelas</label>
            <input type="text" name="nama_kelas" class="finput" placeholder="Contoh: X-RPL-1" value="<?= sanitize($edit_data['nama_kelas'] ?? '') ?>" required>
          </div>
          <div class="fg">
            <label class="flbl flbl-req">Tingkat</label>
            <select name="tingkat" class="finput" required>
              <option value="">— Pilih Tingkat —</option>
              <?php foreach (['10','11','12'] as $t): ?>
              <option value="<?= $t ?>" <?= ($edit_data['tingkat']??'')===$t?'selected':'' ?>>Kelas <?= $t ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="fg">
            <label class="flbl">Jurusan <span style="color:var(--text3);font-weight:400;text-transform:none;letter-spacing:0">(opsional)</span></label>
            <input type="text" name="jurusan" class="finput" placeholder="Contoh: RPL, TKJ, AKL…" value="<?= sanitize($edit_data['jurusan'] ?? '') ?>">
          </div>
          <div class="btn-row">
            <button type="submit" class="btn btn-lime">💾 Simpan Kelas</button>
            <?php if ($edit_data): ?><a href="?" class="btn btn-ghost">Batal</a><?php endif; ?>
          </div>
        </form>
      </div>
    </div>

  </div>
</div></div>
<script>
const sb=document.getElementById('sidebar'),ov=document.getElementById('sbOverlay');
document.getElementById('hamBtn').addEventListener('click',()=>{sb.classList.toggle('open');ov.classList.toggle('show')});
ov.addEventListener('click',()=>{sb.classList.remove('open');ov.classList.remove('show')});
</script>
</body></html>