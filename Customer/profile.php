<?php
session_start();
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'customer') {
    header('Location: ../index.php');
    exit();
}
include '../db.php';
require_once __DIR__ . '/account_helpers.php';

$logged_user = $_SESSION['user'] ?? '';
$customer = findCustomer($conn, $logged_user);
if (!$customer) {
    $customer = [
        'id' => 0,
        'name' => $logged_user,
        'email' => $logged_user,
        'phone' => '',
        'tier' => 'Standard',
        'profile_image' => null,
    ];
}
$profile_ready = (int)($customer['id'] ?? 0) > 0;

$flash = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $result_type = 'success';
    $result_message = '';

    if (!$profile_ready) {
        $result_type = 'error';
        $result_message = 'Your customer profile is not set up yet. Please contact support.';
    } elseif ($action === 'upload_photo') {
        $file = $_FILES['profile_image'] ?? null;

        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            $result_type = 'error';
            $result_message = 'Please choose a photo to upload.';
        } elseif (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            $result_type = 'error';
            $result_message = 'Photo is too large. Please choose an image smaller than 2 MB.';
        } elseif ($file['error'] !== UPLOAD_ERR_OK) {
            $result_type = 'error';
            $result_message = 'Photo upload failed. Please try again.';
        } elseif ($file['size'] <= 0 || $file['size'] > 2 * 1024 * 1024) {
            $result_type = 'error';
            $result_message = 'Photo is too large. Please choose an image smaller than 2 MB.';
        } else {
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
            $allowed_types = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
            ];
            $image_info = @getimagesize($file['tmp_name']);

            if (!isset($allowed_types[$mime]) || $image_info === false) {
                $result_type = 'error';
                $result_message = 'Only JPG, PNG, and WebP images are allowed.';
            } else {
                $dir = __DIR__ . '/../assets/profile';
                if (!is_dir($dir)) {
                    mkdir($dir, 0755, true);
                }
                $new_image = 'profile_' . bin2hex(random_bytes(12)) . '.' . $allowed_types[$mime];

                if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $new_image)) {
                    $result_type = 'error';
                    $result_message = 'Photo upload failed. Please try again.';
                } else {
                    $update = mysqli_prepare($conn, 'UPDATE customers SET profile_image=? WHERE id=?');
                    mysqli_stmt_bind_param($update, 'si', $new_image, $customer['id']);

                    if (mysqli_stmt_execute($update)) {
                        $old_image = basename((string)($customer['profile_image'] ?? ''));
                        $protected = ['default-avatar.svg', 'user_primary.png'];
                        if ($old_image !== '' && $old_image !== $new_image && !in_array($old_image, $protected, true) && is_file($dir . '/' . $old_image)) {
                            @unlink($dir . '/' . $old_image);
                        }
                        $result_message = 'Profile photo updated successfully.';
                    } else {
                        @unlink($dir . '/' . $new_image);
                        $result_type = 'error';
                        $result_message = 'Photo could not be saved. Please try again.';
                    }
                }
            }
        }
    } elseif ($action === 'remove_photo') {
        $old_image = basename((string)($customer['profile_image'] ?? ''));
        $update = mysqli_prepare($conn, 'UPDATE customers SET profile_image=NULL WHERE id=?');
        mysqli_stmt_bind_param($update, 'i', $customer['id']);

        if (mysqli_stmt_execute($update)) {
            $protected = ['default-avatar.svg', 'user_primary.png'];
            if ($old_image !== '' && !in_array($old_image, $protected, true)) {
                $old_path = __DIR__ . '/../assets/profile/' . $old_image;
                if (is_file($old_path)) {
                    @unlink($old_path);
                }
            }
            $result_message = 'Profile photo removed.';
        } else {
            $result_type = 'error';
            $result_message = 'Photo could not be removed. Please try again.';
        }
    } elseif ($action === 'update_details') {
        $name = trim($_POST['name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');

        if ($name === '' || $phone === '') {
            $result_type = 'error';
            $result_message = 'Name and phone number are required.';
        } elseif (mb_strlen($name) < 2) {
            $result_type = 'error';
            $result_message = 'Please enter your full name.';
        } elseif (!preg_match('/^\d{10}$/', $phone)) {
            $result_type = 'error';
            $result_message = 'Phone number must be exactly 10 digits.';
        } else {
            $update = mysqli_prepare($conn, 'UPDATE customers SET name=?, phone=? WHERE id=?');
            mysqli_stmt_bind_param($update, 'ssi', $name, $phone, $customer['id']);
            if (mysqli_stmt_execute($update)) {
                $result_message = 'Profile details saved successfully.';
            } else {
                $result_type = 'error';
                $result_message = 'Profile details could not be saved. Please try again.';
            }
        }
    } else {
        $result_type = 'error';
        $result_message = 'Invalid profile action.';
    }

    $_SESSION['profile_flash'] = ['type' => $result_type, 'message' => $result_message];
    header('Location: profile.php');
    exit();
}

if (!empty($_SESSION['profile_flash'])) {
    $flash = $_SESSION['profile_flash'];
    unset($_SESSION['profile_flash']);
}

$avatar_url = customerAvatarUrl($customer);
$has_custom_photo = hasCustomProfileImage($customer);
$disabled = $profile_ready ? '' : ' disabled';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>My Profile | GamingZone</title>
    <link rel="stylesheet" href="style.css?v=20261223-5">
</head>
<body>
    <div class="top-accent"></div>
    <?php renderAccountTopbar($customer, 'profile'); ?>

    <main class="account-page account-page--profile">
        <div class="account-header">
            <div>
                <span class="account-eyebrow">Customer Account</span>
                <h1>My Profile</h1>
                <p class="account-subtitle">Manage your profile photo and personal information.</p>
            </div>
            <a class="back-btn" href="index.php"><span aria-hidden="true">&#8592;</span> Back to account</a>
        </div>

        <?php if ($flash): ?>
            <div class="account-alert <?php echo $flash['type'] === 'error' ? 'error' : 'success'; ?>" role="status">
                <span class="alert-icon" aria-hidden="true"><?php echo $flash['type'] === 'error' ? '!' : '&#10003;'; ?></span>
                <span><?php echo htmlspecialchars($flash['message']); ?></span>
            </div>
        <?php endif; ?>

        <?php if (!$profile_ready): ?>
            <div class="account-alert error" role="status">
                <span class="alert-icon" aria-hidden="true">!</span>
                <span>Your customer profile is not set up yet. Please contact support.</span>
            </div>
        <?php endif; ?>

        <div class="profile-grid">
            <section class="account-card profile-photo-card" aria-labelledby="photoHeading">
                <div class="profile-photo-wrap">
                    <img class="profile-avatar" id="avatarPreview" src="<?php echo htmlspecialchars($avatar_url); ?>" alt="Your profile photo">
                    <span class="profile-photo-badge" aria-hidden="true">
                        <svg viewBox="0 0 24 24" focusable="false">
                            <path d="M9 3 7.17 5H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-3.17L15 3Zm3 15a5 5 0 1 1 0-10 5 5 0 0 1 0 10Zm0-2.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5Z"/>
                        </svg>
                    </span>
                </div>

                <h2 class="profile-card-name" id="photoHeading"><?php echo htmlspecialchars($customer['name'] ?? ''); ?></h2>
                <p class="profile-card-email"><?php echo htmlspecialchars($customer['email'] ?? ''); ?></p>
                <span class="profile-tier-pill">&#9733; <?php echo htmlspecialchars($customer['tier'] ?? 'Standard'); ?> Player</span>

                <form class="photo-form" id="photoForm" method="POST" action="profile.php" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="upload_photo">

                    <label class="photo-upload" for="profileImage">
                        <span class="photo-upload-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" focusable="false">
                                <path d="M11 16V7.85l-2.6 2.6L7 9l5-5 5 5-1.4 1.45-2.6-2.6V16Zm-6 4a2 2 0 0 1-2-2v-3h2v3h14v-3h2v3a2 2 0 0 1-2 2Z"/>
                            </svg>
                        </span>
                        <span class="photo-upload-text">
                            <strong><?php echo $has_custom_photo ? 'Change your photo' : 'Upload a photo'; ?></strong>
                            <small>JPG, PNG or WebP &middot; Max 2 MB</small>
                        </span>
                    </label>
                    <input class="photo-input" type="file" id="profileImage" name="profile_image" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"<?php echo $disabled; ?>>

                    <p class="photo-selected" id="photoSelected" hidden></p>
                    <p class="photo-message" id="photoMessage" role="alert" hidden></p>

                    <button class="book-btn" type="submit" id="photoSubmit"<?php echo $disabled; ?>>Save Photo</button>
                </form>

                <?php if ($has_custom_photo): ?>
                    <form class="remove-photo-form" method="POST" action="profile.php" onsubmit="return confirm('Remove your profile photo?');">
                        <input type="hidden" name="action" value="remove_photo">
                        <button class="remove-photo-btn" type="submit">Remove Photo</button>
                    </form>
                <?php endif; ?>

                <p class="photo-note">Your photo is optional and only visible on your account.</p>
            </section>

            <section class="account-card profile-details-card" aria-labelledby="detailsHeading">
                <div class="account-card-head">
                    <div>
                        <h2 id="detailsHeading">Personal Information</h2>
                        <p class="card-subtitle">Your details used for bookings and receipts.</p>
                    </div>
                    <span class="count-pill">Customer</span>
                </div>

                <form class="profile-form" method="POST" action="profile.php">
                    <input type="hidden" name="action" value="update_details">

                    <div class="profile-form-grid">
                        <div class="profile-field">
                            <label for="name">Full name</label>
                            <input id="name" name="name" type="text" placeholder="Your full name" autocomplete="name" maxlength="100" value="<?php echo htmlspecialchars($customer['name'] ?? ''); ?>"<?php echo $disabled; ?> required>
                        </div>

                        <div class="profile-field">
                            <label for="phone">Phone number</label>
                            <input id="phone" name="phone" type="tel" inputmode="numeric" maxlength="10" minlength="10" pattern="[0-9]{10}" title="Enter exactly 10 digits" placeholder="10-digit phone number" autocomplete="tel" value="<?php echo htmlspecialchars($customer['phone'] ?? ''); ?>"<?php echo $disabled; ?> required oninput="this.value=this.value.replace(/[^0-9]/g,'').slice(0,10)">
                        </div>

                        <div class="profile-field">
                            <label for="email">Email address</label>
                            <input id="email" type="email" value="<?php echo htmlspecialchars($customer['email'] ?? ''); ?>" readonly>
                            <small class="field-hint">Email is used to sign in and cannot be changed.</small>
                        </div>

                        <div class="profile-field">
                            <label for="tier">Membership tier</label>
                            <input id="tier" type="text" value="<?php echo htmlspecialchars($customer['tier'] ?? 'Standard'); ?>" readonly>
                            <small class="field-hint">Assigned by GamingZone staff.</small>
                        </div>
                    </div>

                    <div class="profile-actions">
                        <button class="book-btn" type="submit"<?php echo $disabled; ?>>Save Changes</button>
                        <a class="text-link" href="index.php">Cancel</a>
                    </div>
                </form>
            </section>
        </div>
    </main>

    <script src="profile.js?v=20261223-1"></script>
</body>
</html>
