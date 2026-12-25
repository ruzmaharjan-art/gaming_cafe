const selectedSeats = new Set();
// Flat pricing for now: booking price Rs 5 + booking fee Rs 1 (per booking).
const bookingPrice = 5;
const bookingFee = 1;
const MAX_SEATS = 4;
const AVAILABILITY_REFRESH_MS = 5000;

const seats = document.getElementById("seats");
const seatLabel = document.getElementById("seatLabel");
const durationLabel = document.getElementById("durationLabel");
const cardDate = document.getElementById("cardDate");
const subtotal = document.getElementById("subtotal");
const fee = document.getElementById("fee");
const total = document.getElementById("total");
const bookBtn = document.getElementById("bookBtn");
const notice = document.getElementById("notice");
const durationSelect = document.getElementById("duration");
const startSelect = document.getElementById("start");
const dateButton = document.getElementById("dateButton");
const selectedDateText = document.getElementById("selectedDateText");
const calendarPanel = document.getElementById("calendarPanel");
const calendarMonth = document.getElementById("calendarMonth");
const calendarGrid = document.getElementById("calendarGrid");
const calendarPrev = document.getElementById("calendarPrev");
const calendarNext = document.getElementById("calendarNext");
const accountBtn = document.getElementById("accountBtn");
const accountMenu = document.getElementById("accountMenu");
const selectionHint = document.getElementById("selectionHint");
const availableCount = document.getElementById("availableCount");
const availabilityMeta = document.getElementById("availabilityMeta");
const availabilityNote = document.getElementById("availabilityNote");

// Hidden Form Inputs
const hiddenSeats = document.getElementById("hiddenSeats");
const hiddenDate = document.getElementById("hiddenDate");
const hiddenStartTime = document.getElementById("hiddenStartTime");
const hiddenDuration = document.getElementById("hiddenDuration");
const hiddenTotal = document.getElementById("hiddenTotal");
const paymentRadios = [...document.querySelectorAll('input[name="payment_method"]')];

const startTimes = [...startSelect.options].map(option => option.value || option.textContent.trim());

function selectedPaymentMethod() {
  const checked = paymentRadios.find(radio => radio.checked);
  return checked ? checked.value : "esewa";
}

function getToday() {
  const now = new Date();
  return new Date(now.getFullYear(), now.getMonth(), now.getDate());
}

function sameDay(a, b) {
  return a.getFullYear() === b.getFullYear()
    && a.getMonth() === b.getMonth()
    && a.getDate() === b.getDate();
}

function formatDate(date) {
  return date.toLocaleDateString("en-US", {
    weekday: "short",
    month: "short",
    day: "numeric"
  });
}

function formatLongDate(date) {
  return date.toLocaleDateString("en-US", {
    weekday: "long",
    year: "numeric",
    month: "long",
    day: "numeric"
  });
}

function formatISODate(date) {
  const yyyy = date.getFullYear();
  const mm = String(date.getMonth() + 1).padStart(2, '0');
  const dd = String(date.getDate()).padStart(2, '0');
  return `${yyyy}-${mm}-${dd}`;
}

function dateLabel(date) {
  return sameDay(date, today) ? `Today, ${formatDate(date)}` : formatDate(date);
}

function parseTimeToMinutes(value) {
  const match = /^(\d{1,2}):(\d{2})\s*(AM|PM)?$/i.exec(String(value).trim());
  if (!match) return null;
  let hours = Number(match[1]);
  const minutes = Number(match[2]);
  const period = match[3] ? match[3].toUpperCase() : null;
  if (period) {
    hours = hours % 12;
    if (period === 'PM') hours += 12;
  }
  return hours * 60 + minutes;
}

function formatMinutes(totalMinutes) {
  totalMinutes = ((totalMinutes % 1440) + 1440) % 1440;
  const hours24 = Math.floor(totalMinutes / 60);
  const minutes = totalMinutes % 60;
  const period = hours24 >= 12 ? 'PM' : 'AM';
  const hours12 = hours24 % 12 === 0 ? 12 : hours24 % 12;
  return `${hours12}:${String(minutes).padStart(2, '0')} ${period}`;
}

function escapeHtml(value) {
  return String(value)
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#039;');
}

let today = getToday();
let selectedDate = new Date(today.getTime());
let viewMonth = new Date(selectedDate.getFullYear(), selectedDate.getMonth(), 1);

/* ---------- Calendar ---------- */
function renderCalendar() {
  const year = viewMonth.getFullYear();
  const month = viewMonth.getMonth();
  const firstDay = new Date(year, month, 1);
  const daysInMonth = new Date(year, month + 1, 0).getDate();

  calendarMonth.textContent = firstDay.toLocaleDateString("en-US", {
    month: "long",
    year: "numeric"
  });
  calendarGrid.innerHTML = "";

  calendarPrev.disabled = year === today.getFullYear() && month === today.getMonth();

  for (let index = 0; index < firstDay.getDay(); index += 1) {
    const emptyDay = document.createElement("span");
    emptyDay.className = "calendar-empty";
    calendarGrid.appendChild(emptyDay);
  }

  for (let day = 1; day <= daysInMonth; day += 1) {
    const dayDate = new Date(year, month, day);
    const button = document.createElement("button");
    button.className = "calendar-day";
    button.type = "button";
    button.textContent = day;
    button.dataset.date = formatISODate(dayDate);

    if (sameDay(dayDate, today)) button.classList.add("today");
    if (sameDay(dayDate, selectedDate)) button.classList.add("selected");

    if (dayDate < today) {
      button.disabled = true;
      button.classList.add("past");
      button.setAttribute("aria-disabled", "true");
      button.title = "Past date";
    } else {
      button.addEventListener("click", () => selectDate(dayDate));
    }

    calendarGrid.appendChild(button);
  }
}

function selectDate(date) {
  const normalized = new Date(date.getFullYear(), date.getMonth(), date.getDate());
  if (normalized < today) return;

  selectedDate = normalized;
  viewMonth = new Date(selectedDate.getFullYear(), selectedDate.getMonth(), 1);
  renderCalendar();
  calendarPanel.classList.remove("show");
  dateButton.setAttribute("aria-expanded", "false");

  updateStartTimeOptions({ autoAdvanceDate: false });
  updateSummary();
  refreshAvailability();
}

/* ---------- Start times ---------- */
function updateStartTimeOptions({ autoAdvanceDate = false } = {}) {
  const now = new Date();
  const isToday = sameDay(selectedDate, now);
  const nowMinutes = now.getHours() * 60 + now.getMinutes() + now.getSeconds() / 60;
  const previousStart = startSelect.value;
  let selectedIsDisabled = false;
  let firstAvailable = null;
  let dateChanged = false;

  startSelect.querySelectorAll("option").forEach(option => {
    const minutes = parseTimeToMinutes(option.value);
    const passed = isToday && minutes !== null && minutes <= nowMinutes;
    option.disabled = passed;
    if (!passed && firstAvailable === null) firstAvailable = option.value;
    if (option.value === startSelect.value && passed) selectedIsDisabled = true;
  });

  if (firstAvailable === null && isToday && autoAdvanceDate) {
    const tomorrow = new Date(today.getTime());
    tomorrow.setDate(tomorrow.getDate() + 1);
    selectedDate = tomorrow;
    viewMonth = new Date(selectedDate.getFullYear(), selectedDate.getMonth(), 1);
    renderCalendar();
    startSelect.querySelectorAll("option").forEach(option => { option.disabled = false; });
    if (selectedIsDisabled) startSelect.value = startTimes[0];
    showTemporaryHint("Today's sessions have ended — showing tomorrow's availability.", 3000);
    dateChanged = true;
  } else if (firstAvailable !== null && selectedIsDisabled) {
    startSelect.value = firstAvailable;
  }

  return { dateChanged, startChanged: startSelect.value !== previousStart };
}

/* ---------- Summary ---------- */
let availabilityLoading = false;
let slotPassed = false;

function updateSummary() {
  const count = selectedSeats.size;
  const hours = Number(durationSelect.value);
  const base = count ? bookingPrice : 0;
  const bookingFeeAmount = count ? bookingFee : 0;
  const grandTotal = base + bookingFeeAmount;

  const seatsArray = [...selectedSeats];
  seatLabel.textContent = count ? seatsArray.join(", ") : "None";
  durationLabel.textContent = hours + (hours === 1 ? " Hour" : " Hours");
  subtotal.textContent = `Rs ${base.toFixed(2)}`;
  fee.textContent = `Rs ${bookingFeeAmount.toFixed(2)}`;
  total.textContent = `Rs ${grandTotal.toFixed(2)}`;
  selectedDateText.textContent = dateLabel(selectedDate);
  cardDate.textContent = `${dateLabel(selectedDate)} · ${startSelect.value}`;

  const canBook = count > 0 && !slotPassed && !availabilityLoading;
  bookBtn.disabled = !canBook;
  if (slotPassed) {
    bookBtn.textContent = "NO SLOTS AVAILABLE FOR THIS TIME";
  } else if (count) {
    bookBtn.textContent = selectedPaymentMethod() === "cash"
      ? `RESERVE & PAY AT CAFE · Rs ${grandTotal.toFixed(2)}`
      : `PAY WITH ESEWA · Rs ${grandTotal.toFixed(2)}`;
  } else {
    bookBtn.textContent = "SELECT A SEAT TO CONTINUE";
  }

  // Set values for backend submission
  hiddenSeats.value = seatsArray.join(",");
  hiddenDate.value = formatISODate(selectedDate);
  hiddenStartTime.value = startSelect.value;
  hiddenDuration.value = hours;
  hiddenTotal.value = grandTotal.toFixed(2);
}

/* ---------- Live availability ---------- */
let availabilityRequestId = 0;
let hintTimer = null;
const defaultHint = selectionHint ? selectionHint.textContent : "Select up to 4 seats";

function showTemporaryHint(message, duration = 2200) {
  if (!selectionHint) return;
  selectionHint.textContent = message;
  clearTimeout(hintTimer);
  hintTimer = setTimeout(() => { selectionHint.textContent = defaultHint; }, duration);
}

function reasonText(reason) {
  switch (reason) {
    case "past": return "This time has already passed";
    case "maintenance": return "Station is under maintenance";
    case "booked": return "Already booked for this time";
    case "busy": return "Station is in use right now";
    default: return "Unavailable";
  }
}

function currentSlotKey() {
  return `${formatISODate(selectedDate)}|${startSelect.value}|${durationSelect.value}`;
}

function renderSeats(stations) {
  if (!Array.isArray(stations) || stations.length === 0) {
    seats.innerHTML = '<p style="color:#aaa;">No stations found.</p>';
    return;
  }

  seats.innerHTML = stations.map(station => {
    const name = escapeHtml(station.name);
    if (!station.available) {
      const reason = escapeHtml(reasonText(station.reason));
      return `<button type="button" class="seat taken" data-seat="${name}" disabled title="${reason}">${name}</button>`;
    }
    const selected = selectedSeats.has(station.name) ? " selected" : "";
    return `<button type="button" class="seat${selected}" data-seat="${name}">${name}</button>`;
  }).join("");
}

function syncSelectedSeats(stations) {
  const availableNames = new Set(stations.filter(station => station.available).map(station => station.name));
  let removed = false;
  [...selectedSeats].forEach(name => {
    if (!availableNames.has(name)) {
      selectedSeats.delete(name);
      removed = true;
    }
  });
  if (removed) showTemporaryHint("A selected station is no longer available for this time.", 3000);
}

async function refreshAvailability() {
  const key = currentSlotKey();
  const requestId = ++availabilityRequestId;
  availabilityLoading = true;

  const dateIso = formatISODate(selectedDate);
  const params = new URLSearchParams({
    date: dateIso,
    start: startSelect.value,
    duration: durationSelect.value,
    _: Date.now()
  });

  try {
    const response = await fetch(`get_availability.php?${params.toString()}`, {
      cache: "no-store",
      headers: { "Accept": "application/json" }
    });
    if (!response.ok) throw new Error(`HTTP ${response.status}`);
    const result = await response.json();

    if (requestId !== availabilityRequestId || key !== currentSlotKey()) return;
    availabilityLoading = false;

    if (!result.valid) {
      slotPassed = true;
      selectedSeats.clear();
      renderSeats([]);
      availableCount.textContent = "0 Seats Available";
      availabilityNote.textContent = result.error || "Availability could not be loaded.";
      updateSummary();
      return;
    }

    slotPassed = Boolean(result.slot_passed);
    const stations = result.stations || [];
    syncSelectedSeats(stations);
    renderSeats(stations);

    const count = Number(result.available_count || 0);
    availableCount.textContent = `${count} ${count === 1 ? "Seat" : "Seats"} Available`;
    availabilityMeta.textContent = sameDay(selectedDate, today)
      ? "Live availability for today"
      : `Live availability for ${formatDate(selectedDate)}`;

    if (slotPassed) {
      availabilityNote.textContent = "This time has already passed. Choose a later time or another date.";
    } else {
      const startMinutes = parseTimeToMinutes(startSelect.value);
      const endLabel = startMinutes === null
        ? ""
        : ` – ${formatMinutes(startMinutes + Number(durationSelect.value) * 60)}`;
      availabilityNote.textContent = `Showing availability for ${formatLongDate(selectedDate)} · ${startSelect.value}${endLabel}`;
    }

    updateSummary();
  } catch (error) {
    if (requestId !== availabilityRequestId) return;
    availabilityLoading = false;
    availabilityNote.textContent = "Could not load live availability. Retrying…";
    updateSummary();
  }
}

/* ---------- Seat selection ---------- */
seats.addEventListener("click", (event) => {
  const seat = event.target.closest(".seat");
  if (!seat || seat.classList.contains("taken") || seat.disabled) return;
  const id = seat.dataset.seat;

  if (selectedSeats.has(id)) {
    selectedSeats.delete(id);
    seat.classList.remove("selected");
  } else {
    if (selectedSeats.size >= MAX_SEATS) {
      document.getElementById("selectionHint").textContent = "Maximum 4 seats reached";
      setTimeout(() => document.getElementById("selectionHint").textContent = defaultHint, 1600);
      return;
    }
    selectedSeats.add(id);
    seat.classList.add("selected");
  }
  updateSummary();
});

[startSelect, durationSelect].forEach(select => {
  select.addEventListener("change", () => {
    updateSummary();
    refreshAvailability();
  });
});

paymentRadios.forEach(radio => {
  radio.addEventListener("change", updateSummary);
});

/* ---------- Account menu & calendar toggle ---------- */
accountBtn.addEventListener("click", () => {
  const isOpen = accountMenu.classList.toggle("show");
  accountBtn.setAttribute("aria-expanded", String(isOpen));
});

dateButton.addEventListener("click", () => {
  const isOpen = calendarPanel.classList.toggle("show");
  dateButton.setAttribute("aria-expanded", String(isOpen));
});

calendarPrev.addEventListener("click", (event) => {
  event.stopPropagation();
  const previous = new Date(viewMonth.getFullYear(), viewMonth.getMonth() - 1, 1);
  const currentMonth = new Date(today.getFullYear(), today.getMonth(), 1);
  if (previous < currentMonth) return;
  viewMonth = previous;
  renderCalendar();
});

calendarNext.addEventListener("click", (event) => {
  event.stopPropagation();
  viewMonth = new Date(viewMonth.getFullYear(), viewMonth.getMonth() + 1, 1);
  renderCalendar();
});

document.addEventListener("click", (event) => {
  if (!dateButton.contains(event.target) && !calendarPanel.contains(event.target)) {
    calendarPanel.classList.remove("show");
    dateButton.setAttribute("aria-expanded", "false");
  }

  if (accountBtn.contains(event.target) || accountMenu.contains(event.target)) return;
  accountMenu.classList.remove("show");
  accountBtn.setAttribute("aria-expanded", "false");
});

/* Cloth-fall animation when clicking Date, Start time and Duration */
function spawnCloth(target) {
  target.querySelectorAll(".cloth-fall").forEach(node => node.remove());
  const cloth = document.createElement("span");
  cloth.className = "cloth-fall";
  cloth.setAttribute("aria-hidden", "true");
  target.appendChild(cloth);
  cloth.addEventListener("animationend", () => cloth.remove());
  // Short fallback cleanup if animationend never fires (e.g. reduced motion).
  setTimeout(() => cloth.remove(), 900);
}

const startField = document.getElementById("start").closest(".field");
const durationField = document.getElementById("duration").closest(".field");

[dateButton, startField, durationField].forEach((target) => {
  target.addEventListener("click", () => spawnCloth(target));
});

/* ---------- Booking notification ---------- */
const noticeClose = document.getElementById("noticeClose");

function dismissNotice() {
  if (!notice || !notice.classList.contains("show")) return;
  notice.classList.remove("show");
  if (window.history.replaceState) {
    const url = new URL(window.location.href);
    url.searchParams.delete("msg");
    window.history.replaceState({}, "", url.toString());
  }
}

if (notice && notice.classList.contains("show")) {
  if (noticeClose) noticeClose.addEventListener("click", dismissNotice);
  setTimeout(dismissNotice, 8000);
}

/* ---------- Real-time date/time updates ---------- */
let lastRenderedDayKey = formatISODate(today);

function checkRealtime() {
  const now = new Date();
  const currentToday = new Date(now.getFullYear(), now.getMonth(), now.getDate());
  const newDayKey = formatISODate(currentToday);

  if (newDayKey !== lastRenderedDayKey) {
    today = currentToday;
    lastRenderedDayKey = newDayKey;

    if (selectedDate < today) selectedDate = new Date(today.getTime());
    viewMonth = new Date(selectedDate.getFullYear(), selectedDate.getMonth(), 1);
    renderCalendar();

    updateStartTimeOptions({ autoAdvanceDate: true });
    updateSummary();
    refreshAvailability();
    return;
  }

  const result = updateStartTimeOptions({ autoAdvanceDate: false });
  if (result.dateChanged || result.startChanged) {
    updateSummary();
    refreshAvailability();
  }
}

setInterval(checkRealtime, 1000);
setInterval(refreshAvailability, AVAILABILITY_REFRESH_MS);

document.addEventListener("visibilitychange", () => {
  if (!document.hidden) {
    checkRealtime();
    refreshAvailability();
  }
});

/* ---------- Initial render ---------- */
renderCalendar();
updateStartTimeOptions({ autoAdvanceDate: true });
updateSummary();
refreshAvailability();
