<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function findCustomer(mysqli $conn, string $identity): ?array
{
    $stmt = mysqli_prepare($conn, 'SELECT * FROM customers WHERE email = ? OR username = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'ss', $identity, $identity);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    return $row ?: null;
}

function customerProfileFile(array $customer): string
{
    $file = basename((string)($customer['profile_image'] ?? ''));
    if ($file !== '' && is_file(__DIR__ . '/../assets/profile/' . $file)) {
        return $file;
    }
    return 'default-avatar.svg';
}

function hasCustomProfileImage(array $customer): bool
{
    return customerProfileFile($customer) !== 'default-avatar.svg';
}

function customerAvatarUrl(array $customer): string
{
    $file = customerProfileFile($customer);
    $path = __DIR__ . '/../assets/profile/' . $file;
    $version = is_file($path) ? filemtime($path) : 1;
    return '../assets/profile/' . rawurlencode($file) . '?v=' . $version;
}

function renderAccountTopbar(array $customer, string $active = ''): void
{
    $name = $customer['name'] ?? 'Player';
    $tier = $customer['tier'] ?? 'Standard';
    $avatar = customerAvatarUrl($customer);
    $links = [
        'book' => ['index.php', 'Book Station'],
        'bookings' => ['bookings.php', 'My Bookings'],
        'profile' => ['profile.php', 'Profile'],
        'settings' => ['settings.php', 'Settings'],
    ];
    ?>
    <header class="account-topbar">
        <a class="brand" href="index.php">
            <span class="brand-mark"><span>刀</span></span>
            GamingZone<span class="brand-dot">.</span>
        </a>
        <nav class="account-nav" aria-label="Customer account">
            <?php foreach ($links as $key => [$href, $label]): ?>
                <a href="<?php echo $href; ?>"<?php echo $key === $active ? ' class="active" aria-current="page"' : ''; ?>><?php echo htmlspecialchars($label); ?></a>
            <?php endforeach; ?>
        </nav>
        <a class="account-chip" href="profile.php" title="View your profile">
            <img class="avatar avatar-sm" src="<?php echo htmlspecialchars($avatar); ?>" alt="">
            <span class="account-chip-text">
                <strong><?php echo htmlspecialchars($name); ?></strong>
                <small><?php echo htmlspecialchars($tier); ?> Player</small>
            </span>
        </a>
    </header>
    <?php
}
