<?php
session_start();
$role = $_SESSION['role'] ?? '';
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}
if ($role === 'owner') {
    header("Location: owner_dashboard.php");
    exit();
}
if ($role !== 'admin') {
    header("Location: player_portal.php");
    exit();
}

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/patterns/CreationalPatterns.php';

$profile   = UserRoleFactory::create($role);
$lastLogin = $_COOKIE['pickle_last_login'] ?? 'Active Session';
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$fullName  = $_SESSION['full_name'] ?? 'System Admin';
$initial   = strtoupper(mb_substr($fullName, 0, 1));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Admin Console | MatiPickle</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="assets/css/matipickle.css" rel="stylesheet">
    <link rel="icon" type="image/jpeg" href="assets/img/favicon.jpg?v=3">
    <link rel="apple-touch-icon" href="assets/img/favicon.jpg?v=3">
    <style>
        .welcome{background:#fff;border:1px solid var(--line);border-radius:18px;padding:18px 22px;position:relative;overflow:hidden}
        .welcome::before{content:"";position:absolute;inset:0 auto 0 0;width:6px;background:var(--purple)}
        .meta-chip{display:inline-flex;align-items:center;gap:6px;background:#ede9fe;border-radius:99px;padding:4px 12px;font-size:.78rem;color:#5b21b6;font-weight:600}
        .tabs-wrap{background:#fff;border:1px solid var(--line);border-radius:16px;padding:8px;overflow-x:auto}
        .nav-pills{flex-wrap:nowrap;gap:6px}
        .nav-pills .nav-link{font-weight:700;color:#475569;border-radius:11px;white-space:nowrap;padding:10px 16px}
        .nav-pills .nav-link:hover{background:#f1f4fa}
        .nav-pills .nav-link.active{background:var(--purple);color:#fff}
        .tab-count{background:var(--lime);color:var(--navy-d);border-radius:99px;font-size:.7rem;font-weight:800;padding:1px 8px;margin-left:6px}
        .panel{background:#fff;border:1px solid var(--line);border-radius:18px;padding:22px;box-shadow:0 4px 16px rgba(15,23,42,.04)}
        .panel-title{font-weight:800;font-size:1.1rem;margin:0}
        .thumb{width:54px;height:42px;object-fit:cover;border-radius:10px;border:1px solid var(--line)}
        .admin-map-card{position:relative;height:580px;border-radius:18px;overflow:hidden;background:#0f172a;border:1px solid var(--line)}
        .admin-map-card.map-fs{position:fixed;inset:0;z-index:2000;height:100vh;border-radius:0}
        #adminMatiMap{position:absolute;inset:0;z-index:1}
        .map-tools{position:absolute;top:12px;left:12px;z-index:500;display:flex;gap:6px;flex-wrap:wrap}
        .map-tools .btn{border-radius:99px;font-weight:700;font-size:.78rem;box-shadow:0 4px 12px rgba(0,0,0,.25)}
        .map-bottom{position:absolute;bottom:14px;left:14px;z-index:500;display:flex;gap:8px;flex-wrap:wrap}
        .open-in-maps-btn{background:rgba(11,27,63,.92);color:#fff;border:0;border-radius:99px;padding:7px 14px;font-size:.78rem;font-weight:700;text-decoration:none;display:inline-flex;align-items:center;gap:6px;box-shadow:0 6px 16px rgba(0,0,0,.35)}
        .popup-photos{display:flex;gap:4px;margin-bottom:8px;border-radius:10px;overflow:hidden}
        .popup-photos img{height:82px;object-fit:cover;flex:1;min-width:0}
        .no-autofill[readonly]{background-color:#fff;cursor:text}
        .brgy-suggest-wrap{position:relative}
        .brgy-suggest-list{
            display:none;
            position:absolute;
            top:100%;
            left:0;
            right:0;
            z-index:1080;
            background:#fff;
            border:1px solid #cbd5e1;
            border-radius:12px;
            max-height:280px;
            overflow-y:auto;
            box-shadow:0 12px 28px rgba(15,23,42,.18);
            margin-top:4px;
        }
        .brgy-suggest-item:hover{background:#ecfdf5}
    </style>
    <!-- UI upgrade layer: keep AFTER the inline <style> so it overrides it -->
    <link href="assets/css/admin_upgrade.css?v=1" rel="stylesheet">
</head>
<body>

<header class="mp-header admin-theme">
    <div class="mp-bar">
        <a href="admin_dashboard.php" class="mp-brand"><img src="assets/img/logo.png?v=5" class="logo" alt="MatiPickle" style="object-fit:contain;">MatiPickle</a>
        <span class="mp-divider"></span>
        <img src="assets/img/seal.png?v=5" class="mp-seal" alt="City of Mati">
        <nav class="mp-nav">
            <span class="mp-link active"><i class="bi bi-shield-lock-fill"></i>System Admin Console</span>
        </nav>
        <div class="mp-right">
            <span class="live-indicator" title="Auto-syncing live database changes without page refresh">
                <span class="live-pulse"></span><span class="txt">Live Sync</span>
            </span>

            <div class="dropdown">
                <button class="mp-icon-btn" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-label="Notifications">
                    <i class="bi bi-bell-fill"></i>
                    <span class="mp-badge-num d-none" id="adminNotifBadge">0</span>
                </button>
                <div class="dropdown-menu dropdown-menu-end mp-menu notif-dropdown">
                    <div class="d-flex justify-content-between align-items-center px-2 pb-2 border-bottom">
                        <span class="fw-bold small">Admin Notifications</span>
                        <a href="#" id="adminMarkAllRead" class="small text-decoration-none fw-semibold">Mark all read</a>
                    </div>
                    <div id="adminNotifList" class="notif-list"></div>
                </div>
            </div>

            <div class="dropdown">
                <button class="mp-profile" data-bs-toggle="dropdown">
                    <span class="mp-avatar"><?= htmlspecialchars($initial) ?></span>
                    <span class="nm"><?= htmlspecialchars($fullName) ?></span><i class="bi bi-chevron-down small"></i>
                </button>
                <div class="dropdown-menu dropdown-menu-end mp-menu">
                    <div class="px-2 pb-2"><div class="fw-bold"><?= htmlspecialchars($fullName) ?></div><div class="small text-muted">System Admin &bull; <?= htmlspecialchars($lastLogin) ?></div></div>
                    <div class="dropdown-divider"></div>
                    <a class="dropdown-item text-danger" href="logout.php"><i class="bi bi-box-arrow-right me-2"></i>Logout</a>
                </div>
            </div>
        </div>
    </div>
</header>

<div class="container-fluid px-3 px-md-4 py-4" style="max-width:1540px">

    <div class="welcome mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <h4 class="fw-bold mb-1">System Admin Console <?= $profile->getBadgeHtml() ?></h4>
            <div class="d-flex flex-wrap gap-2 mt-2">
                <span class="meta-chip"><i class="bi bi-person-plus-fill"></i>Onboard Verified Court Owners &amp; Approve Additional Venues</span>
                <span class="meta-chip"><i class="bi bi-shield-check"></i>Platform Governance &amp; City of Mati Map Oversight</span>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button class="btn btn-purple px-4 py-2" data-bs-toggle="modal" data-bs-target="#modalCreateOwner">
                <i class="bi bi-person-plus-fill me-1"></i> Create Court Owner Account
            </button>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3"><div class="stat"><div class="ico ico-warn"><i class="bi bi-hourglass-split"></i></div><div><div class="lbl">Pending Court Approvals</div><div class="num" id="statPendingApprovals">0</div></div></div></div>
        <div class="col-6 col-xl-3"><div class="stat"><div class="ico ico-ok"><i class="bi bi-building-check"></i></div><div><div class="lbl">Active Court Owners</div><div class="num" id="statAcceptedOwners">0</div></div></div></div>
        <div class="col-6 col-xl-3"><div class="stat"><div class="ico ico-blue"><i class="bi bi-geo-alt-fill"></i></div><div><div class="lbl">Live Courts in Mati</div><div class="num" id="statLiveCourts">0</div></div></div></div>
        <div class="col-6 col-xl-3"><div class="stat"><div class="ico ico-purple"><i class="bi bi-people-fill"></i></div><div><div class="lbl">Registered Players</div><div class="num" id="statTotalPlayers">0</div></div></div></div>
    </div>

    <div class="tabs-wrap mb-4">
        <ul class="nav nav-pills" id="adminTabs">
            <li class="nav-item"><button class="nav-link active" data-bs-toggle="pill" data-bs-target="#tabCourts"><i class="bi bi-patch-check me-2"></i>Court Approvals &amp; Venues<span class="tab-count d-none" id="tabApprovalCount">0</span></button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabOwners"><i class="bi bi-building me-2"></i>Court Owners Directory</button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabMap" id="btnTabAdminMap"><i class="bi bi-map me-2"></i>Mati City Oversight Map</button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabUsers"><i class="bi bi-people me-2"></i>User Accounts &amp; Analytics</button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabLogs"><i class="bi bi-journal-text me-2"></i>System Audit Logs</button></li>
        </ul>
    </div>

    <div class="tab-content">
        <div class="tab-pane fade show active" id="tabCourts">
            <div class="panel">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h5 class="panel-title">Court Submissions &amp; Live Website Listings</h5>
                        <small class="text-muted">Review additional courts submitted by existing Court Owners. Booking approvals are handled exclusively by each Court Owner.</small>
                    </div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-md-4">
                        <input type="search" id="admCourtSearch" name="mp_court_search_filter" class="form-control form-control-sm no-autofill" placeholder="Instant search court, barangay, owner..." autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false" readonly>
                    </div>
                    <div class="col-6 col-md-2"><select id="admFilterApproval" class="form-select form-select-sm"><option value="">All Approval Status</option><option value="pending">Pending Approval</option><option value="approved">Approved &amp; Live</option><option value="declined">Declined</option></select></div>
                    <div class="col-6 col-md-2"><select id="admFilterBrgy" class="form-select form-select-sm"></select></div>
                    <div class="col-8 col-md-3"><select id="admFilterOwner" class="form-select form-select-sm"><option value="">All Court Owners</option></select></div>
                    <div class="col-4 col-md-1"><button type="button" id="btnResetCourtFilters" class="btn btn-sm btn-outline-secondary w-100" title="Clear Filters">Reset</button></div>
                </div>
                <div class="table-responsive">
                    <table class="table tbl align-middle small" id="tblAdminCourts">
                        <thead>
                            <tr><th>Court</th><th>Court Owner (Key)</th><th>Barangay &amp; Address</th><th>Hours &amp; Closed Days</th><th>Live Status</th><th>Approval</th><th>Admin Action</th></tr>
                        </thead>
                        <tbody><tr><td colspan="7" class="empty">Loading venues...</td></tr></tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="tabOwners">
            <div class="panel">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h5 class="panel-title">Verified Court Owners</h5>
                        <small class="text-muted">Each Court Owner has a unique Owner Name identifier used to group and filter their Mati City venues.</small>
                    </div>
                    <button class="btn btn-purple btn-sm px-3 py-2" data-bs-toggle="modal" data-bs-target="#modalCreateOwner"><i class="bi bi-plus-lg me-1"></i>New Court Owner</button>
                </div>
                <div class="table-responsive">
                    <table class="table tbl align-middle small" id="tblAdminOwners">
                        <thead><tr><th>Owner Code</th><th>Unique Owner Name</th><th>Email</th><th>Contact (11-Digit)</th><th>Courts Managed</th><th>Account Status</th><th>Action</th></tr></thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="tabMap">
            <div class="panel">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h5 class="panel-title">City of Mati Live Oversight Map (Read-Only Monitoring)</h5>
                        <small class="text-muted">Filter all Mati City pickleball courts by Barangay, Court Owner Name, or real-time Open/Busy/Closed status.</small>
                    </div>
                    <div class="d-flex gap-2 flex-wrap">
                        <button class="btn btn-sm btn-outline-primary btn-pill" id="btnAdminAutoDetect"><i class="bi bi-crosshair me-1"></i>Auto-Detect My Place</button>
                        <button class="btn btn-sm btn-outline-success btn-pill" id="btnAdminFollowMe"><i class="bi bi-broadcast me-1"></i>Follow-Me GPS: OFF</button>
                    </div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-md-4">
                        <input type="search" id="admMapSearch" name="mp_map_search_filter" class="form-control form-control-sm no-autofill" placeholder="Search court on map..." autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false" readonly>
                    </div>
                    <div class="col-6 col-md-3"><select id="admMapBrgy" class="form-select form-select-sm"></select></div>
                    <div class="col-6 col-md-3"><select id="admMapOwner" class="form-select form-select-sm"><option value="">All Court Owners</option></select></div>
                    <div class="col-12 col-md-2"><select id="admMapStatus" class="form-select form-select-sm"><option value="">All Status</option><option value="Open">Open</option><option value="Busy">Busy</option><option value="Full">Full</option><option value="Closed">Closed</option><option value="Pending">Pending</option></select></div>
                </div>
                <div class="admin-map-card" id="adminMapCard">
                    <div id="adminMatiMap"></div>
                    <div class="map-tools">
                        <button type="button" class="btn btn-light admin-layer-btn map-layer-btn" data-layer="satellite">Satellite</button>
                        <button type="button" class="btn btn-dark admin-layer-btn map-layer-btn" data-layer="street">Street</button>
                    </div>
                    <div class="nav-drawer">
                        <div class="nav-drawer-head">
                            <div><div class="fw-bold nav-dest-title">Route</div><div class="nav-dest-meta opacity-75" style="font-size:.72rem"></div></div>
                            <button class="btn btn-sm btn-outline-light py-0 px-2 btn-close-nav">&times;</button>
                        </div>
                        <div class="nav-drawer-steps"></div>
                        <div class="p-2 border-top bg-light d-flex gap-1">
                            <a href="#" target="_blank" class="btn btn-sm btn-navy flex-fill nav-gmap-link">Google Maps</a>
                        </div>
                    </div>
                    <div class="map-bottom">
                        <button id="btnAdminResetMap" class="open-in-maps-btn"><i class="bi bi-arrows-fullscreen"></i> Overview</button>
                        <span class="open-in-maps-btn" style="background:rgba(15,23,42,.85)">
                            <span style="color:#4ade80">&#9679; Open</span>
                            <span style="color:#fbbf24">&#9679; Busy</span>
                            <span style="color:#f87171">&#9679; Full/Closed</span>
                            <span style="color:#fde047">&#9679; Pending</span>
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="tabUsers">
            <div class="row g-3 mb-4">
                <div class="col-lg-5">
                    <div class="panel h-100">
                        <h5 class="panel-title mb-1">Courts per Barangay in Mati City</h5>
                        <small class="text-muted d-block mb-3">Live breakdown of approved pickleball venues and playable courts.</small>
                        <div id="brgyAnalyticsList" class="small"></div>
                    </div>
                </div>
                <div class="col-lg-7">
                    <div class="panel h-100">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <div>
                                <h5 class="panel-title">Platform Revenue &amp; Booking Report (Read-Only)</h5>
                                <small class="text-muted">Admins monitor overall platform volume; individual reservations are managed by Court Owners.</small>
                            </div>
                            <button id="btnAdminCsv" class="btn btn-sm btn-outline-dark btn-pill px-3"><i class="bi bi-download me-1"></i>Export CSV</button>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-6"><div class="p-3 rounded-4 bg-light"><div class="small text-muted fw-bold">TOTAL BOOKINGS</div><div class="fs-3 fw-bold" id="statTotalBookings">0</div></div></div>
                            <div class="col-6"><div class="p-3 rounded-4 bg-light"><div class="small text-muted fw-bold">VERIFIED PAID VOLUME</div><div class="fs-3 fw-bold text-success" id="statPaidVolume">₱0</div></div></div>
                        </div>
                        <div class="table-responsive" style="max-height:240px;overflow-y:auto">
                            <table class="table tbl table-sm small" id="tblAdminBookingsRO">
                                <thead><tr><th>Ref</th><th>Venue</th><th>Owner</th><th>Player</th><th>Date</th><th>Amount</th><th>Status</th></tr></thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="panel">
                <h5 class="panel-title">All Registered Accounts</h5>
                <p class="text-muted small mb-3">Activate or suspend Court Owner and Player accounts across MatiPickle.</p>
                <div class="table-responsive">
                    <table class="table tbl align-middle small" id="tblAdminUsers">
                        <thead><tr><th>Name / Owner Key</th><th>Email</th><th>Phone</th><th>Role</th><th>Courts</th><th>Status</th><th>Joined</th><th>Action</th></tr></thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="tabLogs">
            <div class="panel">
                <h5 class="panel-title">System Audit Logs</h5>
                <p class="text-muted small mb-3">Real-time record of Admin onboarding, court approvals, bookings, cancellations, and payments.</p>
                <div class="table-responsive">
                    <table class="table tbl align-middle small" id="tblAdminLogs">
                        <thead><tr><th>ID</th><th>Event</th><th>Reference</th><th>Details</th><th>Actor</th><th>Timestamp</th></tr></thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalCreateOwner" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content shadow">
            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="modal-title fw-bold mb-0"><i class="bi bi-person-plus-fill text-purple me-2"></i>Create Court Owner Account &amp; Initial Court</h5>
                    <small class="text-muted">Official onboarding for Mati City pickleball court operators. Owner Name acts as a unique key.</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body pt-3">
                <div class="p-3 rounded-4 bg-light mb-3">
                    <div class="small fw-bold text-primary mb-2"><i class="bi bi-person-badge me-1"></i>1. Court Owner Account Credentials</div>
                    <div class="row g-2">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Unique Court Owner Name *</label>
                            <input type="text" id="coOwnerName" name="mp_new_owner_name" class="form-control form-control-sm" placeholder="e.g., Mati Smash Management" autocomplete="off">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Contact Number (11 digits, 09...) *</label>
                            <input type="text" id="coPhone" name="mp_new_owner_phone" class="form-control form-control-sm phone-ph" maxlength="11" inputmode="numeric" placeholder="09XXXXXXXXX" autocomplete="off">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Login Email Address *</label>
                            <input type="email" id="coEmail" name="mp_new_owner_email" class="form-control form-control-sm no-autofill" placeholder="owner_venue@matipickle.local" autocomplete="off" readonly>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Temporary Password (min 6 chars) *</label>
                            <input type="password" id="coPassword" name="mp_new_owner_pass" class="form-control form-control-sm no-autofill" placeholder="Create password" autocomplete="new-password" readonly>
                        </div>
                    </div>
                </div>

                <div class="p-3 rounded-4 border">
                    <div class="small fw-bold text-success mb-2"><i class="bi bi-geo-alt-fill me-1"></i>2. Initial Pickleball Court Details &amp; Map Pinpoint</div>
                    <div class="row g-2 mb-2">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Court Venue Name *</label>
                            <input type="text" id="coCourtName" class="form-control form-control-sm" placeholder="e.g., Mati Smash Pickleball Hub">
                        </div>
                        <div class="col-md-6 brgy-suggest-wrap">
                            <label class="form-label small fw-bold">Barangay / Full Address (Type to Auto-Suggest) *</label>
                            <input type="text" id="coAddress" class="form-control form-control-sm" autocomplete="off" placeholder="Click or type any of the 26 Mati barangays...">
                            <input type="hidden" id="coBarangay" value="Central">
                            <div id="coBrgySuggest" class="brgy-suggest-list"></div>
                        </div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-4 col-md-2"><label class="form-label small fw-bold">Courts</label><input type="number" id="coTotalCourts" class="form-control form-control-sm" value="2" min="1"></div>
                        <div class="col-4 col-md-3"><label class="form-label small fw-bold">Hourly Rate (₱)</label><input type="number" id="coHourly" class="form-control form-control-sm" value="180"></div>
                        <div class="col-4 col-md-3"><label class="form-label small fw-bold">Open Play (₱)</label><input type="number" id="coOpenFee" class="form-control form-control-sm" value="100"></div>
                        <div class="col-6 col-md-2"><label class="form-label small fw-bold">Opens</label><input type="time" id="coOpenTime" class="form-control form-control-sm" value="08:00"></div>
                        <div class="col-6 col-md-2"><label class="form-label small fw-bold">Closes</label><input type="time" id="coCloseTime" class="form-control form-control-sm" value="22:00"></div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Closed Days (Optional)</label>
                        <div class="d-flex flex-wrap gap-2 small">
                            <?php foreach (['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $d): ?>
                                <label class="form-check form-check-inline m-0"><input type="checkbox" class="form-check-input co-closed-day" value="<?= $d ?>"> <?= $d ?></label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label small fw-bold mb-0">Pinpoint Exact Court Location on Mati City Map *</label>
                        <button type="button" class="btn btn-sm btn-outline-primary btn-pill py-0 px-2" id="btnCoUseGps"><i class="bi bi-crosshair me-1"></i>Use My GPS</button>
                    </div>
                    <div id="coPinMap" class="pinpoint-map-box mb-1"></div>
                    <div class="d-flex justify-content-between align-items-center small text-muted">
                        <span id="coPinLabel">Click or drag the paddle pin inside City of Mati.</span>
                        <span>Click map to adjust exact entrance pin</span>
                    </div>
                    <input type="hidden" id="coLat" value="<?= MATI_DEFAULT_LAT ?>">
                    <input type="hidden" id="coLng" value="<?= MATI_DEFAULT_LNG ?>">
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light btn-pill px-4" data-bs-dismiss="modal">Cancel</button>
                <button id="btnSubmitCreateOwner" class="btn btn-purple px-4 py-2"><i class="bi bi-check-circle-fill me-1"></i>Create Court Owner &amp; Publish Court</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalLocHelp" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold"><i class="bi bi-geo-alt-fill text-danger me-2"></i>Enable Device &amp; Browser Location</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body small">
                <p>To auto-detect your location in the City of Mati and enable real-time GPS tracking:</p>
                <ol class="mb-2">
                    <li>Turn ON <strong>Location Services / GPS</strong> in your Windows, Android, or iOS system settings.</li>
                    <li>Click the <strong>Lock / Site Information icon</strong> beside the browser address bar and set <strong>Location &rarr; Allow</strong>.</li>
                    <li>Click <strong>Retry Location Detection</strong> below.</li>
                </ol>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button class="btn btn-light btn-pill" data-bs-dismiss="modal">Close</button>
                <button class="btn btn-navy btn-pill px-4" id="btnRetryAdminLoc">Retry Location Detection</button>
            </div>
        </div>
    </div>
</div>

<div class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index:3000" id="toastBox"></div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="assets/js/mati_barangays.js?v=3"></script>
<script src="assets/js/common.js?v=5"></script>
<script src="assets/js/realtime.js"></script>
<script src="assets/js/mati_map.js?v=3"></script>
<script>
const API_KEY = <?= json_encode(PICKLE_API_KEY, $jsonFlags) ?>;
const MATI_CENTER = [<?= (float)MATI_DEFAULT_LAT ?>, <?= (float)MATI_DEFAULT_LNG ?>];
const MATI_BOUNDS = [[<?= (float)MATI_MIN_LAT ?>, <?= (float)MATI_MIN_LNG ?>], [<?= (float)MATI_MAX_LAT ?>, <?= (float)MATI_MAX_LNG ?>]];

$.ajaxSetup({
    beforeSend: function (xhr, s) {
        if (!/^https?:\/\//i.test(s.url) || s.url.indexOf(location.origin) === 0) xhr.setRequestHeader('X-API-KEY', API_KEY);
    }
});

$(function () {
    MP.bindStrictPhPhone('.phone-ph');
    populateBarangaySelect('#admFilterBrgy', true);
    populateBarangaySelect('#admMapBrgy', true);

    let allCourts = [];
    let allBookings = [];
    let courtSearchTouched = false;
    let mapSearchTouched = false;

    $('.no-autofill').on('focus mousedown touchstart', function () {
        if (this.hasAttribute('readonly')) {
            this.removeAttribute('readonly');
        }
    });

    $('#admCourtSearch').val('');
    $('#admMapSearch').val('');
    setTimeout(() => {
        if (!courtSearchTouched && $('#admCourtSearch').val()) {
            $('#admCourtSearch').val('');
            renderCourtsTable();
        }
        if (!mapSearchTouched && $('#admMapSearch').val()) {
            $('#admMapSearch').val('');
            renderAdminMap();
        }
    }, 400);

    $('#admCourtSearch').on('keydown paste', () => { courtSearchTouched = true; });
    $('#admMapSearch').on('keydown paste', () => { mapSearchTouched = true; });

    $('#btnResetCourtFilters').click(function () {
        courtSearchTouched = false;
        $('#admCourtSearch').val('');
        $('#admFilterApproval').val('');
        $('#admFilterBrgy').val('');
        $('#admFilterOwner').val('');
        renderCourtsTable();
    });

    const notifBell = new NotificationBell({
        badgeSel: '#adminNotifBadge',
        listSel: '#adminNotifList',
        markAllSel: '#adminMarkAllRead'
    });

    const coPinPicker = new MatiPinpointPicker({
        containerId: 'coPinMap',
        latInput: '#coLat',
        lngInput: '#coLng',
        coordsLabel: '#coPinLabel',
        bounds: MATI_BOUNDS,
        defaultCenter: MATI_CENTER
    });

    attachBarangayAutosuggest('#coAddress', '#coBrgySuggest', '#coBarangay', (item) => {
    $('#coAddress').val(item.full);
    $('#coBarangay').val(item.name);
    coPinPicker.setPoint(item.lat, item.lng, true);
    });

    $('#modalCreateOwner').on('shown.bs.modal', () => {
        $('#coEmail, #coPassword').val('');
        coPinPicker.ensureInit();
    });
    $('#btnCoUseGps').click(() => coPinPicker.useMyGps());

    // builtinControls:false -> this page already has its own layer / overview buttons and status legend
    const adminMap = new MatiLiveMap({
        containerId: 'adminMatiMap',
        cardId: 'adminMapCard',
        role: 'admin',
        bounds: MATI_BOUNDS,
        center: MATI_CENTER,
        builtinControls: false,
        onLocationError: () => bootstrap.Modal.getOrCreateInstance(document.getElementById('modalLocHelp')).show()
    });

    $('#btnTabAdminMap').on('shown.bs.tab', () => {
        adminMap.init();
        renderAdminMap();
        setTimeout(() => adminMap.map.invalidateSize(true), 120);
    });

    $('.admin-layer-btn').click(function () {
        $('.admin-layer-btn').removeClass('btn-dark').addClass('btn-light');
        $(this).removeClass('btn-light').addClass('btn-dark');
        adminMap.setLayer($(this).data('layer'));
    });

    $('#btnAdminResetMap').click(() => adminMap.resetOverview());
    $('#adminMapCard').on('click', '.btn-close-nav', () => adminMap.clearRoute());
    $(document).on('click', '.btn-draw-route', function () {
        adminMap.drawRoute(parseFloat($(this).data('lat')), parseFloat($(this).data('lng')), $(this).data('name'));
    });

    function triggerAdminGps(follow = false) {
        adminMap.init();
        adminMap.startLiveTracking(follow, (loc) => {
            MP.toast(loc.inMati ? 'Detected your live location inside Mati City!' : 'Anchored to Mati City Center (outside Mati bounds).');
        });
    }
    $('#btnAdminAutoDetect').click(() => triggerAdminGps(false));
    $('#btnRetryAdminLoc').click(() => { bootstrap.Modal.getOrCreateInstance(document.getElementById('modalLocHelp')).hide(); triggerAdminGps(true); });
    $('#btnAdminFollowMe').click(function () {
        adminMap.init();
        const on = adminMap.toggleFollowMe();
        $(this).toggleClass('btn-success text-white', on).toggleClass('btn-outline-success', !on)
               .html(`<i class="bi bi-broadcast me-1"></i>Follow-Me GPS: ${on ? 'ON' : 'OFF'}`);
    });

    function populateOwnerDropdowns() {
        const owners = [...new Set(allCourts.map(c => c.owner_name).filter(Boolean))].sort();
        const build = ($sel) => {
            const prev = $sel.val();
            $sel.html('<option value="">All Court Owners</option>' + owners.map(o => `<option value="${MP.esc(o)}">${MP.esc(o)}</option>`).join(''));
            if (prev && owners.includes(prev)) $sel.val(prev);
        };
        build($('#admFilterOwner'));
        build($('#admMapOwner'));
    }

    function renderAdminMap() {
        if (!adminMap.map) return;
        const q = mapSearchTouched ? ($('#admMapSearch').val() || '').toLowerCase().trim() : '';
        const brgy = $('#admMapBrgy').val();
        const owner = $('#admMapOwner').val();
        const st = $('#admMapStatus').val();
        const filtered = allCourts.filter(c => {
            const hay = `${c.court_name || ''} ${c.barangay || ''} ${c.barangay_address || ''} ${c.owner_name || ''}`.toLowerCase();
            if (q && !hay.includes(q)) return false;
            if (brgy && (c.barangay || '') !== brgy) return false;
            if (owner && (c.owner_name || '') !== owner) return false;
            if (st && (c.live_status?.code || c.status) !== st) return false;
            return true;
        });
        adminMap.plotCourts(filtered, false);
    }

    $('#admMapSearch').on('input search', function () {
        if (!mapSearchTouched) {
            $(this).val('');
            return;
        }
        renderAdminMap();
    });
    $('#admMapBrgy, #admMapOwner, #admMapStatus').on('change', renderAdminMap);

    function loadStats() {
        $.getJSON('api/admin_overview.php', { type: 'stats' }, function (res) {
            const d = res.data || {};
            $('#statPendingApprovals').text(d.pending_approvals || 0);
            $('#statAcceptedOwners').text(d.accepted_owners || 0);
            $('#statLiveCourts').text(d.live_courts || 0);
            $('#statTotalPlayers').text(d.total_players || 0);
            $('#statTotalBookings').text(d.total_bookings || 0);
            $('#statPaidVolume').text(MP.peso0(d.paid_volume || 0));
            $('#tabApprovalCount').text(d.pending_approvals || 0).toggleClass('d-none', !(d.pending_approvals > 0));

            const brgys = d.by_barangay || [];
            $('#brgyAnalyticsList').html(brgys.length ? brgys.map(b => `
                <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                    <div><i class="bi bi-geo-alt-fill text-danger me-1"></i><strong>Barangay ${MP.esc(b.barangay)}</strong></div>
                    <div><span class="pill pill-info me-1">${b.courts_count} venue(s)</span><span class="pill pill-ok">${b.playable_units} courts</span></div>
                </div>`).join('') : '<div class="text-muted">No approved courts yet.</div>');
        });
    }

    function renderCourtsTable() {
        const q = courtSearchTouched ? ($('#admCourtSearch').val() || '').toLowerCase().trim() : '';
        const apF = $('#admFilterApproval').val();
        const brgy = $('#admFilterBrgy').val();
        const owner = $('#admFilterOwner').val();

        const list = allCourts.filter(c => {
            const hay = `${c.court_name || ''} ${c.barangay || ''} ${c.barangay_address || ''} ${c.owner_name || ''} ${c.court_code || ''}`.toLowerCase();
            if (q && !hay.includes(q)) return false;
            if (apF && c.approval_status !== apF) return false;
            if (brgy && (c.barangay || '') !== brgy) return false;
            if (owner && (c.owner_name || '') !== owner) return false;
            return true;
        });

        let rows = '';
        list.forEach(c => {
            const ap = c.approval_status;
            const apBadge = ap === 'approved' ? MP.pill('Approved • Live', 'ok') : (ap === 'pending' ? MP.pill('Pending Review', 'wait') : MP.pill('Declined', 'bad'));
            const ls = c.live_status || { code: c.status, label: c.status };
            const lsKind = ls.code === 'Open' ? 'ok' : (ls.code === 'Busy' || ls.code === 'Pending' ? 'wait' : 'bad');

            let actions = '';
            if (ap === 'pending') {
                actions = `<button class="btn btn-sm btn-success fw-bold btn-pill px-3 btn-set-approval" data-id="${c.court_id}" data-status="approved"><i class="bi bi-check-lg me-1"></i>Accept &amp; Show</button>
                           <button class="btn btn-sm btn-outline-danger btn-pill px-3 btn-set-approval" data-id="${c.court_id}" data-status="declined">Decline</button>`;
            } else if (ap === 'approved') {
                actions = `<button class="btn btn-sm btn-outline-warning btn-pill px-3 btn-set-approval" data-id="${c.court_id}" data-status="pending">Hide</button>
                           <button class="btn btn-sm btn-outline-danger btn-pill btn-del-court" data-id="${c.court_id}" title="Delete"><i class="bi bi-trash"></i></button>`;
            } else {
                actions = `<button class="btn btn-sm btn-success fw-bold btn-pill px-3 btn-set-approval" data-id="${c.court_id}" data-status="approved">Approve</button>
                           <button class="btn btn-sm btn-outline-danger btn-pill btn-del-court" data-id="${c.court_id}" title="Delete"><i class="bi bi-trash"></i></button>`;
            }

            rows += `<tr class="${ap === 'pending' ? 'row-pending' : ''}">
                <td><div class="d-flex align-items-center gap-2"><img src="${MP.esc(c.cover_photo)}" class="thumb" alt="">
                    <div><span class="ref">${MP.esc(c.court_code)}</span><div class="fw-bold mt-1">${MP.esc(c.court_name)}</div></div></div></td>
                <td><div class="fw-bold text-dark">${MP.esc(c.owner_name)}</div><div class="text-muted">${MP.esc(c.owner_code || '')} &bull; ${MP.esc(c.owner_phone || c.contact_phone || '')}</div></td>
                <td><span class="pill pill-info mb-1">Brgy. ${MP.esc(c.barangay)}</span><div>${MP.esc(c.barangay_address)}</div></td>
                <td><div>${MP.esc(String(c.open_time).slice(0,5))} – ${MP.esc(String(c.close_time).slice(0,5))}</div><div class="text-muted">Closed: ${MP.esc(c.closed_days || 'None')}</div><div class="fw-semibold text-primary">₱${MP.esc(c.hourly_rate)}/hr</div></td>
                <td>${MP.pill(ls.short || ls.code, lsKind)}<div class="text-muted mt-1" style="font-size:.72rem">${c.available_courts}/${c.total_courts} courts</div></td>
                <td>${apBadge}</td>
                <td class="text-nowrap">${actions}</td></tr>`;
        });
        $('#tblAdminCourts tbody').html(rows || MP.emptyRow(7, 'bi-building', 'No court listings match your filters.'));
    }

    $('#admCourtSearch').on('input search', function () {
        if (!courtSearchTouched) {
            $(this).val('');
            return;
        }
        renderCourtsTable();
    });
    $('#admFilterApproval, #admFilterBrgy, #admFilterOwner').on('change', renderCourtsTable);

    function loadCourts() {
        $.getJSON('api/courts.php', { scope: 'manage' }, function (res) {
            if (!res || !Array.isArray(res.data)) return;
            allCourts = res.data;
            populateOwnerDropdowns();
            renderCourtsTable();
            renderAdminMap();
        });
    }

    function loadOwners() {
        $.getJSON('api/admin_overview.php', { type: 'owners' }, function (res) {
            const list = res.data || [];
            $('#tblAdminOwners tbody').html(list.map(o => {
                const sKind = o.account_status === 'active' ? 'ok' : (o.account_status === 'pending' ? 'wait' : 'bad');
                const toggleBtn = o.account_status === 'active'
                    ? `<button class="btn btn-sm btn-outline-danger btn-pill btn-user-status" data-uid="${o.user_id}" data-st="suspended">Suspend</button>`
                    : `<button class="btn btn-sm btn-success btn-pill btn-user-status" data-uid="${o.user_id}" data-st="active">Activate</button>`;
                return `<tr>
                    <td><span class="ref">${MP.esc(o.owner_code || 'OWN')}</span></td>
                    <td class="fw-bold">${MP.esc(o.owner_name)}</td>
                    <td>${MP.esc(o.email)}</td>
                    <td>${MP.esc(o.phone || '—')}</td>
                    <td><span class="pill pill-info">${MP.esc(o.courts_count)} court(s)</span></td>
                    <td>${MP.pill(o.account_status.toUpperCase(), sKind)}</td>
                    <td>${toggleBtn}</td></tr>`;
            }).join('') || MP.emptyRow(7, 'bi-building', 'No Court Owners registered yet.'));
        });
    }

    function loadUsers() {
        $.getJSON('api/admin_overview.php', { type: 'users' }, function (res) {
            $('#tblAdminUsers tbody').html((res.data || []).map(u => {
                const rKind = u.role === 'admin' ? 'purple' : (u.role === 'owner' ? 'ok' : 'info');
                const sKind = u.account_status === 'active' ? 'ok' : (u.account_status === 'pending' ? 'wait' : 'bad');
                const act = u.role === 'admin' ? '<span class="text-muted">Protected</span>' : (
                    u.account_status === 'active'
                        ? `<button class="btn btn-sm btn-outline-danger btn-pill btn-user-status" data-uid="${u.user_id}" data-st="suspended">Suspend</button>`
                        : `<button class="btn btn-sm btn-success btn-pill btn-user-status" data-uid="${u.user_id}" data-st="active">Activate</button>`
                );
                return `<tr>
                    <td><div class="fw-bold">${MP.esc(u.owner_name || u.full_name)}</div>${u.owner_code ? `<span class="ref">${MP.esc(u.owner_code)}</span>` : ''}</td>
                    <td>${MP.esc(u.email)}</td>
                    <td>${MP.esc(u.phone || '—')}</td>
                    <td>${MP.pill(u.role.toUpperCase(), rKind)}</td>
                    <td>${MP.esc(u.courts_count)}</td>
                    <td>${MP.pill(u.account_status.toUpperCase(), sKind)}</td>
                    <td><small class="text-muted">${MP.esc(u.created_at)}</small></td>
                    <td>${act}</td></tr>`;
            }).join('') || MP.emptyRow(8, 'bi-people', 'No accounts found.'));
        });
    }

    function loadBookingsReadOnly() {
        $.getJSON('api/bookings.php', function (res) {
            allBookings = res.data || [];
            $('#tblAdminBookingsRO tbody').html(allBookings.slice(0, 40).map(b => {
                const st = b.status === 'Approved' || b.status === 'Completed' ? 'ok' : (b.status === 'Pending' ? 'wait' : 'bad');
                return `<tr><td><span class="ref">${MP.esc(b.booking_ref)}</span></td><td>${MP.esc(b.court_name)}</td><td>${MP.esc(b.owner_name)}</td>
                    <td>${MP.esc(b.player_name)}</td><td>${MP.esc(b.booking_date)}</td><td class="fw-bold">${MP.peso2(b.total_amount)}</td><td>${MP.pill(b.status, st)}</td></tr>`;
            }).join('') || MP.emptyRow(7, 'bi-receipt', 'No bookings recorded yet.'));
        });
    }

    function loadLogs() {
        $.getJSON('api/admin_overview.php', { type: 'logs' }, function (res) {
            $('#tblAdminLogs tbody').html((res.data || []).map(l => `<tr>
                <td class="text-muted">#${MP.esc(l.log_id)}</td>
                <td>${MP.pill(l.event_type, 'purple')}</td>
                <td>${l.reference_code ? `<span class="ref">${MP.esc(l.reference_code)}</span>` : '—'}</td>
                <td>${MP.esc(l.details)}</td>
                <td class="fw-semibold">${MP.esc(l.actor_name)}</td>
                <td><small class="text-muted">${MP.esc(l.created_at)}</small></td></tr>`).join('') || MP.emptyRow(6, 'bi-journal', 'No activity logs yet.'));
        });
    }

    $('#btnSubmitCreateOwner').click(function () {
        const phone = $('#coPhone').val().trim();
        if (!MP.isValidPhPhone(phone)) {
            MP.toast('Contact number must be exactly 11 digits starting with 09 (numbers only).', false);
            $('#coPhone').focus();
            return;
        }
        const closedDays = $('.co-closed-day:checked').map((_, el) => el.value).get();
        const btn = $(this).prop('disabled', true);
        $.ajax({
            url: 'api/admin_overview.php',
            type: 'POST',
            contentType: 'application/json',
            data: JSON.stringify({
                action: 'create_owner',
                owner_name: $('#coOwnerName').val().trim(),
                email: $('#coEmail').val().trim(),
                password: $('#coPassword').val(),
                phone: phone,
                court_name: $('#coCourtName').val().trim(),
                barangay: $('#coBarangay').val(),
                barangay_address: $('#coAddress').val().trim(),
                latitude: $('#coLat').val(),
                longitude: $('#coLng').val(),
                total_courts: $('#coTotalCourts').val(),
                hourly_rate: $('#coHourly').val(),
                open_play_fee: $('#coOpenFee').val(),
                open_time: $('#coOpenTime').val(),
                close_time: $('#coCloseTime').val(),
                closed_days: closedDays
            }),
            success: (res) => {
                btn.prop('disabled', false);
                bootstrap.Modal.getOrCreateInstance(document.getElementById('modalCreateOwner')).hide();
                $('#coOwnerName, #coEmail, #coPassword, #coPhone, #coCourtName, #coAddress').val('');
                $('.co-closed-day').prop('checked', false);
                MP.toast(res.message);
                loadStats(); loadCourts(); loadOwners(); loadUsers(); loadLogs();
            },
            error: (xhr) => { btn.prop('disabled', false); MP.fail(xhr); }
        });
    });

    $(document).on('click', '.btn-set-approval', function () {
        $.ajax({
            url: 'api/courts.php?id=' + $(this).data('id'), type: 'PUT', contentType: 'application/json',
            data: JSON.stringify({ approval_status: $(this).data('status') }),
            success: (res) => { MP.toast(res.message); loadStats(); loadCourts(); loadOwners(); loadLogs(); },
            error: MP.fail
        });
    });

    $(document).on('click', '.btn-del-court', function () {
        if (!confirm('Permanently delete this court listing?')) return;
        $.ajax({
            url: 'api/courts.php?id=' + $(this).data('id'), type: 'DELETE',
            success: (res) => { MP.toast(res.message); loadStats(); loadCourts(); loadOwners(); loadLogs(); },
            error: MP.fail
        });
    });

    $(document).on('click', '.btn-user-status', function () {
        $.ajax({
            url: 'api/admin_overview.php', type: 'PUT', contentType: 'application/json',
            data: JSON.stringify({ action: 'user_status', user_id: $(this).data('uid'), account_status: $(this).data('st') }),
            success: (res) => { MP.toast(res.message); loadStats(); loadOwners(); loadUsers(); loadLogs(); },
            error: MP.fail
        });
    });

    $('#btnAdminCsv').click(function () {
        const safe = v => { let s = String(v ?? ''); if (/^[=+\-@]/.test(s)) s = "'" + s; return '"' + s.replace(/"/g, '""') + '"'; };
        const head = ['Booking ID', 'Receipt #', 'Player', 'Court', 'Barangay', 'Owner', 'Date', 'Start', 'End', 'Method', 'Amount', 'Payment', 'Status'];
        const lines = allBookings.map(b => [b.booking_ref, b.receipt_no || '', b.player_name, b.court_name, b.barangay || '', b.owner_name || '', b.booking_date, String(b.start_time).slice(0,5), String(b.end_time).slice(0,5), b.payment_method || '', b.total_amount, b.payment_status, b.status]);
        const csv = [head].concat(lines).map(r => r.map(safe).join(',')).join('\r\n');
        const a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob(['\ufeff' + csv], { type: 'text/csv' }));
        a.download = 'matipickle-platform-bookings-' + new Date().toISOString().slice(0, 10) + '.csv';
        a.click();
    });

    loadStats();
    loadCourts();
    loadOwners();
    loadUsers();
    loadBookingsReadOnly();
    loadLogs();
    notifBell.load(false);

    new RealtimeSync({
        onCourts:   () => { loadStats(); loadCourts(); },
        onBookings: () => { loadStats(); loadBookingsReadOnly(); },
        onUsers:    () => { loadStats(); loadOwners(); loadUsers(); },
        onLogs:     () => { loadLogs(); },
        onNotifs:   () => { notifBell.load(true); }
    }, 3000).start();
});
</script>
</body>
</html>
