/* ---------- Live Database Object ---------- */
let data = {
  stats: {},
  live: { slot: null },
  customers: [],
  stations: [],
  bookings: [],
  sessions: [],
  payments: []
};
let lastSignature = '';
let bookingFilter = 'all';
let currentView = 'dashboard';
const searchInput = document.querySelector('.search');

const viewMeta = {
  dashboard: { title: 'Dashboard', subtitle: 'Live overview of your gaming cafe' },
  customers: { title: 'Customers', subtitle: 'Manage player profiles and memberships' },
  stations: { title: 'Gaming Stations', subtitle: 'Live availability synced with the customer view' },
  bookings: { title: 'Bookings', subtitle: 'Review, confirm and manage customer reservations' },
  sessions: { title: 'Sessions', subtitle: 'Track live play sessions and history' },
  payments: { title: 'Payments', subtitle: 'eSewa transactions, invoices and cash records' }
};

const icons = {
  monitor: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/></svg>',
  console: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 11h4M8 9v4M15 10h.01M18 12h.01"/><path d="M17.32 5H6.68a4 4 0 0 0-3.98 3.59c-.09.87-.22 1.92-.29 2.95-.15 2.3.04 4.56.62 5.7A3.2 3.2 0 0 0 5.86 19c1.06 0 1.97-.54 2.57-1.43L9.5 16h5l1.07 1.57A3.1 3.1 0 0 0 18.14 19a3.2 3.2 0 0 0 2.83-1.76c.58-1.14.77-3.4.62-5.7-.07-1.03-.2-2.08-.29-2.95A4 4 0 0 0 17.32 5Z"/></svg>',
  edit: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>',
  trash: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18M8 6V4a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v2M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6M10 11v6M14 11v6"/></svg>',
  check: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5L20 7"/></svg>',
  x: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 6l12 12M18 6 6 18"/></svg>',
  undo: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M9 14 4 9l5-5"/><path d="M4 9h10a6 6 0 0 1 0 12h-3"/></svg>'
};

const DAY_NAMES = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
const MONTH_NAMES = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

/* ---------- Helpers ---------- */
function esc(value) {
  return String(value ?? '').replace(/[&<>"']/g, ch => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
  }[ch]));
}

function localISODate(date = new Date()) {
  const yyyy = date.getFullYear();
  const mm = String(date.getMonth() + 1).padStart(2, '0');
  const dd = String(date.getDate()).padStart(2, '0');
  return `${yyyy}-${mm}-${dd}`;
}

function initials(name) {
  const parts = String(name || '?').trim().split(/\s+/).filter(Boolean);
  if (!parts.length) return '?';
  const first = parts[0][0] || '';
  const last = parts.length > 1 ? parts[parts.length - 1][0] : '';
  return (first + last).toUpperCase();
}

function parseSqlDate(value) {
  const [y, m, d] = String(value || '').split('-').map(Number);
  if (!y || !m || !d) return null;
  return new Date(y, m - 1, d);
}

function formatDate(value) {
  const date = parseSqlDate(value);
  if (!date) return esc(value || '-');
  return `${DAY_NAMES[date.getDay()]}, ${MONTH_NAMES[date.getMonth()]} ${date.getDate()}, ${date.getFullYear()}`;
}

function formatTime(value) {
  const raw = String(value || '');
  if (!raw) return '';
  const normalized = toTimeInput(raw);
  if (!normalized) return esc(raw);
  const [h, m] = normalized.split(':').map(Number);
  const period = h >= 12 ? 'PM' : 'AM';
  const hour12 = h % 12 === 0 ? 12 : h % 12;
  return `${hour12}:${String(m).padStart(2, '0')} ${period}`;
}

/* ---------- Session billing (mirrors Admin/session_helpers.php) ---------- */
const SESSION_HOURLY_RATE = 10;
const SESSION_MAX_MINUTES = 24 * 60;
const SESSION_HOURS = Array.from({ length: 24 }, (_, h) => h);
const SESSION_MINUTES = Array.from({ length: 60 }, (_, m) => m);

function parseDurationMinutes(value) {
  const raw = String(value ?? '').trim().toLowerCase();
  if (!raw) return 0;
  // Compact legacy form such as "1h 42m", "2h17m", "2 Hours 30 Minutes".
  const compact = raw.match(/^(\d+(?:\.\d+)?)\s*h(?:ours?|rs?)?(?:\s*(\d+(?:\.\d+)?)\s*m(?:in(?:utes?|s)?)?)?$/);
  if (compact) return parseFloat(compact[1]) * 60 + (compact[2] ? parseFloat(compact[2]) : 0);
  let minutes = 0;
  const hours = raw.match(/(\d+(?:\.\d+)?)\s*(?:hours?|hrs?|h)\b/);
  if (hours) minutes += parseFloat(hours[1]) * 60;
  const mins = raw.match(/(\d+(?:\.\d+)?)\s*(?:minutes?|mins?|m)\b/);
  if (mins) minutes += parseFloat(mins[1]);
  return minutes;
}

function formatDurationLabel(totalMinutes) {
  const rounded = Math.max(0, Math.round(Number(totalMinutes) || 0));
  const h = Math.floor(rounded / 60);
  const m = rounded % 60;
  if (h && m) return `${h} Hour${h === 1 ? '' : 's'} ${m} Minute${m === 1 ? '' : 's'}`;
  if (h) return `${h} Hour${h === 1 ? '' : 's'}`;
  return `${m} Minute${m === 1 ? '' : 's'}`;
}

function sessionCostForMinutes(totalMinutes) {
  if (!(totalMinutes > 0)) return 0;
  return Math.round((totalMinutes / 60) * SESSION_HOURLY_RATE * 100) / 100;
}

function sessionDurationParts(value) {
  const totalMinutes = Math.round(parseDurationMinutes(value));
  if (!(totalMinutes > 0) || totalMinutes > SESSION_MAX_MINUTES) return null;
  return { hours: Math.floor(totalMinutes / 60), minutes: totalMinutes % 60 };
}

function toTimeInput(value) {
  const match = /^(\d{1,2})(?::(\d{2}))?(?::(\d{2}))?\s*(am|pm)?$/i.exec(String(value ?? '').trim());
  if (!match) return '';
  let hours = Number(match[1]);
  const mins = match[2] ? Number(match[2]) : 0;
  const period = (match[4] || '').toLowerCase();
  if (period) {
    if (hours < 1 || hours > 12) return '';
    if (period === 'pm' && hours < 12) hours += 12;
    if (period === 'am' && hours === 12) hours = 0;
  }
  if (hours > 23 || mins > 59) return '';
  return `${String(hours).padStart(2, '0')}:${String(mins).padStart(2, '0')}`;
}

function updateSessionCost() {
  const hoursEl = document.getElementById('f_duration_hours');
  const minutesEl = document.getElementById('f_duration_minutes');
  const costEl = document.getElementById('f_cost');
  if (!hoursEl || !minutesEl || !costEl) return;
  const totalMinutes = (Number(hoursEl.value) || 0) * 60 + (Number(minutesEl.value) || 0);
  costEl.value = totalMinutes > 0 ? sessionCostForMinutes(totalMinutes).toFixed(2) : '0.00';
}

function formatTimeRange(start, end) {
  const from = formatTime(start);
  const to = formatTime(end);
  return to ? `${from} &ndash; ${to}` : from;
}

function statusKey(status) {
  return String(status || '').toLowerCase().replace(/[^a-z]/g, '');
}

function badge(status, extra = '') {
  if (!status) return '';
  const s = String(status).toLowerCase();
  let tone = 'blue';
  if (['paid', 'confirmed', 'active', 'free', 'available', 'premium'].includes(s)) tone = 'green';
  else if (['pending', 'maint', 'maintenance', 'standard', 'closed'].includes(s)) tone = 'amber';
  else if (['busy', 'cancelled', 'ended', 'out', 'failed'].includes(s)) tone = 'red';
  else if (['booked', 'reserved'].includes(s)) tone = 'blue';
  return `<span class="badge ${tone} ${statusKey(status)}${extra ? ' ' + extra : ''}">${esc(status)}</span>`;
}

function stationIcon(type) {
  return /console|ps\d?|xbox|playstation|nintendo|switch/i.test(String(type || '')) ? icons.console : icons.monitor;
}

function stationState(station) {
  if (station.live_state) return station.live_state;
  if (station.status === 'maint') return 'maintenance';
  if (station.status === 'busy') return 'busy';
  return 'available';
}

function stationLabel(station) {
  if (station.live_label) return station.live_label;
  if (station.status === 'maint') return 'Maintenance';
  if (station.status === 'busy') return 'In Use';
  return 'Available';
}

function stationDetail(station) {
  if (station.live_detail) return station.live_detail;
  if (station.status === 'maint') return 'Under maintenance';
  if (station.status === 'busy') return station.user && station.user !== '-' ? station.user : 'Currently in use';
  return 'Open for booking';
}

function toast(message, type = 'success') {
  const stack = document.getElementById('toastStack');
  if (!stack) return;
  const el = document.createElement('div');
  el.className = `toast ${type}`;
  el.textContent = message;
  stack.appendChild(el);
  setTimeout(() => {
    el.classList.add('hide');
    setTimeout(() => el.remove(), 230);
  }, 2800);
}

function actions(type, id) {
  const safeId = Number(id);
  return `<div class="row-actions">
    <button type="button" class="icon-btn" title="Edit" aria-label="Edit" onclick="openModal('${type}', ${safeId})">${icons.edit}</button>
    <button type="button" class="icon-btn del" title="Delete" aria-label="Delete" onclick="del('${type}', ${safeId})">${icons.trash}</button>
  </div>`;
}

/* ---------- Fetch Data Realtime from Database ---------- */
function setSyncState(ok) {
  const indicator = document.getElementById('syncIndicator');
  const text = document.getElementById('syncText');
  if (!indicator || !text) return;
  indicator.classList.toggle('offline', !ok);
  if (!ok) {
    text.textContent = 'Reconnecting...';
    return;
  }
  const now = new Date();
  text.textContent = 'Live \u00b7 ' + now.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit', second: '2-digit' });
}

function loadDataFromDB(force = false) {
  fetch('get_data.php', { cache: 'no-store' })
    .then(response => {
      if (!response.ok) throw new Error(`HTTP ${response.status}`);
      return response.json();
    })
    .then(result => {
      setSyncState(true);
      const signature = JSON.stringify(result);
      if (!force && signature === lastSignature) return;
      lastSignature = signature;
      data = result;
      renderAll();
    })
    .catch(err => {
      setSyncState(false);
      console.log('Error loading data:', err);
    });
}

// Automatically fetch live changes from DB every 3 seconds
setInterval(loadDataFromDB, 3000);
document.addEventListener('visibilitychange', () => {
  if (!document.hidden) loadDataFromDB();
});

/* ---------- Navigation ---------- */
function setActiveView(view, updateHash = true) {
  if (!viewMeta[view]) view = 'dashboard';
  currentView = view;
  document.querySelectorAll('.nav-item').forEach(n => n.classList.toggle('active', n.dataset.view === view));
  document.querySelectorAll('.view').forEach(s => s.classList.toggle('active', s.id === view));
  document.getElementById('pageTitle').textContent = viewMeta[view].title;
  document.getElementById('pageSubtitle').textContent = viewMeta[view].subtitle;
  closeSidebar();
  if (updateHash) {
    history.replaceState(null, '', '#' + view);
  }
  window.scrollTo(0, 0);
  filterVisibleRows();
}

document.querySelectorAll('.nav-item').forEach(item => {
  item.addEventListener('click', () => setActiveView(item.dataset.view));
});
document.querySelectorAll('[data-goto]').forEach(btn => {
  btn.addEventListener('click', () => setActiveView(btn.dataset.goto));
});
window.addEventListener('hashchange', () => setActiveView(location.hash.replace('#', ''), false));

/* ---------- Sidebar mobile ---------- */
const sidebar = document.getElementById('sidebar');
const overlayBg = document.getElementById('overlayBg');
document.getElementById('hamburger').onclick = () => {
  sidebar.classList.add('open');
  overlayBg.classList.add('show');
};
function closeSidebar() {
  sidebar.classList.remove('open');
  overlayBg.classList.remove('show');
}
overlayBg.onclick = closeSidebar;

/* ---------- User Dropdown Controls ---------- */
const userMenuToggle = document.getElementById('userMenuToggle');
const userDropdown = document.getElementById('userDropdown');

if (userMenuToggle && userDropdown) {
  userMenuToggle.addEventListener('click', (e) => {
    e.stopPropagation();
    const isOpen = userDropdown.classList.toggle('show');
    userMenuToggle.setAttribute('aria-expanded', String(isOpen));
  });
  document.addEventListener('click', (e) => {
    if (!userDropdown.contains(e.target) && !userMenuToggle.contains(e.target)) {
      userDropdown.classList.remove('show');
      userMenuToggle.setAttribute('aria-expanded', 'false');
    }
  });
}

/* ---------- Booking Filters ---------- */
document.getElementById('bookingFilters')?.addEventListener('click', (event) => {
  const chip = event.target.closest('.filter-chip');
  if (!chip) return;
  bookingFilter = chip.dataset.filter || 'all';
  document.querySelectorAll('#bookingFilters .filter-chip').forEach(c => c.classList.toggle('active', c === chip));
  renderBookings();
  filterVisibleRows();
});

/* ---------- Render Tables & Screens ---------- */
function renderCustomers() {
  const tbody = document.getElementById('customerTbody');
  if (!data.customers.length) {
    tbody.innerHTML = `<tr><td colspan="5"><div class="empty-state"><h4>No customers yet</h4><p>Add your first customer to get started.</p></div></td></tr>`;
    return;
  }
  tbody.innerHTML = data.customers.map(c => `
    <tr>
      <td data-label="Customer">
        <div class="cell-user">
          <span class="avatar-sm">${esc(initials(c.name))}</span>
          <div class="cell-main">
            <strong>${esc(c.name)}</strong>
            <span class="cell-sub">${esc(c.email || '-')}</span>
          </div>
        </div>
      </td>
      <td data-label="Phone" class="mono">${esc(c.phone || '-')}</td>
      <td data-label="Membership">${badge(c.tier || 'Standard')}</td>
      <td data-label="Balance" class="amount">NRS ${Number(c.balance || 0).toFixed(2)}</td>
      <td data-label="Actions" class="align-right">${actions('customer', c.id)}</td>
    </tr>`).join('');
}

function renderStations() {
  const grid = document.getElementById('stationGrid');
  if (!data.stations.length) {
    grid.innerHTML = `<div class="empty-state" style="grid-column:1/-1"><h4>No gaming stations yet</h4><p>Add stations so customers can start booking.</p></div>`;
    return;
  }
  grid.innerHTML = data.stations.map(s => {
    const state = stationState(s);
    const manual = s.raw_status || s.status || 'free';
    return `
    <article class="station-card live-${esc(state)}">
      <div class="station-head">
        <span class="station-icon">${stationIcon(s.type)}</span>
        ${badge(stationLabel(s))}
      </div>
      <h4>${esc(s.name)}</h4>
      <p class="station-type">${esc(s.type)}</p>
      <div class="station-live"><span class="live-dot"></span><span>${esc(stationDetail(s))}</span></div>
      <div class="station-controls" title="Manual station status">
        <select id="station-status-${Number(s.id)}" aria-label="Change ${esc(s.name)} manual status">
          <option value="free" ${manual === 'free' ? 'selected' : ''}>Available</option>
          <option value="busy" ${manual === 'busy' ? 'selected' : ''}>In Use</option>
          <option value="maint" ${manual === 'maint' ? 'selected' : ''}>Maintenance</option>
        </select>
        <button class="status-save-btn" type="button" onclick="saveStationStatus(${Number(s.id)})">Save</button>
      </div>
      <div class="station-actions">
        <button type="button" class="icon-btn" title="Edit station" aria-label="Edit station" onclick="openModal('station', ${Number(s.id)})">${icons.edit}</button>
        <button type="button" class="icon-btn del" title="Delete station" aria-label="Delete station" onclick="del('station', ${Number(s.id)})">${icons.trash}</button>
      </div>
    </article>`;
  }).join('');
}

function saveStationStatus(id) {
  const select = document.getElementById(`station-status-${id}`);
  if (!select) return;
  const formData = new FormData();
  formData.append('type', 'station_status');
  formData.append('id', id);
  formData.append('status', select.value);

  fetch('save_data.php', { method: 'POST', body: formData })
    .then(response => response.text().then(text => ({ ok: response.ok, text: text.trim() })))
    .then(result => {
      if (!result.ok || result.text !== 'Success') {
        toast(result.text || 'Station status update failed.', 'error');
        return;
      }
      toast('Station status updated.');
      loadDataFromDB(true);
    })
    .catch(() => toast('Station status update failed. Check the database connection.', 'error'));
}

function renderBookings() {
  const counts = { all: data.bookings.length, pending: 0, confirmed: 0, cancelled: 0 };
  data.bookings.forEach(b => {
    const key = statusKey(b.status);
    if (Object.prototype.hasOwnProperty.call(counts, key)) counts[key] += 1;
  });
  document.querySelectorAll('#bookingFilters [data-count]').forEach(el => {
    const key = el.dataset.count;
    el.textContent = counts[key] ?? 0;
  });
  document.querySelectorAll('#bookingFilters .filter-chip').forEach(chip => {
    chip.classList.toggle('active', (chip.dataset.filter || 'all') === bookingFilter);
  });

  const filtered = data.bookings.filter(b => bookingFilter === 'all' || b.status === bookingFilter);
  const tbody = document.getElementById('bookingTbody');
  const empty = document.getElementById('bookingEmpty');
  const tableWrap = tbody.closest('.table-wrap');

  if (!filtered.length) {
    tbody.innerHTML = '';
    if (empty) empty.hidden = false;
    if (tableWrap) tableWrap.hidden = true;
    return;
  }
  if (empty) empty.hidden = true;
  if (tableWrap) tableWrap.hidden = false;

  tbody.innerHTML = filtered.map(b => {
    const status = b.status || 'Pending';
    const key = statusKey(status);
    const id = Number(b.id);
    let quick = '';
    if (key === 'pending') {
      quick = `
        <button type="button" class="btn btn-success btn-sm" onclick="setBookingStatus(${id}, 'Confirmed')" title="Confirm booking">${icons.check} Confirm</button>
        <button type="button" class="btn btn-danger-soft btn-sm" onclick="setBookingStatus(${id}, 'Cancelled')" title="Decline booking">${icons.x} Cancel</button>`;
    } else if (key === 'confirmed') {
      quick = `<button type="button" class="btn btn-danger-soft btn-sm" onclick="setBookingStatus(${id}, 'Cancelled')" title="Cancel booking">${icons.x} Cancel</button>`;
    } else {
      quick = `<button type="button" class="btn btn-ghost btn-sm" onclick="setBookingStatus(${id}, 'Pending')" title="Move back to pending">${icons.undo} Reopen</button>`;
    }
    return `
    <tr>
      <td data-label="Customer">
        <div class="cell-user">
          <span class="avatar-sm">${esc(initials(b.customer))}</span>
          <div class="cell-main">
            <strong>${esc(b.customer)}</strong>
            <span class="cell-sub">Booking #${id}</span>
          </div>
        </div>
      </td>
      <td data-label="Station"><span class="station-tag">${esc(b.station)}</span></td>
      <td data-label="Date">${formatDate(b.date)}</td>
      <td data-label="Time" class="mono">${formatTimeRange(b.start_time, b.end_time)}</td>
      <td data-label="Status">
        ${badge(status, 'status-badge')}
        ${b.payment_status ? `<span class="cell-sub payment-note">${esc(b.payment_method || 'Payment')} &middot; ${String(b.payment_gateway || '').toLowerCase() === 'esewa_qr' && String(b.payment_status).toLowerCase() === 'pending' ? 'Pending verification' : esc(b.payment_status)}${b.payment_txn ? ' &middot; ' + esc(b.payment_txn) : ''}</span>` : ''}
      </td>
      <td data-label="Actions" class="align-right">
        <div class="row-actions">
          ${quick}
          <button type="button" class="icon-btn" title="Edit booking" aria-label="Edit booking" onclick="openModal('booking', ${id})">${icons.edit}</button>
          <button type="button" class="icon-btn del" title="Delete booking" aria-label="Delete booking" onclick="del('booking', ${id})">${icons.trash}</button>
        </div>
      </td>
    </tr>`;
  }).join('');
}

function setBookingStatus(id, status) {
  const booking = (data.bookings || []).find(b => Number(b.id) === Number(id));
  const isPaidOnline = booking && booking.payment_status && String(booking.payment_status).toLowerCase() === 'paid';
  if (status === 'Cancelled') {
    const prompt = isPaidOnline
      ? 'Cancel this booking and release the station? This booking is marked PAID - remember to refund the customer (for example via the eSewa dashboard).'
      : 'Cancel this booking and release the station for customers?';
    if (!confirm(prompt)) return;
  }
  const formData = new FormData();
  formData.append('type', 'booking_status');
  formData.append('id', id);
  formData.append('status', status);

  fetch('save_data.php', { method: 'POST', body: formData })
    .then(response => response.text().then(text => ({ ok: response.ok, text: text.trim() })))
    .then(result => {
      if (!result.ok || result.text !== 'Success') {
        toast(result.text || 'Could not update booking.', 'error');
        return;
      }
      const messages = {
        Confirmed: 'Booking confirmed.',
        Cancelled: 'Booking cancelled and seat released.',
        Pending: 'Booking moved back to pending.'
      };
      let toastMessage = messages[status] || 'Booking updated.';
      if (status === 'Cancelled' && isPaidOnline) {
        toastMessage = 'Booking cancelled. Refund the customer for the paid amount.';
      }
      toast(toastMessage, 'success');
      loadDataFromDB(true);
    })
    .catch(() => toast('Could not update booking. Check your connection.', 'error'));
}

function renderSessions() {
  const tbody = document.getElementById('sessionTbody');
  if (!data.sessions.length) {
    tbody.innerHTML = `<tr><td colspan="8"><div class="empty-state"><h4>No sessions recorded</h4><p>Start a session to see it listed here.</p></div></td></tr>`;
    return;
  }
  tbody.innerHTML = data.sessions.map(s => `
    <tr>
      <td data-label="Customer">
        <div class="cell-user">
          <span class="avatar-sm blue">${esc(initials(s.customer))}</span>
          <div class="cell-main"><strong>${esc(s.customer)}</strong></div>
        </div>
      </td>
      <td data-label="Station"><span class="station-tag">${esc(s.station)}</span></td>
      <td data-label="Date">${formatDate(s.date)}</td>
      <td data-label="Start" class="mono">${formatTime(s.start) || '-'}</td>
      <td data-label="Duration">${esc(s.duration || '-')}</td>
      <td data-label="Cost" class="amount">NRS ${Number(s.cost || 0).toFixed(2)}</td>
      <td data-label="Status">${badge(s.status)}</td>
      <td data-label="Actions" class="align-right">${actions('session', s.id)}</td>
    </tr>`).join('');
}

function renderPayments() {
  const tbody = document.getElementById('paymentTbody');
  if (!data.payments.length) {
    tbody.innerHTML = `<tr><td colspan="6"><div class="empty-state"><h4>No payments yet</h4><p>Recorded payments will appear here.</p></div></td></tr>`;
    return;
  }
  tbody.innerHTML = data.payments.map(p => {
    const isQr = String(p.gateway || '').toLowerCase() === 'esewa_qr';
    const isPending = String(p.status || '').toLowerCase() === 'pending';
    const hasTxn = !!p.transaction_id;
    let sub = '';
    if (hasTxn) {
      sub = `<span class="cell-sub">Txn: ${esc(p.transaction_id)}${isQr && isPending ? ' &middot; Awaiting verification' : ''}</span>`;
    } else if (isQr && isPending) {
      sub = '<span class="cell-sub">Awaiting customer QR payment</span>';
    } else if (String(p.method || '').toLowerCase() === 'esewa' && isPending) {
      sub = '<span class="cell-sub">Awaiting eSewa</span>';
    }

    let verifyBtn = '';
    let rejectBtn = '';
    if (isQr && isPending && hasTxn) {
      verifyBtn = `<button type="button" class="mini-btn verify" onclick="setPaymentStatus(${p.id}, 'Paid')" title="Confirm you can see this payment in the eSewa app">Verify &amp; Mark Paid</button>`;
      rejectBtn = `<button type="button" class="mini-btn reject" onclick="setPaymentStatus(${p.id}, 'Failed')" title="Reject this QR payment and release the seats">Reject</button>`;
    } else if (isQr && isPending && !hasTxn) {
      verifyBtn = '<span class="cell-sub muted-note">Waiting for code</span>';
      rejectBtn = `<button type="button" class="mini-btn reject" onclick="setPaymentStatus(${p.id}, 'Failed')" title="Cancel this QR payment and release the seats">Cancel</button>`;
    }

    return `
    <tr>
      <td data-label="Invoice">
        <span class="mono">${esc(p.inv)}</span>
        ${sub}
      </td>
      <td data-label="Customer">
        <div class="cell-user">
          <span class="avatar-sm green">${esc(initials(p.customer))}</span>
          <div class="cell-main"><strong>${esc(p.customer)}</strong></div>
        </div>
      </td>
      <td data-label="Amount" class="amount">NRS ${Number(p.amount || 0).toFixed(2)}</td>
      <td data-label="Method">${esc(p.method)}${isQr ? '<span class="cell-sub">Cafe QR</span>' : ''}</td>
      <td data-label="Status">${badge(p.status)}</td>
      <td data-label="Actions" class="align-right">
        <div class="row-actions">
          ${verifyBtn}
          ${rejectBtn}
          ${actions('payment', p.id)}
        </div>
      </td>
    </tr>`;
  }).join('');
}

function setPaymentStatus(id, status) {
  if (status === 'Paid') {
    const p = (data.payments || []).find(x => Number(x.id) === Number(id));
    const isQr = p && String(p.gateway || '').toLowerCase() === 'esewa_qr';
    const prompt = isQr
      ? 'Mark this QR payment as PAID? Only do this after you can see the money in your eSewa app.'
      : 'Mark this payment as paid?';
    if (!confirm(prompt)) return;
  } else if (status === 'Failed') {
    const p = (data.payments || []).find(x => Number(x.id) === Number(id));
    const isQr = p && String(p.gateway || '').toLowerCase() === 'esewa_qr';
    if (isQr && !confirm('Reject this QR payment? The linked bookings will be cancelled and the seats released.')) return;
  }
  const formData = new FormData();
  formData.append('type', 'payment_status');
  formData.append('id', id);
  formData.append('status', status);

  fetch('save_data.php', { method: 'POST', body: formData })
    .then(response => response.text().then(text => ({ ok: response.ok, text: text.trim() })))
    .then(result => {
      if (!result.ok || result.text !== 'Success') {
        toast(result.text || 'Could not update payment.', 'error');
        return;
      }
      toast(status === 'Paid' ? 'Payment verified and marked as paid.' : 'Payment updated.', 'success');
      loadDataFromDB(true);
    })
    .catch(() => toast('Could not update payment. Check your connection.', 'error'));
}

function renderDashboard() {
  if (data.stats) {
    document.getElementById('statSessions').textContent = data.stats.active_sessions || 0;
    document.getElementById('statRevenue').textContent = 'NRS ' + (data.stats.total_revenue || '0.00');
    document.getElementById('statFree').textContent = data.stats.free_stations || '0 / 0';
    document.getElementById('statCustomers').textContent = data.stats.total_customers || 0;
  }

  const liveNote = document.getElementById('liveSlotNote');
  if (liveNote) liveNote.textContent = 'Live holds \u00b7 matches customer seat availability';
  const stationNote = document.getElementById('stationSlotNote');
  if (stationNote) stationNote.textContent = 'Maintenance, in-use and actively booked stations are blocked in the customer UI';
  const freeNote = document.getElementById('statFreeNote');
  if (freeNote) freeNote.textContent = 'No active holds or maintenance';

  // Recent payments
  const recent = data.payments.slice(0, 4);
  document.getElementById('recentPays').innerHTML = recent.length ? recent.map(p => `
    <div class="list-item">
      <div class="li-icon">${esc(initials(p.customer))}</div>
      <div class="li-meta">
        <h5>${esc(p.customer)}</h5>
        <p>${esc(p.inv)} &middot; ${esc(p.method)}${p.transaction_id ? ' &middot; ' + esc(p.transaction_id) : ''}</p>
      </div>
      <div class="li-right">
        <span class="li-amt">NRS ${Number(p.amount || 0).toFixed(2)}</span>
        ${badge(p.status)}
      </div>
    </div>`).join('') : '<div class="request-empty"><strong>No payments yet</strong>Transactions will show up here.</div>';

  // Pending booking requests
  const pending = data.bookings
    .filter(b => statusKey(b.status) === 'pending')
    .sort((a, b) => `${a.date} ${a.start_time}`.localeCompare(`${b.date} ${b.start_time}`));
  const pendingContainer = document.getElementById('pendingRequests');
  const pendingCount = document.getElementById('pendingCount');
  if (pendingCount) pendingCount.textContent = pending.length;
  if (pendingContainer) {
    pendingContainer.innerHTML = pending.length ? pending.slice(0, 4).map(b => {
      const id = Number(b.id);
      return `
      <div class="request-item">
        <span class="avatar-sm">${esc(initials(b.customer))}</span>
        <div class="request-info">
          <strong>${esc(b.customer)}</strong>
          <span>${esc(b.station)} &middot; ${formatDate(b.date)} &middot; ${formatTimeRange(b.start_time, b.end_time)}${b.payment_status ? ` &middot; ${esc(b.payment_method || 'Payment')} ${esc(b.payment_status)}` : ''}</span>
        </div>
        <div class="request-actions">
          <button type="button" class="btn btn-success" onclick="setBookingStatus(${id}, 'Confirmed')" title="Confirm booking">Confirm</button>
          <button type="button" class="btn btn-danger-soft" onclick="setBookingStatus(${id}, 'Cancelled')" title="Decline booking">Cancel</button>
        </div>
      </div>`;
    }).join('') : '<div class="request-empty"><strong>All caught up</strong>No pending booking requests right now.</div>';
  }

  // Live stations grid on dashboard (same live state as customer UI)
  const dashStations = document.getElementById('dashStations');
  if (dashStations) {
    dashStations.innerHTML = data.stations.length ? data.stations.map(s => {
      const state = stationState(s);
      return `
      <div class="station-card compact live-${esc(state)}">
        <div class="station-head">
          <span class="station-icon">${stationIcon(s.type)}</span>
          ${badge(stationLabel(s))}
        </div>
        <h4>${esc(s.name)}</h4>
        <p class="station-type">${esc(s.type)}</p>
        <div class="station-live"><span class="live-dot"></span><span>${esc(stationDetail(s))}</span></div>
      </div>`;
    }).join('') : '<div class="request-empty" style="grid-column:1/-1"><strong>No stations found</strong>Add gaming stations to see live status.</div>';
  }

  // Nav badges
  const navFree = document.getElementById('navStationFree');
  if (navFree) {
    navFree.textContent = `${data.live?.available_count ?? 0}`;
    navFree.title = `${data.live?.available_count ?? 0} of ${data.live?.total ?? data.stations.length} stations have no active holds`;
  }
  const navPending = document.getElementById('navPendingCount');
  if (navPending) navPending.textContent = pending.length;
}

function renderAll() {
  renderCustomers();
  renderStations();
  renderBookings();
  renderSessions();
  renderPayments();
  renderDashboard();
  filterVisibleRows();
}

function filterVisibleRows() {
  const query = (searchInput?.value || '').toLowerCase().trim();
  const activeView = document.querySelector('.view.active');
  if (!activeView) return;
  activeView.querySelectorAll('tbody tr, .station-card, .request-item, .list-item').forEach(item => {
    item.style.display = !query || item.textContent.toLowerCase().includes(query) ? '' : 'none';
  });
}

searchInput?.addEventListener('input', filterVisibleRows);

/* ---------- Delete Item ---------- */
function del(type, id) {
  if (!confirm('Delete this record permanently?')) return;
  const formData = new FormData();
  formData.append('type', type);
  formData.append('id', id);

  fetch('delete_data.php', { method: 'POST', body: formData })
    .then(response => response.text().then(text => ({ ok: response.ok, text: text.trim() })))
    .then(result => {
      if (!result.ok) {
        toast('Delete failed.', 'error');
        return;
      }
      toast('Record deleted.');
      loadDataFromDB(true);
    })
    .catch(() => toast('Delete failed. Check your connection.', 'error'));
}

/* ---------- Modal / CRUD forms ---------- */
let modalState = { type: null, id: null };
const modalTitles = { customer: 'Customer', station: 'Station', booking: 'Booking', session: 'Session', payment: 'Payment' };
const modalSubtitles = {
  customer: 'Player profile and membership details',
  station: 'Gaming station details and manual status',
  booking: 'Reservation details and approval status',
  session: 'Play session details',
  payment: 'Invoice, method and transaction reference'
};

const forms = {
  customer: d => `
    <div class="field"><label for="f_name">Name</label><input id="f_name" value="${esc(d?.name || '')}" placeholder="Customer name"></div>
    <div class="field"><label for="f_email">Email</label><input id="f_email" type="email" value="${esc(d?.email || '')}" placeholder="name@example.com"></div>
    <div class="field-row">
      <div class="field">
        <label for="f_phone">Phone</label>
        <input id="f_phone" type="tel" inputmode="numeric" maxlength="10" minlength="10" pattern="[0-9]{10}" title="Enter exactly 10 digits" placeholder="10-digit phone number" value="${esc(d?.phone || '')}" oninput="this.value=this.value.replace(/[^0-9]/g,'').slice(0,10)">
        <small class="field-hint">Exactly 10 digits</small>
      </div>
      <div class="field">
        <label for="f_tier">Membership</label>
        <select id="f_tier">
          <option ${d?.tier === 'Standard' || !d?.tier ? 'selected' : ''}>Standard</option>
          <option ${d?.tier === 'Premium' ? 'selected' : ''}>Premium</option>
        </select>
      </div>
    </div>
    <div class="field"><label for="f_balance">Balance (NRS)</label><input id="f_balance" type="number" step="0.01" min="0" value="${esc(d?.balance ?? 0)}"></div>`,

  station: d => `
    <div class="field"><label for="f_name">Station Name</label><input id="f_name" value="${esc(d?.name || '')}" placeholder="e.g. Station 07"></div>
    <div class="field"><label for="f_type">Type</label><input id="f_type" value="${esc(d?.type || 'PC - RTX 4070')}" placeholder="e.g. PC - RTX 4070"></div>
    <div class="field">
      <label for="f_status">Manual Status</label>
      <select id="f_status">
        <option value="free" ${d?.status === 'free' || !d?.status ? 'selected' : ''}>Available</option>
        <option value="busy" ${d?.status === 'busy' ? 'selected' : ''}>In Use</option>
        <option value="maint" ${d?.status === 'maint' ? 'selected' : ''}>Maintenance</option>
      </select>
      <small class="field-hint">Live availability also considers active bookings for the current slot.</small>
    </div>
    <div class="field"><label for="f_user">Current User</label><input id="f_user" value="${esc(d?.user || '-')}" placeholder="Player name or -"></div>`,

  booking: d => {
    const stations = data.stations || [];
    const currentStation = d?.station || '';
    const stationNames = stations.map(s => s.name);
    if (currentStation && !stationNames.includes(currentStation)) stationNames.push(currentStation);
    const stationOptions = stationNames.map(name => {
      const match = stations.find(s => s.name === name);
      const label = match ? `${esc(name)} &mdash; ${esc(match.type)}` : esc(name);
      return `<option value="${esc(name)}" ${currentStation === name ? 'selected' : ''}>${label}</option>`;
    }).join('');
    const customerOptions = (data.customers || []).map(c => `<option value="${esc(c.name)}"></option>`).join('');
    const status = d?.status || 'Pending';
    return `
    <div class="field-row">
      <div class="field">
        <label for="f_customer">Customer</label>
        <input id="f_customer" list="bookingCustomerOptions" value="${esc(d?.customer || '')}" placeholder="Customer name" autocomplete="off">
        <datalist id="bookingCustomerOptions">${customerOptions}</datalist>
      </div>
      <div class="field">
        <label for="f_station">Station</label>
        <select id="f_station">${stationOptions || '<option value="">No stations available</option>'}</select>
      </div>
    </div>
    <div class="field-row cols-3">
      <div class="field"><label for="f_date">Date</label><input id="f_date" type="date" value="${esc(d?.date || localISODate())}"></div>
      <div class="field"><label for="f_start_time">Start</label><input id="f_start_time" type="time" value="${esc(String(d?.start_time || '17:00').slice(0, 5))}"></div>
      <div class="field"><label for="f_end_time">End</label><input id="f_end_time" type="time" value="${esc(String(d?.end_time || '19:00').slice(0, 5))}"></div>
    </div>
    <div class="field">
      <label for="f_status">Booking Status</label>
      <select id="f_status">
        <option ${status === 'Pending' ? 'selected' : ''}>Pending</option>
        <option ${status === 'Confirmed' ? 'selected' : ''}>Confirmed</option>
        <option ${status === 'Cancelled' ? 'selected' : ''}>Cancelled</option>
      </select>
      <small class="field-hint">Pending and Confirmed bookings hold the station for that time slot.</small>
    </div>`;
  },

  session: d => {
    const stations = data.stations || [];
    const currentStation = d?.station || '';
    const stationNames = stations.map(s => s.name);
    if (currentStation && !stationNames.includes(currentStation)) stationNames.push(currentStation);
    const defaultStation = currentStation
      || (stations.find(s => s.status !== 'maint' && s.status !== 'busy')?.name)
      || stations.find(s => s.status !== 'maint')?.name
      || stationNames[0] || '';
    const stationOptions = stationNames.length
      ? stationNames.map(name => {
          const match = stations.find(s => s.name === name);
          const label = match ? `${esc(name)} &mdash; ${esc(match.type)}` : esc(name);
          return `<option value="${esc(name)}" ${name === defaultStation ? 'selected' : ''}>${label}</option>`;
        }).join('')
      : '<option value="">No stations available</option>';
    const customerOptions = (data.customers || []).map(c => `<option value="${esc(c.name)}"></option>`).join('');
    const parsedDuration = sessionDurationParts(d?.duration || '2 Hours');
    const selectedHours = parsedDuration ? parsedDuration.hours : 2;
    const selectedMinutes = parsedDuration ? parsedDuration.minutes : 0;
    const legacyDurationIgnored = Boolean(d?.duration) && !parsedDuration;
    const hourOptions = SESSION_HOURS.map(h => `<option value="${h}" ${h === selectedHours ? 'selected' : ''}>${h} Hour${h === 1 ? '' : 's'}</option>`).join('');
    const minuteOptions = SESSION_MINUTES.map(m => `<option value="${m}" ${m === selectedMinutes ? 'selected' : ''}>${String(m).padStart(2, '0')} Minutes</option>`).join('');
    const initialMinutes = selectedHours * 60 + selectedMinutes;
    const initialCost = (initialMinutes > 0 ? sessionCostForMinutes(initialMinutes) : 0).toFixed(2);
    const startValue = toTimeInput(d?.start || '13:00') || '13:00';
    const durationHint = `Calculated automatically: Rs ${SESSION_HOURLY_RATE} per hour &times; duration`
      + (legacyDurationIgnored ? ` &middot; Previous value "${esc(d.duration)}" could not be read, please choose it again.` : '');
    return `
    <div class="field-row">
      <div class="field">
        <label for="f_customer">Customer</label>
        <input id="f_customer" list="sessionCustomerOptions" value="${esc(d?.customer || '')}" placeholder="Customer name" autocomplete="off">
        <datalist id="sessionCustomerOptions">${customerOptions}</datalist>
      </div>
      <div class="field">
        <label for="f_date">Date</label>
        <input id="f_date" type="date" value="${esc(d?.date || localISODate())}">
      </div>
    </div>
    <div class="field-row">
      <div class="field">
        <label for="f_station">Station</label>
        <select id="f_station">${stationOptions}</select>
      </div>
      <div class="field">
        <label for="f_start">Start Time</label>
        <input id="f_start" type="time" value="${esc(startValue)}">
      </div>
    </div>
    <div class="field">
      <label for="f_duration_hours">Duration</label>
      <div class="duration-picker">
        <select id="f_duration_hours" aria-label="Duration hours" onchange="updateSessionCost()">${hourOptions}</select>
        <select id="f_duration_minutes" aria-label="Duration minutes" onchange="updateSessionCost()">${minuteOptions}</select>
      </div>
      <small class="field-hint">${durationHint}</small>
    </div>
    <div class="field-row">
      <div class="field">
        <label for="f_cost">Cost (NRS)</label>
        <input id="f_cost" type="number" step="0.01" value="${esc(initialCost)}" readonly aria-readonly="true" tabindex="-1">
        <small class="field-hint">Updates automatically from the duration above</small>
      </div>
      <div class="field">
        <label for="f_status">Status</label>
        <select id="f_status">
          <option ${d?.status === 'Active' || !d?.status ? 'selected' : ''}>Active</option>
          <option ${d?.status === 'Ended' ? 'selected' : ''}>Ended</option>
        </select>
      </div>
    </div>`;
  },

  payment: d => `
    <div class="field"><label for="f_inv">Invoice #</label><input id="f_inv" value="${esc(d?.inv || '#INV-' + Math.floor(1000 + Math.random() * 9000))}"></div>
    <div class="field"><label for="f_customer">Customer</label><input id="f_customer" value="${esc(d?.customer || '')}"></div>
    <div class="field-row">
      <div class="field"><label for="f_amount">Amount (NRS)</label><input id="f_amount" type="number" step="0.01" min="0" value="${esc(d?.amount ?? 0)}"></div>
      <div class="field">
        <label for="f_method">Method</label>
        <select id="f_method">
          <option ${d?.method === 'eSewa' ? 'selected' : ''}>eSewa</option>
          <option ${d?.method === 'eSewa QR' ? 'selected' : ''}>eSewa QR</option>
          <option ${d?.method === 'Card' || !d?.method ? 'selected' : ''}>Card</option>
          <option ${d?.method === 'Cash' ? 'selected' : ''}>Cash</option>
          <option ${d?.method === 'Wallet' ? 'selected' : ''}>Wallet</option>
        </select>
      </div>
    </div>
    <div class="field-row">
      <div class="field">
        <label for="f_status">Status</label>
        <select id="f_status">
          <option ${d?.status === 'Paid' || !d?.status ? 'selected' : ''}>Paid</option>
          <option ${d?.status === 'Pending' ? 'selected' : ''}>Pending</option>
          <option ${d?.status === 'Failed' ? 'selected' : ''}>Failed</option>
        </select>
      </div>
      <div class="field">
        <label for="f_transaction_id">Transaction ID</label>
        <input id="f_transaction_id" value="${esc(d?.transaction_id || '')}" placeholder="eSewa ref (optional)">
      </div>
    </div>`
};

function openModal(type, id = null) {
  modalState = { type, id };
  const map = { customer: 'customers', station: 'stations', booking: 'bookings', session: 'sessions', payment: 'payments' };
  const record = id !== null ? data[map[type]].find(item => item.id == id) : null;

  document.getElementById('modalTitle').textContent = (id !== null ? 'Edit ' : 'Add ') + modalTitles[type];
  document.getElementById('modalSubtitle').textContent = modalSubtitles[type];
  document.getElementById('modalBody').innerHTML = forms[type](record);
  document.getElementById('modalOverlay').classList.add('show');
  document.body.style.overflow = 'hidden';
}

function closeModal() {
  document.getElementById('modalOverlay').classList.remove('show');
  document.body.style.overflow = '';
  modalState = { type: null, id: null };
}

function v(id) {
  return document.getElementById(id) ? document.getElementById(id).value : '';
}

function saveModal() {
  const { type, id } = modalState;
  if (!type) return;
  const formData = new FormData();
  formData.append('type', type);
  if (id !== null) formData.append('id', id);

  if (type === 'customer') {
    const phone = v('f_phone').trim();
    if (!v('f_name').trim() || !v('f_email').trim()) {
      toast('Name and email are required.', 'error');
      return;
    }
    if (!/^\d{10}$/.test(phone)) {
      toast('Phone number must be exactly 10 digits.', 'error');
      const phoneInput = document.getElementById('f_phone');
      if (phoneInput) phoneInput.focus();
      return;
    }
    formData.append('name', v('f_name').trim());
    formData.append('email', v('f_email').trim());
    formData.append('phone', phone);
    formData.append('tier', v('f_tier'));
    formData.append('balance', v('f_balance'));
  } else if (type === 'station') {
    if (!v('f_name').trim() || !v('f_type').trim()) {
      toast('Station name and type are required.', 'error');
      return;
    }
    formData.append('name', v('f_name').trim());
    formData.append('type_name', v('f_type').trim());
    formData.append('status', v('f_status'));
    formData.append('user', v('f_user'));
  } else if (type === 'booking') {
    const customer = v('f_customer').trim();
    const station = v('f_station');
    const date = v('f_date');
    const start = v('f_start_time');
    const end = v('f_end_time');
    if (!customer || !station || !date || !start || !end) {
      toast('Please fill in every booking field.', 'error');
      return;
    }
    if (end <= start) {
      toast('End time must be after the start time.', 'error');
      return;
    }
    formData.append('customer', customer);
    formData.append('station', station);
    formData.append('date', date);
    formData.append('start_time', start);
    formData.append('end_time', end);
    formData.append('status', v('f_status'));
  } else if (type === 'session') {
    const customer = v('f_customer').trim();
    const station = v('f_station');
    const date = v('f_date');
    const start = v('f_start');
    const hours = Number(v('f_duration_hours'));
    const minutes = Number(v('f_duration_minutes'));
    if (!customer || !station || !date || !start) {
      toast('Please fill in customer, date, station and start time.', 'error');
      return;
    }
    if (!Number.isInteger(hours) || !Number.isInteger(minutes)
      || hours < 0 || hours > 23 || minutes < 0 || minutes > 59) {
      toast('Choose a valid duration.', 'error');
      return;
    }
    const totalMinutes = hours * 60 + minutes;
    if (totalMinutes <= 0) {
      toast('Duration must be greater than 0 minutes.', 'error');
      return;
    }
    if (totalMinutes > SESSION_MAX_MINUTES) {
      toast('Duration cannot be more than 24 hours.', 'error');
      return;
    }
    formData.append('customer', customer);
    formData.append('station', station);
    formData.append('date', date);
    formData.append('start', start);
    formData.append('duration', formatDurationLabel(totalMinutes));
    formData.append('status', v('f_status'));
  } else if (type === 'payment') {
    if (!v('f_inv').trim() || !v('f_customer').trim()) {
      toast('Invoice number and customer are required.', 'error');
      return;
    }
    formData.append('inv', v('f_inv').trim());
    formData.append('customer', v('f_customer').trim());
    formData.append('amount', v('f_amount'));
    formData.append('method', v('f_method'));
    formData.append('status', v('f_status'));
    formData.append('transaction_id', v('f_transaction_id').trim());
  }

  const saveBtn = document.getElementById('modalSaveBtn');
  if (saveBtn) saveBtn.disabled = true;

  fetch('save_data.php', {
    method: 'POST',
    body: formData
  })
    .then(response => response.text().then(text => ({ ok: response.ok, text: text.trim() })))
    .then(result => {
      if (!result.ok || result.text !== 'Success') {
        toast(result.text || 'Save failed.', 'error');
        return;
      }
      toast(`${modalTitles[type]} saved.`);
      closeModal();
      loadDataFromDB(true);
    })
    .catch(() => toast('Save failed. Check the database connection.', 'error'))
    .finally(() => {
      if (saveBtn) saveBtn.disabled = false;
    });
}

document.getElementById('modalOverlay').addEventListener('click', e => {
  if (e.target.id === 'modalOverlay') closeModal();
});

document.addEventListener('keydown', e => {
  if (e.key === 'Escape') {
    closeModal();
    userDropdown?.classList.remove('show');
    userMenuToggle?.setAttribute('aria-expanded', 'false');
    closeSidebar();
  }
});

/* ---------- Initial render ---------- */
const initialView = location.hash.replace('#', '');
if (viewMeta[initialView]) {
  setActiveView(initialView, false);
}
loadDataFromDB(true);
