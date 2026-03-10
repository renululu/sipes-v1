<?php
// auth/login.php
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

if (isLoggedIn()) {
    redirectByRole();
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($username) || empty($password)) {
        $error = 'Username / NIS dan password wajib diisi.';
    } else {
        $db   = getDB();
        $user = null;

        // ── 1. Coba login via username (guru / admin) ──
        $stmt = $db->prepare("SELECT * FROM users WHERE username = ? AND aktif = 1");
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();

        // ── 2. Kalau tidak ketemu, coba NIS (khusus siswa) ──
        if (!$user) {
            $stmt2 = $db->prepare("
                SELECT u.* FROM users u
                JOIN siswa s ON s.user_id = u.id
                WHERE s.nis = ? AND u.aktif = 1 AND u.role = 'siswa'
            ");
            $stmt2->bind_param('s', $username);
            $stmt2->execute();
            $user = $stmt2->get_result()->fetch_assoc();
        }

        if ($user && password_verify($password, $user['password'])) {
            session_regenerate_id(true);
            $_SESSION['user_id']  = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['nama']     = $user['nama_lengkap'];
            $_SESSION['role']     = $user['role'];
            logActivity('login', 'User login berhasil');
            redirectByRole();
            // → siswa  : siswa/dashboard.php
            // → guru   : guru/dashboard.php
            // → admin  : admin/dashboard.php
        } else {
            $error = 'Username / NIS atau password salah.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — SIPES</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,700;0,9..144,900;1,9..144,700&family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

    :root {
        --bg:       #0c0f1a;
        --bg2:      #131728;
        --surface:  #1a1f35;
        --surface2: #222841;
        --border:   rgba(255,255,255,.08);
        --border2:  rgba(255,255,255,.14);
        --text:     #f0f2ff;
        --text2:    #9aa0c4;
        --text3:    #5d6491;
        --lime:     #b8f542;
        --lime2:    #96d425;
        --red:      #ff5c5c;
        --radius:   14px;
        --radius-lg: 22px;
        --transition: .25s cubic-bezier(.4,0,.2,1);
    }

    html, body {
        height: 100%;
        font-family: 'Outfit', sans-serif;
        background: var(--bg);
        color: var(--text);
        overflow-x: hidden;
    }

    .page {
        min-height: 100vh;
        display: grid;
        grid-template-columns: 1fr 1fr;
        position: relative;
    }

    /* Left panel */
    .panel-left {
        position: relative;
        background: var(--surface);
        border-right: 1px solid var(--border);
        display: flex; flex-direction: column;
        justify-content: space-between;
        padding: 52px 56px;
        overflow: hidden;
    }
    .panel-left::before {
        content: '';
        position: absolute; inset: 0;
        background:
            radial-gradient(ellipse 70% 60% at 20% 20%, rgba(184,245,66,.07) 0%, transparent 60%),
            radial-gradient(ellipse 60% 50% at 80% 80%, rgba(79,124,255,.08) 0%, transparent 60%);
        pointer-events: none;
    }
    .panel-left::after {
        content: '';
        position: absolute; inset: 0; opacity: .025;
        background-image: url("data:image/svg+xml,%3Csvg viewBox='0 0 256 256' xmlns='http://www.w3.org/2000/svg'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.9' numOctaves='4' stitchTiles='stitch'/%3E%3C/filter%3E%3Crect width='100%25' height='100%25' filter='url(%23n)'/%3E%3C/svg%3E");
        background-size: 200px;
        pointer-events: none;
    }

    .panel-brand {
        position: relative; z-index: 1;
        display: flex; align-items: center; gap: 10px;
        font-family: 'Fraunces', serif; font-size: 1.3rem; font-weight: 900;
        letter-spacing: -.03em; color: var(--text);
        text-decoration: none;
    }
    .panel-brand .badge {
        background: var(--lime); color: #0c0f1a;
        padding: 3px 9px; border-radius: 6px;
        font-family: 'Outfit', sans-serif;
        font-size: .68rem; font-weight: 700; letter-spacing: .08em;
    }

    .panel-hero { position: relative; z-index: 1; }
    .panel-hero .eyebrow {
        display: inline-flex; align-items: center; gap: 8px;
        font-size: .7rem; font-weight: 700; letter-spacing: .14em;
        text-transform: uppercase; color: var(--lime);
        margin-bottom: 20px;
    }
    .panel-hero .eyebrow::before {
        content: ''; display: block; width: 18px; height: 2px;
        background: var(--lime); border-radius: 1px;
    }
    .panel-hero h2 {
        font-family: 'Fraunces', serif;
        font-size: clamp(2rem, 3.5vw, 3rem);
        font-weight: 900; line-height: .95; letter-spacing: -.05em;
        color: var(--text); margin-bottom: 20px;
    }
    .panel-hero h2 em { font-style: italic; color: var(--lime); }
    .panel-hero p {
        font-size: .9rem; color: var(--text2); font-weight: 300;
        line-height: 1.7; max-width: 320px;
    }

    /* Role cards on left panel */
    .role-cards { display: flex; flex-direction: column; gap: 10px; margin-top: 36px; }
    .rc {
        display: flex; align-items: center; gap: 12px;
        background: var(--surface2); border: 1px solid var(--border2);
        border-radius: 12px; padding: 12px 16px;
        animation: slideIn .5s ease both;
    }
    .rc:nth-child(2) { animation-delay: .1s; }
    .rc:nth-child(3) { animation-delay: .2s; }
    @keyframes slideIn {
        from { opacity: 0; transform: translateX(-16px); }
        to   { opacity: 1; transform: translateX(0); }
    }
    .rc-ico { font-size: 1.3rem; flex-shrink: 0; }
    .rc-role { font-size: .8rem; font-weight: 700; color: var(--text); }
    .rc-desc { font-size: .72rem; color: var(--text3); margin-top: 1px; }

    .panel-footer {
        position: relative; z-index: 1;
        font-size: .75rem; color: var(--text3); font-weight: 300;
    }
    .panel-footer a { color: var(--text2); text-decoration: none; }
    .panel-footer a:hover { color: var(--lime); }

    /* Right panel */
    .panel-right {
        display: flex; align-items: center; justify-content: center;
        padding: 48px 40px;
        background: var(--bg);
        position: relative;
    }
    .panel-right::before {
        content: '';
        position: absolute; top: 0; bottom: 0; left: 0; width: 1px;
        background: linear-gradient(var(--border), rgba(184,245,66,.15), var(--border));
    }

    .login-box {
        width: 100%; max-width: 420px;
        animation: riseIn .6s ease both;
    }
    @keyframes riseIn {
        from { opacity: 0; transform: translateY(24px); }
        to   { opacity: 1; transform: translateY(0); }
    }

    .login-box-header { margin-bottom: 32px; }
    .login-box-header .back-link {
        display: inline-flex; align-items: center; gap: 6px;
        font-size: .78rem; color: var(--text3); text-decoration: none;
        margin-bottom: 28px; transition: color var(--transition);
    }
    .login-box-header .back-link:hover { color: var(--lime); }
    .login-box-header h1 {
        font-family: 'Fraunces', serif;
        font-size: 2rem; font-weight: 900; letter-spacing: -.04em;
        color: var(--text); margin-bottom: 6px; line-height: 1;
    }
    .login-box-header h1 em { font-style: italic; color: var(--lime); }
    .login-box-header p { font-size: .875rem; color: var(--text2); font-weight: 300; }

    /* Role tabs */
    .role-tabs { display: flex; gap: 8px; margin-bottom: 8px; }
    .role-tab {
        flex: 1; padding: 9px 10px; border-radius: var(--radius);
        border: 1.5px solid var(--border); background: var(--surface);
        color: var(--text3); font-size: .75rem; font-weight: 600;
        text-align: center; cursor: pointer; transition: all var(--transition);
        letter-spacing: .04em; user-select: none;
    }
    .role-tab:hover { border-color: var(--border2); color: var(--text2); }
    .role-tab.t-siswa.active  { border-color: var(--lime);  color: var(--lime);  background: rgba(184,245,66,.07); }
    .role-tab.t-guru.active   { border-color: #7b9fff;      color: #7b9fff;      background: rgba(79,124,255,.07); }
    .role-tab.t-admin.active  { border-color: #ffaa00;      color: #ffaa00;      background: rgba(255,170,0,.07);  }
    .rtab-hint {
        font-size: .68rem; color: var(--text3); margin-bottom: 20px;
        font-style: italic; min-height: 1em; transition: color var(--transition);
    }

    /* Error alert */
    .alert {
        display: flex; align-items: center; gap: 10px;
        background: rgba(255,92,92,.08); border: 1px solid rgba(255,92,92,.2);
        border-radius: var(--radius); padding: 13px 16px;
        font-size: .84rem; color: #ff9a9a; margin-bottom: 22px;
        animation: shakeIn .4s ease;
    }
    @keyframes shakeIn {
        0%,100% { transform: translateX(0); }
        20%      { transform: translateX(-6px); }
        40%      { transform: translateX(6px); }
        60%      { transform: translateX(-4px); }
        80%      { transform: translateX(4px); }
    }
    .alert-icon { font-size: 1rem; flex-shrink: 0; }

    /* Form */
    .fg { margin-bottom: 18px; }
    .flabel {
        display: block; font-size: .72rem; font-weight: 700;
        color: var(--text2); margin-bottom: 8px;
        letter-spacing: .08em; text-transform: uppercase;
    }
    .flabel-sub {
        font-weight: 400; text-transform: none; letter-spacing: 0;
        color: var(--text3); font-size: .68rem; margin-left: 4px;
    }
    .input-wrap { position: relative; }
    .input-icon {
        position: absolute; left: 15px; top: 50%; transform: translateY(-50%);
        font-size: 1rem; pointer-events: none; z-index: 1;
    }
    .finput {
        width: 100%; padding: 13px 16px 13px 44px;
        background: var(--surface); border: 1.5px solid var(--border2);
        border-radius: var(--radius); color: var(--text);
        font-size: .9rem; font-family: 'Outfit', sans-serif;
        outline: none; transition: all var(--transition);
        -webkit-appearance: none;
    }
    .finput::placeholder { color: var(--text3); }
    .finput:focus {
        border-color: var(--lime);
        box-shadow: 0 0 0 3px rgba(184,245,66,.1);
        background: var(--surface2);
    }

    .pass-toggle {
        position: absolute; right: 14px; top: 50%; transform: translateY(-50%);
        background: none; border: none; cursor: pointer;
        color: var(--text3); font-size: .85rem; padding: 4px;
        transition: color var(--transition); z-index: 1;
    }
    .pass-toggle:hover { color: var(--lime); }

    .btn-submit {
        width: 100%; padding: 15px;
        background: var(--lime); color: #0c0f1a;
        border: none; border-radius: var(--radius);
        font-size: .95rem; font-weight: 700; font-family: 'Outfit', sans-serif;
        cursor: pointer; letter-spacing: .02em;
        transition: all var(--transition);
        box-shadow: 0 0 28px rgba(184,245,66,.2);
        display: flex; align-items: center; justify-content: center; gap: 8px;
        margin-top: 8px;
    }
    .btn-submit:hover {
        background: var(--lime2); transform: translateY(-2px);
        box-shadow: 0 8px 36px rgba(184,245,66,.3);
    }
    .btn-submit:active { transform: translateY(0); }

    /* Demo accordion */
    .demo-hint { margin-top: 24px; border: 1px solid var(--border); border-radius: var(--radius); overflow: hidden; }
    .demo-hint-header {
        display: flex; align-items: center; justify-content: space-between;
        padding: 12px 16px; background: var(--surface);
        cursor: pointer; user-select: none;
        font-size: .78rem; font-weight: 600; color: var(--text2);
        letter-spacing: .04em; transition: background var(--transition);
    }
    .demo-hint-header:hover { background: var(--surface2); }
    .demo-hint-header .dh-left { display: flex; align-items: center; gap: 8px; }
    .demo-hint-header .dh-arrow { font-size: .7rem; transition: transform var(--transition); color: var(--text3); }
    .demo-hint-header.open .dh-arrow { transform: rotate(180deg); }
    .demo-hint-body {
        max-height: 0; overflow: hidden;
        background: var(--bg2);
        transition: max-height .3s ease;
    }
    .demo-hint-body.show { max-height: 260px; border-top: 1px solid var(--border); }
    .demo-hint-body-inner { padding: 10px; }
    .demo-row {
        display: flex; justify-content: space-between; align-items: center;
        padding: 8px 12px; border-radius: 8px; cursor: pointer;
        transition: background var(--transition); margin-bottom: 4px;
        border: 1px solid transparent;
    }
    .demo-row:last-child { margin-bottom: 0; }
    .demo-row:hover { background: var(--surface); border-color: var(--border); }
    .demo-row-left { display: flex; align-items: center; gap: 10px; }
    .drb { padding: 3px 10px; border-radius: 100px; font-size: .68rem; font-weight: 700; letter-spacing: .06em; }
    .drb-admin { background: rgba(255,170,0,.12); color: #ffaa00; }
    .drb-guru  { background: rgba(79,124,255,.12); color: #7b9fff; }
    .drb-siswa { background: rgba(184,245,66,.10); color: var(--lime); }
    .demo-creds { font-size: .78rem; color: var(--text3); font-family: monospace; }
    .demo-fill  { font-size: .7rem; color: var(--text3); }
    .demo-row:hover .demo-fill { color: var(--lime); }

    .back-to-home { text-align: center; margin-top: 20px; font-size: .78rem; color: var(--text3); }
    .back-to-home a { color: var(--text2); text-decoration: none; transition: color var(--transition); }
    .back-to-home a:hover { color: var(--lime); }

    /* Responsive */
    @media (max-width: 860px) {
        .page { grid-template-columns: 1fr; }
        .panel-left { display: none; }
        .panel-right { padding: 40px 24px; min-height: 100vh; align-items: flex-start; padding-top: 60px; }
        .panel-right::before { display: none; }
        .login-box { max-width: 100%; }
        .mobile-logo {
            display: flex; align-items: center; gap: 10px;
            font-family: 'Fraunces', serif; font-size: 1.2rem; font-weight: 900;
            color: var(--text); margin-bottom: 32px; letter-spacing: -.03em;
        }
        .mobile-logo .badge {
            background: var(--lime); color: #0c0f1a;
            padding: 3px 9px; border-radius: 6px;
            font-family: 'Outfit', sans-serif;
            font-size: .68rem; font-weight: 700; letter-spacing: .08em;
        }
    }
    @media (min-width: 861px) { .mobile-logo { display: none; } }
    </style>
</head>
<body>
<div class="page">

    <!-- ══ LEFT PANEL ══ -->
    <div class="panel-left">
        <a href="<?= BASE_URL ?>/views/landing.php" class="panel-brand">
            SIPES <span class="badge">BETA</span>
        </a>

        <div class="panel-hero">
            <div class="eyebrow">Portal SIPES</div>
            <h2>
                Kelola izin<br>siswa dengan<br><em>mudah</em>
            </h2>
            <p>
                Satu portal untuk semua peran — siswa, guru piket, dan admin BK. Proses izin lebih cepat, transparan, dan terdokumentasi.
            </p>
            <div class="role-cards">
                
            </div>
        </div>

        <div class="panel-footer">
            © <?= date('Y') ?> SIPES &nbsp;·&nbsp;
            <a href="<?= BASE_URL ?>/views/landing.php">Halaman Publik</a>
        </div>
    </div>

    <!-- ══ RIGHT PANEL ══ -->
    <div class="panel-right">
        <div class="login-box">

            <div class="mobile-logo">SIPES <span class="badge">BETA</span></div>

            <div class="login-box-header">
                <a href="<?= BASE_URL ?>/views/landing.php" class="back-link">← Kembali ke beranda</a>
                <h1>Selamat <em>datang</em></h1>
                <p>Masuk sebagai siswa (NIS), guru piket, atau admin BK.</p>
            </div>

            <?php if ($error): ?>
            <div class="alert">
                <span class="alert-icon">⚠️</span>
                <?= sanitize($error) ?>
            </div>
            <?php endif; ?>

            <form method="POST" action="" id="loginForm" novalidate>
                <div class="fg">
                    <label class="flabel" for="username">
                        Username / NIS
                        <span class="flabel-sub">(siswa gunakan NIS)</span>
                    </label>
                    <div class="input-wrap">
                        <span class="input-icon">👤</span>
                        <input type="text" name="username" id="username" class="finput"
                            placeholder="Username atau NIS siswa…"
                            value="<?= sanitize($_POST['username'] ?? '') ?>"
                            required autofocus autocomplete="username">
                    </div>
                </div>

                <div class="fg">
                    <label class="flabel" for="password">Password</label>
                    <div class="input-wrap">
                        <span class="input-icon">🔑</span>
                        <input type="password" name="password" id="password" class="finput"
                            placeholder="Masukkan password…"
                            required autocomplete="current-password">
                        <button type="button" class="pass-toggle" id="passToggle" title="Tampilkan password">👁</button>
                    </div>
                </div>

                <button type="submit" class="btn-submit" id="submitBtn">
                    <span>🔐</span> Masuk ke Dashboard
                </button>
            </form>

           

            <div class="back-to-home">
                Bukan staff? <a href="<?= BASE_URL ?>/views/landing.php">Ajukan izin di sini →</a>
            </div>
        </div>
    </div>

</div>

<script>
// ── Show/hide password ──
const passInput  = document.getElementById('password');
const passToggle = document.getElementById('passToggle');
passToggle.addEventListener('click', () => {
    const show = passInput.type === 'password';
    passInput.type = show ? 'text' : 'password';
    passToggle.textContent = show ? '🙈' : '👁';
});

// ── Role tabs autofill ──
document.querySelectorAll('.role-tab').forEach(tab => {
    tab.addEventListener('click', function() {
        document.querySelectorAll('.role-tab').forEach(t => t.classList.remove('active'));
        this.classList.add('active');
        document.getElementById('username').value = this.dataset.user;
        document.getElementById('password').value = this.dataset.pass;
        passInput.type = 'password'; passToggle.textContent = '👁';
        const hints = { 't-siswa': '✓ NIS siswa terisi — klik Masuk untuk login demo', 't-guru': '✓ Username guru terisi — klik Masuk untuk login demo', 't-admin': '✓ Username admin terisi — klik Masuk untuk login demo' };
        const cls = [...this.classList].find(c => c.startsWith('t-'));
        const hint = document.getElementById('rtabHint');
        if (hint && hints[cls]) hint.textContent = hints[cls];
        document.getElementById('username').focus();
    });
});


</script>
</body>
</html>