<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'customer') {
    header("Location: ../index.php");
    exit();
}
include '../db.php';
require_once __DIR__ . '/account_helpers.php';

$logged_user = $_SESSION['user'];

// 1. Fetch customer details
$customer_data = findCustomer($conn, $logged_user);
if ($customer_data) {
    $customer_name = $customer_data['name'];
    $customer_tier = $customer_data['tier'];
} else {
    $customer_data = ['name' => $logged_user, 'tier' => 'Standard', 'profile_image' => null];
    $customer_name = $logged_user;
    $customer_tier = 'Standard';
}
$customer_avatar = customerAvatarUrl($customer_data);

// 2. Work out the real-time default slot and date-aware availability
require __DIR__ . '/availability.php';
$default_slot = getDefaultBookingSlot();
$default_date = $default_slot['date'];
$default_start = $default_slot['start'];
$initial_availability = getStationAvailability($conn, $default_date, $default_start, 2);
$available_count = $initial_availability['available_count'];
$initial_stations = $initial_availability['stations'];
$date_label = ($default_date === date('Y-m-d'))
    ? 'Today, ' . date('D, M j', strtotime($default_date))
    : date('D, M j', strtotime($default_date));
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>GamingZone // Gaming Cafe Booking</title>
  <link rel="stylesheet" href="style.css?v=20261224-1" />
</head>
<body>
  <div class="top-accent"></div>

  <div class="dashboard-scene" aria-hidden="true">
    <div class="dashboard-art dashboard-art--left"></div>
    <div class="dashboard-art dashboard-art--right"></div>
  </div>

  <header>
    <a class="brand" href="index.php">
      <span class="brand-mark"><span>刀</span></span>
      GamingZone<span class="brand-dot">.</span>
    </a>
    <div class="header-actions">
      <button class="account" id="accountBtn" aria-expanded="false" aria-controls="accountMenu">
        <img class="avatar account-avatar" src="<?php echo htmlspecialchars($customer_avatar); ?>" alt="">
        <span>My Account</span>
      </button>
      <div class="account-menu" id="accountMenu">
        <div class="account-menu-user">
          <img class="avatar avatar-md" src="<?php echo htmlspecialchars($customer_avatar); ?>" alt="">
          <div>
            <strong><?php echo htmlspecialchars($customer_name); ?></strong>
            <span><?php echo htmlspecialchars($customer_tier); ?> Player</span>
          </div>
        </div>
        <a href="profile.php">Profile</a>
        <a href="bookings.php">My Bookings</a>
        <a href="settings.php">Settings</a>
        <a href="../logout.php">Logout</a>
      </div>
    </div>
  </header>

  <section class="hero">
    <div>
      <div class="eyebrow">Reserve your battlestation </div>
      <h1>CHOOSE YOUR <em>SEAT.</em></h1>
      <p>Claim your arena, sharpen your skills, and play without limits. Your next match begins here.</p>
    </div>
    <div class="availability">
      <strong id="availableCount"><?php echo $available_count; ?> Seats Available</strong>
      <span id="availabilityMeta">Live availability</span>
    </div>
  </section>

  <!-- Message alert for booking status -->
  <?php if (!empty($_GET['msg'])): ?>
    <div class="notice show booking-notice" id="notice" role="status">
      <span class="notice-icon" aria-hidden="true">&#10003;</span>
      <span class="notice-text"><?php echo htmlspecialchars($_GET['msg']); ?></span>
      <button type="button" class="notice-close" id="noticeClose" aria-label="Dismiss notification">&times;</button>
    </div>
  <?php else: ?>
    <div class="notice booking-notice" id="notice" role="status"></div>
  <?php endif; ?>

  <main>
    <form id="bookingForm" action="../process_booking.php" method="POST" style="display: contents;">
      
      <!-- Hidden fields to submit to PHP -->
      <input type="hidden" name="selected_seats" id="hiddenSeats" value="">
      <input type="hidden" name="selected_date" id="hiddenDate" value="<?php echo htmlspecialchars($default_date); ?>">
      <input type="hidden" name="start_time" id="hiddenStartTime" value="<?php echo htmlspecialchars($default_start); ?>">
      <input type="hidden" name="duration" id="hiddenDuration" value="2">
      <input type="hidden" name="total_amount" id="hiddenTotal" value="0.00">

      <section class="booking-panel">
        <div class="panel-section">
          <div class="section-heading">
            <span class="step">1</span>
            <h2>Set your session</h2>
            <small>All times are local</small>
          </div>
          <div class="time-grid">
            <div class="calendar-field">
              <label for="dateButton">Date</label>
              <button class="date-button" id="dateButton" type="button" aria-expanded="false" aria-controls="calendarPanel">
                <span id="selectedDateText"><?php echo htmlspecialchars($date_label); ?></span>
                <i class="select-arrow"></i>
              </button>
              <div class="calendar-panel" id="calendarPanel">
                <div class="calendar-heading">
                  <button type="button" class="calendar-nav" id="calendarPrev" aria-label="Previous month">&#8249;</button>
                  <strong id="calendarMonth">Month</strong>
                  <button type="button" class="calendar-nav" id="calendarNext" aria-label="Next month">&#8250;</button>
                </div>
                <div class="calendar-weekdays">
                  <span>Sun</span>
                  <span>Mon</span>
                  <span>Tue</span>
                  <span>Wed</span>
                  <span>Thu</span>
                  <span>Fri</span>
                  <span>Sat</span>
                </div>
                <div class="calendar-grid" id="calendarGrid" aria-label="Choose a date"></div>
              </div>
            </div>
            <div class="field">
              <label for="start">Start time</label>
              <select id="start">
                <?php foreach (customerBookingStartTimes() as $slot): ?>
                  <option value="<?php echo htmlspecialchars($slot); ?>"<?php echo $slot === $default_start ? ' selected' : ''; ?>><?php echo htmlspecialchars($slot); ?></option>
                <?php endforeach; ?>
              </select>
              <i class="select-arrow"></i>
            </div>
            <div class="field">
              <label for="duration">Duration</label>
              <select id="duration">
                <option value="2">2 Hours</option>
                <option value="3">3 Hours</option>
                <option value="4">4 Hours</option>
                <option value="5">5 Hours</option>
              </select>
              <i class="select-arrow"></i>
            </div>
          </div>
        </div>

        <div class="panel-section">
          <div class="section-heading">
            <span class="step">2</span>
            <h2>Pick your battlestation</h2>
            <small id="selectionHint">Select up to 4 seats</small>
          </div>

          <div class="screen">ULTRAWIDE GAMING DISPLAYS</div>

          <!-- Seats reflect live availability for the selected date and time -->
          <div class="seat-wrap">
            <div class="seats" id="seats">
              <?php
              $reason_labels = [
                  'past' => 'This time has already passed',
                  'maintenance' => 'Station is under maintenance',
                  'booked' => 'Already booked for this time',
                  'busy' => 'Station is in use right now',
              ];
              if (count($initial_stations) > 0) {
                  foreach ($initial_stations as $st) {
                      $st_name = htmlspecialchars($st['name']);
                      if (!$st['available']) {
                          $reason = htmlspecialchars($reason_labels[$st['reason']] ?? 'Unavailable');
                          echo '<button type="button" class="seat taken" data-seat="' . $st_name . '" disabled title="' . $reason . '">' . $st_name . '</button>';
                      } else {
                          echo '<button type="button" class="seat" data-seat="' . $st_name . '">' . $st_name . '</button>';
                      }
                  }
              } else {
                  echo '<p style="color:#aaa;">No stations found.</p>';
              }
              ?>
            </div>
            <div class="legend">
              <span class="legend-item"><i class="dot"></i> Available</span>
              <span class="legend-item"><i class="dot selected"></i> Selected</span>
              <span class="legend-item"><i class="dot taken"></i> Unavailable</span>
            </div>
            <p class="availability-note" id="availabilityNote">Showing availability for <?php echo htmlspecialchars($date_label . ' · ' . $default_start); ?></p>
          </div>
        </div>
      </section>

      <aside class="summary">
        <div class="summary-head">
          <h2>Your Reservation</h2>
          <span>IN PROGRESS</span>
        </div>

        <div class="booking-card">
          <div class="venue">GamingZone Gaming Cafe</div>
          <div class="location">Shibuya Arena · Level 2</div>
          <div class="date-line" id="cardDate"><?php echo htmlspecialchars($date_label . ' · ' . $default_start); ?></div>
        </div>

        <div class="detail-row">
          <span>Selected seats</span>
          <strong id="seatLabel">None</strong>
        </div>
        <div class="detail-row">
          <span>Session length</span>
          <strong id="durationLabel">2 Hours</strong>
        </div>

        <div class="price-box">
          <div class="price-row"><span>Booking price <span id="rateInfo">(Rs 5 only)</span></span><span id="subtotal">Rs 0.00</span></div>
          <div class="price-row"><span>Booking fee <span id="feeInfo">(Rs 1 only)</span></span><span id="fee">Rs 0.00</span></div>
          <div class="price-row total"><span>Total</span><strong id="total">Rs 0.00</strong></div>
        </div>

        <div class="pay-methods" role="radiogroup" aria-label="Payment method">
          <span class="pay-label">Payment method</span>
          <label class="pay-option">
            <input type="radio" name="payment_method" value="esewa_qr" checked>
            <span class="pay-radio" aria-hidden="true"></span>
            <span class="pay-copy">
              <strong>eSewa</strong>
              <small>Scan our QR with your eSewa app, then enter the transaction code</small>
            </span>
          </label>
          <label class="pay-option">
            <input type="radio" name="payment_method" value="cash">
            <span class="pay-radio" aria-hidden="true"></span>
            <span class="pay-copy">
              <strong>Pay at cafe</strong>
              <small>Reserve now and pay cash at the counter</small>
            </span>
          </label>
        </div>

        <button type="submit" name="submit_booking" class="book-btn" id="bookBtn" disabled>SELECT A SEAT TO CONTINUE</button>
        <p class="secure">&#128274; Secure eSewa payment &middot; Admin confirms every booking</p>
      </aside>
    </form>
  </main>

  <script src="script.js?v=20261224-1"></script>
</body>
</html>