<?php
session_start();
$role = $_SESSION['role'] ?? 'guest';

// Strict Role Separation: Admins and Court Owners must use their own dedicated consoles and cannot book courts as players.
if ($role === 'admin') {
    header("Location: admin_dashboard.php");
    exit();
}
if ($role === 'owner') {
    header("Location: owner_dashboard.php");
    exit();
}

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/patterns/CreationalPatterns.php';

$isLoggedIn = isset($_SESSION['user_id']) && $role === 'player';
$fullName   = $_SESSION['full_name'] ?? 'Guest';
$initial    = strtoupper(mb_substr($fullName, 0, 1));
$prefSkill  = $_COOKIE['pickle_skill_level'] ?? 'All Levels';
$lastLogin  = $_COOKIE['pickle_last_login'] ?? 'Active Session';
$jsonFlags  = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MatiPickle | City of Mati Pickleball Court Finder &amp; Live Map</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" rel="stylesheet">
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
        .page{max-width:1540px;margin:0 auto;padding:22px 22px 50px}
        .week-card{padding:10px;display:flex;align-items:center;gap:4px}
        .week-nav{border:0;background:none;color:var(--mut);width:34px;height:58px;border-radius:12px;flex:none}
        .week-nav:hover{background:#eef2fa;color:var(--navy)}
        .date-strip{display:grid;grid-template-columns:repeat(7,1fr);gap:4px;flex:1}
        .date-pill{position:relative;text-align:center;padding:10px 4px 13px;border-radius:15px;cursor:pointer;transition:background .15s;user-select:none}
        .date-pill:hover{background:#eef2fa}
        .date-pill .dow{font-size:.88rem;font-weight:500;color:#334155}
        .date-pill .dom{font-size:1.55rem;font-weight:700;line-height:1.15}
        .date-pill.past{opacity:.36}
        .date-pill.active{background:var(--navy);color:#fff;box-shadow:0 8px 18px rgba(16,38,85,.28)}
        .date-pill.active .dow{color:#dbe5f7}
        .date-pill.active::after{content:"";position:absolute;left:50%;bottom:5px;width:7px;height:7px;margin-left:-3.5px;border-radius:50%;background:var(--lime)}
        .week-label{font-size:.78rem;color:var(--mut);font-weight:600}
        .gps-bar{display:grid;grid-template-columns:1fr 1fr;gap:8px}
        .btn-nearest{padding:12px 14px;font-size:.96rem;border-radius:14px;box-shadow:0 6px 16px rgba(136,212,18,.28)}
        .btn-autodetect{padding:12px 14px;font-size:.94rem;border-radius:14px}
        .filter-row .form-control,.filter-row .form-select{border-radius:99px;border-color:var(--line);font-weight:600;font-size:.84rem}
        .filter-row .input-group-text{border-radius:99px 0 0 99px;background:#fff;border-color:var(--line)}
        .filter-row .input-group .form-control{border-radius:0 99px 99px 0}
        .court-card{display:flex;gap:16px;padding:15px;background:#fff;border-radius:20px;box-shadow:0 8px 24px rgba(16,38,85,.08);transition:transform .16s,box-shadow .16s}
        .court-card:hover{transform:translateY(-2px);box-shadow:0 14px 30px rgba(16,38,85,.12)}
        .cc-photo{position:relative;flex:0 0 34%;min-height:230px;border-radius:16px;overflow:hidden;cursor:pointer;background:linear-gradient(145deg,#132a5e,#1f6f4a)}
        .cc-photo img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;transition:transform .3s}
        .cc-photo:hover img{transform:scale(1.04)}
        .dist-badge{position:absolute;top:10px;left:10px;background:var(--lime);color:#0b1b3f;border-radius:99px;padding:4px 11px;font-size:.73rem;font-weight:800;box-shadow:0 3px 10px rgba(0,0,0,.25)}
        .fav-btn{position:absolute;top:10px;right:10px;width:34px;height:34px;border-radius:50%;border:0;background:rgba(255,255,255,.92);color:#94a3b8;display:grid;place-items:center;box-shadow:0 3px 10px rgba(0,0,0,.2)}
        .fav-btn.active{color:#ef4444}
        .photo-count-badge{position:absolute;bottom:10px;right:10px;background:rgba(11,27,63,.82);color:#fff;border-radius:99px;padding:3px 10px;font-size:.72rem;font-weight:700}
        .cc-body{flex:1;min-width:0;display:flex;flex-direction:column}
        .cc-name{font-size:1.3rem;font-weight:800;line-height:1.2;margin:0}
        .status-pill{display:inline-block;border-radius:99px;padding:4px 12px;font-size:.8rem;font-weight:700}
        .status-pill.open{background:#dcfce7;color:#15803d}
        .status-pill.busy{background:#fef3c7;color:#b45309}
        .status-pill.bad{background:#fee2e2;color:#b91c1c}
        .cc-price{font-size:1.55rem;font-weight:800;margin:6px 0 0;line-height:1.1}
        .cc-price small{font-size:.76rem;color:var(--mut);font-weight:600}
        .cc-meta{font-size:.79rem;color:var(--mut)}
        .cc-label{font-size:.9rem;margin:10px 0 6px;font-weight:700}
        .slot-chips{display:flex;flex-wrap:wrap;gap:6px}
        .slot-chip{background:var(--lime-soft);color:#1f4d0a;border-radius:99px;padding:6px 12px;font-size:.82rem;font-weight:600;cursor:pointer;transition:background .12s;border:0}
        .slot-chip:hover{background:var(--lime);color:#0b1b3f}
        .slot-chip.peak{background:#fef3c7;color:#92400e}
        .slot-chip.busy{background:#fee2e2;color:var(--bad);text-decoration:line-through;cursor:not-allowed;opacity:.82}
        .slot-chip.more{background:#eef2fa;color:var(--navy);font-weight:700}
        .slots-extra{display:none}.slots-extra.show{display:contents}
        .btn-reserve{width:100%;padding:10px;font-size:1rem;border-radius:13px;margin-top:auto}
        .cc-tools{display:flex;gap:6px}
        .icon-btn{width:34px;height:34px;border-radius:50%;border:1px solid var(--line);background:#fff;color:var(--navy);display:grid;place-items:center;text-decoration:none;font-size:.95rem}
        .icon-btn:hover{background:var(--navy);color:#fff;border-color:var(--navy)}
        @media(max-width:640px){.court-card{flex-direction:column}.cc-photo{flex:none;min-height:185px}.gps-bar{grid-template-columns:1fr}}
        .map-col{position:sticky;top:82px}
        .map-card{position:relative;height:calc(100vh - 108px);min-height:540px;border-radius:22px;overflow:hidden;background:#0f172a;box-shadow:0 8px 26px rgba(16,38,85,.14)}
        .map-slot.full .map-card{height:640px;position:relative}
        #matiCourtMap{position:absolute;inset:0;z-index:1}
        .map-card.map-fs{position:fixed;inset:0;z-index:2000;height:100vh;border-radius:0}
        .map-tools{position:absolute;top:12px;left:12px;z-index:500;display:flex;gap:6px;flex-wrap:wrap}
        .map-tools .btn{border-radius:99px;font-weight:700;font-size:.78rem;box-shadow:0 4px 12px rgba(0,0,0,.28)}
        .map-bottom{position:absolute;bottom:14px;left:14px;z-index:500;display:flex;gap:8px;flex-wrap:wrap}
        .open-in-maps-btn{background:rgba(11,27,63,.92);color:#fff;border:0;border-radius:99px;padding:7px 14px;font-size:.78rem;font-weight:700;text-decoration:none;display:inline-flex;align-items:center;gap:7px;box-shadow:0 6px 18px rgba(0,0,0,.35)}
        .open-in-maps-btn:hover{background:var(--navy);color:#fff}
        .popup-photos{display:flex;gap:4px;margin-bottom:8px;border-radius:10px;overflow:hidden;cursor:pointer}
        .popup-photos img{height:84px;object-fit:cover;flex:1;min-width:0}

        /* Large Full-View Gallery & Fullscreen Lightbox */
        .gallery-stage{position:relative;background:#0b132b;border-radius:16px;overflow:hidden;display:flex;align-items:center;justify-content:center;min-height:340px;max-height:500px;cursor:zoom-in;border:1px solid #1e293b}
        .gallery-stage img{width:100%;max-height:500px;object-fit:contain;display:block;transition:transform .2s ease}
        .gallery-nav-btn{position:absolute;top:50%;transform:translateY(-50%);width:42px;height:42px;border-radius:50%;border:1px solid rgba(255,255,255,.25);background:rgba(11,27,63,.82);color:#fff;display:grid;place-items:center;font-size:1.2rem;z-index:5;transition:background .15s}
        .gallery-nav-btn:hover{background:var(--lime);color:#0b1b3f;border-color:var(--lime)}
        .gallery-nav-btn.prev{left:12px}
        .gallery-nav-btn.next{right:12px}
        .gallery-stage-top{position:absolute;top:12px;left:12px;right:12px;display:flex;justify-content:space-between;align-items:center;pointer-events:none;z-index:4}
        .gallery-pill{background:rgba(11,27,63,.82);color:#fff;border:1px solid rgba(255,255,255,.18);border-radius:99px;padding:4px 12px;font-size:.76rem;font-weight:700;pointer-events:auto}
        .gallery-thumb-card{cursor:pointer;border-radius:12px;padding:3px;border:2.5px solid transparent;transition:all .15s;background:#f8fafc}
        .gallery-thumb-card.active{border-color:var(--lime);background:#f1f9e2;box-shadow:0 4px 12px rgba(136,212,18,.28)}
        .gallery-thumb{height:105px;width:100%;object-fit:cover;border-radius:9px;display:block}
        @media(max-width:640px){.gallery-stage{min-height:240px;max-height:360px}.gallery-stage img{max-height:360px}.gallery-thumb{height:82px}}

        .photo-lightbox{position:fixed;inset:0;z-index:4000;background:rgba(5,10,24,.96);display:none;flex-direction:column;justify-content:space-between;padding:16px 20px}
        .photo-lightbox.open{display:flex}
        .lb-topbar{display:flex;justify-content:space-between;align-items:center;color:#fff;gap:12px}
        .lb-img-wrap{position:relative;flex:1;display:flex;align-items:center;justify-content:center;min-height:0;padding:10px 48px}
        .lb-img-wrap img{max-width:94vw;max-height:80vh;object-fit:contain;border-radius:12px;box-shadow:0 18px 50px rgba(0,0,0,.65)}
        .lb-close-btn{border:1px solid rgba(255,255,255,.25);background:rgba(255,255,255,.12);color:#fff;border-radius:99px;padding:6px 16px;font-weight:700;font-size:.85rem}
        .lb-close-btn:hover{background:#ef4444;border-color:#ef4444;color:#fff}

        /* Official Receipt Preview Modal */
        .rcpt-card{background:#fff;border:2px solid #102655;border-radius:14px;padding:22px}
        .rcpt-head{text-align:center;border-bottom:2px dashed #cbd5e1;padding-bottom:14px;margin-bottom:14px}
        .rcpt-head h5{margin:0;color:#102655;font-weight:800}
        .rcpt-head p{margin:4px 0 0;font-size:.76rem;color:#64748b}
        .rcpt-badge{display:inline-block;background:#dcfce7;color:#15803d;padding:4px 13px;border-radius:99px;font-weight:700;font-size:.76rem;margin-top:8px}
        .rcpt-table{width:100%;border-collapse:collapse;font-size:.84rem}
        .rcpt-table td{padding:6px 0;border-bottom:1px solid #f1f5f9;color:#0f172a}
        .rcpt-table td.r{text-align:right;font-weight:700}
        .rcpt-total{font-size:1.15rem;font-weight:800;color:#102655;border-top:2px solid #102655;padding-top:10px;margin-top:10px;display:flex;justify-content:space-between}
        .rcpt-foot{text-align:center;font-size:.73rem;color:#64748b;margin-top:14px;line-height:1.45}

        .map-list-item{border:1px solid var(--line);border-radius:15px;padding:12px;background:#fff}
        .op-head{background:linear-gradient(135deg,#102655,#1f4a8f);color:#fff;border-radius:16px;padding:15px 17px}
        .live-clock-pill{display:inline-flex;align-items:center;gap:6px;padding:5px 12px;border-radius:99px;background:rgba(255,255,255,.10);border:1px solid rgba(255,255,255,.18);color:#fff;font-size:.82rem;font-weight:700;white-space:nowrap}
        .live-clock-pill i{color:var(--lime)}
    </style>
    <!-- UI upgrade layer: keep AFTER the inline <style> so it overrides it -->
    <link href="assets/css/portal_upgrade.css?v=1" rel="stylesheet">
</head>
<body>

<header class="mp-header">
    <div class="mp-bar">
        <a href="player_portal.php" class="mp-brand"><img src="assets/img/logo.png" class="logo" alt="MatiPickle">MatiPickle</a>
        <span class="mp-divider"></span>
        <img src="assets/img/seal.png" class="mp-seal" alt="City of Mati">

        <nav class="mp-nav">
            <button class="mp-link nav-tab-btn active" data-sec="secCourts">Courts &amp; Time Slots</button>
            <button class="mp-link nav-tab-btn" id="btnNavMap" data-sec="secMap">Mati City Live Map</button>
            <button class="mp-link nav-tab-btn" data-sec="secOpenPlays">Open Play</button>
            <button class="mp-link nav-tab-btn" data-sec="secBookings">My Bookings <span class="mp-count" id="myBookingCount">0</span></button>
        </nav>

        <div class="mp-right">
            <span class="live-clock-pill" title="Philippine Standard Time (Asia/Manila)">
                <i class="bi bi-clock-fill"></i>
                <span id="liveClockText">--:--:-- --</span>
            </span>

            <span class="live-indicator" title="Live court availability, bookings, and notifications auto-sync every 3 seconds">
                <span class="live-pulse"></span><span class="txt">Live Sync</span>
            </span>

        <?php if ($isLoggedIn): ?>
            <div class="dropdown">
                <button class="mp-icon-btn" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-label="Notifications">
                    <i class="bi bi-bell-fill"></i>
                    <span class="mp-badge-num d-none" id="playerNotifBadge">0</span>
                </button>
                <div class="dropdown-menu dropdown-menu-end mp-menu notif-dropdown">
                    <div class="d-flex justify-content-between align-items-center px-2 pb-2 border-bottom">
                        <span class="fw-bold small">Booking &amp; Game Alerts</span>
                        <a href="#" id="playerMarkAllRead" class="small text-decoration-none fw-semibold">Mark all read</a>
                    </div>
                    <div id="playerNotifList" class="notif-list"></div>
                </div>
            </div>

            <div class="dropdown">
                <button class="mp-profile" data-bs-toggle="dropdown" data-bs-auto-close="outside">
                    <span class="mp-avatar"><?= htmlspecialchars($initial) ?></span>
                    <span class="nm"><?= htmlspecialchars($fullName) ?></span><i class="bi bi-chevron-down small"></i>
                </button>
                <div class="dropdown-menu dropdown-menu-end mp-menu">
                    <div class="px-2 pt-1 pb-2">
                        <div class="fw-bold"><?= htmlspecialchars($fullName) ?></div>
                        <div class="small text-muted">Player &bull; <?= htmlspecialchars($lastLogin) ?></div>
                    </div>
                    <div class="px-2 pb-2">
                        <label class="form-label small fw-bold mb-1">Open Play Skill Filter</label>
                        <div class="input-group input-group-sm">
                            <select id="cookieSkillFilter" class="form-select">
                                <?php foreach (['All Levels', 'Beginner', 'Intermediate', 'Advanced'] as $sk): ?>
                                    <option <?= $prefSkill === $sk ? 'selected' : '' ?>><?= $sk ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button id="btnSavePlayerCookie" class="btn btn-navy">Save</button>
                        </div>
                    </div>
                    <div class="dropdown-divider"></div>
                    <a class="dropdown-item text-danger" href="logout.php"><i class="bi bi-box-arrow-right me-2"></i>Logout</a>
                </div>
            </div>
        <?php else: ?>
            <div class="d-flex align-items-center gap-2">
                <a href="login.php" class="btn btn-lime rounded-pill px-3 py-2 fw-bold">Log In</a>
                <a href="login.php?mode=register" class="btn btn-lime rounded-pill px-3 py-2 fw-bold">Register</a>
            </div>
            <select id="cookieSkillFilter" class="d-none"><option>All Levels</option></select>
        <?php endif; ?>
        </div>
    </div>
</header>

<div class="page">

    <!-- SECTION 1: COURTS & TIME SLOTS + SPLIT LIVE MAP -->
    <div id="secCourts" class="portal-sec">
        <div class="row g-4">
            <div class="col-xl-6">
                <div class="mp-card week-card mb-2">
                    <button class="week-nav" id="weekPrev" aria-label="Previous week"><i class="bi bi-chevron-left"></i></button>
                    <div class="flex-fill"><div class="date-strip" id="dateStrip"></div></div>
                    <button class="week-nav" id="weekNext" aria-label="Next week"><i class="bi bi-chevron-right"></i></button>
                </div>
                <div class="text-center week-label mb-3" id="weekLabel"></div>

                <div class="gps-bar mb-3">
                    <button id="btnFindNearest" class="btn btn-lime btn-nearest"><i class="bi bi-compass-fill me-2"></i>Find Nearest Court</button>
                    <button id="btnAutoDetectPlace" class="btn btn-navy btn-autodetect"><i class="bi bi-crosshair me-2"></i>Auto-Detect My Place</button>
                </div>

                <!-- LIVE INSTANT SEARCH & MULTI-FILTERS -->
                <div class="row g-2 filter-row mb-2">
                    <div class="col-12 col-sm-7">
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-search text-muted"></i></span>
                            <input type="text" id="courtSearch" class="form-control" autocomplete="off" placeholder="Type court name, barangay, or owner (e.g., ho)...">
                        </div>
                    </div>
                    <div class="col-6 col-sm-5">
                        <select id="timeWindowFilter" class="form-select">
                            <option value="ALL">All Hours</option>
                            <option value="DAYTIME">Daytime (8AM–5PM)</option>
                            <option value="EVENING">Evening (5PM–11PM)</option>
                        </select>
                    </div>
                </div>

                <div class="row g-2 filter-row mb-2">
                    <div class="col-6 col-md-4"><select id="filterBarangay" class="form-select"></select></div>
                    <div class="col-6 col-md-4"><select id="filterOwnerName" class="form-select"><option value="">All Court Owners</option></select></div>
                    <div class="col-12 col-md-4">
                        <select id="filterLiveStatus" class="form-select">
                            <option value="">All Live Status</option>
                            <option value="Open">Open Now</option>
                            <option value="Busy">Busy</option>
                            <option value="Full">Full</option>
                            <option value="Closed">Closed</option>
                            <?php if ($isLoggedIn): ?><option value="FAV">&#9733; My Favorite Courts</option><?php endif; ?>
                        </select>
                    </div>
                </div>

                <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 px-1 gap-2">
                    <small class="text-muted" id="nearestStatusText">Showing all Admin-approved courts in the City of Mati.</small>
                    <small class="fw-semibold">
                        <span class="pill pill-ok">Open</span>
                        <span class="pill pill-wait">Busy</span>
                        <span class="pill pill-bad">Full / Closed</span>
                    </small>
                </div>

                <!-- Skeleton placeholders: replaced automatically by renderCourtsGrid() -->
                <div class="d-flex flex-column gap-3" id="courtsGrid">
                    <div class="sk-card"><div class="sk-photo"></div><div class="sk-lines"><div class="sk-line" style="width:60%"></div><div class="sk-line" style="width:35%"></div><div class="sk-line" style="width:80%"></div><div class="sk-line" style="width:70%"></div></div></div>
                    <div class="sk-card"><div class="sk-photo"></div><div class="sk-lines"><div class="sk-line" style="width:55%"></div><div class="sk-line" style="width:40%"></div><div class="sk-line" style="width:75%"></div><div class="sk-line" style="width:65%"></div></div></div>
                </div>
            </div>

            <div class="col-xl-6">
                <div class="map-col">
                    <div class="map-slot" id="mapSlotCourts">
                        <div class="map-card" id="mapCard">
                            <div id="matiCourtMap"></div>
                            <div class="map-tools">
                                <button type="button" class="btn btn-light map-layer-btn" data-layer="satellite">Satellite</button>
                                <button type="button" class="btn btn-dark map-layer-btn" data-layer="street">Street</button>
                                <button type="button" class="btn btn-light" id="btnToggleFollowMe"><i class="bi bi-broadcast me-1"></i>Follow Me: OFF</button>
                            </div>
                            <div class="nav-drawer">
                                <div class="nav-drawer-head">
                                    <div>
                                        <div class="fw-bold nav-dest-title">Navigation</div>
                                        <div class="nav-dest-meta opacity-75" style="font-size:.72rem"></div>
                                    </div>
                                    <button class="btn btn-sm btn-outline-light py-0 px-2 btn-close-nav">&times;</button>
                                </div>
                                <div class="px-2 pt-2 d-flex gap-1">
                                    <button class="btn btn-sm btn-primary flex-fill btn-nav-mode" data-mode="driving"><i class="bi bi-car-front-fill me-1"></i>Drive</button>
                                    <button class="btn btn-sm btn-outline-secondary flex-fill btn-nav-mode" data-mode="foot"><i class="bi bi-person-walking me-1"></i>Walk</button>
                                </div>
                                <div class="nav-drawer-steps"></div>
                                <div class="p-2 border-top bg-light d-flex gap-1">
                                    <a href="#" target="_blank" class="btn btn-sm btn-navy flex-fill nav-gmap-link"><i class="bi bi-map me-1"></i>Google Maps</a>
                                </div>
                            </div>
                            <div class="map-bottom">
                                <button id="btnResetMatiView" class="open-in-maps-btn"><i class="bi bi-arrows-fullscreen"></i> Overview</button>
                                <a href="<?= htmlspecialchars(GOOGLE_MAP_LIST_URL) ?>" target="_blank" class="open-in-maps-btn"><i class="bi bi-geo-alt-fill text-warning"></i> Google Maps</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- SECTION 2: FULL MATI CITY LIVE MAP -->
    <div id="secMap" class="portal-sec d-none">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h4 class="fw-bold mb-0">City of Mati Real-Time Pickleball Map</h4>
                <small class="text-muted">Live GPS tracking, Follow-Me navigation, and Barangay / Court Owner filtering across all 26 Mati barangays.</small>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <button id="btnMapAutoDetect" class="btn btn-outline-primary btn-pill px-3"><i class="bi bi-crosshair me-1"></i>Auto-Detect Place</button>
                <button id="btnUseMyLocation" class="btn btn-navy px-4 py-2"><i class="bi bi-sign-turn-right-fill me-2"></i>Nearest &amp; Route From Me</button>
            </div>
        </div>
        <div class="row g-4">
            <div class="col-lg-8"><div class="map-slot full" id="mapSlotFull"></div></div>
            <div class="col-lg-4">
                <div class="mp-card p-3">
                    <h5 class="fw-bold mb-1">Filtered Mati Courts (<span id="tracedCourtCount">0</span>)</h5>
                    <p class="text-muted small mb-2">Sorted by closest distance when GPS is enabled.</p>
                    <div id="mapCourtList" class="d-flex flex-column gap-2" style="max-height:545px;overflow-y:auto"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- SECTION 3: OPEN PLAY GAMES (ANTI-SPAM 1 JOIN PER ACCOUNT) -->
    <div id="secOpenPlays" class="portal-sec d-none">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h4 class="fw-bold mb-1">Open Play Games in the City of Mati</h4>
                <p class="text-muted small mb-0">Join social games and pay per player. One reservation per account — accurate real-time player counts.</p>
            </div>
        </div>
        <div class="row g-4" id="openPlaysGrid"></div>
    </div>

    <!-- SECTION 4: MY BOOKINGS, RECEIPTS (PNG), CANCEL & REVIEWS -->
    <div id="secBookings" class="portal-sec d-none">
        <div class="mp-card p-4">
            <h5 class="fw-bold mb-0">My Reservations, Official Receipts &amp; Cancellations</h5>
            <small class="text-muted d-block mb-3">Track Court Owner approvals in real time, download Official Receipts as a picture (PNG), cancel reservations if plans change, or rate courts you played at.</small>
            <?php if (!$isLoggedIn): ?>
                <div class="alert alert-info small mb-0">Please <a href="login.php" class="fw-bold">sign in as a Player</a> to view, cancel, or download receipts for your reservations.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table tbl align-middle small" id="tblMyBookings">
                        <thead><tr><th>Booking &amp; Receipt</th><th>Court Venue</th><th>Court #</th><th>Schedule</th><th>Payment</th><th>Amount</th><th>Status</th><th>Owner Remarks</th><th>Actions</th></tr></thead>
                        <tbody></tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- MODAL: OFFICIAL RECEIPT PREVIEW & DOWNLOAD AS PICTURE (PNG) -->
<div class="modal fade" id="modalReceipt" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow border-0">
            <div class="modal-header border-0 pb-0">
                <h6 class="modal-title fw-bold text-muted"><i class="bi bi-receipt-cutoff me-1"></i>Official Digital Receipt</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body pt-2">
                <div class="rcpt-card">
                    <div class="rcpt-head">
                        <h5>MatiPickle Official Receipt</h5>
                        <p>City of Mati, Davao Oriental Pickleball Booking Platform</p>
                        <div class="rcpt-badge" id="rcptBadge">Paid • Approved</div>
                    </div>
                    <table class="rcpt-table" id="rcptRowsTable"></table>
                    <div class="rcpt-total"><span>TOTAL PAID</span><span id="rcptTotalAmt">₱0.00</span></div>
                    <div class="rcpt-foot" id="rcptFootNote">Present this receipt slip at the pickleball court reception desk.</div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light btn-pill px-3" data-bs-dismiss="modal">Close</button>
                <button type="button" id="btnDownloadReceiptPng" class="btn btn-navy btn-pill flex-fill py-2 fw-bold">
                    <i class="bi bi-download me-2"></i>Download as Picture (PNG)
                </button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL: PHOTO GALLERY & REVIEWS (LARGE FULL-VIEW + THUMBNAILS) -->
<div class="modal fade" id="modalGallery" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content shadow">
            <div class="modal-header">
                <div><h5 class="modal-title fw-bold mb-0" id="galCourtName">Court Photos &amp; Reviews</h5><small class="text-muted" id="galCourtMeta"></small></div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <!-- Large Full-Picture Viewer (No Cropping) -->
                <div class="gallery-stage mb-2" id="galMainStage" title="Click to view full screen">
                    <div class="gallery-stage-top">
                        <span class="gallery-pill" id="galCounter">1 / 1</span>
                        <button type="button" class="gallery-pill" id="btnOpenLightbox"><i class="bi bi-arrows-fullscreen me-1"></i>View Fullscreen</button>
                    </div>
                    <button type="button" class="gallery-nav-btn prev" id="galPrevBtn" aria-label="Previous photo"><i class="bi bi-chevron-left"></i></button>
                    <img id="galMainImg" src="" alt="Court Photo">
                    <button type="button" class="gallery-nav-btn next" id="galNextBtn" aria-label="Next photo"><i class="bi bi-chevron-right"></i></button>
                </div>
                <div class="d-flex justify-content-between align-items-center mb-3 px-1">
                    <span class="small fw-bold text-dark" id="galMainCaption"></span>
                    <span class="small text-muted">Click any photo below to preview or click image for full screen</span>
                </div>

                <!-- All Court Photos Thumbnails -->
                <div class="row g-2 mb-3" id="galPhotosGrid"></div>
                <hr>
                <h6 class="fw-bold mb-2"><i class="bi bi-star-fill text-warning me-1"></i>Verified Player Reviews</h6>
                <div id="galReviewsList" class="small"></div>
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-light btn-pill px-4" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-lime px-4" id="btnBookFromGallery">Book This Court</button>
            </div>
        </div>
    </div>
</div>

<!-- FULL-SCREEN PHOTO LIGHTBOX -->
<div class="photo-lightbox" id="photoLightbox" role="dialog" aria-modal="true">
    <div class="lb-topbar">
        <div>
            <div class="fw-bold" id="lbTitle">Court Photo</div>
            <div class="small text-white-50" id="lbCounter">1 of 1</div>
        </div>
        <button type="button" class="lb-close-btn" id="btnCloseLightbox"><i class="bi bi-x-lg me-1"></i>Close (Esc)</button>
    </div>
    <div class="lb-img-wrap" id="lbBackdrop">
        <button type="button" class="gallery-nav-btn prev" id="lbPrevBtn" aria-label="Previous photo"><i class="bi bi-chevron-left"></i></button>
        <img id="lbImg" src="" alt="Full Size Court Photo">
        <button type="button" class="gallery-nav-btn next" id="lbNextBtn" aria-label="Next photo"><i class="bi bi-chevron-right"></i></button>
    </div>
    <div class="text-center text-white small fw-semibold pb-1" id="lbCaption"></div>
</div>

<!-- MODAL: BOOK COURT (PAY AT VENUE) -->
<div class="modal fade" id="modalBook" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow">
            <div class="modal-header border-0 pb-0">
                <div><h5 class="modal-title fw-bold" id="bkCourtTitle">Book a Pickleball Court</h5><small class="text-muted" id="bkCourtAddr"></small></div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="bkCourtId">
                <div class="row g-2 mb-2">
                    <div class="col-6"><label class="form-label small fw-bold">Play Date</label><input type="date" id="bkDate" class="form-control form-control-sm"></div>
                    <div class="col-6"><label class="form-label small fw-bold">Court Number</label><select id="bkCourtNum" class="form-select form-select-sm"></select></div>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6"><label class="form-label small fw-bold">Start Time</label><input type="time" id="bkStart" class="form-control form-control-sm" value="08:00"></div>
                    <div class="col-6"><label class="form-label small fw-bold">End Time</label><input type="time" id="bkEnd" class="form-control form-control-sm" value="10:00"></div>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-7"><label class="form-label small fw-bold">Booking Type</label>
                        <select id="bkType" class="form-select form-select-sm"><option value="Court Rental">Court Rental (Hourly)</option><option value="Open Play Entrance">Open Play Entrance (Per Player)</option></select></div>
                    <div class="col-5"><label class="form-label small fw-bold">Players</label><input type="number" id="bkPlayers" class="form-control form-control-sm" value="4" min="1" max="16"></div>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-12">
                        <label class="form-label small fw-bold">Payment Option</label>
                        <select id="bkPayMethod" class="form-select form-select-sm">
                            <option value="Pay at Venue" selected>Pay at Venue (Cash — Court Owner issues receipt personally)</option>
                        </select>
                    </div>
                </div>
                <div id="bkConflict" class="alert alert-danger small py-2 d-none"></div>
                <div class="rounded-4 p-3 d-flex justify-content-between align-items-center mt-2" style="background:#f1f6e4">
                    <div><div class="small fw-bold">Total Amount</div><div class="small text-success" id="bkRateNote">Standard hourly rate</div></div>
                    <div class="fs-3 fw-bold" id="bkEstTotal">₱180.00</div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button id="btnSubmitBooking" class="btn btn-lime w-100 py-3 fs-6"><i class="bi bi-check-circle-fill me-1"></i> Confirm Booking Request</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL: RATE & REVIEW COURT -->
<div class="modal fade" id="modalReview" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow">
            <div class="modal-header border-0 pb-0">
                <div><h5 class="modal-title fw-bold mb-0" id="revTitle">Rate Pickleball Court</h5><small class="text-muted">Verified player review</small></div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="revCourtId">
                <div class="mb-2">
                    <label class="form-label small fw-bold">Star Rating</label>
                    <select id="revRating" class="form-select">
                        <option value="5">5 Stars — Excellent</option>
                        <option value="4">4 Stars — Very Good</option>
                        <option value="3">3 Stars — Good</option>
                        <option value="2">2 Stars — Fair</option>
                        <option value="1">1 Star — Needs Improvement</option>
                    </select>
                </div>
                <div>
                    <label class="form-label small fw-bold">Your Review Comment</label>
                    <textarea id="revComment" class="form-control" rows="3" placeholder="Share court surface, lighting, and venue experience..."></textarea>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button id="btnSubmitReview" class="btn btn-lime w-100 py-2">Submit Verified Review</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL: LOCATION PERMISSION / ENABLE SYSTEM LOCATION SETTINGS -->
<div class="modal fade" id="modalLocationPrompt" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold"><i class="bi bi-geo-alt-fill text-danger me-2"></i>Turn On Location Services</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body small">
                <p class="mb-2">MatiPickle needs your device GPS / Location Services enabled to auto-detect your current place in the City of Mati, track your live movement on the map, and calculate the accurate nearest court.</p>
                <div class="p-3 rounded-3 bg-light mb-2">
                    <div class="fw-bold mb-1">How to enable Location:</div>
                    <ol class="mb-0 ps-3">
                        <li><strong>Device Settings:</strong> Turn ON <em>Location</em> in Windows Settings (Privacy &amp; Security &rarr; Location) or Phone Quick Settings.</li>
                        <li><strong>Browser Permission:</strong> Click the lock/site icon beside the address bar &rarr; set <strong>Location</strong> to <strong>Allow</strong>.</li>
                    </ol>
                </div>
                <p class="text-muted mb-0">Click <strong>Enable &amp; Detect Now</strong> once turned on, or select your Mati Barangay manually in the filter bar.</p>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button class="btn btn-light btn-pill" data-bs-dismiss="modal">Close</button>
                <button class="btn btn-lime btn-pill px-4" id="btnRetryGpsDetect"><i class="bi bi-crosshair me-1"></i>Enable &amp; Detect Now</button>
            </div>
        </div>
    </div>
</div>

<div class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index:3000" id="toastBox"></div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="assets/js/mati_barangays.js?v=6"></script>
<script src="assets/js/common.js?v=7"></script>
<script src="assets/js/realtime.js"></script>
<script src="assets/js/mati_map.js?v=6"></script>
<script>
const API_KEY           = <?= json_encode(PICKLE_API_KEY, $jsonFlags) ?>;
const IS_LOGGED_IN      = <?= $isLoggedIn ? 'true' : 'false' ?>;
const CURRENT_USER_NAME = <?= json_encode($fullName, $jsonFlags) ?>;
const MATI_CENTER       = [<?= (float)MATI_DEFAULT_LAT ?>, <?= (float)MATI_DEFAULT_LNG ?>];
const MATI_BOUNDS       = [[<?= (float)MATI_MIN_LAT ?>, <?= (float)MATI_MIN_LNG ?>], [<?= (float)MATI_MAX_LAT ?>, <?= (float)MATI_MAX_LNG ?>]];

$.ajaxSetup({
    beforeSend: function (xhr, s) {
        if (!/^https?:\/\//i.test(s.url) || s.url.indexOf(location.origin) === 0) xhr.setRequestHeader('X-API-KEY', API_KEY);
    }
});

// Live Philippine Standard Time Clock
(function updateLiveClock() {
    const el = document.getElementById('liveClockText');
    if (el) {
        el.textContent = new Date().toLocaleTimeString('en-PH', {
            timeZone: 'Asia/Manila',
            hour: 'numeric',
            minute: '2-digit',
            second: '2-digit',
            hour12: true
        });
    }
    setTimeout(updateLiveClock, 1000);
})();

$(function () {
    populateBarangaySelect('#filterBarangay', true);

    let courtsData = [];
    let myBookingsData = [];
    let selectedDate = MP.fmtDate(new Date());
    let weekOffset = 0;
    let userLat = null, userLng = null;
    let sortByNearest = false;
    let activeModalCourt = null;
    let activeReceiptBooking = null;
    let galleryCourtId = null;
    let galleryPhotos = [];
    let galleryIndex = 0;
    let galleryCourtTitle = '';

    const notifBell = IS_LOGGED_IN ? new NotificationBell({
        badgeSel: '#playerNotifBadge',
        listSel: '#playerNotifList',
        markAllSel: '#playerMarkAllRead'
    }) : null;

    // Shared Live Mati Map instance
    const liveMap = new MatiLiveMap({
        containerId: 'matiCourtMap',
        cardId: 'mapCard',
        role: 'player',
        bounds: MATI_BOUNDS,
        center: MATI_CENTER,
        builtinControls: false,
        onPosition: (pos) => {
            userLat = pos.lat;
            userLng = pos.lng;
            computeDistancesAndSort();
        },
        onLocationError: () => {
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modalLocationPrompt')).show();
        }
    });

    // =========================================================================
    // OFFICIAL RECEIPT PREVIEW + CONVERT & DOWNLOAD DIRECTLY AS PICTURE (PNG)
    // =========================================================================
    function buildReceiptData(b) {
        const playerName = (b.player_name && String(b.player_name).trim()) ? b.player_name : CURRENT_USER_NAME;
        const receiptNo  = b.receipt_no || 'PENDING';
        const fileCode   = String(b.receipt_no || b.booking_ref || 'receipt').replace(/[^A-Za-z0-9_-]/g, '');

        const rows = [
            ['Official Receipt #', receiptNo],
            ['Booking Reference', b.booking_ref || ''],
            ['Venue', b.court_name || ''],
            ['Court Owner', b.owner_name || ''],
            ['Barangay', b.barangay || ''],
            ['Player / Customer', playerName],
            ['Court & Type', `Court #${b.court_number || 1} (${b.booking_type || ''})`],
            ['Schedule', `${b.booking_date || ''} | ${String(b.start_time || '').slice(0, 5)} - ${String(b.end_time || '').slice(0, 5)}`],
            ['Payment Method', b.payment_method || 'Pay at Venue']
        ];
        if (b.payment_reference) rows.push(['Payment Ref #', b.payment_reference]);
        rows.push(['Paid At', b.paid_at || new Date().toLocaleString()]);

        return {
            badge: `${b.payment_status || 'Paid'} • ${b.status || ''}`,
            rows,
            total: MP.peso2(b.total_amount),
            remarks: b.owner_remarks || '',
            filename: `MatiPickle-Receipt-${fileCode}.png`
        };
    }

    function openReceiptModal(b) {
        activeReceiptBooking = b;
        const data = buildReceiptData(b);

        $('#rcptBadge').text(data.badge);
        $('#rcptRowsTable').html(data.rows.map(([k, v]) =>
            `<tr><td>${MP.esc(k)}</td><td class="r">${MP.esc(v)}</td></tr>`
        ).join(''));
        $('#rcptTotalAmt').text(data.total);
        $('#rcptFootNote').html(
            'Present this receipt slip at the pickleball court reception desk.' +
            (data.remarks ? '<br>' + MP.esc(data.remarks) : '')
        );

        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalReceipt')).show();
    }

    function downloadReceiptAsPng(b) {
        const data = buildReceiptData(b);

        function drawRoundRect(ctx, x, y, w, h, r) {
            ctx.beginPath();
            ctx.moveTo(x + r, y);
            ctx.lineTo(x + w - r, y);
            ctx.quadraticCurveTo(x + w, y, x + w, y + r);
            ctx.lineTo(x + w, y + h - r);
            ctx.quadraticCurveTo(x + w, y + h, x + w - r, y + h);
            ctx.lineTo(x + r, y + h);
            ctx.quadraticCurveTo(x, y + h, x, y + h - r);
            ctx.lineTo(x, y + r);
            ctx.quadraticCurveTo(x, y, x + r, y);
            ctx.closePath();
        }

        function wrapLines(ctx, text, maxW) {
            if (!text) return [];
            const words = String(text).split(/\s+/), lines = [];
            let line = '';
            for (const word of words) {
                const test = line ? line + ' ' + word : word;
                if (ctx.measureText(test).width > maxW && line) {
                    lines.push(line);
                    line = word;
                } else {
                    line = test;
                }
            }
            if (line) lines.push(line);
            return lines;
        }

        const scale = 2;
        const width = 520;
        const pad = 28;
        const boxX = pad, boxY = pad, boxW = width - pad * 2;
        const innerL = boxX + 24, innerR = boxX + boxW - 24;
        const fontFamily = '"Plus Jakarta Sans", Arial, sans-serif';

        const tmp = document.createElement('canvas').getContext('2d');
        tmp.font = `12px ${fontFamily}`;
        const remarkLines = wrapLines(tmp, data.remarks, boxW - 48);

        const rowH = 31;
        const boxH = 132 + (data.rows.length * rowH) + 64 + 34 + (remarkLines.length * 17) + 22;
        const height = boxH + pad * 2;

        const canvas = document.createElement('canvas');
        canvas.width = width * scale;
        canvas.height = height * scale;
        const ctx = canvas.getContext('2d');
        ctx.scale(scale, scale);

        // Background
        ctx.fillStyle = '#f8fafc';
        ctx.fillRect(0, 0, width, height);

        // Outer receipt card
        drawRoundRect(ctx, boxX, boxY, boxW, boxH, 14);
        ctx.fillStyle = '#ffffff';
        ctx.fill();
        ctx.lineWidth = 2;
        ctx.strokeStyle = '#102655';
        ctx.stroke();

        // Header
        const cx = width / 2;
        ctx.textAlign = 'center';
        ctx.fillStyle = '#102655';
        ctx.font = `800 21px ${fontFamily}`;
        ctx.fillText('MatiPickle Official Receipt', cx, boxY + 40);

        ctx.fillStyle = '#64748b';
        ctx.font = `12px ${fontFamily}`;
        ctx.fillText('City of Mati, Davao Oriental Pickleball Booking Platform', cx, boxY + 60);

        // Status badge
        ctx.font = `700 12px ${fontFamily}`;
        const badgeW = ctx.measureText(data.badge).width + 26;
        drawRoundRect(ctx, cx - badgeW / 2, boxY + 72, badgeW, 24, 12);
        ctx.fillStyle = '#dcfce7';
        ctx.fill();
        ctx.fillStyle = '#15803d';
        ctx.fillText(data.badge, cx, boxY + 88);

        // Dashed divider
        ctx.save();
        ctx.setLineDash([6, 4]);
        ctx.beginPath();
        ctx.moveTo(innerL, boxY + 114);
        ctx.lineTo(innerR, boxY + 114);
        ctx.lineWidth = 1.8;
        ctx.strokeStyle = '#cbd5e1';
        ctx.stroke();
        ctx.restore();

        // Rows
        let y = boxY + 140;
        data.rows.forEach(([label, val]) => {
            ctx.textAlign = 'left';
            ctx.fillStyle = '#0f172a';
            ctx.font = `13px ${fontFamily}`;
            ctx.fillText(label, innerL, y);

            ctx.textAlign = 'right';
            ctx.font = `700 13px ${fontFamily}`;
            ctx.fillText(String(val), innerR, y);

            ctx.beginPath();
            ctx.moveTo(innerL, y + 10);
            ctx.lineTo(innerR, y + 10);
            ctx.lineWidth = 1;
            ctx.strokeStyle = '#f1f5f9';
            ctx.stroke();

            y += rowH;
        });

        // Total Paid divider + text
        const totLineY = y + 6;
        ctx.beginPath();
        ctx.moveTo(innerL, totLineY);
        ctx.lineTo(innerR, totLineY);
        ctx.lineWidth = 2;
        ctx.strokeStyle = '#102655';
        ctx.stroke();

        const totTextY = totLineY + 28;
        ctx.fillStyle = '#102655';
        ctx.font = `800 18px ${fontFamily}`;
        ctx.textAlign = 'left';
        ctx.fillText('TOTAL PAID', innerL, totTextY);
        ctx.textAlign = 'right';
        ctx.fillText(data.total, innerR, totTextY);

        // Footer & Remarks
        let fy = totTextY + 32;
        ctx.textAlign = 'center';
        ctx.fillStyle = '#64748b';
        ctx.font = `11.5px ${fontFamily}`;
        ctx.fillText('Present this receipt slip at the pickleball court reception desk.', cx, fy);
        remarkLines.forEach(line => {
            fy += 17;
            ctx.fillText(line, cx, fy);
        });

        // Convert canvas to PNG picture and download immediately
        const triggerDownload = (url, revoke = false) => {
            const a = document.createElement('a');
            a.download = data.filename;
            a.href = url;
            document.body.appendChild(a);
            a.click();
            a.remove();
            if (revoke) setTimeout(() => URL.revokeObjectURL(url), 1500);
            MP.toast('Receipt downloaded as picture (PNG)!');
        };

        if (canvas.toBlob) {
            canvas.toBlob(blob => {
                if (blob) triggerDownload(URL.createObjectURL(blob), true);
                else triggerDownload(canvas.toDataURL('image/png'), false);
            }, 'image/png');
        } else {
            triggerDownload(canvas.toDataURL('image/png'), false);
        }
    }

    $('#btnDownloadReceiptPng').click(function () {
        if (activeReceiptBooking) downloadReceiptAsPng(activeReceiptBooking);
    });

    function buildDateStrip() {
        const today = new Date(); today.setHours(0, 0, 0, 0);
        const monday = new Date(today);
        monday.setDate(today.getDate() - ((today.getDay() + 6) % 7) + weekOffset * 7);
        const todayIso = MP.fmtDate(today);
        let html = '';
        for (let i = 0; i < 7; i++) {
            const d = new Date(monday); d.setDate(monday.getDate() + i);
            const iso = MP.fmtDate(d), past = iso < todayIso;
            html += `<div class="date-pill ${iso === selectedDate ? 'active' : ''} ${past ? 'past' : ''}" data-date="${iso}" ${past ? 'data-past="1"' : ''}>
                <div class="dow">${d.toLocaleDateString('en-US', { weekday: 'short' })}</div><div class="dom">${d.getDate()}</div></div>`;
        }
        $('#dateStrip').html(html);
        const end = new Date(monday); end.setDate(monday.getDate() + 6);
        $('#weekLabel').text(monday.toLocaleDateString('en-US', { month: 'long', day: 'numeric' }) + ' – ' + end.toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' }) + '  •  Selected: ' + selectedDate);
        $('#weekPrev').prop('disabled', weekOffset <= 0).css('opacity', weekOffset <= 0 ? .3 : 1);
    }

    $('#weekPrev').click(() => { if (weekOffset > 0) { weekOffset--; buildDateStrip(); } });
    $('#weekNext').click(() => { if (weekOffset < 8) { weekOffset++; buildDateStrip(); } });
    $(document).on('click', '.date-pill', function () {
        if ($(this).data('past')) { MP.toast('Please select today or a future date.', false); return; }
        selectedDate = $(this).data('date');
        buildDateStrip();
        loadCourts(false);
    });

    function placeMap(slotId) {
        const card = document.getElementById('mapCard'), slot = document.getElementById(slotId);
        if (card.parentElement !== slot) slot.appendChild(card);
        if (liveMap.map) setTimeout(() => liveMap.map.invalidateSize(true), 100);
    }

    $('.nav-tab-btn').click(function () {
        $('.nav-tab-btn').removeClass('active'); $(this).addClass('active');
        $('.portal-sec').addClass('d-none');
        const target = $(this).data('sec');
        $('#' + target).removeClass('d-none');
        if (target === 'secMap') placeMap('mapSlotFull');
        if (target === 'secCourts') placeMap('mapSlotCourts');
    });

    $('#btnSavePlayerCookie').click(function () {
        $.ajax({
            url: 'api/auth.php', type: 'POST', contentType: 'application/json',
            data: JSON.stringify({ action: 'save_cookies', skill_level: $('#cookieSkillFilter').val() }),
            success: (res) => { MP.toast(res.message); loadOpenPlays(); },
            error: MP.fail
        });
    });

    function computeDistancesAndSort() {
        courtsData.forEach(c => {
            c.distance_km = (userLat !== null && userLng !== null)
                ? MP.haversineKm(userLat, userLng, parseFloat(c.latitude), parseFloat(c.longitude))
                : null;
        });
        if (sortByNearest && userLat !== null) {
            courtsData.sort((a, b) => (a.distance_km ?? 999) - (b.distance_km ?? 999));
        }
    }

    function detectClosestMatiBarangay(lat, lng) {
        let best = window.MATI_BARANGAYS[4];
        let minD = 999;
        window.MATI_BARANGAYS.forEach(b => {
            const d = MP.haversineKm(lat, lng, b.lat, b.lng);
            if (d < minD) { minD = d; best = b; }
        });
        return best;
    }

    function runLiveGpsAction(mode) {
        liveMap.init();
        liveMap.startLiveTracking(true, (loc) => {
            userLat = loc.lat;
            userLng = loc.lng;
            sortByNearest = true;
            computeDistancesAndSort();
            const nearBrgy = detectClosestMatiBarangay(loc.lat, loc.lng);
            const filtered = getFilteredCourts();

            const placeTxt = loc.inMati
                ? `Detected near Barangay ${nearBrgy.name}, City of Mati`
                : `GPS outside Mati City — anchored to Mati Center (Brgy. Central)`;
            $('#nearestStatusText').html(`<span class="text-success fw-bold"><i class="bi bi-broadcast me-1"></i>${MP.esc(placeTxt)} • Sorted by nearest</span>`);

            updateFollowButtonUI(true);
            applyFiltersAndRender(false);

            if (filtered.length) {
                const closest = filtered[0];
                if (mode === 'nearest_route') {
                    $('#btnNavMap').click();
                    setTimeout(() => liveMap.drawRoute(parseFloat(closest.latitude), parseFloat(closest.longitude), closest.court_name), 220);
                } else if (mode === 'nearest') {
                    liveMap.map.fitBounds([[loc.lat, loc.lng], [parseFloat(closest.latitude), parseFloat(closest.longitude)]], { padding: [70, 70], maxZoom: 16 });
                }
                MP.toast(`${placeTxt}. Nearest court: ${closest.court_name} (${closest.distance_km.toFixed(2)} km)`);
            }
        });
    }

    function updateFollowButtonUI(on) {
        $('#btnToggleFollowMe')
            .toggleClass('btn-primary text-white', on)
            .toggleClass('btn-light', !on)
            .html(`<i class="bi bi-broadcast me-1"></i>Follow Me: ${on ? 'ON' : 'OFF'}`);
    }

    $('#btnFindNearest').click(() => runLiveGpsAction('nearest'));
    $('#btnAutoDetectPlace, #btnMapAutoDetect').click(() => runLiveGpsAction('autodetect'));
    $('#btnUseMyLocation').click(() => runLiveGpsAction('nearest_route'));
    $('#btnRetryGpsDetect').click(() => {
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalLocationPrompt')).hide();
        runLiveGpsAction('autodetect');
    });

    $('#btnToggleFollowMe').click(function () {
        liveMap.init();
        const on = liveMap.toggleFollowMe();
        updateFollowButtonUI(on);
        if (on) MP.toast('Follow-Me Live GPS Tracking enabled! The map will now follow your movement.');
    });

    $('.map-layer-btn').click(function () {
        $('.map-layer-btn').removeClass('btn-dark').addClass('btn-light');
        $(this).removeClass('btn-light').addClass('btn-dark');
        liveMap.setLayer($(this).data('layer'));
    });

    $('#btnResetMatiView').click(() => liveMap.resetOverview());
    $('#mapCard').on('click', '.btn-close-nav', () => liveMap.clearRoute());
    $('#mapCard').on('click', '.btn-nav-mode', function () {
        const mode = $(this).data('mode');
        $('.btn-nav-mode').removeClass('btn-primary').addClass('btn-outline-secondary');
        $(this).removeClass('btn-outline-secondary').addClass('btn-primary');
        if (liveMap.activeDest) {
            liveMap.drawRoute(liveMap.activeDest.lat, liveMap.activeDest.lng, liveMap.activeDest.name, mode);
        }
    });

    function populateOwnerFilter() {
        const owners = [...new Set(courtsData.map(c => c.owner_name).filter(Boolean))].sort();
        const $sel = $('#filterOwnerName');
        const prev = $sel.val();
        $sel.html('<option value="">All Court Owners</option>' + owners.map(o => `<option value="${MP.esc(o)}">${MP.esc(o)}</option>`).join(''));
        if (prev) $sel.val(prev);
    }

    function getFilteredCourts() {
        const q     = ($('#courtSearch').val() || '').toLowerCase().trim();
        const win   = $('#timeWindowFilter').val();
        const brgy  = $('#filterBarangay').val();
        const owner = $('#filterOwnerName').val();
        const st    = $('#filterLiveStatus').val();

        return courtsData.filter(c => {
            if (q) {
                const hay = (c.court_name + ' ' + c.barangay + ' ' + c.barangay_address + ' ' + c.owner_name + ' ' + c.surface_type + ' ' + (c.amenities || '') + ' ' + (c.contact_phone || '')).toLowerCase();
                if (!hay.includes(q)) return false;
            }
            if (brgy && (c.barangay || '') !== brgy) return false;
            if (owner && (c.owner_name || '') !== owner) return false;
            if (st === 'FAV' && !c.is_favorite) return false;
            if (st && st !== 'FAV' && (c.live_status?.code || c.status) !== st) return false;

            if (win !== 'ALL') {
                const slots = (c.slots || []).filter(s => {
                    const h = parseInt(s.start_time.slice(0, 2), 10);
                    return win === 'DAYTIME' ? (h >= 8 && h < 17) : (h >= 17);
                });
                if (!slots.some(s => s.is_available)) return false;
            }
            return true;
        });
    }

    function applyFiltersAndRender(fitBounds = false) {
        const filtered = getFilteredCourts();
        $('#tracedCourtCount').text(filtered.length);
        renderCourtsGrid(filtered);
        renderMapList(filtered);
        if (!liveMap.map) liveMap.init();
        liveMap.plotCourts(filtered, fitBounds);
    }

    $('#courtSearch').on('input', () => applyFiltersAndRender(false));
    $('#timeWindowFilter, #filterBarangay, #filterOwnerName, #filterLiveStatus').on('change', function () {
        const isMapFilter = this.id === 'filterBarangay' || this.id === 'filterOwnerName';
        applyFiltersAndRender(isMapFilter);
    });

    function loadCourts(fitInitial = true) {
        $.getJSON('api/courts.php', { date: selectedDate }, function (res) {
            courtsData = res.data || [];
            computeDistancesAndSort();
            populateOwnerFilter();
            applyFiltersAndRender(fitInitial && !liveMap.map);
        });
    }

    function renderCourtsGrid(list) {
        const win = $('#timeWindowFilter').val();
        const html = list.map(c => {
            const slots = (c.slots || []).filter(s => {
                const h = parseInt(s.start_time.slice(0, 2), 10);
                if (win === 'DAYTIME') return h >= 8 && h < 17;
                if (win === 'EVENING') return h >= 17;
                return true;
            });

            const ls = c.live_status || { code: 'Open', label: 'Open', pin_color: '#16a34a' };
            const pillCls = ls.code === 'Open' ? 'open' : (ls.code === 'Busy' ? 'busy' : 'bad');
            const statusHtml = `<span class="status-pill ${pillCls}">${MP.esc(ls.label)}</span>`;

            const photos = c.photos || [];
            const cover = (photos[0] && photos[0].file_path) || c.cover_photo;
            const dist = (c.distance_km !== null && c.distance_km !== undefined)
                ? `<span class="dist-badge"><i class="bi bi-cursor-fill me-1"></i>${c.distance_km.toFixed(2)} km</span>` : '';
            const favBtn = IS_LOGGED_IN
                ? `<button type="button" class="fav-btn ${c.is_favorite ? 'active' : ''}" data-court="${c.court_id}" title="Save Favorite"><i class="bi ${c.is_favorite ? 'bi-heart-fill' : 'bi-heart'}"></i></button>` : '';

            const chip = s => {
                if (!s.is_available) return `<span class="slot-chip busy" title="${s.is_past ? 'Time passed' : 'All courts booked'}">${MP.esc(s.label)}</span>`;
                const free = (s.free_court_nums || []).map(n => 'Court #' + n).join(', ');
                const defNum = (s.free_court_nums && s.free_court_nums.length) ? s.free_court_nums[0] : 1;
                return `<button class="slot-chip ${s.is_peak ? 'peak' : ''} btn-pick-slot" title="Free: ${MP.esc(free)}"
                    data-court="${c.court_id}" data-cnum="${defNum}" data-start="${MP.esc(s.start_time.slice(0,5))}" data-end="${MP.esc(s.end_time.slice(0,5))}">${MP.esc(s.label)}</button>`;
            };

            const freeSlots = slots.filter(s => s.is_available), busySlots = slots.filter(s => !s.is_available);
            const shown = freeSlots.slice(0, 4), hidden = freeSlots.slice(4).concat(busySlots);
            const moreLbl = hidden.length ? `+${hidden.length} more` : '';
            const slotsHtml = slots.length
                ? shown.map(chip).join('') + (hidden.length ? `<span class="slots-extra">${hidden.map(chip).join('')}</span><button class="slot-chip more btn-toggle-slots" data-label="${moreLbl}">${moreLbl}</button>` : '')
                : '<span class="small text-muted">No playable slots on this date.</span>';

            const amenitiesHtml = (c.amenities_list || []).slice(0, 5).map(a => `<span class="amenity-tag">${MP.esc(a)}</span>`).join('');
            const closedTxt = (c.closed_days && c.closed_days !== 'None') ? ` &bull; <span class="text-danger fw-semibold">Closed: ${MP.esc(c.closed_days)}</span>` : ' &bull; Open Daily';

            return `<div class="court-card">
                <div class="cc-photo btn-open-gallery" data-court="${c.court_id}">
                    <img src="${MP.esc(cover)}" alt="${MP.esc(c.court_name)}" onerror="this.style.display='none'">
                    ${dist}${favBtn}<span class="photo-count-badge"><i class="bi bi-camera-fill me-1"></i>${photos.length || 1}</span>
                </div>
                <div class="cc-body">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <div>
                            <h3 class="cc-name">${MP.esc(c.court_name)}</h3>
                            <div class="small text-muted fw-semibold"><i class="bi bi-person-badge me-1"></i>${MP.esc(c.owner_name)} &bull; <span class="text-primary">Brgy. ${MP.esc(c.barangay)}</span></div>
                        </div>
                        <div class="cc-tools">
                            <button class="icon-btn btn-go-directions" title="In-App Navigation" data-lat="${MP.esc(c.latitude)}" data-lng="${MP.esc(c.longitude)}" data-name="${MP.esc(c.court_name)}"><i class="bi bi-sign-turn-right-fill"></i></button>
                            <a class="icon-btn" title="Open in Google Maps" target="_blank" href="${MP.esc(c.directions && c.directions.google_maps_url)}"><i class="bi bi-map"></i></a>
                        </div>
                    </div>
                    <div class="mt-2">${statusHtml}</div>
                    <div class="cc-price">${MP.peso0(c.hourly_rate)}<small>/hr</small> <small class="ms-1">Open Play ${MP.peso0(c.open_play_fee)}</small></div>
                    <div class="cc-meta mt-1"><i class="bi bi-star-fill text-warning"></i> <b>${MP.esc(c.rating)}</b> (${MP.esc(c.reviews_count)}) &bull; ${MP.esc(c.barangay_address)}${closedTxt}</div>
                    <div class="mt-1">${amenitiesHtml}</div>
                    <div class="cc-label">Available Time Slots <span class="text-muted small fw-normal">(${MP.esc(String(c.open_time).slice(0,5))} – ${MP.esc(String(c.close_time).slice(0,5))})</span></div>
                    <div class="slot-chips mb-3">${slotsHtml}</div>
                    <button class="btn btn-lime btn-reserve btn-open-book" data-court="${c.court_id}">Book Court</button>
                </div>
            </div>`;
        }).join('');

        $('#courtsGrid').html(html || '<div class="empty mp-card"><i class="bi bi-search"></i>No pickleball courts match your search or filters.</div>');
    }

    function renderMapList(list) {
        $('#mapCourtList').html(list.map(c => {
            const ls = c.live_status || { code: 'Open', short: 'Open', pin_color: '#16a34a' };
            const kind = ls.code === 'Open' ? 'ok' : (ls.code === 'Busy' ? 'wait' : 'bad');
            return `<div class="map-list-item">
                <div class="d-flex gap-2 align-items-center mb-2">
                    <img src="${MP.esc(c.cover_photo)}" class="rounded-3 btn-open-gallery" data-court="${c.court_id}" style="width:56px;height:56px;object-fit:cover;cursor:pointer" alt="">
                    <div class="flex-fill min-w-0">
                        <div class="d-flex justify-content-between align-items-start gap-1">
                            <div class="fw-bold text-truncate">${MP.esc(c.court_name)}</div>
                            ${MP.pill(ls.short || ls.code, kind)}
                        </div>
                        <div class="small text-muted text-truncate">Brgy. ${MP.esc(c.barangay)} &bull; ${MP.esc(c.owner_name)}</div>
                        <div class="small fw-semibold text-primary">${MP.peso0(c.hourly_rate)}/hr ${c.distance_km != null ? '• <b>' + c.distance_km.toFixed(2) + ' km</b>' : ''}</div>
                    </div>
                </div>
                <div class="d-flex gap-2">
                    <button class="btn btn-sm btn-lime flex-fill btn-open-book" data-court="${c.court_id}">Book Court</button>
                    <button class="btn btn-sm btn-navy flex-fill btn-draw-route" data-lat="${MP.esc(c.latitude)}" data-lng="${MP.esc(c.longitude)}" data-name="${MP.esc(c.court_name)}">Navigate</button>
                </div></div>`;
        }).join('') || '<div class="empty"><i class="bi bi-geo-alt"></i>No courts match this filter.</div>');
    }

    // Favorites toggle
    $(document).on('click', '.fav-btn', function (e) {
        e.stopPropagation();
        if (!IS_LOGGED_IN) { window.location.href = 'login.php'; return; }
        const cid = $(this).data('court');
        $.ajax({
            url: 'api/favorites.php', type: 'POST', contentType: 'application/json',
            data: JSON.stringify({ court_id: cid }),
            success: (res) => { MP.toast(res.message); loadCourts(false); },
            error: MP.fail
        });
    });

    // Gallery + Large Full-View Viewer + Fullscreen Lightbox + Reviews
    function renderGalleryStage() {
        if (!galleryPhotos.length) return;
        if (galleryIndex < 0) galleryIndex = galleryPhotos.length - 1;
        if (galleryIndex >= galleryPhotos.length) galleryIndex = 0;

        const cur = galleryPhotos[galleryIndex];
        const caption = cur.caption || galleryCourtTitle;
        const multi = galleryPhotos.length > 1;

        $('#galMainImg').attr('src', cur.file_path);
        $('#galMainCaption').text(caption);
        $('#galCounter').text(`${galleryIndex + 1} / ${galleryPhotos.length}`);
        $('#galPrevBtn, #galNextBtn').toggle(multi);

        $('#lbImg').attr('src', cur.file_path);
        $('#lbTitle').text(galleryCourtTitle);
        $('#lbCaption').text(caption);
        $('#lbCounter').text(`Photo ${galleryIndex + 1} of ${galleryPhotos.length}`);
        $('#lbPrevBtn, #lbNextBtn').toggle(multi);

        $('.gallery-thumb-card').removeClass('active');
        $(`.gallery-thumb-card[data-idx="${galleryIndex}"]`).addClass('active');
    }

    function openGallery(courtId) {
        const c = courtsData.find(x => String(x.court_id) === String(courtId));
        if (!c) return;
        galleryCourtId = c.court_id;
        galleryCourtTitle = c.court_name;
        $('#galCourtName').text(c.court_name);
        $('#galCourtMeta').text(`Brgy. ${c.barangay} • ${c.barangay_address} • Owner: ${c.owner_name}`);

        galleryPhotos = (c.photos && c.photos.length)
            ? c.photos
            : [{ file_path: c.cover_photo, caption: c.court_name, is_cover: 1 }];
        galleryIndex = 0;

        $('#galPhotosGrid').html(galleryPhotos.map((p, idx) => `
            <div class="col-6 col-sm-4 col-md-3">
                <div class="gallery-thumb-card ${idx === 0 ? 'active' : ''}" data-idx="${idx}">
                    <div class="position-relative">
                        <img src="${MP.esc(p.file_path)}" class="gallery-thumb" alt="">
                        ${parseInt(p.is_cover) === 1 ? '<span class="badge bg-success position-absolute top-0 start-0 m-1" style="font-size:.65rem">Cover</span>' : ''}
                    </div>
                    <div class="small text-muted text-truncate mt-1 px-1 fw-semibold" style="font-size:.74rem">${MP.esc(p.caption || c.court_name)}</div>
                </div>
            </div>`).join(''));

        renderGalleryStage();

        $('#galReviewsList').html('<div class="text-muted">Loading reviews...</div>');
        $.getJSON('api/reviews.php', { court_id: c.court_id }, (res) => {
            const revs = res.data || [];
            $('#galReviewsList').html(revs.length ? revs.map(r => `
                <div class="p-2 rounded-3 bg-light mb-2">
                    <div class="d-flex justify-content-between"><span class="fw-bold">${MP.esc(r.player_name)}</span><span class="text-warning fw-bold">${'★'.repeat(r.rating)}${'☆'.repeat(5 - r.rating)}</span></div>
                    <div class="text-secondary mt-1">${MP.esc(r.comment || 'Great court!')}</div>
                </div>`).join('') : '<div class="text-muted">No player reviews yet.</div>');
        });
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalGallery')).show();
    }

    $(document).on('click', '.gallery-thumb-card', function () {
        galleryIndex = parseInt($(this).data('idx'), 10) || 0;
        renderGalleryStage();
    });

    $('#galPrevBtn, #lbPrevBtn').click(function (e) {
        e.stopPropagation();
        galleryIndex--;
        renderGalleryStage();
    });

    $('#galNextBtn, #lbNextBtn').click(function (e) {
        e.stopPropagation();
        galleryIndex++;
        renderGalleryStage();
    });

    $('#galMainStage, #btnOpenLightbox').click(function (e) {
        e.stopPropagation();
        renderGalleryStage();
        $('#photoLightbox').addClass('open');
    });

    $('#btnCloseLightbox').click(() => $('#photoLightbox').removeClass('open'));
    $('#lbBackdrop').click(function (e) {
        if (e.target === this) $('#photoLightbox').removeClass('open');
    });

    $(document).on('keydown', function (e) {
        if ($('#photoLightbox').hasClass('open')) {
            if (e.key === 'Escape') {
                e.preventDefault();
                e.stopImmediatePropagation();
                $('#photoLightbox').removeClass('open');
            } else if (e.key === 'ArrowLeft') {
                galleryIndex--;
                renderGalleryStage();
            } else if (e.key === 'ArrowRight') {
                galleryIndex++;
                renderGalleryStage();
            }
        }
    });

    $(document).on('click', '.btn-open-gallery', function (e) { e.stopPropagation(); openGallery($(this).data('court')); });
    $('#btnBookFromGallery').click(function () {
        $('#photoLightbox').removeClass('open');
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalGallery')).hide();
        if (galleryCourtId) openBookingModal(galleryCourtId);
    });
    $(document).on('click', '.btn-toggle-slots', function () {
        const box = $(this).closest('.cc-body').find('.slots-extra');
        box.toggleClass('show');
        $(this).text(box.hasClass('show') ? 'Show less' : $(this).data('label'));
    });

    // Directions clicks
    $(document).on('click', '.btn-go-directions', function () {
        const lat = parseFloat($(this).data('lat')), lng = parseFloat($(this).data('lng')), name = $(this).data('name');
        placeMap('mapSlotCourts');
        if (window.innerWidth < 1200) $('#btnNavMap').click();
        liveMap.drawRoute(lat, lng, name);
    });
    $(document).on('click', '.btn-draw-route', function () {
        liveMap.drawRoute(parseFloat($(this).data('lat')), parseFloat($(this).data('lng')), $(this).data('name'));
    });

    // BOOKING MODAL
    function openBookingModal(courtId, startStr = '08:00', endStr = '10:00', preselectCourtNum = 1) {
        if (!IS_LOGGED_IN) { MP.toast('Please sign in as a Player to book a court.', false); setTimeout(() => window.location.href = 'login.php', 900); return; }
        const c = courtsData.find(x => String(x.court_id) === String(courtId));
        if (!c) return;
        activeModalCourt = c;
        $('#bkCourtId').val(c.court_id);
        $('#bkCourtTitle').text(c.court_name);
        $('#bkCourtAddr').text(`Brgy. ${c.barangay} • Owner: ${c.owner_name}`);
        $('#bkDate').val(selectedDate);
        $('#bkStart').val(startStr);
        $('#bkEnd').val(endStr);
        $('#bkPayMethod').val('Pay at Venue');
        let opts = '';
        const total = parseInt(c.total_courts) || 1;
        for (let i = 1; i <= total; i++) opts += `<option value="${i}" ${i === parseInt(preselectCourtNum) ? 'selected' : ''}>Court #${i}</option>`;
        $('#bkCourtNum').html(opts);
        recalcModalPrice();
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalBook')).show();
    }

    function validateSlotRange() {
        const c = activeModalCourt, $msg = $('#bkConflict'), $btn = $('#btnSubmitBooking');
        if (!c) return true;
        const toMin = t => { const p = String(t).split(':'); return (+p[0]) * 60 + (+p[1] || 0); };
        const sv = $('#bkStart').val(), ev = $('#bkEnd').val();
        let problem = '';
        if (!sv || !ev || toMin(ev) <= toMin(sv)) {
            problem = 'End time must be after start time.';
        } else if ($('#bkDate').val() === selectedDate && $('#bkType').val() === 'Court Rental') {
            const s = toMin(sv), e = toMin(ev);
            const taken = n => (c.slots || []).find(x => toMin(x.start_time) < e && toMin(x.end_time) > s &&
                !(x.is_available && (x.free_court_nums || []).map(Number).includes(n)));
            const num = parseInt($('#bkCourtNum').val(), 10), clash = taken(num);
            if (clash) {
                const total = parseInt(c.total_courts) || 1, alt = [];
                for (let n = 1; n <= total; n++) if (n !== num && !taken(n)) alt.push('#' + n);
                problem = `Court #${num} is unavailable at ${clash.label}.` + (alt.length ? ` Available: Court ${alt.join(', ')}.` : ' Choose another time.');
            }
        }
        $msg.toggleClass('d-none', !problem).text(problem);
        $btn.prop('disabled', !!problem);
        return !problem;
    }

    function recalcModalPrice() {
        if (!activeModalCourt) return;
        const type = $('#bkType').val();
        const startH = parseInt(($('#bkStart').val() || '08:00').split(':')[0], 10);
        const endH = parseInt(($('#bkEnd').val() || '10:00').split(':')[0], 10);
        const hours = Math.max(1, endH - startH);
        const players = Math.max(1, parseInt($('#bkPlayers').val()) || 4);
        let total = 0;
        if (type === 'Open Play Entrance') {
            total = parseFloat(activeModalCourt.open_play_fee) * players;
            $('#bkRateNote').text(`Open Play: ₱${activeModalCourt.open_play_fee} × ${players} player(s)`);
        } else {
            const peak = (startH >= 17 && startH <= 20);
            const rate = parseFloat(activeModalCourt.hourly_rate) + (peak ? 40 : 0);
            total = rate * hours;
            $('#bkRateNote').text(peak ? `Peak rate (5PM–8PM): ₱${rate}/hr × ${hours}h` : `Standard rate: ₱${rate}/hr × ${hours}h`);
        }
        $('#bkEstTotal').text(MP.peso2(total));
        validateSlotRange();
    }

    $('#bkStart, #bkEnd, #bkType, #bkPlayers, #bkDate, #bkCourtNum').on('change input', recalcModalPrice);
    $(document).on('click', '.btn-open-book', function () { openBookingModal($(this).data('court')); });
    $(document).on('click', '.btn-pick-slot', function () { openBookingModal($(this).data('court'), $(this).data('start'), $(this).data('end'), $(this).data('cnum')); });

    $('#btnSubmitBooking').click(function () {
        if (!validateSlotRange()) return;
        const payMethod = $('#bkPayMethod').val() || 'Pay at Venue';
        const btn = $(this).prop('disabled', true);
        $.ajax({
            url: 'api/bookings.php', type: 'POST', contentType: 'application/json',
            data: JSON.stringify({
                court_id: $('#bkCourtId').val(), court_number: $('#bkCourtNum').val(),
                booking_type: $('#bkType').val(), booking_date: $('#bkDate').val(),
                start_time: $('#bkStart').val(), end_time: $('#bkEnd').val(),
                players_count: $('#bkPlayers').val(), payment_method: payMethod, payment_reference: ''
            }),
            success: (res) => {
                btn.prop('disabled', false);
                bootstrap.Modal.getOrCreateInstance(document.getElementById('modalBook')).hide();
                MP.toast(res.message);
                loadCourts(false); loadMyBookings();
            },
            error: (xhr) => { btn.prop('disabled', false); MP.fail(xhr); }
        });
    });

    // OPEN PLAY GAMES (STRICT 1 JOIN PER ACCOUNT — NO SPAMMING!)
    function loadOpenPlays() {
        const skill = $('#cookieSkillFilter').val();
        $.getJSON('api/sessions.php', function (res) {
            let html = '';
            (res.data || []).forEach(op => {
                if (skill && skill !== 'All Levels' && op.skill_level !== 'All Levels' && op.skill_level !== skill) return;
                const joined = !!op.has_joined;
                const full = !!op.is_full;
                const pct = Math.min(100, (parseInt(op.joined_players) / Math.max(1, parseInt(op.max_players))) * 100);

                let btnHtml = '';
                if (joined) {
                    btnHtml = `<div class="d-flex gap-2">
                        <button class="btn btn-success flex-fill py-2 fw-bold" disabled><i class="bi bi-check-circle-fill me-1"></i>Joined</button>
                        <button class="btn btn-outline-danger py-2 px-3 btn-leave-op" data-id="${op.session_id}">Leave</button>
                    </div>`;
                } else if (full) {
                    btnHtml = `<button class="btn btn-secondary w-100 py-2" disabled>Session Full (${op.joined_players}/${op.max_players})</button>`;
                } else {
                    btnHtml = `<button class="btn btn-lime w-100 py-2 btn-join-op" data-id="${op.session_id}"><i class="bi bi-person-plus-fill me-1"></i>Join Open Play</button>`;
                }

                html += `<div class="col-md-6 col-xl-4"><div class="mp-card p-3 h-100 d-flex flex-column">
                    <div class="op-head mb-3">
                        <div class="d-flex justify-content-between align-items-start">
                            <span class="badge bg-light text-dark rounded-pill px-3">${MP.esc(op.skill_level)}</span>
                            <div class="text-end"><div class="fs-4 fw-bold" style="color:var(--lime)">${MP.peso0(op.entrance_fee)}</div><div class="small opacity-75">per player</div></div>
                        </div>
                        <h5 class="fw-bold mt-2 mb-0">${MP.esc(op.title)}</h5>
                    </div>
                    <div class="small text-muted d-flex flex-column gap-2 mb-3 flex-fill">
                        <div><i class="bi bi-calendar-event text-primary me-2"></i><strong class="text-dark">${MP.esc(op.session_date)}</strong> (${MP.esc(String(op.start_time).slice(0,5))} – ${MP.esc(String(op.end_time).slice(0,5))})</div>
                        <div><i class="bi bi-geo-alt-fill text-danger me-2"></i><strong class="text-dark">${MP.esc(op.court_name)}</strong><br><span class="ms-4">Brgy. ${MP.esc(op.barangay || '')} — ${MP.esc(op.barangay_address)}</span></div>
                        <div><div class="fw-semibold text-dark"><i class="bi bi-people-fill text-success me-2"></i>${MP.esc(op.joined_players)} of ${MP.esc(op.max_players)} joined</div>
                            <div class="progress mt-1" style="height:6px"><div class="progress-bar" style="width:${pct}%;background:var(--lime)"></div></div></div>
                    </div>
                    ${btnHtml}
                </div></div>`;
            });
            $('#openPlaysGrid').html(html || '<div class="col-12"><div class="empty mp-card"><i class="bi bi-people"></i>No Open Play games available for this skill level.</div></div>');
        });
    }

    $(document).on('click', '.btn-join-op', function () {
        if (!IS_LOGGED_IN) { window.location.href = 'login.php'; return; }
        const btn = $(this).prop('disabled', true);
        $.ajax({
            url: 'api/sessions.php?id=' + btn.data('id'), type: 'PUT', contentType: 'application/json',
            data: JSON.stringify({ join: 1 }),
            success: (res) => { MP.toast(res.message); loadOpenPlays(); },
            error: (xhr) => { btn.prop('disabled', false); MP.fail(xhr); }
        });
    });

    $(document).on('click', '.btn-leave-op', function () {
        if (!confirm('Leave this Open Play session and release your spot?')) return;
        const btn = $(this).prop('disabled', true);
        $.ajax({
            url: 'api/sessions.php?id=' + btn.data('id'), type: 'PUT', contentType: 'application/json',
            data: JSON.stringify({ leave: 1 }),
            success: (res) => { MP.toast(res.message); loadOpenPlays(); },
            error: (xhr) => { btn.prop('disabled', false); MP.fail(xhr); }
        });
    });

    // MY BOOKINGS, CANCEL RESERVATION, OFFICIAL RECEIPT (PNG) & REVIEWS
    function loadMyBookings() {
        if (!IS_LOGGED_IN) return;
        $.getJSON('api/bookings.php', function (res) {
            myBookingsData = res.data || [];
            $('#myBookingCount').text(myBookingsData.length);

            $('#tblMyBookings tbody').html(myBookingsData.map(b => {
                const st = (b.status === 'Approved' || b.status === 'Completed') ? 'ok' : (b.status === 'Pending' ? 'wait' : 'bad');
                const pay = b.payment_status === 'Paid' ? 'ok' : (b.payment_status === 'Refunded' ? 'info' : 'mute');

                let btns = '';
                if (b.status === 'Pending') {
                    btns += `<button class="btn btn-sm btn-outline-danger btn-pill btn-cancel-bk" data-id="${b.booking_id}">Cancel</button>`;
                } else if (b.status === 'Approved') {
                    btns += `<button class="btn btn-sm btn-outline-primary btn-pill btn-my-rcpt me-1" data-id="${b.booking_id}"><i class="bi bi-download me-1"></i>Receipt</button>`;
                    btns += `<button class="btn btn-sm btn-outline-warning btn-pill btn-open-rev me-1" data-cid="${b.court_id}" data-cname="${MP.esc(b.court_name)}"><i class="bi bi-star-fill"></i></button>`;
                    btns += `<button class="btn btn-sm btn-outline-danger btn-pill btn-cancel-bk" data-id="${b.booking_id}">Cancel</button>`;
                } else if (b.status === 'Completed') {
                    btns += `<button class="btn btn-sm btn-outline-primary btn-pill btn-my-rcpt me-1" data-id="${b.booking_id}"><i class="bi bi-download me-1"></i>Receipt</button>`;
                    btns += `<button class="btn btn-sm btn-outline-warning btn-pill btn-open-rev" data-cid="${b.court_id}" data-cname="${MP.esc(b.court_name)}">Rate</button>`;
                }

                return `<tr>
                    <td><span class="ref">${MP.esc(b.booking_ref)}</span>${b.receipt_no ? `<div class="mt-1"><span class="badge bg-success-subtle text-success">${MP.esc(b.receipt_no)}</span></div>` : ''}</td>
                    <td><div class="fw-bold">${MP.esc(b.court_name)}</div><div class="text-muted">Brgy. ${MP.esc(b.barangay || '')} &bull; ${MP.esc(b.owner_name || '')}</div></td>
                    <td>Court #${MP.esc(b.court_number)}<div class="text-muted">${MP.esc(b.booking_type)}</div></td>
                    <td><div class="fw-semibold">${MP.esc(b.booking_date)}</div><div class="text-muted">${MP.esc(String(b.start_time).slice(0,5))} – ${MP.esc(String(b.end_time).slice(0,5))}</div></td>
                    <td><div>${MP.esc(b.payment_method || 'Pay at Venue')}</div>${MP.pill(b.payment_status, pay)}</td>
                    <td class="fw-bold">${MP.peso2(b.total_amount)}</td>
                    <td>${MP.pill(b.status, st)}</td>
                    <td class="text-muted">${MP.esc(b.owner_remarks || '—')}</td>
                    <td class="text-nowrap">${btns}</td></tr>`;
            }).join('') || MP.emptyRow(9, 'bi-calendar-x', 'No bookings yet. Pick a court and time slot to book!'));
        });
    }

    $(document).on('click', '.btn-cancel-bk', function () {
        const reason = prompt('Cancel this reservation? Optionally enter a short reason:', 'Change of schedule');
        if (reason === null) return;
        $.ajax({
            url: 'api/bookings.php?id=' + $(this).data('id'), type: 'PUT', contentType: 'application/json',
            data: JSON.stringify({ status: 'Cancelled', cancel_reason: reason }),
            success: (res) => { MP.toast(res.message); loadMyBookings(); loadCourts(false); },
            error: MP.fail
        });
    });

    $(document).on('click', '.btn-my-rcpt', function () {
        const b = myBookingsData.find(x => String(x.booking_id) === String($(this).data('id')));
        if (b) openReceiptModal(b);
    });

    $(document).on('click', '.btn-open-rev', function () {
        $('#revCourtId').val($(this).data('cid'));
        $('#revTitle').text('Rate ' + $(this).data('cname'));
        $('#revComment').val('');
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalReview')).show();
    });

    $('#btnSubmitReview').click(function () {
        $.ajax({
            url: 'api/reviews.php', type: 'POST', contentType: 'application/json',
            data: JSON.stringify({ court_id: $('#revCourtId').val(), rating: $('#revRating').val(), comment: $('#revComment').val().trim() }),
            success: (res) => { bootstrap.Modal.getOrCreateInstance(document.getElementById('modalReview')).hide(); MP.toast(res.message); loadCourts(false); },
            error: MP.fail
        });
    });

    // Initial Loads + Real-Time Live Sync (Zero-Refresh)
    liveMap.init();
    liveMap.setLayer('street');
    buildDateStrip();
    loadCourts(true);
    loadOpenPlays();
    loadMyBookings();
    if (notifBell) notifBell.load(false);

    new RealtimeSync({
        onCourts:   () => { loadCourts(false); },
        onBookings: () => { loadMyBookings(); loadCourts(false); },
        onSessions: () => { loadOpenPlays(); },
        onNotifs:   () => { if (notifBell) notifBell.load(true); }
    }, 3000).start();
});
</script>
</body>
</html>
