<?php
session_start();
$role = $_SESSION['role'] ?? '';
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}
if ($role === 'admin') {
    header("Location: admin_dashboard.php");
    exit();
}
if ($role !== 'owner') {
    header("Location: player_portal.php");
    exit();
}

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/patterns/CreationalPatterns.php';

$profile   = UserRoleFactory::create($role);
$lastLogin = $_COOKIE['pickle_last_login'] ?? 'Active Session';
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$ownerName = trim((string)($_SESSION['owner_name'] ?? $_SESSION['full_name'] ?? $_SESSION['name'] ?? 'Court Owner'));
$ownerCode = $_SESSION['owner_code'] ?? 'OWN';
$initial   = strtoupper(mb_substr($ownerName, 0, 1));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Court Owner Console | MatiPickle</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="assets/css/matipickle.css" rel="stylesheet">
    <link rel="icon" type="image/jpeg" href="assets/img/favicon.jpg?v=3">
    <link rel="apple-touch-icon" href="assets/img/favicon.jpg?v=3">
    <style>
        .welcome{background:#fff;border:1px solid var(--line);border-radius:18px;padding:18px 22px;position:relative;overflow:hidden}
        .welcome::before{content:"";position:absolute;inset:0 auto 0 0;width:6px;background:var(--emerald)}
        .meta-chip{display:inline-flex;align-items:center;gap:6px;background:#ecfdf5;border-radius:99px;padding:4px 12px;font-size:.78rem;color:#065f46;font-weight:600}
        .tabs-wrap{background:#fff;border:1px solid var(--line);border-radius:16px;padding:8px;overflow-x:auto}
        .nav-pills{flex-wrap:nowrap;gap:6px}
        .nav-pills .nav-link{font-weight:700;color:#475569;border-radius:11px;white-space:nowrap;padding:10px 16px}
        .nav-pills .nav-link:hover{background:#f1f4fa}
        .nav-pills .nav-link.active{background:var(--emerald);color:#fff}
        .tab-count{background:var(--lime);color:var(--navy-d);border-radius:99px;font-size:.7rem;font-weight:800;padding:1px 8px;margin-left:6px}
        .panel{background:#fff;border:1px solid var(--line);border-radius:18px;padding:22px;box-shadow:0 4px 16px rgba(15,23,42,.04)}
        .panel-title{font-weight:800;font-size:1.1rem;margin:0}
        .p-av{width:36px;height:36px;border-radius:50%;background:#d1fae5;color:var(--emerald);display:grid;place-items:center;font-weight:800;flex:none}
        .thumb{width:56px;height:44px;object-fit:cover;border-radius:10px;border:1px solid var(--line)}
        .owner-photo-card{border:1px solid var(--line);border-radius:14px;overflow:hidden;background:#fff}
        .owner-photo-card img{width:100%;height:150px;object-fit:cover}
        .owner-map-card{position:relative;height:520px;border-radius:18px;overflow:hidden;background:#0f172a;border:1px solid var(--line)}
        .owner-map-card.map-fs{position:fixed;inset:0;z-index:2000;height:100vh;border-radius:0}
        #ownerMatiMap{position:absolute;inset:0;z-index:1}
        .map-tools{position:absolute;top:12px;left:12px;z-index:500;display:flex;gap:6px}
        .map-tools .btn{border-radius:99px;font-weight:700;font-size:.78rem;box-shadow:0 4px 12px rgba(0,0,0,.25)}
        .map-bottom{position:absolute;bottom:14px;left:14px;z-index:500;display:flex;gap:8px;flex-wrap:wrap}
        .open-in-maps-btn{background:rgba(11,27,63,.92);color:#fff;border:0;border-radius:99px;padding:7px 14px;font-size:.78rem;font-weight:700;text-decoration:none;display:inline-flex;align-items:center;gap:6px;box-shadow:0 6px 16px rgba(0,0,0,.35)}
        .popup-photos{display:flex;gap:4px;margin-bottom:8px;border-radius:10px;overflow:hidden}
        .popup-photos img{height:82px;object-fit:cover;flex:1;min-width:0}
        .venue-card{border:1px solid var(--line);border-radius:16px;padding:16px;background:#fff;transition:box-shadow .15s}
        .venue-card:hover{box-shadow:0 10px 24px rgba(15,23,42,.06)}
        .venue-lbl{font-size:.63rem;letter-spacing:-.01em;white-space:nowrap}
        .loc-editor-wrap{position:relative;height:360px;border-radius:14px;overflow:hidden;border:1px solid var(--line);background:#0f172a}
        #locEditMap{position:absolute;inset:0;z-index:1}
        .loc-map-tools{position:absolute;top:10px;left:10px;z-index:500;display:flex;gap:6px}
        .loc-map-tools .btn{border-radius:99px;font-weight:700;font-size:.74rem;box-shadow:0 4px 10px rgba(0,0,0,.25)}
        .coord-pill{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:.78rem}
    </style>
    <!-- UI upgrade layer: keep AFTER the inline <style> so it overrides it -->
    <link href="assets/css/owner_upgrade.css?v=1" rel="stylesheet">
</head>
<body>

<header class="mp-header owner-theme">
    <div class="mp-bar">
        <a href="owner_dashboard.php" class="mp-brand"><img src="assets/img/logo.png" class="logo" alt="MatiPickle">MatiPickle</a>
        <span class="mp-divider"></span>
        <img src="assets/img/seal.png" class="mp-seal" alt="City of Mati">
        <nav class="mp-nav">
            <span class="mp-link active"><i class="bi bi-building-check"></i>Court Owner Console</span>
        </nav>
        <div class="mp-right">
            <span class="live-indicator" title="Real-time updates active — new player bookings appear immediately without refreshing">
                <span class="live-pulse"></span><span class="txt">Live Sync</span>
            </span>

            <div class="dropdown">
                <button class="mp-icon-btn" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-label="Notifications">
                    <i class="bi bi-bell-fill"></i>
                    <span class="mp-badge-num d-none" id="ownerNotifBadge">0</span>
                </button>
                <div class="dropdown-menu dropdown-menu-end mp-menu notif-dropdown">
                    <div class="d-flex justify-content-between align-items-center px-2 pb-2 border-bottom">
                        <span class="fw-bold small">Court Owner Notifications</span>
                        <a href="#" id="ownerMarkAllRead" class="small text-decoration-none fw-semibold">Mark all read</a>
                    </div>
                    <div id="ownerNotifList" class="notif-list"></div>
                </div>
            </div>

            <div class="dropdown">
                <button class="mp-profile" data-bs-toggle="dropdown">
                    <span class="mp-avatar"><?= htmlspecialchars($initial) ?></span>
                    <span class="nm"><?= htmlspecialchars($ownerName) ?></span><i class="bi bi-chevron-down small"></i>
                </button>
                <div class="dropdown-menu dropdown-menu-end mp-menu">
                    <div class="px-2 pb-2">
                        <div class="fw-bold"><?= htmlspecialchars($ownerName) ?></div>
                        <div class="small text-muted">Owner Key: <b><?= htmlspecialchars($ownerCode) ?></b> &bull; <?= htmlspecialchars($lastLogin) ?></div>
                    </div>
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
            <h4 class="fw-bold mb-1"><?= htmlspecialchars($ownerName) ?> <?= $profile->getBadgeHtml() ?></h4>
            <div class="d-flex flex-wrap gap-2 mt-2">
                <span class="meta-chip"><i class="bi bi-key-fill"></i>Owner ID: <?= htmlspecialchars($ownerCode) ?></span>
                <span class="meta-chip"><i class="bi bi-clock-history"></i><?= htmlspecialchars($lastLogin) ?></span>
                <span class="meta-chip"><i class="bi bi-shield-check"></i>Dedicated Console — Manage Only Your Own Venues &amp; Customers</span>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button class="btn btn-outline-success btn-pill px-3 py-2 fw-bold" data-bs-toggle="modal" data-bs-target="#modalWalkIn">
                <i class="bi bi-person-walking me-1"></i> Record Walk-In
            </button>
            <button class="btn btn-lime px-4 py-2" data-bs-toggle="modal" data-bs-target="#modalAddCourt">
                <i class="bi bi-plus-circle-fill me-1"></i> Register Additional Court
            </button>
        </div>
    </div>

    <div id="pendingBanner" class="alert alert-warning rounded-4 d-none mb-4">
        <i class="bi bi-hourglass-split me-2"></i><strong>Pending Admin Review:</strong> You have additional court branch(es) awaiting System Admin verification before going live on the Mati City map.
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3"><div class="stat"><div class="ico ico-warn"><i class="bi bi-hourglass-split"></i></div><div><div class="lbl">Pending Bookings</div><div class="num" id="statPending">0</div></div></div></div>
        <div class="col-6 col-xl-3"><div class="stat"><div class="ico ico-ok"><i class="bi bi-check2-circle"></i></div><div><div class="lbl">Approved / Completed</div><div class="num" id="statApproved">0</div></div></div></div>
        <div class="col-6 col-xl-3"><div class="stat"><div class="ico ico-blue"><i class="bi bi-grid-3x3-gap-fill"></i></div><div><div class="lbl">My Live Venues</div><div class="num" id="statLiveVenues">0</div></div></div></div>
        <div class="col-6 col-xl-3"><div class="stat"><div class="ico ico-dark"><i class="bi bi-cash-coin"></i></div><div><div class="lbl">Verified Paid Sales</div><div class="num" id="statRevenue">₱0</div></div></div></div>
    </div>

    <div class="tabs-wrap mb-4">
        <ul class="nav nav-pills">
            <li class="nav-item"><button class="nav-link active" data-bs-toggle="pill" data-bs-target="#tabBookings"><i class="bi bi-calendar-check me-2"></i>Incoming Customer Bookings<span class="tab-count d-none" id="tabPendingCount">0</span></button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabVenues"><i class="bi bi-sliders me-2"></i>My Venue Operations &amp; Photos<span class="tab-count d-none" id="tabPendingCourtCount">0</span></button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabSessions"><i class="bi bi-people me-2"></i>My Open Play Sessions</button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabOwnerMap" id="btnTabOwnerMap"><i class="bi bi-map me-2"></i>My Venues on Mati Map</button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabLogs"><i class="bi bi-journal-text me-2"></i>Activity Logs</button></li>
        </ul>
    </div>

    <div class="tab-content">
        <div class="tab-pane fade show active" id="tabBookings">
            <div class="panel">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h5 class="panel-title">Customer Reservations, Payment Verification &amp; Receipts</h5>
                        <small class="text-muted">Approve when the customer pays at the venue or via online transfer (GCash/Maya/Bank) to issue an Official Receipt.</small>
                    </div>
                    <button id="btnExportCsv" class="btn btn-sm btn-outline-dark btn-pill px-3"><i class="bi bi-download me-1"></i>Export CSV</button>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-md-3"><input type="text" id="bkSearch" class="form-control form-control-sm" placeholder="Search player, ref, court..."></div>
                    <div class="col-6 col-md-3"><select id="bkFilterStatus" class="form-select form-select-sm"><option value="">All Status</option><option>Pending</option><option>Approved</option><option>Completed</option><option>Rejected</option><option>Cancelled</option></select></div>
                    <div class="col-6 col-md-3"><select id="bkFilterPay" class="form-select form-select-sm"><option value="">All Payments</option><option value="Paid">Paid</option><option value="Unpaid">Unpaid</option></select></div>
                    <div class="col-12 col-md-3"><input type="date" id="bkFilterDate" class="form-control form-control-sm"></div>
                </div>
                <div class="small text-muted mb-2" id="bkFilteredInfo"></div>
                <div class="table-responsive">
                    <table class="table tbl align-middle small" id="tblOwnerBookings">
                        <thead><tr><th>Ref &amp; Receipt</th><th>Customer</th><th>Court Venue</th><th>Schedule</th><th>Payment Method</th><th>Amount</th><th>Status</th><th>Owner Actions</th></tr></thead>
                        <tbody><tr><td colspan="8" class="empty">Loading bookings...</td></tr></tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="tabVenues">
            <div class="panel">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h5 class="panel-title">My Venue Operations, Live Availability &amp; Photos</h5>
                        <small class="text-muted">Update your hourly/Open Play rates, Available Courts, Total Courts, live status, operating hours, closed days, and exact map pinpoint.</small>
                    </div>
                    <button class="btn btn-lime btn-sm px-3 py-2" data-bs-toggle="modal" data-bs-target="#modalAddCourt"><i class="bi bi-plus-lg me-1"></i>Add Branch</button>
                </div>
                <div id="ownerVenuesContainer" class="d-flex flex-column gap-3">
                    <div class="empty">Loading your courts...</div>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="tabSessions">
            <div class="panel">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h5 class="panel-title">Open Play Sessions Hosted by Your Courts</h5>
                        <small class="text-muted">Post social Open Play sessions for your approved courts and manage the joined player roster.</small>
                    </div>
                    <button class="btn btn-lime btn-sm px-3 py-2" data-bs-toggle="modal" data-bs-target="#modalAddSession"><i class="bi bi-plus-lg me-1"></i> Post Open Play</button>
                </div>
                <div class="table-responsive">
                    <table class="table tbl align-middle small" id="tblOwnerSessions">
                        <thead><tr><th>Session Title</th><th>Venue</th><th>Date &amp; Time</th><th>Skill</th><th>Fee</th><th>Joined Players</th><th>Status</th><th>Actions</th></tr></thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="tabOwnerMap">
            <div class="panel">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h5 class="panel-title">My Registered Courts on the City of Mati Map</h5>
                        <small class="text-muted">Verify your exact pinpointed locations or pick a court below to update its map pin directly in the database.</small>
                    </div>
                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        <select id="ownerMapBrgy" class="form-select form-select-sm" style="width:auto"></select>
                        <select id="ownerMapEditSelect" class="form-select form-select-sm" style="width:auto;min-width:190px">
                            <option value="">Select court to edit pin...</option>
                        </select>
                        <button class="btn btn-sm btn-lime btn-pill px-3" id="btnOpenMapPinEditor"><i class="bi bi-geo-alt-fill me-1"></i>Edit Map Pin</button>
                        <button class="btn btn-sm btn-outline-primary btn-pill" id="btnOwnerGps"><i class="bi bi-crosshair me-1"></i>My GPS</button>
                    </div>
                </div>
                <div class="owner-map-card" id="ownerMapCard">
                    <div id="ownerMatiMap"></div>
                    <div class="map-tools">
                        <button type="button" class="btn btn-light owner-layer-btn" data-layer="satellite">Satellite</button>
                        <button type="button" class="btn btn-dark owner-layer-btn" data-layer="street">Street</button>
                    </div>
                    <div class="nav-drawer">
                        <div class="nav-drawer-head">
                            <div><div class="fw-bold nav-dest-title">Route</div><div class="nav-dest-meta opacity-75" style="font-size:.72rem"></div></div>
                            <button class="btn btn-sm btn-outline-light py-0 px-2 btn-close-nav">&times;</button>
                        </div>
                        <div class="nav-drawer-steps"></div>
                    </div>
                    <div class="map-bottom">
                        <button id="btnOwnerResetMap" class="open-in-maps-btn"><i class="bi bi-arrows-fullscreen"></i> Center My Courts</button>
                    </div>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="tabLogs">
            <div class="panel">
                <h5 class="panel-title">Court Activity Logs</h5>
                <p class="text-muted small mb-3">Real-time history of reservations, walk-ins, receipts, and venue updates for your courts.</p>
                <div class="table-responsive">
                    <table class="table tbl align-middle small" id="tblOwnerLogs">
                        <thead><tr><th>ID</th><th>Event</th><th>Reference</th><th>Details</th><th>Actor</th><th>Timestamp</th></tr></thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- MODAL: DEDICATED MAP LOCATION EDITOR -->
<div class="modal fade" id="modalEditLocation" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content shadow">
            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="modal-title fw-bold mb-0"><i class="bi bi-pin-map-fill text-danger me-2"></i><span id="locModalTitle">Set Court Map Location</span></h5>
                    <small class="text-muted">Click on the map, drag the pin, use GPS, or paste Google Maps coordinates, then save to update the database.</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body pt-3">
                <input type="hidden" id="locCourtId">

                <div class="row g-2 mb-2">
                    <div class="col-md-6 brgy-suggest-wrap">
                        <label class="form-label small fw-bold">Barangay / Address in Mati City</label>
                        <input type="text" id="locAddr" class="form-control form-control-sm" autocomplete="off" placeholder="Search barangay...">
                        <input type="hidden" id="locBrgy" value="Central">
                        <div id="locBrgyList" class="brgy-suggest-list"></div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Paste Google Maps Link or Lat, Lng</label>
                        <div class="input-group input-group-sm">
                            <input type="text" id="locGmapsPaste" class="form-control" placeholder="e.g., 6.955123, 126.216543 or Maps URL">
                            <button type="button" class="btn btn-outline-secondary" id="btnApplyLocPaste">Apply</button>
                        </div>
                    </div>
                </div>

                <div class="loc-editor-wrap mb-2">
                    <div id="locEditMap"></div>
                    <div class="loc-map-tools">
                        <button type="button" class="btn btn-light loc-layer-btn" data-layer="satellite">Satellite</button>
                        <button type="button" class="btn btn-dark loc-layer-btn" data-layer="street">Street</button>
                        <button type="button" class="btn btn-light" id="btnLocUseGps"><i class="bi bi-crosshair me-1"></i>Use My GPS</button>
                    </div>
                </div>

                <div class="row g-2 align-items-end">
                    <div class="col-6 col-md-4">
                        <label class="form-label small fw-bold">Latitude</label>
                        <input type="number" step="0.000001" id="locLat" class="form-control form-control-sm coord-pill">
                    </div>
                    <div class="col-6 col-md-4">
                        <label class="form-label small fw-bold">Longitude</label>
                        <input type="number" step="0.000001" id="locLng" class="form-control form-control-sm coord-pill">
                    </div>
                    <div class="col-12 col-md-4">
                        <a href="#" target="_blank" rel="noopener" id="locVerifyGmaps" class="btn btn-sm btn-outline-dark w-100">
                            <i class="bi bi-box-arrow-up-right me-1"></i>Check in Google Maps
                        </a>
                    </div>
                </div>
                <div class="small mt-2 text-muted" id="locStatusText">Click or drag the marker onto your court's exact building/lot.</div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light btn-pill px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="btnSaveLocation" class="btn btn-lime px-4 py-2"><i class="bi bi-check2-circle me-1"></i>Save Location to Database</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL: REGISTER ADDITIONAL COURT -->
<div class="modal fade" id="modalAddCourt" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content shadow">
            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="modal-title fw-bold mb-0"><i class="bi bi-plus-circle-fill text-success me-2"></i>Register Additional Pickleball Court</h5>
                    <small class="text-muted">Submitted under your Court Owner Key for System Admin review before going live.</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body pt-2">
                <div class="row g-2 mb-2">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Court Owner Name (Primary Key)</label>
                        <input type="text" class="form-control form-control-sm bg-light fw-bold" value="<?= htmlspecialchars($ownerName) ?> (<?= htmlspecialchars($ownerCode) ?>)" readonly>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">New Court Venue Name *</label>
                        <input type="text" id="newCourtName" class="form-control form-control-sm" placeholder="e.g., Horizon Dahican Annex">
                    </div>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-md-7 brgy-suggest-wrap">
                        <label class="form-label small fw-bold">Barangay / Address in Mati City (Auto-Suggest) *</label>
                        <input type="text" id="newCourtAddr" class="form-control form-control-sm" autocomplete="off" placeholder="Type e.g., Dahican, Central, Matiao, Sainz...">
                        <input type="hidden" id="newCourtBrgy" value="Central">
                        <div id="newCourtBrgyList" class="brgy-suggest-list"></div>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small fw-bold">Contact Number (11 digits, 09...) *</label>
                        <input type="text" id="newCourtPhone" class="form-control form-control-sm phone-ph" maxlength="11" inputmode="numeric" placeholder="09XXXXXXXXX">
                        <div class="form-text" style="font-size:.7rem">Digits only, exactly 11 numbers starting with 09.</div>
                    </div>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-4 col-md-2"><label class="form-label small fw-bold">Total Courts</label><input type="number" id="newCourtTotal" class="form-control form-control-sm" value="2" min="1" max="30"></div>
                    <div class="col-4 col-md-3"><label class="form-label small fw-bold">Hourly Rate (₱)</label><input type="number" id="newCourtRate" class="form-control form-control-sm" value="180" min="0"></div>
                    <div class="col-4 col-md-3"><label class="form-label small fw-bold">Open Play (₱)</label><input type="number" id="newCourtFee" class="form-control form-control-sm" value="100" min="0"></div>
                    <div class="col-6 col-md-2"><label class="form-label small fw-bold">Opens</label><input type="time" id="newCourtOpen" class="form-control form-control-sm" value="08:00"></div>
                    <div class="col-6 col-md-2"><label class="form-label small fw-bold">Closes</label><input type="time" id="newCourtClose" class="form-control form-control-sm" value="22:00"></div>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Closed Days (Leave unchecked if Open Daily)</label>
                        <div class="d-flex flex-wrap gap-2 small">
                            <?php foreach (['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $d): ?>
                                <label class="form-check form-check-inline m-0"><input type="checkbox" class="form-check-input add-closed-day" value="<?= $d ?>"> <?= $d ?></label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Amenities</label>
                        <div class="d-flex flex-wrap gap-2 small">
                            <?php foreach (['Covered Roof','Indoor','LED Lights','Paddle Rental','Parking','Restrooms','Drinking Water'] as $am): ?>
                                <label class="form-check form-check-inline m-0"><input type="checkbox" class="form-check-input add-amenity" value="<?= $am ?>" <?= in_array($am, ['LED Lights','Parking']) ? 'checked' : '' ?>> <?= $am ?></label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-1 mt-2">
                    <label class="form-label small fw-bold mb-0"><i class="bi bi-pin-map-fill text-danger me-1"></i>Pinpoint Exact Location on Mati City Map *</label>
                    <button type="button" class="btn btn-sm btn-outline-primary btn-pill py-0 px-2" id="btnAddUseGps"><i class="bi bi-crosshair me-1"></i>Use My GPS</button>
                </div>
                <div id="addCourtPinMap" class="pinpoint-map-box mb-2"></div>
                <div class="row g-2 mb-2">
                    <div class="col-6 col-md-3">
                        <label class="form-label small fw-bold">Latitude</label>
                        <input type="number" step="0.000001" id="newCourtLat" class="form-control form-control-sm coord-pill" value="<?= MATI_DEFAULT_LAT ?>">
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small fw-bold">Longitude</label>
                        <input type="number" step="0.000001" id="newCourtLng" class="form-control form-control-sm coord-pill" value="<?= MATI_DEFAULT_LNG ?>">
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label small fw-bold">Paste Google Maps Link or Lat, Lng</label>
                        <div class="input-group input-group-sm">
                            <input type="text" id="addGmapsPaste" class="form-control" placeholder="6.9551, 126.2165 or Maps URL">
                            <button type="button" class="btn btn-outline-secondary" id="btnApplyAddPaste">Apply</button>
                        </div>
                    </div>
                </div>
                <div class="small text-muted mb-2" id="addPinLabel">Click or drag the pin to the exact court location inside Mati City.</div>

                <label class="form-label small fw-bold">Court Photos (Optional — JPG, PNG, WEBP)</label>
                <input type="file" id="newCourtPhotos" class="form-control form-control-sm" accept="image/jpeg,image/png,image/webp" multiple>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light btn-pill px-4" data-bs-dismiss="modal">Cancel</button>
                <button id="btnCreateCourt" class="btn btn-lime px-4 py-2"><i class="bi bi-send-check-fill me-1"></i>Submit Court for Admin Approval</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL: EDIT COURT DETAILS + PINPOINT -->
<div class="modal fade" id="modalEditCourt" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content shadow">
            <div class="modal-header border-0 pb-0">
                <div><h5 class="modal-title fw-bold mb-0" id="ecTitle">Edit Court Details</h5><small class="text-muted">Update venue info, Barangay, hours, closed days, and exact map pinpoint.</small></div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="ecId">
                <div class="row g-2 mb-2">
                    <div class="col-md-6"><label class="form-label small fw-bold">Court Name *</label><input id="ecName" class="form-control form-control-sm"></div>
                    <div class="col-md-6"><label class="form-label small fw-bold">Contact Number (11 digits, 09...) *</label><input id="ecPhone" class="form-control form-control-sm phone-ph" maxlength="11" inputmode="numeric"></div>
                </div>
                <div class="mb-2 brgy-suggest-wrap">
                    <label class="form-label small fw-bold">Barangay / Address in Mati City (Auto-Suggest)</label>
                    <input id="ecAddr" class="form-control form-control-sm" autocomplete="off">
                    <input type="hidden" id="ecBrgy">
                    <div id="ecBrgyList" class="brgy-suggest-list"></div>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6"><label class="form-label small fw-bold">Opening Time</label><input type="time" id="ecOpen" class="form-control form-control-sm"></div>
                    <div class="col-6"><label class="form-label small fw-bold">Closing Time</label><input type="time" id="ecClose" class="form-control form-control-sm"></div>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-bold">Closed Days</label>
                    <div class="d-flex flex-wrap gap-2 small">
                        <?php foreach (['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $d): ?>
                            <label class="form-check form-check-inline m-0"><input type="checkbox" class="form-check-input ec-closed-day" value="<?= $d ?>"> <?= $d ?></label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <label class="form-label small fw-bold mb-0">Map Pinpoint Location</label>
                    <button type="button" class="btn btn-sm btn-outline-primary btn-pill py-0 px-2" id="btnEditUseGps"><i class="bi bi-crosshair me-1"></i>Use My GPS</button>
                </div>
                <div id="editCourtPinMap" class="pinpoint-map-box mb-2"></div>
                <div class="row g-2 mb-1">
                    <div class="col-6 col-md-3">
                        <label class="form-label small fw-bold">Latitude</label>
                        <input type="number" step="0.000001" id="ecLat" class="form-control form-control-sm coord-pill">
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small fw-bold">Longitude</label>
                        <input type="number" step="0.000001" id="ecLng" class="form-control form-control-sm coord-pill">
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label small fw-bold">Paste Google Maps Link or Lat, Lng</label>
                        <div class="input-group input-group-sm">
                            <input type="text" id="ecGmapsPaste" class="form-control" placeholder="6.9551, 126.2165 or Maps URL">
                            <button type="button" class="btn btn-outline-secondary" id="btnApplyEcPaste">Apply</button>
                        </div>
                    </div>
                </div>
                <div class="small text-muted" id="editPinLabel"></div>
            </div>
            <div class="modal-footer border-0 pt-0"><button id="btnSaveDetails" class="btn btn-lime w-100 py-2">Save Venue Changes</button></div>
        </div>
    </div>
</div>

<!-- MODAL: WALK-IN CUSTOMER LOGGER -->
<div class="modal fade" id="modalWalkIn" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow">
            <div class="modal-header border-0 pb-0">
                <div><h5 class="modal-title fw-bold mb-0"><i class="bi bi-person-walking text-success me-2"></i>Record Walk-In Customer</h5><small class="text-muted">Logs instant cash/e-wallet walk-ins so live slot availability stays accurate.</small></div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-2"><label class="form-label small fw-bold">Approved Court Venue *</label><select id="wiCourtId" class="form-select form-select-sm"></select></div>
                <div class="row g-2 mb-2">
                    <div class="col-7"><label class="form-label small fw-bold">Customer Name *</label><input type="text" id="wiName" class="form-control form-control-sm" placeholder="Walk-in player name"></div>
                    <div class="col-5"><label class="form-label small fw-bold">Phone (Optional)</label><input type="text" id="wiPhone" class="form-control form-control-sm phone-ph" maxlength="11" inputmode="numeric" placeholder="09XXXXXXXXX"></div>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-4"><label class="form-label small fw-bold">Date</label><input type="date" id="wiDate" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>"></div>
                    <div class="col-4"><label class="form-label small fw-bold">Start</label><input type="time" id="wiStart" class="form-control form-control-sm" value="<?= date('H:00') ?>"></div>
                    <div class="col-4"><label class="form-label small fw-bold">End</label><input type="time" id="wiEnd" class="form-control form-control-sm" value="<?= date('H:00', strtotime('+1 hour')) ?>"></div>
                </div>
                <div class="row g-2">
                    <div class="col-4"><label class="form-label small fw-bold">Court #</label><input type="number" id="wiCourtNum" class="form-control form-control-sm" value="1" min="1"></div>
                    <div class="col-4"><label class="form-label small fw-bold">Players</label><input type="number" id="wiPlayers" class="form-control form-control-sm" value="4" min="1"></div>
                    <div class="col-4"><label class="form-label small fw-bold">Payment</label><select id="wiMethod" class="form-select form-select-sm"><option>Pay at Venue</option><option>GCash</option><option>Maya</option></select></div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0"><button id="btnSubmitWalkIn" class="btn btn-emerald w-100 py-2">Record Walk-In &amp; Issue Receipt</button></div>
        </div>
    </div>
</div>

<!-- MODAL: PHOTO MANAGER -->
<div class="modal fade" id="modalCourtPhotos" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content shadow">
            <div class="modal-header">
                <div><h5 class="modal-title fw-bold mb-0" id="pmCourtTitle">Manage Court Photos</h5><small class="text-muted">Upload court photos displayed to Mati City players.</small></div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="formUploadPhotos" class="rounded-4 p-3 mb-3" style="background:#f6f8fc;border:1px dashed #c3cbdb">
                    <input type="hidden" id="pmCourtId" name="court_id">
                    <div class="row g-2 align-items-end">
                        <div class="col-md-5"><label class="form-label small fw-bold">Images (JPG, PNG, WEBP) *</label><input type="file" id="pmFiles" name="photos[]" class="form-control form-control-sm" accept="image/jpeg,image/png,image/webp" multiple required></div>
                        <div class="col-md-4"><label class="form-label small fw-bold">Caption</label><input type="text" id="pmCaption" name="caption" class="form-control form-control-sm" placeholder="Court view description"></div>
                        <div class="col-md-3"><button type="submit" id="btnUploadPhotos" class="btn btn-lime btn-sm w-100 py-2"><i class="bi bi-cloud-upload-fill me-1"></i>Upload</button></div>
                    </div>
                </form>
                <div class="row g-3" id="pmGalleryGrid"></div>
            </div>
        </div>
    </div>
</div>

<!-- MODAL: POST OPEN PLAY -->
<div class="modal fade" id="modalAddSession" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow">
            <div class="modal-header border-0 pb-0"><h5 class="modal-title fw-bold">Post Open Play Session</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-2"><label class="form-label small fw-bold">Session Title *</label><input type="text" id="opTitle" class="form-control form-control-sm" placeholder="Afternoon Social Open Play"></div>
                <div class="row g-2 mb-2">
                    <div class="col-6"><label class="form-label small fw-bold">Approved Court *</label><select id="opCourtId" class="form-select form-select-sm"></select></div>
                    <div class="col-6"><label class="form-label small fw-bold">Skill Level</label><select id="opSkill" class="form-select form-select-sm"><option>All Levels</option><option>Beginner</option><option>Intermediate</option><option>Advanced</option></select></div>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-4"><label class="form-label small fw-bold">Date</label><input type="date" id="opDate" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>"></div>
                    <div class="col-4"><label class="form-label small fw-bold">Start</label><input type="time" id="opStart" class="form-control form-control-sm" value="16:00"></div>
                    <div class="col-4"><label class="form-label small fw-bold">End</label><input type="time" id="opEnd" class="form-control form-control-sm" value="20:00"></div>
                </div>
                <div class="row g-2">
                    <div class="col-6"><label class="form-label small fw-bold">Fee per Player (₱)</label><input type="number" id="opFee" class="form-control form-control-sm" value="100"></div>
                    <div class="col-6"><label class="form-label small fw-bold">Max Players</label><input type="number" id="opMax" class="form-control form-control-sm" value="20"></div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0"><button id="btnCreateSession" class="btn btn-lime w-100 py-2">Publish Open Play</button></div>
        </div>
    </div>
</div>

<!-- MODAL: OPEN PLAY PARTICIPANTS ROSTER -->
<div class="modal fade" id="modalRoster" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content shadow">
            <div class="modal-header">
                <div><h5 class="modal-title fw-bold mb-0" id="rosterTitle">Joined Players</h5><small class="text-muted" id="rosterSub"></small></div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <table class="table tbl small" id="tblRoster">
                    <thead><tr><th>Player</th><th>Phone</th><th>Skill</th><th>Method</th><th>Payment</th><th>Joined At</th><th></th></tr></thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index:3000" id="toastBox"></div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="assets/js/mati_barangays.js?v=6"></script>
<script src="assets/js/common.js?v=5"></script>
<script src="assets/js/realtime.js"></script>
<script src="assets/js/mati_map.js?v=6"></script>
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
    populateBarangaySelect('#ownerMapBrgy', true);

    let managedCourts = [];
    let allBookings = [];
    let allSessions = [];
    let activePhotoCourtId = null;
    let pendingEditCoords = null;

    let locMap = null;
    let locMarker = null;
    let locSatLayer = null;
    let locStreetLayer = null;
    let pendingLocCoords = null;

    function isWithinMatiBounds(lat, lng) {
        return Number.isFinite(lat) && Number.isFinite(lng) &&
            lat >= MATI_BOUNDS[0][0] && lat <= MATI_BOUNDS[1][0] &&
            lng >= MATI_BOUNDS[0][1] && lng <= MATI_BOUNDS[1][1];
    }

    function parseCoordsInput(raw) {
        const text = String(raw || '').trim();
        if (!text) return null;
        const patterns = [
            /@(-?\d+(?:\.\d+)?),\s*(-?\d+(?:\.\d+)?)/,
            /[?&](?:q|ll)=(-?\d+(?:\.\d+)?),\s*(-?\d+(?:\.\d+)?)/,
            /!3d(-?\d+(?:\.\d+)?)!4d(-?\d+(?:\.\d+)?)/,
            /(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)/
        ];
        for (const re of patterns) {
            const m = text.match(re);
            if (m) {
                const lat = parseFloat(m[1]);
                const lng = parseFloat(m[2]);
                if (Number.isFinite(lat) && Number.isFinite(lng)) return { lat, lng };
            }
        }
        return null;
    }

    const notifBell = new NotificationBell({
        badgeSel: '#ownerNotifBadge',
        listSel: '#ownerNotifList',
        markAllSel: '#ownerMarkAllRead'
    });

    const addPinPicker = new MatiPinpointPicker({
        containerId: 'addCourtPinMap', latInput: '#newCourtLat', lngInput: '#newCourtLng',
        coordsLabel: '#addPinLabel', bounds: MATI_BOUNDS, defaultCenter: MATI_CENTER
    });
    const editPinPicker = new MatiPinpointPicker({
        containerId: 'editCourtPinMap', latInput: '#ecLat', lngInput: '#ecLng',
        coordsLabel: '#editPinLabel', bounds: MATI_BOUNDS, defaultCenter: MATI_CENTER
    });

    attachBarangayAutosuggest('#newCourtAddr', '#newCourtBrgyList', '#newCourtBrgy', item => addPinPicker.setPoint(item.lat, item.lng, true));
    attachBarangayAutosuggest('#ecAddr', '#ecBrgyList', '#ecBrgy', item => editPinPicker.setPoint(item.lat, item.lng, true));
    attachBarangayAutosuggest('#locAddr', '#locBrgyList', '#locBrgy', item => setLocPoint(item.lat, item.lng, true));

    $('#modalAddCourt').on('shown.bs.modal', () => {
        const lat = parseFloat($('#newCourtLat').val()) || MATI_CENTER[0];
        const lng = parseFloat($('#newCourtLng').val()) || MATI_CENTER[1];
        addPinPicker.ensureInit(lat, lng);
        addPinPicker.setPoint(lat, lng, false);
        if (addPinPicker.map) addPinPicker.map.invalidateSize(true);
    });

    $('#modalEditCourt').on('shown.bs.modal', () => {
        const lat = pendingEditCoords ? pendingEditCoords.lat : (parseFloat($('#ecLat').val()) || MATI_CENTER[0]);
        const lng = pendingEditCoords ? pendingEditCoords.lng : (parseFloat($('#ecLng').val()) || MATI_CENTER[1]);
        editPinPicker.ensureInit(lat, lng);
        editPinPicker.setPoint(lat, lng, true);
        if (editPinPicker.map) editPinPicker.map.invalidateSize(true);
    });

    $('#btnAddUseGps').click(() => addPinPicker.useMyGps());
    $('#btnEditUseGps').click(() => editPinPicker.useMyGps());

    $('#newCourtLat, #newCourtLng').on('change', () => {
        const lat = parseFloat($('#newCourtLat').val());
        const lng = parseFloat($('#newCourtLng').val());
        if (isWithinMatiBounds(lat, lng)) addPinPicker.setPoint(lat, lng, true);
    });
    $('#ecLat, #ecLng').on('change', () => {
        const lat = parseFloat($('#ecLat').val());
        const lng = parseFloat($('#ecLng').val());
        if (isWithinMatiBounds(lat, lng)) editPinPicker.setPoint(lat, lng, true);
    });

    $('#btnApplyAddPaste').click(() => {
        const pt = parseCoordsInput($('#addGmapsPaste').val());
        if (!pt || !isWithinMatiBounds(pt.lat, pt.lng)) {
            MP.toast('Invalid coordinates or outside Mati City bounds.', false);
            return;
        }
        $('#newCourtLat').val(pt.lat.toFixed(6));
        $('#newCourtLng').val(pt.lng.toFixed(6));
        addPinPicker.setPoint(pt.lat, pt.lng, true);
        MP.toast('Pin moved to pasted coordinates.');
    });

    $('#btnApplyEcPaste').click(() => {
        const pt = parseCoordsInput($('#ecGmapsPaste').val());
        if (!pt || !isWithinMatiBounds(pt.lat, pt.lng)) {
            MP.toast('Invalid coordinates or outside Mati City bounds.', false);
            return;
        }
        $('#ecLat').val(pt.lat.toFixed(6));
        $('#ecLng').val(pt.lng.toFixed(6));
        editPinPicker.setPoint(pt.lat, pt.lng, true);
        MP.toast('Pin moved to pasted coordinates.');
    });

    function initLocMap(lat, lng) {
        if (!locMap) {
            locMap = L.map('locEditMap', {
                center: [lat, lng],
                zoom: 17,
                maxBounds: MATI_BOUNDS,
                maxBoundsViscosity: 0.85
            });
            locSatLayer = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
                maxZoom: 19,
                attribution: 'Imagery &copy; Esri'
            });
            locStreetLayer = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; OpenStreetMap'
            });
            // Street view default
            locStreetLayer.addTo(locMap);

            locMarker = L.marker([lat, lng], { draggable: true }).addTo(locMap);
            locMarker.on('dragend', () => {
                const pos = locMarker.getLatLng();
                setLocPoint(pos.lat, pos.lng, false);
            });
            locMap.on('click', (e) => {
                setLocPoint(e.latlng.lat, e.latlng.lng, false);
            });
        }
        setLocPoint(lat, lng, true);
        setTimeout(() => locMap.invalidateSize(true), 80);
    }

    function setLocPoint(lat, lng, fly) {
        const fixedLat = parseFloat(lat);
        const fixedLng = parseFloat(lng);
        if (!Number.isFinite(fixedLat) || !Number.isFinite(fixedLng)) return;

        $('#locLat').val(fixedLat.toFixed(6));
        $('#locLng').val(fixedLng.toFixed(6));
        $('#locVerifyGmaps').attr('href', `https://www.google.com/maps?q=${fixedLat.toFixed(6)},${fixedLng.toFixed(6)}`);

        if (isWithinMatiBounds(fixedLat, fixedLng)) {
            $('#locStatusText').removeClass('text-danger').addClass('text-success')
                .html(`<i class="bi bi-check-circle-fill me-1"></i>Pinned at <b>${fixedLat.toFixed(6)}, ${fixedLng.toFixed(6)}</b> inside Mati City.`);
        } else {
            $('#locStatusText').removeClass('text-success').addClass('text-danger')
                .html(`<i class="bi bi-exclamation-triangle-fill me-1"></i>Coordinates (${fixedLat.toFixed(6)}, ${fixedLng.toFixed(6)}) are outside Mati City bounds.`);
        }

        if (locMarker) locMarker.setLatLng([fixedLat, fixedLng]);
        if (locMap && fly) locMap.setView([fixedLat, fixedLng], Math.max(locMap.getZoom(), 17), { animate: true });
    }

    function openLocationEditor(courtId) {
        const c = managedCourts.find(x => String(x.court_id) === String(courtId));
        if (!c) {
            MP.toast('Please select a court first.', false);
            return;
        }
        const lat = parseFloat(c.latitude);
        const lng = parseFloat(c.longitude);
        const startLat = isWithinMatiBounds(lat, lng) ? lat : MATI_CENTER[0];
        const startLng = isWithinMatiBounds(lat, lng) ? lng : MATI_CENTER[1];

        $('#locCourtId').val(c.court_id);
        $('#locModalTitle').text('Set Location: ' + c.court_name);
        $('#locAddr').val(c.barangay_address || '');
        $('#locBrgy').val(c.barangay || 'Central');
        $('#locGmapsPaste').val('');
        pendingLocCoords = { lat: startLat, lng: startLng };

        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalEditLocation')).show();
    }

    $('#modalEditLocation').on('shown.bs.modal', () => {
        const pt = pendingLocCoords || { lat: MATI_CENTER[0], lng: MATI_CENTER[1] };
        initLocMap(pt.lat, pt.lng);
    });

    $('.loc-layer-btn').click(function () {
        if (!locMap) return;
        $('.loc-layer-btn').removeClass('btn-dark').addClass('btn-light');
        $(this).removeClass('btn-light').addClass('btn-dark');
        if ($(this).data('layer') === 'satellite') {
            if (locMap.hasLayer(locStreetLayer)) locMap.removeLayer(locStreetLayer);
            if (!locMap.hasLayer(locSatLayer)) locSatLayer.addTo(locMap);
        } else {
            if (locMap.hasLayer(locSatLayer)) locMap.removeLayer(locSatLayer);
            if (!locMap.hasLayer(locStreetLayer)) locStreetLayer.addTo(locMap);
        }
    });

    $('#locLat, #locLng').on('change', () => {
        const lat = parseFloat($('#locLat').val());
        const lng = parseFloat($('#locLng').val());
        if (Number.isFinite(lat) && Number.isFinite(lng)) setLocPoint(lat, lng, true);
    });

    $('#btnApplyLocPaste').click(() => {
        const pt = parseCoordsInput($('#locGmapsPaste').val());
        if (!pt) {
            MP.toast('Could not read coordinates. Paste format like 6.955123, 126.216543 or a Google Maps URL.', false);
            return;
        }
        if (!isWithinMatiBounds(pt.lat, pt.lng)) {
            MP.toast('Those coordinates are outside Mati City bounds.', false);
            return;
        }
        setLocPoint(pt.lat, pt.lng, true);
        MP.toast('Pin moved to pasted coordinates.');
    });

    $('#btnLocUseGps').click(() => {
        if (!navigator.geolocation) {
            MP.toast('Geolocation is not supported by your browser.', false);
            return;
        }
        navigator.geolocation.getCurrentPosition(
            (pos) => {
                const lat = pos.coords.latitude;
                const lng = pos.coords.longitude;
                if (!isWithinMatiBounds(lat, lng)) {
                    MP.toast('Your current GPS location is outside Mati City bounds.', false);
                    return;
                }
                setLocPoint(lat, lng, true);
                MP.toast('Pin updated to your current GPS location.');
            },
            () => MP.toast('Unable to read GPS location. Check browser location permissions.', false),
            { enableHighAccuracy: true, timeout: 10000 }
        );
    });

    $('#btnSaveLocation').click(function () {
        const courtId = $('#locCourtId').val();
        const lat = parseFloat($('#locLat').val());
        const lng = parseFloat($('#locLng').val());

        if (!courtId) return;
        if (!isWithinMatiBounds(lat, lng)) {
            MP.toast('Please place the pin inside Mati City before saving.', false);
            return;
        }

        const btn = $(this).prop('disabled', true);
        $.ajax({
            url: 'api/courts.php?id=' + courtId,
            type: 'PUT',
            contentType: 'application/json',
            data: JSON.stringify({
                barangay: $('#locBrgy').val(),
                barangay_address: $('#locAddr').val().trim(),
                latitude: parseFloat(lat.toFixed(6)),
                longitude: parseFloat(lng.toFixed(6))
            }),
            success: (res) => {
                btn.prop('disabled', false);
                bootstrap.Modal.getOrCreateInstance(document.getElementById('modalEditLocation')).hide();
                MP.toast(res.message || 'Court map location saved to database.');
                loadCourts();
                loadLogs();
            },
            error: (xhr) => {
                btn.prop('disabled', false);
                MP.fail(xhr);
            }
        });
    });

    $(document).on('click', '.btn-edit-location', function () {
        openLocationEditor($(this).closest('.venue-card').data('id'));
    });

    $('#btnOpenMapPinEditor').click(() => {
        const selectedId = $('#ownerMapEditSelect').val() || (managedCourts[0] ? managedCourts[0].court_id : '');
        openLocationEditor(selectedId);
    });

    // builtinControls:false -> this page already has its own layer / overview buttons
    const ownerMap = new MatiLiveMap({
        containerId: 'ownerMatiMap', cardId: 'ownerMapCard', role: 'owner',
        bounds: MATI_BOUNDS, center: MATI_CENTER, builtinControls: false
    });

    $('#btnTabOwnerMap').on('shown.bs.tab', () => {
        ownerMap.init();
        ownerMap.setLayer('street');
        renderOwnerMap();
        setTimeout(() => ownerMap.map.invalidateSize(true), 120);
    });
    $('.owner-layer-btn').click(function () {
        $('.owner-layer-btn').removeClass('btn-dark').addClass('btn-light');
        $(this).removeClass('btn-light').addClass('btn-dark');
        ownerMap.setLayer($(this).data('layer'));
    });
    $('#btnOwnerResetMap').click(() => ownerMap.resetOverview());
    $('#btnOwnerGps').click(() => ownerMap.startLiveTracking(true, () => MP.toast('Live GPS active on your map!')));
    $('#ownerMapCard').on('click', '.btn-close-nav', () => ownerMap.clearRoute());
    $(document).on('click', '.btn-draw-route', function () {
        ownerMap.drawRoute(parseFloat($(this).data('lat')), parseFloat($(this).data('lng')), $(this).data('name'));
    });

    function renderOwnerMap() {
        if (!ownerMap.map) return;
        const brgy = $('#ownerMapBrgy').val();
        const filtered = managedCourts.filter(c => !brgy || c.barangay === brgy);
        ownerMap.plotCourts(filtered, true);
    }
    $('#ownerMapBrgy').on('change', renderOwnerMap);

    function filteredBookings() {
        const q = ($('#bkSearch').val() || '').toLowerCase().trim();
        const st = $('#bkFilterStatus').val(), pay = $('#bkFilterPay').val(), dt = $('#bkFilterDate').val();
        return allBookings.filter(b => {
            if (q && !(b.booking_ref + ' ' + (b.receipt_no || '') + ' ' + b.player_name + ' ' + b.court_name + ' ' + (b.payment_reference || '')).toLowerCase().includes(q)) return false;
            if (st && b.status !== st) return false;
            if (pay && (pay === 'Paid' ? b.payment_status !== 'Paid' : b.payment_status === 'Paid')) return false;
            if (dt && b.booking_date !== dt) return false;
            return true;
        });
    }

    function renderBookings() {
        const rows = filteredBookings();
        const paid = rows.filter(b => b.payment_status === 'Paid').reduce((a, b) => a + (parseFloat(b.total_amount) || 0), 0);
        $('#bkFilteredInfo').text(`${rows.length} booking(s) shown • Verified Paid Total: ${MP.peso2(paid)}`);

        $('#tblOwnerBookings tbody').html(rows.map(b => {
            const st = (b.status === 'Approved' || b.status === 'Completed') ? 'ok' : (b.status === 'Pending' ? 'wait' : 'bad');
            const pay = b.payment_status === 'Paid' ? 'ok' : (b.payment_status === 'Refunded' ? 'info' : 'mute');

            let actions = '';
            if (b.status === 'Pending') {
                actions = `<button class="btn btn-sm btn-success fw-bold btn-pill px-3 btn-bk-status" data-id="${b.booking_id}" data-status="Approved"><i class="bi bi-check-lg me-1"></i>Approve &amp; Paid</button>
                           <button class="btn btn-sm btn-outline-danger btn-pill px-2 btn-bk-status" data-id="${b.booking_id}" data-status="Rejected">Decline</button>`;
            } else if (b.status === 'Approved') {
                actions = `<button class="btn btn-sm btn-outline-primary btn-pill px-2 btn-print-rcpt" data-id="${b.booking_id}"><i class="bi bi-printer me-1"></i>Receipt</button>
                           <button class="btn btn-sm btn-outline-success btn-pill px-2 btn-bk-status" data-id="${b.booking_id}" data-status="Completed">Complete</button>`;
            } else if (b.status === 'Completed') {
                actions = `<button class="btn btn-sm btn-outline-primary btn-pill px-2 btn-print-rcpt" data-id="${b.booking_id}"><i class="bi bi-printer me-1"></i>Receipt</button>`;
            } else {
                actions = `<span class="text-muted small">${MP.esc(b.owner_remarks || b.status)}</span>`;
            }

            return `<tr class="${b.status === 'Pending' ? 'row-pending' : ''}">
                <td><span class="ref">${MP.esc(b.booking_ref)}</span>${b.receipt_no ? `<div class="mt-1"><span class="badge bg-success-subtle text-success">${MP.esc(b.receipt_no)}</span></div>` : ''}</td>
                <td><div class="d-flex align-items-center gap-2"><span class="p-av">${MP.initials(b.player_name)}</span>
                    <div><div class="fw-bold">${MP.esc(b.player_name)}</div><div class="text-muted">${MP.esc(b.player_phone || '')}</div></div></div></td>
                <td><div class="fw-semibold">${MP.esc(b.court_name)}</div><div class="text-muted">Court #${MP.esc(b.court_number)} &bull; ${MP.esc(b.booking_type)}</div></td>
                <td><div class="fw-semibold">${MP.esc(b.booking_date)}</div><div class="text-muted">${MP.esc(String(b.start_time).slice(0,5))} – ${MP.esc(String(b.end_time).slice(0,5))}</div></td>
                <td><div class="fw-semibold">${MP.esc(b.payment_method || 'Pay at Venue')}</div>${b.payment_reference ? `<div class="text-primary small">Ref: ${MP.esc(b.payment_reference)}</div>` : ''}<div class="mt-1">${MP.pill(b.payment_status, pay)}</div></td>
                <td class="fw-bold">${MP.peso2(b.total_amount)}</td>
                <td>${MP.pill(b.status, st)}</td>
                <td class="text-nowrap">${actions}</td></tr>`;
        }).join('') || MP.emptyRow(8, 'bi-calendar-x', 'No bookings found for your courts.'));
    }

    function loadBookings() {
        $.getJSON('api/bookings.php', function (res) {
            allBookings = res.data || [];
            let pending = 0, approved = 0, revenue = 0;
            allBookings.forEach(b => {
                if (b.status === 'Pending') pending++;
                if (b.status === 'Approved' || b.status === 'Completed') approved++;
                if (b.payment_status === 'Paid') revenue += parseFloat(b.total_amount) || 0;
            });
            $('#statPending').text(pending);
            $('#statApproved').text(approved);
            $('#statRevenue').text(MP.peso0(revenue));
            $('#tabPendingCount').text(pending).toggleClass('d-none', pending === 0);
            renderBookings();
        });
    }

    $('#bkSearch, #bkFilterStatus, #bkFilterPay, #bkFilterDate').on('input change', renderBookings);

    $(document).on('click', '.btn-bk-status', function () {
        const id = $(this).data('id');
        const status = $(this).data('status');
        let remarks = '';
        if (status === 'Rejected') {
            remarks = prompt('Optional reason for declining this booking:', 'Slot unavailable or payment unverified') || '';
        }
        $.ajax({
            url: 'api/bookings.php?id=' + id, type: 'PUT', contentType: 'application/json',
            data: JSON.stringify({ status, owner_remarks: remarks }),
            success: (res) => { MP.toast(res.message); loadBookings(); loadCourts(); loadLogs(); },
            error: MP.fail
        });
    });

    $(document).on('click', '.btn-print-rcpt', function () {
        const b = allBookings.find(x => String(x.booking_id) === String($(this).data('id')));
        if (b) MP.openPrintableReceipt(b);
    });

    $('#btnExportCsv').click(function () {
        const safe = v => { let s = String(v ?? ''); if (/^[=+\-@]/.test(s)) s = "'" + s; return '"' + s.replace(/"/g, '""') + '"'; };
        const head = ['Booking Ref', 'Receipt #', 'Customer', 'Phone', 'Venue', 'Court #', 'Type', 'Date', 'Start', 'End', 'Method', 'Amount', 'Payment', 'Status'];
        const lines = filteredBookings().map(b => [b.booking_ref, b.receipt_no || '', b.player_name, b.player_phone || '', b.court_name, b.court_number, b.booking_type, b.booking_date, String(b.start_time).slice(0,5), String(b.end_time).slice(0,5), b.payment_method || '', b.total_amount, b.payment_status, b.status]);
        const csv = [head].concat(lines).map(r => r.map(safe).join(',')).join('\r\n');
        const a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob(['\ufeff' + csv], { type: 'text/csv' }));
        a.download = 'matipickle-owner-sales-' + new Date().toISOString().slice(0, 10) + '.csv';
        a.click();
    });

    $('#btnSubmitWalkIn').click(function () {
        const phone = $('#wiPhone').val().trim();
        if (phone && !MP.isValidPhPhone(phone)) { MP.toast('Phone must be 11 digits starting with 09 (numbers only).', false); return; }
        const btn = $(this).prop('disabled', true);
        $.ajax({
            url: 'api/bookings.php', type: 'POST', contentType: 'application/json',
            data: JSON.stringify({
                walkin: 1,
                court_id: $('#wiCourtId').val(),
                customer_name: $('#wiName').val().trim(),
                customer_phone: phone,
                booking_date: $('#wiDate').val(),
                start_time: $('#wiStart').val(),
                end_time: $('#wiEnd').val(),
                court_number: $('#wiCourtNum').val(),
                players_count: $('#wiPlayers').val(),
                payment_method: $('#wiMethod').val()
            }),
            success: (res) => {
                btn.prop('disabled', false);
                bootstrap.Modal.getOrCreateInstance(document.getElementById('modalWalkIn')).hide();
                $('#wiName, #wiPhone').val('');
                MP.toast(res.message);
                loadBookings(); loadCourts(); loadLogs();
            },
            error: (xhr) => { btn.prop('disabled', false); MP.fail(xhr); }
        });
    });

    function loadCourts(callback) {
        $.getJSON('api/courts.php', { scope: 'manage' }, function (res) {
            managedCourts = res.data || [];
            let liveCnt = 0, pendingCnt = 0, opts = '', mapOpts = '';

            const cardsHtml = managedCourts.map(c => {
                const ap = c.approval_status;
                if (ap === 'approved') { liveCnt++; opts += `<option value="${c.court_id}">${MP.esc(c.court_name)} (Brgy. ${MP.esc(c.barangay)})</option>`; }
                if (ap === 'pending') pendingCnt++;
                mapOpts += `<option value="${c.court_id}">${MP.esc(c.court_name)} (Brgy. ${MP.esc(c.barangay)})</option>`;

                const apBadge = ap === 'approved' ? MP.pill('Approved & Live', 'ok') : (ap === 'pending' ? MP.pill('Awaiting Admin Review', 'wait') : MP.pill('Declined by Admin', 'bad'));
                const ls = c.live_status || { code: c.status, label: c.status };
                const lsKind = ls.code === 'Open' ? 'ok' : (ls.code === 'Busy' ? 'wait' : 'bad');
                const photoCnt = (c.photos || []).length;
                const latText = Number.isFinite(parseFloat(c.latitude)) ? parseFloat(c.latitude).toFixed(5) : '—';
                const lngText = Number.isFinite(parseFloat(c.longitude)) ? parseFloat(c.longitude).toFixed(5) : '—';

                return `<div class="venue-card" data-id="${c.court_id}">
                    <div class="row g-3 align-items-center">
                        <div class="col-xl-4 d-flex gap-3 align-items-center">
                            <img src="${MP.esc(c.cover_photo)}" class="rounded-3" style="width:92px;height:76px;object-fit:cover;border:1px solid var(--line)" alt="">
                            <div class="min-w-0">
                                <div class="d-flex flex-wrap gap-1 mb-1"><span class="ref">${MP.esc(c.court_code)}</span>${apBadge}</div>
                                <div class="fw-bold fs-6 text-truncate">${MP.esc(c.court_name)}</div>
                                <div class="small text-muted"><i class="bi bi-geo-alt-fill text-danger me-1"></i>Brgy. ${MP.esc(c.barangay)} &bull; ${MP.esc(String(c.open_time).slice(0,5))}–${MP.esc(String(c.close_time).slice(0,5))}</div>
                                <div class="small text-muted">Closed Days: <b>${MP.esc(c.closed_days || 'None')}</b> &bull; Live: ${MP.pill(ls.short || ls.code, lsKind)}</div>
                                <div class="small text-muted coord-pill">Pin: ${latText}, ${lngText}</div>
                            </div>
                        </div>
                        <div class="col-xl-5">
                            <div class="row g-2 small">
                                <div class="col-6 col-sm-2"><label class="text-muted fw-bold d-block venue-lbl">HOURLY (₱)</label><input type="number" class="form-control form-control-sm inp-hourly" value="${MP.esc(c.hourly_rate)}"></div>
                                <div class="col-6 col-sm-2"><label class="text-muted fw-bold d-block venue-lbl">OPEN PLAY</label><input type="number" class="form-control form-control-sm inp-openfee" value="${MP.esc(c.open_play_fee)}"></div>
                                <div class="col-6 col-sm-3"><label class="text-muted fw-bold d-block venue-lbl">AVAILABLE COURTS</label><input type="number" class="form-control form-control-sm inp-avail" value="${MP.esc(c.available_courts)}" min="0"></div>
                                <div class="col-6 col-sm-2"><label class="text-muted fw-bold d-block venue-lbl">TOTAL COURTS</label><input type="number" class="form-control form-control-sm inp-total" value="${MP.esc(c.total_courts)}" min="1"></div>
                                <div class="col-12 col-sm-3"><label class="text-muted fw-bold d-block venue-lbl">STATUS</label>
                                    <select class="form-select form-select-sm inp-status">
                                        ${['Open','Busy','Full','Closed','Maintenance'].map(s => `<option ${c.status === s ? 'selected' : ''}>${s}</option>`).join('')}
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="col-xl-3 d-flex flex-wrap gap-1 justify-content-xl-end">
                            <button class="btn btn-sm btn-emerald btn-pill px-3 btn-save-court"><i class="bi bi-check2 me-1"></i>Save</button>
                            <button class="btn btn-sm btn-outline-success btn-pill btn-edit-location" title="Set Exact Map Location"><i class="bi bi-geo-alt-fill me-1"></i>Pin</button>
                            <button class="btn btn-sm btn-outline-dark btn-pill btn-manage-photos" data-id="${c.court_id}"><i class="bi bi-camera-fill text-success me-1"></i>${photoCnt}</button>
                            <button class="btn btn-sm btn-outline-primary btn-pill btn-edit-details" title="Edit Details & Pinpoint"><i class="bi bi-pencil-square"></i></button>
                            <button class="btn btn-sm btn-outline-danger btn-pill btn-del-court" title="Remove"><i class="bi bi-trash"></i></button>
                        </div>
                    </div>
                </div>`;
            }).join('');

            $('#statLiveVenues').text(liveCnt);
            $('#tabPendingCourtCount').text(pendingCnt).toggleClass('d-none', pendingCnt === 0);
            $('#pendingBanner').toggleClass('d-none', pendingCnt === 0);
            $('#ownerVenuesContainer').html(cardsHtml || '<div class="empty"><i class="bi bi-building"></i>No courts assigned yet. Click "Register Additional Court" to submit one.</div>');
            $('#opCourtId, #wiCourtId').html(opts || '<option value="">No approved courts yet</option>');
            const prevSelected = $('#ownerMapEditSelect').val();
            $('#ownerMapEditSelect').html(mapOpts || '<option value="">No courts yet</option>');
            if (prevSelected && managedCourts.some(c => String(c.court_id) === String(prevSelected))) {
                $('#ownerMapEditSelect').val(prevSelected);
            }
            renderOwnerMap();
            if (typeof callback === 'function') callback();
        });
    }

    // Auto-sync STATUS dropdown with AVAILABLE COURTS & TOTAL COURTS so "Open" saves properly
    $(document).on('change', '.inp-status', function () {
        const card     = $(this).closest('.venue-card');
        const status   = $(this).val();
        const total    = Math.max(1, parseInt(card.find('.inp-total').val(), 10) || 1);
        const $avail   = card.find('.inp-avail');
        const curAvail = parseInt($avail.val(), 10) || 0;

        if (status === 'Open') {
            if (curAvail <= 0) {
                $avail.val(total);
            }
        } else if (status === 'Busy') {
            if (curAvail <= 0) {
                $avail.val(total > 1 ? total - 1 : 1);
            } else if (curAvail >= total && total > 1) {
                $avail.val(total - 1);
            }
        } else if (status === 'Full' || status === 'Closed' || status === 'Maintenance') {
            $avail.val(0);
        }
    });

    $(document).on('input change', '.inp-avail', function () {
        const card    = $(this).closest('.venue-card');
        const total   = Math.max(1, parseInt(card.find('.inp-total').val(), 10) || 1);
        let avail     = parseInt($(this).val(), 10);
        if (isNaN(avail) || avail < 0) avail = 0;
        if (avail > total) {
            avail = total;
            $(this).val(total);
        }

        const $status = card.find('.inp-status');
        const curSt   = $status.val();
        if (avail === 0 && (curSt === 'Open' || curSt === 'Busy')) {
            $status.val('Full');
        } else if (avail > 0 && curSt === 'Full') {
            $status.val('Open');
        }
    });

    $(document).on('input change', '.inp-total', function () {
        const card   = $(this).closest('.venue-card');
        const total  = Math.max(1, parseInt($(this).val(), 10) || 1);
        const $avail = card.find('.inp-avail');
        const avail  = parseInt($avail.val(), 10) || 0;
        if (avail > total) {
            $avail.val(total);
        }
    });

    $(document).on('click', '.btn-save-court', function () {
        const btn    = $(this);
        const card   = btn.closest('.venue-card');
        const total  = Math.max(1, parseInt(card.find('.inp-total').val(), 10) || 1);
        let avail    = Math.max(0, Math.min(total, parseInt(card.find('.inp-avail').val(), 10) || 0));
        const status = card.find('.inp-status').val();

        if (status === 'Open' && avail <= 0) {
            avail = total;
            card.find('.inp-avail').val(avail);
        } else if (status === 'Full' || status === 'Closed' || status === 'Maintenance') {
            avail = 0;
            card.find('.inp-avail').val(0);
        }

        btn.prop('disabled', true);
        $.ajax({
            url: 'api/courts.php?id=' + card.data('id'), type: 'PUT', contentType: 'application/json',
            data: JSON.stringify({
                hourly_rate: card.find('.inp-hourly').val(),
                open_play_fee: card.find('.inp-openfee').val(),
                available_courts: avail,
                total_courts: total,
                status: status
            }),
            success: (res) => { btn.prop('disabled', false); MP.toast(res.message); loadCourts(); loadLogs(); },
            error: (xhr) => { btn.prop('disabled', false); MP.fail(xhr); }
        });
    });

    $(document).on('click', '.btn-edit-details', function () {
        const c = managedCourts.find(x => String(x.court_id) === String($(this).closest('.venue-card').data('id')));
        if (!c) return;
        const lat = parseFloat(c.latitude);
        const lng = parseFloat(c.longitude);
        const validLat = isWithinMatiBounds(lat, lng) ? lat : MATI_CENTER[0];
        const validLng = isWithinMatiBounds(lat, lng) ? lng : MATI_CENTER[1];

        $('#ecId').val(c.court_id);
        $('#ecTitle').text('Edit: ' + c.court_name);
        $('#ecName').val(c.court_name);
        $('#ecAddr').val(c.barangay_address);
        $('#ecBrgy').val(c.barangay || 'Central');
        $('#ecPhone').val((c.contact_phone || '').replace(/\D/g, '').slice(0, 11));
        $('#ecOpen').val(String(c.open_time).slice(0, 5));
        $('#ecClose').val(String(c.close_time).slice(0, 5));
        $('#ecLat').val(validLat.toFixed(6));
        $('#ecLng').val(validLng.toFixed(6));
        $('#ecGmapsPaste').val('');
        pendingEditCoords = { lat: validLat, lng: validLng };

        const closedArr = (c.closed_days || '').split(',').map(s => s.trim());
        $('.ec-closed-day').each((_, el) => $(el).prop('checked', closedArr.includes(el.value)));
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalEditCourt')).show();
    });

    $('#btnSaveDetails').click(function () {
        const phone = $('#ecPhone').val().trim();
        if (phone && !MP.isValidPhPhone(phone)) { MP.toast('Contact number must be 11 digits starting with 09 (numbers only).', false); return; }
        const lat = parseFloat($('#ecLat').val());
        const lng = parseFloat($('#ecLng').val());
        if (!isWithinMatiBounds(lat, lng)) { MP.toast('Map location must be valid and inside Mati City bounds.', false); return; }

        const closedDays = $('.ec-closed-day:checked').map((_, el) => el.value).get();
        $.ajax({
            url: 'api/courts.php?id=' + $('#ecId').val(), type: 'PUT', contentType: 'application/json',
            data: JSON.stringify({
                court_name: $('#ecName').val().trim(),
                barangay: $('#ecBrgy').val(),
                barangay_address: $('#ecAddr').val().trim(),
                contact_phone: phone,
                open_time: $('#ecOpen').val(),
                close_time: $('#ecClose').val(),
                closed_days: closedDays,
                latitude: parseFloat(lat.toFixed(6)),
                longitude: parseFloat(lng.toFixed(6))
            }),
            success: (res) => { bootstrap.Modal.getOrCreateInstance(document.getElementById('modalEditCourt')).hide(); MP.toast(res.message); loadCourts(); loadLogs(); },
            error: MP.fail
        });
    });

    $(document).on('click', '.btn-del-court', function () {
        if (!confirm('Remove this court listing permanently?')) return;
        $.ajax({ url: 'api/courts.php?id=' + $(this).closest('.venue-card').data('id'), type: 'DELETE', success: (res) => { MP.toast(res.message); loadCourts(); loadLogs(); }, error: MP.fail });
    });

    $('#btnCreateCourt').click(function () {
        const name = $('#newCourtName').val().trim();
        const addr = $('#newCourtAddr').val().trim();
        const phone = $('#newCourtPhone').val().trim();
        const lat = parseFloat($('#newCourtLat').val());
        const lng = parseFloat($('#newCourtLng').val());

        if (!name || !addr) { MP.toast('Please enter both Court Name and Barangay / Address in Mati City.', false); return; }
        if (!MP.isValidPhPhone(phone)) { MP.toast('Contact number must be exactly 11 digits starting with 09 (numbers only).', false); $('#newCourtPhone').focus(); return; }
        if (!isWithinMatiBounds(lat, lng)) { MP.toast('Please set a valid map pinpoint inside Mati City.', false); return; }

        const closedDays = $('.add-closed-day:checked').map((_, el) => el.value).get();
        const amenities = $('.add-amenity:checked').map((_, el) => el.value).get();
        const btn = $(this).prop('disabled', true);

        const done = (msg) => {
            btn.prop('disabled', false);
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modalAddCourt')).hide();
            $('#newCourtName, #newCourtAddr, #newCourtPhone, #newCourtPhotos, #addGmapsPaste').val('');
            $('.add-closed-day').prop('checked', false);
            MP.toast(msg);
            loadCourts(); loadLogs();
        };

        $.ajax({
            url: 'api/courts.php', type: 'POST', contentType: 'application/json',
            data: JSON.stringify({
                court_name: name,
                barangay: $('#newCourtBrgy').val(),
                barangay_address: addr,
                contact_phone: phone,
                total_courts: $('#newCourtTotal').val(),
                open_time: $('#newCourtOpen').val(),
                close_time: $('#newCourtClose').val(),
                hourly_rate: $('#newCourtRate').val(),
                open_play_fee: $('#newCourtFee').val(),
                closed_days: closedDays,
                amenities: amenities,
                latitude: parseFloat(lat.toFixed(6)),
                longitude: parseFloat(lng.toFixed(6))
            }),
            success: (res) => {
                const photoFiles = $('#newCourtPhotos')[0].files;
                if (photoFiles && photoFiles.length > 0 && res.court_id) {
                    const fd = new FormData();
                    fd.append('court_id', res.court_id);
                    for (let i = 0; i < photoFiles.length; i++) fd.append('photos[]', photoFiles[i]);
                    $.ajax({ url: 'api/court_photos.php', type: 'POST', data: fd, processData: false, contentType: false, complete: () => done(res.message) });
                } else { done(res.message); }
            },
            error: (xhr) => { btn.prop('disabled', false); MP.fail(xhr); }
        });
    });

    function renderPhotoManagerModal(courtId) {
        const c = managedCourts.find(x => String(x.court_id) === String(courtId));
        if (!c) return;
        activePhotoCourtId = c.court_id;
        $('#pmCourtId').val(c.court_id);
        $('#pmCourtTitle').text('Photos: ' + c.court_name);
        $('#pmGalleryGrid').html((c.photos || []).map(p => {
            const isCover = parseInt(p.is_cover) === 1;
            return `<div class="col-6 col-md-4"><div class="owner-photo-card h-100 d-flex flex-column">
                <div class="position-relative"><img src="${MP.esc(p.file_path)}" alt="">${isCover ? '<span class="badge bg-success position-absolute top-0 start-0 m-2">Cover</span>' : ''}</div>
                <div class="p-2 flex-fill d-flex flex-column justify-content-between">
                    <div class="small text-muted text-truncate mb-2">${MP.esc(p.caption || c.court_name)}</div>
                    <div class="d-flex gap-1">
                        ${isCover ? '<button type="button" class="btn btn-sm btn-success flex-fill" disabled>Cover Photo</button>' : `<button type="button" class="btn btn-sm btn-outline-primary flex-fill btn-set-cover" data-pid="${p.photo_id}">Set Cover</button>`}
                        <button type="button" class="btn btn-sm btn-outline-danger btn-del-photo" data-pid="${p.photo_id}"><i class="bi bi-trash"></i></button>
                    </div></div></div></div>`;
        }).join('') || '<div class="col-12 empty"><i class="bi bi-images"></i>No photos uploaded yet.</div>');
    }

    $(document).on('click', '.btn-manage-photos', function () {
        renderPhotoManagerModal($(this).data('id'));
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalCourtPhotos')).show();
    });
    $('#formUploadPhotos').on('submit', function (e) {
        e.preventDefault();
        const files = $('#pmFiles')[0].files;
        if (!files || !files.length) { MP.toast('Select at least one image.', false); return; }
        const fd = new FormData(this);
        const btn = $('#btnUploadPhotos').prop('disabled', true);
        $.ajax({
            url: 'api/court_photos.php', type: 'POST', data: fd, processData: false, contentType: false,
            success: (res) => { btn.prop('disabled', false); $('#pmFiles, #pmCaption').val(''); MP.toast(res.message); loadCourts(() => renderPhotoManagerModal(activePhotoCourtId)); loadLogs(); },
            error: (xhr) => { btn.prop('disabled', false); MP.fail(xhr); }
        });
    });
    $(document).on('click', '.btn-set-cover', function () {
        $.ajax({ url: 'api/court_photos.php?id=' + $(this).data('pid'), type: 'PUT', success: (res) => { MP.toast(res.message); loadCourts(() => renderPhotoManagerModal(activePhotoCourtId)); }, error: MP.fail });
    });
    $(document).on('click', '.btn-del-photo', function () {
        if (!confirm('Delete this court photo?')) return;
        $.ajax({ url: 'api/court_photos.php?id=' + $(this).data('pid'), type: 'DELETE', success: (res) => { MP.toast(res.message); loadCourts(() => renderPhotoManagerModal(activePhotoCourtId)); }, error: MP.fail });
    });

    function loadSessions() {
        $.getJSON('api/sessions.php', { scope: 'manage' }, function (res) {
            allSessions = res.data || [];
            $('#tblOwnerSessions tbody').html(allSessions.map(op => `<tr>
                <td class="fw-bold">${MP.esc(op.title)}</td>
                <td>${MP.esc(op.court_name)}</td>
                <td><div class="fw-semibold">${MP.esc(op.session_date)}</div><div class="text-muted">${MP.esc(String(op.start_time).slice(0,5))} – ${MP.esc(String(op.end_time).slice(0,5))}</div></td>
                <td>${MP.pill(op.skill_level, 'info')}</td>
                <td class="fw-bold">${MP.peso2(op.entrance_fee)}</td>
                <td><b>${MP.esc(op.joined_players)}</b> / ${MP.esc(op.max_players)}</td>
                <td>${MP.pill(op.status, op.status === 'Open' ? 'ok' : 'wait')}</td>
                <td class="text-nowrap">
                    <button class="btn btn-sm btn-outline-primary btn-pill btn-view-roster" data-id="${op.session_id}"><i class="bi bi-people me-1"></i>Roster (${(op.participants || []).length})</button>
                    <button class="btn btn-sm btn-outline-danger btn-pill btn-del-op" data-id="${op.session_id}"><i class="bi bi-trash"></i></button>
                </td></tr>`).join('') || MP.emptyRow(8, 'bi-people', 'No Open Play sessions posted yet.'));
        });
    }

    function openRoster(sessionId) {
        const op = allSessions.find(x => String(x.session_id) === String(sessionId));
        if (!op) return;
        $('#rosterTitle').text(op.title + ' — Joined Players');
        $('#rosterSub').text(`${op.court_name} • ${op.session_date} • ${op.joined_players}/${op.max_players} total (${op.walkin_players} walk-in + ${(op.participants||[]).length} online)`);
        $('#tblRoster tbody').html((op.participants || []).map(p => `<tr>
            <td class="fw-bold">${MP.esc(p.full_name)}</td>
            <td>${MP.esc(p.phone || '—')}</td>
            <td>${MP.pill(p.skill_level, 'info')}</td>
            <td>${MP.esc(p.payment_method)}</td>
            <td>${MP.pill(p.payment_status, p.payment_status === 'Paid' ? 'ok' : 'wait')}</td>
            <td><small class="text-muted">${MP.esc(p.joined_at)}</small></td>
            <td>${p.payment_status === 'Paid' ? '<span class="text-success small fw-bold">Verified</span>' : `<button class="btn btn-sm btn-success btn-pill btn-mark-op-paid" data-sid="${op.session_id}" data-pid="${p.participant_id}">Mark Paid</button>`}</td>
        </tr>`).join('') || MP.emptyRow(7, 'bi-people', 'No online players have joined yet.'));
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalRoster')).show();
    }

    $(document).on('click', '.btn-view-roster', function () { openRoster($(this).data('id')); });
    $(document).on('click', '.btn-mark-op-paid', function () {
        const sid = $(this).data('sid'), pid = $(this).data('pid');
        $.ajax({
            url: 'api/sessions.php?id=' + sid, type: 'PUT', contentType: 'application/json',
            data: JSON.stringify({ mark_paid_participant_id: pid }),
            success: (res) => { MP.toast(res.message); loadSessions(); setTimeout(() => openRoster(sid), 300); },
            error: MP.fail
        });
    });

    $('#btnCreateSession').click(function () {
        $.ajax({
            url: 'api/sessions.php', type: 'POST', contentType: 'application/json',
            data: JSON.stringify({
                court_id: $('#opCourtId').val(), title: $('#opTitle').val().trim(), skill_level: $('#opSkill').val(),
                session_date: $('#opDate').val(), start_time: $('#opStart').val(), end_time: $('#opEnd').val(),
                entrance_fee: $('#opFee').val(), max_players: $('#opMax').val()
            }),
            success: (res) => { bootstrap.Modal.getOrCreateInstance(document.getElementById('modalAddSession')).hide(); $('#opTitle').val(''); MP.toast(res.message); loadSessions(); loadLogs(); },
            error: MP.fail
        });
    });
    $(document).on('click', '.btn-del-op', function () {
        if (!confirm('Delete this Open Play session?')) return;
        $.ajax({ url: 'api/sessions.php?id=' + $(this).data('id'), type: 'DELETE', success: () => { MP.toast('Session removed.'); loadSessions(); }, error: MP.fail });
    });

    function loadLogs() {
        $.getJSON('api/admin_overview.php', { type: 'logs' }, function (res) {
            $('#tblOwnerLogs tbody').html((res.data || []).map(l => `<tr>
                <td class="text-muted">#${MP.esc(l.log_id)}</td>
                <td>${MP.pill(l.event_type, 'info')}</td>
                <td>${l.reference_code ? `<span class="ref">${MP.esc(l.reference_code)}</span>` : '—'}</td>
                <td>${MP.esc(l.details)}</td>
                <td class="fw-semibold">${MP.esc(l.actor_name)}</td>
                <td><small class="text-muted">${MP.esc(l.created_at)}</small></td></tr>`).join('') || MP.emptyRow(6, 'bi-journal', 'No activity logs yet.'));
        });
    }

    loadCourts();
    loadBookings();
    loadSessions();
    loadLogs();
    notifBell.load(false);

    new RealtimeSync({
        onCourts:   () => { loadCourts(); },
        onBookings: () => { loadBookings(); loadCourts(); },
        onSessions: () => { loadSessions(); },
        onLogs:     () => { loadLogs(); },
        onNotifs:   () => { notifBell.load(true); }
    }, 3000).start();
});
</script>
</body>
</html>
