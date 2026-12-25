# GameHub - Gaming Cafe Management System

A Web-based Gaming Cafe Management System built with PHP, MySQL, HTML, CSS, and JavaScript.

---

## 🚀 Prerequisites

Before starting, ensure you have **XAMPP** (or any local web server stack like WAMP or MAMP) installed on your machine.
- Download XAMPP: [https://www.apachefriends.org](https://www.apachefriends.org)

---

## 🛠️ Setup Instructions

### 1. Copy Project Files
1. Copy the entire project folder.
2. Paste it into your XAMPP `htdocs` directory:
   - **Windows:** `C:\xampp\htdocs\gaming_cafe`
   - **macOS:** `/Applications/XAMPP/htdocs/gaming_cafe`

---

### 2. Start XAMPP Server
1. Open the **XAMPP Control Panel**.
2. Start both **Apache** and **MySQL** services.

---

### 3. Database Setup
1. Open your browser and navigate to: `http://localhost/phpmyadmin`
2. Click on the **Import** tab in the top navigation bar.
3. Click **Choose File** and select `database.sql` located inside the project folder.
4. Scroll down and click **Import** (or **Go**).
*(This creates the database `gaming_cafe_db` and populates the tables with sample cafe data. For security, no login accounts are created by the SQL file. Register an account through the site, then assign an admin role to your account in phpMyAdmin with `UPDATE users SET role = 'admin' WHERE username = 'your-email@example.com';`.)*

---

### 4. Database Connection Verification
Ensure your `db.php` file in the root directory matches your XAMPP credentials (default settings below):

```php
<?php
$host = "localhost";
$user = "root";
$pass = "";
$db   = "gaming_cafe_db";


$conn = mysqli_connect($host, $user, $pass, $db) or die("Database Connection Failed!");
?>
```

---

## Payments (eSewa)

The booking page offers two choices: **eSewa** (the cafe QR flow described below) and **Pay at cafe** (cash).

- A booking always arrives as **Pending** and is only confirmed by an admin. A verified eSewa payment is marked **Paid**; a cancelled or failed payment is marked **Failed** and releases the held seat.
- Payment settings live in `esewa_config.php`.
- Existing databases can be upgraded with `esewa_migration.sql` (or automatically on first page load).

> **Note:** the eSewa ePay v2 *online* flow (sandbox product code `EPAYTEST`, no real money moves) is still in the code — `esewa_initiate.php`, `esewa_success.php`, `esewa_failure.php` — but it is no longer offered on the booking page. To bring it back, restore a radio option with `value="esewa"` in `Customer/index.php`; pending online payments created earlier still show a *Pay with eSewa* button in My Bookings.

### Cafe QR payments (shown as "eSewa" at checkout)

The QR flow needs no API keys or sandbox — customers pay with their own eSewa app and the cafe verifies manually:

1. The customer picks **eSewa** at checkout and books. The payment is created with `gateway = esewa_qr` and status **Pending**; the seat is held and the booking stays **Pending**.
2. `esewa_qr.php` shows the cafe QR (`assets/payments/esewa_qr.png`) with the exact amount. The customer scans it, pays, and submits the **eSewa transaction code** from their receipt. The code is stored in `payments.transaction_id`; the payment stays Pending and shows **Pending verification**.
3. In **Admin → Payments**, the row shows *Awaiting verification* with **Verify & Mark Paid** and **Reject** buttons:
   - **Verify & Mark Paid** — the admin checks the cafe eSewa app for the amount/code, then clicks. The payment becomes **Paid** (`paid_at` is set). Rejecting without a transaction code is blocked.
   - **Reject** — marks the payment **Failed** and cancels any linked bookings, releasing the seats.
4. The customer can correct the code from My Bookings (*View eSewa Payment*) until it is verified.

To use your own QR, add `assets/payments/esewa_qr.png` with your eSewa QR image (any size; it is displayed at up to 260px on a white panel). The personal QR image is intentionally excluded from this repository. Without a QR image, customers will be directed to pay at the counter instead.

### Switching eSewa to live payments

1. Register as an eSewa merchant and complete KYC to receive your live `product_code` and `secret_key`.
2. Open `esewa_config.php` and set `ESEWA_MODE` to `'live'`, then fill in `ESEWA_LIVE_PRODUCT_CODE` and `ESEWA_LIVE_SECRET_KEY`.
3. Serve the site over HTTPS so eSewa can call the success/failure URLs (`https://.../esewa_success.php`, `https://.../esewa_failure.php`).
4. Make a small live payment to verify end-to-end before taking real bookings.

---

## Admin Sessions

Admin → **Sessions** records walk-in play sessions. In the Start/Edit Session form:

- **Customer** suggests names from the customers table.
- **Date** and **Start Time** are real date and time pickers (sessions store a `date` column; older databases get it added automatically). Legacy 12-hour start values such as `1:05 PM` or `1 PM` are understood and normalised to `HH:MM`.
- **Station** is a dropdown built from the live stations list, so only existing stations can be chosen.
- **Duration** uses Hours (0 to 23) and Minutes (0 to 59) dropdowns, so any minute-level length works (for example 1 Hour 42 Minutes). Legacy values such as `1h 42m` are converted when editing. Bare numbers without units are rejected because they are ambiguous; the maximum duration is 24 hours.
- **Cost** is read-only and calculated automatically as **Rs 10 per hour × duration** (e.g. 1 Hour 42 Minutes → Rs 17.00, 2 Hours → Rs 20.00). The server stores a canonical duration label, recalculates the cost from whole minutes in `Admin/save_data.php`, and ignores any posted cost. To change the hourly rate, edit `SESSION_HOURLY_RATE` in `Admin/session_helpers.php` and the matching constant in `Admin/script.js`.
