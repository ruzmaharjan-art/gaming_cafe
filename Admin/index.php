<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../index.php");
    exit();
}
include '../db.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>GamingZone Admin &middot; Cafe Management</title>
<link rel="stylesheet" href="styles.css?v=20261224-3">
</head>
<body>
<div class="app">
  <!-- Sidebar -->
  <aside class="sidebar" id="sidebar">
    <div class="brand">
      <div class="brand-mark" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
          <path d="M6 11h4M8 9v4M15 10h.01M18 12h.01"/>
          <path d="M17.32 5H6.68a4 4 0 0 0-3.98 3.59c-.09.87-.22 1.92-.29 2.95-.15 2.3.04 4.56.62 5.7A3.2 3.2 0 0 0 5.86 19c1.06 0 1.97-.54 2.57-1.43L9.5 16h5l1.07 1.57A3.1 3.1 0 0 0 18.14 19a3.2 3.2 0 0 0 2.83-1.76c.58-1.14.77-3.4.62-5.7-.07-1.03-.2-2.08-.29-2.95A4 4 0 0 0 17.32 5Z"/>
        </svg>
      </div>
      <div class="brand-text">
        <h1>Gaming<span>Zone</span></h1>
        <p>Admin Console</p>
      </div>
    </div>

    <nav class="nav" id="nav" aria-label="Admin navigation">
      <div class="nav-label">Overview</div>
      <button type="button" class="nav-item active" data-view="dashboard">
        <span class="ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg></span>
        <span class="nav-text">Dashboard</span>
      </button>

      <div class="nav-label">Management</div>
      <button type="button" class="nav-item" data-view="customers">
        <span class="ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg></span>
        <span class="nav-text">Customers</span>
      </button>
      <button type="button" class="nav-item" data-view="stations">
        <span class="ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/></svg></span>
        <span class="nav-text">Gaming Stations</span>
        <span class="nav-pill" id="navStationFree" title="Stations available for the next slot">0</span>
      </button>
      <button type="button" class="nav-item" data-view="bookings">
        <span class="ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18M8 14h.01M12 14h.01M16 14h.01M8 18h.01M12 18h.01"/></svg></span>
        <span class="nav-text">Bookings</span>
        <span class="nav-pill accent" id="navPendingCount" title="Pending booking requests">0</span>
      </button>
      <button type="button" class="nav-item" data-view="sessions">
        <span class="ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m10 8 6 4-6 4V8Z"/></svg></span>
        <span class="nav-text">Sessions</span>
      </button>
      <button type="button" class="nav-item" data-view="payments">
        <span class="ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/></svg></span>
        <span class="nav-text">Payments</span>
      </button>
    </nav>

    <div class="sidebar-foot">
      <div class="sync-card">
        <span class="sync-dot"></span>
        <div>
          <strong>Live sync enabled</strong>
          <span>Refreshes every 3 seconds</span>
        </div>
      </div>
    </div>
  </aside>
  <div class="overlay-bg" id="overlayBg"></div>

  <!-- Main -->
  <div class="main">
    <header class="topbar">
      <div class="topbar-left">
        <button class="hamburger" id="hamburger" type="button" aria-label="Toggle navigation">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
        </button>
        <div class="page-heading">
          <h2 id="pageTitle">Dashboard</h2>
          <p id="pageSubtitle">Live overview of your gaming cafe</p>
        </div>
      </div>

      <div class="right">
        <label class="search-box">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
          <input class="search" type="search" placeholder="Search records..." aria-label="Search visible records">
        </label>

        <div class="sync-indicator" id="syncIndicator" title="Live data">
          <span class="sync-dot"></span>
          <span id="syncText">Live</span>
        </div>

        <div class="user-menu-wrapper">
          <button class="avatar-btn" id="userMenuToggle" type="button" aria-label="User menu" aria-expanded="false">
            <span class="avatar-circle">A</span>
            <span class="avatar-meta">
              <strong>Admin</strong>
              <small>Administrator</small>
            </span>
            <svg class="chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
          </button>

          <div class="user-dropdown" id="userDropdown">
            <div class="dropdown-header">
              <span class="avatar-circle lg">A</span>
              <div>
                <strong>Admin User</strong>
                <p>admin@gmail.com</p>
              </div>
            </div>
            <div class="dropdown-divider"></div>
            <a href="../logout.php" class="dropdown-item danger">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>
              <span>Logout</span>
            </a>
          </div>
        </div>
      </div>
    </header>

    <div class="content">

      <!-- DASHBOARD -->
      <section class="view active" id="dashboard">
        <div class="stats">
          <div class="stat">
            <div class="stat-top">
              <span class="stat-label">Active Sessions</span>
              <span class="stat-icon red"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m10 8 6 4-6 4V8Z"/></svg></span>
            </div>
            <div class="value" id="statSessions">0</div>
            <div class="stat-foot">Players currently in session</div>
          </div>
          <div class="stat">
            <div class="stat-top">
              <span class="stat-label">Total Revenue</span>
              <span class="stat-icon green"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/></svg></span>
            </div>
            <div class="value" id="statRevenue">NRS 0.00</div>
            <div class="stat-foot">From completed payments</div>
          </div>
          <div class="stat">
            <div class="stat-top">
              <span class="stat-label">Free Stations</span>
              <span class="stat-icon amber"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/></svg></span>
            </div>
            <div class="value" id="statFree">0 / 0</div>
            <div class="stat-foot" id="statFreeNote">No active holds or maintenance</div>
          </div>
          <div class="stat">
            <div class="stat-top">
              <span class="stat-label">Total Customers</span>
              <span class="stat-icon blue"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg></span>
            </div>
            <div class="value" id="statCustomers">0</div>
            <div class="stat-foot">Registered player profiles</div>
          </div>
        </div>

        <div class="dash-grid">
          <div class="dash-col">
            <div class="panel">
              <div class="panel-head">
                <div>
                  <h3>Live Station Status</h3>
                  <p class="panel-sub" id="liveSlotNote">Synced with the customer seat picker</p>
                </div>
                <span class="live-pill"><span class="sync-dot"></span> Auto-refresh</span>
              </div>
              <div class="stations-grid live-grid" id="dashStations"></div>
            </div>

            <div class="panel">
              <div class="panel-head">
                <div>
                  <h3>Recent Payments</h3>
                  <p class="panel-sub">Latest transactions in the cafe</p>
                </div>
                <button type="button" class="btn btn-ghost btn-sm" data-goto="payments">View all</button>
              </div>
              <div id="recentPays"></div>
            </div>
          </div>

          <div class="dash-col">
            <div class="panel">
              <div class="panel-head">
                <div>
                  <h3>Pending Requests</h3>
                  <p class="panel-sub">Confirm or decline new bookings</p>
                </div>
                <span class="count-badge amber" id="pendingCount">0</span>
              </div>
              <div class="request-list" id="pendingRequests"></div>
            </div>

            <div class="panel tip-panel">
              <div class="tip-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/></svg>
              </div>
              <div>
                <h4>Booking approval &amp; payment workflow</h4>
                <p>Customer bookings arrive as <strong>Pending</strong>. eSewa payments are verified automatically and marked <strong>Paid</strong>; cash bookings stay unpaid until you collect payment. Confirming turns bookings green; cancelling turns them red and releases the seat in the customer UI immediately.</p>
              </div>
            </div>
          </div>
        </div>
      </section>

      <!-- CUSTOMERS -->
      <section class="view" id="customers">
        <div class="panel">
          <div class="panel-head">
            <div>
              <h3>Customers</h3>
              <p class="panel-sub">Manage player profiles and memberships</p>
            </div>
            <button class="btn btn-primary" type="button" onclick="openModal('customer')">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
              Add Customer
            </button>
          </div>
          <div class="table-wrap">
            <table>
              <thead><tr><th>Customer</th><th>Phone</th><th>Membership</th><th>Balance</th><th class="align-right">Actions</th></tr></thead>
              <tbody id="customerTbody"></tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- STATIONS -->
      <section class="view" id="stations">
        <div class="panel">
          <div class="panel-head">
            <div>
              <h3>Gaming Stations</h3>
              <p class="panel-sub" id="stationSlotNote">Live availability synced with the customer view</p>
            </div>
            <button class="btn btn-primary" type="button" onclick="openModal('station')">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
              Add Station
            </button>
          </div>
          <div class="legend-row">
            <span><i class="legend-dot available"></i> Available</span>
            <span><i class="legend-dot booked"></i> Booked</span>
            <span><i class="legend-dot busy"></i> In Use</span>
            <span><i class="legend-dot maintenance"></i> Maintenance</span>
          </div>
          <div class="stations-grid" id="stationGrid"></div>
        </div>
      </section>

      <!-- BOOKINGS -->
      <section class="view" id="bookings">
        <div class="panel">
          <div class="panel-head">
            <div>
              <h3>Bookings</h3>
              <p class="panel-sub">New customer bookings stay pending until you confirm them</p>
            </div>
            <button class="btn btn-primary" type="button" onclick="openModal('booking')">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
              New Booking
            </button>
          </div>

          <div class="filter-bar" id="bookingFilters" role="tablist" aria-label="Filter bookings by status">
            <button type="button" class="filter-chip active" data-filter="all" role="tab">All <span class="chip-count" data-count="all">0</span></button>
            <button type="button" class="filter-chip" data-filter="Pending" role="tab">Pending <span class="chip-count amber" data-count="pending">0</span></button>
            <button type="button" class="filter-chip" data-filter="Confirmed" role="tab">Confirmed <span class="chip-count green" data-count="confirmed">0</span></button>
            <button type="button" class="filter-chip" data-filter="Cancelled" role="tab">Cancelled <span class="chip-count red" data-count="cancelled">0</span></button>
          </div>

          <div class="table-wrap">
            <table class="bookings-table">
              <thead><tr><th>Customer</th><th>Station</th><th>Date</th><th>Time</th><th>Status</th><th class="align-right">Actions</th></tr></thead>
              <tbody id="bookingTbody"></tbody>
            </table>
          </div>
          <div class="empty-state" id="bookingEmpty" hidden>
            <div class="empty-icon">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
            </div>
            <h4>No bookings here</h4>
            <p>There are no reservations matching this filter.</p>
          </div>
        </div>
      </section>

      <!-- SESSIONS -->
      <section class="view" id="sessions">
        <div class="panel">
          <div class="panel-head">
            <div>
              <h3>Active &amp; Recent Sessions</h3>
              <p class="panel-sub">Track live play sessions and history</p>
            </div>
            <button class="btn btn-primary" type="button" onclick="openModal('session')">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
              Start Session
            </button>
          </div>
          <div class="table-wrap">
            <table>
              <thead><tr><th>Customer</th><th>Station</th><th>Date</th><th>Start</th><th>Duration</th><th>Cost</th><th>Status</th><th class="align-right">Actions</th></tr></thead>
              <tbody id="sessionTbody"></tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- PAYMENTS -->
      <section class="view" id="payments">
        <div class="panel">
          <div class="panel-head">
            <div>
              <h3>Payments</h3>
              <p class="panel-sub">eSewa transactions, cash records and invoices</p>
            </div>
            <button class="btn btn-primary" type="button" onclick="openModal('payment')">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
              Record Payment
            </button>
          </div>
          <div class="table-wrap">
            <table>
              <thead><tr><th>Invoice</th><th>Customer</th><th>Amount</th><th>Method</th><th>Status</th><th class="align-right">Actions</th></tr></thead>
              <tbody id="paymentTbody"></tbody>
            </table>
          </div>
        </div>
      </section>

    </div>
  </div>
</div>

<!-- Modal -->
<div class="modal-overlay" id="modalOverlay" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
  <div class="modal">
    <div class="modal-head">
      <div>
        <h3 id="modalTitle">Add Item</h3>
        <p class="modal-sub" id="modalSubtitle">Fill in the details below</p>
      </div>
      <button class="close-x" type="button" onclick="closeModal()" aria-label="Close modal">&times;</button>
    </div>
    <div class="modal-body" id="modalBody"></div>
    <div class="modal-foot">
      <button class="btn" type="button" onclick="closeModal()">Cancel</button>
      <button class="btn btn-primary" type="button" id="modalSaveBtn" onclick="saveModal()">Save</button>
    </div>
  </div>
</div>

<div class="toast-stack" id="toastStack" aria-live="polite"></div>

<script src="script.js?v=20261224-3"></script>
</body>
</html>
