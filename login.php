<?php
session_start();
if (isset($_SESSION['user_id'])) {
    $r = $_SESSION['role'] ?? 'player';
    $dest = $r === 'admin' ? 'admin_dashboard.php' : ($r === 'owner' ? 'owner_dashboard.php' : 'player_portal.php');
    header("Location: $dest");
    exit();
}
$rememberedEmail = $_COOKIE['pickle_remember_email'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In | MatiPickle — City of Mati Pickleball Platform</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="assets/css/matipickle.css" rel="stylesheet">
    <link rel="icon" type="image/jpeg" href="assets/img/favicon.jpg?v=3">
    <link rel="apple-touch-icon" href="assets/img/favicon.jpg?v=3">
    <meta property="og:type" content="website">
    <meta property="og:url" content="https://matipickleball.vercel.app/">
    <meta property="og:title" content="MatiPickle | City of Mati Pickleball Court Finder & Live Map">
    <meta property="og:description" content="Find, book, and explore Pickleball courts across the City of Mati, Davao Oriental.">
    <meta property="og:image" content="https://matipickleball.vercel.app/assets/img/favicon.jpg?v=4">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:image" content="https://matipickleball.vercel.app/assets/img/favicon.jpg?v=4">
    <style>
        body{background:#0b1b3f;min-height:100vh;margin:0}
        .auth-shell{min-height:100vh;width:100%}
        .auth-card{min-height:100vh;border:0;border-radius:0;overflow:hidden;background:#fff;margin:0}
        .left-hero{
            background:
                linear-gradient(165deg, rgba(11,27,63,.85) 0%, rgba(16,38,85,.74) 55%, rgba(22,58,28,.78) 100%),
                url('assets/img/what-is-pickleball-1660853985.avif') center 65% / cover no-repeat;
            color:#fff;
            padding:56px clamp(28px,5vw,80px);
            position:relative;
            overflow:hidden;
            min-height:100vh;
        }
        .left-hero > *{position:relative;z-index:1}
        .left-hero .text-white-50{color:rgba(255,255,255,.82)!important}
        .left-hero::after{content:"";position:absolute;right:-120px;bottom:-120px;width:380px;height:380px;border-radius:50%;background:rgba(136,212,18,.14);pointer-events:none;z-index:0}
        .left-hero h3{font-size:clamp(1.8rem,3vw,2.7rem);line-height:1.12}
        .right-col{display:flex;flex-direction:column;align-items:center;justify-content:center;min-height:100vh;background:#fff;padding:40px clamp(24px,5vw,80px)!important}
        .right-col>*{width:100%;max-width:540px}
        .mobile-brand{display:flex;align-items:center;gap:10px;margin-bottom:24px}
        .mobile-brand img{height:38px;border-radius:9px}
        .mobile-brand span{font-weight:800;font-size:1.25rem;color:#0b1b3f;letter-spacing:-.02em}
        @media(max-width:767px){
            body{background:#fff}
            .right-col{justify-content:flex-start;padding:28px 20px 36px!important}
        }
        .hero-brand{display:flex;align-items:center;gap:12px;font-weight:800;font-size:1.7rem;letter-spacing:-.02em;margin-bottom:20px}
        .hero-brand img{height:52px;border-radius:10px}
        .hero-brand .seal{height:46px;width:46px;border-radius:50%}
        .role-card{background:rgba(11,27,63,.55);backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px);border:1px solid rgba(255,255,255,.18);border-radius:14px;padding:12px 15px;margin-bottom:10px}
        .role-card strong{color:var(--lime);display:block;font-size:.88rem;margin-bottom:2px}
        .role-card span{font-size:.82rem;color:#e4ecfa}
        .login-title{font-weight:800;letter-spacing:-.02em}

        /* ---------- fields ---------- */
        .field{position:relative}
        .field>i.lead{position:absolute;left:15px;top:50%;transform:translateY(-50%);color:#94a3b8;pointer-events:none}
        .field .form-control,.field .form-select{padding:.7rem .9rem .7rem 2.7rem;border-radius:12px;border:1.5px solid var(--line);background-color:#fff}
        .field .form-control.has-eye{padding-right:2.9rem}
        .field .eye{position:absolute;right:6px;top:50%;transform:translateY(-50%);border:0;background:none;width:38px;height:38px;color:#64748b;border-radius:10px}
        .field .eye:hover{background:#eef2fa;color:var(--navy)}
        .form-label{font-size:.8rem;font-weight:700;color:#334155;margin-bottom:5px}
        .btn-lime{padding:.85rem 1rem;font-size:1rem}
        .btn-lime .spin{display:none}
        .btn-lime.loading .spin{display:inline-block}
        .btn-lime.loading .txt{opacity:.7}

        /* ---------- role picker ---------- */
        .role-opt{width:100%;text-align:left;border:1.5px solid var(--line);background:#fff;border-radius:14px;padding:12px 14px;display:flex;gap:12px;align-items:center;transition:.15s}
        .role-opt i{font-size:1.4rem;color:#94a3b8;width:38px;height:38px;border-radius:11px;background:#f1f4fa;display:grid;place-items:center;flex:none}
        .role-opt b{display:block;font-size:.92rem;color:#0f172a;line-height:1.2}
        .role-opt small{color:#64748b;font-size:.74rem}
        .role-opt:hover{border-color:#b8c6e0}
        .role-opt.on{border-color:var(--lime);background:#f6fde8;box-shadow:0 0 0 3px rgba(136,212,18,.18)}
        .role-opt.on i{background:var(--lime);color:#0b1b3f}

        .owner-box{background:#f7faf0;border:1.5px dashed #c7dc9a;border-radius:16px;padding:16px;margin-bottom:14px}
        .owner-box .form-control,.owner-box .form-select{padding-left:.9rem}

        /* ---------- password rules ---------- */
        .pw-meter{height:6px;background:#e8edf5;border-radius:99px;overflow:hidden;margin:10px 0 4px}
        .pw-meter span{display:block;height:100%;width:0;border-radius:99px;background:#ef4444;transition:width .25s,background .25s}
        .pw-rules{list-style:none;padding:0;margin:8px 0 0;display:grid;gap:5px}
        .pw-rules li{font-size:.8rem;color:#64748b;display:flex;align-items:center;gap:8px;transition:color .15s}
        .pw-rules li i{font-size:.95rem;color:#c3cbdb}
        .pw-rules li.ok{color:#15803d;font-weight:600}
        .pw-rules li.ok i{color:#16a34a}
        .match-msg{font-size:.78rem;margin-top:5px;min-height:1.1em}

        #alertBox{border-radius:12px;display:flex;gap:8px;align-items:flex-start}
    </style>
</head>
<body>
<div class="auth-shell">
    <div class="row g-0 auth-card">
        <!-- Tago sa cellphone (d-none), makita lang sa tablet/desktop (d-md-flex) -->
        <div class="col-lg-5 col-md-6 left-hero d-none d-md-flex flex-column justify-content-between">
            <div>
                <div class="hero-brand">
                    <img src="assets/img/logo.png" alt="MatiPickle">
                    <span>MatiPickle</span>
                    <img src="assets/img/seal.png" class="seal ms-auto" alt="City of Mati">
                </div>
                <h3 class="fw-bold mb-2" style="letter-spacing:-.02em">Find a court. Pick a time. Play.</h3>
                <p class="small text-white-50 mb-4">
                    Online pickleball court finder, real-time slot availability, and reservation platform for the City of Mati, Davao Oriental.
                </p>
                <div class="role-card">
                    <strong><i class="bi bi-person-fill me-1"></i> Player / User</strong>
                    <span>Browse approved courts, find the nearest venue, check open slots, and book online.</span>
                </div>
                <div class="role-card">
                    <strong><i class="bi bi-building-fill me-1"></i> Court Owner</strong>
                    <span>Register courts, upload court photos, manage hours and rates, and approve bookings.</span>
                </div>
                <div class="role-card">
                    <strong><i class="bi bi-shield-lock-fill me-1"></i> System Admin</strong>
                    <span>Verify and accept registered court owners before their venues appear publicly.</span>
                </div>
            </div>
            <div class="small text-white-50 border-top border-white border-opacity-25 pt-3">
                <a href="player_portal.php" class="text-white text-decoration-none fw-semibold">
                    <i class="bi bi-arrow-left me-1"></i> Browse Courts &amp; City of Mati Map
                </a>
            </div>
        </div>

        <div class="col-12 col-lg-7 col-md-6 right-col p-4 p-md-5">
            <!-- Compact header nga makita lang sa cellphone -->
            <div class="mobile-brand d-flex d-md-none">
                <img src="assets/img/logo.png" alt="MatiPickle">
                <span>MatiPickle</span>
                <a href="player_portal.php" class="ms-auto small fw-semibold text-decoration-none text-secondary">
                    <i class="bi bi-arrow-left me-1"></i>Map
                </a>
            </div>

            <div id="alertBox" class="alert d-none small"></div>

            <!-- ===================== SIGN IN ===================== -->
            <div id="loginBox">
                <h4 class="login-title text-dark mb-1">Welcome back</h4>
                <p class="text-muted small mb-4">Access your Player, Court Owner, or System Admin account.</p>

                <div class="mb-3">
                    <label class="form-label" for="loginEmail">Email address</label>
                    <div class="field"><i class="bi bi-envelope lead"></i>
                        <input type="email" id="loginEmail" class="form-control" autocomplete="email" value="<?= htmlspecialchars($rememberedEmail) ?>" placeholder="Enter your email address">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="loginPassword">Password</label>
                    <div class="field"><i class="bi bi-lock lead"></i>
                        <input type="password" id="loginPassword" class="form-control has-eye" autocomplete="current-password" placeholder="Enter your password">
                        <button type="button" class="eye" data-target="loginPassword" aria-label="Show password"><i class="bi bi-eye"></i></button>
                    </div>
                </div>
                <div class="form-check mb-4">
                    <input class="form-check-input" type="checkbox" id="rememberMe" <?= $rememberedEmail ? 'checked' : '' ?>>
                    <label class="form-check-label small" for="rememberMe">Remember my email address</label>
                </div>

                <button id="btnLogin" class="btn btn-lime w-100">
                    <span class="spinner-border spinner-border-sm spin me-2"></span><span class="txt"><i class="bi bi-box-arrow-in-right me-1"></i> Sign In</span>
                </button>

                <div class="text-center mt-4 small">
                    New to MatiPickle? <a href="#" id="linkShowReg" class="fw-bold text-primary text-decoration-none">Create an Account</a>
                </div>
            </div>

            <!-- ===================== CREATE ACCOUNT ===================== -->
            <div id="registerBox" style="display:none;">
                <h4 class="login-title text-dark mb-1">Create your account</h4>
                <p class="text-muted small mb-3">Register as a Player or submit your Pickleball Court for Admin verification.</p>

                <label class="form-label">I want to</label>
                <div class="row g-2 mb-3">
                    <div class="col-6"><button type="button" class="role-opt on" data-role="player"><i class="bi bi-person-fill"></i><span><b>Play</b><small>Find &amp; book courts</small></span></button></div>
                    <div class="col-6"><button type="button" class="role-opt" data-role="owner"><i class="bi bi-building-fill"></i><span><b>Court Owner</b><small>List my court</small></span></button></div>
                </div>
                <input type="hidden" id="regRole" value="player">

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="regName">Full name *</label>
                        <div class="field"><i class="bi bi-person lead"></i><input type="text" id="regName" class="form-control" autocomplete="name" placeholder="Full Name"></div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="regEmail">Email address *</label>
                        <div class="field"><i class="bi bi-envelope lead"></i><input type="email" id="regEmail" class="form-control" autocomplete="email" placeholder="name@email.com"></div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="regPhone">Phone number</label>
                        <div class="field"><i class="bi bi-telephone lead"></i><input type="text" id="regPhone" class="form-control" autocomplete="tel" placeholder="09xxxxxxxxx"></div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="regSkill">Skill level</label>
                        <div class="field"><i class="bi bi-trophy lead"></i>
                            <select id="regSkill" class="form-select">
                                <option>Beginner</option>
                                <option selected>Intermediate</option>
                                <option>Advanced</option>
                                <option>All Levels</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div id="ownerCourtFields" class="owner-box" style="display:none;">
                    <div class="small fw-bold text-success mb-3"><i class="bi bi-geo-alt-fill me-1"></i>Pickleball court registration details</div>
                    <div class="row g-2 mb-2">
                        <div class="col-md-6">
                            <label class="form-label">Court venue name *</label>
                            <input type="text" id="regCourtName" class="form-control form-control-sm" placeholder="Court Venue Name">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Location in City of Mati *</label>
                            <input type="text" id="regCourtAddr" class="form-control form-control-sm" placeholder="Barangay, City of Mati">
                        </div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-4"><label class="form-label">Total courts</label><input type="number" id="regTotalCourts" class="form-control form-control-sm" value="2" min="1"></div>
                        <div class="col-4"><label class="form-label">Hourly rate (₱)</label><input type="number" id="regHourlyRate" class="form-control form-control-sm" value="150"></div>
                        <div class="col-4"><label class="form-label">Open play (₱)</label><input type="number" id="regOpenFee" class="form-control form-control-sm" value="95"></div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-4"><label class="form-label">Opening time</label><input type="time" id="regOpenTime" class="form-control form-control-sm" value="08:00"></div>
                        <div class="col-4"><label class="form-label">Closing time</label><input type="time" id="regCloseTime" class="form-control form-control-sm" value="22:00"></div>
                        <div class="col-4"><label class="form-label">Closed day</label>
                            <select id="regClosedDays" class="form-select form-select-sm">
                                <option value="None">Open Daily</option>
                                <option>Monday</option><option>Tuesday</option><option>Wednesday</option>
                                <option>Thursday</option><option>Friday</option><option>Saturday</option><option>Sunday</option>
                            </select>
                        </div>
                    </div>
                    <div class="small text-muted"><i class="bi bi-info-circle me-1"></i>Your registration will be reviewed and accepted by the System Admin before appearing publicly on the website.</div>
                </div>

                <div class="mb-1">
                    <label class="form-label" for="regPassword">Password *</label>
                    <div class="field"><i class="bi bi-lock lead"></i>
                        <input type="password" id="regPassword" class="form-control has-eye" autocomplete="new-password" placeholder="Create a strong password">
                        <button type="button" class="eye" data-target="regPassword" aria-label="Show password"><i class="bi bi-eye"></i></button>
                    </div>
                    <div class="pw-meter"><span id="pwBar"></span></div>
                    <div class="small text-muted" id="pwLabel">Enter a password</div>
                    <ul class="pw-rules" id="pwRules">
                        <li data-rule="len"><i class="bi bi-circle"></i> At least 8 characters</li>
                        <li data-rule="upper"><i class="bi bi-circle"></i> 1 capital letter (e.g. R)</li>
                        <li data-rule="sym"><i class="bi bi-circle"></i> 1 symbol (e.g. @ # ! $ %)</li>
                    </ul>
                </div>

                <div class="mb-4 mt-3">
                    <label class="form-label" for="regPassword2">Confirm password *</label>
                    <div class="field"><i class="bi bi-shield-lock lead"></i>
                        <input type="password" id="regPassword2" class="form-control has-eye" autocomplete="new-password" placeholder="Type the password again">
                        <button type="button" class="eye" data-target="regPassword2" aria-label="Show password"><i class="bi bi-eye"></i></button>
                    </div>
                    <div class="match-msg" id="pwMatch"></div>
                </div>

                <button id="btnRegister" class="btn btn-lime w-100">
                    <span class="spinner-border spinner-border-sm spin me-2"></span><span class="txt"><i class="bi bi-person-plus-fill me-1"></i> Create Account</span>
                </button>
                <div class="text-center mt-3 small">
                    Already have an account? <a href="#" id="linkShowLogin" class="fw-bold text-primary text-decoration-none">Back to Sign In</a>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script>
$(function () {
    /* ---------- helpers ---------- */
    function notify(msg, type) {
        const icon = type === 'success' ? 'bi-check-circle-fill' : (type === 'danger' ? 'bi-exclamation-triangle-fill' : 'bi-info-circle-fill');
        $('#alertBox').removeClass('d-none alert-success alert-danger alert-info').addClass('alert-' + type)
            .html('<i class="bi ' + icon + ' mt-1"></i><span></span>').find('span').text(msg);
    }
    function setLoading($btn, on) { $btn.prop('disabled', on).toggleClass('loading', on); }

    /* ---------- switch Sign In / Create Account ---------- */
    function showLogin() { $('#registerBox').hide(); $('#loginBox').show(); $('#alertBox').addClass('d-none'); }
    function showRegister() { $('#loginBox').hide(); $('#registerBox').show(); $('#alertBox').addClass('d-none'); }
    $('#linkShowLogin').click(function (e) { e.preventDefault(); showLogin(); });
    $('#linkShowReg').click(function (e) { e.preventDefault(); showRegister(); });

    /* ---------- show / hide password ---------- */
    $(document).on('click', '.eye', function () {
        const $in = $('#' + $(this).data('target')), show = $in.attr('type') === 'password';
        $in.attr('type', show ? 'text' : 'password');
        $(this).find('i').toggleClass('bi-eye', !show).toggleClass('bi-eye-slash', show);
    });

    /* ---------- role picker ---------- */
    $('.role-opt').click(function () {
        $('.role-opt').removeClass('on'); $(this).addClass('on');
        const role = $(this).data('role');
        $('#regRole').val(role);
        $('#ownerCourtFields').toggle(role === 'owner');
    });

    /* ---------- password rules: 8+ chars, 1 capital letter, 1 symbol ---------- */
    const pwRules = pw => ({ len: pw.length >= 8, upper: /[A-Z]/.test(pw), sym: /[^A-Za-z0-9\s]/.test(pw) });
    const pwValid = pw => { const r = pwRules(pw); return r.len && r.upper && r.sym; };

    function updatePw() {
        const pw = $('#regPassword').val(), r = pwRules(pw);
        let score = 0;
        Object.keys(r).forEach(k => {
            const ok = r[k]; if (ok) score++;
            $('#pwRules li[data-rule="' + k + '"]').toggleClass('ok', ok).find('i').attr('class', 'bi ' + (ok ? 'bi-check-circle-fill' : 'bi-circle'));
        });
        if (pw.length >= 12 && /[0-9]/.test(pw) && score === 3) score = 4;
        const levels = [['0%', '#ef4444', 'Enter a password'], ['25%', '#ef4444', 'Too weak'], ['55%', '#f59e0b', 'Almost there'], ['80%', '#84cc16', 'Good password'], ['100%', '#16a34a', 'Strong password']];
        const L = pw ? levels[score] : levels[0];
        $('#pwBar').css({ width: L[0], background: L[1] }); $('#pwLabel').text(L[2]);
        updateMatch();
    }
    function updateMatch() {
        const a = $('#regPassword').val(), b = $('#regPassword2').val();
        const $m = $('#pwMatch');
        if (!b) { $m.text('').removeClass('text-success text-danger'); return; }
        const same = a === b;
        $m.toggleClass('text-success', same).toggleClass('text-danger', !same)
          .html(same ? '<i class="bi bi-check-circle-fill me-1"></i>Passwords match' : '<i class="bi bi-x-circle-fill me-1"></i>Passwords do not match');
    }
    $('#regPassword').on('input', updatePw);
    $('#regPassword2').on('input', updateMatch);

    /* ---------- sign in ---------- */
    $('#loginEmail, #loginPassword').keypress(function (e) { if (e.which === 13) $('#btnLogin').click(); });

    $('#btnLogin').click(function () {
        const $btn = $(this);
        if (!$('#loginEmail').val().trim() || !$('#loginPassword').val()) { notify('Please enter your email and password.', 'danger'); return; }
        setLoading($btn, true);
        $.ajax({
            url: 'api/auth.php', type: 'POST', contentType: 'application/json',
            data: JSON.stringify({
                action: 'login',
                email: $('#loginEmail').val().trim(),
                password: $('#loginPassword').val(),
                remember: $('#rememberMe').is(':checked')
            }),
            success: (res) => { notify(res.message, 'success'); setTimeout(() => window.location.href = res.redirect, 400); },
            error: (xhr) => { setLoading($btn, false); notify(xhr.responseJSON?.message || 'Sign in failed.', 'danger'); }
        });
    });

    /* ---------- create account ---------- */
    $('#btnRegister').click(function () {
        const $btn = $(this);
        const role = $('#regRole').val(), pw = $('#regPassword').val(), email = $('#regEmail').val().trim();

        if (!$('#regName').val().trim()) { notify('Please enter your full name.', 'danger'); return; }
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) { notify('Please enter a valid email address.', 'danger'); return; }
        if (role === 'owner' && (!$('#regCourtName').val().trim() || !$('#regCourtAddr').val().trim())) { notify('Please enter your court name and location in the City of Mati.', 'danger'); return; }
        if (!pwValid(pw)) { notify('Password must be at least 8 characters, with 1 capital letter and 1 symbol (e.g. @).', 'danger'); $('#regPassword').focus(); return; }
        if (pw !== $('#regPassword2').val()) { notify('Passwords do not match.', 'danger'); $('#regPassword2').focus(); return; }

        setLoading($btn, true);
        $.ajax({
            url: 'api/auth.php', type: 'POST', contentType: 'application/json',
            data: JSON.stringify({
                action: 'register',
                full_name: $('#regName').val().trim(),
                email: email,
                phone: $('#regPhone').val().trim(),
                skill_level: $('#regSkill').val(),
                role: role,
                court_name: $('#regCourtName').val().trim(),
                court_address: $('#regCourtAddr').val().trim(),
                total_courts: $('#regTotalCourts').val(),
                hourly_rate: $('#regHourlyRate').val(),
                open_play_fee: $('#regOpenFee').val(),
                open_time: $('#regOpenTime').val(),
                close_time: $('#regCloseTime').val(),
                closed_days: $('#regClosedDays').val(),
                password: pw
            }),
            success: (res) => {
                setLoading($btn, false);
                try { localStorage.setItem('matipickle_sync_ping', String(Date.now())); } catch (e) {}
                $('#loginEmail').val(email); $('#loginPassword').val('');
                $('#regPassword, #regPassword2').val(''); updatePw();
                showLogin();
                notify(res.message, 'success');
            },
            error: (xhr) => { setLoading($btn, false); notify(xhr.responseJSON?.message || 'Registration failed.', 'danger'); }
        });
    });
});
</script>
</body>
</html>