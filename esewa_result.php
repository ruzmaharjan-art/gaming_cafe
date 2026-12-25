<?php
/**
 * Shared dark-themed result page for eSewa success / failure callbacks.
 */

function esewa_result_h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function renderEsewaResult(array $options): void
{
    $tone = $options['tone'] ?? 'success';
    if (!in_array($tone, ['success', 'error', 'warn'], true)) {
        $tone = 'success';
    }
    $title = $options['title'] ?? 'eSewa Payment | GamingZone';
    $badge = $options['badge'] ?? 'eSewa Payment';
    $heading = $options['heading'] ?? '';
    $lead = $options['lead'] ?? '';
    $details = is_array($options['details'] ?? null) ? $options['details'] : [];
    $notice = $options['notice'] ?? '';
    $primary = $options['primary'] ?? null;
    $secondary = $options['secondary'] ?? null;

    if ($tone === 'success') {
        $icon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5L20 7"/></svg>';
    } elseif ($tone === 'warn') {
        $icon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 8v5M12 17h.01"/><path d="M10.3 3.6 2.2 17.5A2 2 0 0 0 3.9 20.5h16.2a2 2 0 0 0 1.7-3L13.7 3.6a2 2 0 0 0-3.4 0Z"/></svg>';
    } else {
        $icon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 6l12 12M18 6 6 18"/></svg>';
    }
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo esewa_result_h($title); ?></title>
<style>
    :root {
        --bg: #070708;
        --card: #101014;
        --border: rgba(255, 255, 255, .09);
        --text: #f7f3f3;
        --muted: #9d9599;
        --red: #e11d2e;
        --green: #3ddc84;
        --amber: #f5b942;
        --error: #ff5c6b;
    }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
        min-height: 100vh;
        display: grid;
        place-items: center;
        padding: 28px 16px;
        font-family: 'Inter', 'Segoe UI', system-ui, -apple-system, Roboto, sans-serif;
        color: var(--text);
        line-height: 1.5;
        background:
            radial-gradient(800px 460px at 10% -10%, rgba(225, 29, 46, .16), transparent 65%),
            radial-gradient(700px 420px at 110% 110%, rgba(225, 29, 46, .08), transparent 65%),
            var(--bg);
    }
    a { color: inherit; text-decoration: none; }
    .brand { display: inline-flex; align-items: center; gap: 10px; margin-bottom: 22px; font-weight: 800; font-size: 19px; letter-spacing: -.02em; }
    .brand-mark {
        width: 38px; height: 38px; border-radius: 12px; display: grid; place-items: center;
        background: linear-gradient(145deg, #ef2436, #a80f1d); color: #fff; font-size: 19px;
        box-shadow: 0 8px 22px rgba(225, 29, 46, .34), inset 0 1px 0 rgba(255, 255, 255, .25);
    }
    .brand span:last-child { color: #ff4757; }
    .card {
        width: 100%; max-width: 520px; background: linear-gradient(180deg, #121216, #0d0d11);
        border: 1px solid var(--border); border-radius: 20px; padding: 34px 30px 30px;
        box-shadow: 0 30px 80px rgba(0, 0, 0, .55);
    }
    .icon {
        width: 58px; height: 58px; border-radius: 17px; display: grid; place-items: center; margin-bottom: 18px;
        background: rgba(61, 220, 132, .12); color: var(--green); border: 1px solid rgba(61, 220, 132, .26);
    }
    .icon svg { width: 28px; height: 28px; }
    .tone-error .icon { background: rgba(255, 92, 107, .12); color: var(--error); border-color: rgba(255, 92, 107, .28); }
    .tone-warn .icon { background: rgba(245, 185, 66, .12); color: var(--amber); border-color: rgba(245, 185, 66, .28); }
    .badge {
        display: inline-flex; align-items: center; gap: 7px; padding: 5px 11px; border-radius: 999px;
        font-size: 10.5px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase;
        color: var(--green); background: rgba(61, 220, 132, .1); border: 1px solid rgba(61, 220, 132, .22);
        margin-bottom: 14px;
    }
    .badge::before { content: ""; width: 6px; height: 6px; border-radius: 50%; background: currentColor; }
    .tone-error .badge { color: var(--error); background: rgba(255, 92, 107, .1); border-color: rgba(255, 92, 107, .24); }
    .tone-warn .badge { color: var(--amber); background: rgba(245, 185, 66, .1); border-color: rgba(245, 185, 66, .24); }
    h1 { font-size: 24px; font-weight: 750; letter-spacing: -.025em; line-height: 1.2; margin-bottom: 9px; }
    .lead { color: var(--muted); font-size: 14px; line-height: 1.6; }
    .notice {
        margin-top: 16px; padding: 12px 14px; border-radius: 11px; font-size: 12.5px; line-height: 1.55;
        color: #f3d9db; background: rgba(225, 29, 46, .09); border: 1px solid rgba(225, 29, 46, .24);
    }
    .tone-warn .notice { color: #f6e2ba; background: rgba(245, 185, 66, .08); border-color: rgba(245, 185, 66, .24); }
    dl {
        margin: 22px 0 0; border: 1px solid var(--border); border-radius: 13px;
        background: rgba(8, 8, 11, .45); overflow: hidden;
    }
    .row { display: flex; justify-content: space-between; gap: 14px; padding: 11px 14px; border-bottom: 1px solid rgba(255, 255, 255, .055); font-size: 13px; }
    .row:last-child { border-bottom: none; }
    .row dt { color: var(--muted); flex-shrink: 0; }
    .row dd { font-weight: 600; text-align: right; overflow-wrap: anywhere; }
    .actions { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 24px; }
    .btn {
        flex: 1 1 180px; display: inline-flex; align-items: center; justify-content: center; text-align: center;
        padding: 12px 18px; border-radius: 11px; border: 1px solid var(--border); color: var(--muted);
        background: rgba(255, 255, 255, .03); font-size: 13px; font-weight: 650; transition: .18s;
    }
    .btn:hover { color: #fff; border-color: rgba(255, 255, 255, .22); background: rgba(255, 255, 255, .06); }
    .btn.primary {
        color: #fff; border-color: rgba(255, 92, 107, .55);
        background: linear-gradient(180deg, #e92032, #be1221);
        box-shadow: 0 8px 20px rgba(225, 29, 46, .28);
    }
    .btn.primary:hover { filter: brightness(1.08); }
    .foot { margin-top: 18px; text-align: center; font-size: 11px; color: #746d71; }
    @media (max-width: 480px) {
        .card { padding: 26px 20px 22px; border-radius: 17px; }
        h1 { font-size: 21px; }
        .actions { flex-direction: column; }
    }
</style>
</head>
<body class="tone-<?php echo esewa_result_h($tone); ?>">
    <main class="card">
        <a class="brand" href="Customer/index.php">
            <span class="brand-mark">&#20992;</span>
            <span>GamingZone<span>.</span></span>
        </a>
        <div class="icon" aria-hidden="true"><?php echo $icon; ?></div>
        <span class="badge"><?php echo esewa_result_h($badge); ?></span>
        <h1><?php echo esewa_result_h($heading); ?></h1>
        <p class="lead"><?php echo esewa_result_h($lead); ?></p>

        <?php if ($notice !== ''): ?>
            <div class="notice"><?php echo esewa_result_h($notice); ?></div>
        <?php endif; ?>

        <?php if ($details): ?>
            <dl>
                <?php foreach ($details as $label => $value): ?>
                    <div class="row">
                        <dt><?php echo esewa_result_h($label); ?></dt>
                        <dd><?php echo esewa_result_h($value); ?></dd>
                    </div>
                <?php endforeach; ?>
            </dl>
        <?php endif; ?>

        <div class="actions">
            <?php if (is_array($primary) && !empty($primary['href'])): ?>
                <a class="btn primary" href="<?php echo esewa_result_h($primary['href']); ?>"><?php echo esewa_result_h($primary['label'] ?? 'Continue'); ?></a>
            <?php endif; ?>
            <?php if (is_array($secondary) && !empty($secondary['href'])): ?>
                <a class="btn" href="<?php echo esewa_result_h($secondary['href']); ?>"><?php echo esewa_result_h($secondary['label'] ?? 'Back'); ?></a>
            <?php endif; ?>
        </div>
        <p class="foot">GamingZone Gaming Cafe &middot; Secure payments powered by eSewa</p>
    </main>
</body>
</html>
    <?php
}
