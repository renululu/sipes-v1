<?php
// admin/siswa.php - CRUD Data Siswa
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

requireRole('admin');
$db = getDB();
$errors = [];
$edit_data = null;
$flash = '';

// Hapus siswa
if (isset($_GET['hapus'])) {
    $hapus_id = (int)$_GET['hapus'];
    $stmt = $db->prepare("DELETE FROM users WHERE id = (SELECT user_id FROM siswa WHERE id = ?)");
    $stmt->bind_param('i', $hapus_id);
    $stmt->execute();
    header('Location: '.$_SERVER['PHP_SELF'].'?flash=ok:Data siswa berhasil dihapus.'); exit;
}

// Edit mode
if (isset($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];
    $stmt = $db->prepare("SELECT s.*, u.username, u.nama_lengkap, u.email FROM siswa s JOIN users u ON s.user_id = u.id WHERE s.id = ?");
    $stmt->bind_param('i', $edit_id);
    $stmt->execute();
    $edit_data = $stmt->get_result()->fetch_assoc();
}

// Simpan
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $mode     = $_POST['mode'] ?? 'tambah';
    $nama     = trim($_POST['nama_lengkap'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $nis      = trim($_POST['nis'] ?? '');
    $kelas_id = (int)($_POST['kelas_id'] ?? 0);
    $jk       = $_POST['jenis_kelamin'] ?? '';
    $no_hp    = trim($_POST['no_hp'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($nama))     $errors[] = 'Nama lengkap wajib diisi.';
    if (empty($username)) $errors[] = 'Username wajib diisi.';
    if (empty($nis))      $errors[] = 'NIS wajib diisi.';
    if (!$kelas_id)       $errors[] = 'Kelas wajib dipilih.';
    if (empty($jk))       $errors[] = 'Jenis kelamin wajib dipilih.';

    if (empty($errors)) {
        if ($mode === 'tambah') {
            if (empty($password)) {
                $errors[] = 'Password wajib diisi untuk siswa baru.';
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $db->prepare("INSERT INTO users (username, password, role, nama_lengkap, email) VALUES (?,?,'siswa',?,?)");
                $stmt->bind_param('ssss', $username, $hash, $nama, $email);
                if ($stmt->execute()) {
                    $uid = $db->insert_id;
                    $stmt2 = $db->prepare("INSERT INTO siswa (user_id, nis, kelas_id, jenis_kelamin, no_hp) VALUES (?,?,?,?,?)");
                    $stmt2->bind_param('iisis', $uid, $nis, $kelas_id, $jk, $no_hp);
                    $stmt2->execute();
                    header('Location: '.$_SERVER['PHP_SELF'].'?flash=ok:Siswa berhasil ditambahkan.'); exit;
                } else {
                    $errors[] = 'Username atau NIS sudah digunakan.';
                }
            }
        } else {
            $sid = (int)$_POST['siswa_id'];
            $stmt = $db->prepare("SELECT user_id FROM siswa WHERE id=?");
            $stmt->bind_param('i', $sid); $stmt->execute();
            $uid = $stmt->get_result()->fetch_assoc()['user_id'];

            $stmt = $db->prepare("UPDATE users SET nama_lengkap=?, email=?, username=? WHERE id=?");
            $stmt->bind_param('sssi', $nama, $email, $username, $uid); $stmt->execute();

            if (!empty($password)) {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmtP = $db->prepare("UPDATE users SET password=? WHERE id=?");
                $stmtP->bind_param('si', $hash, $uid); $stmtP->execute();
            }

            $stmt3 = $db->prepare("UPDATE siswa SET nis=?, kelas_id=?, jenis_kelamin=?, no_hp=? WHERE id=?");
            $stmt3->bind_param('sissi', $nis, $kelas_id, $jk, $no_hp, $sid); $stmt3->execute();
            header('Location: '.$_SERVER['PHP_SELF'].'?flash=ok:Data siswa berhasil diperbarui.'); exit;
        }
    }
}

if (isset($_GET['flash'])) $flash = $_GET['flash'];

// Data
$f_search  = trim($_GET['q'] ?? '');
$f_kelas   = (int)($_GET['kelas'] ?? 0);
$f_jk      = $_GET['jk'] ?? '';

$whereArr = ['1=1']; $params = []; $types = '';
if ($f_search) { $whereArr[] = '(u.nama_lengkap LIKE ? OR s.nis LIKE ? OR u.username LIKE ?)'; $l="%$f_search%"; $params[]=$l;$params[]=$l;$params[]=$l; $types.='sss'; }
if ($f_kelas)  { $whereArr[] = 's.kelas_id=?'; $params[]=$f_kelas; $types.='i'; }
if ($f_jk)     { $whereArr[] = 's.jenis_kelamin=?'; $params[]=$f_jk; $types.='s'; }

$sqlS = "SELECT s.*, u.username, u.nama_lengkap, u.email, k.nama_kelas FROM siswa s JOIN users u ON s.user_id=u.id JOIN kelas k ON s.kelas_id=k.id WHERE ".implode(' AND ',$whereArr)." ORDER BY k.nama_kelas, u.nama_lengkap";
if ($params) { $st=$db->prepare($sqlS); $st->bind_param($types,...$params); $st->execute(); $siswas=$st->get_result()->fetch_all(MYSQLI_ASSOC); }
else { $siswas=$db->query($sqlS)->fetch_all(MYSQLI_ASSOC); }

$kelasList = $db->query("SELECT * FROM kelas ORDER BY tingkat, nama_kelas")->fetch_all(MYSQLI_ASSOC);
$total_pending = $db->query("SELECT COUNT(*) as c FROM izin WHERE status='pending'")->fetch_assoc()['c'];
$total_siswa   = $db->query("SELECT COUNT(*) as c FROM siswa")->fetch_assoc()['c'];
$total_l = $db->query("SELECT COUNT(*) as c FROM siswa WHERE jenis_kelamin='L'")->fetch_assoc()['c'];
$total_p = $db->query("SELECT COUNT(*) as c FROM siswa WHERE jenis_kelamin='P'")->fetch_assoc()['c'];
?>
<!DOCTYPE html><html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Data Siswa — SIPES Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,700;0,9..144,900;1,9..144,700&family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --bg:#0c0f1a;--bg2:#131728;--surface:#1a1f35;--surface2:#222841;--surface3:#2a3050;
  --border:rgba(255,255,255,.07);--border2:rgba(255,255,255,.12);
  --text:#f0f2ff;--text2:#9aa0c4;--text3:#5d6491;
  --lime:#b8f542;--lime2:#96d425;--lime-dim:rgba(184,245,66,.1);
  --blue:#4f7cff;--amber:#f59e0b;--red:#ff5c5c;--green:#22c55e;--purple:#a78bfa;
  --sidebar-w:240px;--topbar-h:64px;
  --radius-sm:8px;--radius:12px;--radius-lg:18px;
  --shadow:0 4px 24px rgba(0,0,0,.35);--tr:.22s cubic-bezier(.4,0,.2,1)
}
html{scroll-behavior:smooth}
body{font-family:'Outfit',sans-serif;background:var(--bg);color:var(--text);min-height:100vh;display:flex;overflow-x:hidden}
::-webkit-scrollbar{width:5px}::-webkit-scrollbar-track{background:transparent}::-webkit-scrollbar-thumb{background:var(--surface3);border-radius:4px}

/* ── Sidebar ── */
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
.usr-name{font-size:.8rem;font-weight:600;color:var(--text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.usr-role{font-size:.66rem;color:var(--text3)}
.sb-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.65);z-index:99;backdrop-filter:blur(4px)}.sb-overlay.show{display:block}

/* ── Topbar ── */
.topbar{position:fixed;top:0;right:0;left:var(--sidebar-w);height:var(--topbar-h);background:rgba(12,15,26,.85);backdrop-filter:blur(18px);border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;padding:0 32px;z-index:90;transition:left var(--tr)}
.tb-left{display:flex;align-items:center;gap:14px}
.ham{display:none;flex-direction:column;gap:5px;background:none;border:none;cursor:pointer;padding:4px}
.ham span{display:block;width:20px;height:2px;background:var(--text2);border-radius:1px;transition:var(--tr)}
.tb-title{font-family:'Fraunces',serif;font-size:1.1rem;font-weight:700;letter-spacing:-.03em;color:var(--text)}
.tb-sub{font-size:.7rem;color:var(--text3);margin-top:1px}
.breadcrumb{display:flex;align-items:center;gap:5px;font-size:.7rem;color:var(--text3)}
.breadcrumb a{color:var(--text3);text-decoration:none;transition:color var(--tr)}.breadcrumb a:hover{color:var(--lime)}
.tb-right{display:flex;align-items:center;gap:10px}
.tb-count{font-size:.8rem;color:var(--text3)}.tb-count strong{color:var(--lime)}

/* ── Main ── */
.main{margin-left:var(--sidebar-w);padding-top:var(--topbar-h);flex:1;min-height:100vh}
.content{padding:32px;max-width:1300px}

/* ── Typography ── */
.eyebrow{font-size:.68rem;font-weight:700;letter-spacing:.14em;text-transform:uppercase;color:var(--lime);display:flex;align-items:center;gap:6px;margin-bottom:6px}
.eyebrow::before{content:'';display:block;width:14px;height:2px;background:var(--lime);border-radius:1px}
.pg-title{font-family:'Fraunces',serif;font-size:1.9rem;font-weight:900;letter-spacing:-.04em;line-height:1;color:var(--text)}
.pg-title em{font-style:italic;color:var(--lime)}
.pg-hdr{display:flex;align-items:flex-end;justify-content:space-between;margin-bottom:24px;gap:16px;flex-wrap:wrap}

/* ── Flash ── */
.flash{display:flex;align-items:center;gap:10px;padding:13px 18px;border-radius:var(--radius);margin-bottom:20px;font-size:.84rem;font-weight:500}
.flash-ok{background:rgba(34,197,94,.08);border:1px solid rgba(34,197,94,.2);color:var(--green)}
.flash-err{background:rgba(255,92,92,.08);border:1px solid rgba(255,92,92,.2);color:var(--red)}

/* ── Summary mini cards ── */
.mini-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:14px;margin-bottom:24px}
.mc{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius-lg);padding:18px 22px;display:flex;align-items:center;gap:14px;transition:all var(--tr)}
.mc:hover{transform:translateY(-2px);box-shadow:var(--shadow)}
.mc-ico{width:40px;height:40px;border-radius:10px;display:grid;place-items:center;font-size:1.1rem;flex-shrink:0}
.mci-blue{background:rgba(79,124,255,.12)}.mci-lime{background:rgba(184,245,66,.1)}.mci-purple{background:rgba(167,139,250,.12)}
.mc-num{font-family:'Fraunces',serif;font-size:1.8rem;font-weight:900;letter-spacing:-.05em;color:var(--text);line-height:1}
.mc-lbl{font-size:.72rem;color:var(--text3);margin-top:2px}

/* ── Layout split ── */
.split{display:grid;grid-template-columns:1fr 390px;gap:22px;align-items:start}

/* ── Filter bar ── */
.filter-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius-lg);padding:20px 24px;margin-bottom:18px}
.filter-row{display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end}
.fg{display:flex;flex-direction:column;gap:6px;min-width:140px;flex:1}.fg.auto{flex:none}
.flbl{font-size:.67rem;font-weight:700;color:var(--text2);letter-spacing:.08em;text-transform:uppercase}
.finput{padding:9px 14px;background:var(--bg2);border:1.5px solid var(--border2);border-radius:var(--radius-sm);color:var(--text);font-size:.875rem;font-family:'Outfit',sans-serif;outline:none;transition:all var(--tr);width:100%}
.finput::placeholder{color:var(--text3)}.finput:focus{border-color:var(--lime);box-shadow:0 0 0 3px rgba(184,245,66,.1)}
.search-wrap{position:relative}
.search-ico{position:absolute;left:11px;top:50%;transform:translateY(-50%);pointer-events:none;font-size:.9rem}
.search-wrap .finput{padding-left:34px}
select.finput{cursor:pointer;appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' stroke='%235d6491' stroke-width='1.5' fill='none' stroke-linecap='round'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 12px center;padding-right:34px}
select.finput option{background:var(--surface2)}

/* ── Buttons ── */
.btn{display:inline-flex;align-items:center;gap:6px;padding:9px 18px;border-radius:var(--radius);font-size:.82rem;font-weight:700;font-family:'Outfit',sans-serif;cursor:pointer;border:none;transition:all var(--tr);text-decoration:none;white-space:nowrap}
.btn-lime{background:var(--lime);color:#0c0f1a}.btn-lime:hover{background:var(--lime2);transform:translateY(-1px)}
.btn-ghost{background:var(--surface);border:1px solid var(--border2);color:var(--text2)}.btn-ghost:hover{border-color:var(--lime);color:var(--lime)}
.btn-warn{background:rgba(245,158,11,.1);border:1px solid rgba(245,158,11,.2);color:var(--amber)}.btn-warn:hover{background:rgba(245,158,11,.18)}
.btn-danger{background:rgba(255,92,92,.1);border:1px solid rgba(255,92,92,.2);color:var(--red)}.btn-danger:hover{background:rgba(255,92,92,.18)}
.btn-sm{padding:6px 11px;font-size:.74rem}

/* ── Table card ── */
.tbl-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius-lg);overflow:hidden}
.tbl-head{display:flex;align-items:center;justify-content:space-between;padding:18px 24px;border-bottom:1px solid var(--border)}
.tbl-title{font-family:'Fraunces',serif;font-size:.95rem;font-weight:700;color:var(--text)}
.tbl-count{font-size:.75rem;color:var(--text3)}.tbl-count strong{color:var(--lime)}
table.adm{width:100%;border-collapse:collapse;font-size:.84rem}
table.adm thead tr{background:var(--surface2)}
table.adm th{padding:11px 16px;text-align:left;font-size:.63rem;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:var(--text3);white-space:nowrap}
table.adm th:first-child{padding-left:24px}table.adm th:last-child{padding-right:24px;text-align:right}
table.adm tbody tr{border-bottom:1px solid var(--border);transition:background var(--tr)}
table.adm tbody tr:last-child{border-bottom:none}
table.adm tbody tr:hover{background:rgba(255,255,255,.025)}
table.adm td{padding:13px 16px;color:var(--text2);vertical-align:middle}
table.adm td:first-child{padding-left:24px}table.adm td:last-child{padding-right:24px;text-align:right}
.td-name{font-weight:600;color:var(--text);font-size:.87rem}
.td-user{font-size:.72rem;color:var(--text3);font-family:monospace;margin-top:2px}
.td-nis{font-size:.75rem;color:var(--text2);font-family:monospace;letter-spacing:.04em}
.kelas-chip{display:inline-flex;padding:2px 8px;border-radius:6px;background:var(--surface2);border:1px solid var(--border2);font-size:.72rem;font-weight:600;color:var(--text3)}
.jk-badge{display:inline-flex;align-items:center;gap:3px;padding:3px 8px;border-radius:100px;font-size:.72rem;font-weight:600}
.jk-l{background:rgba(79,124,255,.1);color:#7b9fff}.jk-p{background:rgba(255,107,185,.1);color:#ff9fd3}
.empty-state{text-align:center;padding:60px 24px}
.empty-icon{font-size:3rem;opacity:.3;margin-bottom:14px}
.empty-state h3{font-family:'Fraunces',serif;font-size:1.1rem;color:var(--text2);margin-bottom:8px}
.empty-state p{font-size:.83rem;color:var(--text3)}

/* ── Form card ── */
.form-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius-lg);overflow:hidden;position:sticky;top:calc(var(--topbar-h) + 20px)}
.form-head{display:flex;align-items:center;justify-content:space-between;padding:18px 24px;border-bottom:1px solid var(--border);background:var(--surface2)}
.form-title{font-family:'Fraunces',serif;font-size:.95rem;font-weight:700;color:var(--text)}
.form-mode-badge{display:inline-flex;padding:3px 9px;border-radius:100px;font-size:.68rem;font-weight:700}
.fmb-add{background:var(--lime-dim);color:var(--lime)}.fmb-edit{background:rgba(245,158,11,.1);color:var(--amber)}
.form-body{padding:22px;max-height:calc(100vh - var(--topbar-h) - 120px);overflow-y:auto}
.fg-mb{margin-bottom:14px}
.flbl2{display:block;font-size:.67rem;font-weight:700;color:var(--text2);letter-spacing:.08em;text-transform:uppercase;margin-bottom:6px}
.flbl2.req::after{content:' *';color:var(--lime)}
.finput2{width:100%;padding:10px 14px;background:var(--bg2);border:1.5px solid var(--border2);border-radius:var(--radius-sm);color:var(--text);font-size:.875rem;font-family:'Outfit',sans-serif;outline:none;transition:all var(--tr)}
.finput2::placeholder{color:var(--text3)}.finput2:focus{border-color:var(--lime);box-shadow:0 0 0 3px rgba(184,245,66,.1)}
select.finput2{cursor:pointer;appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' stroke='%235d6491' stroke-width='1.5' fill='none' stroke-linecap='round'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 12px center;padding-right:34px}
select.finput2 option{background:var(--surface2)}
.hint{font-size:.7rem;color:var(--text3);margin-top:4px}
.form-divider{height:1px;background:var(--border);margin:18px 0}
.form-section-lbl{font-size:.63rem;font-weight:700;letter-spacing:.12em;text-transform:uppercase;color:var(--text3);margin-bottom:12px}
.row2{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.alert-err{background:rgba(255,92,92,.07);border:1px solid rgba(255,92,92,.2);border-radius:var(--radius);padding:14px 16px;margin-bottom:16px;font-size:.82rem;color:#ff9a9a}
.alert-err ul{padding-left:16px;margin-top:6px;display:flex;flex-direction:column;gap:4px}
.btn-row{display:flex;gap:10px;margin-top:18px}
.pw-wrap{position:relative}
.pw-toggle{position:absolute;right:11px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:var(--text3);font-size:.85rem;transition:color var(--tr)}.pw-toggle:hover{color:var(--text)}

/* ── Responsive ── */
@media(max-width:1000px){.split{grid-template-columns:1fr}.form-card{position:static}}
@media(max-width:900px){
  .sidebar{transform:translateX(-100%)}.sidebar.open{transform:translateX(0);box-shadow:0 0 60px rgba(0,0,0,.6)}
  .topbar{left:0}.main{margin-left:0}.ham{display:flex}.content{padding:20px 16px}
  .mini-grid{grid-template-columns:1fr 1fr 1fr}
}
@media(max-width:640px){
  .mini-grid{grid-template-columns:1fr 1fr}
  .hide-sm{display:none}
  .row2{grid-template-columns:1fr}
}
</style>
</head>
<body>

<!-- ── SIDEBAR ── -->
<aside class="sidebar" id="sidebar">
  <a href="<?= BASE_URL ?>/admin/dashboard.php" class="sb-brand">SIPES <span class="bdg">ADMIN</span></a>
  <nav class="sb-nav">
    <div class="nav-lbl">Menu Utama</div>
    <a href="<?= BASE_URL ?>/admin/dashboard.php" class="nav-a"><span class="nav-ico">📊</span> Dashboard</a>
    <a href="<?= BASE_URL ?>/admin/siswa.php"    class="nav-a on"><span class="nav-ico">👨‍🎓</span> Data Siswa</a>
    <a href="<?= BASE_URL ?>/admin/kelas.php"    class="nav-a"><span class="nav-ico">🏫</span> Data Kelas</a>
    <a href="<?= BASE_URL ?>/admin/izin.php"     class="nav-a">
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

<!-- ── TOPBAR ── -->
<div class="topbar">
  <div class="tb-left">
    <button class="ham" id="hamBtn"><span></span><span></span><span></span></button>
    <div>
      <div class="tb-title">Data Siswa</div>
      <div class="breadcrumb"><a href="<?= BASE_URL ?>/admin/dashboard.php">Dashboard</a> › <span>Data Siswa</span></div>
    </div>
  </div>
  <div class="tb-right">
    <div class="tb-count">Total: <strong><?= $total_siswa ?></strong> siswa</div>
  </div>
</div>

<!-- ── MAIN ── -->
<div class="main"><div class="content">

  <!-- Header -->
  <div class="pg-hdr">
    <div><div class="eyebrow">Admin</div><div class="pg-title">Data <em>Siswa</em></div></div>
  </div>

  <!-- Flash -->
  <?php if ($flash): [$ft,$fm] = explode(':',urldecode($flash),2); ?>
  <div class="flash flash-<?= $ft==='ok'?'ok':'err' ?>"><?= $ft==='ok'?'✅':'⚠️' ?> <?= sanitize($fm) ?></div>
  <?php endif; ?>

  <!-- Mini stat cards -->
  <div class="mini-grid">
    <div class="mc">
      <div class="mc-ico mci-blue">👨‍🎓</div>
      <div><div class="mc-num"><?= $total_siswa ?></div><div class="mc-lbl">Total Siswa</div></div>
    </div>
    <div class="mc">
      <div class="mc-ico mci-lime">👦</div>
      <div><div class="mc-num" style="color:var(--blue)"><?= $total_l ?></div><div class="mc-lbl">Laki-laki</div></div>
    </div>
    <div class="mc">
      <div class="mc-ico mci-purple">👧</div>
      <div><div class="mc-num" style="color:var(--purple)"><?= $total_p ?></div><div class="mc-lbl">Perempuan</div></div>
    </div>
  </div>

  <!-- Split layout -->
  <div class="split">

    <!-- LEFT: filter + table -->
    <div>
      <!-- Filter -->
      <div class="filter-card">
        <form method="GET">
          <?php if ($edit_data): ?><input type="hidden" name="edit" value="<?= $edit_data['id'] ?>"><?php endif; ?>
          <div class="filter-row">
            <div class="fg">
              <div class="flbl">Cari Siswa</div>
              <div class="search-wrap">
                <span class="search-ico">🔍</span>
                <input type="text" name="q" class="finput" placeholder="Nama, NIS, atau username…" value="<?= sanitize($f_search) ?>">
              </div>
            </div>
            <div class="fg">
              <div class="flbl">Kelas</div>
              <select name="kelas" class="finput">
                <option value="0">Semua Kelas</option>
                <?php foreach ($kelasList as $kl): ?>
                <option value="<?= $kl['id'] ?>" <?= $f_kelas===$kl['id']?'selected':'' ?>><?= sanitize($kl['nama_kelas']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="fg">
              <div class="flbl">Jenis Kelamin</div>
              <select name="jk" class="finput">
                <option value="">Semua JK</option>
                <option value="L" <?= $f_jk==='L'?'selected':'' ?>>👦 Laki-laki</option>
                <option value="P" <?= $f_jk==='P'?'selected':'' ?>>👧 Perempuan</option>
              </select>
            </div>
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
          <div class="tbl-title">Daftar Siswa</div>
          <div class="tbl-count"><strong><?= count($siswas) ?></strong> data ditemukan</div>
        </div>
        <?php if (empty($siswas)): ?>
        <div class="empty-state">
          <div class="empty-icon">🔍</div>
          <h3>Tidak Ditemukan</h3>
          <p>Tidak ada siswa yang cocok dengan pencarian.</p>
        </div>
        <?php else: ?>
        <div style="overflow-x:auto">
          <table class="adm">
            <thead>
              <tr>
                <th>#</th>
                <th>Nama Siswa</th>
                <th>NIS</th>
                <th class="hide-sm">Kelas</th>
                <th class="hide-sm">JK</th>
                <th class="hide-sm">Email</th>
                <th>Aksi</th>
              </tr>
            </thead>
            <tbody>
            <?php foreach ($siswas as $i => $s): ?>
            <tr>
              <td style="color:var(--text3);font-size:.78rem"><?= $i+1 ?></td>
              <td>
                <div class="td-name"><?= sanitize($s['nama_lengkap']) ?></div>
                <div class="td-user">@<?= sanitize($s['username']) ?></div>
              </td>
              <td><span class="td-nis"><?= sanitize($s['nis']) ?></span></td>
              <td class="hide-sm"><span class="kelas-chip"><?= sanitize($s['nama_kelas']) ?></span></td>
              <td class="hide-sm">
                <span class="jk-badge <?= $s['jenis_kelamin']==='L'?'jk-l':'jk-p' ?>">
                  <?= $s['jenis_kelamin']==='L'?'👦 L':'👧 P' ?>
                </span>
              </td>
              <td class="hide-sm" style="font-size:.78rem;color:var(--text3)">
                <?= $s['email'] ? sanitize($s['email']) : '—' ?>
              </td>
              <td>
                <div style="display:flex;gap:6px;justify-content:flex-end">
                  <a href="?edit=<?= $s['id'] ?>" class="btn btn-sm btn-warn">✏️ Edit</a>
                  <a href="?hapus=<?= $s['id'] ?>" class="btn btn-sm btn-danger"
                     onclick="return confirm('Hapus siswa <?= sanitize($s['nama_lengkap']) ?>? Data izinnya juga akan terhapus.')">🗑️</a>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- RIGHT: Form -->
    <div class="form-card">
      <div class="form-head">
        <div class="form-title"><?= $edit_data ? 'Edit Siswa' : 'Tambah Siswa' ?></div>
        <span class="form-mode-badge <?= $edit_data?'fmb-edit':'fmb-add' ?>">
          <?= $edit_data ? '✏️ Edit Mode' : '➕ Baru' ?>
        </span>
      </div>
      <div class="form-body">

        <?php if (!empty($errors)): ?>
        <div class="alert-err">
          ⚠️ Terjadi kesalahan:
          <ul><?php foreach ($errors as $e): ?><li><?= sanitize($e) ?></li><?php endforeach; ?></ul>
        </div>
        <?php endif; ?>

        <form method="POST">
          <input type="hidden" name="mode" value="<?= $edit_data?'edit':'tambah' ?>">
          <?php if ($edit_data): ?><input type="hidden" name="siswa_id" value="<?= $edit_data['id'] ?>"><?php endif; ?>

          <!-- Info Akun -->
          <div class="form-section-lbl">🔐 Informasi Akun</div>

          <div class="fg-mb">
            <label class="flbl2 req">Nama Lengkap</label>
            <input type="text" name="nama_lengkap" class="finput2"
              placeholder="Nama lengkap siswa"
              value="<?= sanitize($edit_data['nama_lengkap'] ?? $_POST['nama_lengkap'] ?? '') ?>" required>
          </div>

          <div class="row2">
            <div class="fg-mb">
              <label class="flbl2 req">Username</label>
              <input type="text" name="username" class="finput2"
                placeholder="username123"
                value="<?= sanitize($edit_data['username'] ?? $_POST['username'] ?? '') ?>" required>
            </div>
            <div class="fg-mb">
              <label class="flbl2 <?= !$edit_data?'req':'' ?>">Password</label>
              <div class="pw-wrap">
                <input type="password" name="password" class="finput2" id="pwInput"
                  placeholder="<?= $edit_data?'Biarkan kosong':'Min. 6 karakter' ?>"
                  <?= !$edit_data?'required':'' ?>>
                <button type="button" class="pw-toggle" onclick="togglePw()">👁</button>
              </div>
              <?php if ($edit_data): ?><div class="hint">Kosongkan jika tidak ingin mengubah password</div><?php endif; ?>
            </div>
          </div>

          <div class="fg-mb">
            <label class="flbl2">Email</label>
            <input type="email" name="email" class="finput2"
              placeholder="siswa@email.com"
              value="<?= sanitize($edit_data['email'] ?? $_POST['email'] ?? '') ?>">
          </div>

          <div class="form-divider"></div>
          <div class="form-section-lbl">🎓 Data Akademik</div>

          <div class="fg-mb">
            <label class="flbl2 req">NIS</label>
            <input type="text" name="nis" class="finput2"
              placeholder="Nomor Induk Siswa"
              value="<?= sanitize($edit_data['nis'] ?? $_POST['nis'] ?? '') ?>" required>
          </div>

          <div class="fg-mb">
            <label class="flbl2 req">Kelas</label>
            <select name="kelas_id" class="finput2" required>
              <option value="">— Pilih Kelas —</option>
              <?php foreach ($kelasList as $kl): ?>
              <option value="<?= $kl['id'] ?>"
                <?= (($edit_data['kelas_id']??$_POST['kelas_id']??'')==$kl['id'])?'selected':'' ?>>
                <?= sanitize($kl['nama_kelas']) ?>
              </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="row2">
            <div class="fg-mb">
              <label class="flbl2 req">Jenis Kelamin</label>
              <select name="jenis_kelamin" class="finput2" required>
                <option value="">— Pilih —</option>
                <option value="L" <?= (($edit_data['jenis_kelamin']??'')==='L')?'selected':'' ?>>👦 Laki-laki</option>
                <option value="P" <?= (($edit_data['jenis_kelamin']??'')==='P')?'selected':'' ?>>👧 Perempuan</option>
              </select>
            </div>
            <div class="fg-mb">
              <label class="flbl2">No. HP</label>
              <input type="text" name="no_hp" class="finput2"
                placeholder="08xx-xxxx-xxxx"
                value="<?= sanitize($edit_data['no_hp'] ?? '') ?>">
            </div>
          </div>

          <div class="btn-row">
            <button type="submit" class="btn btn-lime" style="flex:1">💾 Simpan Data</button>
            <?php if ($edit_data): ?>
            <a href="?" class="btn btn-ghost">✕ Batal</a>
            <?php endif; ?>
          </div>
        </form>
      </div>
    </div>

  </div><!-- /split -->
</div></div><!-- /content, main -->

<script>
/* ── Sidebar ── */
const sb=document.getElementById('sidebar'),ov=document.getElementById('sbOverlay');
document.getElementById('hamBtn').addEventListener('click',()=>{sb.classList.toggle('open');ov.classList.toggle('show')});
ov.addEventListener('click',()=>{sb.classList.remove('open');ov.classList.remove('show')});

/* ── Password toggle ── */
function togglePw(){
  const i=document.getElementById('pwInput');
  i.type = i.type==='password'?'text':'password';
}

/* ── Auto-scroll to form on edit ── */
<?php if ($edit_data || !empty($errors)): ?>
document.querySelector('.form-card').scrollIntoView({behavior:'smooth',block:'start'});
<?php endif; ?>

/* ── Confirm hapus ── */
document.querySelectorAll('a.btn-danger').forEach(a=>{
  a.addEventListener('click',e=>{
    if(!confirm(a.getAttribute('onclick').replace("return confirm('","").replace("')",""))){
      e.preventDefault();
    }
  });
});
</script>
</body>
</html>