<?php
// siswa/ajukan_izin.php
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

requireRole('siswa');
$user  = getCurrentUser();
$siswa = getSiswaByUserId($user['id']);

if (!$siswa) die('Data siswa tidak ditemukan. Hubungi admin.');

$errors  = [];
$success = false;
$post    = $_POST; // keep values on error

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $jenis    = $post['jenis_izin']      ?? '';
    $tgl_muli = $post['tanggal_mulai']   ?? '';
    $tgl_sel  = $post['tanggal_selesai'] ?? '';
    $alasan   = trim($post['alasan']     ?? '');

    if (empty($jenis))    $errors[] = 'Jenis izin wajib dipilih.';
    if (empty($tgl_muli)) $errors[] = 'Tanggal mulai wajib diisi.';
    if (empty($tgl_sel))  $errors[] = 'Tanggal selesai wajib diisi.';
    if (empty($alasan))   $errors[] = 'Alasan wajib diisi.';
    if (strlen($alasan) > 500) $errors[] = 'Alasan maksimal 500 karakter.';
    if ($tgl_muli && $tgl_sel && $tgl_sel < $tgl_muli) $errors[] = 'Tanggal selesai tidak boleh sebelum tanggal mulai.';

    $bukti_file = null;
    if (!empty($_FILES['bukti']['name'])) {
        $up = uploadFile($_FILES['bukti']);
        if (isset($up['error'])) {
            $errors[] = $up['error'];
        } else {
            $bukti_file = $up['filename'];
        }
    }

    if (empty($errors)) {
        $db   = getDB();
        $stmt = $db->prepare("INSERT INTO izin (siswa_id, jenis_izin, tanggal_mulai, tanggal_selesai, alasan, bukti_file) VALUES (?,?,?,?,?,?)");
        $stmt->bind_param('isssss', $siswa['id'], $jenis, $tgl_muli, $tgl_sel, $alasan, $bukti_file);
        $stmt->execute();
        logActivity('ajukan_izin', 'Pengajuan izin: ' . $jenis);
        flashMessage('success', 'Izin berhasil diajukan! Menunggu verifikasi guru piket.');
        header('Location: ' . BASE_URL . '/siswa/riwayat.php');
        exit;
    }
}

// Check pending count for topbar
$db        = getDB();
$pendingSt = $db->prepare("SELECT COUNT(*) AS c FROM izin WHERE siswa_id = ? AND status = 'pending'");
$pendingSt->bind_param('i', $siswa['id']);
$pendingSt->execute();
$pendingCount = (int)$pendingSt->get_result()->fetch_assoc()['c'];

$today = date('Y-m-d');
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Ajukan Izin — SIPES</title>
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
.tb-icon{width:36px;height:36px;border-radius:var(--radius-sm);background:var(--surface);border:1px solid var(--border);display:grid;place-items:center;cursor:pointer;font-size:.9rem;transition:all var(--tr);text-decoration:none;color:var(--text2)}
.tb-icon:hover{border-color:var(--border2);color:var(--text)}

/* MAIN */
.main{margin-left:var(--sidebar-w);padding-top:var(--topbar-h);flex:1;min-height:100vh}
.content{padding:32px;max-width:860px}

/* PAGE HEADER */
.page-hdr{margin-bottom:28px}
.eyebrow{font-size:.68rem;font-weight:700;letter-spacing:.14em;text-transform:uppercase;color:var(--lime);display:flex;align-items:center;gap:6px;margin-bottom:6px}
.eyebrow::before{content:'';display:block;width:14px;height:2px;background:var(--lime);border-radius:1px}
.pg-title{font-family:'Fraunces',serif;font-size:1.8rem;font-weight:900;letter-spacing:-.04em;line-height:1;color:var(--text)}
.pg-title em{font-style:italic;color:var(--lime)}
.pg-sub{font-size:.84rem;color:var(--text2);margin-top:6px;font-weight:300}

/* ERROR ALERT */
.alert-error{background:rgba(255,92,92,.07);border:1px solid rgba(255,92,92,.2);border-left:3px solid var(--red);border-radius:var(--radius);padding:14px 18px;margin-bottom:22px;animation:fadeIn .3s ease}
@keyframes fadeIn{from{opacity:0;transform:translateY(-6px)}to{opacity:1;transform:translateY(0)}}
.ae-title{font-size:.8rem;font-weight:700;color:var(--red);margin-bottom:6px;display:flex;align-items:center;gap:7px}
.ae-item{font-size:.8rem;color:#fca5a5;padding:2px 0 2px 14px;position:relative}
.ae-item::before{content:'•';position:absolute;left:4px}

/* FORM CARD */
.form-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius-lg);overflow:hidden;margin-bottom:16px}
.fc-head{padding:18px 24px;border-bottom:1px solid var(--border);background:linear-gradient(to right,var(--surface2),var(--surface));display:flex;align-items:center;gap:10px}
.fc-title{font-family:'Fraunces',serif;font-size:.95rem;font-weight:700;color:var(--text);letter-spacing:-.02em}
.fc-body{padding:24px}

/* JENIS IZIN CARDS */
.jenis-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-bottom:4px}
.jk-card{position:relative;cursor:pointer}
.jk-card input[type=radio]{position:absolute;opacity:0;width:0;height:0}
.jk-inner{
  display:flex;flex-direction:column;align-items:center;justify-content:center;
  gap:8px;padding:16px 10px;border-radius:var(--radius);text-align:center;
  border:1.5px solid var(--border2);background:var(--bg2);
  transition:all var(--tr);cursor:pointer;
}
.jk-card:hover .jk-inner{border-color:var(--border2);background:var(--surface2)}
.jk-card input:checked + .jk-inner{border-color:var(--lime);background:var(--lime-dim);box-shadow:0 0 0 1px var(--lime)}
.jk-ico{font-size:1.6rem;line-height:1}
.jk-lbl{font-size:.78rem;font-weight:600;color:var(--text2);line-height:1.3}
.jk-card input:checked + .jk-inner .jk-lbl{color:var(--lime)}
.jk-check{width:16px;height:16px;border-radius:50%;border:2px solid var(--border2);background:transparent;transition:all var(--tr);flex-shrink:0}
.jk-card input:checked + .jk-inner .jk-check{border-color:var(--lime);background:var(--lime);position:relative}
.jk-card input:checked + .jk-inner .jk-check::after{content:'✓';position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);font-size:.55rem;font-weight:900;color:#0c0f1a}

/* DATE ROW */
.date-row{display:grid;grid-template-columns:1fr 1fr;gap:16px}

/* Field group */
.fg{display:flex;flex-direction:column;gap:6px;margin-bottom:18px}
.fg:last-child{margin-bottom:0}
.flbl{font-size:.7rem;font-weight:700;color:var(--text2);letter-spacing:.07em;text-transform:uppercase;display:flex;align-items:center;gap:6px}
.flbl-req{color:var(--lime);font-size:.65rem}
.flbl-opt{color:var(--text3);font-size:.62rem;font-weight:400;text-transform:none;letter-spacing:0}
.finput{
  padding:11px 14px;background:var(--bg2);border:1.5px solid var(--border2);
  border-radius:var(--radius);color:var(--text);font-size:.875rem;
  font-family:'Outfit',sans-serif;outline:none;transition:all var(--tr);
  width:100%;
}
.finput::placeholder{color:var(--text3)}
.finput:focus{border-color:var(--lime);box-shadow:0 0 0 3px rgba(184,245,66,.08);background:var(--surface)}
.finput::-webkit-calendar-picker-indicator{filter:invert(.4)}
.ftextarea{min-height:110px;resize:vertical;line-height:1.65}
.char-count{font-size:.7rem;color:var(--text3);text-align:right;margin-top:4px}
.char-count.warn{color:var(--amber)}.char-count.over{color:var(--red)}

/* Duration badge */
.durasi-badge{display:inline-flex;align-items:center;gap:6px;padding:5px 12px;border-radius:100px;background:var(--lime-dim);border:1px solid rgba(184,245,66,.2);color:var(--lime);font-size:.78rem;font-weight:700;margin-top:6px;transition:all var(--tr)}
.durasi-badge.hidden{opacity:0;pointer-events:none}

/* File upload */
.file-zone{
  border:1.5px dashed var(--border2);border-radius:var(--radius);
  padding:20px;text-align:center;background:var(--bg2);
  transition:all var(--tr);cursor:pointer;position:relative;
}
.file-zone:hover,.file-zone.drag{border-color:var(--lime);background:var(--lime-dim)}
.file-zone input[type=file]{position:absolute;inset:0;opacity:0;cursor:pointer;width:100%;height:100%}
.fz-ico{font-size:1.8rem;margin-bottom:8px;opacity:.6}
.fz-text{font-size:.82rem;color:var(--text2)}
.fz-hint{font-size:.7rem;color:var(--text3);margin-top:4px}
.file-preview-chip{display:none;align-items:center;gap:8px;padding:9px 14px;background:var(--surface2);border:1px solid var(--border2);border-radius:var(--radius);margin-top:10px}
.file-preview-chip.show{display:flex}
.fpc-ico{font-size:1.1rem;flex-shrink:0}
.fpc-name{font-size:.8rem;color:var(--text);font-weight:500;flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.fpc-size{font-size:.72rem;color:var(--text3);flex-shrink:0}
.fpc-rm{background:none;border:none;color:var(--text3);cursor:pointer;font-size:.85rem;padding:2px 6px;border-radius:5px;transition:all var(--tr)}
.fpc-rm:hover{color:var(--red);background:rgba(255,92,92,.1)}

/* ACTION BUTTONS */
.action-row{display:flex;gap:12px;padding:20px 24px;border-top:1px solid var(--border);background:rgba(255,255,255,.01)}
.btn-submit{
  flex:1;padding:13px 20px;background:var(--lime);color:#0c0f1a;
  border:none;border-radius:var(--radius);font-size:.92rem;font-weight:700;
  font-family:'Outfit',sans-serif;cursor:pointer;transition:all var(--tr);
  display:flex;align-items:center;justify-content:center;gap:8px;
}
.btn-submit:hover{background:var(--lime2);transform:translateY(-1px);box-shadow:0 6px 24px rgba(184,245,66,.25)}
.btn-submit:disabled{background:var(--surface3);color:var(--text3);cursor:not-allowed;transform:none;box-shadow:none}
.btn-cancel{padding:13px 20px;background:var(--surface2);border:1px solid var(--border2);border-radius:var(--radius);color:var(--text2);font-size:.88rem;font-weight:600;font-family:'Outfit',sans-serif;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;transition:all var(--tr)}
.btn-cancel:hover{border-color:var(--text3);color:var(--text)}
@keyframes spin{to{transform:rotate(360deg)}}
.spinner-sm{width:14px;height:14px;border:2px solid rgba(12,15,26,.3);border-top-color:#0c0f1a;border-radius:50%;animation:spin .7s linear infinite}

/* INFO PANEL */
.info-panel{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius-lg);padding:20px 24px}
.ip-title{font-size:.8rem;font-weight:700;color:var(--text2);margin-bottom:12px;display:flex;align-items:center;gap:7px}
.ip-item{display:flex;align-items:flex-start;gap:10px;padding:8px 0;border-bottom:1px solid var(--border);font-size:.8rem;color:var(--text2)}
.ip-item:last-child{border-bottom:none}
.ip-ico{font-size:1rem;flex-shrink:0;margin-top:1px}

/* Responsive */
@media(max-width:900px){
  .sidebar{transform:translateX(-100%)}.sidebar.open{transform:translateX(0);box-shadow:0 0 60px rgba(0,0,0,.6)}
  .topbar{left:0}.main{margin-left:0}.ham{display:flex}.content{padding:20px 16px}
}
@media(max-width:600px){
  .jenis-grid{grid-template-columns:repeat(2,1fr)}
  .date-row{grid-template-columns:1fr}
  .action-row{flex-direction:column}
  .btn-submit,.btn-cancel{width:100%;justify-content:center}
}
</style>
</head>
<body>

<aside class="sidebar" id="sidebar">
  <a href="<?= BASE_URL ?>/siswa/dashboard.php" class="sb-brand">SIPES <span class="bdg">SISWA</span></a>
  <nav class="sb-nav">
    <div class="nav-lbl">Menu</div>
    <a href="<?= BASE_URL ?>/siswa/dashboard.php"  class="nav-a"><span class="nav-ico">📊</span> Dashboard</a>
    <a href="<?= BASE_URL ?>/siswa/ajukan_izin.php" class="nav-a on"><span class="nav-ico">📝</span> Ajukan Izin</a>
    <a href="<?= BASE_URL ?>/siswa/riwayat.php"    class="nav-a"><span class="nav-ico">📋</span> Riwayat Izin</a>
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
      <div class="tb-title">Ajukan Izin</div>
      <div class="breadcrumb">
        <a href="<?= BASE_URL ?>/siswa/dashboard.php">Dashboard</a> ›
        <span>Ajukan Izin</span>
      </div>
    </div>
  </div>
  <div class="tb-right">
    <?php if ($pendingCount > 0): ?>
    <a href="<?= BASE_URL ?>/siswa/riwayat.php?status=pending" class="tb-icon" title="<?= $pendingCount ?> izin pending">
      ⏳<sup style="font-size:.5rem;color:var(--amber);vertical-align:super">●</sup>
    </a>
    <?php endif; ?>
    <a href="<?= BASE_URL ?>/auth/logout.php" class="tb-icon" title="Keluar">🚪</a>
  </div>
</div>

<div class="main"><div class="content">

  <div class="page-hdr">
    <div class="eyebrow">Form Izin</div>
    <div class="pg-title">Ajukan <em>Izin Baru</em></div>
    <div class="pg-sub">Isi form berikut dengan lengkap, izin akan diproses oleh guru piket</div>
  </div>

  <?php if (!empty($errors)): ?>
  <div class="alert-error">
    <div class="ae-title">⚠️ Ada <?= count($errors) ?> kesalahan yang perlu diperbaiki</div>
    <?php foreach ($errors as $e): ?>
    <div class="ae-item"><?= sanitize($e) ?></div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <form method="POST" enctype="multipart/form-data" id="izinForm">

    <!-- Jenis Izin -->
    <div class="form-card">
      <div class="fc-head">
        <span style="font-size:1.1rem">📋</span>
        <div class="fc-title">Jenis Izin</div>
      </div>
      <div class="fc-body">
        <div class="fg">
          <div class="flbl">Pilih jenis izin <span class="flbl-req">*</span></div>
          <div class="jenis-grid">
            <?php
            $jenisOpts = [
              'sakit'              => ['🤒','Sakit',             'Tidak hadir karena kondisi kesehatan'],
              'keperluan_keluarga' => ['👨‍👩‍👧','Keperluan Keluarga','Urusan keluarga yang mendesak'],
              'kegiatan_sekolah'   => ['🏫','Kegiatan Sekolah',  'Lomba, pertandingan, atau acara sekolah'],
              'lainnya'            => ['📌','Lainnya',            'Alasan izin selain kategori di atas'],
            ];
            foreach ($jenisOpts as $val => [$ico, $lbl, $hint]):
              $checked = ($post['jenis_izin'] ?? '') === $val ? 'checked' : '';
            ?>
            <label class="jk-card" title="<?= $hint ?>">
              <input type="radio" name="jenis_izin" value="<?= $val ?>" <?= $checked ?> required>
              <div class="jk-inner">
                <div class="jk-ico"><?= $ico ?></div>
                <div class="jk-lbl"><?= $lbl ?></div>
                <div class="jk-check"></div>
              </div>
            </label>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </div>

    <!-- Tanggal -->
    <div class="form-card">
      <div class="fc-head">
        <span style="font-size:1.1rem">📅</span>
        <div class="fc-title">Periode Izin</div>
      </div>
      <div class="fc-body">
        <div class="date-row">
          <div class="fg" style="margin-bottom:0">
            <label class="flbl" for="tgl_mulai">Tanggal Mulai <span class="flbl-req">*</span></label>
            <input type="date" name="tanggal_mulai" id="tgl_mulai" class="finput"
              value="<?= sanitize($post['tanggal_mulai'] ?? $today) ?>" min="<?= $today ?>" required>
          </div>
          <div class="fg" style="margin-bottom:0">
            <label class="flbl" for="tgl_selesai">Tanggal Selesai <span class="flbl-req">*</span></label>
            <input type="date" name="tanggal_selesai" id="tgl_selesai" class="finput"
              value="<?= sanitize($post['tanggal_selesai'] ?? $today) ?>" min="<?= $today ?>" required>
          </div>
        </div>
        <div id="durasiWrap" style="margin-top:10px">
          <div class="durasi-badge hidden" id="durasiLabel">📅 <span id="durasiText">1 hari</span></div>
        </div>
      </div>
    </div>

    <!-- Alasan & Bukti -->
    <div class="form-card">
      <div class="fc-head">
        <span style="font-size:1.1rem">✍️</span>
        <div class="fc-title">Keterangan & Bukti</div>
      </div>
      <div class="fc-body">
        <div class="fg">
          <label class="flbl" for="alasan">Alasan Izin <span class="flbl-req">*</span></label>
          <textarea name="alasan" id="alasan" class="finput ftextarea"
            placeholder="Jelaskan alasan izinmu dengan jelas…" maxlength="500"
            required><?= sanitize($post['alasan'] ?? '') ?></textarea>
          <div class="char-count" id="charCount">0 / 500 karakter</div>
        </div>

        <div class="fg" style="margin-bottom:0">
          <div class="flbl">
            Bukti Pendukung
            <span class="flbl-opt">(opsional · JPG/PNG/PDF · maks 5MB)</span>
          </div>
          <div class="file-zone" id="fileZone">
            <input type="file" name="bukti" id="buktiInput" accept=".jpg,.jpeg,.png,.pdf">
            <div class="fz-ico">📎</div>
            <div class="fz-text">Klik atau seret file ke sini</div>
            <div class="fz-hint">Surat dokter, surat keterangan, atau foto pendukung</div>
          </div>
          <div class="file-preview-chip" id="fileChip">
            <span class="fpc-ico" id="fpcIco">📄</span>
            <span class="fpc-name" id="fpcName">—</span>
            <span class="fpc-size" id="fpcSize">—</span>
            <button type="button" class="fpc-rm" id="fpcRemove">✕</button>
          </div>
        </div>
      </div>

      <!-- ACTION -->
      <div class="action-row">
        <a href="<?= BASE_URL ?>/siswa/dashboard.php" class="btn-cancel">← Batal</a>
        <button type="submit" class="btn-submit" id="submitBtn">
          <span id="submitTxt">📤 Ajukan Izin</span>
        </button>
      </div>
    </div>

  </form>

  <!-- Info panel -->
  <div class="info-panel">
    <div class="ip-title">ℹ️ Panduan Pengajuan Izin</div>
    <div class="ip-item"><span class="ip-ico">⏱️</span><span>Pengajuan biasanya diproses dalam <strong>1×24 jam</strong> oleh guru piket</span></div>
    <div class="ip-item"><span class="ip-ico">📅</span><span>Ajukan izin <strong>sebelum</strong> tanggal izin jika memungkinkan</span></div>
    <div class="ip-item"><span class="ip-ico">🤒</span><span>Untuk izin sakit, lampirkan surat dokter atau foto kondisi sebagai bukti</span></div>
    <div class="ip-item"><span class="ip-ico">📋</span><span>Pantau status izinmu di halaman <a href="<?= BASE_URL ?>/siswa/riwayat.php" style="color:var(--lime)">Riwayat Izin</a></span></div>
    <div class="ip-item"><span class="ip-ico">❓</span><span>Jika izin ditolak, kamu akan mendapat catatan dari guru. Bisa ajukan ulang jika diperlukan</span></div>
  </div>

</div></div>

<script>
/* Sidebar */
const sb=document.getElementById('sidebar'),ov=document.getElementById('sbOverlay');
document.getElementById('hamBtn').addEventListener('click',()=>{sb.classList.toggle('open');ov.classList.toggle('show')});
ov.addEventListener('click',()=>{sb.classList.remove('open');ov.classList.remove('show')});

/* Durasi counter */
const tglM=document.getElementById('tgl_mulai'),tglS=document.getElementById('tgl_selesai');
const dLabel=document.getElementById('durasiLabel'),dText=document.getElementById('durasiText');

function updateDurasi(){
  if(!tglM.value||!tglS.value){dLabel.classList.add('hidden');return}
  const d1=new Date(tglM.value),d2=new Date(tglS.value);
  if(d2<d1){tglS.value=tglM.value;return updateDurasi()}
  const days=Math.round((d2-d1)/864e5)+1;
  dText.textContent=`${days} hari`;
  dLabel.classList.remove('hidden');
}
tglM.addEventListener('change',()=>{
  if(tglS.value<tglM.value)tglS.value=tglM.value;
  updateDurasi();
});
tglS.addEventListener('change',updateDurasi);
updateDurasi();

/* Char counter */
const alasan=document.getElementById('alasan'),cc=document.getElementById('charCount');
function updateCC(){
  const n=alasan.value.length;
  cc.textContent=`${n} / 500 karakter`;
  cc.className='char-count'+(n>450?' warn':'')+(n>=500?' over':'');
}
alasan.addEventListener('input',updateCC);
updateCC();

/* File upload */
const fileInput=document.getElementById('buktiInput');
const chip=document.getElementById('fileChip');
const fpcName=document.getElementById('fpcName');
const fpcSize=document.getElementById('fpcSize');
const fpcIco=document.getElementById('fpcIco');
const fpcRm=document.getElementById('fpcRemove');

function showChip(file){
  const isPdf=file.name.toLowerCase().endsWith('.pdf');
  fpcIco.textContent=isPdf?'📄':'🖼️';
  fpcName.textContent=file.name;
  fpcSize.textContent=`${(file.size/1024).toFixed(0)} KB`;
  chip.classList.add('show');
}
fileInput.addEventListener('change',()=>{
  if(fileInput.files[0])showChip(fileInput.files[0]);
  else chip.classList.remove('show');
});
fpcRm.addEventListener('click',()=>{
  fileInput.value='';chip.classList.remove('show');
});

/* Drag & drop */
const fz=document.getElementById('fileZone');
['dragenter','dragover'].forEach(e=>fz.addEventListener(e,ev=>{ev.preventDefault();fz.classList.add('drag')}));
['dragleave','drop'].forEach(e=>fz.addEventListener(e,ev=>{ev.preventDefault();fz.classList.remove('drag')}));
fz.addEventListener('drop',ev=>{
  const f=ev.dataTransfer.files[0];
  if(f){const dt=new DataTransfer();dt.items.add(f);fileInput.files=dt.files;showChip(f)}
});

/* Submit loader */
document.getElementById('izinForm').addEventListener('submit',function(){
  const btn=document.getElementById('submitBtn');
  const txt=document.getElementById('submitTxt');
  btn.disabled=true;
  txt.innerHTML='<span class="spinner-sm"></span> Mengajukan…';
});
</script>
</body>
</html>