<?php
// guru/rekap_siswa.php
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

requireRole('guru');
$user = getCurrentUser();
$db   = getDB();

// ── AJAX endpoint ──
if (isset($_GET['ajax']) && isset($_GET['sid'])) {
    header('Content-Type: application/json');
    $sid  = (int)$_GET['sid'];
    $stmt = $db->prepare("
        SELECT jenis_izin, status,
               DATE_FORMAT(tanggal_mulai,  '%d/%m/%Y') AS tgl_mulai,
               DATE_FORMAT(tanggal_selesai,'%d/%m/%Y') AS tgl_selesai,
               keterangan
        FROM izin WHERE siswa_id = ? ORDER BY created_at DESC LIMIT 20
    ");
    $stmt->bind_param('i', $sid);
    $stmt->execute();
    echo json_encode($stmt->get_result()->fetch_all(MYSQLI_ASSOC));
    exit;
}

// ── Filters ──
$f_search = trim($_GET['q'] ?? '');
$f_kelas  = (int)($_GET['kelas'] ?? 0);
$f_jk     = $_GET['jk']   ?? '';
$f_risk   = $_GET['risk'] ?? '';
$sort     = in_array($_GET['sort'] ?? '', ['total','disetujui','ditolak','nama','kelas']) ? $_GET['sort'] : 'total';
$order    = ($_GET['order'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

// ── Data pendukung ──
$kelasList = $db->query("SELECT * FROM kelas ORDER BY tingkat, nama_kelas")->fetch_all(MYSQLI_ASSOC);
$pendingMe = $db->query("SELECT COUNT(*) as c FROM izin i JOIN siswa s ON i.siswa_id=s.id JOIN kelas k ON s.kelas_id=k.id WHERE i.status='pending'")->fetch_assoc()['c'];

// ── Query utama ──
$whereArr = ['1=1']; $params = []; $types = '';
if ($f_search) {
    $whereArr[] = '(u.nama_lengkap LIKE ? OR s.nis LIKE ?)';
    $l = "%$f_search%"; $params[] = $l; $params[] = $l; $types .= 'ss';
}
if ($f_kelas > 0) { $whereArr[] = 's.kelas_id=?'; $params[] = $f_kelas; $types .= 'i'; }
if ($f_jk)        { $whereArr[] = 's.jenis_kelamin=?'; $params[] = $f_jk; $types .= 's'; }

$sortMap = [
    'total'     => 'total',
    'disetujui' => 'disetujui',
    'ditolak'   => 'ditolak',
    'nama'      => 'u.nama_lengkap',
    'kelas'     => 'k.nama_kelas',
];
$sortCol = $sortMap[$sort] ?? 'total';

$sql = "
    SELECT s.id, s.nis, s.jenis_kelamin, s.no_hp,
           u.nama_lengkap,
           k.nama_kelas, k.tingkat,
           COUNT(i.id)               AS total,
           SUM(i.status='disetujui') AS disetujui,
           SUM(i.status='ditolak')   AS ditolak,
           SUM(i.status='pending')   AS pending,
           MAX(i.created_at)         AS last_izin
    FROM siswa s
    JOIN users u  ON s.user_id  = u.id
    JOIN kelas k  ON s.kelas_id = k.id
    LEFT JOIN izin i ON i.siswa_id = s.id
    WHERE " . implode(' AND ', $whereArr) . "
    GROUP BY s.id, s.nis, s.jenis_kelamin, s.no_hp, u.nama_lengkap, k.nama_kelas, k.tingkat
    ORDER BY $sortCol $order
";
$stmt = $db->prepare($sql);
if ($params) $stmt->bind_param($types, ...$params);
$stmt->execute();
$all = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Post-query risk filter
if ($f_risk) {
    $all = array_values(array_filter($all, function($s) use ($f_risk) {
        $t = (int)$s['total'];
        if ($f_risk === 'alert')  return $t >= 5;
        if ($f_risk === 'watch')  return $t >= 3 && $t < 5;
        if ($f_risk === 'normal') return $t < 3;
        return true;
    }));
}

// ── Stats ──
$totalSiswa = count($all);
$totalIzin  = array_sum(array_column($all, 'total'));
$avgIzin    = $totalSiswa > 0 ? round($totalIzin / $totalSiswa, 1) : 0;
$alertCount = count(array_filter($all, fn($s) => (int)$s['total'] >= 5));
$watchCount = count(array_filter($all, fn($s) => (int)$s['total'] >= 3 && (int)$s['total'] < 5));
$maxTotal   = max(array_column($all, 'total') ?: [1]);

// Global stats (all, not filtered)
$totalSiswaDB = $db->query("SELECT COUNT(*) as c FROM siswa")->fetch_assoc()['c'];
$totalIzinAll = $db->query("SELECT COUNT(*) as c FROM izin")->fetch_assoc()['c'];
$okAll        = $db->query("SELECT COUNT(*) as c FROM izin WHERE status='disetujui'")->fetch_assoc()['c'];
$pAll         = $totalIzinAll > 0 ? round(($okAll / $totalIzinAll) * 100) : 0;
$alertAll     = $db->query("SELECT COUNT(DISTINCT siswa_id) as c FROM izin GROUP BY siswa_id HAVING COUNT(*) >= 5")->num_rows;

// Per-kelas breakdown
$kelasBreak = $db->query("
    SELECT k.nama_kelas, COUNT(i.id) as izin, COUNT(DISTINCT s.id) as siswa
    FROM kelas k LEFT JOIN siswa s ON s.kelas_id=k.id LEFT JOIN izin i ON i.siswa_id=s.id
    GROUP BY k.id ORDER BY izin DESC LIMIT 6
")->fetch_all(MYSQLI_ASSOC);
$maxKelas = max(array_column($kelasBreak, 'izin') ?: [1]);

// Jenis breakdown
$jenisBreak = $db->query("SELECT jenis_izin, COUNT(*) as c FROM izin GROUP BY jenis_izin ORDER BY c DESC")->fetch_all(MYSQLI_ASSOC);
$jenisMap   = array_column($jenisBreak, 'c', 'jenis_izin');
$maxJenis   = max(array_values($jenisMap) ?: [1]);

// Trend 7 hari
$trend7 = $db->query("
    SELECT DATE_FORMAT(created_at,'%a') as hari, COUNT(*) as c
    FROM izin WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    GROUP BY DATE(created_at) ORDER BY created_at ASC
")->fetch_all(MYSQLI_ASSOC);

// Sort helper
$extra = '&q='.urlencode($f_search).'&kelas='.$f_kelas.'&jk='.urlencode($f_jk).'&risk='.urlencode($f_risk);
function sLink($col, $cur, $ord, $ex) {
    $no = ($col === $cur && $ord === 'desc') ? 'asc' : 'desc';
    return "?sort=$col&order=$no$ex";
}
function sIcon($col, $cur, $ord) {
    if ($col !== $cur) return '<span class="sort-neutral">↕</span>';
    return $ord === 'desc' ? '<span class="sort-active">↓</span>' : '<span class="sort-active">↑</span>';
}

// Greeting
$jam = (int)date('H');
$greeting = $jam < 11 ? 'Pagi' : ($jam < 15 ? 'Siang' : ($jam < 18 ? 'Sore' : 'Malam'));
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Rekap Siswa — SIPES</title>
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
::-webkit-scrollbar{width:5px;height:5px}
::-webkit-scrollbar-track{background:transparent}
::-webkit-scrollbar-thumb{background:var(--surface3);border-radius:4px}

/* ─── SIDEBAR ─── */
.sidebar{width:var(--sidebar-w);flex-shrink:0;background:var(--surface);border-right:1px solid var(--border);display:flex;flex-direction:column;position:fixed;top:0;left:0;bottom:0;z-index:100;transition:transform var(--tr)}
.sb-brand{height:var(--topbar-h);display:flex;align-items:center;gap:10px;padding:0 20px;border-bottom:1px solid var(--border);font-family:'Fraunces',serif;font-size:1.1rem;font-weight:900;letter-spacing:-.03em;color:var(--text);text-decoration:none;flex-shrink:0}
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
.usr-ava{width:32px;height:32px;border-radius:50%;background:var(--lime-dim);border:1.5px solid rgba(184,245,66,.25);display:grid;place-items:center;font-size:.9rem;flex-shrink:0}
.usr-name{font-size:.8rem;font-weight:600;color:var(--text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.usr-role{font-size:.66rem;color:var(--text3)}
.sb-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.65);z-index:99;backdrop-filter:blur(4px)}
.sb-overlay.show{display:block}

/* ─── TOPBAR ─── */
.topbar{position:fixed;top:0;right:0;left:var(--sidebar-w);height:var(--topbar-h);background:rgba(12,15,26,.85);backdrop-filter:blur(18px);border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;padding:0 32px;z-index:90;transition:left var(--tr)}
.tb-left{display:flex;align-items:center;gap:14px}
.ham{display:none;flex-direction:column;gap:5px;background:none;border:none;cursor:pointer;padding:4px}
.ham span{display:block;width:20px;height:2px;background:var(--text2);border-radius:1px}
.tb-title{font-family:'Fraunces',serif;font-size:1.1rem;font-weight:700;letter-spacing:-.03em;color:var(--text)}
.tb-sub{font-size:.7rem;color:var(--text3);margin-top:1px}
.breadcrumb{display:flex;align-items:center;gap:5px;font-size:.7rem;color:var(--text3)}
.breadcrumb a{color:var(--text3);text-decoration:none;transition:color var(--tr)}.breadcrumb a:hover{color:var(--lime)}
.tb-right{display:flex;align-items:center;gap:10px}
.tb-chip{display:inline-flex;align-items:center;gap:6px;padding:7px 14px;border-radius:var(--radius);font-size:.78rem;font-weight:600;border:1px solid var(--border2);background:var(--surface);color:var(--text2);text-decoration:none;transition:all var(--tr)}
.tb-chip:hover{border-color:var(--lime);color:var(--lime)}
.tb-chip.amber{border-color:rgba(245,158,11,.3);color:var(--amber);background:rgba(245,158,11,.07)}
.tb-chip.lime{background:var(--lime);color:#0c0f1a;border-color:transparent;font-weight:700}
.tb-chip.lime:hover{background:var(--lime2)}
.tb-clock{font-family:'Fraunces',serif;font-size:1rem;font-weight:700;color:var(--text3);letter-spacing:-.02em}

/* ─── MAIN ─── */
.main{margin-left:var(--sidebar-w);padding-top:var(--topbar-h);flex:1;min-height:100vh}
.content{padding:32px;max-width:1380px}

/* ─── PAGE HEADER ─── */
.eyebrow{font-size:.68rem;font-weight:700;letter-spacing:.14em;text-transform:uppercase;color:var(--lime);display:flex;align-items:center;gap:6px;margin-bottom:6px}
.eyebrow::before{content:'';display:block;width:14px;height:2px;background:var(--lime);border-radius:1px}
.pg-title{font-family:'Fraunces',serif;font-size:1.9rem;font-weight:900;letter-spacing:-.04em;line-height:1;color:var(--text)}
.pg-title em{font-style:italic;color:var(--lime)}
.pg-hdr{display:flex;align-items:flex-end;justify-content:space-between;margin-bottom:26px;gap:16px;flex-wrap:wrap}

/* ─── STATS GRID ─── */
.stats-grid{display:grid;grid-template-columns:repeat(5,1fr);gap:14px;margin-bottom:22px}
.sc{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius-lg);padding:18px 20px;transition:all var(--tr)}
.sc:hover{transform:translateY(-2px);box-shadow:var(--shadow)}
.sc-ico{width:38px;height:38px;border-radius:10px;display:grid;place-items:center;font-size:.95rem;margin-bottom:13px}
.sci-b{background:rgba(79,124,255,.12)}.sci-l{background:rgba(184,245,66,.1)}.sci-p{background:rgba(167,139,250,.12)}.sci-a{background:rgba(245,158,11,.12)}.sci-r{background:rgba(255,92,92,.12)}
.sc-num{font-family:'Fraunces',serif;font-size:1.9rem;font-weight:900;letter-spacing:-.06em;color:var(--text);line-height:1;margin-bottom:4px}
.sc-num.lime{color:var(--lime)}.sc-num.red{color:var(--red)}.sc-num.amber{color:var(--amber)}
.sc-lbl{font-size:.71rem;color:var(--text3)}

/* ─── RISK PILLS ─── */
.risk-pills{display:flex;gap:8px;margin-bottom:20px;flex-wrap:wrap}
.rp{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:100px;border:1.5px solid var(--border2);background:var(--surface);color:var(--text2);text-decoration:none;font-size:.8rem;font-weight:500;transition:all var(--tr)}
.rp:hover{border-color:var(--text3);color:var(--text)}
.rp.on{font-weight:700}
.rp-all.on   {border-color:var(--lime);color:var(--lime);background:var(--lime-dim)}
.rp-alert.on {border-color:rgba(255,92,92,.4);color:var(--red);background:rgba(255,92,92,.07)}
.rp-watch.on {border-color:rgba(245,158,11,.4);color:var(--amber);background:rgba(245,158,11,.07)}
.rp-normal.on{border-color:rgba(34,197,94,.4);color:var(--green);background:rgba(34,197,94,.07)}
.rp-n{padding:2px 7px;border-radius:100px;font-size:.65rem;font-weight:700;background:var(--surface3);color:var(--text3)}

/* ─── PAGE GRID ─── */
.page-grid{display:grid;grid-template-columns:1fr 292px;gap:20px;align-items:start}

/* ─── FILTER ─── */
.filter-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius-lg);padding:18px 22px;margin-bottom:16px}
.filter-row{display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end}
.fg{display:flex;flex-direction:column;gap:6px;min-width:110px;flex:1}.fg.auto{flex:none}
.flbl{font-size:.65rem;font-weight:700;color:var(--text2);letter-spacing:.08em;text-transform:uppercase}
.finput{padding:9px 14px;background:var(--bg2);border:1.5px solid var(--border2);border-radius:var(--radius-sm);color:var(--text);font-size:.875rem;font-family:'Outfit',sans-serif;outline:none;transition:all var(--tr)}
.finput::placeholder{color:var(--text3)}.finput:focus{border-color:var(--lime);box-shadow:0 0 0 3px rgba(184,245,66,.1)}
.sw{position:relative}.sw .finput{padding-left:34px}
.sw-ico{position:absolute;left:11px;top:50%;transform:translateY(-50%);pointer-events:none;font-size:.9rem}
select.finput{cursor:pointer;appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' stroke='%235d6491' stroke-width='1.5' fill='none' stroke-linecap='round'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 11px center;padding-right:32px}
select.finput option{background:var(--surface2)}
.btn{display:inline-flex;align-items:center;gap:6px;padding:9px 18px;border-radius:var(--radius);font-size:.82rem;font-weight:700;font-family:'Outfit',sans-serif;cursor:pointer;border:none;transition:all var(--tr);text-decoration:none}
.btn-lime{background:var(--lime);color:#0c0f1a}.btn-lime:hover{background:var(--lime2)}
.btn-ghost{background:var(--surface);border:1px solid var(--border2);color:var(--text2)}.btn-ghost:hover{border-color:var(--lime);color:var(--lime)}

/* ─── TABLE CARD ─── */
.tbl-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius-lg);overflow:hidden}
.tbl-head{display:flex;align-items:center;justify-content:space-between;padding:16px 24px;border-bottom:1px solid var(--border)}
.tbl-title{font-family:'Fraunces',serif;font-size:.95rem;font-weight:700;color:var(--text);display:flex;align-items:center;gap:8px}
.tbl-ct{font-size:.75rem;color:var(--text3)}.tbl-ct strong{color:var(--lime)}

table.adm{width:100%;border-collapse:collapse;font-size:.84rem}
table.adm thead tr{background:var(--surface2)}
table.adm th{padding:10px 14px;text-align:left;font-size:.61rem;font-weight:700;letter-spacing:.09em;text-transform:uppercase;color:var(--text3);white-space:nowrap}
table.adm th:first-child{padding-left:22px}table.adm th:last-child{padding-right:22px}
table.adm th a{color:inherit;text-decoration:none;display:inline-flex;align-items:center;gap:5px;transition:color var(--tr)}
table.adm th a:hover{color:var(--text2)}
.sort-active{color:var(--lime)}.sort-neutral{opacity:.35}
table.adm th.s-on a{color:var(--lime)}
table.adm tbody tr{border-bottom:1px solid var(--border);transition:background var(--tr)}
table.adm tbody tr:last-child{border-bottom:none}
table.adm tbody tr:hover{background:rgba(255,255,255,.025)}
table.adm td{padding:12px 14px;color:var(--text2);vertical-align:middle}
table.adm td:first-child{padding-left:22px}table.adm td:last-child{padding-right:22px}

/* Cell components */
.rnk{width:24px;height:24px;border-radius:6px;display:inline-flex;align-items:center;justify-content:center;font-size:.7rem;font-weight:800;background:var(--surface2);color:var(--text3)}
.rnk.top{background:var(--lime-dim);color:var(--lime)}
.td-name{font-weight:600;color:var(--text);font-size:.87rem}
.td-nis{font-size:.7rem;color:var(--text3);font-family:monospace;letter-spacing:.03em;margin-top:2px}
.kelas-chip{display:inline-flex;padding:3px 9px;border-radius:6px;background:var(--surface2);border:1px solid var(--border2);font-size:.71rem;font-weight:600;color:var(--text3)}
.jk-badge{display:inline-flex;align-items:center;gap:3px;padding:3px 8px;border-radius:100px;font-size:.7rem;font-weight:600}
.jk-l{background:rgba(79,124,255,.1);color:#7b9fff}.jk-p{background:rgba(255,107,185,.1);color:#ff9fd3}

/* Mini bar */
.bar-wrap{display:flex;align-items:center;gap:8px}
.bar-n{font-size:.84rem;font-weight:700;color:var(--text);width:20px;text-align:right;flex-shrink:0}
.bar-track{height:6px;background:var(--surface3);border-radius:3px;overflow:hidden;width:60px}
.bar-fill{height:100%;border-radius:3px;transition:width 1s ease}
.bf-lo{background:linear-gradient(90deg,var(--blue),rgba(79,124,255,.5))}
.bf-mi{background:linear-gradient(90deg,var(--amber),rgba(245,158,11,.5))}
.bf-hi{background:linear-gradient(90deg,var(--red),rgba(255,92,92,.5))}

/* Status chips */
.mini-chips{display:flex;gap:4px;flex-wrap:wrap}
.mc-ok {padding:2px 7px;border-radius:5px;font-size:.67rem;font-weight:700;background:rgba(34,197,94,.1);color:var(--green)}
.mc-x  {padding:2px 7px;border-radius:5px;font-size:.67rem;font-weight:700;background:rgba(255,92,92,.1);color:var(--red)}
.mc-pnd{padding:2px 7px;border-radius:5px;font-size:.67rem;font-weight:700;background:rgba(245,158,11,.1);color:var(--amber)}

/* Risk badge */
.risk-badge{display:inline-flex;align-items:center;gap:4px;padding:4px 10px;border-radius:100px;font-size:.7rem;font-weight:700}
.rb-dot{width:5px;height:5px;border-radius:50%;background:currentColor;flex-shrink:0}
.rb-alert {background:rgba(255,92,92,.1); color:var(--red);  border:1px solid rgba(255,92,92,.2)}
.rb-watch {background:rgba(245,158,11,.1);color:var(--amber);border:1px solid rgba(245,158,11,.2)}
.rb-normal{background:rgba(34,197,94,.1); color:var(--green);border:1px solid rgba(34,197,94,.2)}

/* Expand */
.exp-btn{background:none;border:1px solid var(--border2);border-radius:6px;cursor:pointer;color:var(--text3);font-size:.75rem;width:26px;height:26px;display:grid;place-items:center;transition:all var(--tr)}
.exp-btn:hover{border-color:var(--lime);color:var(--lime)}
.exp-btn.open{background:var(--lime-dim);border-color:var(--lime);color:var(--lime);transform:rotate(90deg)}
.detail-row{display:none}.detail-row.open{display:table-row}
.detail-inner{padding:14px 22px 20px;background:var(--bg2);border-top:1px solid var(--border)}
.det-head{font-size:.63rem;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:var(--text3);margin-bottom:12px;display:flex;align-items:center;gap:8px}
.det-head::after{content:'';flex:1;height:1px;background:var(--border)}
.det-pills{display:flex;gap:8px;flex-wrap:wrap}
.dp{display:inline-flex;align-items:center;gap:10px;background:var(--surface);border:1px solid var(--border2);border-radius:10px;padding:10px 14px;transition:border-color var(--tr)}
.dp:hover{border-color:var(--border2)}
.dp-ico{font-size:1.15rem;flex-shrink:0}
.dp-body{display:flex;flex-direction:column;gap:2px}
.dp-jenis{font-size:.82rem;font-weight:600;color:var(--text2)}
.dp-date{font-size:.72rem;color:var(--text3)}
.dp-ket{font-size:.72rem;color:var(--text3);font-style:italic;margin-top:1px}
.dp-stat{font-size:.72rem;font-weight:700;flex-shrink:0}
.ds-ok{color:var(--green)}.ds-x{color:var(--red)}.ds-pnd{color:var(--amber)}
.det-loading{font-size:.82rem;color:var(--text3);display:flex;align-items:center;gap:8px}
@keyframes spin{to{transform:rotate(360deg)}}
.spinner{width:14px;height:14px;border:2px solid var(--surface3);border-top-color:var(--lime);border-radius:50%;animation:spin .7s linear infinite}

/* ─── RIGHT COLUMN ─── */
.right-col{display:flex;flex-direction:column;gap:16px}
.panel{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius-lg);overflow:hidden}
.ph{padding:16px 20px;border-bottom:1px solid var(--border)}
.ph-title{font-family:'Fraunces',serif;font-size:.88rem;font-weight:700;color:var(--text);letter-spacing:-.02em}
.ph-sub{font-size:.69rem;color:var(--text3);margin-top:2px}
.pb{padding:18px 20px}

/* Donut */
.donut-wrap{position:relative;display:block;width:90px;height:90px;margin:0 auto 14px}
.donut-svg{transform:rotate(-90deg)}
.donut-bg{fill:none;stroke:var(--surface3);stroke-width:10}
.donut-fill{fill:none;stroke:var(--lime);stroke-width:10;stroke-linecap:round;transition:stroke-dashoffset 1.5s ease}
.donut-c{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center}
.donut-pct{font-family:'Fraunces',serif;font-size:1.2rem;font-weight:900;color:var(--lime);line-height:1}
.donut-sub{font-size:.58rem;color:var(--text3);margin-top:1px}
.appr-body{text-align:center;padding:20px}
.appr-text{font-size:.8rem;color:var(--text2);margin-top:4px}
.appr-text strong{color:var(--text)}
.legend{display:flex;justify-content:center;gap:10px;margin-top:12px;flex-wrap:wrap}
.li{display:flex;align-items:center;gap:4px;font-size:.68rem;color:var(--text3)}
.li-dot{width:7px;height:7px;border-radius:2px;flex-shrink:0}

/* Chart rows */
.cr{display:flex;align-items:center;gap:9px;margin-bottom:11px}
.cr:last-child{margin-bottom:0}
.cr-lbl{font-size:.75rem;color:var(--text2);width:76px;flex-shrink:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.cr-track{flex:1;height:7px;background:var(--surface3);border-radius:4px;overflow:hidden}
.cr-fill{height:100%;border-radius:4px;transition:width 1.2s ease}
.cf-lime{background:linear-gradient(90deg,var(--lime),var(--lime2))}
.cf-blue{background:linear-gradient(90deg,var(--blue),rgba(79,124,255,.6))}
.cf-purple{background:linear-gradient(90deg,var(--purple),rgba(167,139,250,.6))}
.cf-amber{background:linear-gradient(90deg,var(--amber),rgba(245,158,11,.6))}
.cf-red{background:linear-gradient(90deg,var(--red),rgba(255,92,92,.6))}
.cf-green{background:linear-gradient(90deg,var(--green),rgba(34,197,94,.6))}
.cr-val{font-size:.74rem;font-weight:700;color:var(--text2);width:22px;text-align:right;flex-shrink:0}

/* Trend bars */
.trend-bars{display:flex;align-items:flex-end;gap:5px;height:60px;padding:0 4px}
.tb-day{flex:1;display:flex;flex-direction:column;align-items:center;gap:3px}
.tb-bar{width:100%;border-radius:3px 3px 0 0;min-height:3px;background:var(--surface3)}
.tb-bar.has{background:linear-gradient(180deg,var(--lime),rgba(184,245,66,.4))}
.tb-lbl{font-size:.58rem;color:var(--text3)}

/* Risk summary */
.rsk-row{margin-bottom:14px}.rsk-row:last-child{margin-bottom:0}
.rsk-top{display:flex;align-items:center;justify-content:space-between;margin-bottom:6px}
.rsk-num{font-family:'Fraunces',serif;font-size:1.1rem;font-weight:900;color:var(--text)}

/* Alert panel */
.alert-panel{background:rgba(255,92,92,.07);border:1px solid rgba(255,92,92,.15);border-radius:var(--radius-lg);padding:16px 20px;margin-bottom:16px}
.ap-head{display:flex;align-items:center;gap:8px;margin-bottom:10px}
.ap-title{font-size:.82rem;font-weight:700;color:var(--red)}
.ap-list{display:flex;flex-direction:column;gap:6px}
.ap-item{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:8px 12px;background:rgba(255,255,255,.02);border:1px solid rgba(255,92,92,.1);border-radius:8px;font-size:.8rem}
.ap-name{font-weight:600;color:var(--text)}
.ap-kelas{font-size:.72rem;color:var(--text3)}
.ap-count{display:inline-flex;padding:2px 9px;border-radius:100px;background:rgba(255,92,92,.12);color:var(--red);font-size:.72rem;font-weight:700;flex-shrink:0}

/* Empty */
.empty-state{text-align:center;padding:60px 24px}
.empty-icon{font-size:3rem;opacity:.3;margin-bottom:14px}
.empty-state h3{font-family:'Fraunces',serif;font-size:1.1rem;color:var(--text2);margin-bottom:6px}
.empty-state p{font-size:.82rem;color:var(--text3)}

/* Responsive */
@media(max-width:1100px){.page-grid{grid-template-columns:1fr}.right-col{display:grid;grid-template-columns:1fr 1fr}}
@media(max-width:900px){
  .sidebar{transform:translateX(-100%)}.sidebar.open{transform:translateX(0);box-shadow:0 0 60px rgba(0,0,0,.6)}
  .topbar{left:0}.main{margin-left:0}.ham{display:flex}.content{padding:20px 16px}
  .stats-grid{grid-template-columns:repeat(3,1fr)}.right-col{grid-template-columns:1fr}
}
@media(max-width:600px){
  .stats-grid{grid-template-columns:1fr 1fr}
  .hide-sm{display:none}
}
</style>
</head>
<body>

<!-- ── SIDEBAR ── -->
<aside class="sidebar" id="sidebar">
  <a href="<?= BASE_URL ?>/guru/dashboard.php" class="sb-brand">SIPES <span class="bdg">GURU</span></a>
  <nav class="sb-nav">
    <div class="nav-lbl">Menu</div>
    <a href="<?= BASE_URL ?>/guru/dashboard.php"    class="nav-a"><span class="nav-ico">📊</span> Dashboard</a>
    <a href="<?= BASE_URL ?>/guru/daftar_izin.php"  class="nav-a">
      <span class="nav-ico">📋</span> Daftar Izin
      <?php if ($pendingMe > 0): ?><span class="nav-bdg"><?= $pendingMe ?></span><?php endif; ?>
    </a>
    <a href="<?= BASE_URL ?>/guru/riwayat.php" class="nav-a"><span class="nav-ico">📁</span> Riwayat</a>
    <div class="nav-lbl">Laporan</div>
    <a href="<?= BASE_URL ?>/guru/laporan.php"       class="nav-a"><span class="nav-ico">📈</span> Laporan Bulanan</a>
    <a href="<?= BASE_URL ?>/guru/rekap_siswa.php"   class="nav-a on"><span class="nav-ico">👥</span> Rekap Siswa</a>
    <div class="nav-lbl">Akun</div>
    <a href="<?= BASE_URL ?>/auth/logout.php" class="nav-a"><span class="nav-ico">🚪</span> Keluar</a>
  </nav>
  <div class="sb-foot">
    <div class="usr-card">
      <div class="usr-ava">👤</div>
      <div>
        <div class="usr-name"><?= sanitize($_SESSION['nama'] ?? 'Guru') ?></div>
        <div class="usr-role">Guru / Wali Kelas</div>
      </div>
    </div>
  </div>
</aside>
<div class="sb-overlay" id="sbOverlay"></div>

<!-- ── TOPBAR ── -->
<div class="topbar">
  <div class="tb-left">
    <button class="ham" id="hamBtn"><span></span><span></span><span></span></button>
    <div>
      <div class="tb-title">Rekap Siswa</div>
      <div class="breadcrumb">
        <a href="<?= BASE_URL ?>/guru/dashboard.php">Dashboard</a> ›
        <span>Rekap Siswa</span>
      </div>
    </div>
  </div>
  <div class="tb-right">
    <?php if ($pendingMe > 0): ?>
    <a href="<?= BASE_URL ?>/guru/daftar_izin.php?status=pending" class="tb-chip amber">⏳ <?= $pendingMe ?> Pending</a>
    <?php endif; ?>
    <div class="tb-clock" id="clock">--:--</div>
  </div>
</div>

<!-- ── CONTENT ── -->
<div class="main"><div class="content">

  <div class="pg-hdr">
    <div>
      <div class="eyebrow">Selamat <?= $greeting ?>, <?= sanitize(explode(' ', $user['nama_lengkap'])[0]) ?></div>
      <div class="pg-title">Rekap <em>Siswa</em></div>
    </div>
  </div>

  <!-- ── Summary Cards ── -->
  <div class="stats-grid">
    <div class="sc">
      <div class="sc-ico sci-b">👥</div>
      <div class="sc-num"><?= $totalSiswa ?></div>
      <div class="sc-lbl">Siswa<?= ($f_kelas||$f_jk||$f_risk||$f_search) ? ' (filter)' : '' ?></div>
    </div>
    <div class="sc">
      <div class="sc-ico sci-l">📋</div>
      <div class="sc-num lime"><?= $totalIzin ?></div>
      <div class="sc-lbl">Total Izin (filter)</div>
    </div>
    <div class="sc">
      <div class="sc-ico sci-p">📊</div>
      <div class="sc-num"><?= $avgIzin ?></div>
      <div class="sc-lbl">Rata-rata / Siswa</div>
    </div>
    <div class="sc">
      <div class="sc-ico sci-a">🟡</div>
      <div class="sc-num amber"><?= $watchCount ?></div>
      <div class="sc-lbl">Perlu Dipantau (3–4×)</div>
    </div>
    <div class="sc">
      <div class="sc-ico sci-r">🔴</div>
      <div class="sc-num red"><?= $alertCount ?></div>
      <div class="sc-lbl">Perlu Perhatian (≥5×)</div>
    </div>
  </div>

  <!-- ── Alert: siswa perlu perhatian ── -->
  <?php
  $alertStudents = array_filter($all, fn($s) => (int)$s['total'] >= 5);
  if (!empty($alertStudents) && !$f_risk):
  ?>
  <div class="alert-panel">
    <div class="ap-head">
      <span style="font-size:1.1rem">🚨</span>
      <div class="ap-title">Siswa Perlu Perhatian — <?= count($alertStudents) ?> siswa dengan ≥5 kali izin</div>
    </div>
    <div class="ap-list">
      <?php foreach (array_slice($alertStudents, 0, 4) as $as): ?>
      <div class="ap-item">
        <div>
          <div class="ap-name"><?= sanitize($as['nama_lengkap']) ?></div>
          <div class="ap-kelas"><?= sanitize($as['nama_kelas']) ?> · <?= sanitize($as['nis']) ?></div>
        </div>
        <span class="ap-count"><?= $as['total'] ?>× izin</span>
      </div>
      <?php endforeach; ?>
      <?php if (count($alertStudents) > 4): ?>
      <a href="?risk=alert" style="font-size:.78rem;color:var(--red);text-decoration:none;padding:6px 12px;text-align:center;opacity:.8">+<?= count($alertStudents)-4 ?> lainnya →</a>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>

  <!-- ── Risk Filter Pills ── -->
  <div class="risk-pills">
    <?php
    $rps = [
      [''      ,'rp-all',   '📋','Semua',          $totalSiswa],
      ['alert' ,'rp-alert', '🔴','Perlu Perhatian', $alertCount],
      ['watch' ,'rp-watch', '🟡','Perlu Dipantau',  $watchCount],
      ['normal','rp-normal','🟢','Normal',           $totalSiswa - $alertCount - $watchCount],
    ];
    foreach ($rps as [$rv,$rc,$ri,$rl,$rct]):
    ?>
    <a href="?risk=<?= $rv ?>&q=<?= urlencode($f_search) ?>&kelas=<?= $f_kelas ?>&jk=<?= urlencode($f_jk) ?>&sort=<?= $sort ?>&order=<?= $order ?>"
       class="rp <?= $rc ?> <?= $f_risk===$rv?'on':'' ?>">
      <?= $ri ?> <?= $rl ?> <span class="rp-n"><?= max(0,$rct) ?></span>
    </a>
    <?php endforeach; ?>
  </div>

  <!-- ── Page Grid ── -->
  <div class="page-grid">

    <!-- LEFT -->
    <div>
      <!-- Filter Bar -->
      <div class="filter-card">
        <form method="GET">
          <input type="hidden" name="risk"  value="<?= sanitize($f_risk) ?>">
          <input type="hidden" name="sort"  value="<?= sanitize($sort) ?>">
          <input type="hidden" name="order" value="<?= sanitize($order) ?>">
          <div class="filter-row">
            <div class="fg">
              <div class="flbl">Cari Siswa</div>
              <div class="sw">
                <span class="sw-ico">🔍</span>
                <input type="text" name="q" id="liveSearch" class="finput" placeholder="Nama atau NIS…" value="<?= sanitize($f_search) ?>">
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
                <option value="">Semua</option>
                <option value="L" <?= $f_jk==='L'?'selected':'' ?>>👦 Laki-laki</option>
                <option value="P" <?= $f_jk==='P'?'selected':'' ?>>👧 Perempuan</option>
              </select>
            </div>
            <div class="fg auto" style="flex-direction:row;gap:8px;align-self:flex-end">
              <button type="submit" class="btn btn-lime">Cari</button>
              <a href="?" class="btn btn-ghost">Reset</a>
            </div>
          </div>
        </form>
      </div>

      <!-- Table -->
      <div class="tbl-card">
        <div class="tbl-head">
          <div class="tbl-title">
            Data Rekap
            <?php if ($f_risk === 'alert'): ?>
            <span class="risk-badge rb-alert"><span class="rb-dot"></span>Perlu Perhatian</span>
            <?php elseif ($f_risk === 'watch'): ?>
            <span class="risk-badge rb-watch"><span class="rb-dot"></span>Perlu Dipantau</span>
            <?php elseif ($f_risk === 'normal'): ?>
            <span class="risk-badge rb-normal"><span class="rb-dot"></span>Normal</span>
            <?php endif; ?>
          </div>
          <div class="tbl-ct"><strong><?= count($all) ?></strong> siswa</div>
        </div>

        <?php if (empty($all)): ?>
        <div class="empty-state">
          <div class="empty-icon">🔍</div>
          <h3>Tidak Ditemukan</h3>
          <p>Tidak ada siswa yang cocok dengan filter yang digunakan.</p>
        </div>
        <?php else: ?>
        <div style="overflow-x:auto">
          <table class="adm" id="mainTable">
            <thead><tr>
              <th style="width:36px">#</th>
              <th class="<?= $sort==='nama'?'s-on':'' ?>">
                <a href="<?= sLink('nama',$sort,$order,$extra) ?>">Siswa <?= sIcon('nama',$sort,$order) ?></a>
              </th>
              <th class="hide-sm <?= $sort==='kelas'?'s-on':'' ?>">
                <a href="<?= sLink('kelas',$sort,$order,$extra) ?>">Kelas <?= sIcon('kelas',$sort,$order) ?></a>
              </th>
              <th class="hide-sm">JK</th>
              <th class="<?= $sort==='total'?'s-on':'' ?>">
                <a href="<?= sLink('total',$sort,$order,$extra) ?>">Total <?= sIcon('total',$sort,$order) ?></a>
              </th>
              <th class="hide-sm <?= $sort==='disetujui'?'s-on':'' ?>">
                <a href="<?= sLink('disetujui',$sort,$order,$extra) ?>">Status <?= sIcon('disetujui',$sort,$order) ?></a>
              </th>
              <th class="hide-sm">Terakhir Izin</th>
              <th>Indikator</th>
              <th style="width:36px"></th>
            </tr></thead>
            <tbody>
            <?php foreach ($all as $idx => $s):
              $total  = (int)$s['total'];
              $pct    = $maxTotal > 0 ? round(($total/$maxTotal)*100) : 0;
              $barCls = $total >= 5 ? 'bf-hi' : ($total >= 3 ? 'bf-mi' : 'bf-lo');
              if ($total >= 5)     [$rCls,$rLbl] = ['rb-alert','Perhatian'];
              elseif ($total >= 3) [$rCls,$rLbl] = ['rb-watch','Pantau'];
              else                 [$rCls,$rLbl] = ['rb-normal','Normal'];
              $isTop = $idx < 3 && $total > 0 && $sort === 'total';
            ?>
            <tr id="row-<?= $s['id'] ?>" class="<?= $total>=5?'row-alert':'' ?>">
              <td><span class="rnk <?= $isTop?'top':'' ?>"><?= $idx+1 ?></span></td>
              <td>
                <div class="td-name"><?= sanitize($s['nama_lengkap']) ?></div>
                <div class="td-nis"><?= sanitize($s['nis']) ?></div>
              </td>
              <td class="hide-sm">
                <span class="kelas-chip"><?= sanitize($s['nama_kelas']) ?></span>
              </td>
              <td class="hide-sm">
                <span class="jk-badge <?= $s['jenis_kelamin']==='L'?'jk-l':'jk-p' ?>">
                  <?= $s['jenis_kelamin']==='L'?'👦':'👧' ?>
                </span>
              </td>
              <td>
                <div class="bar-wrap">
                  <span class="bar-n"><?= $total ?></span>
                  <div class="bar-track"><div class="bar-fill <?= $barCls ?>" style="width:<?= $pct ?>%"></div></div>
                </div>
              </td>
              <td class="hide-sm">
                <?php if ($total > 0): ?>
                <div class="mini-chips">
                  <?php if ($s['disetujui']>0): ?><span class="mc-ok">✓ <?= $s['disetujui'] ?></span><?php endif; ?>
                  <?php if ($s['ditolak']>0):   ?><span class="mc-x">✕ <?= $s['ditolak'] ?></span><?php endif; ?>
                  <?php if ($s['pending']>0):    ?><span class="mc-pnd">⏳ <?= $s['pending'] ?></span><?php endif; ?>
                </div>
                <?php else: ?>
                <span style="font-size:.74rem;color:var(--text3)">Belum pernah izin</span>
                <?php endif; ?>
              </td>
              <td class="hide-sm">
                <span style="font-size:.74rem;color:var(--text3)">
                  <?= $s['last_izin'] ? date('d/m/Y', strtotime($s['last_izin'])) : '—' ?>
                </span>
              </td>
              <td>
                <span class="risk-badge <?= $rCls ?>"><span class="rb-dot"></span><?= $rLbl ?></span>
              </td>
              <td>
                <?php if ($total > 0): ?>
                <button class="exp-btn" id="btn-<?= $s['id'] ?>"
                        onclick="toggleDetail(<?= $s['id'] ?>)" title="Lihat riwayat">▶</button>
                <?php else: ?>
                <span style="font-size:.74rem;color:var(--border2)">—</span>
                <?php endif; ?>
              </td>
            </tr>
            <!-- Detail row -->
            <tr class="detail-row" id="detail-<?= $s['id'] ?>">
              <td colspan="9">
                <div class="detail-inner" id="din-<?= $s['id'] ?>">
                  <div class="det-head">Memuat riwayat</div>
                  <div class="det-loading"><div class="spinner"></div> Mengambil data…</div>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php endif; ?>
      </div>
    </div><!-- /left -->

    <!-- RIGHT -->
    <div class="right-col">

      <!-- Donut approval rate -->
      <?php $r=34; $circ=2*M_PI*$r; $offset=$circ-($pAll/100)*$circ; ?>
      <div class="panel">
        <div class="ph"><div class="ph-title">Tingkat Persetujuan</div><div class="ph-sub">Keseluruhan sistem</div></div>
        <div class="appr-body">
          <div class="donut-wrap">
            <svg class="donut-svg" width="90" height="90" viewBox="0 0 90 90">
              <circle class="donut-bg"   cx="45" cy="45" r="<?= $r ?>"/>
              <circle class="donut-fill" cx="45" cy="45" r="<?= $r ?>"
                stroke-dasharray="<?= round($circ,2) ?>"
                stroke-dashoffset="<?= round($offset,2) ?>"/>
            </svg>
            <div class="donut-c">
              <div class="donut-pct"><?= $pAll ?>%</div>
              <div class="donut-sub">approval</div>
            </div>
          </div>
          <div class="appr-text"><strong><?= $okAll ?></strong> dari <strong><?= $totalIzinAll ?></strong> disetujui</div>
          <div class="legend">
            <div class="li"><div class="li-dot" style="background:var(--green)"></div>Disetujui</div>
            <div class="li"><div class="li-dot" style="background:var(--amber)"></div>Pending</div>
            <div class="li"><div class="li-dot" style="background:var(--red)"></div>Ditolak</div>
          </div>
        </div>
      </div>

      <!-- Trend 7 hari -->
      <?php if (!empty($trend7)): ?>
      <div class="panel">
        <div class="ph"><div class="ph-title">Trend 7 Hari Terakhir</div><div class="ph-sub">Jumlah pengajuan per hari</div></div>
        <div class="pb">
          <?php $maxTr = max(array_column($trend7,'c') ?: [1]); ?>
          <div class="trend-bars">
            <?php foreach ($trend7 as $tr):
              $th = $maxTr > 0 ? max(5, round(($tr['c']/$maxTr)*56)) : 5;
            ?>
            <div class="tb-day">
              <div class="tb-bar has" style="height:<?= $th ?>px" title="<?= $tr['hari'] ?>: <?= $tr['c'] ?>×"></div>
              <div class="tb-lbl"><?= $tr['hari'] ?></div>
            </div>
            <?php endforeach; ?>
            <?php if (count($trend7) < 7):
              for ($i=0;$i<7-count($trend7);$i++): ?>
              <div class="tb-day"><div class="tb-bar" style="height:5px"></div><div class="tb-lbl">·</div></div>
            <?php endfor; endif; ?>
          </div>
        </div>
      </div>
      <?php endif; ?>

      <!-- Per kelas -->
      <?php if (!empty($kelasBreak)): ?>
      <div class="panel">
        <div class="ph"><div class="ph-title">Izin per Kelas</div><div class="ph-sub">Top 6</div></div>
        <div class="pb">
          <?php
          $cfArr = ['cf-lime','cf-blue','cf-purple','cf-amber','cf-red','cf-green'];
          foreach ($kelasBreak as $ki => $kb):
            $w = $maxKelas > 0 ? round(($kb['izin']/$maxKelas)*100) : 0;
          ?>
          <div class="cr">
            <div class="cr-lbl" title="<?= sanitize($kb['nama_kelas']) ?>"><?= sanitize($kb['nama_kelas']) ?></div>
            <div class="cr-track"><div class="cr-fill <?= $cfArr[$ki%6] ?>" style="width:<?= $w ?>%"></div></div>
            <div class="cr-val"><?= $kb['izin'] ?></div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>

      <!-- Jenis izin -->
      <div class="panel">
        <div class="ph"><div class="ph-title">Jenis Izin</div><div class="ph-sub">Distribusi semua pengajuan</div></div>
        <div class="pb">
          <?php
          $jDef = [
            'sakit'              => ['🤒','Sakit',         'cf-red'],
            'keperluan_keluarga' => ['👨‍👩‍👧','Kep. Keluarga',  'cf-blue'],
            'kegiatan_sekolah'   => ['🏫','Keg. Sekolah',  'cf-lime'],
            'lainnya'            => ['📌','Lainnya',        'cf-purple'],
          ];
          foreach ($jDef as $key => [$ji,$jl,$jcf]):
            $val = $jenisMap[$key] ?? 0;
            $w   = $maxJenis > 0 ? round(($val/$maxJenis)*100) : 0;
          ?>
          <div class="cr">
            <div class="cr-lbl"><?= $ji ?> <?= $jl ?></div>
            <div class="cr-track"><div class="cr-fill <?= $jcf ?>" style="width:<?= $w ?>%"></div></div>
            <div class="cr-val"><?= $val ?></div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Risk summary -->
      <div class="panel">
        <div class="ph"><div class="ph-title">Ringkasan Risiko</div><div class="ph-sub">Seluruh siswa di sekolah</div></div>
        <div class="pb">
          <?php
          $rskRows = [
            ['rb-alert','Perlu Perhatian','≥ 5× izin', $alertAll,                               'cf-red'],
            ['rb-watch','Perlu Dipantau', '3–4× izin', $watchCount,                             'cf-amber'],
            ['rb-normal','Normal',        '0–2× izin', $totalSiswaDB - $alertAll - $watchCount, 'cf-green'],
          ];
          foreach ($rskRows as [$rc,$rl,$rs,$rct,$rfc]):
            $rct = max(0,$rct);
            $rw  = $totalSiswaDB > 0 ? round(($rct/$totalSiswaDB)*100) : 0;
          ?>
          <div class="rsk-row">
            <div class="rsk-top">
              <div style="display:flex;align-items:center;gap:7px">
                <span class="risk-badge <?= $rc ?>"><span class="rb-dot"></span><?= $rl ?></span>
                <span style="font-size:.69rem;color:var(--text3)"><?= $rs ?></span>
              </div>
              <span class="rsk-num"><?= $rct ?></span>
            </div>
            <div class="cr-track" style="height:5px">
              <div class="cr-fill <?= $rfc ?>" style="width:<?= $rw ?>%"></div>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>

    </div><!-- /right-col -->
  </div><!-- /page-grid -->
</div></div>

<script>
/* Sidebar */
const sb=document.getElementById('sidebar'),ov=document.getElementById('sbOverlay');
document.getElementById('hamBtn').addEventListener('click',()=>{sb.classList.toggle('open');ov.classList.toggle('show')});
ov.addEventListener('click',()=>{sb.classList.remove('open');ov.classList.remove('show')});

/* Clock */
function tick(){const el=document.getElementById('clock');if(el)el.textContent=new Date().toLocaleTimeString('id-ID',{hour:'2-digit',minute:'2-digit'})}
tick();setInterval(tick,1000);

/* Animate bars */
document.querySelectorAll('.bar-fill,.cr-fill').forEach(el=>{
  const w=el.style.width; el.style.width='0';
  requestAnimationFrame(()=>setTimeout(()=>{el.style.width=w},80));
});

/* Live search (instant client-side filter) */
document.getElementById('liveSearch').addEventListener('input',function(){
  const v=this.value.toLowerCase();
  document.querySelectorAll('#mainTable tbody tr:not(.detail-row)').forEach(tr=>{
    const n=tr.querySelector('.td-name')?.textContent.toLowerCase()||'';
    const i=tr.querySelector('.td-nis')?.textContent.toLowerCase()||'';
    const show=!v||n.includes(v)||i.includes(v);
    tr.style.display=show?'':'none';
    const id=tr.id.replace('row-','');
    const dr=document.getElementById('detail-'+id);
    if(dr)dr.style.display=show?'':'none';
  });
});

/* Expand / collapse detail rows */
function toggleDetail(sid){
  const dr  = document.getElementById('detail-'+sid);
  const din = document.getElementById('din-'+sid);
  const btn = document.getElementById('btn-'+sid);
  const isOpen = dr.classList.contains('open');

  // Close all
  document.querySelectorAll('.detail-row.open').forEach(r=>r.classList.remove('open'));
  document.querySelectorAll('.exp-btn.open').forEach(b=>b.classList.remove('open'));

  if(!isOpen){
    dr.classList.add('open');
    btn.classList.add('open');
    if(din.dataset.loaded) return;

    din.innerHTML='<div class="det-head">Riwayat Izin</div><div class="det-loading"><div class="spinner"></div> Mengambil data…</div>';

    fetch('<?= BASE_URL ?>/guru/rekap_siswa.php?ajax=1&sid='+sid)
      .then(r=>r.json())
      .then(data=>{
        din.dataset.loaded='1';
        if(!data.length){
          din.innerHTML='<div class="det-head">Riwayat Izin</div><p style="font-size:.82rem;color:var(--text3)">Tidak ada riwayat izin.</p>';
          return;
        }
        const jMap={sakit:'🤒',keperluan_keluarga:'👨‍👩‍👧',kegiatan_sekolah:'🏫',lainnya:'📌'};
        const jLbl={sakit:'Sakit',keperluan_keluarga:'Keperluan Keluarga',kegiatan_sekolah:'Kegiatan Sekolah',lainnya:'Lainnya'};
        const sMap={
          pending   :['ds-pnd','⏳ Menunggu'],
          disetujui :['ds-ok', '✅ Disetujui'],
          ditolak   :['ds-x',  '❌ Ditolak']
        };
        let html=`<div class="det-head">Riwayat Izin — ${data.length} record</div><div class="det-pills">`;
        data.forEach(d=>{
          const ico=jMap[d.jenis_izin]||'📌';
          const lbl=jLbl[d.jenis_izin]||d.jenis_izin;
          const[sc,sl]=sMap[d.status]||['ds-pnd','⏳ Menunggu'];
          const range=d.tgl_mulai===d.tgl_selesai?d.tgl_mulai:`${d.tgl_mulai} – ${d.tgl_selesai}`;
          const ket=d.keterangan?`<div class="dp-ket">"${d.keterangan}"</div>`:'';
          html+=`<div class="dp">
            <div class="dp-ico">${ico}</div>
            <div class="dp-body">
              <div class="dp-jenis">${lbl}</div>
              <div class="dp-date">${range}</div>
              ${ket}
            </div>
            <span class="dp-stat ${sc}">${sl}</span>
          </div>`;
        });
        html+='</div>';
        din.innerHTML=html;
      })
      .catch(()=>{
        din.innerHTML='<div class="det-head" style="color:var(--red)">Gagal memuat data. Coba lagi.</div>';
      });
  }
}
</script>
</body>
</html>