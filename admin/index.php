<?php
/* ==========================================================================
   Qalb-E-Abbas — Admin dashboard  (https://www.qalbeabbas.com/admin/)

   Bookings & orders · Enquiries & assessments · Reviews · Prices · Settings.
   First visit: click "Email me a setup link" — the link goes to
   contact@qalbeabbas.com and lets you choose the admin password.
   ========================================================================== */
declare(strict_types=1);
require __DIR__ . '/../api/_blog.php';
require __DIR__ . '/../api/_seo.php';
require __DIR__ . '/../api/_live.php';
require __DIR__ . '/../api/_screen.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; frame-src https://www.youtube-nocookie.com https://player.vimeo.com; form-action 'self'; frame-ancestors 'none'");

$https = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_name('qa_admin');
session_set_cookie_params(['lifetime' => 0, 'path' => '/admin', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
session_start();

const SESSION_HOURS = 12;
const ADMIN_BUILD = 'members-1';
// Temporary first password (only its one-way hash is stored here). It stops working as
// soon as a new password is saved in Settings or through an emailed reset link.
const ADMIN_TEMP_HASH = 'pbkdf2_sha256$200000$c9c40b0d8521d1c162cb4191d824a7bd$41631278075a5167d7b4ccd78bd8d2514b585f5b105cb5e93e92f4f5cd5e8c18';

// ---------------------------------------------------------------------------
// Small helpers
// ---------------------------------------------------------------------------
function h($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(16)); }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . h(csrf()) . '">'; }
function flash(string $msg, string $type = 'ok'): void { $_SESSION['flash'] = [$msg, $type]; }
function go(string $qs = ''): void { header('Location: /admin/' . ($qs ? '?' . $qs : '')); exit; }
function when(?string $iso): string {
    if (!$iso) return '—';
    try { return (new DateTimeImmutable($iso))->setTimezone(new DateTimeZone('Europe/London'))->format('j M Y, H:i'); } catch (Throwable $e) { return h($iso); }
}
function ago(?string $iso): string {
    if (!$iso) return '';
    $s = time() - strtotime($iso);
    if ($s < 90) return 'just now';
    if ($s < 3600) return floor($s / 60) . ' min ago';
    if ($s < 86400) return floor($s / 3600) . ' h ago';
    if ($s < 86400 * 30) return floor($s / 86400) . ' days ago';
    return when($iso);
}
function icon(string $n): string {
    $p = [
        'home' => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/>',
        'box' => '<path d="M21 8l-9-5-9 5 9 5 9-5z"/><path d="M3 8v8l9 5 9-5V8"/><path d="M12 13v8"/>',
        'cart' => '<circle cx="9" cy="20" r="1.4"/><circle cx="18" cy="20" r="1.4"/><path d="M2 3h3l2.6 12.4a2 2 0 0 0 2 1.6h8.6a2 2 0 0 0 2-1.6L22 7H6"/>',
        'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
        'star' => '<path d="M12 3l2.8 5.7 6.2.9-4.5 4.4 1 6.2L12 17.3 6.5 20.2l1-6.2L3 9.6l6.2-.9z"/>',
        'tag' => '<path d="M20.6 13.4l-7.2 7.2a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.5"/>',
        'cog' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
        'out' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/>',
        'ext' => '<path d="M14 3h7v7"/><path d="M10 14L21 3"/><path d="M21 14v5a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5"/>',
        'back' => '<path d="M15 18l-6-6 6-6"/>',
        'cal' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'money' => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/>',
        'check' => '<path d="M20 6L9 17l-5-5"/>',
        'pen' => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/>',
        'image' => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 9"/>',
        'key' => '<circle cx="8" cy="15" r="4"/><path d="M10.8 12.2 20 3"/><path d="m16 7 3 3"/><path d="m18 5 2 2"/>',
        'users' => '<circle cx="9" cy="8" r="3.2"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6"/><path d="M16 4.5a3 3 0 0 1 0 6M18.5 20c0-2.6-1.3-4.8-3.2-5.6"/>',
        'bot' => '<rect x="4" y="8" width="16" height="12" rx="3"/><path d="M12 4.5V8M9 13v1.5M15 13v1.5M2 13v3M22 13v3"/><circle cx="12" cy="3.5" r="1"/>',
        'chat' => '<path d="M21 12a8 8 0 0 1-11.6 7.1L3 21l1.9-6.4A8 8 0 1 1 21 12z"/>',
        'video' => '<rect x="3" y="6" width="13" height="12" rx="2"/><path d="M16 10l5-3v10l-5-3"/>',
        'screen' => '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/><circle cx="12" cy="10" r="2"/>',
        'menu' => '<path d="M3 6h18M3 12h18M3 18h18"/>',
        'gift' => '<rect x="3" y="8" width="18" height="13" rx="2"/><path d="M3 12h18M12 8v13"/><path d="M12 8c-1.5-3-5-4-5-1.5S10 8 12 8zM12 8c1.5-3 5-4 5-1.5S14 8 12 8z"/>',
        'arrow' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'warn' => '<path d="M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4M12 17h.01"/>',
    ][$n] ?? '';
    return '<svg class="i" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}
function badge(string $value, array $map): string {
    [$label, $tone] = $map[$value] ?? [ucfirst(str_replace('_', ' ', $value)), 'grey'];
    return '<span class="badge badge--' . $tone . '">' . h($label) . '</span>';
}
const ORDER_STATUS = ['new' => ['New', 'blue'], 'confirmed' => ['Confirmed', 'teal'], 'in_progress' => ['In progress', 'amber'], 'completed' => ['Completed', 'green'], 'cancelled' => ['Cancelled', 'grey']];
const PAYMENT_STATUS = ['paid' => ['Paid', 'green'], 'pending' => ['Card payment not finished', 'grey'], 'awaiting' => ['Awaiting payment', 'amber'], 'refunded' => ['Refunded', 'red']];
const ENQ_STATUS = ['new' => ['New', 'blue'], 'replied' => ['Replied', 'teal'], 'closed' => ['Closed', 'grey'], 'spam' => ['Spam', 'red']];
const REVIEW_STATUS = ['pending' => ['Waiting for approval', 'amber'], 'approved' => ['Live on website', 'green'], 'rejected' => ['Rejected', 'grey']];

// Raise ADMIN_RESET to reset the login once (saved password and email are cleared,
// so the temporary password above and contact@qalbeabbas.com work again).
const ADMIN_RESET = 'reset-2';
function admin_data(): array {
    static $done = false;
    if (!$done) {
        $done = true;
        $a = qa_read('admin');
        if (($a['resetApplied'] ?? '') !== ADMIN_RESET) {
            qa_update('admin', function (array $x) { unset($x['passwordHash'], $x['email']); $x['resetApplied'] = ADMIN_RESET; return $x; });
        }
    }
    return qa_read('admin');
}
function admin_email(): string { return (string)(admin_data()['email'] ?? QA_ADMIN_EMAIL); }
function active_hash(): string { return (string)(admin_data()['passwordHash'] ?? ADMIN_TEMP_HASH); }
function using_temp_password(): bool { return empty(admin_data()['passwordHash']); }
function pwv(): string { return substr(hash('sha256', active_hash()), 0, 16); }
function check_password(string $p): bool {
    $hash = active_hash();
    if (str_starts_with($hash, 'pbkdf2_sha256$')) {
        [, $it, $salt, $want] = explode('$', $hash);
        return hash_equals($want, hash_pbkdf2('sha256', $p, $salt, (int)$it));
    }
    return password_verify($p, $hash);
}
// ---------------------------------------------------------------------------
// Team access: extra people who can sign in with their own email & password.
// The owner (login above) manages them in "Team access" and chooses which
// sections each person may open. Stored in qa-data/admin-team.json.
// ---------------------------------------------------------------------------
const TEAM_SECTIONS = ['orders' => 'Bookings & orders', 'enquiries' => 'Enquiries', 'reviews' => 'Reviews', 'prices' => 'Prices', 'members' => 'Members (Stock Club)', 'live' => 'Live room', 'screen' => 'Live screen', 'assistant' => 'Assistant', 'blog' => 'Blog', 'freetools' => 'Free tools', 'media' => 'Media library', 'seo' => 'SEO'];
function team_all(): array { return qa_read('admin-team'); }
function team_find(string $id): ?array { return qa_find('admin-team', $id); }
function team_by_email(string $email): ?array {
    foreach (team_all() as $m) if (strtolower($m['email'] ?? '') === strtolower($email)) return $m;
    return null;
}
function team_pwv(array $m): string { return substr(hash('sha256', ($m['passwordHash'] ?? '') . '|' . (empty($m['active']) ? '0' : '1')), 0, 16); }
function session_ok(): bool { return (time() - (int)($_SESSION['since'] ?? 0)) < SESSION_HOURS * 3600; }
function current_member(): ?array {
    static $m = false;
    if ($m !== false) return $m;
    $m = null;
    if (!empty($_SESSION['uid'])) {
        $x = team_find((string)$_SESSION['uid']);
        if ($x && !empty($x['active']) && !empty($x['passwordHash']) && ($_SESSION['upwv'] ?? '') === team_pwv($x)) $m = $x;
    }
    return $m;
}
function is_owner(): bool { return !empty($_SESSION['admin']) && ($_SESSION['pwv'] ?? '') === pwv() && session_ok(); }
function logged_in(): bool { return is_owner() || (current_member() !== null && session_ok()); }
/** Can the signed-in person open this section? Dashboard is for everyone; settings & team are owner-only. */
function can(string $tab): bool {
    if (is_owner()) return true;
    $m = current_member();
    if (!$m) return false;
    if ($tab === 'dashboard' || $tab === 'account') return true;
    if ($tab === 'screen' && in_array('live', (array)($m['perms'] ?? []), true)) return true;   // the live screen used to be part of Live room
    return in_array($tab, (array)($m['perms'] ?? []), true);
}
function team_invite(array $m, bool $reset = false): void {
    $token = bin2hex(random_bytes(24));
    qa_patch('admin-team', $m['id'], function (array $x) use ($token, $reset) { $x['inviteHash'] = hash('sha256', $token); $x['inviteExpires'] = time() + ($reset ? 3600 : 48 * 3600); return $x; });
    $link = QA_SITE . '/admin/?invite=' . $token;
    $first = explode(' ', (string)$m['name'])[0];
    qa_mail($m['email'], $reset ? 'Qalb-E-Abbas admin — reset your password' : 'You have been given access to the Qalb-E-Abbas admin',
        $reset
          ? "Hi $first,\n\nUse this link within 1 hour to choose a new password for the Qalb-E-Abbas admin:\n\n$link\n\nIf you didn't ask for this, ignore this email.\n"
          : "Hi $first,\n\nYou've been given access to the Qalb-E-Abbas admin dashboard.\n\nOpen this link within 48 hours to choose your password:\n\n$link\n\nAfter that, sign in at " . QA_SITE . "/admin with this email address ({$m['email']}) and your password.\n");
}
function find_invite(string $token): ?array {
    if ($token === '') return null;
    $h = hash('sha256', $token);
    foreach (team_all() as $m) if (!empty($m['inviteHash']) && hash_equals($m['inviteHash'], $h) && time() <= (int)($m['inviteExpires'] ?? 0) && !empty($m['active'])) return $m;
    return null;
}
/** Max $max attempts per $seconds per IP for $bucket. Returns false when the limit is reached. */
function allow(string $bucket, int $max, int $seconds): bool {
    $file = sys_get_temp_dir() . '/qa_rl_admin_' . $bucket . '_' . hash('sha256', qa_ip());
    $now = time();
    $hits = array_filter(array_map('intval', @file($file, FILE_IGNORE_NEW_LINES) ?: []), fn($t) => $t > $now - $seconds);
    if (count($hits) >= $max) return false;
    $hits[] = $now;
    @file_put_contents($file, implode("\n", $hits));
    return true;
}
function send_setup_link(): void {
    $token = bin2hex(random_bytes(24));
    qa_update('admin', function (array $a) use ($token) { $a['setupHash'] = hash('sha256', $token); $a['setupExpires'] = time() + 3600; return $a; });
    $link = QA_SITE . '/admin/?setup=' . $token;
    qa_mail(admin_email(), 'Qalb-E-Abbas admin — set your password',
        "Use this link within 1 hour to set the admin dashboard password:\n\n$link\n\nIf you didn't ask for this, ignore this email — nothing changes.\n");
}
function strong_enough(string $p): ?string {
    if (strlen($p) < 10) return 'Use at least 10 characters.';
    if (!preg_match('/[A-Za-z]/', $p) || !preg_match('/[0-9]/', $p)) return 'Use letters and numbers.';
    return null;
}

// ---------------------------------------------------------------------------
// Admin-only review photo
// ---------------------------------------------------------------------------
if (isset($_GET['photo']) && logged_in() && (can('reviews') || can('enquiries'))) {
    $pid = preg_replace('/[^a-f0-9]/', '', (string)$_GET['photo']);
    $r = ($_GET['kind'] ?? '') === 'enquiry' ? qa_find('enquiries', $pid) : qa_find('reviews', $pid);
    $file = $r && !empty($r['photo']) ? qa_data_dir() . '/photos/' . basename($r['photo']) : '';
    if (!$file || !is_file($file)) { http_response_code(404); exit; }
    header('Content-Type: ' . ($r['photoMime'] ?: 'image/jpeg'));
    readfile($file);
    exit;
}

// ---------------------------------------------------------------------------
// Actions (POST)
// ---------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = (string)($_POST['do'] ?? '');
    if (!hash_equals(csrf(), (string)($_POST['csrf'] ?? ''))) { flash('Your session expired. Please try again.', 'err'); go(); }

    // --- Not logged in: login, setup link, set password ---
    if ($do === 'login') {
        if (!allow('login', 8, 900)) { flash('Too many attempts. Please wait 15 minutes.', 'err'); go(); }
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        if ($email === strtolower(admin_email()) && check_password((string)($_POST['password'] ?? ''))) {
            session_regenerate_id(true);
            $_SESSION['admin'] = true; $_SESSION['since'] = time(); $_SESSION['pwv'] = pwv();
            qa_update('admin', function (array $x) { $x['lastLogin'] = qa_now(); return $x; });
            go();
        }
        $m = $email !== '' ? team_by_email($email) : null;
        if ($m && !empty($m['active']) && !empty($m['passwordHash']) && password_verify((string)($_POST['password'] ?? ''), $m['passwordHash'])) {
            session_regenerate_id(true);
            $_SESSION = ['uid' => $m['id'], 'upwv' => team_pwv($m), 'since' => time(), 'csrf' => bin2hex(random_bytes(16))];
            qa_patch('admin-team', $m['id'], function (array $x) { $x['lastLogin'] = qa_now(); return $x; });
            go();
        }
        usleep(400000);
        flash('Wrong email or password.', 'err'); go();
    }
    if ($do === 'send_setup') {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        if (allow('setup', 5, 3600)) {
            if ($email === '' || $email === strtolower(admin_email())) send_setup_link();
            elseif (($m = team_by_email($email)) && !empty($m['active'])) team_invite($m, true);
        }
        flash('If that email has admin access, a password link has been sent to it. It works for 1 hour.');
        go();
    }
    if ($do === 'team_set_password') {
        $token = (string)($_POST['token'] ?? '');
        $m = find_invite($token);
        if (!$m) { flash('This link has expired. Ask the owner for a new invitation, or use "Forgot password".', 'err'); go(); }
        $p = (string)($_POST['password'] ?? '');
        if ($err = strong_enough($p)) { flash($err, 'err'); go('invite=' . urlencode($token)); }
        if ($p !== (string)($_POST['password2'] ?? '')) { flash('The two passwords do not match.', 'err'); go('invite=' . urlencode($token)); }
        $hash = password_hash($p, PASSWORD_DEFAULT);
        qa_patch('admin-team', $m['id'], function (array $x) use ($hash) { $x['passwordHash'] = $hash; unset($x['inviteHash'], $x['inviteExpires']); $x['passwordSetAt'] = qa_now(); $x['lastLogin'] = qa_now(); return $x; });
        $m = team_find($m['id']);
        session_regenerate_id(true);
        $_SESSION = ['uid' => $m['id'], 'upwv' => team_pwv($m), 'since' => time(), 'csrf' => bin2hex(random_bytes(16))];
        flash('Password saved. Welcome to the dashboard!'); go();
    }
    if ($do === 'set_password') {
        $token = (string)($_POST['token'] ?? '');
        $a = admin_data();
        if (!$token || empty($a['setupHash']) || !hash_equals($a['setupHash'], hash('sha256', $token)) || time() > (int)($a['setupExpires'] ?? 0)) {
            flash('This setup link has expired. Please request a new one.', 'err'); go();
        }
        $p = (string)($_POST['password'] ?? '');
        if ($err = strong_enough($p)) { flash($err, 'err'); go('setup=' . urlencode($token)); }
        if ($p !== (string)($_POST['password2'] ?? '')) { flash('The two passwords do not match.', 'err'); go('setup=' . urlencode($token)); }
        $hash = password_hash($p, PASSWORD_DEFAULT);
        qa_update('admin', function (array $x) use ($hash) { $x['passwordHash'] = $hash; unset($x['setupHash'], $x['setupExpires']); $x['passwordSetAt'] = qa_now(); return $x; });
        session_regenerate_id(true);
        $_SESSION['admin'] = true; $_SESSION['since'] = time(); $_SESSION['pwv'] = pwv();
        flash('Password saved. Welcome to your dashboard!'); go();
    }

    if (!logged_in()) go();

    // --- Permissions: each action belongs to a section; team members only run actions for sections they can open ---
    if ($do !== 'logout' && $do !== 'my_password') {
        $section = match (true) {
            str_starts_with($do, 'order_') => 'orders',
            str_starts_with($do, 'enquiry_') => 'enquiries',
            str_starts_with($do, 'review_'), $do === 'samples_toggle' => 'reviews',
            str_starts_with($do, 'prices_') => 'prices',
            str_starts_with($do, 'member_'), $do === 'club_settings', $do === 'arrows_set', $do === 'news_set', $do === 'forecast_set' => 'members',
            in_array($do, ['live_screen_ctl', 'live_screen_revoke', 'live_dest_add', 'live_dest_toggle', 'live_dest_delete'], true) => 'screen',
            str_starts_with($do, 'live_') => 'live',
            str_starts_with($do, 'assistant_') => 'assistant',
            str_starts_with($do, 'post_'), $do === 'blog_upload' => 'blog',
            str_starts_with($do, 'ft_') => 'freetools',
            str_starts_with($do, 'seo_') => 'seo',
            str_starts_with($do, 'media_') => 'media',
            default => 'owner',
        };
        if ($section === 'owner' ? !is_owner() : !can($section)) { flash('You don\'t have access to that section.', 'err'); go(); }
    }

    // --- Logged in ---
    $id = preg_replace('/[^a-f0-9]/', '', (string)($_POST['id'] ?? ''));
    switch ($do) {
        case 'logout':
            $_SESSION = []; session_destroy(); go();

        case 'order_update':
            qa_patch('orders', $id, function (array $o) {
                $status = (string)($_POST['status'] ?? $o['status']);
                $payment = (string)($_POST['payment'] ?? $o['payment']);
                $note = qa_text($_POST['note'] ?? '', 4000);
                if (isset(ORDER_STATUS[$status]) && $status !== $o['status']) { $o['log'][] = ['at' => qa_now(), 'text' => 'Status → ' . ORDER_STATUS[$status][0]]; $o['status'] = $status; }
                if (isset(PAYMENT_STATUS[$payment]) && $payment !== $o['payment']) {
                    $o['log'][] = ['at' => qa_now(), 'text' => 'Payment → ' . PAYMENT_STATUS[$payment][0] . ' (set by admin)'];
                    $o['payment'] = $payment;
                    if ($payment === 'paid' && empty($o['paidAt'])) $o['paidAt'] = qa_now();
                }
                $o['note'] = $note;
                return $o;
            });
            $o2 = qa_find('orders', $id);
            if ($o2 && !empty($o2['membership']) && ($o2['payment'] ?? '') === 'paid') qa_activate_member($o2);
            flash('Order updated.'); go('tab=orders&id=' . $id);

        case 'order_delete':
            qa_update('orders', fn(array $l) => array_values(array_filter($l, fn($o) => $o['id'] !== $id)));
            flash('Order deleted.'); go('tab=orders');

        case 'enquiry_update':
            qa_patch('enquiries', $id, function (array $e) {
                $s = (string)($_POST['status'] ?? $e['status']);
                if (isset(ENQ_STATUS[$s])) $e['status'] = $s;
                $e['note'] = qa_text($_POST['note'] ?? '', 4000);
                return $e;
            });
            flash('Enquiry updated.'); go('tab=enquiries&id=' . $id);

        case 'spam_scan':
            $moved = spam_sweep();
            flash($moved ? number_format($moved) . ' enquiries moved to Spam.' : 'No new spam found.'); go('tab=enquiries&f=spam');

        case 'spam_delete_all':
            $n = 0;
            qa_update('enquiries', function (array $l) use (&$n) {
                $keep = [];
                foreach ($l as $e) {
                    if (($e['status'] ?? '') === 'spam') { $n++; if (!empty($e['photo'])) @unlink(qa_data_dir() . '/photos/' . basename($e['photo'])); }
                    else $keep[] = $e;
                }
                return $keep;
            });
            flash(number_format($n) . ' spam enquiries deleted.'); go('tab=enquiries');

        case 'enquiry_delete':
            $del = qa_find('enquiries', $id);
            if ($del && !empty($del['photo'])) @unlink(qa_data_dir() . '/photos/' . basename($del['photo']));
            qa_update('enquiries', fn(array $l) => array_values(array_filter($l, fn($e) => $e['id'] !== $id)));
            flash('Enquiry deleted.'); go('tab=enquiries');

        case 'review_update':
            qa_patch('reviews', $id, function (array $r) {
                $s = (string)($_POST['status'] ?? $r['status']);
                if (isset(REVIEW_STATUS[$s])) $r['status'] = $s;
                if (isset($_POST['name'])) {
                    $r['name'] = qa_text($_POST['name'], 80) ?: $r['name'];
                    $r['country'] = qa_text($_POST['country'] ?? '', 60);
                    $flag = strtolower(qa_text($_POST['flag'] ?? '', 2));
                    $r['flag'] = preg_match('/^[a-z]{2}$/', $flag) ? $flag : qa_country_flag($r['country']);
                    $r['service'] = qa_text($_POST['service'] ?? '', 80);
                    $page = (string)($_POST['page'] ?? '');
                    if (isset(QA_REVIEW_KEYS[$page])) $r['page'] = $page;
                    $r['text'] = qa_text($_POST['text'] ?? '', 1200) ?: $r['text'];
                    $r['rating'] = max(1, min(5, (int)($_POST['rating'] ?? $r['rating'])));
                    $r['featured'] = !empty($_POST['featured']);
                    if (!empty($_POST['remove_photo']) && $r['photo']) { @unlink(qa_data_dir() . '/photos/' . basename($r['photo'])); $r['photo'] = null; }
                    $GLOBALS['photoResult'] = $res = qa_store_photo($_FILES['photo'] ?? null, $r['id']);
                    if ($res && isset($res['file'])) {
                        if ($r['photo']) @unlink(qa_data_dir() . '/photos/' . basename($r['photo']));
                        $r['photo'] = $res['file']; $r['photoMime'] = $res['mime'];
                    }
                }
                if ($r['status'] === 'approved' && empty($r['approvedAt'])) $r['approvedAt'] = qa_now();
                return $r;
            });
            $msg = ['approved' => 'Review approved — it is now live on the website.', 'rejected' => 'Review rejected.'][$_POST['status'] ?? ''] ?? 'Review saved.';
            $pr = $GLOBALS['photoResult'] ?? null;
            if ($pr && isset($pr['error'])) { flash('Saved, but the photo was not added: ' . $pr['error'], 'err'); go('tab=reviews&id=' . $id); }
            if ($pr && isset($pr['file'])) $msg .= ' Photo added.';
            flash($msg); go('tab=reviews' . (isset($_POST['back']) ? '' : '&id=' . $id));

        case 'review_add':
            $name = qa_text($_POST['name'] ?? '', 80);
            $text = qa_text($_POST['text'] ?? '', 1200);
            $page = (string)($_POST['page'] ?? 'students');
            if (mb_strlen($name) < 2 || mb_strlen($text) < 10 || !isset(QA_REVIEW_KEYS[$page])) { flash('Please fill in the name, the page and the review text.', 'err'); go('tab=reviews&new=1'); }
            if (empty($_POST['confirm'])) { flash('Please confirm this is a real client who agreed to publish their review.', 'err'); go('tab=reviews&new=1'); }
            $rid = qa_id(); $photoFile = null; $mime = null;
            $res = qa_store_photo($_FILES['photo'] ?? null, $rid);
            if ($res && isset($res['error'])) { flash('The photo was not added: ' . $res['error'], 'err'); go('tab=reviews&new=1'); }
            if ($res) { $photoFile = $res['file']; $mime = $res['mime']; }
            $country = qa_text($_POST['country'] ?? '', 60);
            qa_insert('reviews', [
                'id' => $rid, 'ref' => qa_ref('REV'), 'createdAt' => qa_now(), 'approvedAt' => qa_now(), 'status' => 'approved', 'addedByAdmin' => true,
                'name' => $name, 'email' => qa_text($_POST['email'] ?? '', 120), 'country' => $country, 'flag' => qa_country_flag($country),
                'service' => qa_text($_POST['service'] ?? '', 80), 'page' => $page, 'rating' => max(1, min(5, (int)($_POST['rating'] ?? 5))), 'text' => $text,
                'photo' => $photoFile, 'photoMime' => $mime, 'consent' => true, 'featured' => !empty($_POST['featured']),
            ]);
            flash('Review added — it is now live on the website.'); go('tab=reviews');

        case 'samples_toggle':
            $key = (string)($_POST['key'] ?? '');
            qa_update('settings', function (array $s) use ($key) {
                $list = (array)($s['hiddenSampleKeys'] ?? []);
                $list = in_array($key, $list, true) ? array_values(array_diff($list, [$key])) : array_merge($list, [$key]);
                $s['hiddenSampleKeys'] = $list;
                return $s;
            });
            flash('Saved. The website updates within about a minute.'); go('tab=reviews&f=samples');

        case 'blog_upload':
            header('Content-Type: application/json');
            $f = $_FILES['image'] ?? null;
            if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) { echo json_encode(['ok' => false, 'error' => 'Upload failed.']); exit; }
            if ($f['size'] > 8 * 1024 * 1024) { echo json_encode(['ok' => false, 'error' => 'The image must be 8 MB or smaller.']); exit; }
            $url = blog_store_image($f['tmp_name']);
            echo json_encode($url ? ['ok' => true, 'url' => $url] : ['ok' => false, 'error' => 'Please upload a JPG, PNG, WebP or GIF image.']);
            exit;

        case 'post_save':
            $existing = $id ? qa_find('posts', $id) : null;
            $title = qa_text($_POST['title'] ?? '', 160);
            if (mb_strlen($title) < 5) { flash('Please write a title (at least 5 characters).', 'err'); go('tab=blog&' . ($id ? 'id=' . $id : 'new=1')); }
            $slug = blog_slugify((string)($_POST['slug'] ?? '') ?: $title);
            foreach (blog_posts() as $p) if ($p['slug'] === $slug && $p['id'] !== $id) $slug .= '-' . substr(qa_id(), 0, 4);
            if (blog_reserved_slug($slug)) $slug .= '-post';
            $status = (string)($_POST['status'] ?? ($existing['status'] ?? 'draft'));
            if (!in_array($status, ['draft', 'published'], true)) $status = 'draft';
            $pubInput = trim((string)($_POST['publishedAt'] ?? ''));
            $pubAt = $existing['publishedAt'] ?? null;
            if ($pubInput !== '') { try { $pubAt = (new DateTimeImmutable($pubInput, new DateTimeZone('Europe/London')))->format('c'); } catch (Throwable $e) { /* keep */ } }
            if ($status === 'published' && !$pubAt) $pubAt = qa_now();
            $faqs = [];
            foreach ((array)($_POST['faq_q'] ?? []) as $i => $q) {
                $q = qa_text($q, 200); $a = qa_text($_POST['faq_a'][$i] ?? '', 1000);
                if ($q !== '' && $a !== '') $faqs[] = ['q' => $q, 'a' => $a];
            }
            $cover = (string)($_POST['cover'] ?? '');
            if ($cover !== '' && !preg_match('#^(/blog-img/[\w.-]+|/assets/[\w./-]+)$#', $cover)) $cover = '';
            $ctaLink = qa_text($_POST['ctaLink'] ?? '', 200);
            if ($ctaLink !== '' && !preg_match('#^(/|https://)#', $ctaLink)) $ctaLink = '';
            $canonical = qa_text($_POST['canonical'] ?? '', 300);
            if ($canonical !== '' && !preg_match('#^https://#', $canonical)) $canonical = '';
            $post = array_merge($existing ?? ['id' => qa_id(), 'createdAt' => qa_now()], [
                'title' => $title, 'slug' => $slug, 'status' => $status, 'publishedAt' => $pubAt, 'updatedAt' => qa_now(),
                'excerpt' => qa_text($_POST['excerpt'] ?? '', 400),
                'content' => blog_clean_html((string)($_POST['content'] ?? ''), $slug),
                'category' => in_array($_POST['category'] ?? '', BLOG_CATEGORIES, true) ? $_POST['category'] : 'News',
                'tags' => array_values(array_filter(array_map(fn($t) => qa_text($t, 40), explode(',', (string)($_POST['tags'] ?? ''))))),
                'cover' => $cover, 'coverAlt' => qa_text($_POST['coverAlt'] ?? '', 160),
                'author' => qa_text($_POST['author'] ?? '', 80), 'authorIsPerson' => !empty($_POST['authorIsPerson']),
                'featured' => !empty($_POST['featured']),
                'seoTitle' => qa_text($_POST['seoTitle'] ?? '', 80), 'seoDescription' => qa_text($_POST['seoDescription'] ?? '', 200),
                'keyword' => qa_text($_POST['keyword'] ?? '', 80), 'canonical' => $canonical, 'noindex' => !empty($_POST['noindex']),
                'faqs' => $faqs,
                'ctaTitle' => qa_text($_POST['ctaTitle'] ?? '', 120), 'ctaText' => qa_text($_POST['ctaText'] ?? '', 300),
                'ctaButton' => qa_text($_POST['ctaButton'] ?? '', 60), 'ctaLink' => $ctaLink,
            ]);
            if ($post['featured']) qa_update('posts', fn(array $l) => array_map(fn($p) => array_merge($p, ['featured' => false]), $l));
            if ($existing) qa_patch('posts', $post['id'], fn() => $post); else qa_insert('posts', $post);
            $live = blog_is_live($post);
            if ($status === 'published' && $live) { try { require_once __DIR__ . '/../api/_indexnow.php'; indexnow_ping(QA_SITE . '/blog/' . $slug); } catch (Throwable $x) {} }
            flash($status === 'published' ? ($live ? 'Published — the post is live at /blog/' . $slug : 'Scheduled — it goes live on ' . when($pubAt) . '.') : 'Draft saved.');
            go('tab=blog&id=' . $post['id']);

        case 'post_delete':
            qa_update('posts', fn(array $l) => array_values(array_filter($l, fn($p) => $p['id'] !== $id)));
            flash('Post deleted.'); go('tab=blog');

        case 'seo_verify_add':
            $name = basename(trim((string)($_POST['file'] ?? '')));
            $body = trim((string)($_POST['body'] ?? ''));
            if (!preg_match('/^(google[0-9a-f]+\.html|yandex_[0-9a-f]+\.html|BingSiteAuth\.xml)$/', $name) || $body === '' || strlen($body) > 5000) {
                flash('Use the exact file name from Google (google….html) or Bing (BingSiteAuth.xml) and paste its contents.', 'err'); go('tab=seo');
            }
            qa_update('settings', function (array $s) use ($name, $body) { $s['verifyFiles'][$name] = $body; return $s; });
            flash("Added — it is now online at /$name. Go back to Google/Bing and press Verify."); go('tab=seo');

        case 'seo_verify_delete':
            $name = (string)($_POST['file'] ?? '');
            qa_update('settings', function (array $s) use ($name) { unset($s['verifyFiles'][$name]); return $s; });
            flash('Verification file removed.'); go('tab=seo');

        case 'oanda_settings':
            if (!is_owner()) { flash('Only the owner can change this.', 'err'); go('tab=members'); }
            if (!empty($_POST['remove'])) {
                qa_update('settings', function (array $st) { $st['oandaToken'] = ''; $st['oandaAccount'] = ''; return $st; });
                flash('OANDA token removed. The Gold Bank chart uses the free sources again.'); go('tab=members#oanda');
            }
            $env = ($_POST['oandaEnv'] ?? '') === 'live' ? 'live' : 'practice';
            $tok = preg_replace('/[^A-Za-z0-9\-]/', '', (string)($_POST['oandaToken'] ?? ''));
            $tok = $tok !== '' ? $tok : (string)qa_settings()['oandaToken'];
            if ($tok === '') { flash('Paste your OANDA API token first.', 'err'); go('tab=members#oanda'); }
            $err = '';
            $j = qa_oanda_get('/v3/accounts', $err, $tok, $env);
            $acc = (string)($j['accounts'][0]['id'] ?? '');
            if ($acc === '') { flash('OANDA did not accept this token (' . ($err ?: 'no account found') . '). Check the token and whether it is a Demo (practice) or Live account.', 'err'); go('tab=members#oanda'); }
            qa_update('settings', function (array $st) use ($tok, $env, $acc) { $st['oandaToken'] = $tok; $st['oandaEnv'] = $env; $st['oandaAccount'] = $acc; return $st; });
            foreach (glob(qa_data_dir() . '/candles-*.json') ?: [] as $f) @unlink($f);   // redraw the charts from OANDA straight away
            $px = qa_oanda_get('/v3/accounts/' . rawurlencode($acc) . '/pricing?instruments=XAU_USD');
            $gold = $px['prices'][0]['bids'][0]['price'] ?? null;
            flash('OANDA connected (' . ($env === 'live' ? 'live' : 'demo') . ' account). ' . ($gold ? 'Gold right now: ' . $gold . '. ' : '') . 'The Gold Bank chart now shows OANDA prices for gold, silver and currency pairs.');
            go('tab=members#oanda');

        case 'club_settings':
            $link = qa_text($_POST['clubWhatsapp'] ?? '', 300);
            if ($link !== '' && !preg_match('#^https://(chat\.whatsapp\.com|wa\.me|whatsapp\.com)/#i', $link)) { flash('Please paste a WhatsApp invite link (it starts with https://chat.whatsapp.com/).', 'err'); go('tab=members'); }
            $qk = preg_replace('/[^A-Za-z0-9]/', '', (string)($_POST['quotesKey'] ?? ''));
            $mk = preg_replace('/[^A-Za-z0-9]/', '', (string)($_POST['metalsKey'] ?? ''));
            $oldMk = (string)(qa_settings()['metalsKey'] ?? '');
            qa_update('settings', function (array $s) use ($link, $qk, $mk) { $s['clubWhatsapp'] = $link; $s['quotesKey'] = $qk; $s['metalsKey'] = $mk; return $s; });
            @unlink(qa_data_dir() . '/quotes-cache.json');
            $gbMsg = '';
            if ($mk !== '' && $mk !== $oldMk && function_exists('curl_init')) {
                // Check the new Twelve Data key once with gold and oil, so you know straight away if the Gold Bank chart will work.
                $res = [];
                foreach (['Gold' => 'XAU/USD', 'Oil' => 'WTI/USD'] as $nm => $tdSym) {
                    $ch = curl_init('https://api.twelvedata.com/time_series?symbol=' . rawurlencode($tdSym) . '&interval=15min&outputsize=2&apikey=' . rawurlencode($mk));
                    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8]);
                    $j = json_decode((string)curl_exec($ch), true);
                    $res[$nm] = is_array($j) && ($j['status'] ?? '') === 'ok' ? 'ok' : (string)($j['message'] ?? 'no answer');
                }
                if ($res['Gold'] === 'ok') $gbMsg = ' Twelve Data key works: the Gold Bank chart now also shows all currencies and shares.';
                else { flash('Saved, but the Twelve Data key did not work: ' . mb_substr($res['Gold'], 0, 200) . ' Please copy the key again from twelvedata.com → API Keys.', 'err'); go('tab=members'); }
            }
            flash('Saved. New members will receive the WhatsApp link automatically.' . $gbMsg); go('tab=members');
        case 'forecast_set':
            $all = [];
            foreach (qa_forecast_list() as $k => $_) {
                $in = (array)($_POST['fc'][$k] ?? []);
                $dir = in_array($in['dir'] ?? '', ['up', 'down', 'side'], true) ? $in['dir'] : '';
                $num = fn($v) => mb_substr(trim(preg_replace('/[^0-9.,\-\s$kKmM]/u', '', (string)$v)), 0, 20);
                $all[$k] = ['dir' => $dir, 'low' => $num($in['low'] ?? ''), 'high' => $num($in['high'] ?? ''), 'target' => $num($in['target'] ?? ''), 'note' => qa_text($in['note'] ?? '', 220)];
            }
            qa_update('settings', function (array $s) use ($all) { $s['forecasts'] = $all; $s['forecastsAt'] = date('Y-m-d'); return $s; });
            flash('Forecast saved. It shows at the end of the stock page within 5 minutes.');
            go('tab=members#forecast');
        case 'news_set':
            $lines = [];
            foreach (preg_split('/\R/', (string)($_POST['newsLines'] ?? '')) as $row) {
                $parts = array_map('trim', explode('|', $row, 2));
                $t = qa_text($parts[0] ?? '', 160);
                if ($t === '') continue;
                $u = $parts[1] ?? '';
                if ($u !== '' && !preg_match('#^(https://|/)#i', $u)) $u = '';
                $lines[] = ['t' => $t, 'u' => mb_substr($u, 0, 300)];
                if (count($lines) >= 20) break;
            }
            qa_update('settings', function (array $s) use ($lines) { $s['newsLines'] = $lines; return $s; });
            @unlink(qa_data_dir() . '/news-cache.json');
            flash($lines ? count($lines) . ' headline(s) saved. They scroll in the news bar on the stock page within 2 minutes.' : 'Your headlines were removed.');
            go('tab=members#news');
        case 'arrows_set':
            $set = [];
            if (empty($_POST['clear'])) foreach (qa_arrow_list() as $sym => $_) {
                $v = (string)($_POST['arrow'][$sym] ?? '');
                if ($v === 'up' || $v === 'down') $set[$sym] = $v;
            }
            qa_update('settings', function (array $s) use ($set) { $s['arrows'] = $set; $s['arrowsDay'] = $set ? qa_arrow_today() : ''; return $s; });
            flash($set ? 'Arrows saved. They show on the stock page within a minute and clear themselves at midnight (UK time).' : 'All hand-set arrows removed.');
            go('tab=members#arrows');
        case 'live_settings':
            $room = preg_replace('/[^a-z0-9-]/', '', strtolower((string)($_POST['liveRoom'] ?? ''))) ?: 'trading-room';
            $title = qa_text($_POST['liveTitle'] ?? '', 120) ?: 'Live trading session';
            $next = preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', (string)($_POST['liveNext'] ?? '')) ? (string)$_POST['liveNext'] : '';
            $mode = ($_POST['liveMode'] ?? '') === 'meeting' ? 'meeting' : 'show';
            $cap = max(2, min(300, (int)($_POST['liveCap'] ?? 30)));   // above ~10 people use the Cloudflare SFU
            $turnUrl = trim((string)($_POST['turnUrl'] ?? ''));
            $turnBad = array_filter(array_map('trim', explode(',', $turnUrl)), function ($u) { return $u !== '' && !preg_match('#^turns?:[A-Za-z0-9.\-]+(:\d+)?(\?transport=(udp|tcp))?$#', $u); });
            if ($turnBad) { flash('The TURN address should look like turn:turn.example.com:3478 or turns:turn.example.com:443?transport=tcp.', 'err'); go('tab=live'); }
            $turnUser = qa_text($_POST['turnUser'] ?? '', 120);
            $turnPass = (string)($_POST['turnPass'] ?? '');
            qa_update('settings', function (array $st) use ($room, $title, $next, $mode, $cap, $turnUrl, $turnUser, $turnPass) {
                $st['liveRoom'] = $room; $st['liveTitle'] = $title; $st['liveNext'] = $next; $st['liveOn'] = !empty($_POST['liveOn']);
                $st['liveMode'] = $mode; $st['liveCap'] = $cap; $st['turnUrl'] = $turnUrl; $st['turnUser'] = $turnUser;
                if ($turnPass !== '') $st['turnPass'] = mb_substr($turnPass, 0, 200);
                if ($turnUrl === '') { $st['turnUser'] = ''; $st['turnPass'] = ''; }
                foreach (['jaasAppId', 'jaasKeyId', 'jaasPrivateKey'] as $old) unset($st[$old]);
                return $st;
            });
            flash('Live room saved.'); go('tab=live');
        case 'live_tv':
            $url = trim((string)($_POST['tvChartUrl'] ?? ''));
            if ($url !== '' && !preg_match('#^https://(www\.|[a-z]{2}\.)?tradingview\.com/(chart|u|x|ideas|script)/[A-Za-z0-9_./\-]+/?(\?[A-Za-z0-9_=&.\-]*)?$#', $url)) {
                flash('Please paste a TradingView link, e.g. https://www.tradingview.com/chart/AbC123xy/ (your shared layout) or https://www.tradingview.com/u/YourName/ (your profile). Never paste your password.', 'err'); go('tab=live');
            }
            qa_update('settings', function (array $st) use ($url) { $st['tvChartUrl'] = $url; return $st; });
            flash($url !== '' ? 'Saved. The “Open my live chart on TradingView” button now shows under the chart on /stock-exchange.' : 'TradingView link removed.'); go('tab=live');
        case 'live_screen_ctl':
            $op = (string)($_POST['op'] ?? '');
            $msgs = ['start' => 'Broadcasting is on. The screen computer starts sharing within about 20 seconds (it must be switched on with the screen-computer link open).',
                'stop' => 'Broadcasting stopped. Members see the normal chart. The screen computer waits until you press Start.',
                'pause' => 'Paused: members see “Paused for a moment”.', 'resume' => 'Resumed: members see your screen again.',
                'restart' => 'Restarting: everyone reconnects within a few seconds.'];
            if (!isset($msgs[$op])) go('tab=screen');
            qa_update('settings', function (array $st) use ($op) {
                if ($op === 'start') { $st['screenOff'] = false; $st['screenPaused'] = false; }
                if ($op === 'stop') { $st['screenOff'] = true; $st['screenPaused'] = false; }
                if ($op === 'pause') $st['screenPaused'] = true;
                if ($op === 'resume') $st['screenPaused'] = false;
                if ($op === 'restart') $st['screenRestartAt'] = time();
                return $st;
            });
            if ($op === 'stop') { qa_update(SC_STORE, fn(array $r) => sc_fresh()); sc_end_session('stopped in the admin'); }
            sc_log($op, ucfirst($op) . ' pressed in the admin by ' . (is_owner() ? 'the owner' : (string)(current_member()['name'] ?? 'a team member')) . '.');
            flash($msgs[$op]); go('tab=screen#broadcast');
        case 'live_dest_add':
            $name = qa_text($_POST['name'] ?? '', 80);
            $kind = ($_POST['kind'] ?? '') === 'site' ? 'site' : 'page';
            $where = trim((string)($_POST['where'] ?? ''));
            $access = ($_POST['access'] ?? '') === 'everyone' ? 'everyone' : 'members';
            $chart = strtoupper(trim((string)($_POST['chart'] ?? '')));
            if (!preg_match('/^[A-Z0-9_]{1,20}:[A-Z0-9_.!-]{1,20}$/', $chart)) $chart = 'OANDA:XAUUSD';
            if (mb_strlen($name) < 2) { flash('Please give the destination a name, e.g. “Blog sidebar” or “My second website”.', 'err'); go('tab=screen#broadcast'); }
            if ($kind === 'site') {
                $host = strtolower((string)parse_url($where, PHP_URL_HOST));
                if (!preg_match('#^https://#i', $where) || !preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $host)) { flash('Please enter the other website’s address, starting with https://, e.g. https://www.my-other-site.com', 'err'); go('tab=screen#broadcast'); }
                $where = 'https://' . $host;
            } else {
                $where = '/' . trim((string)preg_replace('#^https?://[^/]+#i', '', $where), '/');
                if (!preg_match('#^/[a-z0-9/_-]*$#', $where)) { flash('Please enter the page of this website, e.g. /blog or /live.', 'err'); go('tab=screen#broadcast'); }
            }
            qa_update('settings', function (array $st) use ($name, $kind, $where, $access, $chart) {
                $l = (array)($st['screenDests'] ?? []);
                $l[] = ['id' => bin2hex(random_bytes(4)), 'name' => $name, 'kind' => $kind, 'where' => $where, 'access' => $access, 'chart' => $chart, 'on' => true, 'added' => time()];
                $st['screenDests'] = array_slice($l, 0, 30);
                return $st;
            });
            sc_log('destination', 'Destination added: ' . $name . ' (' . $where . ').');
            flash('Destination added. Copy its embed code from the list and paste it into that page.'); go('tab=screen#broadcast');
        case 'live_dest_toggle':
        case 'live_dest_delete':
            $did = preg_replace('/[^a-z0-9]/', '', (string)($_POST['dest'] ?? ''));
            $del = $do === 'live_dest_delete';
            qa_update('settings', function (array $st) use ($did, $del) {
                $l = (array)($st['screenDests'] ?? []);
                foreach ($l as $k => $d) if (($d['id'] ?? '') === $did) { if ($del) unset($l[$k]); else $l[$k]['on'] = empty($d['on']); }
                $st['screenDests'] = array_values($l);
                return $st;
            });
            flash($del ? 'Destination removed.' : 'Destination updated.'); go('tab=screen#broadcast');
        case 'live_turn_vps':
            // Own TURN server on the VPS (owner only: the setup command holds the shared secret).
            if (!is_owner()) { flash('Only the owner can set up the TURN server.', 'err'); go('tab=live#turn-vps'); }
            $op = (string)($_POST['op'] ?? 'save');
            if ($op === 'remove') {
                qa_update('settings', function (array $st) { $st['turnHost'] = ''; $st['turnSecret'] = ''; return $st; });
                flash('Your own TURN server is removed from the website. (coturn keeps running on the VPS until you stop it there.)'); go('tab=live#turn-vps');
            }
            $cur = qa_settings();
            $host = strtolower(trim((string)($_POST['turnHost'] ?? $cur['turnHost'])));
            if (!filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && !preg_match('/^(?=.{4,200}$)([a-z0-9-]+\.)+[a-z]{2,}$/', $host)) {
                flash('Please enter the VPS address: its IPv4 address from Hostinger (e.g. 82.25.10.123) or a domain pointing to it (e.g. turn.qalbeabbas.com).', 'err'); go('tab=live#turn-vps');
            }
            $newSecret = $op === 'newsecret' || (string)$cur['turnSecret'] === '';   // keep the secret the VPS already has
            qa_update('settings', function (array $st) use ($host, $newSecret) { $st['turnHost'] = $host; if ($newSecret) $st['turnSecret'] = bin2hex(random_bytes(24)); return $st; });
            flash($newSecret ? 'Saved. Now copy the setup command below, run it on the VPS, then press “Test”.' . ($op === 'newsecret' ? ' (New secret: run the new command on the VPS, the old one stops working.)' : '') : 'VPS address saved.');
            go('tab=live#turn-vps');
        case 'live_yt':
            // Big sessions on YouTube Live, shown inside the live room.
            $op = (string)($_POST['op'] ?? 'save');
            if ($op === 'off') { qa_update('settings', function (array $st) { $st['ytLive'] = false; return $st; }); flash('YouTube Live is off: the live room is a video call again.'); go('tab=live#yt'); }
            $id = qa_yt_parse((string)($_POST['ytChannel'] ?? qa_settings()['ytChannel']));
            if ($id === '') { flash('Please paste your YouTube channel ID (starts with UC…, from studio.youtube.com → Settings → Channel → Advanced settings) or the link of your live video.', 'err'); go('tab=live#yt'); }
            qa_update('settings', function (array $st) use ($id) { $st['ytChannel'] = $id; $st['ytLive'] = true; return $st; });
            flash('YouTube Live is on: people who join the live room watch your YouTube Live there, with the chat, hands and reactions of the room. Go live in YouTube Studio to start.'); go('tab=live#yt');
        case 'live_sfu':
            // Cloudflare Realtime SFU for the live room (owner only: holds the app secret).
            if (!is_owner()) { flash('Only the owner can set up the video server.', 'err'); go('tab=live#sfu'); }
            $op = (string)($_POST['op'] ?? 'save');
            if ($op === 'on' || $op === 'off') {
                if ($op === 'on' && ((string)qa_settings()['sfuAppId'] === '' || (string)qa_settings()['sfuSecret'] === '')) { flash('Connect the Cloudflare SFU app first.', 'err'); go('tab=live#sfu'); }
                qa_update('settings', function (array $st) use ($op) { $st['sfuOn'] = $op === 'on'; return $st; });
                flash($op === 'on' ? 'The live room now uses the Cloudflare SFU. People who are in the room now get it after they rejoin.' : 'The live room connects people directly again (good for small meetings).'); go('tab=live#sfu');
            }
            if ($op === 'remove') {
                qa_update('settings', function (array $st) { $st['sfuAppId'] = ''; $st['sfuSecret'] = ''; $st['sfuOn'] = false; return $st; });
                flash('Cloudflare SFU removed.'); go('tab=live#sfu');
            }
            $cur = qa_settings();
            $aid = trim((string)($_POST['sfuAppId'] ?? ''));
            $sec = trim((string)($_POST['sfuSecret'] ?? '')) ?: (string)$cur['sfuSecret'];
            if (!preg_match('/^[A-Za-z0-9_-]{8,80}$/', $aid)) { flash('Please paste the App ID from Cloudflare (Realtime → Serverless SFU → your app).', 'err'); go('tab=live#sfu'); }
            if (!preg_match('/^[A-Za-z0-9_\-.~+\/=]{16,300}$/', $sec)) { flash('Please paste the App Secret that Cloudflare showed when you created the app.', 'err'); go('tab=live#sfu'); }
            $j = qa_sfu_call('POST', 'sessions/new', null, $code, $aid, $sec);   // a test session (it expires by itself)
            if (!$j || empty($j['sessionId'])) { flash('Cloudflare did not accept this app (answer ' . (int)$code . ($j && !empty($j['errorDescription']) ? ': ' . mb_substr((string)$j['errorDescription'], 0, 120) : '') . '). Check the App ID and App Secret.', 'err'); go('tab=live#sfu'); }
            qa_update('settings', function (array $st) use ($aid, $sec) { $st['sfuAppId'] = $aid; $st['sfuSecret'] = $sec; $st['sfuOn'] = true; return $st; });
            flash('Cloudflare SFU connected and switched on. The live room now sends each speaker once to Cloudflare, which sends it to everyone (100+ people).'); go('tab=live#sfu');
        case 'live_turn_cf':
            // Cloudflare Realtime TURN (no VPS needed). Owner only: it holds a secret.
            if (!is_owner()) { flash('Only the owner can set up the TURN relay.', 'err'); go('tab=live#turn-cf'); }
            if (($_POST['op'] ?? '') === 'remove') {
                qa_update('settings', function (array $st) { $st['cfTurnId'] = ''; $st['cfTurnToken'] = ''; return $st; });
                @unlink(qa_data_dir() . '/cf-turn.json');
                flash('Cloudflare TURN removed from the website.'); go('tab=live#turn-cf');
            }
            $cur = qa_settings();
            $id = trim((string)($_POST['cfTurnId'] ?? ''));
            $tok = trim((string)($_POST['cfTurnToken'] ?? '')) ?: (string)$cur['cfTurnToken'];   // empty = keep the saved secret
            if (!preg_match('/^[A-Za-z0-9_-]{8,80}$/', $id)) { flash('Please paste the TURN key ID from Cloudflare (Realtime → TURN Server → your key).', 'err'); go('tab=live#turn-cf'); }
            if (!preg_match('/^[A-Za-z0-9_\-.~+\/=]{16,300}$/', $tok)) { flash('Please paste the TURN key secret (API token) that Cloudflare showed when you created the key.', 'err'); go('tab=live#turn-cf'); }
            $err = null; $ice = qa_turn_cf(true, $err, $id, $tok);
            if (!$ice) { flash('Cloudflare did not accept this key: ' . ($err ?: 'no answer') . '. Check the key ID and the secret, or create a new TURN key.', 'err'); go('tab=live#turn-cf'); }
            qa_update('settings', function (array $st) use ($id, $tok) { $st['cfTurnId'] = $id; $st['cfTurnToken'] = $tok; return $st; });
            flash('Cloudflare TURN connected. Press “Test in this browser” to check a real relay connection.'); go('tab=live#turn-cf');
        case 'live_turn_check':
            // Can the website reach the TURN server's port 3478 (TCP)? A quick sign that coturn runs and the firewall is open.
            $h = (string)qa_settings()['turnHost'];
            if ($h === '') { flash('Add the VPS address first.', 'err'); go('tab=live#turn-vps'); }
            $t0 = microtime(true); $fp = @fsockopen($h, 3478, $errno, $errstr, 5);
            if ($fp) { fclose($fp); flash('The TURN server answers on ' . $h . ':3478 (' . round((microtime(true) - $t0) * 1000) . ' ms). Press “Test in this browser” for the full check.'); }
            else flash('No answer from ' . $h . ':3478. Check that the setup command finished with “TURN server is running.” and that ports 3478 (TCP + UDP) and 49160–49999 (UDP) are open in Hostinger → VPS → Firewall.', 'err');
            go('tab=live#turn-vps');
        case 'live_screen_revoke':
            qa_update('settings', function (array $st) { $st['screenKeyVer'] = (int)($st['screenKeyVer'] ?? 1) + 1; return $st; });
            qa_update('myscreen', fn(array $r) => ['peers' => [], 'msgs' => [], 'seq' => 0, 'ended' => true, 'started' => time()]);
            flash('All screen-computer links and setup commands are cancelled and the live screen is stopped. Copy a new link to start again.'); go('tab=screen');
        case 'live_status':
            $on = ($_POST['on'] ?? '') === '1';
            qa_update('settings', function (array $st) use ($on) { $st['liveOn'] = $on; return $st; });
            if ($on) lr_alert_later();   // email the people who asked (at most once per 12 hours)
            flash($on ? 'The website now shows “We\'re live now”. Open the room as host to start.' : 'The “We\'re live now” badge is off.'); go('tab=live');
        case 'live_joinmail':
            $on = ($_POST['on'] ?? '') === '1';
            qa_update('settings', function (array $st) use ($on) { $st['liveJoinMail'] = $on; return $st; });
            flash($on ? 'You get an email when someone joins the live room (or waits to be let in).' : 'Join emails are off.'); go('tab=live');
        case 'live_alert_now':
            lr_alert_later(true);
            flash('The “We\'re live now” email is being sent to everyone who is subscribed.'); go('tab=live#live-people');
        case 'live_wait':
            $on = ($_POST['on'] ?? '') === '1';
            qa_update('settings', function (array $st) use ($on) { $st['liveWait'] = $on; return $st; });
            if (!$on) qa_update(lr_store(), function (array $room) { foreach ((array)($room['wait'] ?? []) as $wid => $w) if (($w['st'] ?? '') === '') $room['wait'][$wid]['st'] = 'ok'; return $room; });   // nobody stays stuck waiting
            flash($on ? 'Waiting room on: new viewers wait until you, a moderator or the admin lets them in.' : 'Waiting room off: viewers join straight away (anyone still waiting was let in).'); go('tab=live#live-mods');
        case 'live_mod_add':
            $mname = trim(preg_replace('/[<>]/', '', qa_text($_POST['name'] ?? '', 40)));
            $memail = trim(qa_text($_POST['email'] ?? '', 120));
            if (mb_strlen($mname) < 2) { flash('Please enter the moderator’s name.', 'err'); go('tab=live#live-mods'); }
            if ($memail !== '' && !filter_var($memail, FILTER_VALIDATE_EMAIL)) { flash('That email address doesn’t look right. Leave it empty or fix it.', 'err'); go('tab=live#live-mods'); }
            if ($memail !== '' && lr_mod_by_email($memail)) { flash('A moderator with this email is already in the list.', 'err'); go('tab=live#live-mods'); }
            $tooMany = false;
            qa_update('live-mods', function (array $list) use ($mname, $memail, &$tooMany) {
                $list = array_values(array_filter($list, 'is_array'));
                if (count($list) >= 30) { $tooMany = true; return $list; }
                $list[] = ['id' => qa_id(), 'name' => $mname, 'email' => $memail, 'key' => bin2hex(random_bytes(16)), 'added' => time()];
                return $list;
            });
            $tooMany ? flash('You can have up to 30 moderators. Remove one first.', 'err') : flash($mname . ' added as a moderator. ' . ($memail !== '' ? 'They can join at /live with ' . $memail . ' (a code is emailed to them the first time on each device), or with their link below.' : 'Copy their link below and send it to them privately.'));
            go('tab=live#live-mods');
        case 'live_mod_delete':
        case 'live_mod_newkey':
            $mid = (string)($_POST['mid'] ?? ''); $old = null;
            qa_update('live-mods', function (array $list) use ($mid, $do, &$old) {
                foreach ($list as $i => $m) if (is_array($m) && ($m['id'] ?? '') === $mid) {
                    $old = $m;
                    if ($do === 'live_mod_delete') unset($list[$i]); else { $list[$i]['key'] = bin2hex(random_bytes(16)); unset($list[$i]['code'], $list[$i]['codeExp'], $list[$i]['codeTries'], $list[$i]['codeSent']); }   // old link, codes and remembered devices stop working
                }
                return array_values($list);
            });
            if (!$old) go('tab=live#live-mods');
            // Their old link stops working; if they are in the room now, they become an ordinary viewer straight away.
            qa_update(lr_store(), function (array $room) {
                $keys = array_column(lr_mods(), 'key');
                foreach ((array)($room['peers'] ?? []) as $pid => $p) if (!empty($p['mod']) && !in_array($p['modKey'] ?? '', $keys, true)) {
                    $room['peers'][$pid]['mod'] = false;
                    $room['peers'][$pid]['name'] = preg_replace('/ \(Moderator\)$/', '', (string)$p['name']);
                    lr_push($room, 'admin', '*', 'state', null);
                }
                return $room;
            });
            flash($do === 'live_mod_delete' ? $old['name'] . ' is no longer a moderator. Their link has stopped working.' : 'New link made for ' . $old['name'] . '. The old link has stopped working: send them the new one.');
            go('tab=live#live-mods');
        case 'live_person_delete':
            $k = mb_strtolower(trim((string)($_POST['email'] ?? '')));
            qa_update('live-subs', function (array $d) use ($k) { unset($d['people'][$k]); return $d; }, ['people' => [], 'lastSent' => 0]);
            flash('Removed from the list.'); go('tab=live#live-people');
        case 'live_op':
            $op = (string)($_POST['op'] ?? '');
            $target = preg_replace('/[^a-f0-9]/', '', (string)($_POST['target'] ?? ''));
            if (!in_array($op, ['mute', 'muteAll', 'camOff', 'lowerHand', 'lowerAll', 'speaker', 'viewer', 'kick', 'lock', 'unlock', 'end', 'admit', 'deny', 'admitAll'], true)) go('tab=live');
            $err = null;
            qa_update(lr_store(), function (array $room) use (&$err, $op, $target) {
                if (!isset($room['peers'])) { $err = 'Nobody is in the room.'; return $room; }
                lr_sweep($room);
                $err = lr_host_op($room, 'admin', $op, $target);
                return $room;
            });
            lr_flush();
            if ($op === 'end' && !$err) qa_update('settings', function (array $st) { $st['liveOn'] = false; return $st; });
            $done = ['mute' => 'Muted.', 'muteAll' => 'Everyone was muted.', 'camOff' => 'Their camera was turned off.', 'lowerHand' => 'Hand lowered.', 'lowerAll' => 'All hands lowered.',
                'speaker' => 'Invited to speak: they can now turn on their camera and microphone.', 'viewer' => 'They are a viewer again.', 'kick' => 'Removed from the room.',
                'lock' => 'Room locked: nobody new can join (the host link still works).', 'unlock' => 'Room unlocked.', 'end' => 'Session ended for everyone.',
                'admit' => 'Let in: they join the room within a few seconds.', 'deny' => 'Turned away: they were told they can’t join this time.', 'admitAll' => 'Everyone waiting was let in.'];
            $err ? flash($err, 'err') : flash($done[$op]);
            go('tab=live');
        case 'live_schedule_add':
            $at = (string)($_POST['at'] ?? '');
            $ts = lr_ts($at);
            $title = qa_text($_POST['title'] ?? '', 120);
            $note = qa_text($_POST['note'] ?? '', 300);
            if (!$ts) { flash('Please choose the date and time of the session.', 'err'); go('tab=live'); }
            if ($ts < time() - 3600) { flash('That time is in the past. Please choose a future date and time.', 'err'); go('tab=live'); }
            if (mb_strlen($title) < 3) { flash('Please give the session a title, e.g. “Gold & oil: weekly outlook”.', 'err'); go('tab=live'); }
            qa_update('settings', function (array $st) use ($at, $title, $note) {
                $list = (array)($st['liveSchedule'] ?? []);
                $list[] = ['id' => qa_id(), 'at' => $at, 'title' => $title, 'note' => $note];
                // keep only sessions from the last 2 days onward
                $list = array_values(array_filter($list, fn($r) => (lr_ts((string)$r['at']) ?? 0) > time() - 2 * 86400));
                usort($list, fn($a, $b) => strcmp($a['at'], $b['at']));
                $st['liveSchedule'] = array_slice($list, 0, 50);
                return $st;
            });
            flash('Session added. It shows on the website as the next live session.'); go('tab=live');
        case 'live_schedule_delete':
            $sid = preg_replace('/[^a-z0-9]/', '', (string)($_POST['sid'] ?? ''));
            qa_update('settings', function (array $st) use ($sid) {
                if ($sid === 'next') { $st['liveNext'] = ''; return $st; }
                $st['liveSchedule'] = array_values(array_filter((array)($st['liveSchedule'] ?? []), fn($r) => ($r['id'] ?? '') !== $sid));
                return $st;
            });
            flash('Session removed from the schedule.'); go('tab=live');
        case 'live_history_delete':
            qa_update('live-sessions', fn(array $list) => array_values(array_filter($list, fn($x) => ($x['id'] ?? '') !== $id)));
            flash('Session deleted from the history.'); go('tab=live');
        case 'member_update':
            qa_patch('members', $id, function (array $m) {
                if (isset($_POST['joined'])) $m['joinedGroup'] = $_POST['joined'] === '1';
                if (isset($_POST['status']) && in_array($_POST['status'], ['pending', 'active', 'cancelled'], true)) $m['status'] = $_POST['status'];
                return $m;
            });
            flash('Member updated.'); go('tab=members');
        case 'member_add':
            $name = qa_text($_POST['name'] ?? '', 80);
            $email = strtolower(trim((string)($_POST['email'] ?? '')));
            $planKey = isset(QA_CLUB_PLANS[$_POST['plan'] ?? '']) ? (string)$_POST['plan'] : 'basic';
            if (mb_strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL)) { flash('Please enter a name and a valid email.', 'err'); go('tab=members#add-member'); }
            foreach (qa_read('members') as $x) if (strtolower((string)$x['email']) === $email && ($x['status'] ?? '') === 'active') { flash('This email already has an active membership (' . $x['memberId'] . '). Change its plan in the list below.', 'err'); go('tab=members'); }
            $plan = QA_CLUB_PLANS[$planKey]; $memberId = qa_member_id();
            qa_insert('members', ['id' => qa_id(), 'memberId' => $memberId, 'ref' => 'MANUAL-' . $memberId, 'createdAt' => qa_now(), 'status' => 'active', 'activatedAt' => qa_now(),
                'name' => $name, 'email' => $email, 'whatsapp' => qa_text($_POST['whatsapp'] ?? '', 30), 'country' => '', 'city' => '', 'experience' => '', 'markets' => [], 'goal' => '',
                'plan' => $plan['name'], 'planKey' => $planKey, 'signals' => $plan['signals'], 'gateway' => 'manual', 'addedBy' => 'admin']);
            if (!empty($_POST['send'])) {
                qa_mail($email, "Your Qalb-E-Abbas Stock Market Club login ($memberId)",
                    "Hi " . explode(' ', $name)[0] . ",\n\nYour Stock Market Club membership is active ({$plan['name']} plan).\n\n"
                    . "To open your markets on the live chart, go to " . QA_SITE . "/stock-exchange, press \"Member sign in\" under the chart and enter:\n\n"
                    . "Member ID: $memberId\nEmail: $email\n\nQalb-E-Abbas\n" . QA_SITE . "\n", qa_settings()['notifyEmail'] ?: QA_ADMIN_EMAIL);
            }
            flash("Member added: $memberId ({$plan['name']}). They sign in on the stock page with this Member ID and $email." . (!empty($_POST['send']) ? ' Login details emailed.' : ''));
            go('tab=members');
        case 'member_plan':
            $planKey = isset(QA_CLUB_PLANS[$_POST['plan'] ?? '']) ? (string)$_POST['plan'] : '';
            if ($planKey === '') go('tab=members');
            qa_patch('members', $id, function (array $m) use ($planKey) { $p = QA_CLUB_PLANS[$planKey]; $m['planKey'] = $planKey; $m['plan'] = $p['name']; $m['signals'] = $p['signals']; return $m; });
            flash('Plan changed to ' . QA_CLUB_PLANS[$planKey]['name'] . '. The member sees the new markets next time they open the stock page.'); go('tab=members');
        case 'member_resend':
            $m = qa_find('members', $id);
            $link = trim((string)qa_settings()['clubWhatsapp']);
            if ($m && $link !== '' && ($m['status'] ?? '') === 'active') {
                qa_mail($m['email'], "Your Stock Market Club WhatsApp link ({$m['memberId']})", "Hi " . explode(' ', trim($m['name']))[0] . ",\n\nHere is the link to join the Qalb-E-Abbas Stock Market Club WhatsApp group:\n$link\n\nPlease join with the number you gave us ({$m['whatsapp']}).\n\nQalb-E-Abbas\n" . QA_SITE . "\n", qa_settings()['notifyEmail'] ?: QA_ADMIN_EMAIL);
                flash('WhatsApp link emailed to ' . $m['email'] . '.');
            } else flash('Save the WhatsApp group link first, and make sure the member is active.', 'err');
            go('tab=members');
        case 'ft_save':
            $kind = in_array($_POST['kind'] ?? '', ['tool', 'supplier'], true) ? (string)$_POST['kind'] : 'prompt';
            $fid = preg_replace('/[^a-f0-9]/', '', (string)($_POST['fid'] ?? ''));
            $title = qa_text($_POST['title'] ?? '', 120);
            $text = trim(str_replace("\r\n", "\n", (string)($_POST['text'] ?? '')));
            $text = mb_substr(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? '', 0, 8000);
            $url = qa_text($_POST['url'] ?? '', 500);
            if ($url !== '' && !preg_match('#^(https?://|/)#i', $url)) {
                if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $url) && !preg_match('#^[a-z0-9.-]+\.[a-z]{2,}(:\d+)?(/|$)#i', $url)) $url = 'bad';   // javascript:, data: …: not allowed
                else $url = 'https://' . ltrim($url, '/');
            }
            if ($url !== '' && !preg_match('#^(https?://[^\s"<>]+|/[^\s"<>]*)$#i', $url)) { flash('That link doesn\'t look right. Use a full address like https://example.com', 'err'); go('tab=freetools&item=' . ($fid ?: 'new&kind=' . $kind)); }
            require_once QA_ROOT . '/api/_freetools.php';
            $country = (string)($_POST['country'] ?? '');
            if ($kind === 'supplier' && !isset(FT_COUNTRIES[$country])) { flash('Please choose the supplier’s country.', 'err'); go('tab=freetools&item=' . ($fid ?: 'new') . '&kind=supplier'); }
            if ($kind === 'supplier' && !preg_match('#^https?://#i', $url) && $url !== '') { flash('Please use the supplier’s full website address, e.g. https://example.co.uk', 'err'); go('tab=freetools&item=' . ($fid ?: 'new') . '&kind=supplier'); }
            if (mb_strlen($title) < 2 || ($kind === 'prompt' && mb_strlen($text) < 5) || ($kind !== 'prompt' && $url === '')) {
                flash($kind === 'prompt' ? 'Please write a title and the prompt.' : ($kind === 'supplier' ? 'Please write the supplier’s name and website.' : 'Please write the tool name and its link.'), 'err');
                go('tab=freetools&item=' . ($fid ?: 'new&kind=' . $kind));
            }
            require_once QA_ROOT . '/api/_freetools.php';
            $cat = qa_text($_POST['category'] ?? '', 40); $sub = ''; $ai = [];
            if ($kind === 'prompt') {
                // Prompts Valley: a category › topic from the fixed list, or "Other" with an own category name.
                $topic = (string)($_POST['topic'] ?? '');
                if ($topic !== '' && $topic !== 'other') {
                    [$tc, $ts] = array_pad(explode('|', $topic, 2), 2, '');
                    if (isset(FT_CATS[$tc]) && ($ts === '' || in_array($ts, FT_CATS[$tc], true))) { $cat = $tc; $sub = $ts; }
                }
                $ai = array_values(array_intersect(FT_AI, array_map('strval', (array)($_POST['ai'] ?? []))));
            }
            // Supplier logo (optional): a new upload replaces the old one; "Remove logo" clears it.
            $logo = null;
            if ($kind === 'supplier' && ($lf = $_FILES['logo'] ?? null) && ($lf['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                if ($lf['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($lf['tmp_name']) || $lf['size'] > 5 * 1024 * 1024 || !($logo = blog_store_image($lf['tmp_name']))) {
                    flash('The logo could not be uploaded. Use a JPG, PNG or WebP image under 5 MB.', 'err'); go('tab=freetools&item=' . ($fid ?: 'new') . '&kind=supplier');
                }
            } elseif (!empty($_POST['logoRemove'])) $logo = '';
            $row = [];
            if ($logo !== null) $row['logo'] = $logo;   // null = keep the logo it has
            $row += ['kind' => $kind, 'title' => $title, 'category' => $cat, 'sub' => $sub, 'ai' => $ai, 'country' => $kind === 'supplier' ? $country : '', 'text' => $text, 'url' => $kind !== 'prompt' ? $url : '', 'live' => !empty($_POST['live']), 'updatedAt' => qa_now()];
            qa_update('free-tools', function (array $d) use ($row, $fid) {
                $list = array_values(array_filter((array)($d['items'] ?? []), 'is_array'));
                $found = false;
                foreach ($list as $i => $x) if ($fid !== '' && ($x['id'] ?? '') === $fid) { $list[$i] = $row + $x; $found = true; }
                if (!$found) array_unshift($list, $row + ['id' => qa_id(), 'createdAt' => qa_now(), 'logo' => '']);
                $d['items'] = $list;
                return $d;
            });
            flash(['prompt' => 'Prompt', 'tool' => 'Tool', 'supplier' => 'Supplier'][$row['kind']] . ' saved.' . ($row['live'] ? ' It is on the Free tools page now.' : ' It is hidden from the website.')); go('tab=freetools&ft=' . $row['kind']);
        case 'ft_toggle':
        case 'ft_delete':
            $fid = preg_replace('/[^a-f0-9]/', '', (string)($_POST['fid'] ?? ''));
            qa_update('free-tools', function (array $d) use ($fid, $do) {
                $list = array_values(array_filter((array)($d['items'] ?? []), 'is_array'));
                if ($do === 'ft_delete') $list = array_values(array_filter($list, fn($x) => ($x['id'] ?? '') !== $fid));
                else foreach ($list as $i => $x) if (($x['id'] ?? '') === $fid) $list[$i]['live'] = empty($x['live']);
                $d['items'] = $list;
                return $d;
            });
            $back = in_array($_POST['ft'] ?? '', ['prompt', 'tool', 'supplier'], true) ? '&ft=' . $_POST['ft'] : '';
            flash($do === 'ft_delete' ? 'Deleted.' : 'Updated.'); go('tab=freetools' . $back);
        case 'assistant_settings':
            qa_update('assistant', function (array $a) {
                $a['enabled'] = !empty($_POST['enabled']);
                $a['name'] = qa_text($_POST['name'] ?? '', 60) ?: 'Qalb-E-Abbas';
                $a['welcome'] = qa_text($_POST['welcome'] ?? '', 600);
                return $a;
            });
            flash('Assistant settings saved. The website updates within a few minutes.'); go('tab=assistant');
        case 'assistant_answer_save':
            $q = qa_text($_POST['q'] ?? '', 200); $ans = qa_text($_POST['a'] ?? '', 3000);
            $aid = preg_replace('/[^a-f0-9]/', '', (string)($_POST['aid'] ?? ''));
            if (mb_strlen($q) < 3 || mb_strlen($ans) < 3) { flash('Please write the question and the answer.', 'err'); go('tab=assistant&answer=' . ($aid ?: 'new')); }
            $lnk = qa_text($_POST['link'] ?? '', 300);
            if ($lnk !== '' && !preg_match('#^(/|https?://)#', $lnk)) $lnk = '/' . ltrim($lnk, '/');
            $row = ['q' => $q, 'keywords' => qa_text($_POST['keywords'] ?? '', 300), 'a' => $ans, 'link' => $lnk, 'label' => qa_text($_POST['label'] ?? '', 60), 'live' => !empty($_POST['live']), 'updatedAt' => qa_now()];
            qa_update('assistant', function (array $a) use ($row, $aid) {
                $list = array_values(array_filter((array)($a['answers'] ?? []), 'is_array'));
                $found = false;
                foreach ($list as $i => $x) if ($aid !== '' && ($x['id'] ?? '') === $aid) { $list[$i] = $row + $x; $found = true; }
                if (!$found) array_unshift($list, $row + ['id' => qa_id(), 'createdAt' => qa_now()]);
                $a['answers'] = $list;
                return $a;
            });
            if (!empty($_POST['logid'])) { $lid = preg_replace('/[^a-f0-9]/', '', (string)$_POST['logid']); qa_patch('assistant-log', $lid, function (array $r) { $r['handled'] = true; return $r; }); }
            flash('Answer saved. The assistant uses it within a few minutes.'); go('tab=assistant');
        case 'assistant_answer_delete':
            $aid = preg_replace('/[^a-f0-9]/', '', (string)($_POST['aid'] ?? ''));
            qa_update('assistant', function (array $a) use ($aid) { $a['answers'] = array_values(array_filter((array)($a['answers'] ?? []), fn($x) => is_array($x) && ($x['id'] ?? '') !== $aid)); return $a; });
            flash('Answer deleted.'); go('tab=assistant');
        case 'assistant_log_handled':
            qa_patch('assistant-log', $id, function (array $r) { $r['handled'] = true; return $r; });
            flash('Marked as handled.'); go('tab=assistant');
        case 'assistant_log_clear':
            qa_update('assistant-log', fn() => []);
            flash('Question history cleared.'); go('tab=assistant');
        case 'review_delete':
            $r = qa_find('reviews', $id);
            if ($r && $r['photo']) @unlink(qa_data_dir() . '/photos/' . basename($r['photo']));
            qa_update('reviews', fn(array $l) => array_values(array_filter($l, fn($x) => $x['id'] !== $id)));
            flash('Review deleted.'); go('tab=reviews');

        case 'prices_save':
            $cat = qa_catalog(); $cons = qa_consultations();
            $items = []; $consult = [];
            foreach ((array)($_POST['p'] ?? []) as $sku => $v) {
                $v = trim((string)$v);
                if (!isset($cat[$sku]) || $v === '' || $cat[$sku]['defaultPrice'] === null) continue;
                $n = round((float)$v, 2);
                if ($n >= 0 && $n <= 1000000 && abs($n - (float)$cat[$sku]['defaultPrice']) > 0.001) $items[$sku] = $n;
            }
            foreach ((array)($_POST['c'] ?? []) as $slug => $v) {
                $v = trim((string)$v);
                if (!isset($cons[$slug]) || $v === '') continue;
                $n = round((float)$v, 2);
                if ($n >= 0 && $n <= 1000000 && abs($n - (float)$cons[$slug]['defaultPrice']) > 0.001) $consult[$slug] = $n;
            }
            qa_update('prices', fn() => ['items' => $items, 'consultations' => $consult, 'updatedAt' => qa_now()]);
            flash('Prices saved. The website shows the new prices within about a minute.'); go('tab=prices');

        case 'prices_reset':
            qa_update('prices', fn() => ['items' => [], 'consultations' => [], 'updatedAt' => qa_now()]);
            flash('All prices are back to the standard price list.'); go('tab=prices');

        case 'settings_save':
            // An older Settings page (still open in a browser) may send Stripe keys here: save them too.
            $legacy = ['sk' => trim((string)($_POST['stripeSecret'] ?? '')), 'wh' => trim((string)($_POST['stripeWebhook'] ?? ''))];
            if (preg_match('/^(sk|rk)_(live|test)_[A-Za-z0-9]+$/', $legacy['sk']) || preg_match('/^whsec_[A-Za-z0-9]+$/', $legacy['wh'])) {
                qa_update('settings', function (array $s) use ($legacy) {
                    if (preg_match('/^(sk|rk)_(live|test)_[A-Za-z0-9]+$/', $legacy['sk'])) $s['stripeSecret'] = $legacy['sk'];
                    if (preg_match('/^whsec_[A-Za-z0-9]+$/', $legacy['wh'])) $s['stripeWebhook'] = $legacy['wh'];
                    return $s;
                });
            }
            qa_update('settings', function (array $s) {
                $email = qa_text($_POST['notifyEmail'] ?? '', 200);
                $s['notifyEmail'] = filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : QA_ADMIN_EMAIL;
                $s['hideSamples'] = !empty($_POST['hideSamples']);
                return $s;
            });
            flash('Settings saved.'); go('tab=settings');

        // --- Payments (owner only) ---
        case 'payments_save':
            $clean = fn(string $k) => preg_replace('/\s+/', '', (string)($_POST[$k] ?? ''));
            $pk = $clean('stripePublishable'); $sk = $clean('stripeSecret'); $wh = $clean('stripeWebhook');
            $bad = [];
            if ($pk !== '' && !preg_match('/^pk_(live|test)_[A-Za-z0-9]+$/', $pk)) $bad[] = 'The publishable key should start with pk_live_ or pk_test_.';
            if ($sk !== '' && !preg_match('/^(sk|rk)_(live|test)_[A-Za-z0-9]+$/', $sk)) $bad[] = 'The secret key should start with sk_live_ (or sk_test_ for testing).';
            if ($wh !== '' && !preg_match('/^whsec_[A-Za-z0-9]+$/', $wh)) $bad[] = 'The webhook signing secret should start with whsec_.';
            if ($bad) { flash(implode(' ', $bad) . ' Nothing was saved.', 'err'); go('tab=payments'); }
            qa_update('settings', function (array $s) use ($pk, $sk, $wh) {
                if ($pk !== '') $s['stripePublishable'] = $pk;
                if ($sk !== '') $s['stripeSecret'] = $sk;
                if ($wh !== '') $s['stripeWebhook'] = $wh;
                if (!empty($_POST['clearStripe'])) { $s['stripeSecret'] = ''; $s['stripeWebhook'] = ''; $s['stripePublishable'] = ''; }
                $s['manualPayments'] = !empty($_POST['manualPayments']);
                return $s;
            });
            flash('Payment settings saved.' . ($sk !== '' ? ' Press "Test connection" to check the key.' : '')); go('tab=payments');

        // --- Simple payment keys: one API key + one Secret key (Stripe or PayPal, detected automatically) ---
        case 'keys_save':
            $api = preg_replace('/\s+/', '', (string)($_POST['apiKey'] ?? ''));
            $sec = preg_replace('/\s+/', '', (string)($_POST['secretKey'] ?? ''));
            if (!empty($_POST['removeKeys'])) {
                qa_update('settings', function (array $s) { foreach (['stripeSecret', 'stripePublishable', 'stripeWebhook', 'paypalClientId', 'paypalSecret'] as $k) $s[$k] = ''; return $s; });
                flash('Payment keys removed. Card payments are off.'); go('tab=payments');
            }
            if ($api === '' || $sec === '') { flash('Please paste both the API key and the Secret key.', 'err'); go('tab=payments'); }
            if (preg_match('/^(sk|rk)_(live|test)_[A-Za-z0-9]+$/', $sec)) {
                // Stripe
                qa_update('settings', function (array $s) use ($api, $sec) {
                    $s['stripeSecret'] = $sec; $s['stripePublishable'] = preg_match('/^pk_(live|test)_/', $api) ? $api : '';
                    $s['paypalClientId'] = ''; $s['paypalSecret'] = ''; return $s;
                });
                try { $b = qa_stripe('GET', 'balance'); flash('Connected to Stripe' . (!empty($b['livemode']) ? ' (live). Card payments are on.' : ' (test mode: no real money is taken).')); }
                catch (Throwable $e) { flash('Saved, but Stripe did not accept the Secret key. Please copy it again.', 'err'); }
                go('tab=payments');
            }
            if (!preg_match('/^[A-Za-z0-9_-]{40,128}$/', $api) || !preg_match('/^[A-Za-z0-9_-]{40,128}$/', $sec)) { flash('These keys were not recognised. Please copy them again.', 'err'); go('tab=payments'); }
            // PayPal: try Live first, then Sandbox (test)
            $mode = null;
            foreach (['live' => 'https://api-m.paypal.com', 'sandbox' => 'https://api-m.sandbox.paypal.com'] as $m => $base) {
                $ch = curl_init($base . '/v1/oauth2/token');
                curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_POST => true, CURLOPT_USERPWD => $api . ':' . $sec, CURLOPT_POSTFIELDS => 'grant_type=client_credentials', CURLOPT_HTTPHEADER => ['Accept: application/json']]);
                $res = json_decode((string)curl_exec($ch), true); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
                if ($code === 200 && !empty($res['access_token'])) { $mode = $m; break; }
            }
            if (!$mode) { flash('PayPal did not accept these keys. Check you copied the Client ID as the API key and the Secret as the Secret key.', 'err'); go('tab=payments'); }
            qa_update('settings', function (array $s) use ($api, $sec, $mode) {
                $s['paypalClientId'] = $api; $s['paypalSecret'] = $sec; $s['paypalMode'] = $mode;
                $s['stripeSecret'] = ''; $s['stripePublishable'] = ''; $s['stripeWebhook'] = ''; return $s;
            });
            flash($mode === 'live' ? 'Connected to PayPal (live). Card payments are on.' : 'Connected to PayPal in test mode (sandbox): no real money is taken. Use live keys for real payments.');
            go('tab=payments');

        case 'paypal_save':
            $cid = preg_replace('/\s+/', '', (string)($_POST['paypalClientId'] ?? ''));
            $sec = preg_replace('/\s+/', '', (string)($_POST['paypalSecret'] ?? ''));
            $mode = ($_POST['paypalMode'] ?? 'live') === 'sandbox' ? 'sandbox' : 'live';
            if (($cid !== '' && !preg_match('/^[A-Za-z0-9_-]{40,128}$/', $cid)) || ($sec !== '' && !preg_match('/^[A-Za-z0-9_-]{40,128}$/', $sec))) {
                flash('That does not look like a PayPal Client ID / Secret. Copy them again from developer.paypal.com → Apps & Credentials.', 'err'); go('tab=payments');
            }
            qa_update('settings', function (array $s) use ($cid, $sec, $mode) {
                if ($cid !== '') $s['paypalClientId'] = $cid;
                if ($sec !== '') $s['paypalSecret'] = $sec;
                $s['paypalMode'] = $mode;
                if (!empty($_POST['clearPaypal'])) { $s['paypalClientId'] = ''; $s['paypalSecret'] = ''; }
                return $s;
            });
            flash('PayPal settings saved. Press "Test PayPal connection" to check them.'); go('tab=payments');

        case 'paypal_test':
            $s0 = qa_settings();
            if (!$s0['paypalClientId'] || !$s0['paypalSecret']) { flash('Add the PayPal Client ID and Secret first.', 'err'); go('tab=payments'); }
            $ch = curl_init(qa_paypal_base() . '/v1/oauth2/token');
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_POST => true, CURLOPT_USERPWD => $s0['paypalClientId'] . ':' . $s0['paypalSecret'], CURLOPT_POSTFIELDS => 'grant_type=client_credentials', CURLOPT_HTTPHEADER => ['Accept: application/json']]);
            $res = json_decode((string)curl_exec($ch), true); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
            if ($code === 200 && !empty($res['access_token'])) flash('Connected to PayPal (' . ($s0['paypalMode'] === 'sandbox' ? 'sandbox: test payments only' : 'live: real payments') . '). Card payments are now on.');
            else flash('PayPal did not accept these details' . ($s0['paypalMode'] === 'live' ? ' in Live mode. If they are Sandbox (test) credentials, choose Sandbox' : ' in Sandbox mode. If they are Live credentials, choose Live') . ', or copy them again.', 'err');
            go('tab=payments');

        case 'payments_test':
            try {
                $b = qa_stripe('GET', 'balance');
                $live = !empty($b['livemode']);
                flash('Connected to Stripe' . ($live ? ' (live mode: real payments).' : ' (test mode: no real money is taken).'));
            } catch (Throwable $e) {
                flash('Stripe did not accept this secret key. Copy it again from Stripe → Developers → API keys and save it.', 'err');
            }
            go('tab=payments');

        case 'password_change':
            if (!check_password((string)($_POST['current'] ?? ''))) { flash('Your current password is wrong.', 'err'); go('tab=settings'); }
            $newEmail = strtolower(trim((string)($_POST['email'] ?? '')));
            if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) { flash('Please enter a valid login email.', 'err'); go('tab=settings'); }
            $p = (string)($_POST['password'] ?? '');
            if ($p === '' && !using_temp_password()) {
                qa_update('admin', function (array $x) use ($newEmail) { $x['email'] = $newEmail; return $x; });
                flash('Login email saved.'); go('tab=settings');
            }
            if ($err = strong_enough($p)) { flash($err, 'err'); go('tab=settings'); }
            if ($p !== (string)($_POST['password2'] ?? '')) { flash('The two new passwords do not match.', 'err'); go('tab=settings'); }
            $hash = password_hash($p, PASSWORD_DEFAULT);
            qa_update('admin', function (array $x) use ($hash, $newEmail) { $x['passwordHash'] = $hash; $x['email'] = $newEmail; $x['passwordSetAt'] = qa_now(); return $x; });
            $_SESSION['pwv'] = pwv();
            flash('Login details saved. Other devices are signed out.'); go('tab=settings');

        // --- Page SEO (Admin → SEO → Page SEO) ---
        case 'seo_page_save':
            $slug = preg_replace('/[^a-z0-9-]/', '', (string)($_POST['page'] ?? ''));
            if (!isset(seo_pages()[$slug])) { flash('Page not found.', 'err'); go('tab=seo'); }
            $img = qa_text($_POST['ogImage'] ?? '', 500);
            if ($img !== '' && !preg_match('#^(/[\w./-]+|https://[^\s"<>]+)$#', $img)) { flash('The share image must be a link starting with / or https://', 'err'); go('tab=seo&page=' . $slug); }
            $row = [
                'title' => qa_text($_POST['title'] ?? '', 120), 'description' => qa_text($_POST['description'] ?? '', 320),
                'ogTitle' => qa_text($_POST['ogTitle'] ?? '', 120), 'ogDescription' => qa_text($_POST['ogDescription'] ?? '', 320),
                'ogImage' => $img, 'ogImageAlt' => qa_text($_POST['ogImageAlt'] ?? '', 200),
                'keyword' => qa_text($_POST['keyword'] ?? '', 80), 'noindex' => !empty($_POST['noindex']), 'updatedAt' => qa_now(),
                'keywords2' => qa_text($_POST['keywords2'] ?? '', 300), 'nofollow' => !empty($_POST['nofollow']),
                'twitterCard' => ($_POST['twitterCard'] ?? '') === 'summary' ? 'summary' : 'summary_large_image',
            ];
            $canon = qa_text($_POST['canonical'] ?? '', 300);
            if ($canon !== '' && !preg_match('#^https://[^\s"<>]+$#', $canon)) { flash('The canonical link must be a full address starting with https://', 'err'); go('tab=seo&page=' . $slug); }
            $row['canonical'] = $canon;
            // Extra structured data: must be valid JSON-LD (an object or a list with @context and @type).
            $schema = trim((string)($_POST['schema'] ?? ''));
            if ($schema !== '') {
                $j = json_decode($schema, true);
                $items = is_array($j) && array_is_list($j) ? $j : [$j];
                $ok = is_array($j) && strlen($schema) <= 20000;
                foreach ($items as $it) if (!is_array($it) || (empty($it['@type']) && empty($it['@graph']))) $ok = false;
                if (!$ok) { flash('The extra schema is not valid JSON-LD. Paste a JSON object with "@context": "https://schema.org" and an "@type" (at most 20,000 characters).', 'err'); go('tab=seo&page=' . $slug); }
                $schema = json_encode($j, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }
            $row['schema'] = $schema;
            qa_update('seo-pages', function (array $all) use ($slug, $row) { $all[$slug] = $row; return $all; });
            seo_log($slug, 'SEO settings saved' . ($row['keyword'] !== '' ? ' · focus keyword “' . $row['keyword'] . '”' : ''));
            if (empty($row['noindex'])) { require_once __DIR__ . '/../api/_indexnow.php'; indexnow_ping(seo_url($slug)); }
            seo_snapshot(true);
            flash('Saved. The live page uses the new SEO straight away.'); go('tab=seo&page=' . $slug);

        // Edit all pages at once: title, description, focus keyword, Google visibility.
        // Images of one page: picture and alt text (Admin → SEO → page → Images).
        case 'seo_alt_save':
            $slug = (string)($_POST['pg'] ?? ''); $pagesAll = seo_pages();
            if (!isset($pagesAll[$slug])) { flash('Page not found.', 'err'); go('tab=seo&view=images'); }
            $imgs = seo_page_images($slug, $pagesAll[$slug]); $changed = 0; $bad = 0;
            $media = []; foreach (qa_read('media') as $m) if (($m['kind'] ?? '') === 'image') $media[(string)$m['url']] = $m;
            $reset = is_string($_POST['reset'] ?? null) ? (string)$_POST['reset'] : '';
            $keys = (array)($_POST['k'] ?? []); $vals = (array)($_POST['a'] ?? []); $srcs = (array)($_POST['s'] ?? []);
            qa_update('seo-alts', function (array $all) use ($slug, $imgs, $keys, $vals, $srcs, $reset, $media, &$changed, &$bad) {
                $mine = (array)($all[$slug] ?? []);
                if ($reset !== '') { if (isset($mine[$reset])) { unset($mine[$reset]); $changed++; } }
                else foreach ($keys as $i => $k) {
                    if (!is_string($k) || !isset($imgs[$k])) continue;
                    $v = trim((string)preg_replace('/\s+/u', ' ', qa_text($vals[$i] ?? '', 200)));
                    $src = trim(qa_text($srcs[$i] ?? '', 500));
                    if ($src !== '' && !preg_match('#^(/[^\s"<>]+|https://[^\s"<>]+)$#', $src)) { $bad++; continue; }
                    if ($src !== '' && seo_img_key($src) === $k && !preg_match('#^https://#', $src)) $src = '';
                    $orig = $imgs[$k]['alt'];
                    $row = [];
                    if ($v !== (string)($orig ?? '')) $row['alt'] = $v;
                    if ($src !== '') { $row['src'] = $src; if (isset($media[$src]['width'], $media[$src]['height'])) { $row['w'] = (int)$media[$src]['width']; $row['h'] = (int)$media[$src]['height']; } }
                    $old = $mine[$k] ?? []; unset($old['at']);
                    if ($row == $old) continue;
                    if ($row) $mine[$k] = $row + ['at' => qa_now()]; else unset($mine[$k]);
                    $changed++;
                }
                if ($mine) $all[$slug] = $mine; else unset($all[$slug]);
                return $all;
            });
            if ($changed) {
                seo_log($slug, $reset !== '' ? 'Image set back to the original: ' . basename($reset) : "Images: $changed image" . ($changed === 1 ? '' : 's') . ' updated');
                if (in_array(seo_url($slug), seo_index_urls(), true)) { require_once __DIR__ . '/../api/_indexnow.php'; indexnow_submit([seo_url($slug)], 6); }
            }
            flash($bad ? 'A picture address was not valid. Use a page path like /assets/img/photo.webp or a full https:// address.' : ($reset !== '' ? ($changed ? 'Image set back to the original.' : 'Nothing to set back.') : ($changed ? "Saved $changed image" . ($changed === 1 ? '' : 's') . '. The live page uses it straight away.' : 'Nothing changed.')), $bad ? 'err' : 'ok');
            go('tab=seo&view=images&pg=' . $slug);

        // Buttons of one page: text and link (Admin → SEO → page → Buttons).
        case 'seo_pc_links_save':
            $slug = preg_replace('/[^a-z0-9-]/', '', (string)($_POST['page'] ?? ''));
            $pagesAll = seo_pages();
            if (!isset($pagesAll[$slug])) { flash('Page not found.', 'err'); go('tab=seo'); }
            $links = []; foreach (pc_links((string)file_get_contents($pagesAll[$slug])) as $l) $links[$l['key']] = $l;
            $reset = is_string($_POST['reset'] ?? null) ? (string)$_POST['reset'] : '';
            $in = (array)($_POST['l'] ?? []); $n = 0; $bad = 0;
            qa_update('page-content', function (array $all) use ($slug, $links, $in, $reset, &$n, &$bad) {
                $pc = ($all[$slug] ?? []) + ['texts' => [], 'sections' => [], 'links' => []];
                if ($reset !== '') { if (isset($pc['links'][$reset])) { unset($pc['links'][$reset]); $n++; } }
                else foreach ($in as $key => $v) {
                    if (!is_string($key) || !isset($links[$key]) || !is_array($v)) continue;
                    $t = trim((string)preg_replace('/\s+/u', ' ', qa_text($v['text'] ?? '', 80)));
                    $hr = trim(qa_text($v['href'] ?? '', 500));
                    if ($hr !== '' && !pc_href_ok($hr)) { $bad++; continue; }
                    $row = [];
                    if ($t !== '' && $t !== $links[$key]['text']) $row['text'] = $t;
                    if ($hr !== '' && $hr !== $links[$key]['href']) $row['href'] = $hr;
                    $old = $pc['links'][$key] ?? []; unset($old['at']);
                    if ($row == $old) continue;
                    if ($row) $pc['links'][$key] = $row + ['at' => qa_now()]; else unset($pc['links'][$key]);
                    $n++;
                }
                $pc['updatedAt'] = qa_now();
                $all[$slug] = $pc;
                return $all;
            });
            if ($n) { seo_log($slug, $reset !== '' ? 'One button set back to the original' : "Buttons edited ($n)"); require_once __DIR__ . '/../api/_indexnow.php'; indexnow_ping(seo_url($slug)); }
            flash($bad ? "$bad link" . ($bad === 1 ? ' was' : 's were') . ' not valid and not saved. Use /page, https://…, mailto: or tel:.' : ($n ? "Saved $n button" . ($n === 1 ? '' : 's') . '. The live page shows the change straight away.' : 'Nothing changed.'), $bad ? 'err' : 'ok');
            go('tab=seo&content=' . $slug . '&part=links');

        // Layout of one page: section order and hidden sections (Admin → SEO → page → Layout).
        case 'seo_pc_layout_save':
            $slug = preg_replace('/[^a-z0-9-]/', '', (string)($_POST['page'] ?? ''));
            $pagesAll = seo_pages();
            if (!isset($pagesAll[$slug])) { flash('Page not found.', 'err'); go('tab=seo'); }
            $pcNow = pc_page($slug);
            // Sections as they are before any layout change (page file + added sections).
            $base = pc_apply((string)file_get_contents($pagesAll[$slug]), $slug, ['layout' => ['order' => [], 'hidden' => []]] + $pcNow);
            $known = array_column(pc_layout_blocks($base), 'key');
            $reset = !empty($_POST['reset']);
            $order = array_values(array_intersect(array_map('strval', (array)($_POST['order'] ?? [])), $known));
            $hidden = array_values(array_intersect(array_map('strval', (array)($_POST['hidden'] ?? [])), $known));
            if (!$reset && count($hidden) >= count($known)) { flash('At least one section has to stay visible.', 'err'); go('tab=seo&content=' . $slug . '&part=layout'); }
            if ($order === $known) $order = [];   // same as the page itself: nothing to store
            qa_update('page-content', function (array $all) use ($slug, $order, $hidden, $reset) {
                $pc = ($all[$slug] ?? []) + ['texts' => [], 'sections' => []];
                $pc['layout'] = $reset ? ['order' => [], 'hidden' => []] : ['order' => $order, 'hidden' => $hidden];
                $pc['updatedAt'] = qa_now();
                $all[$slug] = $pc;
                return $all;
            });
            seo_log($slug, $reset ? 'Layout set back to the original' : 'Layout changed (' . ($order ? 'new section order' : 'original order') . ($hidden ? ', ' . count($hidden) . ' hidden' : '') . ')');
            seo_snapshot(true);
            require_once __DIR__ . '/../api/_indexnow.php'; indexnow_ping(seo_url($slug));
            flash($reset ? 'Layout is back to the original.' : 'Layout saved. The live page shows the new order straight away.');
            go('tab=seo&content=' . $slug . '&part=layout');

        case 'seo_bulk_save':
            $pagesAll = seo_pages(); $changed = 0;
            $in = (array)($_POST['p'] ?? []);
            $changedSlugs = [];
            qa_update('seo-pages', function (array $all) use ($in, $pagesAll, &$changed, &$changedSlugs) {
                foreach ($in as $slug => $v) {
                    if (!is_string($slug) || !isset($pagesAll[$slug]) || !is_array($v)) continue;
                    $def = seo_defaults((string)@file_get_contents($pagesAll[$slug]));
                    $old = $all[$slug] ?? [];
                    $t = qa_text($v['title'] ?? '', 120); $d = qa_text($v['description'] ?? '', 320); $k = qa_text($v['keyword'] ?? '', 80);
                    $row = $old;
                    $row['title'] = $t === $def['title'] ? '' : $t;
                    $row['description'] = $d === $def['description'] ? '' : $d;
                    $row['keyword'] = $k;
                    $row['noindex'] = !empty($v['noindex']);
                    $same = ($old['title'] ?? '') === $row['title'] && ($old['description'] ?? '') === $row['description'] && ($old['keyword'] ?? '') === $row['keyword'] && (bool)($old['noindex'] ?? $def['noindex']) === $row['noindex'];
                    if ($same) continue;
                    $row['updatedAt'] = qa_now();
                    // Nothing left that differs from the page itself: drop the entry.
                    $left = array_filter(array_diff_key($row, ['updatedAt' => 1, 'twitterCard' => 1]), fn($x) => $x !== '' && $x !== false && $x !== null);
                    if (!$left && $row['noindex'] === $def['noindex']) unset($all[$slug]); else $all[$slug] = $row;
                    $changed++;
                    if (!$row['noindex']) $changedSlugs[] = $slug;
                }
                return $all;
            });
            if ($changed) { seo_log('', "Edit all pages: $changed page" . ($changed === 1 ? '' : 's') . ' updated'); seo_snapshot(true); require_once __DIR__ . '/../api/_indexnow.php'; indexnow_submit(array_map('seo_url', $changedSlugs), 6); }
            flash($changed ? "Saved $changed page" . ($changed === 1 ? '' : 's') . '. The live pages use the changes straight away.' : 'Nothing changed.'); go('tab=seo&view=bulk');

        // Use a recommended keyword as the focus keyword or add it to the secondary keywords.
        case 'seo_kw_assign':
            $slug = preg_replace('/[^a-z0-9-]/', '', (string)($_POST['page'] ?? ''));
            $kw = qa_text($_POST['kw'] ?? '', 80);
            $back = in_array($_POST['back'] ?? '', ['keywords', 'page'], true) ? $_POST['back'] : 'keywords';
            $to = $back === 'page' ? 'tab=seo&page=' . $slug : 'tab=seo&view=keywords';
            if (!isset(seo_pages()[$slug]) || $kw === '') { flash('Page or keyword missing.', 'err'); go($to); }
            $as = ($_POST['as'] ?? '') === 'focus' ? 'focus' : 'secondary';
            qa_update('seo-pages', function (array $all) use ($slug, $kw, $as) {
                $row = $all[$slug] ?? [];
                if ($as === 'focus') {
                    $oldF = trim((string)($row['keyword'] ?? ''));
                    $row['keyword'] = $kw;
                    $sec = array_filter(array_map('trim', explode(',', (string)($row['keywords2'] ?? ''))), fn($x) => $x !== '' && mb_strtolower($x) !== mb_strtolower($kw));
                    if ($oldF !== '' && mb_strtolower($oldF) !== mb_strtolower($kw)) array_unshift($sec, $oldF);
                    $row['keywords2'] = mb_substr(implode(', ', array_unique($sec)), 0, 300);
                } else {
                    $sec = array_filter(array_map('trim', explode(',', (string)($row['keywords2'] ?? ''))));
                    if (!in_array(mb_strtolower($kw), array_map('mb_strtolower', $sec), true) && mb_strtolower($kw) !== mb_strtolower((string)($row['keyword'] ?? ''))) $sec[] = $kw;
                    $row['keywords2'] = mb_substr(implode(', ', $sec), 0, 300);
                }
                $row['updatedAt'] = qa_now();
                $all[$slug] = $row;
                return $all;
            });
            seo_log($slug, ($as === 'focus' ? 'Focus keyword set to “' : 'Secondary keyword added: “') . $kw . '”');
            seo_snapshot(true);
            flash(($as === 'focus' ? 'Focus keyword' : 'Secondary keyword') . " “{$kw}” saved for " . ($slug === 'index' ? 'the home page' : '/' . $slug) . '. Next: use it naturally in the title, description and text.');
            go($to);

        // --- Page content: text edits and added sections (Admin → SEO → page → Content) ---
        case 'seo_pc_text_save':
            $slug = preg_replace('/[^a-z0-9-]/', '', (string)($_POST['page'] ?? ''));
            $pagesAll = seo_pages();
            if (!isset($pagesAll[$slug])) { flash('Page not found.', 'err'); go('tab=seo'); }
            $blocks = []; foreach (pc_blocks((string)file_get_contents($pagesAll[$slug])) as $b) $blocks[$b['key']] = $b;
            $in = (array)($_POST['b'] ?? []);
            $n = 0; $err = '';
            qa_update('page-content', function (array $all) use ($slug, $blocks, $in, &$n, &$err) {
                $pc = ($all[$slug] ?? []) + ['texts' => [], 'sections' => []];
                foreach ($in as $key => $html) {
                    if (!is_string($key) || !isset($blocks[$key]) || !is_string($html)) continue;
                    $clean = pc_clean_inline($html);
                    $plain = trim(strip_tags($clean));
                    if ($plain === '') { $err = 'A text block cannot be empty. Use Reset to bring back the original.'; continue; }
                    if (mb_strlen($clean) > 5000) { $err = 'A text block can be at most 5,000 characters.'; continue; }
                    $orig = $blocks[$key]['inner'];
                    $norm = fn(string $v) => preg_replace('/\s+/', ' ', trim(html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
                    $had = isset($pc['texts'][$key]);
                    if ($norm($clean) === $norm($orig) || $norm($clean) === $norm(pc_clean_inline($orig))) { if ($had) { unset($pc['texts'][$key]); $n++; } continue; }
                    if ($had && $pc['texts'][$key]['html'] === $clean) continue;
                    $pc['texts'][$key] = ['html' => $clean, 'at' => qa_now()];
                    $n++;
                }
                $pc['updatedAt'] = qa_now();
                $all[$slug] = $pc;
                return $all;
            });
            if ($n) { seo_log($slug, "Page text edited ($n block" . ($n === 1 ? '' : 's') . ')'); seo_snapshot(true); require_once __DIR__ . '/../api/_indexnow.php'; indexnow_ping(seo_url($slug)); }
            flash($err !== '' ? $err : ($n ? "Saved $n change" . ($n === 1 ? '' : 's') . '. The live page shows them straight away.' : 'Nothing changed.'), $err !== '' ? 'err' : 'ok');
            go('tab=seo&content=' . $slug);

        case 'seo_pc_text_reset':
            $slug = preg_replace('/[^a-z0-9-]/', '', (string)($_POST['page'] ?? ''));
            $key = (string)($_POST['key'] ?? '');
            qa_update('page-content', function (array $all) use ($slug, $key) {
                if (!isset($all[$slug])) return $all;
                if ($key === '*') $all[$slug]['texts'] = [];
                elseif ($key === '~stale') { $live = array_flip(array_column(pc_blocks((string)@file_get_contents(seo_pages()[$slug] ?? '')), 'key')); $all[$slug]['texts'] = array_intersect_key($all[$slug]['texts'], $live); }
                else unset($all[$slug]['texts'][$key]);
                return $all;
            });
            if ($key !== '~stale') seo_log($slug, $key === '*' ? 'All text edits reset to the original' : 'One text edit reset');
            flash($key === '*' ? 'All text on this page is back to the original.' : 'Back to the original text.'); go('tab=seo&content=' . $slug);

        case 'seo_pc_section_save':
            $slug = preg_replace('/[^a-z0-9-]/', '', (string)($_POST['page'] ?? ''));
            $pagesAll = seo_pages();
            if (!isset($pagesAll[$slug])) { flash('Page not found.', 'err'); go('tab=seo'); }
            $id = preg_replace('/[^a-z0-9]/', '', (string)($_POST['id'] ?? ''));
            $heading = qa_text($_POST['heading'] ?? '', 160);
            $body = blog_clean_html((string)($_POST['html'] ?? ''));
            $after = (string)($_POST['after'] ?? 'end');
            $anchors = pc_anchors((string)file_get_contents($pagesAll[$slug]));
            if (!in_array($after, ['start', 'end'], true) && !isset($anchors[$after])) $after = 'end';
            if (trim(strip_tags($body, '<img><iframe>')) === '') { flash('Write some content for the new section.', 'err'); go('tab=seo&content=' . $slug . '&part=sections' . ($id ? '&edit=' . $id : '&edit=new')); }
            if (strlen($body) > 60000) { flash('The section is too long (at most about 60,000 characters).', 'err'); go('tab=seo&content=' . $slug . '&part=sections'); }
            $row = ['heading' => $heading, 'html' => $body, 'after' => $after, 'soft' => !empty($_POST['soft']), 'on' => !empty($_POST['on']), 'at' => qa_now()];
            qa_update('page-content', function (array $all) use ($slug, $id, $row) {
                $pc = ($all[$slug] ?? []) + ['texts' => [], 'sections' => []];
                $found = false;
                foreach ($pc['sections'] as &$s) if ($s['id'] === $id) { $s = ['id' => $id] + $row; $found = true; }
                unset($s);
                if (!$found) $pc['sections'][] = ['id' => bin2hex(random_bytes(4))] + $row;
                $pc['updatedAt'] = qa_now();
                $all[$slug] = $pc;
                return $all;
            });
            seo_log($slug, ($id ? 'Section updated: ' : 'Section added: ') . ($heading !== '' ? '“' . $heading . '”' : '(no heading)'));
            if ($row['on']) { require_once __DIR__ . '/../api/_indexnow.php'; indexnow_ping(seo_url($slug)); }
            seo_snapshot(true);
            flash($row['on'] ? 'Section saved and live on the page.' : 'Section saved as hidden (turn it on to show it).'); go('tab=seo&content=' . $slug . '&part=sections');

        case 'seo_pc_section_do':
            $slug = preg_replace('/[^a-z0-9-]/', '', (string)($_POST['page'] ?? ''));
            $id = preg_replace('/[^a-z0-9]/', '', (string)($_POST['id'] ?? ''));
            $op = (string)($_POST['op'] ?? '');
            qa_update('page-content', function (array $all) use ($slug, $id, $op) {
                if (!isset($all[$slug]['sections'])) return $all;
                $l = $all[$slug]['sections'];
                foreach ($l as $i => $s) if ($s['id'] === $id) {
                    if ($op === 'delete') array_splice($l, $i, 1);
                    elseif ($op === 'toggle') $l[$i]['on'] = empty($s['on']);
                    elseif ($op === 'up' && $i > 0) [$l[$i - 1], $l[$i]] = [$l[$i], $l[$i - 1]];
                    elseif ($op === 'down' && $i < count($l) - 1) [$l[$i + 1], $l[$i]] = [$l[$i], $l[$i + 1]];
                    break;
                }
                $all[$slug]['sections'] = array_values($l);
                return $all;
            });
            if ($op === 'delete') seo_log($slug, 'Section removed');
            flash($op === 'delete' ? 'Section removed.' : 'Updated.'); go('tab=seo&content=' . $slug . '&part=sections');

        // --- SEO: site-wide settings, robots, redirects, 404 log, Google numbers ---
        case 'seo_general_save':
            $ga4 = strtoupper(trim((string)($_POST['ga4'] ?? ''))); $gtm = strtoupper(trim((string)($_POST['gtm'] ?? '')));
            if ($ga4 !== '' && !preg_match('/^G-[A-Z0-9]{4,20}$/', $ga4)) { flash('The Google Analytics ID looks like G-ABC123XYZ.', 'err'); go('tab=seo&view=general'); }
            if ($gtm !== '' && !preg_match('/^GTM-[A-Z0-9]{4,12}$/', $gtm)) { flash('The Google Tag Manager ID looks like GTM-ABC1234.', 'err'); go('tab=seo&view=general'); }
            // Verification: accept the code or the whole <meta ...> tag Google/Bing show.
            $code = function (string $v): string { $v = trim($v); if (preg_match('/content="([^"]+)"/', $v, $m)) $v = $m[1]; return $v; };
            $gv = $code((string)($_POST['googleVerify'] ?? '')); $bv = $code((string)($_POST['bingVerify'] ?? ''));
            foreach ([$gv, $bv] as $v) if ($v !== '' && !preg_match('/^[A-Za-z0-9_\-]{8,120}$/', $v)) { flash('A verification code can only contain letters, numbers, - and _. Paste the code (or the whole meta tag) from Google or Bing.', 'err'); go('tab=seo&view=general'); }
            qa_update('seo-settings', function (array $st) use ($ga4, $gtm, $gv, $bv) { $st['ga4'] = $ga4; $st['gtm'] = $gtm; $st['googleVerify'] = $gv; $st['bingVerify'] = $bv; return $st; });
            flash('Saved. Every page uses these straight away.'); go('tab=seo&view=general');

        case 'seo_robots_save':
            $lines = preg_split('/\R/', trim((string)($_POST['robotsExtra'] ?? '')));
            $clean = [];
            foreach ($lines as $i => $ln) {
                $ln = trim($ln);
                if ($ln === '' || $ln[0] === '#') { $clean[] = $ln; continue; }
                if (!preg_match('/^(User-agent|Allow|Disallow|Crawl-delay|Sitemap|Content-Signal)\s*:\s*\S.{0,300}$/i', $ln)) { flash('Line ' . ($i + 1) . ' is not a robots.txt rule (use User-agent:, Allow:, Disallow:, Crawl-delay:, Sitemap: or Content-Signal:).', 'err'); go('tab=seo&view=robots'); }
                $clean[] = $ln;
            }
            $txt = implode("\n", $clean);
            if (strlen($txt) > 5000) { flash('Keep the extra rules under 5,000 characters.', 'err'); go('tab=seo&view=robots'); }
            qa_update('seo-settings', function (array $st) use ($txt) { $st['robotsExtra'] = $txt; return $st; });
            flash('Saved. /robots.txt shows the new rules straight away.'); go('tab=seo&view=robots');

        case 'seo_redirect_add':
                        $from = trim((string)($_POST['from'] ?? '')); $to = trim((string)($_POST['to'] ?? ''));
            if (preg_match('#^https?://(www\.)?qalbeabbas\.com(/.*)?$#i', $from, $m)) $from = $m[2] ?? '/';
            if ($from === '' || $from[0] !== '/' || strlen($from) > 300 || str_contains($from, '..')) { flash('The old address must start with / (for example /old-service).', 'err'); go('tab=seo&view=redirects'); }
            if (!preg_match('#^(/[^\s"<>]*|https://[^\s"<>]+)$#', $to) || strlen($to) > 500) { flash('The new address must start with / or https://', 'err'); go('tab=seo&view=redirects'); }
            $from = seo_norm_path($from);
            if (preg_match('#^/(admin|api)(/|$)#', $from)) { flash('Admin and API addresses cannot be redirected.', 'err'); go('tab=seo&view=redirects'); }
            if ($from === seo_norm_path($to) && $to[0] === '/') { flash('The old and new address are the same.', 'err'); go('tab=seo&view=redirects'); }
            foreach (seo_redirects() as $r) if ($to[0] === '/' && $r['from'] === seo_norm_path($to) && $r['to'] !== '' && seo_norm_path($r['to']) === $from) { flash('That would make a loop with an existing redirect.', 'err'); go('tab=seo&view=redirects'); }
            $type = (int)($_POST['type'] ?? 301) === 302 ? 302 : 301;
            qa_update('seo-redirects', function (array $all) use ($from, $to, $type) {
                $all = array_values(array_filter($all, fn($r) => $r['from'] !== $from));
                $all[] = ['from' => $from, 'to' => $to, 'type' => $type, 'hits' => 0, 'createdAt' => qa_now()];
                return $all;
            });
            qa_update('seo-404', function (array $all) use ($from) { unset($all[$from]); return $all; });
            seo_log('', "Redirect added: $from → $to ($type)");
            flash("Redirect saved: $from → $to ($type)."); go('tab=seo&view=redirects');

        case 'seo_redirect_delete':
            $from = (string)($_POST['from'] ?? '');
            qa_update('seo-redirects', fn(array $all) => array_values(array_filter($all, fn($r) => $r['from'] !== $from)));
            flash('Redirect removed.'); go('tab=seo&view=redirects');

        case 'seo_404_delete':
            $path = (string)($_POST['path'] ?? '');
            qa_update('seo-404', function (array $all) use ($path) { if ($path === '*') return []; unset($all[$path]); return $all; });
            flash($path === '*' ? '404 log cleared.' : 'Removed from the 404 log.'); go('tab=seo&view=404');

        case 'seo_google_save':
            if (!is_owner()) { flash('Only the owner can change the Google connection.', 'err'); go('tab=seo&view=analytics'); }
            require_once QA_ROOT . '/api/_google.php';
            if (!empty($_POST['remove'])) { qa_update('seo-google', fn() => []); qa_update('seo-analytics', fn() => []); flash('Google connection removed.'); go('tab=seo&view=analytics'); }
            $key = trim((string)($_POST['key'] ?? ''));
            if ($key !== '') { $k = g_parse_key($key); if (is_string($k)) { flash($k, 'err'); go('tab=seo&view=analytics'); } }
            $site = trim((string)($_POST['site'] ?? ''));
            if ($site !== '' && !preg_match('#^(sc-domain:[a-z0-9.-]+|https://[^\s"<>]+/)$#i', $site)) { flash('The Search Console property is either sc-domain:qalbeabbas.com or https://www.qalbeabbas.com/ (with the / at the end).', 'err'); go('tab=seo&view=analytics'); }
            $prop = preg_replace('/\D/', '', (string)($_POST['ga4Property'] ?? ''));
            qa_update('seo-google', function (array $g) use ($key, $site, $prop) { if ($key !== '') $g['key'] = $key; $g['site'] = $site; $g['ga4Property'] = $prop; return $g; });
            qa_update('seo-analytics', fn() => []);
            flash('Saved. Press "Refresh from Google" to load the numbers.'); go('tab=seo&view=analytics');

        case 'seo_indexnow_all':
            require_once __DIR__ . '/../api/_indexnow.php';
            $urls = seo_index_urls();
            [$ok, $msg] = indexnow_submit($urls);
            if ($ok) seo_log('', 'IndexNow: ' . count($urls) . ' pages sent to Bing and other search engines');
            flash($ok ? count($urls) . ' pages sent to Bing, Yandex and the other IndexNow search engines (' . $msg . ').' : 'IndexNow: ' . $msg, $ok ? 'ok' : 'err');
            go('tab=seo&view=robots');

        case 'seo_index_check':
            require_once __DIR__ . '/../api/_google.php';
            try {
                $r = g_inspect_batch(seo_index_urls(), 15);
                flash($r['checked'] ? 'Checked ' . $r['checked'] . ' pages with Google.' . ($r['left'] ? ' Press again for the next ' . min(15, $r['left']) . ' (' . $r['left'] . ' left).' : ' All pages checked.') : 'All pages were checked in the last 20 hours.');
            } catch (Throwable $x) { flash('Google said: ' . $x->getMessage(), 'err'); }
            go('tab=seo&view=robots#index');

        case 'seo_sitemap_submit':
            require_once __DIR__ . '/../api/_google.php';
            $done = []; $err = '';
            foreach (['sitemap_index.xml', 'sitemap.xml', 'sitemap-blog.xml'] as $f) {
                try { g_submit_sitemap(QA_SITE . '/' . $f); $done[] = $f; }
                catch (Throwable $x) { $err = $x->getMessage(); break; }
            }
            if ($err !== '') {
                if (stripos($err, 'permission') !== false) $err .= ' Give the service account "Full" permission in Search Console → Settings → Users and permissions, then try again.';
                flash(($done ? 'Submitted ' . implode(', ', $done) . '. ' : '') . 'Google said: ' . $err, 'err');
            } else { seo_log('', 'Sitemaps submitted to Google'); flash('Sitemaps submitted to Google Search Console. Google reads them over the next hours or days.'); }
            go('tab=seo&view=robots');

        case 'seo_google_refresh':
            require_once QA_ROOT . '/api/_google.php';
            $res = g_analytics(true);
            flash(!empty($res['gscError']) || !empty($res['ga4Error']) ? 'Google returned an error. See the message below.' : 'Numbers loaded from Google.', !empty($res['gscError']) || !empty($res['ga4Error']) ? 'err' : 'ok');
            go('tab=seo&view=analytics');

        case 'seo_page_reset':
            $slug = preg_replace('/[^a-z0-9-]/', '', (string)($_POST['page'] ?? ''));
            qa_update('seo-pages', function (array $all) use ($slug) { unset($all[$slug]); return $all; });
            seo_log($slug, 'SEO settings reset to the original');
            flash('Back to the original SEO for this page.'); go('tab=seo&page=' . $slug);

        // --- Media library ---
        case 'media_upload':
            $files = $_FILES['files'] ?? null;
            $added = 0; $errors = [];
            if ($files && is_array($files['name'])) {
                foreach ($files['name'] as $i => $orig) {
                    if (($files['error'][$i] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($files['tmp_name'][$i])) { if (($files['error'][$i] ?? 0) !== UPLOAD_ERR_NO_FILE) $errors[] = $orig; continue; }
                    if ($files['size'][$i] > 15 * 1024 * 1024) { $errors[] = "$orig (over 15 MB)"; continue; }
                    $tmp = $files['tmp_name'][$i];
                    $isPdf = strtolower(pathinfo((string)$orig, PATHINFO_EXTENSION)) === 'pdf' && str_starts_with((string)@file_get_contents($tmp, false, null, 0, 5), '%PDF');
                    if ($isPdf) {
                        $name = date('Ymd') . '-' . bin2hex(random_bytes(5)) . '.pdf';
                        $url = @move_uploaded_file($tmp, blog_dir() . '/' . $name) ? '/blog-img/' . $name : null;
                        $kind = 'pdf'; $w = $h = null;
                    } else {
                        $info = @getimagesize($tmp);
                        $url = blog_store_image($tmp); $kind = 'image';
                        $w = $info[0] ?? null; $h = $info[1] ?? null;
                        if ($w && $w > 1600) { $h = (int)round($h * 1600 / $w); $w = 1600; }
                    }
                    if (!$url) { $errors[] = "$orig (use JPG, PNG, WebP, GIF or PDF)"; continue; }
                    $base = pathinfo((string)$orig, PATHINFO_FILENAME);
                    qa_insert('media', ['id' => qa_id(), 'url' => $url, 'kind' => $kind, 'name' => qa_text($base, 120), 'alt' => $kind === 'image' ? qa_text(ucfirst(str_replace(['-', '_'], ' ', $base)), 200) : '',
                        'width' => $w, 'height' => $h, 'size' => (int)@filesize(blog_dir() . '/' . basename($url)), 'createdAt' => qa_now()]);
                    $added++;
                }
            }
            flash($added ? "$added file" . ($added > 1 ? 's' : '') . ' added.' . ($errors ? ' Not added: ' . implode(', ', $errors) : '') : 'Nothing was uploaded. ' . ($errors ? 'Problem with: ' . implode(', ', $errors) : 'Choose at least one file.'), $added ? 'ok' : 'err');
            go('tab=media');

        case 'media_update':
            qa_patch('media', $id, function (array $m) { $m['alt'] = qa_text($_POST['alt'] ?? '', 200); $m['name'] = qa_text($_POST['name'] ?? $m['name'], 120) ?: $m['name']; return $m; });
            flash('Saved.'); go('tab=media');

        case 'media_delete':
            $m = qa_find('media', $id);
            if ($m) @unlink(blog_dir() . '/' . basename((string)$m['url']));
            qa_update('media', fn(array $l) => array_values(array_filter($l, fn($x) => $x['id'] !== $id)));
            flash('File deleted. Pages or posts that used it will no longer show it.'); go('tab=media');

        // --- Team access (owner only; checked above) ---
        case 'team_add':
            $name = qa_text($_POST['name'] ?? '', 80);
            $email = strtolower(qa_text($_POST['email'] ?? '', 160));
            $perms = array_values(array_intersect(array_keys(TEAM_SECTIONS), (array)($_POST['perms'] ?? [])));
            if (mb_strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL)) { flash('Please enter a name and a valid email.', 'err'); go('tab=team'); }
            if ($email === strtolower(admin_email()) || team_by_email($email)) { flash('That email already has access.', 'err'); go('tab=team'); }
            if (!$perms) { flash('Choose at least one section this person can open.', 'err'); go('tab=team'); }
            $m = ['id' => qa_id(), 'name' => $name, 'email' => $email, 'perms' => $perms, 'active' => true, 'createdAt' => qa_now(), 'passwordHash' => null];
            qa_insert('admin-team', $m);
            team_invite($m);
            flash("Invitation sent to $email. They have 48 hours to choose a password."); go('tab=team');

        case 'team_update':
            $perms = array_values(array_intersect(array_keys(TEAM_SECTIONS), (array)($_POST['perms'] ?? [])));
            if (!$perms) { flash('Choose at least one section, or disable this person instead.', 'err'); go('tab=team&id=' . $id); }
            qa_patch('admin-team', $id, function (array $x) use ($perms) { $x['perms'] = $perms; $x['name'] = qa_text($_POST['name'] ?? $x['name'], 80) ?: $x['name']; return $x; });
            flash('Access updated.'); go('tab=team');

        case 'team_toggle':
            qa_patch('admin-team', $id, function (array $x) { $x['active'] = empty($x['active']); return $x; });
            $m = team_find($id);
            flash($m && !empty($m['active']) ? 'Access turned back on.' : 'Access turned off. They are signed out straight away.'); go('tab=team' . (!empty($_POST['back']) ? '&id=' . $id : ''));

        case 'team_resend':
            $m = team_find($id);
            if ($m && !empty($m['active'])) { team_invite($m, !empty($m['passwordHash'])); flash('Email sent to ' . $m['email'] . '.'); }
            go('tab=team' . (!empty($_POST['back']) ? '&id=' . $id : ''));

        case 'team_delete':
            qa_update('admin-team', fn(array $l) => array_values(array_filter($l, fn($x) => $x['id'] !== $id)));
            flash('Removed. That person can no longer sign in.'); go('tab=team');

        // --- Team member: change own password ---
        case 'my_password':
            $m = current_member();
            if (!$m) go();
            if (!password_verify((string)($_POST['current'] ?? ''), (string)$m['passwordHash'])) { flash('Your current password is wrong.', 'err'); go('tab=account'); }
            $p = (string)($_POST['password'] ?? '');
            if ($err = strong_enough($p)) { flash($err, 'err'); go('tab=account'); }
            if ($p !== (string)($_POST['password2'] ?? '')) { flash('The two new passwords do not match.', 'err'); go('tab=account'); }
            $hash = password_hash($p, PASSWORD_DEFAULT);
            qa_patch('admin-team', $m['id'], function (array $x) use ($hash) { $x['passwordHash'] = $hash; $x['passwordSetAt'] = qa_now(); return $x; });
            $_SESSION['upwv'] = team_pwv(team_find($m['id']));
            flash('Password changed. Other devices are signed out.'); go('tab=account');
    }
    go();
}

// ---------------------------------------------------------------------------
// Pages
// ---------------------------------------------------------------------------
$flash = $_SESSION['flash'] ?? null; unset($_SESSION['flash']);

function page_start(string $title, bool $app = true): void {
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<meta name="robots" content="noindex, nofollow"><meta name="qa-build" content="' . ADMIN_BUILD . '"><title>' . h($title) . ' · Qalb-E-Abbas Admin</title>'
       . '<link rel="icon" href="/favicon.ico" sizes="48x48"><link rel="icon" href="/assets/img/favicon-32.png" type="image/png" sizes="32x32"><link rel="stylesheet" href="/admin/admin.css?v=33"></head><body class="' . ($app ? 'app' : 'auth') . '">';
}
function flash_html(?array $f): string { return $f ? '<div class="flash flash--' . h($f[1]) . '" role="status">' . icon($f[1] === 'err' ? 'warn' : 'check') . '<span>' . h($f[0]) . '</span></div>' : ''; }

// ---- Sign in / setup -------------------------------------------------------
if (!logged_in()) {
    $a = admin_data();
    $token = (string)($_GET['setup'] ?? '');
    $invite = (string)($_GET['invite'] ?? '');
    page_start('Sign in', false);
    echo '<main class="auth__box"><div class="auth__brand"><img src="/assets/img/logo-wordmark-light.webp" alt="Qalb-E-Abbas" width="176" height="36"><small>Admin</small></div>' . flash_html($flash);
    if ($invite !== '') {
        $im = find_invite($invite);
        if ($im) {
            echo '<h1>Welcome, ' . h(explode(' ', (string)$im['name'])[0]) . '</h1><p class="muted">Choose a password for <b>' . h($im['email']) . '</b>. At least 10 characters, with letters and numbers.</p>'
               . '<form method="post" class="stack">' . csrf_field() . '<input type="hidden" name="do" value="team_set_password"><input type="hidden" name="token" value="' . h($invite) . '">'
               . '<label>New password<input type="password" name="password" autocomplete="new-password" required minlength="10"></label>'
               . '<label>Repeat password<input type="password" name="password2" autocomplete="new-password" required minlength="10"></label>'
               . '<button class="btn btn--primary btn--block">Save password &amp; sign in</button></form>';
        } else {
            echo '<h1>Link expired</h1><p class="muted">This invitation or reset link is no longer valid. Ask the owner to send a new invitation, or use "Forgot password" on the sign-in page.</p><a class="btn btn--ghost btn--block" href="/admin/">Back to sign in</a>';
        }
    } elseif ($token !== '') {
        $valid = !empty($a['setupHash']) && hash_equals($a['setupHash'], hash('sha256', $token)) && time() <= (int)($a['setupExpires'] ?? 0);
        if ($valid) {
            echo '<h1>Choose your password</h1><p class="muted">At least 10 characters, with letters and numbers.</p>'
               . '<form method="post" class="stack">' . csrf_field() . '<input type="hidden" name="do" value="set_password"><input type="hidden" name="token" value="' . h($token) . '">'
               . '<label>New password<input type="password" name="password" autocomplete="new-password" required minlength="10"></label>'
               . '<label>Repeat password<input type="password" name="password2" autocomplete="new-password" required minlength="10"></label>'
               . '<button class="btn btn--primary btn--block">Save password &amp; sign in</button></form>';
        } else {
            echo '<h1>Link expired</h1><p class="muted">This setup link is no longer valid. Request a new one below.</p>'
               . '<form method="post">' . csrf_field() . '<input type="hidden" name="do" value="send_setup"><button class="btn btn--primary btn--block">Email me a new setup link</button></form>';
        }
    } else {
        echo '<h1>Sign in</h1><p class="muted">Use your admin or team email and password.</p>'
           . '<form method="post" class="stack">' . csrf_field() . '<input type="hidden" name="do" value="login">'
           . '<label>Email<input type="email" name="email" autocomplete="username" required autofocus></label>'
           . '<label>Password<input type="password" name="password" autocomplete="current-password" required></label>'
           . '<button class="btn btn--primary btn--block">Sign in</button></form>'
           . '<details class="auth__forgot"><summary>Forgot password?</summary><form method="post" class="stack">' . csrf_field() . '<input type="hidden" name="do" value="send_setup">'
           . '<label>Your admin email<input type="email" name="email" autocomplete="username" required></label><button class="btn btn--ghost btn--block">Email me a reset link</button></form></details>';
    }
    echo '</main></body></html>';
    exit;
}

// ---- Logged in: layout -----------------------------------------------------
$tab = (string)($_GET['tab'] ?? 'dashboard');
if ($tab === 'live' && ($_GET['export'] ?? '') === 'subs' && can('live')) {
    $tz = lr_tz(); $t = fn($ts) => $ts ? (new DateTimeImmutable('@' . (int)$ts))->setTimezone($tz)->format('Y-m-d H:i') : '';
    $people = array_values((array)(qa_read('live-subs')['people'] ?? []));
    usort($people, fn($x, $y) => (int)$y['last'] <=> (int)$x['last']);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="live-room-people-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
    $safe = fn($v) => preg_match('/^[=+\-@]/', (string)$v) ? "'" . $v : (string)$v;
    fputcsv($out, ['Name', 'Email', 'Live alerts', 'Joins', 'First joined (UK)', 'Last joined (UK)', 'Unsubscribed (UK)'], ',', '"', '');
    foreach ($people as $p) fputcsv($out, [$safe($p['name']), $safe($p['email']), !empty($p['alerts']) ? 'yes' : 'no', (int)$p['joins'], $t($p['first'] ?? 0), $t($p['last'] ?? 0), $t($p['unsub'] ?? 0)], ',', '"', '');
    exit;
}
if ($tab === 'live' && isset($_GET['export']) && can('live')) {
    $sid = preg_replace('/[^a-f0-9]/', '', (string)($_GET['id'] ?? ''));
    $sess = null; foreach (qa_read('live-sessions') as $x) if (($x['id'] ?? '') === $sid) { $sess = $x; break; }
    if (!$sess) go('tab=live');
    $tz = lr_tz(); $t = fn($ts) => (new DateTimeImmutable('@' . (int)$ts))->setTimezone($tz)->format('Y-m-d H:i');
    $day = (new DateTimeImmutable('@' . (int)$sess['started']))->setTimezone($tz)->format('Y-m-d');
    if ($_GET['export'] === 'people') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="live-attendees-' . $day . '.csv"');
        $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Name', 'Role', 'Joined (UK)', 'Left (UK)', 'Minutes', 'Removed'], ',', '"', '');
        foreach ((array)$sess['people'] as $p) {
            $csvName = preg_match('/^[=+\-@]/', (string)$p['name']) ? "'" . $p['name'] : $p['name'];
            fputcsv($out, [$csvName, !empty($p['host']) ? 'Host' : 'Guest', $t($p['joined']), $p['left'] ? $t($p['left']) : '', $p['left'] ? (int)round(($p['left'] - $p['joined']) / 60) : '', !empty($p['removed']) ? 'yes' : ''], ',', '"', '');
        }
        exit;
    }
    header('Content-Type: text/plain; charset=utf-8');
    header('Content-Disposition: attachment; filename="live-chat-' . $day . '.txt"');
    echo ($sess['title'] ?: 'Live session') . ' — ' . $t($sess['started']) . " (UK time)\n\n";
    foreach ((array)$sess['chat'] as $c) echo '[' . (new DateTimeImmutable('@' . (int)$c['at']))->setTimezone($tz)->format('H:i') . '] ' . $c['name'] . ': ' . $c['text'] . "\n";
    exit;
}
$orders = qa_read('orders'); $enquiries = qa_read('enquiries'); $reviews = qa_read('reviews'); $settings = qa_settings();
$count = [
    'orders' => count(array_filter($orders, fn($o) => $o['status'] === 'new')),
    'enquiries' => count(array_filter($enquiries, fn($e) => $e['status'] === 'new')),
    'reviews' => count(array_filter($reviews, fn($r) => $r['status'] === 'pending')),
];
/** Move new enquiries that look like spam (qa_spam_reason) to the Spam folder. Returns how many moved. */
function spam_sweep(): int {
    $n = 0;
    qa_update('enquiries', function (array $l) use (&$n) {
        foreach ($l as &$e) {
            if (($e['status'] ?? '') !== 'new') continue;
            $why = qa_spam_reason((string)($e['name'] ?? ''), ($e['subject'] ?? '') . "\n" . ($e['product'] ?? '') . "\n" . ($e['message'] ?? ''));
            if ($why !== '') { $e['status'] = 'spam'; $e['spamReason'] = $why; $n++; }
        }
        return $l;
    });
    return $n;
}
// First visit after the spam filter was added: sort the existing enquiries once.
if (empty($settings['spamSweep1'])) {
    spam_sweep();
    qa_update('settings', function (array $st) { $st['spamSweep1'] = qa_now(); return $st; });
    $enquiries = qa_read('enquiries');
}
$count['investment'] = count(array_filter($enquiries, fn($e) => ($e['type'] ?? '') === 'investment' && $e['status'] === 'new'));
$count['manufacturing'] = count(array_filter($enquiries, fn($e) => ($e['type'] ?? '') === 'manufacturing' && $e['status'] === 'new'));
$assistLog = qa_read('assistant-log');
$members = qa_read('members');
$count['members'] = count(array_filter($members, fn($m) => ($m['status'] ?? '') === 'active' && empty($m['joinedGroup'])));
$count['assistant'] = count(array_filter($assistLog, fn($r) => ($r['hit'] ?? '') === '' && ($r['kind'] ?? '') === 'typed' && empty($r['handled']) && strtotime($r['at']) > time() - 30 * 86400));
$nav = ['dashboard' => ['Dashboard', 'home'], 'orders' => ['Bookings & orders', 'cart'], 'enquiries' => ['Enquiries', 'mail'], 'reviews' => ['Reviews', 'star'], 'prices' => ['Prices', 'tag'], 'members' => ['Members', 'users'], 'live' => ['Live room', 'video'], 'screen' => ['Live screen', 'screen'], 'assistant' => ['Assistant', 'bot'], 'blog' => ['Blog', 'pen'], 'freetools' => ['Free tools', 'gift'], 'media' => ['Media library', 'image'], 'seo' => ['SEO', 'search'], 'settings' => ['Settings', 'cog']];
if (is_owner()) { $nav = array_slice($nav, 0, -1, true) + ['payments' => ['Payments', 'money']] + array_slice($nav, -1, null, true); $nav['team'] = ['Team access', 'key']; }
else { unset($nav['settings']); $nav['account'] = ['My account', 'key']; }
$nav = array_filter($nav, fn($k) => can($k) || (in_array($k, ['team', 'payments'], true) && is_owner()), ARRAY_FILTER_USE_KEY);
if (!isset($nav[$tab])) $tab = 'dashboard';
$me = is_owner() ? ['name' => 'Owner', 'email' => admin_email()] : current_member();

page_start($nav[$tab][0]);
echo '<aside class="side"><div class="side__brand"><img src="/assets/img/logo-wordmark-light.webp" alt="Qalb-E-Abbas" width="150" height="31"><small>Admin</small></div><button type="button" class="side__menu" aria-expanded="false" aria-controls="side-panel" data-side-toggle>' . icon('menu') . '<span>' . h($nav[$tab][0]) . '</span></button>'
   . '<div class="side__scrim" data-side-close hidden></div><div class="side__panel" id="side-panel"><div class="side__phead"><img src="/assets/img/logo-wordmark-light.webp" alt="" width="130" height="27"><small>Admin</small></div><nav class="side__nav" id="side-nav" aria-label="Admin">';
// Menu groups: a small heading before the first item of each group
$groups = ['dashboard' => 'Overview', 'orders' => 'Business', 'enquiries' => 'Business', 'reviews' => 'Business', 'prices' => 'Business', 'members' => 'Business', 'live' => 'Live', 'screen' => 'Live', 'assistant' => 'Content', 'blog' => 'Content', 'freetools' => 'Content', 'media' => 'Content', 'seo' => 'Content', 'payments' => 'Settings', 'settings' => 'Settings', 'team' => 'Settings', 'account' => 'Settings'];
$shown = [];
foreach ($nav as $k => [$label, $ic]) {
    $g = $groups[$k] ?? null;
    if ($g && empty($shown[$g])) { $shown[$g] = true; echo '<span class="side__group">' . h($g) . '</span>'; }
    $n = $count[$k] ?? 0;
    echo '<a href="/admin/?tab=' . $k . '"' . ($k === $tab ? ' class="is-active" aria-current="page"' : '') . '><span class="side__ic">' . icon($ic) . '</span><span>' . h($label) . '</span>' . ($n ? '<em>' . $n . '</em>' : '') . '</a>';
}
echo '</nav><div class="side__foot"><a class="side__site" href="/" target="_blank" rel="noopener">' . icon('ext') . '<span>View website</span></a>'
   . '<div class="side__acct"><span class="side__av" aria-hidden="true">' . h(mb_strtoupper(mb_substr(trim((string)($me['name'] ?? '')) ?: 'A', 0, 1))) . '</span><span class="side__who"><b>' . h($me['name'] ?? '') . '</b><small>' . h($me['email'] ?? '') . '</small></span>'
   . '<form method="post">' . csrf_field() . '<input type="hidden" name="do" value="logout"><button class="side__out" title="Sign out" aria-label="Sign out">' . icon('out') . '</button></form></div></div></div></aside>'
   // Phones: the menu slides in from the left over the page; tap outside, press Esc or pick a page to close it.
   . '<script>(function(){var s=document.querySelector(".side"),b=s.querySelector("[data-side-toggle]"),sc=s.querySelector("[data-side-close]");'
   . 'function set(o){s.classList.toggle("is-open",o);b.setAttribute("aria-expanded",o);sc.hidden=!o;document.documentElement.classList.toggle("side-lock",o);}'
   . 'b.addEventListener("click",function(){set(!s.classList.contains("is-open"));});sc.addEventListener("click",function(){set(false);});'
   . 'document.addEventListener("keydown",function(e){if(e.key==="Escape"&&s.classList.contains("is-open")){set(false);b.focus();}});'
   . 'matchMedia("(min-width: 901px)").addEventListener("change",function(m){if(m.matches)set(false);});'
   . 'var n=s.querySelector(".side__nav"),a=n&&n.querySelector("a.is-active");if(a&&a.offsetTop+a.offsetHeight>n.clientHeight)n.scrollTop=a.offsetTop-n.clientHeight/2;})();</script>';
echo '<main class="main">' . flash_html($flash);

$id = preg_replace('/[^a-f0-9]/', '', (string)($_GET['id'] ?? ''));
$q = trim((string)($_GET['q'] ?? ''));
$filter = (string)($_GET['f'] ?? '');

function matches(array $row, string $q, array $fields): bool {
    if ($q === '') return true;
    foreach ($fields as $f) {
        $v = $row;
        foreach (explode('.', $f) as $k) $v = is_array($v) ? ($v[$k] ?? '') : '';
        if (is_string($v) && stripos($v, $q) !== false) return true;
    }
    return false;
}
function toolbar(string $tab, array $filters, string $current, string $q, string $placeholder): string {
    $out = '<div class="toolbar"><div class="chips">';
    foreach ($filters as $k => $label) $out .= '<a class="chip' . ($k === $current ? ' is-on' : '') . '" href="/admin/?tab=' . $tab . ($k ? '&f=' . $k : '') . ($q ? '&q=' . urlencode($q) : '') . '">' . h($label) . '</a>';
    $out .= '</div><form class="search" method="get"><input type="hidden" name="tab" value="' . $tab . '">' . ($current ? '<input type="hidden" name="f" value="' . h($current) . '">' : '')
          . '<input type="search" name="q" value="' . h($q) . '" placeholder="' . h($placeholder) . '"></form></div>';
    return $out;
}
function empty_state(string $text): string { return '<div class="empty">' . h($text) . '</div>'; }

// ===========================================================================
// DASHBOARD
// ===========================================================================
if ($tab === 'dashboard') {
    $tz = new DateTimeZone('Europe/London');
    $now = new DateTimeImmutable('now', $tz);
    $today = new DateTimeImmutable('today', $tz);
    $monthStart = (new DateTimeImmutable('first day of this month 00:00', $tz))->getTimestamp();
    $dayOf = fn($iso) => (new DateTimeImmutable('@' . (int)strtotime((string)$iso)))->setTimezone($tz)->format('Y-m-d');
    $days = function (int $n) use ($today): array { $d = []; for ($i = $n - 1; $i >= 0; $i--) $d[$today->modify("-$i day")->format('Y-m-d')] = 0; return $d; };

    // Paid revenue: this month per currency, and per day for the chart (main currency).
    $revenue = []; $paidDay = []; $curTotal = [];
    foreach ($orders as $o) {
        if ($o['payment'] !== 'paid') continue;
        $at = $o['paidAt'] ?? $o['createdAt']; $cur = $o['priced']['currency']; $c = (int)($o['paidCents'] ?? $o['priced']['totalCents']);
        if (strtotime($at) >= $monthStart) $revenue[$cur] = ($revenue[$cur] ?? 0) + $c;
        $paidDay[$cur][$dayOf($at)] = ($paidDay[$cur][$dayOf($at)] ?? 0) + $c;
        $curTotal[$cur] = ($curTotal[$cur] ?? 0) + $c;
    }
    arsort($curTotal);
    $mainCur = $curTotal ? (string)array_key_first($curTotal) : 'USD';
    $rev = $revenue ? implode(' + ', array_map(fn($c, $v) => qa_money($v, $c), array_keys($revenue), $revenue)) : qa_money(0, $mainCur);
    $awaiting = count(array_filter($orders, fn($o) => $o['payment'] === 'awaiting' && $o['status'] !== 'cancelled'));
    $upcoming = array_filter($orders, fn($o) => $o['kind'] === 'booking' && !in_array($o['status'], ['completed', 'cancelled'], true) && ($o['submission']['date'] ?? '') >= date('Y-m-d'));
    usort($upcoming, fn($a, $b) => strcmp($a['submission']['date'] . $a['submission']['time'], $b['submission']['date'] . $b['submission']['time']));

    $count14 = function (array $rows) use ($days, $dayOf): array { $d = $days(14); foreach ($rows as $r) { $k = $dayOf($r['createdAt'] ?? ''); if (isset($d[$k])) $d[$k]++; } return array_values($d); };
    $spark = function (array $v): string {
        $max = max(1, max($v)); $n = count($v); $pts = [];
        foreach ($v as $i => $y) $pts[] = round($i * 100 / max(1, $n - 1), 2) . ',' . round(26 - $y / $max * 22, 2);
        return '<svg class="spark" viewBox="0 0 100 28" preserveAspectRatio="none" aria-hidden="true"><polyline points="' . implode(' ', $pts) . '" fill="none" stroke="currentColor" stroke-width="1.6" vector-effect="non-scaling-stroke" stroke-linejoin="round" stroke-linecap="round"/></svg>';
    };

    $hr = (int)$now->format('G');
    $hello = $hr < 12 ? 'Good morning' : ($hr < 18 ? 'Good afternoon' : 'Good evening');
    $first = is_owner() ? '' : explode(' ', trim((string)($me['name'] ?? '')))[0];
    echo '<header class="head dash-head dash-hero"><div><span class="dash-hero__eyebrow">Overview</span><h1>Dashboard</h1><p class="muted">' . h($hello . ($first !== '' ? ', ' . $first : '') . ' · ' . $now->format('l j F Y, H:i')) . ' UK time</p></div><div class="dash-head__actions">'
       . '<a class="btn btn--ghost btn--sm" href="/" target="_blank" rel="noopener">' . icon('ext') . 'View website</a>'
       . (can('orders') ? '<a class="btn btn--primary btn--sm" href="/admin/?tab=orders">Bookings &amp; orders</a>' : '') . '</div></header>';

    // Key numbers
    $m = [];
    $metric = fn(string $href, string $label, string $value, string $sub, string $chart = '', string $ic = '') => '<a class="metric" href="' . $href . '"><span class="metric__label">' . ($ic ? '<span class="metric__ic">' . icon($ic) . '</span>' : '') . $label . '</span><b class="metric__val">' . h($value) . '</b><span class="metric__foot"><span>' . $sub . '</span>' . $chart . '</span></a>';
    if (can('orders')) {
        $d14 = $days(14); foreach ($paidDay[$mainCur] ?? [] as $k => $c) if (isset($d14[$k])) $d14[$k] += $c;
        $m[] = $metric('/admin/?tab=orders&f=paid', 'Paid this month', $rev, $awaiting ? $awaiting . ' awaiting payment' : 'Last 14 days', $spark(array_values($d14)), 'money');
        $m[] = $metric('/admin/?tab=orders&f=new', 'New bookings &amp; orders', (string)$count['orders'], count($orders) . ' in total', $spark($count14($orders)), 'cart');
    }
    if (can('enquiries')) $m[] = $metric('/admin/?tab=enquiries&f=new', 'New enquiries', number_format($count['enquiries']), 'Last 14 days', $spark($count14(array_filter($enquiries, fn($e) => ($e['status'] ?? '') !== 'spam'))), 'mail');
    if (can('live')) {
        $lp = (array)(qa_read('live-subs')['people'] ?? []);
        $lpWeek = count(array_filter($lp, fn($p) => (int)($p['last'] ?? 0) >= time() - 7 * 86400));
        $m[] = $metric('/admin/?tab=live#live-people', 'Live room people', (string)count($lp), $lpWeek . ' active this week', '', 'users');
    }
    if ($m) echo '<div class="metrics">' . implode('', $m) . '</div>';

    // Revenue chart + inbox
    $inbox = [];
    if (is_owner() && using_temp_password()) $inbox[] = '<li class="inbox__warn"><a href="/admin/?tab=settings#login"><span class="dot dot--red"></span><span class="grow">You are using the temporary password<small>Choose your own password in Settings</small></span>' . icon('arrow') . '</a></li>';
    if (!is_owner()) {}
    elseif (!$settings['stripeSecret'] && !($settings['paypalClientId'] && $settings['paypalSecret'])) $inbox[] = '<li class="inbox__warn"><a href="/admin/?tab=payments"><span class="dot dot--amber"></span><span class="grow">Card payments are off<small>Add Stripe keys in Payments' . ($settings['manualPayments'] ? '. Until then clients send a request and you email a payment link' : '') . '</small></span>' . icon('arrow') . '</a></li>';
    elseif ($settings['stripeSecret'] && !$settings['stripeWebhook']) $inbox[] = '<li class="inbox__warn"><a href="/admin/?tab=payments"><span class="dot dot--amber"></span><span class="grow">Add the Stripe webhook secret<small>So payments are confirmed automatically</small></span>' . icon('arrow') . '</a></li>';
    $row = fn(string $href, string $label, int $n) => '<li><a href="' . $href . '"><span class="grow">' . $label . '</span><span class="inbox__n' . ($n ? ' is-on' : '') . '">' . number_format($n) . '</span></a></li>';
    if (can('orders')) $inbox[] = $row('/admin/?tab=orders&f=awaiting', 'Orders awaiting payment', $awaiting);
    if (can('reviews')) $inbox[] = $row('/admin/?tab=reviews&f=pending', 'Reviews to approve', (int)$count['reviews']);
    if (can('enquiries')) $inbox[] = $row('/admin/?tab=enquiries&f=manufacturing', 'Manufacturing requests', (int)$count['manufacturing']);
    if (can('enquiries')) $inbox[] = $row('/admin/?tab=enquiries&f=investment', 'Investment applications', (int)$count['investment']);
    if (can('members') && !empty($count['members'])) $inbox[] = $row('/admin/?tab=members', 'Members to add to the group', (int)$count['members']);

    $top = [];
    if (can('orders')) {
        $d30 = $days(30); $prev = 0; $prevStart = $today->modify('-59 day')->format('Y-m-d'); $prevEnd = $today->modify('-30 day')->format('Y-m-d');
        foreach ($paidDay[$mainCur] ?? [] as $k => $c) { if (isset($d30[$k])) $d30[$k] += $c; elseif ($k >= $prevStart && $k <= $prevEnd) $prev += $c; }
        $sum = array_sum($d30); $max = max(1, max($d30)); $bars = ''; $i = 0;
        foreach ($d30 as $k => $c) {
            $hgt = $c ? max(2, round($c / $max * 100, 2)) : 0;
            $bars .= '<rect x="' . ($i * 10 + 1.5) . '" y="' . (100 - $hgt) . '" width="7" height="' . $hgt . '" rx="1.5"><title>' . h(date('j M', strtotime($k)) . ': ' . qa_money($c, $mainCur)) . '</title></rect>';
            $i++;
        }
        $delta = $prev > 0 ? round(($sum - $prev) / $prev * 100) : null;
        $keys = array_keys($d30);
        $top[] = '<section class="card chart"><div class="card__head"><h2>Revenue</h2><span class="muted">Last 30 days · ' . h($mainCur) . '</span></div>'
            . '<div class="chart__sum"><b>' . h(qa_money($sum, $mainCur)) . '</b>' . ($delta !== null ? '<span class="delta ' . ($delta >= 0 ? 'is-up' : 'is-down') . '">' . ($delta >= 0 ? '+' : '') . $delta . '%</span><small>vs previous 30 days</small>' : '<small>paid orders</small>') . '</div>'
            . '<div class="chart__plot"><span class="chart__max">' . h(qa_money($sum ? max($d30) : 0, $mainCur)) . '</span><svg viewBox="0 0 300 100" preserveAspectRatio="none" role="img" aria-label="Paid revenue per day, last 30 days"><line x1="0" y1="0" x2="300" y2="0"/><line x1="0" y1="50" x2="300" y2="50"/><line x1="0" y1="100" x2="300" y2="100"/>' . $bars . '</svg>'
            . ($sum ? '' : '<p class="chart__empty">No paid orders in the last 30 days</p>') . '</div>'
            . '<div class="chart__x"><span>' . date('j M', strtotime($keys[0])) . '</span><span>' . date('j M', strtotime($keys[15])) . '</span><span>Today</span></div></section>';
    }
    if ($inbox) $top[] = '<section class="card inbox"><div class="card__head"><h2>Inbox</h2></div><ul class="inbox__list">' . implode('', $inbox) . '</ul></section>';
    if ($top) echo '<div class="dash-row' . (count($top) > 1 ? '' : ' dash-row--one') . '">' . implode('', $top) . '</div>';

    echo '<div class="grid2 dash-grid">';
    if (can('orders')) { echo '<section class="card"><div class="card__head"><h2>Upcoming consultations</h2><a href="/admin/?tab=orders&f=booking">View all</a></div>';
    if (!$upcoming) echo empty_state('No upcoming consultations.');
    else {
        echo '<ul class="list">';
        foreach (array_slice($upcoming, 0, 6) as $o) {
            $d = DateTimeImmutable::createFromFormat('Y-m-d', $o['submission']['date']);
            echo '<li><a href="/admin/?tab=orders&id=' . h($o['id']) . '"><span class="date"><b>' . ($d ? $d->format('j') : '') . '</b>' . ($d ? $d->format('M') : '') . '</span><span class="grow"><b>' . h($o['submission']['customer']['name']) . '</b><small>' . h($o['priced']['title']) . ' · ' . h($o['submission']['time']) . ' UK</small></span>' . badge($o['payment'], PAYMENT_STATUS) . '</a></li>';
        }
        echo '</ul>';
    }
    echo '</section>'; }
    if (can('enquiries')) { echo '<section class="card"><div class="card__head"><h2>Latest enquiries</h2><a href="/admin/?tab=enquiries">View all</a></div>';
    $realEnq = array_values(array_filter($enquiries, fn($e) => ($e['status'] ?? '') !== 'spam'));
    if (!$realEnq) echo empty_state('No enquiries yet.');
    else {
        echo '<ul class="list">';
        foreach (array_slice($realEnq, 0, 6) as $e) {
            echo '<li><a href="/admin/?tab=enquiries&id=' . h($e['id']) . '"><span class="av av--ini av--sm" aria-hidden="true">' . h(mb_strtoupper(mb_substr(trim((string)$e['name']) ?: '?', 0, 1))) . '</span><span class="grow"><b>' . h($e['name']) . '</b><small>' . h($e['subject'] ?: ($e['topic'] ?: $e['source'])) . ' · ' . ago($e['createdAt']) . '</small></span>' . badge($e['status'], ENQ_STATUS) . '</a></li>';
        }
        echo '</ul>';
    }
    echo '</section>'; }
    echo '</div>';
    if (!can('orders') && !can('enquiries')) echo '<section class="card"><h2>Welcome, ' . h(explode(' ', (string)($me['name'] ?? ''))[0]) . '</h2><p class="muted">Use the menu to open the sections you have access to.</p></section>';

    if (can('orders')) { echo '<section class="card"><div class="card__head"><h2>Latest orders</h2><a href="/admin/?tab=orders">View all</a></div>';
    $recent = array_slice($orders, 0, 6);
    if (!$recent) echo empty_state('No bookings or orders yet.');
    else {
        echo '<div class="table table--stack"><table><thead><tr><th>Reference</th><th>Client</th><th>What</th><th class="num">Total</th><th>Payment</th><th>Status</th></tr></thead><tbody>';
        foreach ($recent as $o) {
            echo '<tr onclick="location=\'/admin/?tab=orders&id=' . h($o['id']) . '\'"><td><a href="/admin/?tab=orders&id=' . h($o['id']) . '">' . h($o['ref']) . '</a><small>' . ago($o['createdAt']) . '</small></td><td data-label="Client">' . h($o['submission']['customer']['name']) . '</td><td data-label="What">' . h($o['priced']['title']) . '</td><td data-label="Total" class="num">' . h(qa_money($o['priced']['totalCents'], $o['priced']['currency'])) . '</td><td data-label="Payment">' . badge($o['payment'], PAYMENT_STATUS) . '</td><td data-label="Status">' . badge($o['status'], ORDER_STATUS) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</section>'; }
}

// ===========================================================================
// ORDERS
// ===========================================================================
if ($tab === 'orders' && $id) {
    $o = qa_find('orders', $id);
    if (!$o) { echo empty_state('Order not found.'); }
    else {
        $s = $o['submission']; $c = $s['customer']; $p = $o['priced'];
        echo '<a class="back" href="/admin/?tab=orders">' . icon('back') . 'All bookings &amp; orders</a>';
        echo '<header class="head"><div><h1>' . h($p['title']) . '</h1><p class="muted">' . h($o['ref']) . ' · ' . ($o['kind'] === 'booking' ? 'Consultation booking' : 'Service order') . ' · ' . when($o['createdAt']) . '</p></div><div class="head__badges">' . badge($o['payment'], PAYMENT_STATUS) . badge($o['status'], ORDER_STATUS) . '</div></header>';
        echo '<div class="grid2 grid2--wide"><div class="stack">';
        echo '<section class="card"><h2>' . ($o['kind'] === 'booking' ? 'Consultation' : 'Services') . '</h2><dl class="dl">';
        if ($o['kind'] === 'booking') {
            $d = DateTimeImmutable::createFromFormat('Y-m-d', $s['date']);
            echo '<dt>Type</dt><dd>' . h($p['lines'][0]['name']) . '</dd><dt>Preferred date</dt><dd>' . h($d ? $d->format('l j F Y') : $s['date']) . '</dd><dt>Preferred time</dt><dd>' . h($s['time']) . ' UK time</dd>';
            if (!empty($s['topic'])) echo '<dt>From page</dt><dd>' . h($s['topic']) . '</dd>';
        } else {
            foreach ($p['lines'] as $l) echo '<dt>' . h($l['name']) . ($l['quantity'] > 1 ? ' × ' . (int)$l['quantity'] : '') . ($l['note'] ? '<small>' . h($l['note']) . '</small>' : '') . '</dt><dd>' . h(qa_money($l['lineCents'], $p['currency'])) . '</dd>';
        }
        echo '<dt class="dl__total">Total</dt><dd class="dl__total">' . h(qa_money($p['totalCents'], $p['currency'])) . '</dd></dl></section>';
        $msg = $o['kind'] === 'booking' ? ($s['message'] ?? '') : ($s['notes'] ?? '');
        echo '<section class="card"><h2>Client</h2><dl class="dl"><dt>Name</dt><dd>' . h($c['name']) . '</dd><dt>Email</dt><dd><a href="mailto:' . h($c['email']) . '?subject=' . rawurlencode($p['title'] . ' (' . $o['ref'] . ')') . '">' . h($c['email']) . '</a></dd>'
           . '<dt>Phone / WhatsApp</dt><dd>' . ($c['phone'] ? '<a href="https://wa.me/' . h(preg_replace('/\D/', '', $c['phone'])) . '" target="_blank" rel="noopener">' . h($c['phone']) . '</a>' : '—') . '</dd><dt>Country</dt><dd>' . h($c['country'] ?: '—') . '</dd></dl>'
           . ($msg ? '<h3>' . ($o['kind'] === 'booking' ? 'Message' : 'Notes') . '</h3><p class="pre">' . h($msg) . '</p>' : '') . '</section>';
        echo '<section class="card"><h2>History</h2><ul class="log">';
        foreach (array_reverse($o['log'] ?? []) as $l) echo '<li><span>' . when($l['at']) . '</span>' . h($l['text']) . '</li>';
        echo '</ul></section></div>';

        echo '<section class="card card--sticky"><h2>Update</h2><form method="post" class="stack">' . csrf_field() . '<input type="hidden" name="do" value="order_update"><input type="hidden" name="id" value="' . h($o['id']) . '">'
           . '<label>Status<select name="status">';
        foreach (ORDER_STATUS as $k => [$label]) echo '<option value="' . $k . '"' . ($k === $o['status'] ? ' selected' : '') . '>' . h($label) . '</option>';
        echo '</select></label><label>Payment<select name="payment">';
        foreach (PAYMENT_STATUS as $k => [$label]) echo '<option value="' . $k . '"' . ($k === $o['payment'] ? ' selected' : '') . '>' . h($label) . '</option>';
        echo '</select></label><label>Internal note <small>(only you see this)</small><textarea name="note" rows="5">' . h($o['note'] ?? '') . '</textarea></label>'
           . '<button class="btn btn--primary btn--block">Save changes</button></form>';
        if ($o['payment'] === 'awaiting') echo '<p class="hint">' . icon('money') . 'Not paid yet. Email the client a payment link (for example a Stripe Payment Link) or bank details, then set Payment to “Paid”.</p>';
        if (!empty($o['paymentId'])) echo '<p class="hint">Payment ID: <code>' . h($o['paymentId']) . '</code></p>';
        echo '<a class="btn btn--ghost btn--block" href="mailto:' . h($c['email']) . '?subject=' . rawurlencode($p['title'] . ' (' . $o['ref'] . ')') . '">' . icon('mail') . 'Email client</a>'
           . '<form method="post" onsubmit="return confirm(\'Delete this order permanently?\')">' . csrf_field() . '<input type="hidden" name="do" value="order_delete"><input type="hidden" name="id" value="' . h($o['id']) . '"><button class="linkbtn linkbtn--danger">Delete order</button></form>'
           . '</section></div>';
    }
} elseif ($tab === 'orders') {
    echo '<header class="head"><div><h1>Bookings &amp; orders</h1><p class="muted">Consultation bookings and cart orders from the website.</p></div></header>';
    echo toolbar('orders', ['' => 'All', 'new' => 'New', 'booking' => 'Consultations', 'order' => 'Service orders', 'awaiting' => 'Awaiting payment', 'paid' => 'Paid', 'completed' => 'Completed', 'cancelled' => 'Cancelled'], $filter, $q, 'Search name, email or reference…');
    $list = array_filter($orders, function ($o) use ($filter, $q) {
        $ok = match ($filter) {
            'new' => $o['status'] === 'new', 'booking', 'order' => $o['kind'] === $filter, 'awaiting', 'paid' => $o['payment'] === $filter,
            'completed', 'cancelled' => $o['status'] === $filter, default => true,
        };
        return $ok && matches($o, $q, ['ref', 'submission.customer.name', 'submission.customer.email', 'priced.title']);
    });
    if (!$list) echo empty_state($orders ? 'Nothing matches.' : 'No bookings or orders yet. They appear here as soon as a client books or checks out.');
    else {
        echo '<div class="card card--flush"><div class="table"><table><thead><tr><th>Reference</th><th>Client</th><th>What</th><th>When</th><th>Total</th><th>Payment</th><th>Status</th></tr></thead><tbody>';
        foreach ($list as $o) {
            $when = $o['kind'] === 'booking' ? h($o['submission']['date'] . ' ' . $o['submission']['time']) : '—';
            echo '<tr onclick="location=\'/admin/?tab=orders&id=' . h($o['id']) . '\'"><td><a href="/admin/?tab=orders&id=' . h($o['id']) . '">' . h($o['ref']) . '</a><small>' . ago($o['createdAt']) . '</small></td><td>' . h($o['submission']['customer']['name']) . '<small>' . h($o['submission']['customer']['email']) . '</small></td><td>' . h($o['priced']['title']) . '</td><td>' . $when . '</td><td>' . h(qa_money($o['priced']['totalCents'], $o['priced']['currency'])) . '</td><td>' . badge($o['payment'], PAYMENT_STATUS) . '</td><td>' . badge($o['status'], ORDER_STATUS) . '</td></tr>';
        }
        echo '</tbody></table></div></div>';
    }
}

// ===========================================================================
// ENQUIRIES
// ===========================================================================
if ($tab === 'enquiries' && $id) {
    $e = qa_find('enquiries', $id);
    if (!$e) echo empty_state('Enquiry not found.');
    else {
        echo '<a class="back" href="/admin/?tab=enquiries">' . icon('back') . 'All enquiries</a>';
        echo '<header class="head"><div><h1>' . h($e['subject'] ?: ($e['topic'] ?: 'Enquiry')) . '</h1><p class="muted">' . h($e['ref']) . ' · ' . h($e['source']) . ' · ' . when($e['createdAt']) . '</p></div><div class="head__badges">' . badge($e['status'], ENQ_STATUS) . '</div></header>';
        if (($e['status'] ?? '') === 'spam') echo '<div class="notice">' . icon('warn') . '<p><b>Marked as spam' . (!empty($e['spamReason']) ? ': ' . h($e['spamReason']) : '') . '.</b> If this is a real client, change the status to New below.</p></div>';
        echo '<div class="grid2 grid2--wide"><div class="stack"><section class="card"><h2>From</h2><dl class="dl"><dt>Name</dt><dd>' . h($e['name']) . '</dd><dt>Email</dt><dd><a href="mailto:' . h($e['email']) . '?subject=' . rawurlencode('Re: ' . ($e['subject'] ?: 'Your enquiry') . ' (' . $e['ref'] . ')') . '">' . h($e['email']) . '</a></dd>'
           . '<dt>Phone</dt><dd>' . ($e['phone'] ? '<a href="https://wa.me/' . h(preg_replace('/\D/', '', $e['phone'])) . '" target="_blank" rel="noopener">' . h($e['phone']) . '</a>' : '—') . '</dd>' . (!empty($e['country']) ? '<dt>Country</dt><dd>' . h($e['country']) . '</dd>' : '') . ($e['topic'] ? '<dt>Topic</dt><dd>' . h($e['topic']) . '</dd>' : '') . '</dl>'
           . (!empty($e['invest']) ? '<h3>Investment</h3><dl class="dl"><dt>Market</dt><dd>' . h($e['invest']['market'] ?? '') . '</dd><dt>Amount</dt><dd>' . h($e['invest']['amount'] ?? '') . '</dd><dt>Risk level</dt><dd>' . h($e['invest']['risk'] ?? '') . '</dd><dt>Time horizon</dt><dd>' . h($e['invest']['horizon'] ?? '') . '</dd><dt>Risk warning</dt><dd>' . (!empty($e['invest']['riskAcknowledged']) ? 'Accepted' : '—') . '</dd></dl>' : '')
           . (!empty($e['product']) ? '<h3>Product</h3><p><b>' . h($e['product']) . '</b></p>' : '')
           . ($e['message'] ? '<h3>' . (($e['type'] ?? '') === 'manufacturing' ? 'Product description' : 'Message') . '</h3><p class="pre">' . h($e['message']) . '</p>' : '')
           . (!empty($e['photo']) ? '<h3>Product picture</h3><a href="/admin/?kind=enquiry&photo=' . h($e['id']) . '" target="_blank" rel="noopener"><img class="enq-photo" src="/admin/?kind=enquiry&photo=' . h($e['id']) . '" alt="Product picture" loading="lazy"></a>' : '') . '</section>';
        if (!empty($e['assessment'])) {
            $a = $e['assessment'];
            echo '<section class="card"><h2>Assessment result</h2><div class="score"><b>' . (int)$a['score'] . '%</b><span>' . h($a['level']) . '<small>' . h($a['path']) . '</small></span></div><dl class="dl">';
            foreach ($a['scores'] as $s) echo '<dt>' . h($s['area']) . '</dt><dd><span class="bar"><i style="width:' . (int)$s['score'] . '%"></i></span>' . (int)$s['score'] . '%</dd>';
            echo '<dt>Country</dt><dd>' . h($a['country'] ?: '—') . '</dd><dt>Age group</dt><dd>' . h($a['ageGroup'] ?: '—') . '</dd><dt>Educational updates</dt><dd>' . ($a['marketingOptIn'] ? 'Yes' : 'No') . '</dd></dl>';
            if ($a['blockers']) echo '<h3>Top priorities</h3><ul class="bul"><li>' . implode('</li><li>', array_map('h', $a['blockers'])) . '</li></ul>';
            if ($a['next']['title']) echo '<h3>Next step: ' . h($a['next']['title']) . '</h3><p>' . h($a['next']['text']) . '</p>';
            echo '<details><summary>All answers (' . count($a['answers']) . ')</summary><dl class="dl dl--answers">';
            foreach ($a['answers'] as $k => $v) echo '<dt>' . h($k . ' · ' . $v['question']) . '</dt><dd>' . h($v['answer']) . '</dd>';
            echo '</dl></details></section>';
        }
        echo '</div><section class="card card--sticky"><h2>Update</h2><form method="post" class="stack">' . csrf_field() . '<input type="hidden" name="do" value="enquiry_update"><input type="hidden" name="id" value="' . h($e['id']) . '"><label>Status<select name="status">';
        foreach (ENQ_STATUS as $k => [$label]) echo '<option value="' . $k . '"' . ($k === $e['status'] ? ' selected' : '') . '>' . h($label) . '</option>';
        echo '</select></label><label>Internal note<textarea name="note" rows="5">' . h($e['note'] ?? '') . '</textarea></label><button class="btn btn--primary btn--block">Save</button></form>'
           . '<a class="btn btn--ghost btn--block" href="mailto:' . h($e['email']) . '?subject=' . rawurlencode('Re: ' . ($e['subject'] ?: 'Your enquiry') . ' (' . $e['ref'] . ')') . '">' . icon('mail') . 'Reply by email</a>'
           . '<form method="post" onsubmit="return confirm(\'Delete this enquiry permanently?\')">' . csrf_field() . '<input type="hidden" name="do" value="enquiry_delete"><input type="hidden" name="id" value="' . h($e['id']) . '"><button class="linkbtn linkbtn--danger">Delete enquiry</button></form></section></div>';
    }
} elseif ($tab === 'enquiries') {
    echo '<header class="head"><div><h1>Enquiries</h1><p class="muted">Contact form messages, manufacturing requests, investment applications and assessment results.</p></div></header>';
    echo toolbar('enquiries', ['' => 'All', 'new' => 'New', 'contact' => 'Contact form', 'assessment' => 'Assessments', 'manufacturing' => 'Manufacturing', 'investment' => 'Investing', 'replied' => 'Replied', 'closed' => 'Closed', 'spam' => 'Spam'], $filter, $q, 'Search name, email or text…');
    $spamN = count(array_filter($enquiries, fn($e) => ($e['status'] ?? '') === 'spam'));
    echo '<div class="spam-bar"><p class="muted">' . icon('check') . 'Bot protection is on: messages sent by bots are refused, and messages that look like spam go to <a href="/admin/?tab=enquiries&f=spam">Spam</a> (' . number_format($spamN) . ') without emailing you.</p><div class="btn-row">'
       . '<form method="post">' . csrf_field() . '<input type="hidden" name="do" value="spam_scan"><button class="btn btn--ghost btn--sm">Scan new enquiries for spam</button></form>'
       . ($spamN ? '<form method="post" onsubmit="return confirm(\'Delete all ' . $spamN . ' spam enquiries permanently?\')">' . csrf_field() . '<input type="hidden" name="do" value="spam_delete_all"><button class="btn btn--ghost btn--sm btn--danger">Delete all spam</button></form>' : '')
       . '</div></div>';
    $list = array_filter($enquiries, function ($e) use ($filter, $q) {
        $ok = match ($filter) { 'new', 'replied', 'closed', 'spam' => $e['status'] === $filter, 'contact', 'assessment', 'manufacturing', 'investment' => ($e['type'] ?? '') === $filter && $e['status'] !== 'spam', default => $e['status'] !== 'spam' };
        return $ok && matches($e, $q, ['ref', 'name', 'email', 'subject', 'message', 'topic', 'product', 'country', 'phone']);
    });
    if (!$list) echo empty_state($enquiries ? 'Nothing matches.' : 'No enquiries yet.');
    else {
        echo '<div class="card card--flush"><div class="table"><table><thead><tr><th>From</th><th>Subject</th><th>Type</th><th>Received</th><th>Status</th></tr></thead><tbody>';
        foreach ($list as $e) {
            echo '<tr' . ($e['status'] === 'new' ? ' class="is-new"' : '') . ' onclick="location=\'/admin/?tab=enquiries&id=' . h($e['id']) . '\'"><td><a href="/admin/?tab=enquiries&id=' . h($e['id']) . '">' . h($e['name']) . '</a><small>' . h($e['email']) . '</small></td><td>' . h($e['subject'] ?: ($e['topic'] ?: '—')) . '<small>' . h(mb_strimwidth((string)$e['message'], 0, 90, '…')) . '</small></td><td>' . (['assessment' => 'Assessment', 'manufacturing' => 'Manufacturing', 'investment' => 'Investing'][$e['type'] ?? ''] ?? 'Contact') . '</td><td>' . ago($e['createdAt']) . '</td><td>' . badge($e['status'], ENQ_STATUS) . '</td></tr>';
        }
        echo '</tbody></table></div></div>';
    }
}

// ===========================================================================
// REVIEWS
// ===========================================================================
function stars(int $n): string { return '<span class="stars" aria-label="' . $n . ' out of 5">' . str_repeat('★', $n) . '<i>' . str_repeat('★', 5 - $n) . '</i></span>'; }
function avatar(array $r): string {
    if ($r['photo']) return '<img class="av" src="/admin/?photo=' . h($r['id']) . '" alt="">';
    $ini = implode('', array_map(fn($p) => mb_substr($p, 0, 1), array_slice(preg_split('/\s+/', trim($r['name'])), 0, 2)));
    return '<span class="av av--ini">' . h(mb_strtoupper($ini)) . '</span>';
}
if ($tab === 'reviews' && $id) {
    $r = qa_find('reviews', $id);
    if (!$r) echo empty_state('Review not found.');
    else {
        echo '<a class="back" href="/admin/?tab=reviews">' . icon('back') . 'All reviews</a>';
        echo '<header class="head"><div><h1>Review from ' . h($r['name']) . '</h1><p class="muted">' . h($r['ref']) . ' · ' . when($r['createdAt']) . ' · ' . h($r['email']) . '</p></div><div class="head__badges">' . badge($r['status'], REVIEW_STATUS) . '</div></header>';
        echo '<form method="post" enctype="multipart/form-data" class="grid2 grid2--wide">' . csrf_field() . '<input type="hidden" name="do" value="review_update"><input type="hidden" name="id" value="' . h($r['id']) . '">';
        echo '<section class="card stack"><h2>Edit before publishing</h2><p class="muted">Only fix spelling or remove private details — keep the client\'s meaning.</p>'
           . '<div class="row2"><label>Name shown<input name="name" value="' . h($r['name']) . '" maxlength="80"></label><label>Country<input name="country" value="' . h($r['country']) . '" maxlength="60"></label></div>'
           . '<div class="row2"><label>Service shown<input name="service" value="' . h($r['service']) . '" maxlength="80"></label><label>Flag code <small>(gb, pk, us…)</small><input name="flag" value="' . h($r['flag']) . '" maxlength="2"></label></div>'
           . '<div class="row2"><label>Show on page<select name="page">';
        foreach (QA_REVIEW_KEYS as $k => $label) echo '<option value="' . $k . '"' . ($k === $r['page'] ? ' selected' : '') . '>' . h($label) . '</option>';
        echo '</select></label><label>Rating<select name="rating">';
        for ($i = 5; $i >= 1; $i--) echo '<option value="' . $i . '"' . ($i === (int)$r['rating'] ? ' selected' : '') . '>' . $i . ' star' . ($i > 1 ? 's' : '') . '</option>';
        echo '</select></label></div><label>Review text<textarea name="text" rows="7" maxlength="1200">' . h($r['text']) . '</textarea></label>'
           . '<label class="check"><input type="checkbox" name="featured" value="1"' . (!empty($r['featured']) ? ' checked' : '') . '> Show first in its section</label>'
           . '<label>' . ($r['photo'] ? 'Replace photo' : 'Add the client\'s photo') . ' <small>(JPG, PNG, WebP or iPhone photo — resized automatically; square works best)</small><input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>'
           . ($r['photo'] ? '<label class="check"><input type="checkbox" name="remove_photo" value="1"> Remove the photo</label>' : '')
           . '</section>';
        echo '<section class="card card--sticky stack"><h2>Preview</h2><figure class="rvp">' . stars((int)$r['rating']) . '<blockquote>' . h($r['text']) . '</blockquote><figcaption>' . avatar($r) . '<span><b>' . h($r['name']) . '</b><small>' . h(implode(' · ', array_filter([$r['country'], $r['service']]))) . '</small></span></figcaption></figure>'
           . '<p class="hint">' . icon('check') . 'The client agreed that we may publish their name, photo, country and review.</p>'
           . '<button class="btn btn--primary btn--block" name="status" value="approved">' . icon('check') . ($r['status'] === 'approved' ? 'Save (stays live)' : 'Approve &amp; publish') . '</button>'
           . ($r['status'] !== 'rejected' ? '<button class="btn btn--ghost btn--block" name="status" value="' . ($r['status'] === 'approved' ? 'pending' : 'rejected') . '">' . ($r['status'] === 'approved' ? 'Unpublish' : 'Reject') . '</button>' : '<button class="btn btn--ghost btn--block" name="status" value="pending">Move back to waiting</button>')
           . '</section></form>';
        echo '<form method="post" class="danger-row" onsubmit="return confirm(\'Delete this review and its photo permanently?\')">' . csrf_field() . '<input type="hidden" name="do" value="review_delete"><input type="hidden" name="id" value="' . h($r['id']) . '"><button class="linkbtn linkbtn--danger">Delete review</button></form>';
    }
} elseif ($tab === 'reviews' && isset($_GET['new'])) {
    echo '<a class="back" href="/admin/?tab=reviews">' . icon('back') . 'All reviews</a>';
    echo '<header class="head"><div><h1>Add a real review</h1><p class="muted">For a review a client sent you by WhatsApp, email or in person. Use their own words.</p></div></header>';
    echo '<form method="post" enctype="multipart/form-data" class="card stack narrow">' . csrf_field() . '<input type="hidden" name="do" value="review_add">'
       . '<div class="row2"><label>Client name *<input name="name" maxlength="80" required></label><label>Country<input name="country" maxlength="60" placeholder="e.g. United Kingdom"></label></div>'
       . '<div class="row2"><label>Service or course<input name="service" maxlength="80" placeholder="e.g. Amazon account creation"></label><label>Client email <small>(private)</small><input type="email" name="email" maxlength="120"></label></div>'
       . '<div class="row2"><label>Show on page *<select name="page">';
    foreach (QA_REVIEW_KEYS as $k => $label) echo '<option value="' . $k . '">' . h($label) . '</option>';
    echo '</select></label><label>Rating<select name="rating"><option value="5">5 stars</option><option value="4">4 stars</option><option value="3">3 stars</option><option value="2">2 stars</option><option value="1">1 star</option></select></label></div>'
       . '<label>Review (client\'s own words) *<textarea name="text" rows="6" maxlength="1200" required></textarea></label>'
       . '<label>Client photo <small>(optional — any phone photo; resized automatically, square works best)</small><input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>'
       . '<label class="check"><input type="checkbox" name="featured" value="1"> Show first in its section</label>'
       . '<label class="check"><input type="checkbox" name="confirm" value="1" required> This is a real client or student, these are their words, and they agreed that we may publish their name, photo and review.</label>'
       . '<button class="btn btn--primary">' . icon('check') . 'Add &amp; publish</button></form>';
} elseif ($tab === 'reviews' && $filter === 'samples') {
    $samples = json_decode((string)@file_get_contents(__DIR__ . '/../api/_samples.json'), true) ?: [];
    $hidden = (array)$settings['hiddenSampleKeys'];
    $realCount = [];
    foreach ($reviews as $r) if ($r['status'] === 'approved') $realCount[$r['page']] = ($realCount[$r['page']] ?? 0) + 1;
    echo '<header class="head"><div><h1>Reviews</h1><p class="muted">Sample (placeholder) reviews shown on the website with a “Sample review” badge.</p></div><a class="btn btn--primary" href="/admin/?tab=reviews&new=1">+ Add a real review</a></header>';
    echo toolbar('reviews', ['' => 'All', 'pending' => 'Waiting for approval', 'approved' => 'Live', 'rejected' => 'Rejected', 'samples' => 'Sample reviews'], $filter, '', 'Search name or text…');
    echo '<div class="notice notice--info">' . icon('star') . '<p>Sample reviews are placeholders written by us, so they can\'t carry a real person\'s name or photo. Replace them with real reviews: <b>Add a real review</b>, or share <a href="/leave-review" target="_blank" rel="noopener">qalbeabbas.com/leave-review</a>. A page hides its samples automatically once it has 3 real reviews.</p></div>';
    if ($settings['hideSamples']) echo '<div class="notice">' . icon('warn') . '<p>All samples are hidden (Settings → “Hide all sample reviews”).</p></div>';
    foreach ($samples as $key => $list) {
        if (!$list) continue;
        $isHidden = $settings['hideSamples'] || in_array($key, $hidden, true) || ($realCount[$key] ?? 0) >= 3;
        echo '<details class="card"><summary><h2>' . h(QA_REVIEW_KEYS[$key] ?? $key) . '</h2><small>' . count($list) . ' samples · ' . (int)($realCount[$key] ?? 0) . ' real</small>'
           . '<span style="margin-left:auto">' . ($isHidden ? '<span class="badge badge--grey">Hidden on website</span>' : '<span class="badge badge--amber">Shown on website</span>') . '</span></summary>'
           . '<form method="post" style="margin:14px 0">' . csrf_field() . '<input type="hidden" name="do" value="samples_toggle"><input type="hidden" name="key" value="' . h($key) . '"><button class="btn btn--ghost btn--sm">' . (in_array($key, $hidden, true) ? 'Show samples on this page' : 'Hide samples on this page') . '</button></form><ul class="list">';
        foreach ($list as $sm) echo '<li style="padding:10px 0">' . stars((int)$sm['rating']) . ' <small class="muted">' . h($sm['service']) . '</small><br>' . h($sm['text']) . '</li>';
        echo '</ul></details>';
    }
} elseif ($tab === 'reviews') {
    echo '<header class="head"><div><h1>Reviews</h1><p class="muted">Real reviews from <a href="/leave-review" target="_blank" rel="noopener">/leave-review</a> or added by you. Approved reviews appear on the website within a minute.</p></div><a class="btn btn--primary" href="/admin/?tab=reviews&new=1">+ Add a real review</a></header>';
    if (!$settings['hideSamples']) echo '<div class="notice notice--info">' . icon('star') . '<p>Sample reviews are still shown on the website (with a “Sample review” badge). A section stops showing samples once it has 3 approved real reviews — or hide all samples now in <a href="/admin/?tab=settings">Settings</a>.</p></div>';
    echo toolbar('reviews', ['' => 'All', 'pending' => 'Waiting for approval', 'approved' => 'Live', 'rejected' => 'Rejected', 'samples' => 'Sample reviews'], $filter, $q, 'Search name or text…');
    $list = array_filter($reviews, fn($r) => ($filter === '' || $r['status'] === $filter) && matches($r, $q, ['name', 'email', 'text', 'service']));
    if (!$list) echo empty_state($reviews ? 'Nothing matches.' : 'No reviews yet. Share the link qalbeabbas.com/leave-review with your clients and students.');
    else {
        echo '<div class="rv-grid">';
        foreach ($list as $r) {
            // Card: stars + status on one line, the review, then the person (full width), then date and page; buttons line up at the bottom.
            echo '<article class="card rv"><div class="rv__head">' . stars((int)$r['rating']) . badge($r['status'], REVIEW_STATUS) . '</div>'
               . '<p class="rv__text">' . h(mb_strimwidth($r['text'], 0, 260, '…')) . '</p>'
               . '<div class="rv__top">' . avatar($r) . '<span class="grow"><b title="' . h($r['name']) . '">' . h($r['name']) . '</b><small>' . h(implode(' · ', array_filter([$r['country'], $r['service']]))) . '</small></span></div>'
               . '<small class="muted rv__when">' . ago($r['createdAt']) . ' · shows on: ' . h(QA_REVIEW_KEYS[$r['page']] ?? $r['page']) . '</small>'
               . '<div class="rv__actions"><a class="btn btn--ghost btn--sm" href="/admin/?tab=reviews&id=' . h($r['id']) . '">Edit</a>';
            if ($r['status'] !== 'approved') echo '<form method="post">' . csrf_field() . '<input type="hidden" name="do" value="review_update"><input type="hidden" name="id" value="' . h($r['id']) . '"><input type="hidden" name="back" value="1"><button class="btn btn--primary btn--sm" name="status" value="approved">Approve</button></form>';
            if ($r['status'] === 'pending') echo '<form method="post">' . csrf_field() . '<input type="hidden" name="do" value="review_update"><input type="hidden" name="id" value="' . h($r['id']) . '"><input type="hidden" name="back" value="1"><button class="btn btn--ghost btn--sm" name="status" value="rejected">Reject</button></form>';
            echo '</div></article>';
        }
        echo '</div>';
    }
}

// ===========================================================================
// PRICES
// ===========================================================================
if ($tab === 'prices') {
    $cat = qa_catalog(); $cons = qa_consultations(); $raw = qa_catalog_raw(); $ov = qa_price_overrides();
    $changed = count($ov['items']) + count($ov['consultations']);
    echo '<header class="head"><div><h1>Prices</h1><p class="muted">Change a price and press Save — the website and checkout use it within about a minute. Leave a box as it is to keep the standard price.</p></div>'
       . ($changed ? '<form method="post" onsubmit="return confirm(\'Put every price back to the standard price list?\')">' . csrf_field() . '<input type="hidden" name="do" value="prices_reset"><button class="btn btn--ghost btn--sm">Reset all (' . $changed . ' changed)</button></form>' : '') . '</header>';
    echo '<form method="post" class="stack">' . csrf_field() . '<input type="hidden" name="do" value="prices_save">';
    $field = function (string $name, $value, $default, string $currency) {
        $sym = ['USD' => '$', 'GBP' => '£', 'EUR' => '€'][$currency] ?? $currency . ' ';
        $diff = abs((float)$value - (float)$default) > 0.001;
        return '<span class="price' . ($diff ? ' is-changed' : '') . '"><i>' . h($sym) . '</i><input type="number" name="' . h($name) . '" value="' . h(rtrim(rtrim(number_format((float)$value, 2, '.', ''), '0'), '.')) . '" min="0" step="0.01" inputmode="decimal"></span>'
             . ($diff ? '<small class="was">standard ' . h($sym . rtrim(rtrim(number_format((float)$default, 2, '.', ''), '0'), '.')) . '</small>' : '');
    };
    echo '<section class="card"><h2>Consultations</h2><div class="prices">';
    foreach ($cons as $slug => $c) echo '<div class="prices__row"><span><b>' . h($c['name']) . '</b><small>' . (int)$c['minutes'] . ' min</small></span>' . $field("c[$slug]", $c['price'], $c['defaultPrice'], $c['currency']) . '</div>';
    echo '</div></section>';
    $byPage = [];
    foreach ($cat as $sku => $it) if (empty($it['stateCode'])) $byPage[$it['page']][$it['group']][] = $it;
    foreach ($byPage as $page => $groups) {
        $title = $raw['pages'][$page]['title'] ?? ucfirst($page);
        echo '<details class="card"' . ($changed && array_filter(array_merge(...array_values($groups)), fn($i) => isset($ov['items'][$i['sku']])) ? ' open' : '') . '><summary><h2>' . h($title) . '</h2><small>' . count(array_merge(...array_values($groups))) . ' services</small></summary>';
        foreach ($groups as $g => $items) {
            echo '<h3>' . h($g) . '</h3><div class="prices">';
            foreach ($items as $it) {
                echo '<div class="prices__row"><span><b>' . h($it['name']) . '</b><small>' . h(implode(' · ', array_filter([$it['from'] ? 'From price' : null, $it['unit'] ? 'per ' . preg_replace('/^per /', '', $it['unit']) : null]))) . '</small></span>'
                   . ($it['price'] === null ? '<span class="muted">On request</span>' : $field("p[{$it['sku']}]", $it['price'], $it['defaultPrice'], $it['currency'])) . '</div>';
            }
            echo '</div>';
        }
        echo '</details>';
    }
    echo '<details class="card"><summary><h2>US LLC — state filing fees</h2><small>' . count($raw['usStateFees']['states'] ?? []) . ' states</small></summary><div class="prices prices--cols">';
    foreach ($cat as $sku => $it) if (!empty($it['stateCode'])) echo '<div class="prices__row"><span><b>' . h(str_replace('US LLC state filing fee — ', '', $it['name'])) . '</b></span>' . $field("p[$sku]", $it['price'], $it['defaultPrice'], 'USD') . '</div>';
    echo '</div></details>';
    echo '<div class="savebar"><span class="muted">Prices are charged in the currency shown. Google may show old prices until the next site update.</span><button class="btn btn--primary">Save prices</button></div></form>';
}

// ===========================================================================
// BLOG
// ===========================================================================
function preview_link(array $p): string {
    $key = (string)(admin_data()['previewKey'] ?? '');
    if ($key === '') { $key = bin2hex(random_bytes(16)); qa_update('admin', function (array $a) use ($key) { $a['previewKey'] ??= $key; return $a; }); $key = (string)admin_data()['previewKey']; }
    return '/blog/' . $p['slug'] . '?preview=' . hash_hmac('sha256', $p['id'], $key);
}
function post_badge(array $p): string {
    if (($p['status'] ?? '') !== 'published') return '<span class="badge badge--grey">Draft</span>';
    return blog_is_live($p) ? '<span class="badge badge--green">Published</span>' : '<span class="badge badge--blue">Scheduled</span>';
}
const SEO_CHART_JS = '<script>document.querySelectorAll(".lc[data-pts]").forEach(function(f){var p=JSON.parse(f.dataset.pts),n=p.length;if(n<2)return;var plot=f.querySelector(".lc__in"),cr=f.querySelector(".lc__cross"),dot=f.querySelector(".lc__dot"),tip=f.querySelector(".lc__tip"),lo=+f.dataset.lo,hi=+f.dataset.hi,low=f.dataset.lower==="1",dec=+f.dataset.dec,u=f.dataset.unit;'
    . 'var M=["Jan","Feb","Mar","Apr","May","Jun","Jul","Aug","Sep","Oct","Nov","Dec"];function fd(s){var d=s.split("-");return +d[2]+" "+M[+d[1]-1]+" "+d[0];}'
    . 'function show(x){var r=plot.getBoundingClientRect(),fr=Math.min(1,Math.max(0,(x-r.left)/r.width)),i=Math.round(fr*(n-1)),v=+p[i][1],y=(v-lo)/(hi-lo);if(low)y=1-y;var top=(160-8-y*144)/160*100,left=i/(n-1)*100;'
    . 'cr.style.left=dot.style.left=left+"%";dot.style.top=top+"%";tip.textContent=fd(p[i][0])+" · "+v.toLocaleString(undefined,{maximumFractionDigits:dec})+" "+u;tip.style.left=Math.min(82,Math.max(18,left))+"%";cr.hidden=dot.hidden=tip.hidden=false;}'
    . 'function hide(){cr.hidden=dot.hidden=tip.hidden=true;}plot.addEventListener("pointermove",function(e){show(e.clientX);});plot.addEventListener("pointerleave",hide);'
    . 'plot.tabIndex=0;var k=n-1;plot.addEventListener("keydown",function(e){if(e.key!=="ArrowLeft"&&e.key!=="ArrowRight")return;e.preventDefault();k=Math.max(0,Math.min(n-1,k+(e.key==="ArrowRight"?1:-1)));var r=plot.getBoundingClientRect();show(r.left+k/(n-1)*r.width);});plot.addEventListener("blur",hide);});</script>';

/** Line chart for one measure over time: [[Y-m-d, value], …]. $markers = dates you changed something. */
function seo_chart(array $pts, string $title, string $unit, array $markers = [], bool $lowerBetter = false, int $dec = 0, bool $zoom = false): string {
    if (count($pts) < 2) return '<div class="lc lc--empty"><b>' . h($title) . '</b><p class="muted">Not enough days yet to draw a trend.</p></div>';
    $vals = array_map(fn($p) => (float)$p[1], $pts);
    $max = max($vals); $min = $lowerBetter ? min($vals) : 0.0;
    if ($lowerBetter) { $lo = $min; $hi = $max; } elseif ($zoom) { $lo = max(0.0, floor(min($vals) - 5)); $hi = min(100.0, ceil($max + 2)); } else { $lo = 0.0; $hi = $max > 0 ? $max : 1.0; }
    if ($hi - $lo < 1e-9) { $hi = $lo + 1; }
    $n = count($pts); $W = 600; $H = 160;
    $xy = function (int $i, float $v) use ($n, $W, $H, $lo, $hi, $lowerBetter) {
        $y = ($v - $lo) / ($hi - $lo);
        if ($lowerBetter) $y = 1 - $y;   // position: 1 is best, drawn at the top
        return [round($i / ($n - 1) * $W, 1), round($H - 8 - $y * ($H - 16), 1)];
    };
    $line = ''; foreach ($pts as $i => $p) { [$x, $y] = $xy($i, (float)$p[1]); $line .= ($i ? 'L' : 'M') . $x . ' ' . $y; }
    $area = $line . "L$W $H L0 $H Z";
    $marks = '';
    $idx = array_flip(array_map(fn($p) => $p[0], $pts));
    foreach (array_unique($markers) as $d) if (isset($idx[$d])) { $x = round($idx[$d] / ($n - 1) * $W, 1); $marks .= '<line class="lc__mark" x1="' . $x . '" y1="0" x2="' . $x . '" y2="' . $H . '"/>'; }
    $fmt = fn(float $v) => $dec ? number_format($v, $dec) : number_format($v);
    $d = fn(string $iso) => date('j M', strtotime($iso));
    $rows = ''; foreach (array_reverse($pts) as $p) $rows .= '<tr><td>' . h(date('j M Y', strtotime($p[0]))) . '</td><td>' . $fmt((float)$p[1]) . '</td></tr>';
    $topLabel = $lowerBetter ? $fmt($lo) : $fmt($hi); $botLabel = $lowerBetter ? $fmt($hi) : $fmt($lo);
    return '<figure class="lc" data-pts="' . h(json_encode($pts)) . '" data-unit="' . h($unit) . '" data-dec="' . $dec . '" data-lo="' . $lo . '" data-hi="' . $hi . '" data-lower="' . ($lowerBetter ? 1 : 0) . '"><figcaption><b>' . h($title) . '</b></figcaption>'
        . '<div class="lc__plot"><span class="lc__y lc__y--top">' . h($topLabel) . '</span><span class="lc__y lc__y--bot">' . h($botLabel) . '</span>'
        . '<div class="lc__in"><svg viewBox="0 0 ' . $W . ' ' . $H . '" preserveAspectRatio="none" role="img" aria-label="' . h($title) . ', ' . h($d($pts[0][0])) . ' to ' . h($d($pts[$n - 1][0])) . '">'
        . '<line class="lc__grid" x1="0" y1="8" x2="' . $W . '" y2="8"/><line class="lc__grid" x1="0" y1="' . ($H / 2) . '" x2="' . $W . '" y2="' . ($H / 2) . '"/><line class="lc__base" x1="0" y1="' . ($H - 0.5) . '" x2="' . $W . '" y2="' . ($H - 0.5) . '"/>'
        . $marks . ($zoom ? '' : '<path class="lc__area" d="' . $area . '"/>') . '<path class="lc__line" d="' . $line . '"/></svg>'
        . '<span class="lc__cross" hidden></span><span class="lc__dot" hidden></span><span class="lc__tip" hidden></span></div></div>'
        . '<div class="lc__x"><span>' . h($d($pts[0][0])) . '</span><span>' . h($d($pts[intdiv($n, 2)][0])) . '</span><span>' . h($d($pts[$n - 1][0])) . '</span></div>'
        . '<details class="lc__table"><summary>Show as table</summary><div class="table"><table><thead><tr><th>Day</th><th>' . h(ucfirst($unit)) . '</th></tr></thead><tbody>' . $rows . '</tbody></table></div></details></figure>';
}

/** "+12%" with an arrow; green when it is better. Position: lower is better. */
function seo_delta(float $now, float $prev, bool $lowerBetter = false, string $kind = 'pct'): string {
    if ($kind === 'pct' && $prev <= 0) return $now > 0 ? '<span class="delta is-up">▲ new</span>' : '<span class="delta is-flat">no change</span>';
    $diff = $kind === 'pct' ? ($now - $prev) / $prev * 100 : $now - $prev;
    if (abs($diff) < ($kind === 'pct' ? 0.5 : ($kind === 'int' ? 0.5 : 0.05))) return '<span class="delta is-flat">no change</span>';
    $better = $lowerBetter ? $diff < 0 : $diff > 0;
    $txt = $kind === 'pct' ? ($diff > 0 ? '+' : '−') . round(abs($diff)) . '%' : ($kind === 'pp' ? ($diff > 0 ? '+' : '−') . number_format(abs($diff), 1) . ' pts' : ($diff > 0 ? '+' : '−') . number_format(abs($diff), $kind === 'int' ? 0 : 1));
    return '<span class="delta ' . ($better ? 'is-up' : 'is-down') . '" title="' . ($better ? 'Better' : 'Worse') . ' than the period before">' . ($better ? '▲ ' : '▼ ') . $txt . '</span>';
}

/** "Changed / save" behaviour for the row editors (Images, Buttons): counts changed rows, sends only those. */
function dirty_form_js(string $sel, string $noun): string {
    return '<script>(function(){var f=document.querySelector(' . json_encode($sel) . ');if(!f)return;var lab=f.querySelector("[data-alt-dirty]");'
        . 'function upd(){var n=0;f.querySelectorAll(".alt-row").forEach(function(r){var d=false;r.querySelectorAll("[data-orig]").forEach(function(el){if(el.value!==el.dataset.orig)d=true;});r.classList.toggle("is-dirty",d);if(d)n++;});if(lab)lab.textContent=n?n+" ' . $noun . '"+(n>1?"s":"")+" changed":"No changes yet";return n;}'
        . 'f.addEventListener("input",function(e){var c=e.target.parentNode.querySelector("[data-cnt]");if(c&&e.target.maxLength>0&&e.target.closest(".alt-row__field")){var n=e.target.value.length;c.textContent=n+" / 125";c.className=n>125?"bad":"";}var t=e.target.closest(".lk-row")&&e.target.matches("[data-lk-text]");if(t)e.target.closest(".lk-row").querySelector(".lk-btn").textContent=e.target.value;upd();});'
        . 'f.addEventListener("change",upd);'
        . 'f.addEventListener("submit",function(e){f.dataset.sent=1;if(e.submitter&&e.submitter.name==="reset")return;f.querySelectorAll(".alt-row:not(.is-dirty) input,.alt-row:not(.is-dirty) select").forEach(function(el){el.disabled=true;});});'
        . 'window.addEventListener("beforeunload",function(e){if(upd()&&!f.dataset.sent){e.preventDefault();e.returnValue="";}});})();</script>';
}
function words_badge(int $w): string { [$c, $l] = seo_words_band($w); return '<span class="badge badge--' . $c . '" title="' . $l . ' · about ' . max(1, (int)round($w / 200)) . ' min read">' . number_format($w) . ' words</span>'; }
function score_badge(int $s): string { return '<span class="badge badge--' . ($s >= 80 ? 'green' : ($s >= 50 ? 'amber' : 'red')) . '">SEO ' . $s . '</span>'; }

if ($tab === 'blog' && ($id || isset($_GET['new']))) {
    $p = $id ? qa_find('posts', $id) : null;
    if ($id && !$p) { echo empty_state('Post not found.'); }
    else {
        $p ??= ['id' => '', 'title' => '', 'slug' => '', 'status' => 'draft', 'publishedAt' => null, 'excerpt' => '', 'content' => '', 'category' => 'Amazon', 'tags' => [],
            'cover' => '', 'coverAlt' => '', 'author' => 'Qalb-E-Abbas Team', 'authorIsPerson' => false, 'featured' => false, 'seoTitle' => '', 'seoDescription' => '',
            'keyword' => '', 'canonical' => '', 'noindex' => false, 'faqs' => [], 'ctaTitle' => '', 'ctaText' => '', 'ctaButton' => '', 'ctaLink' => ''];
        $pubLocal = $p['publishedAt'] ? (new DateTimeImmutable($p['publishedAt']))->setTimezone(new DateTimeZone('Europe/London'))->format('Y-m-d\TH:i') : '';
        echo '<a class="back" href="/admin/?tab=blog">' . icon('back') . 'All posts</a>';
        echo '<header class="head"><div><h1>' . ($p['id'] ? 'Edit post' : 'New post') . '</h1>' . ($p['id'] ? '<p class="muted">' . post_badge($p) . ' Last saved ' . ago($p['updatedAt'] ?? null) . '</p>' : '<p class="muted">Write, add images, then check the SEO panel on the right.</p>') . '</div>'
           . ($p['id'] ? '<div class="head__badges">' . (blog_is_live($p) ? '<a class="btn btn--ghost btn--sm" href="/blog/' . h($p['slug']) . '" target="_blank" rel="noopener">' . icon('ext') . 'View live</a>' : '<a class="btn btn--ghost btn--sm" href="' . h(preview_link($p)) . '" target="_blank" rel="noopener">' . icon('ext') . 'Preview</a>') . '</div>' : '') . '</header>';
        echo '<form method="post" id="post-form" class="editor">' . csrf_field() . '<input type="hidden" name="do" value="post_save"><input type="hidden" name="id" value="' . h($p['id']) . '">';
        // Main column
        echo '<div class="stack">';
        echo '<section class="card stack"><label>Title *<input name="title" value="' . h($p['title']) . '" maxlength="160" required class="input--lg" placeholder="e.g. How to Start Selling on Amazon UK in 2026"></label>'
           . '<label>Short summary <small>(shown under the title and on the blog page — 1–2 sentences)</small><textarea name="excerpt" rows="2" maxlength="400">' . h($p['excerpt']) . '</textarea></label></section>';
        echo '<section class="card card--flush"><div class="ed-bar" id="ed-bar">'
           . '<button data-cmd="h2" title="Heading">H2</button><button data-cmd="h3" title="Sub-heading">H3</button><button data-cmd="p" title="Normal text">¶</button><span></span>'
           . '<button data-cmd="bold" title="Bold"><b>B</b></button><button data-cmd="italic" title="Italic"><i>I</i></button><button data-cmd="underline" title="Underline"><u>U</u></button><span></span>'
           . '<button data-cmd="insertUnorderedList" title="Bullet list">• List</button><button data-cmd="insertOrderedList" title="Numbered list">1. List</button><button data-cmd="blockquote" title="Quote">“ ”</button><span></span>'
           . '<button data-cmd="link" title="Add link">Link</button><button data-cmd="unlink" title="Remove link">Unlink</button><button data-cmd="image" title="Insert image">Image</button><button data-cmd="video" title="YouTube video">Video</button><button data-cmd="table" title="Table">Table</button><span></span>'
           . '<button data-cmd="removeFormat" title="Clear formatting">Clear</button><button data-cmd="undo" title="Undo">↶</button><button data-cmd="redo" title="Redo">↷</button><button data-cmd="source" title="Edit HTML">&lt;/&gt;</button>'
           . '<em id="ed-status"></em></div>'
           . '<div id="ed" class="ed" contenteditable="true">' . ($p['content'] ?: '<p><br></p>') . '</div><textarea id="ed-src" class="ed-src" hidden></textarea><textarea name="content" hidden></textarea></section>';
        echo '<section class="card stack"><h2>FAQs <small class="muted">(optional — can appear as rich results on Google)</small></h2><div id="faqs" class="stack">';
        foreach ($p['faqs'] as $f) echo '<div class="faq-row"><input name="faq_q[]" value="' . h($f['q']) . '" maxlength="200" placeholder="Question"><textarea name="faq_a[]" rows="2" maxlength="1000" placeholder="Answer">' . h($f['a']) . '</textarea><button type="button" class="linkbtn linkbtn--danger" data-faq-del>Remove</button></div>';
        echo '</div><button class="btn btn--ghost btn--sm" id="faq-add" type="button">+ Add a question</button></section>';
        echo '<details class="card"><summary><h2>Call-to-action box</h2><small>shown at the end of the post</small></summary><div class="stack" style="margin-top:14px">'
           . '<div class="row2"><label>Heading<input name="ctaTitle" value="' . h($p['ctaTitle']) . '" placeholder="Need expert help with this?"></label><label>Button text<input name="ctaButton" value="' . h($p['ctaButton']) . '" placeholder="Book Consultation — $50"></label></div>'
           . '<div class="row2"><label>Text<input name="ctaText" value="' . h($p['ctaText']) . '" placeholder="Book a one-to-one consultation with our team…"></label><label>Button link<input name="ctaLink" value="' . h($p['ctaLink']) . '" placeholder="/book-consultation?topic=amazon"></label></div></div></details>';
        echo '</div>';
        // Side column
        echo '<aside class="stack editor__side">';
        echo '<section class="card stack"><h2>Publish</h2>'
           . '<label>Publish date &amp; time <small>(UK time — a future date schedules the post)</small><input type="datetime-local" name="publishedAt" value="' . h($pubLocal) . '"></label>'
           . '<label class="check"><input type="checkbox" name="featured" value="1"' . ($p['featured'] ? ' checked' : '') . '> Feature at the top of the blog page</label>'
           . '<div class="row2 row2--tight"><button class="btn btn--ghost" name="status" value="draft">Save draft</button><button class="btn btn--primary" name="status" value="published">' . icon('check') . ($p['status'] === 'published' ? 'Update' : 'Publish') . '</button></div>'
           . '<small class="muted">Tip: Ctrl/Cmd + S saves.</small></section>';
        echo '<section class="card stack"><h2>Cover image</h2><img id="cover-img" class="cover-prev" src="' . h($p['cover']) . '" alt=""' . ($p['cover'] ? '' : ' hidden') . '><input type="hidden" name="cover" value="' . h($p['cover']) . '">'
           . '<div class="row2 row2--tight"><button class="btn btn--ghost btn--sm" id="cover-btn" type="button">Upload image</button><button class="btn btn--ghost btn--sm" id="cover-remove" type="button"' . ($p['cover'] ? '' : ' hidden') . '>Remove</button></div>'
           . '<label>Alt text <small>(describe the image)</small><input name="coverAlt" value="' . h($p['coverAlt']) . '" maxlength="160"></label><small class="muted">Best size: 1200 × 675 px (16:9). Large photos are resized and converted to WebP automatically.</small></section>';
        echo '<section class="card stack"><h2>Category &amp; author</h2><label>Category<select name="category">';
        foreach (BLOG_CATEGORIES as $c) echo '<option' . ($c === $p['category'] ? ' selected' : '') . '>' . h($c) . '</option>';
        echo '</select></label><label>Tags <small>(comma separated)</small><input name="tags" value="' . h(implode(', ', $p['tags'])) . '" placeholder="amazon fba, uk vat"></label>'
           . '<label>Author<input name="author" value="' . h($p['author']) . '" maxlength="80"></label><label class="check"><input type="checkbox" name="authorIsPerson" value="1"' . ($p['authorIsPerson'] ? ' checked' : '') . '> The author is a person (not the company)</label></section>';
        echo '<section class="card stack"><h2>SEO</h2>'
           . '<div class="gprev"><span id="g-url"></span><b id="g-title"></b><p id="g-desc"></p></div>'
           . '<label>Focus keyword <small>(what people type into Google)</small><input name="keyword" value="' . h($p['keyword']) . '" maxlength="80" placeholder="e.g. amazon fba uk"></label>'
           . '<label>Meta title <span class="count"></span><input name="seoTitle" value="' . h($p['seoTitle']) . '" maxlength="80"></label>'
           . '<label>Meta description <span class="count"></span><textarea name="seoDescription" rows="3" maxlength="200">' . h($p['seoDescription']) . '</textarea></label>'
           . '<label>URL <small>qalbeabbas.com/blog/…</small><input name="slug" value="' . h($p['slug']) . '" maxlength="80" pattern="[a-z0-9-]*"></label>'
           . '<div id="seo-live" class="seo-live"></div>'
           . '<details><summary><b>Advanced</b></summary><div class="stack" style="margin-top:10px"><label>Canonical URL <small>(only if this post was first published elsewhere)</small><input name="canonical" value="' . h($p['canonical']) . '" placeholder="https://…"></label>'
           . '<label class="check"><input type="checkbox" name="noindex" value="1"' . ($p['noindex'] ? ' checked' : '') . '> Hide from Google (noindex)</label></div></details></section>';
        if ($p['id']) {
            $chk = blog_seo_checks($p);
            echo '<section class="card stack"><h2>Full SEO check <small class="muted">(after last save)</small></h2>' . score_badge($chk['score']) . '<ul class="checks">';
            foreach ($chk['checks'] as $c) echo '<li class="' . ($c['ok'] ? 'is-ok' : 'is-no') . '">' . h($c['text']) . '</li>';
            echo '</ul></section>';
        }
        echo '</aside></form>';
        if ($p['id']) echo '<form method="post" class="danger-row" onsubmit="return confirm(\'Delete this post permanently?\')">' . csrf_field() . '<input type="hidden" name="do" value="post_delete"><input type="hidden" name="id" value="' . h($p['id']) . '"><button class="linkbtn linkbtn--danger">Delete post</button></form>';
        echo '<script src="/admin/editor.js?v=2" defer></script>';
    }
} elseif ($tab === 'blog') {
    $posts = blog_posts();
    echo '<header class="head"><div><h1>Blog</h1><p class="muted">Write articles that bring visitors from Google. Published posts appear on <a href="/blog" target="_blank" rel="noopener">/blog</a> and in your sitemap automatically.</p></div><a class="btn btn--primary" href="/admin/?tab=blog&new=1">+ New post</a></header>';
    echo toolbar('blog', ['' => 'All', 'published' => 'Published', 'draft' => 'Drafts'], $filter, $q, 'Search posts…');
    $list = array_filter($posts, fn($p) => ($filter === '' || ($filter === 'published' ? $p['status'] === 'published' : $p['status'] !== 'published')) && matches($p, $q, ['title', 'excerpt', 'keyword', 'category']));
    if (!$list) echo empty_state($posts ? 'Nothing matches.' : 'No posts yet. Click “New post” to write your first article.');
    else {
        echo '<div class="card card--flush"><div class="table"><table><thead><tr><th>Title</th><th>Category</th><th>Status</th><th>Date</th><th>SEO</th></tr></thead><tbody>';
        foreach ($list as $p) {
            $s = blog_seo_checks($p)['score'];
            echo '<tr onclick="location=\'/admin/?tab=blog&id=' . h($p['id']) . '\'"><td><a href="/admin/?tab=blog&id=' . h($p['id']) . '">' . h($p['title']) . '</a><small>/blog/' . h($p['slug']) . ($p['featured'] ? ' · ★ featured' : '') . '</small></td><td>' . h($p['category']) . '</td><td>' . post_badge($p) . '</td><td>' . ($p['publishedAt'] ? when($p['publishedAt']) : '—') . '</td><td>' . score_badge($s) . '</td></tr>';
        }
        echo '</tbody></table></div></div>';
    }
    echo '<p class="muted">The two older articles (Amazon FBA vs FBM, US LLC vs UK LTD) are part of the website code and stay as they are.</p>';
}

// ===========================================================================
// MEMBERS (Stock Market Club: monthly plans → WhatsApp group)
// ===========================================================================
if ($tab === 'members') {
    $link = (string)$settings['clubWhatsapp'];
    $active = array_values(array_filter($members, fn($m) => ($m['status'] ?? '') === 'active'));
    $pending = array_values(array_filter($members, fn($m) => ($m['status'] ?? '') === 'pending'));
    $toAdd = array_values(array_filter($active, fn($m) => empty($m['joinedGroup'])));
    $cat = qa_catalog();
    $planText = implode(', ', array_map(fn($p) => $p['name'] . ' $' . ($cat[$p['sku']]['price'] ?? '?'), QA_CLUB_PLANS));
    echo '<header class="head"><div><h1>Stock Market Club members</h1><p class="muted">People who signed up on <a href="/stock-exchange-join" target="_blank" rel="noopener">/stock-exchange-join</a> for a monthly plan (' . h($planText) . ' a month). After the first payment they get a Member ID and the WhatsApp group link. PayPal renews each month automatically; see cancellations in your PayPal account under Subscriptions.</p></div>'
       . '<a class="btn btn--ghost" href="/admin/?tab=prices">Change the price</a></header>';
    if ((string)($settings['metalsKey'] ?? '') === '') echo '<div class="notice">' . icon('warn') . '<p><b>Gold Bank chart: gold, silver, platinum, oil, gas, copper, crypto and the big US shares already work without a key.</b> For the other currencies and shares, add a free Twelve Data key: '
       . '1) Open <a href="https://twelvedata.com/register" target="_blank" rel="noopener">twelvedata.com/register</a> and sign up (free, no card). '
       . '2) Open <b>API Keys</b> in your Twelve Data account and copy the key. '
       . '3) Paste it below in <b>Twelve Data API key</b> and press <b>Save</b>. The key is checked straight away.</p></div>';
    else echo '<p class="muted">' . icon('check') . ' Gold Bank chart: Twelve Data key saved. All currencies and shares show on <a href="/stock-exchange#live-chart" target="_blank" rel="noopener">/stock-exchange</a> (Gold Bank tab).</p>';
    if ($link === '') echo '<div class="notice">' . icon('warn') . '<p><b>Add your WhatsApp group link below.</b> Until then, paid members are told that your team will add them to the group within one working day.</p></div>';
    echo '<div class="stats">'
       . '<div class="stat"><span class="stat__ic stat__ic--green">' . icon('users') . '</span><span><b>' . count($active) . '</b>Active members</span></div>'
       . '<div class="stat"><span class="stat__ic stat__ic--amber">' . icon('warn') . '</span><span><b>' . count($toAdd) . '</b>Paid, not yet marked as in the group</span></div>'
       . '<div class="stat"><span class="stat__ic stat__ic--blue">' . icon('money') . '</span><span><b>' . count($pending) . '</b>Signed up, payment not finished</span></div>'
       . '</div>';
    echo '<form method="post" class="card stack narrow">' . csrf_field() . '<input type="hidden" name="do" value="club_settings"><h2>WhatsApp group link</h2>'
       . '<p class="muted" style="margin:0">In WhatsApp: open the group → group name → <b>Invite via link</b> → <b>Copy link</b>, and paste it here. Members see it straight after paying and also get it by email.</p>'
       . '<label>Invite link<input name="clubWhatsapp" value="' . h($link) . '" placeholder="https://chat.whatsapp.com/…" maxlength="300"></label>'
       . '<label>Live up/down arrows on the stock page: Finnhub API key (optional)<input name="quotesKey" value="' . h((string)$settings['quotesKey']) . '" placeholder="Free key from finnhub.io" maxlength="80" autocomplete="off"></label>'
       . '<label>Gold Bank chart (other currencies and shares) and arrows on gold, silver, platinum and oil: Twelve Data API key (optional; gold, metals, oil and crypto work without it)<input name="metalsKey" value="' . h((string)($settings['metalsKey'] ?? '')) . '" placeholder="Free key from twelvedata.com" maxlength="80" autocomplete="off"></label>'
       . '<p class="muted" style="margin:0"><small>With a key, the company cards on /stock-exchange show a blinking green ▲ or red ▼ for today\'s move. Without one, the arrows stay hidden.</small></p>'
       . '<button class="btn btn--primary">Save</button></form>';
    if (is_owner()) {
        $oaOn = trim((string)$settings['oandaToken']) !== '';
        echo '<form method="post" class="card stack narrow" id="oanda" autocomplete="off">' . csrf_field() . '<input type="hidden" name="do" value="oanda_settings"><div class="card__head"><h2>Gold Bank chart: OANDA prices</h2>' . ($oaOn ? '<span class="badge badge--green">Connected</span>' : '<span class="badge badge--grey">Off</span>') . '</div>'
           . '<p class="muted" style="margin:0">With an OANDA API token, the Gold Bank chart on /stock-exchange uses the <b>same OANDA feed as TradingView\'s OANDA:XAUUSD</b>: the same candles, no weekend candles, and the price updates every second. Without it, the chart uses Binance futures prices (24/7, a few dollars away from spot gold).</p>'
           . '<ol class="steps" style="margin:0"><li>Open a free <b>Demo</b> account at oanda.com (no money needed).</li><li>In OANDA: <b>My Account → Manage API Access</b> → <b>Generate</b>, and copy the token.</li><li>Paste it below and press <b>Connect</b>. It is checked with OANDA straight away.</li></ol>'
           . '<label>Account type<select name="oandaEnv"><option value="practice"' . ($settings['oandaEnv'] !== 'live' ? ' selected' : '') . '>Demo (practice): free</option><option value="live"' . ($settings['oandaEnv'] === 'live' ? ' selected' : '') . '>Live (real money account)</option></select></label>'
           . '<label>API token<input type="password" name="oandaToken" value="" placeholder="' . ($oaOn ? 'Saved: leave empty to keep it' : 'Paste your OANDA API token') . '" maxlength="120" autocomplete="new-password" spellcheck="false"></label>'
           . '<small class="muted">The token is kept only on the server and is never shown again or sent to visitors. It can only read prices here: the website never places trades.</small>'
           . '<div class="btn-row"><button class="btn btn--primary">' . ($oaOn ? 'Save &amp; test again' : 'Connect') . '</button>'
           . ($oaOn ? '<button class="btn btn--ghost btn--danger" name="remove" value="1" onclick="return confirm(\'Remove the OANDA token?\')">Remove token</button>' : '') . '</div></form>';
    }
    echo '<form method="post" class="card stack narrow" id="news">' . csrf_field() . '<input type="hidden" name="do" value="news_set"><h2>News bar headlines</h2>'
       . '<p class="muted" style="margin:0">These scroll in the bar under the red risk warning on /stock-exchange, first in line. One headline per line. To make one clickable, add <b>|</b> and a link, e.g. <code>Gold falls after US jobs data | https://…</code>. '
       . 'The latest Yahoo Finance headlines follow automatically (no key needed). With no headlines at all, the bar shows live prices.</p>'
       . '<label>Headlines (up to 20)<textarea name="newsLines" rows="6" maxlength="8000" placeholder="Gold falls after US jobs data | https://…">' . h(implode("\n", array_map(fn($n) => $n['t'] . ($n['u'] !== '' ? ' | ' . $n['u'] : ''), (array)$settings['newsLines']))) . '</textarea></label>'
       . '<button class="btn btn--primary">Save headlines</button></form>';
    $fcs = (array)$settings['forecasts'];
    echo '<form method="post" class="card stack" id="forecast">' . csrf_field() . '<input type="hidden" name="do" value="forecast_set"><h2>Long-term forecast (end of the stock page)</h2>'
       . '<p class="muted" style="margin:0">Your team\'s own forecast for each market. Fill in what you want to show; a market left empty is hidden. Prices like <code>3,650</code>. '
       . 'Last saved: <b>' . h((string)($settings['forecastsAt'] ?: 'never')) . '</b>. Visitors see the date, so update it regularly.</p>'
       . '<div class="table"><table><thead><tr><th>Market</th><th>Direction</th><th>Next month: low</th><th>Next month: high</th><th>3-month target</th><th>Short note</th></tr></thead><tbody>';
    foreach (qa_forecast_list() as $k => $lab) {
        $f = (array)($fcs[$k] ?? []); $d = (string)($f['dir'] ?? '');
        $o = fn($v, $t) => '<option value="' . $v . '"' . ($d === $v ? ' selected' : '') . '>' . $t . '</option>';
        echo '<tr><td><b>' . h($lab[0]) . '</b><br><small class="muted">' . h($lab[1]) . '</small></td>'
           . '<td><select name="fc[' . $k . '][dir]">' . $o('', '—') . $o('up', '▲ Up') . $o('down', '▼ Down') . $o('side', '◆ Sideways') . '</select></td>'
           . '<td><input name="fc[' . $k . '][low]" value="' . h((string)($f['low'] ?? '')) . '" maxlength="20" style="width:7em"></td>'
           . '<td><input name="fc[' . $k . '][high]" value="' . h((string)($f['high'] ?? '')) . '" maxlength="20" style="width:7em"></td>'
           . '<td><input name="fc[' . $k . '][target]" value="' . h((string)($f['target'] ?? '')) . '" maxlength="20" style="width:7em"></td>'
           . '<td><input name="fc[' . $k . '][note]" value="' . h((string)($f['note'] ?? '')) . '" maxlength="220" placeholder="e.g. Support near 3,600; watch US rates"></td></tr>';
    }
    echo '</tbody></table></div><button class="btn btn--primary">Save forecast</button></form>';
    $arrowsNow = qa_arrows_now();
    echo '<form method="post" class="card stack narrow" id="arrows">' . csrf_field() . '<input type="hidden" name="do" value="arrows_set"><h2>Up / down arrows on the stock page</h2>'
       . '<p class="muted" style="margin:0">Pick ▲ Up or ▼ Down for each card on /stock-exchange, then Save. <b>They clear themselves at midnight (UK time)</b>, so set them again each trading day. '
       . 'Crypto arrows are automatic. If a Finnhub or Twelve Data key is saved above, live numbers are used instead for those cards.</p>'
       . '<div class="table"><table><thead><tr><th>Card</th><th>▲ Up</th><th>▼ Down</th><th>No arrow</th></tr></thead><tbody>';
    foreach (qa_arrow_list() as $sym => $label) {
        $cur = $arrowsNow[$sym] ?? '';
        $r = function (string $v) use ($sym, $cur) { return '<td><input type="radio" name="arrow[' . h($sym) . ']" value="' . $v . '" aria-label="' . h($v ?: 'none') . '"' . ($cur === $v ? ' checked' : '') . '></td>'; };
        echo '<tr><td><b>' . h($label) . '</b> <small class="muted">' . h(preg_replace('/^[A-Z]+:/', '', $sym)) . '</small></td>' . $r('up') . $r('down') . $r('') . '</tr>';
    }
    echo '</tbody></table></div><div style="display:flex;gap:10px;flex-wrap:wrap"><button class="btn btn--primary">Save arrows</button>'
       . '<button class="btn btn--ghost" name="clear" value="1">Remove all</button></div></form>';
    echo '<p class="muted" style="margin:0 0 16px"><small>Live sessions, the people in the room and the room settings are in <a href="/admin/?tab=live">Live room</a>.</small></p>';
    $f = in_array($filter, ['active', 'pending', 'toadd'], true) ? $filter : '';
    $rows = array_values(array_filter($members, function ($m) use ($f, $q) {
        if ($f === 'active' && ($m['status'] ?? '') !== 'active') return false;
        if ($f === 'pending' && ($m['status'] ?? '') !== 'pending') return false;
        if ($f === 'toadd' && !(($m['status'] ?? '') === 'active' && empty($m['joinedGroup']))) return false;
        return matches($m, $q, ['name', 'email', 'whatsapp', 'memberId', 'country']);
    }));
    $planOpts = fn(string $cur = 'basic') => implode('', array_map(fn($k) => '<option value="' . $k . '"' . ($k === $cur ? ' selected' : '') . '>' . h(QA_CLUB_PLANS[$k]['name']) . '</option>', array_keys(QA_CLUB_PLANS)));
    echo '<form method="post" class="card stack narrow" id="add-member">' . csrf_field() . '<input type="hidden" name="do" value="member_add"><h2>Add a member (chart login)</h2>'
       . '<p class="muted" style="margin:0">For someone who paid another way, or a free account you want to give. They get a Member ID and sign in on /stock-exchange with that ID + their email. '
       . 'Markets: Basic 10 · Advance 50 · Premium all.</p>'
       . '<label>Name<input name="name" required maxlength="80"></label>'
       . '<label>Email<input name="email" type="email" required maxlength="120"></label>'
       . '<label>WhatsApp (optional)<input name="whatsapp" maxlength="30"></label>'
       . '<label>Plan<select name="plan">' . $planOpts() . '</select></label>'
       . '<label style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="send" value="1" checked> Email them their Member ID and how to sign in</label>'
       . '<button class="btn btn--primary">Add member</button></form>';
    echo '<section class="card"><div class="card__head"><h2>Members</h2></div>';
    echo toolbar('members', ['' => 'All', 'active' => 'Active', 'toadd' => 'Not in group yet', 'pending' => 'Payment not finished'], $f, $q, 'Search name, email, WhatsApp…');
    if (!$rows) echo empty_state('No members yet.');
    else {
        echo '<div class="table"><table><thead><tr><th>Member</th><th>WhatsApp</th><th>Details</th><th>Status</th><th></th></tr></thead><tbody>';
        foreach ($rows as $m) {
            $wa = preg_replace('/\D/', '', (string)$m['whatsapp']);
            $st = ($m['status'] ?? '') === 'active' ? '<span class="badge badge--green">Active</span>' : (($m['status'] ?? '') === 'pending' ? '<span class="badge badge--amber">Payment not finished</span>' : '<span class="badge badge--grey">Cancelled</span>');
            echo '<tr><td><b>' . h($m['name']) . '</b><small>' . h($m['memberId']) . (!empty($m['plan']) ? ' · ' . h($m['plan']) . ' plan' : '') . ' · ' . h($m['email']) . '</small><small>' . ago($m['createdAt']) . '</small></td>'
               . '<td>' . ($wa ? '<a href="https://wa.me/' . h($wa) . '" target="_blank" rel="noopener">' . h($m['whatsapp']) . '</a>' : '—') . '</td>'
               . '<td><small>' . h(implode(' · ', array_filter([$m['country'], $m['city'] ?? '', $m['experience'] ?? '', implode(', ', $m['markets'] ?? [])]))) . '</small>' . (!empty($m['goal']) ? '<small>“' . h(mb_strimwidth($m['goal'], 0, 90, '…')) . '”</small>' : '') . '</td>'
               . '<td>' . $st . (($m['status'] ?? '') === 'active' ? '<small>' . (!empty($m['joinedGroup']) ? 'In the WhatsApp group' : 'Not marked in group') . '</small>' : '') . '</td><td style="white-space:nowrap">';
            if (($m['status'] ?? '') === 'active') {
                $curPlan = isset(QA_CLUB_PLANS[$m['planKey'] ?? '']) ? $m['planKey'] : 'basic';
                echo '<form method="post" style="display:inline-flex;gap:6px;align-items:center;margin-right:8px">' . csrf_field() . '<input type="hidden" name="do" value="member_plan"><input type="hidden" name="id" value="' . h($m['id']) . '">'
                   . '<select name="plan" aria-label="Plan" onchange="this.form.submit()">' . $planOpts($curPlan) . '</select></form>'
                   . '<form method="post" style="display:inline" onsubmit="return confirm(\'Remove access for this member?\')">' . csrf_field() . '<input type="hidden" name="do" value="member_update"><input type="hidden" name="id" value="' . h($m['id']) . '"><input type="hidden" name="status" value="cancelled"><button class="linkbtn">Remove access</button></form> · ';
                echo '<form method="post" style="display:inline">' . csrf_field() . '<input type="hidden" name="do" value="member_update"><input type="hidden" name="id" value="' . h($m['id']) . '"><input type="hidden" name="joined" value="' . (empty($m['joinedGroup']) ? '1' : '0') . '"><button class="linkbtn">' . (empty($m['joinedGroup']) ? 'Mark as in group' : 'Undo') . '</button></form> · '
                   . '<form method="post" style="display:inline">' . csrf_field() . '<input type="hidden" name="do" value="member_resend"><input type="hidden" name="id" value="' . h($m['id']) . '"><button class="linkbtn">Email link again</button></form>';
            } else {
                $ord = null; foreach ($orders as $o) if (($o['ref'] ?? '') === ($m['ref'] ?? '')) { $ord = $o; break; }
                echo $ord ? '<a class="linkbtn" href="/admin/?tab=orders&id=' . h($ord['id']) . '">Open payment</a>' : '';
                if (($m['status'] ?? '') === 'cancelled') echo ($ord ? ' · ' : '') . '<form method="post" style="display:inline">' . csrf_field() . '<input type="hidden" name="do" value="member_update"><input type="hidden" name="id" value="' . h($m['id']) . '"><input type="hidden" name="status" value="active"><button class="linkbtn">Give access again</button></form>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '<p class="muted" style="margin:12px 0 0"><small>To activate someone who paid another way: open their payment (Bookings &amp; orders) and set Payment to <b>Paid</b> — they get their Member ID and WhatsApp link by email automatically.</small></p></section>';
}

// ===========================================================================
// LIVE ROOM (own video app at /live)
// ===========================================================================
if ($tab === 'screen') {
    // Live screen: share one screen (e.g. TradingView) in the chart's place on /stock-exchange; visitors only watch.
    $tz = lr_tz();
    $fmt = fn($ts, $f = 'D j M, H:i') => (new DateTimeImmutable('@' . (int)$ts))->setTimezone($tz)->format($f);
    $dur = function ($sec) { $sec = max(0, (int)$sec); $h = intdiv($sec, 3600); $m = intdiv($sec % 3600, 60); return $h ? $h . 'h ' . $m . 'm' : max(1, $m) . ' min'; };
    echo '<header class="head"><div><h1>Live screen</h1><p class="muted">Show your screen (for example TradingView with your indicator) live in the chart\'s place on <a href="/stock-exchange#live-chart" target="_blank" rel="noopener">/stock-exchange</a>. Visitors only watch: no microphone, camera or chat. Up to ' . SC_CAP . ' at once.</p></div>'
       . '<div style="display:flex;gap:8px;flex-wrap:wrap"><a class="btn btn--ghost" href="/stock-exchange#live-chart" target="_blank" rel="noopener">' . icon('ext') . 'See it on the website</a></div></header>';
    if (!qa_turn_on()) echo '<div class="notice">' . icon('warn') . '<span>No <b>TURN relay</b> is set: viewers on mobile data or strict home / office internet can stay on “Connecting…”. Set one up in <a href="/admin/?tab=live#turn-cf">Live room → Cloudflare TURN</a>.</span></div>';
        // "Share my screen": the admin's own screen (TradingView or anything else) live to signed-in club members on /stock-exchange.
        echo '<style>.ss-stage{position:relative;aspect-ratio:16/9;width:100%;max-height:70vh;background:#0b1220;border-radius:12px;overflow:hidden;display:grid;place-items:center}'
           . '.ss-stage video{position:absolute;inset:0;width:100%;height:100%;object-fit:contain;background:#0b1220}'
           . '.ss-stage__ph{display:grid;justify-items:center;gap:12px;padding:20px;text-align:center;color:#cbd5e1}.ss-stage__ph b{color:#fff;font-size:1.15rem}'
           . '.ss-stage video:not([hidden])~.ss-stage__ph{display:none}.ss-stage .btn{font-size:1.05rem;padding:14px 26px}</style>'
           . '<section class="card stack ss" data-ss data-ss-token="' . h(qa_live_host_token(12)) . '" style="margin-bottom:20px">'
           . '<div class="card__head"><h2>Share my screen</h2><span class="badge" data-ss-badge>Off</span></div>'
           . '<div class="ss-stage"><video data-ss-video muted playsinline autoplay hidden></video>'
           . '<div class="ss-stage__ph"><b>Your shared screen shows here</b><span>Press the button, choose a tab, window or your entire screen, then <b style="font-size:inherit">Share</b>.</span>'
           . '<button type="button" class="btn btn--primary" data-ss-start>' . icon('video') . 'Share my screen</button></div></div>'
           . '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center"><button type="button" class="btn btn--primary" data-ss-stop hidden>Stop sharing</button><a class="btn btn--ghost" href="/stock-exchange#live-chart" target="_blank" rel="noopener" data-ss-view hidden>See it on the website</a>'
           . '<p class="muted" style="margin:0" data-ss-status>Members watch it live on <a href="/stock-exchange#live-chart" target="_blank" rel="noopener">/stock-exchange</a> (everyone, no sign-up needed; up to 25 at once). Keep this page open while sharing. Chrome or Edge on a computer.</p></div>'
           . '<details style="border-top:1px solid #e5e7eb;padding-top:12px"><summary style="cursor:pointer;font-weight:600">Share from another computer that stays on</summary><div class="stack" style="margin-top:10px">'
                     . '<p class="muted" style="margin:0">On a computer that stays on, open this link in Chrome, log in to TradingView in another Chrome window, then press <b>Start sharing</b> once and choose the TradingView window (or Entire screen) → <b>Share</b>. After that it keeps going by itself and reconnects after internet breaks; you get an email if it stops. Only after that computer or Chrome restarts you press Start sharing once again.</p>'
           . '<div style="display:flex;gap:8px;flex-wrap:wrap"><input readonly value="' . h(QA_SITE . '/admin/screen-host#key=' . qa_screen_key(365)) . '" style="flex:1;min-width:240px" onclick="this.select()" aria-label="Screen computer link">'
           . '<button type="button" class="btn btn--primary btn--sm" onclick="navigator.clipboard.writeText(this.previousElementSibling.value).then(()=>{this.textContent=\'Link copied\'})">Copy link</button></div>'
           . '<small class="muted">Private link (works 1 year, no passwords in it): anyone with it can show their screen on your website. Don\'t share it.</small>'
           . '<form method="post">' . csrf_field() . '<input type="hidden" name="do" value="live_screen_revoke"><button class="linkbtn linkbtn--danger" onclick="return confirm(\'Cancel every screen-computer link and stop the live screen?\')">Cancel all links (if one was lost or shared)</button></form></div></details>'
           . '</section><script src="/admin/screen-share.js?v=8" defer></script>';

        // ---- Broadcast control: status, Start/Stop/Pause/Resume/Restart, destinations, history, log ----
        $scRoom = qa_read(SC_STORE);
        $scHost = null; foreach ((array)($scRoom['peers'] ?? []) as $p) if (!empty($p['host']) && (int)($p['seen'] ?? 0) >= time() - LR_GONE) $scHost = $p;
        $scSess = qa_read('screen-sessions'); $scLog = qa_read('screen-log');
        $scOpen = ($scSess && empty($scSess[0]['end']) && $scHost) ? $scSess[0] : null;
        $scDests = (array)$settings['screenDests'];
        $scCount = []; foreach ((array)($scRoom['peers'] ?? []) as $p) if (empty($p['host']) && (int)($p['seen'] ?? 0) >= time() - LR_GONE) $scCount[$p['dest'] ?? 'stock'] = ($scCount[$p['dest'] ?? 'stock'] ?? 0) + 1;
        $dayStart = (new DateTimeImmutable('today', $tz))->getTimestamp(); $liveToday = 0;
        foreach ($scSess as $x) { $e = $x['end'] ?: time(); if ($e > $dayStart) $liveToday += $e - max($dayStart, (int)$x['start']); }
        $scState = $settings['screenOff'] ? ['Stopped', 'red', 'Stopped in the admin. Press Start to go live again.']
            : (!$scHost ? ['Not running', 'amber', 'No sharing computer is connected. Open the screen-computer link on it (or press “Share my screen” above).']
            : ($settings['screenPaused'] ? ['Paused', 'amber', 'Members see “Paused for a moment”.'] : ['Live', 'green', 'Members can watch now.']));
        $ctl = function (string $op, string $label, string $cls = 'btn btn--ghost btn--sm', string $confirm = '') {
            return '<form method="post" style="display:inline">' . csrf_field() . '<input type="hidden" name="do" value="live_screen_ctl"><input type="hidden" name="op" value="' . h($op) . '"><button class="' . h($cls) . '"' . ($confirm ? ' onclick="return confirm(\'' . h($confirm) . '\')"' : '') . '>' . h($label) . '</button></form>';
        };
        echo '<section class="card stack" id="broadcast" style="margin-bottom:20px"><div class="card__head"><h2>Broadcast control</h2><span class="badge badge--' . $scState[1] . '">' . h($scState[0]) . '</span></div>'
           . '<p class="muted" style="margin:0">' . h($scState[2]) . ' You can control it from here even when you are away from the screen computer.</p>';
        echo '<div class="stats" style="margin:0">'
           . '<div class="stat"><span class="stat__ic stat__ic--green">' . icon('video') . '</span><span><b>' . ($scOpen ? h($dur(time() - (int)$scOpen['start'])) : '—') . '</b>Live for (this session)</span></div>'
           . '<div class="stat"><span class="stat__ic stat__ic--blue">' . icon('users') . '</span><span><b>' . array_sum($scCount) . ' / ' . SC_CAP . '</b>Watching now</span></div>'
           . '<div class="stat"><span class="stat__ic stat__ic--teal">' . icon('cal') . '</span><span><b>' . h($dur($liveToday)) . '</b>Live today</span></div>'
           . '<div class="stat"><span class="stat__ic stat__ic--amber">' . icon('chat') . '</span><span><b>' . (!empty($scRoom['hostSeen']) ? h($fmt((int)$scRoom['hostSeen'], 'H:i:s')) : '—') . '</b>Last contact with the screen computer</span></div></div>';
        echo '<div style="display:flex;gap:8px;flex-wrap:wrap">'
           . ($settings['screenOff'] ? $ctl('start', 'Start broadcasting', 'btn btn--primary btn--sm') : $ctl('stop', 'Stop broadcasting', 'btn btn--ghost btn--sm', 'Stop broadcasting for everyone? The screen computer waits until you press Start.'))
           . (!$settings['screenOff'] ? ($settings['screenPaused'] ? $ctl('resume', 'Resume', 'btn btn--primary btn--sm') : $ctl('pause', 'Pause')) . $ctl('restart', 'Restart connections') : '')
           . '<a class="btn btn--ghost btn--sm" href="/admin/?tab=screen#broadcast">Refresh</a></div>';

        // destinations
        $embed = fn(string $id) => '<iframe src="' . QA_SITE . '/live-screen?d=' . $id . '" width="100%" height="560" style="border:0;border-radius:12px;max-width:100%" allow="fullscreen; autoplay" allowfullscreen title="Live TradingView screen"></iframe>';
        echo '<h3 style="margin:8px 0 0">Destinations</h3><p class="muted" style="margin:0">Where your live screen appears. Each one works on its own: if one page or website is down, the others keep going. All destinations share the limit of ' . SC_CAP . ' viewers at once.</p>';
        echo '<div class="table"><table><thead><tr><th>Destination</th><th>Who can watch</th><th>Watching now</th><th>Last viewer</th><th>Status</th><th></th></tr></thead><tbody>';
        echo '<tr><td><b>Stock exchange page</b><small class="muted" style="display:block"><a href="/stock-exchange" target="_blank" rel="noopener">/stock-exchange</a> · built in</small></td><td>Everyone</td><td>' . (int)($scCount['stock'] ?? 0) . '</td><td>' . (!empty($scRoom['dseen']['stock']) ? h($fmt((int)$scRoom['dseen']['stock'])) : '—') . '</td><td><span class="badge badge--green">On</span></td><td></td></tr>';
        foreach ($scDests as $d) {
            $btn = fn($do, $label, $cls = 'linkbtn', $cf = '') => '<form method="post" style="display:inline">' . csrf_field() . '<input type="hidden" name="do" value="' . $do . '"><input type="hidden" name="dest" value="' . h($d['id']) . '"><button class="' . $cls . '"' . ($cf ? ' onclick="return confirm(\'' . h($cf) . '\')"' : '') . '>' . h($label) . '</button></form>';
            echo '<tr><td><b>' . h($d['name']) . '</b><small class="muted" style="display:block">' . ($d['kind'] === 'site' ? 'Other website: ' . h($d['where']) : 'Page: ' . h($d['where'])) . ' · when off: ' . h($d['chart'] ?? 'OANDA:XAUUSD') . ' chart</small>'
               . '<details style="margin-top:4px"><summary class="muted" style="cursor:pointer"><small>Embed code &amp; link</small></summary><textarea readonly rows="3" style="width:100%;font-size:12px" onclick="this.select()">' . h($embed($d['id'])) . '</textarea>'
               . '<small class="muted">Paste this into ' . ($d['kind'] === 'site' ? 'a page on ' . h($d['where']) : 'the page ' . h($d['where']) . ' (Admin → Blog/SEO page HTML, or ask your developer)') . '. Direct link: <a href="/live-screen?d=' . h($d['id']) . '" target="_blank" rel="noopener">/live-screen?d=' . h($d['id']) . '</a></small></details></td>'
               . '<td>' . ($d['access'] === 'everyone' ? 'Everyone' : 'Members') . '</td><td>' . (int)($scCount[$d['id']] ?? 0) . '</td><td>' . (!empty($scRoom['dseen'][$d['id']]) ? h($fmt((int)$scRoom['dseen'][$d['id']])) : '—') . '</td>'
               . '<td>' . (!empty($d['on']) ? '<span class="badge badge--green">On</span>' : '<span class="badge">Off</span>') . '</td>'
               . '<td style="white-space:nowrap">' . $btn('live_dest_toggle', !empty($d['on']) ? 'Turn off' : 'Turn on') . ' · ' . $btn('live_dest_delete', 'Remove', 'linkbtn linkbtn--danger', 'Remove this destination? Its embed code stops working.') . '</td></tr>';
        }
        echo '</tbody></table></div>';
        echo '<form method="post" class="stack" style="border:1px solid #e5e7eb;border-radius:12px;padding:14px">' . csrf_field() . '<input type="hidden" name="do" value="live_dest_add"><b>Add a destination</b>'
           . '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px">'
           . '<label>Name<input name="name" maxlength="80" required placeholder="e.g. Blog sidebar, My second website"></label>'
           . '<label>Type<select name="kind"><option value="page">A page on this website</option><option value="site">Another website of mine</option></select></label>'
           . '<label>Page or website<input name="where" maxlength="200" required placeholder="/blog  or  https://www.my-other-site.com"></label>'
           . '<label>Who can watch<select name="access"><option value="members">Club members only (sign in)</option><option value="everyone">Everyone (no sign in)</option></select></label>'
           . '<label>Chart shown when the live screen is off<select name="chart"><option value="OANDA:XAUUSD">Gold (XAU/USD)</option><option value="OANDA:XAGUSD">Silver</option><option value="TVC:USOIL">Crude oil</option><option value="COINBASE:BTCUSD">Bitcoin</option><option value="COINBASE:ETHUSD">Ethereum</option><option value="FX:EURUSD">EUR/USD</option><option value="FX:GBPUSD">GBP/USD</option><option value="SP:SPX">S&amp;P 500</option><option value="NASDAQ:TSLA">Tesla</option><option value="NASDAQ:AAPL">Apple</option></select></label></div>'
           . '<div><button class="btn btn--primary btn--sm">Add destination</button></div>'
           . '<small class="muted">Other websites: only the website you enter here can show the live screen inside its pages. “Everyone” shows your TradingView screen to any visitor of that page.</small></form>';

        // history + log
        echo '<details><summary style="cursor:pointer"><b>Broadcast history</b> <span class="muted">(' . count($scSess) . ' sessions)</span></summary>';
        if (!$scSess) echo empty_state('No broadcasts yet.');
        else {
            echo '<div class="table"><table><thead><tr><th>Started</th><th>Length</th><th>From</th><th>Viewers (most at once)</th><th>Joins</th><th>Ended</th></tr></thead><tbody>';
            foreach (array_slice($scSess, 0, 30) as $x) echo '<tr><td>' . h($fmt((int)$x['start'])) . '</td><td>' . h($dur(($x['end'] ?: time()) - (int)$x['start'])) . '</td><td>' . h($x['by']) . '</td><td>' . (int)$x['peak'] . '</td><td>' . (int)$x['joins'] . '</td><td>' . ($x['end'] ? h($fmt((int)$x['end'], 'H:i')) . ' · ' . h($x['why']) : '<b>running</b>') . '</td></tr>';
            echo '</tbody></table></div>';
        }
        echo '</details>';
        $errs = count(array_filter($scLog, fn($e) => $e['type'] === 'error' && (int)$e['at'] >= time() - 86400));
        echo '<details' . ($errs ? ' open' : '') . '><summary style="cursor:pointer"><b>Broadcast log &amp; errors</b> ' . ($errs ? '<span class="badge badge--red">' . $errs . ' errors in 24 h</span>' : '<span class="muted">(no errors in 24 h)</span>') . '</summary>';
        if (!$scLog) echo empty_state('Nothing logged yet.');
        else {
            echo '<ul class="list" style="max-height:320px;overflow:auto">';
            foreach (array_slice($scLog, 0, 60) as $e) echo '<li><span class="grow"><small class="muted">' . h($fmt((int)$e['at'], 'D j M, H:i:s')) . '</small> ' . ($e['type'] === 'error' ? '<span class="badge badge--red">Error</span> ' : '') . h($e['text']) . '</span></li>';
            echo '</ul>';
        }
        echo '</details>';
        echo '<details><summary style="cursor:pointer"><b>Also stream to YouTube Live</b> <span class="muted">(optional)</span></summary><ol class="muted" style="line-height:1.7;padding-left:18px">'
           . '<li>On the screen computer (cloud VPS), install the free <b>OBS Studio</b> from obsproject.com.</li>'
           . '<li>In YouTube Studio → <b>Go live</b> → <b>Stream</b>, copy the <b>stream key</b>. (YouTube may need 24 h to turn on live streaming the first time.)</li>'
           . '<li>In OBS → Settings → Stream: Service <b>YouTube</b>, paste the key. Add a source <b>Display capture</b> (the TradingView screen).</li>'
           . '<li>Press <b>Start streaming</b>. In OBS → Settings → General you can turn on starting automatically.</li></ol>'
           . '<p class="muted" style="margin:0"><small>YouTube is public: anyone can watch, not only members. Keep the TradingView logo visible on screen, and check TradingView’s terms for streaming its charts publicly. The stream key is kept in OBS on that computer, never on this website.</small></p></details>';
        echo '</section>';
}

if ($tab === 'live') {
    $tz = lr_tz();
    $fmt = fn($ts, $f = 'D j M, H:i') => (new DateTimeImmutable('@' . (int)$ts))->setTimezone($tz)->format($f);
    $dur = function ($sec) { $sec = max(0, (int)$sec); $h = intdiv($sec, 3600); $m = intdiv($sec % 3600, 60); return $h ? $h . 'h ' . $m . 'm' : max(1, $m) . ' min'; };
    // Tidy up people whose browser closed without saying goodbye (ends the session if the room is empty).
    $room = qa_read(lr_store());
    if (array_filter((array)($room['peers'] ?? []), fn($p) => (int)($p['seen'] ?? 0) <= time() - LR_GONE)) {
        $room = qa_update(lr_store(), function (array $r) { if (isset($r['peers'])) lr_sweep($r); return $r; });
        lr_flush();
    }
    $people = array_values(array_filter((array)($room['peers'] ?? []), fn($p) => (int)($p['seen'] ?? 0) > time() - LR_GONE));
    usort($people, fn($a, $b) => (!empty($b['host']) <=> !empty($a['host'])) ?: (!empty($b['hand']) <=> !empty($a['hand'])) ?: ($a['joined'] <=> $b['joined']));
    $hostIn = (bool)array_filter($people, fn($p) => !empty($p['host']));
    $isLive = $settings['liveOn'] || ($people && $hostIn);
    $mode = lr_mode();
    $hands = count(array_filter($people, fn($p) => !empty($p['hand'])));
    $sessions = qa_read('live-sessions');
    $monthStart = (new DateTimeImmutable('first day of this month 00:00', $tz))->getTimestamp();
    $monthSessions = array_filter($sessions, fn($x) => (int)$x['started'] >= $monthStart && (int)$x['joins'] > 0);
    $upcoming = lr_upcoming(20);
    $hostUrl = QA_SITE . '/live?host=' . rawurlencode(qa_live_host_token(12));
    $op = function (string $op, string $label, string $target = '', string $cls = 'linkbtn', string $confirm = '') {
        return '<form method="post" style="display:inline">' . csrf_field() . '<input type="hidden" name="do" value="live_op"><input type="hidden" name="op" value="' . h($op) . '">'
             . ($target !== '' ? '<input type="hidden" name="target" value="' . h($target) . '">' : '')
             . '<button class="' . h($cls) . '"' . ($confirm !== '' ? ' onclick="return confirm(\'' . h(str_replace(["'", '\\'], ['’', ''], $confirm)) . '\')"' : '') . '>' . h($label) . '</button></form>';
    };

    // Session detail (attendees + chat)
    $sess = null;
    if ($id) foreach ($sessions as $x) if (($x['id'] ?? '') === $id) { $sess = $x; break; }
    if ($sess) {
        $ppl = array_values((array)$sess['people']);
        echo '<header class="head"><div><a class="back" href="/admin/?tab=live">' . icon('back') . ' Live room</a><h1>' . h($sess['title'] ?: 'Live session') . '</h1><p class="muted">'
           . h($fmt($sess['started'], 'l j F Y, H:i')) . ' UK time · ' . ($sess['ended'] ? h($dur($sess['ended'] - $sess['started'])) : '<b>still running</b>') . ' · ' . ($sess['mode'] === 'meeting' ? 'Meeting' : 'Live show') . '</p></div>'
           . '<div style="display:flex;gap:8px;flex-wrap:wrap"><a class="btn btn--ghost btn--sm" href="/admin/?tab=live&id=' . h($sess['id']) . '&export=people">Download attendees (CSV)</a><a class="btn btn--ghost btn--sm" href="/admin/?tab=live&id=' . h($sess['id']) . '&export=chat">Download chat (.txt)</a></div></header>';
        echo '<div class="stats"><div class="stat"><span class="stat__ic stat__ic--blue">' . icon('users') . '</span><span><b>' . count($ppl) . '</b>People joined</span></div>'
           . '<div class="stat"><span class="stat__ic stat__ic--green">' . icon('video') . '</span><span><b>' . (int)$sess['peak'] . '</b>Most at once</span></div>'
           . '<div class="stat"><span class="stat__ic stat__ic--teal">' . icon('chat') . '</span><span><b>' . count((array)$sess['chat']) . '</b>Chat messages</span></div></div>';
        echo '<div class="grid2"><section class="card"><div class="card__head"><h2>Attendees</h2></div>';
        if (!$ppl) echo empty_state('Nobody joined this session.');
        else {
            echo '<div class="table"><table><thead><tr><th>Name</th><th>Joined</th><th>Time in room</th></tr></thead><tbody>';
            foreach ($ppl as $p) echo '<tr><td><b>' . h($p['name']) . '</b>' . (!empty($p['host']) ? ' <span class="badge badge--blue">Host</span>' : '') . (!empty($p['removed']) ? ' <span class="badge badge--red">Removed</span>' : '') . '</td><td>' . h($fmt($p['joined'], 'H:i')) . '</td><td>' . ($p['left'] ? h($dur($p['left'] - $p['joined'])) : 'In the room') . '</td></tr>';
            echo '</tbody></table></div>';
        }
        echo '</section><section class="card"><div class="card__head"><h2>Chat</h2></div>';
        if (empty($sess['chat'])) echo empty_state('No chat messages in this session.');
        else {
            echo '<ul class="list" style="max-height:560px;overflow:auto">';
            foreach ($sess['chat'] as $c) echo '<li><span class="grow"><b>' . h($c['name']) . '</b> <small class="muted">' . h($fmt($c['at'], 'H:i')) . '</small><small style="white-space:pre-wrap">' . h($c['text']) . '</small></span></li>';
            echo '</ul>';
        }
        echo '</section></div>';
        echo '<form method="post" style="margin-top:16px">' . csrf_field() . '<input type="hidden" name="do" value="live_history_delete"><input type="hidden" name="id" value="' . h($sess['id']) . '"><button class="linkbtn linkbtn--danger" onclick="return confirm(\'Delete this session, its attendee list and chat?\')">Delete this session from the history</button></form>';
    } else {
        echo '<header class="head"><div><h1>Live room</h1><p class="muted">Your own video room at <a href="/live" target="_blank" rel="noopener">/live</a> · ' . ($mode === 'meeting' ? 'Meeting: everyone on camera' : 'Live show: you on camera, viewers watch and chat') . '</p></div>'
           . '<div style="display:flex;gap:8px;flex-wrap:wrap"><a class="btn btn--primary" href="' . h($hostUrl) . '" target="_blank" rel="noopener">' . icon('video') . 'Open the room as host</a>'
           . '<button type="button" class="btn btn--ghost" onclick="navigator.clipboard.writeText(\'' . h(QA_SITE) . '/live\').then(()=>{this.textContent=\'Link copied\'})">Copy link for viewers</button></div></header>';

        // status
        echo '<div class="stats">'
           . '<div class="stat"><span class="stat__ic ' . ($isLive ? 'stat__ic--green' : 'stat__ic--amber') . '">' . icon('video') . '</span><span><b>' . ($isLive ? 'Live now' : 'Offline') . '</b>' . ($hostIn ? 'Host is in the room' : ($settings['liveOn'] ? 'Badge on, host not in the room yet' : 'Website shows the next session')) . '</span></div>'
           . '<div class="stat"><span class="stat__ic stat__ic--blue">' . icon('users') . '</span><span><b>' . count($people) . ' / ' . (int)$settings['liveCap'] . '</b>In the room now</span></div>'
           . '<div class="stat"><span class="stat__ic stat__ic--amber">' . icon('chat') . '</span><span><b>' . $hands . '</b>Hands raised</span></div>'
           . '<div class="stat"><span class="stat__ic stat__ic--teal">' . icon('cal') . '</span><span><b>' . count($monthSessions) . '</b>Sessions this month</span></div></div>';

        $tips = [];
        if (!$upcoming && !$isLive) $tips[] = 'No session is scheduled. Add one under <b>Upcoming sessions</b> so visitors see when you\'ll be live.';
        if ($settings['liveOn'] && !$hostIn) $tips[] = 'The website says <b>We\'re live now</b>, but you\'re not in the room yet. <a href="' . h($hostUrl) . '" target="_blank" rel="noopener">Open the room as host</a>.';
        if (!empty($room['locked']) && $people) $tips[] = 'The room is <b>locked</b>: new viewers can\'t join.';
        if (!qa_sfu_on()) $tips[] = 'For <b>more than about 10 people</b>, switch on the <a href="#sfu">Cloudflare SFU</a> below: without it the host’s internet sends a copy to every person and the room lags.';
        if (!qa_turn_on() && !qa_sfu_on()) $tips[] = 'No <b>TURN relay</b> is set. People on mobile data or strict home / office internet can stay on <b>“Connecting…”</b> for a long time or not connect at all (live room and live screen). Set up <a href="#turn-cf">Cloudflare TURN</a> (no server needed) or <a href="#turn-vps">your own TURN server</a> on your VPS below.';
        if ($tips) echo '<div class="notice">' . icon('warn') . '<ul><li>' . implode('</li><li>', $tips) . '</li></ul></div>';

        echo '<div class="notice">' . icon('screen') . '<span>Sharing your screen (TradingView) on the website, the screen-computer link and the broadcast controls are now in <a href="/admin/?tab=screen"><b>Live screen</b></a>.</span></div>';

        echo '<div class="grid2">';
        // go live
        echo '<section class="card stack"><div class="card__head"><h2>Go live</h2></div>'
           . '<ol class="muted" style="margin:0;padding-left:18px;line-height:1.7"><li>Press <b>Open the room as host</b> (Chrome or Edge on a computer works best).</li><li>Allow your camera and microphone, then <b>Join now</b>.</li><li>Share your screen to show the charts. Viewers join from <b>/live</b> or the trading page.</li><li>When you finish, press <b>Leave → End for everyone</b>.</li></ol>'
           . '<form method="post" style="display:flex;gap:8px;flex-wrap:wrap">' . csrf_field() . '<input type="hidden" name="do" value="live_status">'
           . ($settings['liveOn'] ? '<input type="hidden" name="on" value="0"><button class="btn btn--ghost">Turn off “We\'re live now”</button>' : '<input type="hidden" name="on" value="1"><button class="btn btn--primary">Show “We\'re live now” on the website</button>')
           . '</form><p class="muted" style="margin:0"><small>The badge also comes on by itself while you\'re in the room as host, and goes off when you end the session.</small></p>'
           . '<form method="post" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;border-top:1px solid var(--line, rgba(255,255,255,.08));padding-top:12px">' . csrf_field() . '<input type="hidden" name="do" value="live_joinmail"><input type="hidden" name="on" value="' . (!empty($settings['liveJoinMail']) ? '0' : '1') . '">'
           . '<span class="grow"><b>Email me when someone joins</b> ' . (!empty($settings['liveJoinMail']) ? '<span class="badge badge--green">On</span>' : '<span class="badge">Off</span>') . '<br><small class="muted">To <b>' . h((string)($settings['notifyEmail'] ?: QA_ADMIN_EMAIL)) . '</b> (Settings → notification email): name, email and time of each guest or moderator who joins or waits to be let in. Each person once per 30 minutes.</small></span>'
           . '<button class="btn btn--ghost btn--sm">' . (!empty($settings['liveJoinMail']) ? 'Turn off' : 'Turn on') . '</button></form></section>';

        // in the room now
        echo '<section class="card"><div class="card__head"><h2>In the room now (' . count($people) . ')</h2><a href="/admin/?tab=live">Refresh</a></div>';
        $waiting = lr_wait_list($room);
        if ($waiting) {
            echo '<div class="notice" style="display:block;margin-bottom:12px"><div style="display:flex;gap:8px;align-items:center;justify-content:space-between;flex-wrap:wrap"><b>Waiting to join (' . count($waiting) . ')</b>' . $op('admitAll', 'Let everyone in', '', 'btn btn--primary btn--sm') . '</div><ul class="list">';
            foreach ($waiting as $w) echo '<li><span class="grow"><b>' . h($w['name']) . '</b><small>waiting since ' . h($fmt($w['at'], 'H:i')) . ' · ' . $op('admit', 'Let in', $w['id']) . ' · ' . $op('deny', 'Turn away', $w['id'], 'linkbtn linkbtn--danger') . '</small></span></li>';
            echo '</ul></div>';
        }
        if (!$people) echo empty_state('Nobody is in the room right now.');
        else {
            echo '<div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px">' . $op('muteAll', 'Mute everyone', '', 'btn btn--ghost btn--sm') . ($hands ? $op('lowerAll', 'Lower all hands', '', 'btn btn--ghost btn--sm') : '')
               . (!empty($room['locked']) ? $op('unlock', 'Unlock room', '', 'btn btn--ghost btn--sm') : $op('lock', 'Lock room', '', 'btn btn--ghost btn--sm'))
               . $op('end', 'End for everyone', '', 'btn btn--ghost btn--sm', 'End the session and close the room for everyone?') . '</div>';
            echo '<ul class="list">';
            foreach ($people as $p) {
                $tags = (!empty($p['host']) ? '<span class="badge badge--blue">Host</span> ' : '') . (!empty($p['mod']) ? '<span class="badge badge--green">Moderator</span> ' : '') . (!empty($p['host']) ? '' : (!empty($p['speaker']) && $mode === 'show' ? '<span class="badge badge--teal">Speaker</span> ' : ''))
                      . (!empty($p['hand']) ? '<span class="badge badge--amber">✋ Hand raised</span> ' : '')
                      . '<small>' . (!empty($p['mic']) ? 'Mic on' : 'Mic off') . ' · ' . (!empty($p['share']) ? 'Sharing screen' : (!empty($p['cam']) ? 'Camera on' : 'Camera off')) . ' · joined ' . h($fmt((int)$p['joined'], 'H:i')) . '</small>';
                $acts = '';
                if (empty($p['host'])) {
                    $acts = ($mode === 'show' ? (!empty($p['speaker']) ? $op('viewer', 'Make viewer', $p['id']) : $op('speaker', 'Invite to speak', $p['id'])) . ' · ' : '')
                          . (!empty($p['mic']) ? $op('mute', 'Mute', $p['id']) . ' · ' : '')
                          . (!empty($p['hand']) ? $op('lowerHand', 'Lower hand', $p['id']) . ' · ' : '')
                          . $op('kick', 'Remove', $p['id'], 'linkbtn linkbtn--danger', 'Remove ' . $p['name'] . ' from the room?');
                }
                echo '<li><span class="grow"><b>' . h($p['name']) . '</b>' . $tags . ($acts ? '<small>' . $acts . '</small>' : '') . '</span></li>';
            }
            echo '</ul>';
        }
        echo '</section></div>';

        // moderators + waiting room
        $mods = lr_mods();
        $waitOn = !empty($settings['liveWait']);
        echo '<section class="card stack" id="live-mods" style="margin-bottom:20px"><div class="card__head"><h2>Moderators &amp; waiting room</h2>' . ($waitOn ? '<span class="badge badge--green">Waiting room on</span>' : '<span class="badge">Waiting room off</span>') . '</div>'
           . '<p class="muted" style="margin:0">Add the people who help you run the room. A moderator is your <b>sub admin</b> in the room. With their own link they can <b>only</b>: <b>talk with their own microphone</b>, <b>read the guests&#8217; chat messages</b>, <b>invite viewers to speak</b> (allow their voice), make speakers viewers again, lower hands, and let waiting people in (or turn them away). They can’t mute, remove people, lock, share the screen, record or end the session; only you (the host) can.</p>'
           . '<form method="post" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">' . csrf_field() . '<input type="hidden" name="do" value="live_wait"><input type="hidden" name="on" value="' . ($waitOn ? '0' : '1') . '">'
           . '<span class="grow"><b>Waiting room</b><br><small class="muted">' . ($waitOn ? 'On: new viewers wait until you, a moderator or the admin (above, under “In the room now”) lets them in.' : 'Off: viewers join straight away. Turn it on so you and your moderators decide who comes in.') . '</small></span>'
           . '<button class="btn ' . ($waitOn ? 'btn--ghost' : 'btn--primary') . '">' . ($waitOn ? 'Turn waiting room off' : 'Turn waiting room on') . '</button></form>';
        if (!$mods) echo empty_state('No moderators yet. Add one below.');
        else {
            echo '<div class="table"><table><thead><tr><th>Moderator</th><th>Their link (keep it private)</th><th></th></tr></thead><tbody>';
            foreach ($mods as $m) {
                $url = QA_SITE . '/live?mod=' . $m['key'];
                echo '<tr><td><b>' . h($m['name']) . '</b>' . ((string)($m['email'] ?? '') !== '' ? '<small class="muted" style="display:block">' . h($m['email']) . '</small>' : '') . '<small class="muted" style="display:block">added ' . h((new DateTimeImmutable('@' . (int)$m['added']))->setTimezone(lr_tz())->format('j M Y')) . '</small></td>'
                   . '<td><button type="button" class="btn btn--ghost btn--sm" data-copy="' . h($url) . '" onclick="navigator.clipboard.writeText(this.dataset.copy).then(()=>{this.textContent=\'Link copied\'})">Copy link</button></td>'
                   . '<td style="white-space:nowrap"><form method="post" style="display:inline" onsubmit="return confirm(\'Make a new link for ' . h(addslashes((string)$m['name'])) . '? The old link stops working.\')">' . csrf_field() . '<input type="hidden" name="do" value="live_mod_newkey"><input type="hidden" name="mid" value="' . h($m['id']) . '"><button class="linkbtn">New link</button></form> · '
                   . '<form method="post" style="display:inline" onsubmit="return confirm(\'Remove ' . h(addslashes((string)$m['name'])) . ' as a moderator? Their link stops working at once.\')">' . csrf_field() . '<input type="hidden" name="do" value="live_mod_delete"><input type="hidden" name="mid" value="' . h($m['id']) . '"><button class="linkbtn linkbtn--danger">Remove</button></form></td></tr>';
            }
            echo '</tbody></table></div>';
        }
        echo '<form method="post" class="grid2" style="align-items:end">' . csrf_field() . '<input type="hidden" name="do" value="live_mod_add">'
           . '<label>Moderator’s name<input name="name" maxlength="40" required placeholder="e.g. Ali Khan" autocomplete="off"></label>'
           . '<label>Their email (Gmail or any)<input type="email" name="email" maxlength="120" placeholder="name@gmail.com" autocomplete="off"></label>'
           . '<div><button class="btn btn--primary">Add moderator</button></div></form>'
           . '<p class="muted" style="margin:0"><small><b>Two ways to join as moderator:</b> (1) they open <a href="/live" target="_blank" rel="noopener">/live</a> and join with the email you add here: the first time on each phone or computer a 6-digit code is emailed to them, after that they join as moderator straight away; or (2) they open their own link (Copy link), sent privately e.g. on WhatsApp. If a link or device should stop working, press <b>New link</b> (or <b>Remove</b>).</small></p></section>';

        // people who joined /live (name + email) and the "we're live" email list
        $subs = qa_read('live-subs'); $people = array_values((array)($subs['people'] ?? []));
        usort($people, fn($x, $y) => (int)$y['last'] <=> (int)$x['last']);
        $nAlerts = count(array_filter($people, fn($p) => !empty($p['alerts'])));
        echo '<section class="card" id="live-people"><div class="card__head"><h2>People who joined &amp; live alerts</h2></div>'
           . '<p class="muted" style="margin:0 0 12px">Everyone who joins <a href="/live" target="_blank" rel="noopener">/live</a> gives their full name and email. Joining also subscribes them to “we\'re live” emails. <b>' . $nAlerts . '</b> of <b>' . count($people) . '</b> are subscribed (the rest unsubscribed). '
           . 'They get one email when you join the room as host or switch “We\'re live now” on (at most once every 12 hours). Last sent: <b>' . h(!empty($subs['lastSent']) ? (new DateTimeImmutable('@' . (int)$subs['lastSent']))->setTimezone(lr_tz())->format('j M Y, H:i') . ' UK' . (isset($subs['lastCount']) ? ' · ' . (int)$subs['lastCount'] . ((int)$subs['lastCount'] === 1 ? ' email' : ' emails') : '') : 'never') . '</b>.</p>'
           . '<form method="post" style="margin:0 0 14px" onsubmit="return confirm(\'Send the “We\\\'re live now” email to ' . $nAlerts . ' people now?\')">' . csrf_field() . '<input type="hidden" name="do" value="live_alert_now"><button class="btn btn--primary"' . ($nAlerts ? '' : ' disabled') . '>Send “We\'re live now” email now</button></form>';
        if (!$people) echo empty_state('Nobody has joined yet.');
        else {
            echo '<p style="margin:0 0 10px"><a class="btn btn--ghost" href="/admin/?tab=live&amp;export=subs">Download list (CSV)</a></p>';
            echo '<div class="table"><table><thead><tr><th>Name</th><th>Email</th><th>Live alerts</th><th>Joins</th><th>First joined (UK)</th><th>Last joined (UK)</th><th></th></tr></thead><tbody>';
            foreach (array_slice($people, 0, 500) as $p) {
                echo '<tr><td>' . h($p['name']) . '</td><td><a href="mailto:' . h($p['email']) . '">' . h($p['email']) . '</a></td><td>' . (!empty($p['alerts']) ? '✓ Yes' : (!empty($p['unsub']) ? 'Unsubscribed' : 'No')) . '</td><td>' . (int)$p['joins'] . '</td>'
                   . '<td>' . h((new DateTimeImmutable('@' . (int)($p['first'] ?? $p['last'])))->setTimezone(lr_tz())->format('j M Y')) . '</td>'
                   . '<td>' . h((new DateTimeImmutable('@' . (int)$p['last']))->setTimezone(lr_tz())->format('j M Y, H:i')) . '</td>'
                   . '<td><form method="post" onsubmit="return confirm(\'Remove ' . h(addslashes((string)$p['name'])) . ' from the list?\')">' . csrf_field() . '<input type="hidden" name="do" value="live_person_delete"><input type="hidden" name="email" value="' . h($p['email']) . '"><button class="linkbtn linkbtn--danger">Remove</button></form></td></tr>';
            }
            echo '</tbody></table></div>';
        }
        echo '</section>';

        echo '<div class="grid2">';
        // schedule
        echo '<section class="card"><div class="card__head"><h2>Upcoming sessions</h2></div>';
        if (!$upcoming) echo empty_state('No sessions scheduled.');
        else {
            echo '<ul class="list">';
            foreach ($upcoming as $u) {
                echo '<li><span class="date"><b>' . h($fmt($u['at'], 'j')) . '</b>' . h($fmt($u['at'], 'M')) . '</span><span class="grow"><b>' . h($u['title'] ?: 'Live session') . '</b><small>' . h($fmt($u['at'], 'l, H:i')) . ' UK time' . ($u['at'] < time() ? ' · started' : '') . '</small>' . ($u['note'] !== '' ? '<small>' . h($u['note']) . '</small>' : '') . '</span>'
                   . '<form method="post">' . csrf_field() . '<input type="hidden" name="do" value="live_schedule_delete"><input type="hidden" name="sid" value="' . h($u['id']) . '"><button class="linkbtn linkbtn--danger" onclick="return confirm(\'Remove this session from the schedule?\')">Remove</button></form></li>';
            }
            echo '</ul>';
        }
        echo '<form method="post" class="stack" style="margin-top:14px">' . csrf_field() . '<input type="hidden" name="do" value="live_schedule_add"><h3 style="margin:0">Add a session</h3>'
           . '<label>Date and time (UK time)<input type="datetime-local" name="at" required></label>'
           . '<label>Title<input name="title" maxlength="120" placeholder="e.g. Gold &amp; oil: weekly outlook" required></label>'
           . '<label>Note for viewers (optional)<input name="note" maxlength="300" placeholder="e.g. Bring your questions about NFP week"></label>'
           . '<button class="btn btn--primary">Add to schedule</button></form>'
           . '<p class="muted" style="margin:10px 0 0"><small>The soonest session shows on <a href="/stock-exchange#live-room" target="_blank" rel="noopener">/stock-exchange</a> and <a href="/live" target="_blank" rel="noopener">/live</a> with a countdown date. Past sessions drop off by themselves.</small></p></section>';
        // settings
        echo '<div>';
        echo '<form method="post" class="card stack" style="margin-bottom:20px">' . csrf_field() . '<input type="hidden" name="do" value="live_tv"><h2>Your TradingView chart</h2>'
           . '<p class="muted" style="margin:0">Shows an <b>“Open my live chart on TradingView”</b> button under the big chart on <a href="/stock-exchange" target="_blank" rel="noopener">/stock-exchange</a>. Visitors see your chart, indicators and drawings with live prices, read-only. Your trades, orders and balance stay private.</p>'
           . '<ol class="muted" style="margin:0;padding-left:18px;line-height:1.7"><li>In TradingView, open your chart and click the <b>layout name</b> at the top right.</li><li>Turn on <b>Sharing</b>, then click <b>Copy link</b>.</li><li>Paste it below. (Or paste your profile link: tradingview.com/u/YourName/)</li></ol>'
           . '<label>Chart or profile link<input type="url" name="tvChartUrl" value="' . h((string)$settings['tvChartUrl']) . '" placeholder="https://www.tradingview.com/chart/AbC123xy/" maxlength="300" autocomplete="off"></label>'
           . '<p class="muted" style="margin:0"><small>Only the link. Never put your TradingView email or password anywhere on the website.</small></p>'
           . '<button class="btn btn--primary">' . ((string)$settings['tvChartUrl'] !== '' ? 'Save link' : 'Add link') . '</button>'
           . ((string)$settings['tvChartUrl'] !== '' ? ' <a href="' . h((string)$settings['tvChartUrl']) . '" target="_blank" rel="noopener">Test the link</a>' : '') . '</form>';
    echo '<form method="post" class="card stack">' . csrf_field() . '<input type="hidden" name="do" value="live_settings"><h2>Room settings</h2>'
       . '<p class="muted" style="margin:0"><b>Room type:</b> Live show. You (and only the people you allow with “Invite to speak”) can use camera and microphone. Guests&#8217; chat messages are seen by you and your moderators only.</p><input type="hidden" name="liveMode" value="show">'
       . '<label>Most people allowed in the room<input type="number" name="liveCap" min="2" max="300" value="' . (int)$settings['liveCap'] . '"><small class="muted">More than about 10 people: switch on the Cloudflare SFU below.</small></label>'
       . '<label>Room name<input name="liveRoom" value="' . h($settings['liveRoom']) . '" maxlength="60"></label>'
       . '<label>Default session title<input name="liveTitle" value="' . h($settings['liveTitle']) . '" maxlength="120"></label>'
       . '<input type="hidden" name="liveNext" value="' . h($settings['liveNext']) . '">'
       . '<input type="hidden" name="liveOn" value="' . ($settings['liveOn'] ? '1' : '') . '">'
       . '<details id="turn"><summary><b>Paid / other TURN relay</b> ' . ((string)$settings['turnUrl'] !== '' ? '<span class="badge badge--green">On</span>' : '<span class="badge">Not used</span>') . ' <small class="muted">(not needed with your own TURN server below)</small></summary>'
       . '<p class="muted"><small>Many mobile and home networks (especially in Pakistan) block direct video between two people. Without a TURN relay they stay on “Connecting…” or never connect. Get one free or cheaply (e.g. Metered.ca, Cloudflare Realtime TURN, Twilio) and paste its address, username and password here. Several addresses can be separated by commas, e.g. <code>turn:global.relay.metered.ca:80, turns:global.relay.metered.ca:443?transport=tcp</code>.</small></p>'
       . '<label>TURN address<input name="turnUrl" value="' . h((string)$settings['turnUrl']) . '" placeholder="turn:turn.example.com:3478" maxlength="200" autocomplete="off"></label>'
       . '<label>TURN username<input name="turnUser" value="' . h((string)$settings['turnUser']) . '" maxlength="120" autocomplete="off"></label>'
       . '<label>TURN password ' . ((string)$settings['turnPass'] !== '' ? '<small>(saved — leave empty to keep it)</small>' : '') . '<input type="password" name="turnPass" maxlength="200" autocomplete="new-password"></label></details>'
       . '<button class="btn btn--primary">Save live room</button></form>';
    $ytOn = !empty($settings['ytLive']) && (string)$settings['ytChannel'] !== '';
    echo '<section class="card stack" id="yt" style="margin-top:20px"><div class="card__head"><h2>Big sessions: YouTube Live in the room</h2>' . ($ytOn ? '<span class="badge badge--green">On</span>' : '<span class="badge">Off</span>') . '</div>'
       . '<p class="muted" style="margin:0">For <b>100 people or more</b>, free and without any server: you go live on YouTube, and everyone who joins the live room at <a href="/live" target="_blank" rel="noopener">/live</a> watches your YouTube Live there, with the room’s <b>chat, raised hands, reactions and people list</b>. Viewers watch and listen (they can’t speak); you and invited speakers still talk in the room. About 2–5 seconds behind.</p>'
       . '<ol class="muted" style="margin:0;padding-left:18px;line-height:1.7"><li>In <a href="https://studio.youtube.com" target="_blank" rel="noopener">YouTube Studio</a>, turn on live streaming once (YouTube can take up to 24 hours the first time).</li>'
       . '<li>Paste your <b>channel ID</b> here (Studio → Settings → Channel → Advanced settings, starts with <b>UC</b>), so the room always shows whatever you stream live. Or paste the link of one live video.</li>'
       . '<li>To start a session: <b>Go live</b> in YouTube Studio (webcam, or OBS for your screen), and open the room here as host for the chat.</li></ol>'
       . '<form method="post" style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end">' . csrf_field() . '<input type="hidden" name="do" value="live_yt"><input type="hidden" name="op" value="save">'
       . '<label style="flex:1;min-width:240px">YouTube channel ID or live video link<input name="ytChannel" value="' . h((string)$settings['ytChannel']) . '" placeholder="UCxxxxxxxxxxxxxxxxxxxxxx" maxlength="200" autocomplete="off" required></label>'
       . '<button class="btn btn--primary">' . ($ytOn ? 'Save' : 'Switch on') . '</button></form>'
       . ($ytOn ? '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center"><a class="btn btn--ghost btn--sm" href="' . h(qa_yt_embed(true)) . '" target="_blank" rel="noopener">Preview the player</a><form method="post" style="display:inline">' . csrf_field() . '<input type="hidden" name="do" value="live_yt"><input type="hidden" name="op" value="off"><button class="btn btn--ghost btn--sm">Switch off (video call again)</button></form></div>' : '')
       . '</section>';
    if (is_owner()) {
        // Shared browser test: makes a real relay-only connection with the given ICE servers.
        echo '<script>window.qaTurnTest=function(b,ice){var r=b.closest("section").querySelector("[data-turn-res]");if(!window.RTCPeerConnection){r.textContent="This browser can\'t run the test.";return;}r.textContent="Testing… (up to 10 seconds)";r.style.color="";var pc=new RTCPeerConnection({iceServers:ice,iceTransportPolicy:"relay"}),done=false,t0=Date.now();'
           . 'function end(ok,t){if(done)return;done=true;clearTimeout(tm);try{pc.close()}catch(e){}r.textContent=t;r.style.color=ok?"#15803d":"#b91c1c";}'
           . 'var tm=setTimeout(function(){end(false,"✗ No relay address from the TURN server within 10 seconds.")},10000);'
           . 'pc.onicecandidate=function(e){if(e.candidate&&/ typ relay /.test(e.candidate.candidate)){end(true,"✓ TURN works: relay address "+(e.candidate.candidate.split(" ")[4]||"")+" in "+(Date.now()-t0)+" ms. Far-away and mobile people can now connect.");}};'
           . 'pc.onicegatheringstatechange=function(){if(pc.iceGatheringState==="complete")setTimeout(function(){end(false,"✗ The TURN server gave no relay address. Check the settings and try again.")},300);};'
           . 'pc.createDataChannel("t");pc.createOffer().then(function(o){return pc.setLocalDescription(o)}).catch(function(){end(false,"✗ This browser could not run the test.")});};</script>';
        $sfuSet = (string)$settings['sfuAppId'] !== '' && (string)$settings['sfuSecret'] !== ''; $sfuOn = $sfuSet && !empty($settings['sfuOn']);
        $sfuBtn = fn($op, $label, $cls = 'btn btn--ghost btn--sm', $cf = '') => '<form method="post" style="display:inline">' . csrf_field() . '<input type="hidden" name="do" value="live_sfu"><input type="hidden" name="op" value="' . $op . '"><button class="' . $cls . '"' . ($cf ? ' onclick="return confirm(\'' . h($cf) . '\')"' : '') . '>' . h($label) . '</button></form>';
        echo '<section class="card stack" id="sfu" style="margin-top:20px"><div class="card__head"><h2>Video server for 100+ people (Cloudflare SFU)</h2>' . ($sfuOn ? '<span class="badge badge--green">On</span>' : ($sfuSet ? '<span class="badge">Off</span>' : '<span class="badge badge--amber">Not set</span>')) . '</div>'
           . '<p class="muted" style="margin:0">Without it, the host’s computer sends a separate copy to every person, which works for about 5–10 people. With it, each speaker sends <b>once</b> to Cloudflare and Cloudflare sends it to everyone, so 100 or more people can watch without lag, and people far away or on mobile data connect too. Cost: the first <b>1,000 GB each month are free</b>, then $0.05 per GB (about 1 GB per person per hour of video).</p>'
           . '<ol class="muted" style="margin:0;padding-left:18px;line-height:1.7"><li>Sign in at <a href="https://dash.cloudflare.com" target="_blank" rel="noopener">dash.cloudflare.com</a> (free account).</li>'
           . '<li>Go to <b>Realtime → Serverless SFU</b> → <b>Create</b> an app.</li><li>Copy the <b>App ID</b> and the <b>App Secret</b> (shown only once) and paste them here → Connect.</li><li>Open the room as host and let one person join to check.</li></ol>'
           . '<form method="post" class="stack">' . csrf_field() . '<input type="hidden" name="do" value="live_sfu"><input type="hidden" name="op" value="save">'
           . '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px"><label>App ID<input name="sfuAppId" value="' . h((string)$settings['sfuAppId']) . '" maxlength="80" autocomplete="off" required></label>'
           . '<label>App Secret ' . ($sfuSet ? '<small>(saved — leave empty to keep it)</small>' : '') . '<input type="password" name="sfuSecret" maxlength="300" autocomplete="new-password"' . ($sfuSet ? '' : ' required') . '></label></div>'
           . '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center"><button class="btn btn--primary">' . ($sfuSet ? 'Save' : 'Connect Cloudflare SFU') . '</button></div></form>';
        if ($sfuSet) echo '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">' . ($sfuOn ? $sfuBtn('off', 'Switch off (connect people directly)', 'btn btn--ghost btn--sm', 'Switch the live room back to direct connections? Good for small meetings only.') : $sfuBtn('on', 'Switch on', 'btn btn--primary btn--sm')) . $sfuBtn('remove', 'Remove', 'linkbtn linkbtn--danger', 'Remove the Cloudflare SFU app from the website?') . '</div>';
        echo '</section>';
        $cfOn = (string)$settings['cfTurnId'] !== '' && (string)$settings['cfTurnToken'] !== '';
        echo '<section class="card stack" id="turn-cf" style="margin-top:20px"><div class="card__head"><h2>Cloudflare TURN (no VPS needed)</h2>' . ($cfOn ? '<span class="badge badge--green">Connected</span>' : '<span class="badge badge--amber">Not set</span>') . '</div>'
           . '<p class="muted" style="margin:0">Fixes the long <b>“Connecting…”</b> in the live room (and the live screen) when people are far away or on mobile data. Cloudflare relays the video only for people who can’t connect directly, from a server near them. Cost: about $0.05 per GB relayed (roughly $0.03–0.05 per person per hour, only for those who need it).</p>'
           . '<ol class="muted" style="margin:0;padding-left:18px;line-height:1.7"><li>Sign in at <a href="https://dash.cloudflare.com" target="_blank" rel="noopener">dash.cloudflare.com</a> (a free account; Cloudflare asks for a payment card for TURN use).</li>'
           . '<li>Go to <b>Realtime → TURN Server</b> → <b>Create</b> a TURN key.</li><li>Copy the <b>key ID</b> and the <b>secret / API token</b> right away (Cloudflare shows the secret only once) and paste them here → Save.</li><li>Press <b>Test in this browser</b>.</li></ol>'
           . '<form method="post" class="stack">' . csrf_field() . '<input type="hidden" name="do" value="live_turn_cf">'
           . '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px"><label>TURN key ID<input name="cfTurnId" value="' . h((string)$settings['cfTurnId']) . '" maxlength="80" autocomplete="off" required></label>'
           . '<label>TURN key secret (API token) ' . ($cfOn ? '<small>(saved — leave empty to keep it)</small>' : '') . '<input type="password" name="cfTurnToken" maxlength="300" autocomplete="new-password"' . ($cfOn ? '' : ' required') . '></label></div>'
           . '<div><button class="btn btn--primary">' . ($cfOn ? 'Save' : 'Connect Cloudflare TURN') . '</button></div></form>';
        if ($cfOn) {
            $cfIce = qa_turn_cf();
            echo '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center"><button type="button" class="btn btn--primary btn--sm" onclick="qaTurnTest(this,' . h(json_encode($cfIce, JSON_UNESCAPED_SLASHES)) . ')">Test in this browser</button>'
               . '<form method="post" style="display:inline">' . csrf_field() . '<input type="hidden" name="do" value="live_turn_cf"><input type="hidden" name="op" value="remove"><button class="linkbtn linkbtn--danger" onclick="return confirm(\'Stop using Cloudflare TURN?\')">Remove</button></form></div>'
               . '<p style="margin:0" data-turn-res class="muted">' . ($cfIce ? '' : 'Cloudflare did not give a TURN login just now. Press Save again or check the key in Cloudflare.') . '</p>';
        }
        echo '</section>';
        $th = (string)$settings['turnHost']; $tOn = $th !== '' && (string)$settings['turnSecret'] !== '';
        echo '<section class="card stack" id="turn-vps" style="margin-top:20px"><div class="card__head"><h2>Or: your own TURN server (Hostinger VPS)</h2>' . ($tOn ? '<span class="badge badge--green">Set up</span>' : '<span class="badge badge--amber">Not set</span>') . '</div>'
           . '<p class="muted" style="margin:0">Fixes the long <b>“Connecting…”</b> when people are far away or on mobile data: video and voice go through your own VPS when a direct connection is blocked. Free, on your server. Used by the live room and the live screen.</p>'
           . '<ol class="muted" style="margin:0;padding-left:18px;line-height:1.7"><li>In Hostinger → <b>VPS</b>, copy the VPS <b>IPv4 address</b> and paste it here → Save.</li>'
           . '<li>Copy the <b>setup command</b> and run it on the VPS (Hostinger → VPS → <b>Browser terminal</b>, or SSH). It ends with <b>“TURN server is running.”</b></li>'
           . '<li>If Hostinger’s VPS firewall is on, allow <b>3478 TCP + UDP</b> and <b>49160–49999 UDP</b> (Hostinger → VPS → Security → Firewall).</li><li>Press <b>Test in this browser</b>.</li></ol>'
           . '<form method="post" style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end">' . csrf_field() . '<input type="hidden" name="do" value="live_turn_vps"><input type="hidden" name="op" value="save">'
           . '<label style="flex:1;min-width:220px">VPS IPv4 address (or a domain pointing to it)<input name="turnHost" value="' . h($th) . '" placeholder="e.g. 82.25.10.123" maxlength="200" autocomplete="off" required></label>'
           . '<button class="btn btn--primary">' . ($tOn ? 'Save address' : 'Save and create the setup command') . '</button></form>';
        if ($tOn) {
            $own = qa_turn_own(1);
            echo '<label>Setup command (run once on the VPS)<textarea readonly rows="4" style="width:100%;font:12px/1.4 ui-monospace,Menlo,Consolas,monospace" onclick="this.select()">' . h(qa_turn_setup_cmd($th, (string)$settings['turnSecret'])) . '</textarea></label>'
               . '<small class="muted">It contains the server’s secret: don’t share it or paste it anywhere else.</small>'
               . '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">'
               . '<button type="button" class="btn btn--primary btn--sm" onclick="navigator.clipboard.writeText(this.closest(\'section\').querySelector(\'textarea\').value).then(()=>{this.textContent=\'Command copied\'})">Copy command</button>'
               . '<button type="button" class="btn btn--primary btn--sm" onclick="qaTurnTest(this,' . h(json_encode($own, JSON_UNESCAPED_SLASHES)) . ')">Test in this browser</button>'
               . '<form method="post" style="display:inline">' . csrf_field() . '<input type="hidden" name="do" value="live_turn_check"><button class="btn btn--ghost btn--sm">Check the port from the website</button></form>'
               . '<form method="post" style="display:inline">' . csrf_field() . '<input type="hidden" name="do" value="live_turn_vps"><input type="hidden" name="op" value="newsecret"><button class="linkbtn" onclick="return confirm(\'Make a new secret? You must run the new setup command on the VPS afterwards.\')">New secret</button></form>'
               . '<form method="post" style="display:inline">' . csrf_field() . '<input type="hidden" name="do" value="live_turn_vps"><input type="hidden" name="op" value="remove"><button class="linkbtn linkbtn--danger" onclick="return confirm(\'Stop using your own TURN server on the website?\')">Remove</button></form></div>'
               . '<p style="margin:0" data-turn-res class="muted"></p>'
               ;
        }
        echo '</section>';
    }
        echo '</div></div>';

        // history
        echo '<section class="card"><div class="card__head"><h2>Past sessions</h2></div>';
        $hist = array_values(array_filter($sessions, fn($x) => (int)$x['joins'] > 0));
        if (!$hist) echo empty_state('No sessions yet. They appear here after your first live session.');
        else {
            echo '<div class="table"><table><thead><tr><th>Session</th><th>Length</th><th>People</th><th>Most at once</th><th>Chat</th><th></th></tr></thead><tbody>';
            foreach (array_slice($hist, 0, 50) as $x) {
                echo '<tr><td><a href="/admin/?tab=live&id=' . h($x['id']) . '"><b>' . h($x['title'] ?: 'Live session') . '</b></a><small>' . h($fmt($x['started'], 'D j M Y, H:i')) . '</small></td>'
                   . '<td>' . ($x['ended'] ? h($dur($x['ended'] - $x['started'])) : (($room['session'] ?? '') === $x['id'] && $people ? '<span class="badge badge--green">Running</span>' : '—')) . '</td><td>' . count((array)$x['people']) . '</td><td>' . (int)$x['peak'] . '</td><td>' . count((array)$x['chat']) . '</td>'
                   . '<td style="white-space:nowrap"><a class="linkbtn" href="/admin/?tab=live&id=' . h($x['id']) . '">Open</a> · <a class="linkbtn" href="/admin/?tab=live&id=' . h($x['id']) . '&export=chat">Chat</a></td></tr>';
            }
            echo '</tbody></table></div>';
        }
        echo '</section>';
    }
}

// ===========================================================================
// ASSISTANT (chat box on the website)
// ===========================================================================
if ($tab === 'freetools') {
    require_once QA_ROOT . '/api/_freetools.php';
    $fts = ft_items();
    if (isset($_GET['item'])) {
        $fid = preg_replace('/[^a-f0-9]/', '', (string)$_GET['item']);
        $gk = in_array($_GET['kind'] ?? '', ['tool', 'supplier', 'prompt'], true) ? (string)$_GET['kind'] : '';
        $x = ['id' => '', 'kind' => $gk ?: 'prompt', 'title' => '', 'category' => '', 'sub' => '', 'ai' => [], 'country' => '', 'text' => '', 'url' => '', 'live' => true];
        foreach ($fts as $y) if ($fid !== '' && $y['id'] === $fid) $x = $y;
        if ($gk !== '') $x['kind'] = $gk;   // the Type list was changed
        $isSup = $x['kind'] === 'supplier';
        $isTool = $x['kind'] === 'tool' || $isSup;   // suppliers have a link and a free category, like tools
        $cats = array_values(array_unique(array_filter(array_column(array_filter($fts, fn($y) => ($y['kind'] === 'supplier') === $isSup), 'category'))));
        echo '<a class="back" href="/admin/?tab=freetools&ft=' . h($x['kind']) . '">' . icon('back') . 'Free tools</a>';
        echo '<header class="head"><div><h1>' . ($x['id'] ? 'Edit ' : 'Add a ') . ($isSup ? 'wholesale supplier' : ($isTool ? 'free tool' : 'free prompt')) . '</h1><p class="muted">Shown on <a href="/free-tools" target="_blank" rel="noopener">qalbeabbas.com/free-tools</a> as soon as you save.</p></div></header>';
        echo '<form method="post" enctype="multipart/form-data" class="card stack narrow">' . csrf_field() . '<input type="hidden" name="do" value="ft_save"><input type="hidden" name="fid" value="' . h($x['id']) . '">'
           . '<label>Type<select name="kind" data-k="' . h($x['kind']) . '" onchange="if(this.value===\'supplier\'||this.dataset.k===\'supplier\'){location=\'/admin/?tab=freetools&item=' . h($x['id'] ?: 'new') . '&kind=\'+this.value;return}var t=this.value===\'tool\',f=this.form;f.querySelector(\'[data-ft-url]\').hidden=!t;f.querySelectorAll(\'[data-ft-p]\').forEach(function(e){e.hidden=t});f.querySelector(\'[data-ft-ocat]\').hidden=!t&&f.topic.value!==\'other\';f.querySelector(\'[data-ft-tl]\').textContent=t?\'What the tool does (optional)\':\'The prompt\'">'
           . '<option value="prompt"' . (!$isTool ? ' selected' : '') . '>AI prompt (AI Prompts Valley)</option><option value="tool"' . ($isTool && !$isSup ? ' selected' : '') . '>Tool (Tools Valley)</option><option value="supplier"' . ($isSup ? ' selected' : '') . '>Wholesale supplier (Wholesale Suppliers)</option></select></label>'
           . '<label>' . ($isSup ? 'Supplier name' : 'Title') . '<input name="title" value="' . h($x['title']) . '" maxlength="120" required placeholder="' . ($isSup ? 'e.g. the company name' : ($isTool ? 'e.g. Canva' : 'e.g. Turn meeting notes into action items')) . '"></label>'
           . ($isSup ? '<label>Country<select name="country" required><option value="">Choose the country…</option>' . implode('', array_map(fn($k, $c) => '<option value="' . h($k) . '"' . ($x['country'] === $k ? ' selected' : '') . '>' . $c[1] . ' ' . h($c[2]) . '</option>', array_keys(FT_COUNTRIES), FT_COUNTRIES)) . '</select></label>' : '');
        // Prompts: category › topic from the Prompts Valley list (or Other), and the AI tools it suits.
        $curTopic = isset(FT_CATS[$x['category']]) ? $x['category'] . '|' . $x['sub'] : ($x['category'] !== '' ? 'other' : '');
        $opts = '<option value="">Choose a category and topic…</option>';
        foreach (FT_CATS as $c => $subs) {
            $opts .= '<optgroup label="' . h($c) . '">';
            foreach ($subs as $sb) $opts .= '<option value="' . h($c . '|' . $sb) . '"' . ($curTopic === $c . '|' . $sb ? ' selected' : '') . '>' . h($sb) . '</option>';
            $opts .= '<option value="' . h($c . '|') . '"' . ($curTopic === $c . '|' ? ' selected' : '') . '>' . h($c) . ' (no topic)</option></optgroup>';
        }
        $opts .= '<option value="other"' . ($curTopic === 'other' ? ' selected' : '') . '>Other (type a category below)</option>';
        echo '<label data-ft-p' . ($isTool ? ' hidden' : '') . '>Category and topic<select name="topic" onchange="this.form.querySelector(\'[data-ft-ocat]\').hidden=this.value!==\'other\'">' . $opts . '</select></label>'
           . '<fieldset data-ft-p class="ft-aipick"' . ($isTool ? ' hidden' : '') . '><legend>Works with <small>tick the AI tools this prompt is for; none ticked = any AI tool</small></legend><div style="display:flex;flex-wrap:wrap;gap:6px 16px">'
           . implode('', array_map(fn($a) => '<label class="check"><input type="checkbox" name="ai[]" value="' . h($a) . '"' . (in_array($a, $x['ai'], true) ? ' checked' : '') . '> ' . h($a) . '</label>', FT_AI)) . '</div></fieldset>';
        echo '<label data-ft-ocat' . ($isTool || $curTopic === 'other' ? '' : ' hidden') . '>Category <small>optional, e.g. ' . ($isSup ? 'Clothing, Electronics, Health &amp; beauty, General' : 'Amazon, Marketing, Trading') . '</small><input name="category" value="' . h(isset(FT_CATS[$x['category']]) ? '' : $x['category']) . '" maxlength="40" list="ft-cats"><datalist id="ft-cats">' . implode('', array_map(fn($c) => '<option value="' . h($c) . '">', $cats)) . '</datalist></label>'
           . '<label><span data-ft-tl>' . ($isSup ? 'What they sell (optional)' : ($isTool ? 'What the tool does (optional)' : 'The prompt')) . '</span><textarea name="text" rows="10" maxlength="8000" placeholder="Write it exactly as visitors should see and copy it. Use [brackets] for the parts people fill in.">' . h($x['text']) . '</textarea></label>'
           . ($isSup ? '<div class="ft-logo-field"><span class="ft-logo-field__label">Logo <small>optional · square works best (PNG with a transparent background, JPG or WebP, under 5 MB)</small></span><div style="display:flex;gap:14px;align-items:center;flex-wrap:wrap">'
               . '<span class="ft-logo-prev" data-logo-prev>' . ((string)($x['logo'] ?? '') !== '' ? '<img src="' . h($x['logo']) . '" alt="">' : h(mb_strtoupper(mb_substr($x['title'] ?: 'S', 0, 1)))) . '</span>'
               . '<span><input type="file" name="logo" accept="image/png,image/jpeg,image/webp" onchange="var f=this.files[0],p=this.form.querySelector(\'[data-logo-prev]\');if(f&&p){p.innerHTML=\'\';var i=new Image();i.src=window.URL.createObjectURL(f);p.appendChild(i)}">'
               . ((string)($x['logo'] ?? '') !== '' ? '<label class="check" style="margin-top:6px"><input type="checkbox" name="logoRemove" value="1"> Remove the logo (show the first letter instead)</label>' : '') . '</span></div></div>' : '')
           . '<label data-ft-url' . ($isTool ? '' : ' hidden') . '>' . ($isSup ? 'Supplier website' : 'Link to the tool') . '<input name="url" value="' . h($x['url']) . '" maxlength="500" placeholder="https://…"></label>'
           . '<label class="check"><input type="checkbox" name="live" value="1"' . ($x['live'] ? ' checked' : '') . '> Show on the website</label>'
           . '<button class="btn btn--primary">Save</button></form>';
        if ($x['id']) echo '<form method="post" class="narrow" style="margin-top:12px" onsubmit="return confirm(\'Delete this?\')">' . csrf_field() . '<input type="hidden" name="do" value="ft_delete"><input type="hidden" name="ft" value="' . h($x['kind']) . '"><input type="hidden" name="fid" value="' . h($x['id']) . '"><button class="linkbtn linkbtn--danger">Delete</button></form>';
    } else {
        $np = count(array_filter($fts, fn($x) => $x['kind'] === 'prompt')); $ns = count(array_filter($fts, fn($x) => $x['kind'] === 'supplier')); $nt = count($fts) - $np - $ns;
        echo '<header class="head"><div><h1>Free tools</h1><p class="muted">AI prompts, tools and wholesale suppliers for the <a href="/free-tools" target="_blank" rel="noopener">Free tools page</a>.</p></div>'
           . '<div style="display:flex;gap:8px;flex-wrap:wrap"><a class="btn btn--ghost" href="/free-tools" target="_blank" rel="noopener">' . icon('ext') . ' View the page</a></div></header>';
        // One list at a time: AI prompts, Tools or Wholesale suppliers (tabs; ?ft= keeps the choice after saving)
        $ft = in_array($_GET['ft'] ?? '', ['prompt', 'tool', 'supplier'], true) ? (string)$_GET['ft'] : 'prompt';
        $kinds = ['prompt' => ['AI prompts', $np, 'chat', 'AI Prompts Valley'], 'tool' => ['Tools', $nt + count(FT_BUILTIN), 'gift', 'Tools Valley'], 'supplier' => ['Wholesale suppliers', $ns, 'cart', 'Wholesale Suppliers']];
        echo '<nav class="ftx-tabs" aria-label="Free tools lists">';
        foreach ($kinds as $k => [$lab, $n, $ic]) { $off = count(array_filter($fts, fn($x) => $x['kind'] === $k && !$x['live']));
            echo '<a class="ftx-tab ftx-tab--' . $k . ($k === $ft ? ' is-on' : '') . '" href="/admin/?tab=freetools&ft=' . $k . '"' . ($k === $ft ? ' aria-current="page"' : '') . '><span class="ftx-tab__ic">' . icon($ic) . '</span><span class="ftx-tab__txt"><span>' . $lab . '</span><b>' . $n . '</b><em>' . ($k === 'tool' ? count(FT_BUILTIN) . ' built in' . ($nt ? ' · ' . ($nt - $off) . ' added' . ($off ? ' · ' . $off . ' hidden' : '') : '') : ($n ? ($n - $off) . ' live' . ($off ? ' · ' . $off . ' hidden' : '') : 'None yet')) . '</em></span>' . ($k === $ft ? '<i class="ftx-tab__tick">' . icon('check') . '</i>' : '') . '</a>'; }
        echo '</nav>';
        $rows = array_values(array_filter($fts, fn($x) => $x['kind'] === $ft));
        if ($ft === 'supplier') usort($rows, fn($a, $b) => (array_search($a['country'], array_keys(FT_COUNTRIES)) <=> array_search($b['country'], array_keys(FT_COUNTRIES))) ?: strcasecmp($a['title'], $b['title']));
        echo '<section class="card ftx ftx--' . $ft . '" data-ftx id="ft-' . ($ft === 'supplier' ? 'suppliers' : $ft . 's') . '"><div class="ftx__bar">'
           . '<div class="ftx__title"><h2>' . $kinds[$ft][3] . ' <small data-ftx-n>' . (count($rows) + ($ft === 'tool' ? count(FT_BUILTIN) : 0)) . '</small></h2><p>' . ($ft === 'prompt' ? 'Prompts people copy from the AI Prompts Valley.' : ($ft === 'tool' ? 'Everything in the Tools Valley: the generators built into this website, then the tools you add.' : 'Supplier websites, sorted by country, in the Wholesale Suppliers valley.')) . '</p></div>'
           . '<div class="ftx__tools"><label class="ftx__find">' . icon('search') . '<input type="search" class="ftx__search" placeholder="Search ' . ($ft === 'supplier' ? 'suppliers' : ($ft === 'tool' ? 'tools' : 'prompts')) . '…" data-ftx-q aria-label="Search this list"></label>';
        echo '<a class="btn btn--primary btn--sm" href="/admin/?tab=freetools&item=new&kind=' . $ft . '">+ Add ' . ($ft === 'supplier' ? 'a supplier' : ($ft === 'tool' ? 'a tool' : 'a prompt')) . '</a></div></div>';
        if ($ft === 'supplier' && $rows) {
            echo '<div class="ftx__chips" role="group" aria-label="Country"><button type="button" class="is-on" data-ftx-c="">All <b>' . count($rows) . '</b></button>';
            foreach (FT_COUNTRIES as $ck => $c) echo '<button type="button" data-ftx-c="' . $ck . '">' . $c[1] . ' ' . h($c[0]) . ' <b>' . count(array_filter($rows, fn($x) => $x['country'] === $ck)) . '</b></button>';
            echo '</div>';
        }
        if (!$rows && $ft !== 'tool') echo empty_state($ft === 'prompt' ? 'No prompts yet. Add your first one with “+ Add a prompt”.' : ($ft === 'supplier' ? 'No suppliers yet. Add your first one with “+ Add a supplier” (UK, USA or Australia).' : 'No tools yet. Add your first one with “+ Add a tool”. The Invoice and Quotation generators are built in and always show.'));
        elseif ($ft === 'prompt') {
            $key = fn($x) => mb_strtolower($x['category']) . '|' . mb_strtolower($x['sub']);
            $cnt = [];
            foreach ($rows as $x) { $c = mb_strtolower($x['category']); $cnt[$c] = ($cnt[$c] ?? 0) + 1; $cnt[$key($x)] = ($cnt[$key($x)] ?? 0) + 1; }
            $other = array_values(array_unique(array_filter(array_map(fn($x) => isset(FT_CATS[$x['category']]) ? '' : ($x['category'] !== '' ? $x['category'] : 'No category'), $rows))));
            echo '<div class="ftx-pv"><details class="ftx-pv__side" open data-ftx-side><summary><span>Category</span><b data-ftx-where>All prompts</b>' . icon('arrow') . '</summary><nav aria-label="Prompt categories">'
               . '<button type="button" class="ftx-pv__all is-on" data-ftx-p="">All prompts<em>' . count($rows) . '</em></button>';
            foreach (FT_CATS as $c => $subs) {
                $lc = mb_strtolower($c);
                echo '<div class="ftx-pv__grp"><button type="button" class="ftx-pv__cat" data-ftx-p="' . h($lc) . '">' . h($c) . '<em>' . ($cnt[$lc] ?? 0) . '</em></button>';
                foreach ($subs as $sub) { $k = $lc . '|' . mb_strtolower($sub); echo '<button type="button" class="ftx-pv__top' . (empty($cnt[$k]) ? ' is-empty' : '') . '" data-ftx-p="' . h($k) . '">' . h($sub) . '<em>' . ($cnt[$k] ?? '–') . '</em></button>'; }
                echo '</div>';
            }
            if ($other) {
                echo '<div class="ftx-pv__grp"><p class="ftx-pv__lbl">Other</p>';
                foreach ($other as $c) { $lc = $c === 'No category' ? '' : mb_strtolower($c); echo '<button type="button" class="ftx-pv__top" data-ftx-p="' . h($lc === '' ? '|' : $lc) . '">' . h($c) . '<em>' . ($lc === '' ? count(array_filter($rows, fn($x) => $x['category'] === '')) : ($cnt[$lc] ?? 0)) . '</em></button>'; }
                echo '</div>';
            }
            echo '</nav></details><div class="ftx-pv__main"><ul class="ftx-cards">';
            foreach ($rows as $x) {
                echo '<li class="ftx-card ftx__row' . ($x['live'] ? '' : ' is-off') . '" data-q="' . h(mb_strtolower($x['title'] . ' ' . $x['category'] . ' ' . $x['sub'] . ' ' . implode(' ', $x['ai']) . ' ' . $x['text'])) . '" data-p="' . h($key($x)) . '">'
                   . '<div class="ftx-card__top"><span class="ftx__logo">' . icon('chat') . '</span><span class="ftx__state"><i></i>' . ($x['live'] ? 'Live' : 'Hidden') . '</span></div>'
                   . '<b class="ftx-card__title">' . h($x['title']) . '</b>'
                   . '<small class="ftx-card__meta">' . ($x['sub'] !== '' ? h($x['sub']) : h($x['category'] !== '' ? $x['category'] : 'No category')) . '</small>'
                   . ($x['ai'] ? '<span class="ftx-card__ai">' . implode('', array_map(fn($a) => '<i>' . h($a) . '</i>', $x['ai'])) . '</span>' : '<span class="ftx-card__ai"><i class="is-any">Any AI tool</i></span>')
                   . '<div class="ftx-card__foot"><small>' . ($x['updatedAt'] ? ago($x['updatedAt']) : '') . '</small><span class="ftx__acts"><a class="ftx__edit" href="/admin/?tab=freetools&item=' . h($x['id']) . '">Edit</a>'
                   . '<form method="post">' . csrf_field() . '<input type="hidden" name="do" value="ft_toggle"><input type="hidden" name="ft" value="prompt"><input type="hidden" name="fid" value="' . h($x['id']) . '"><button class="ftx__hide">' . ($x['live'] ? 'Hide' : 'Show') . '</button></form></span></div></li>';
            }
            echo '</ul><p class="ftx__none" data-ftx-none hidden>Nothing matches. Try another word or category.</p></div></div>';
        }
        else {
            echo '<ul class="ftx__list">';
            if ($ft === 'tool') foreach (FT_BUILTIN as $x)   // built into the website: always on, opened from here
                echo '<li class="ftx__row is-builtin" data-q="' . h(mb_strtolower($x['title'] . ' ' . $x['category'] . ' ' . $x['url'])) . '" data-f="" data-c="">'
                   . '<span class="ftx__logo">' . h(mb_strtoupper(mb_substr($x['title'], 0, 1))) . '</span>'
                   . '<span class="ftx__main"><b>' . h($x['title']) . '</b><small>Built into this website · ' . h($x['category']) . ' · qalbeabbas.com' . h($x['url']) . '</small></span>'
                   . '<span class="ftx__state ftx__state--built"><i></i>Built in</span>'
                   . '<span class="ftx__acts"><a class="ftx__edit" href="' . h($x['url']) . '" target="_blank" rel="noopener">Open ' . icon('ext') . '</a></span></li>';
            if (!$rows) echo '<li class="ftx__hint">No tools added yet. Use “+ Add a tool” to put another tool (with its link) in the Tools Valley.</li>';
            foreach ($rows as $x) {
                $isS = $x['kind'] === 'supplier'; $cty = $isS && isset(FT_COUNTRIES[$x['country']]) ? FT_COUNTRIES[$x['country']] : null;
                $lg = $isS && preg_match('#^/blog-img/[A-Za-z0-9._-]+$#', (string)($x['logo'] ?? '')) ? $x['logo'] : '';
                $meta = [];
                if ($cty) $meta[] = $cty[1] . ' ' . h($cty[0]);
                if ($x['category'] !== '') $meta[] = h($x['category']) . ($x['sub'] !== '' ? ' › ' . h($x['sub']) : '');
                if ($x['ai']) $meta[] = h(implode(', ', $x['ai']));
                if ($isS && $x['url'] !== '') $meta[] = h(preg_replace('#^www\.#', '', (string)parse_url($x['url'], PHP_URL_HOST)));
                if ($x['updatedAt']) $meta[] = ago($x['updatedAt']);
                echo '<li class="ftx__row' . ($x['live'] ? '' : ' is-off') . '" data-q="' . h(mb_strtolower($x['title'] . ' ' . $x['category'] . ' ' . $x['sub'] . ' ' . implode(' ', $x['ai']) . ' ' . $x['url'])) . '" data-f="' . h(mb_strtolower($x['category'])) . '" data-c="' . h($x['country']) . '">'
                   . '<span class="ftx__logo' . ($lg !== '' ? ' has-img' : '') . '">' . ($lg !== '' ? '<img src="' . h($lg) . '" alt="" width="36" height="36" loading="lazy">' : ($x['kind'] === 'prompt' ? icon('chat') : h(mb_strtoupper(mb_substr($x['title'], 0, 1))))) . '</span>'
                   . '<span class="ftx__main"><b>' . h($x['title']) . '</b><small>' . implode(' · ', $meta) . '</small></span>'
                   . '<span class="ftx__state"><i></i>' . ($x['live'] ? 'Live' : 'Hidden') . '</span>'
                   . '<span class="ftx__acts"><a class="ftx__edit" href="/admin/?tab=freetools&item=' . h($x['id']) . '">Edit</a>'
                   . '<form method="post">' . csrf_field() . '<input type="hidden" name="do" value="ft_toggle"><input type="hidden" name="ft" value="' . $ft . '"><input type="hidden" name="fid" value="' . h($x['id']) . '"><button class="ftx__hide">' . ($x['live'] ? 'Hide' : 'Show') . '</button></form></span></li>';
            }
            echo '</ul><p class="ftx__none" data-ftx-none hidden>Nothing matches. Try another word.</p>';
        }
        echo '</section>';
        // search, category and country filters (this page only)
        echo '<script>(function(){var w=document.querySelector("[data-ftx]");if(!w)return;var q=w.querySelector("[data-ftx-q]"),c="",p="",rows=[].slice.call(w.querySelectorAll(".ftx__row")),n=w.querySelector("[data-ftx-n]"),none=w.querySelector("[data-ftx-none]"),side=w.querySelector("[data-ftx-side]"),where=w.querySelector("[data-ftx-where]");'
           . 'if(side&&window.matchMedia("(max-width: 900px)").matches)side.removeAttribute("open");'
           . 'function inP(r){if(!p)return true;var v=r.getAttribute("data-p")||"";return p.indexOf("|")>=0?v===p:v.split("|")[0]===p}'
           . 'function run(){var t=(q.value||"").trim().toLowerCase(),k=0;rows.forEach(function(r){var ok=(!t||r.getAttribute("data-q").indexOf(t)>=0)&&inP(r)&&(!c||r.getAttribute("data-c")===c);r.hidden=!ok;if(ok)k++});n.textContent=k===rows.length?rows.length:k+" of "+rows.length;if(none)none.hidden=k>0}'
           . 'q.addEventListener("input",run);'
           . 'w.addEventListener("click",function(e){var b=e.target.closest("[data-ftx-c]");if(b){c=b.getAttribute("data-ftx-c");[].forEach.call(w.querySelectorAll("[data-ftx-c]"),function(x){x.classList.toggle("is-on",x===b)});run();return}'
           . 'b=e.target.closest("[data-ftx-p]");if(!b)return;p=b.getAttribute("data-ftx-p");[].forEach.call(w.querySelectorAll("[data-ftx-p]"),function(x){x.classList.toggle("is-on",x===b)});if(where)where.textContent=b.firstChild.textContent;run();if(side&&window.matchMedia("(max-width: 900px)").matches)side.removeAttribute("open")});})();</script>';
    }
}

if ($tab === 'assistant') {
    $as = qa_assistant();
    $since = time() - 30 * 86400;
    $recent = array_values(array_filter($assistLog, fn($r) => strtotime($r['at']) > $since));
    $typed = array_values(array_filter($recent, fn($r) => ($r['kind'] ?? '') === 'typed'));
    $missed = array_values(array_filter($typed, fn($r) => ($r['hit'] ?? '') === ''));
    $open = array_values(array_filter($missed, fn($r) => empty($r['handled'])));
    $chats = count(array_unique(array_filter(array_column($recent, 'sid'))));
    $rate = $typed ? round((count($typed) - count($missed)) / count($typed) * 100) : 100;
    $know = ['services' => 0, 'faqs' => 0, 'prices' => 0];
    $raw = (string)@file_get_contents(QA_ROOT . '/assets/js/assistant-data.js');
    if (preg_match('/=\s*(\{.*\});\s*$/s', $raw, $m) && is_array($kd = json_decode($m[1], true))) {
        $know['services'] = count($kd['services'] ?? []);
        foreach ($kd['services'] ?? [] as $sv) { $know['faqs'] += count($sv['faqs'] ?? []); $know['prices'] += count($sv['prices'] ?? []); }
    }

    // Add / edit one answer
    if (isset($_GET['answer'])) {
        $aid = preg_replace('/[^a-f0-9]/', '', (string)$_GET['answer']);
        $x = ['id' => '', 'q' => qa_text($_GET['q'] ?? '', 200), 'keywords' => '', 'a' => '', 'link' => '', 'label' => '', 'live' => true];
        foreach ($as['answers'] as $y) if ($aid !== '' && $y['id'] === $aid) $x = $y;
        echo '<a class="back" href="/admin/?tab=assistant">' . icon('back') . 'Assistant</a>';
        echo '<header class="head"><div><h1>' . ($x['id'] ? 'Edit answer' : 'Add an answer') . '</h1><p class="muted">When a visitor asks something similar, the assistant shows your answer first.</p></div></header>';
        echo '<form method="post" class="card stack narrow">' . csrf_field() . '<input type="hidden" name="do" value="assistant_answer_save"><input type="hidden" name="aid" value="' . h($x['id']) . '">'
           . (!empty($_GET['log']) ? '<input type="hidden" name="logid" value="' . h(preg_replace('/[^a-f0-9]/', '', (string)$_GET['log'])) . '">' : '')
           . '<label>Question<input name="q" value="' . h($x['q']) . '" maxlength="200" required placeholder="e.g. What is your refund policy?"></label>'
           . '<label>Other words people use <small>optional — separate with spaces, English or Roman Urdu</small><input name="keywords" value="' . h($x['keywords']) . '" maxlength="300" placeholder="refund money back cancel wapis"></label>'
           . '<label>Answer<textarea name="a" rows="6" maxlength="3000" required placeholder="Write the answer exactly as visitors should see it.">' . h($x['a']) . '</textarea></label>'
           . '<div class="row2"><label>Link <small>optional</small><input name="link" value="' . h($x['link']) . '" maxlength="300" placeholder="/terms or https://…"></label><label>Link text <small>optional</small><input name="label" value="' . h($x['label']) . '" maxlength="60" placeholder="Read our terms"></label></div>'
           . '<label class="check"><input type="checkbox" name="live" value="1"' . ($x['live'] ? ' checked' : '') . '> Use this answer on the website</label>'
           . '<button class="btn btn--primary">Save answer</button></form>';
        if ($x['id']) echo '<form method="post" class="narrow" style="margin-top:12px" onsubmit="return confirm(\'Delete this answer?\')">' . csrf_field() . '<input type="hidden" name="do" value="assistant_answer_delete"><input type="hidden" name="aid" value="' . h($x['id']) . '"><button class="linkbtn linkbtn--danger">Delete this answer</button></form>';
    } else {
        echo '<header class="head"><div><h1>Website assistant</h1><p class="muted">The chat box on every page of your website. It answers instantly from your services, prices, “How it works” steps and FAQs — and from the answers you add here.</p></div>'
           . '<div style="display:flex;gap:8px;flex-wrap:wrap"><a class="btn btn--ghost" href="/" target="_blank" rel="noopener">' . icon('ext') . ' Try it on the website</a><a class="btn btn--primary" href="/admin/?tab=assistant&answer=new">+ Add an answer</a></div></header>';
        if (!$as['enabled']) echo '<div class="notice">' . icon('warn') . '<p>The assistant is <b>switched off</b> — visitors don\'t see it. Turn it on in the settings below.</p></div>';
        echo '<div class="stats">'
           . '<div class="stat"><span class="stat__ic stat__ic--blue">' . icon('chat') . '</span><span><b>' . $chats . '</b>Conversations (30 days)</span></div>'
           . '<div class="stat"><span class="stat__ic stat__ic--teal">' . icon('search') . '</span><span><b>' . count($typed) . '</b>Typed questions (30 days)</span></div>'
           . '<div class="stat"><span class="stat__ic stat__ic--green">' . icon('check') . '</span><span><b>' . $rate . '%</b>Answered automatically</span></div>'
           . '<a class="stat" href="#missed"><span class="stat__ic stat__ic--amber">' . icon('warn') . '</span><span><b>' . count($open) . '</b>Need an answer from you</span></a>'
           . '</div>';

        echo '<div class="grid2">';
        // Questions it couldn't answer
        echo '<section class="card" id="missed"><div class="card__head"><h2>Questions it couldn\'t answer</h2><small class="muted">Add an answer and it will know next time</small></div>';
        if (!$open) echo empty_state('Nothing waiting — every recent question was answered.');
        else {
            echo '<ul class="list">';
            foreach (array_slice($open, 0, 25) as $r) {
                echo '<li style="display:flex;gap:10px;align-items:center;padding:10px 0"><span class="grow"><b>“' . h($r['q']) . '”</b><small>' . ago($r['at']) . ($r['page'] ? ' · on ' . h($r['page']) : '') . '</small></span>'
                   . '<a class="btn btn--primary btn--sm" href="/admin/?tab=assistant&answer=new&q=' . urlencode($r['q']) . '&log=' . h($r['id']) . '">Answer</a>'
                   . '<form method="post">' . csrf_field() . '<input type="hidden" name="do" value="assistant_log_handled"><input type="hidden" name="id" value="' . h($r['id']) . '"><button class="linkbtn" title="Hide from this list">Dismiss</button></form></li>';
            }
            echo '</ul>';
        }
        echo '<p class="muted" style="margin:12px 0 0"><small>Visitors who leave their email in the chat appear in <a href="/admin/?tab=enquiries">Enquiries</a> (source “Website assistant”).</small></p></section>';

        // Most asked
        $top = [];
        foreach ($recent as $r) if (($r['hitTitle'] ?? '') !== '') $top[$r['hitTitle']] = ($top[$r['hitTitle']] ?? 0) + 1;
        arsort($top);
        echo '<section class="card"><div class="card__head"><h2>Most asked about</h2><small class="muted">Last 30 days</small></div>';
        if (!$top) echo empty_state('No questions yet. Open your website and try the “Ask us” button.');
        else {
            $max = max($top);
            echo '<ul class="list">';
            foreach (array_slice($top, 0, 10, true) as $t => $n) echo '<li style="padding:8px 0"><div style="display:flex;justify-content:space-between;gap:10px"><span>' . h($t) . '</span><b>' . $n . '</b></div><div style="height:6px;border-radius:6px;background:var(--line);margin-top:6px"><div style="height:6px;border-radius:6px;background:var(--gold);width:' . max(4, round($n / $max * 100)) . '%"></div></div></li>';
            echo '</ul>';
        }
        echo '</section></div>';

        // Your answers
        echo '<section class="card"><div class="card__head"><h2>Your answers (' . count($as['answers']) . ')</h2><a href="/admin/?tab=assistant&answer=new">+ Add an answer</a></div>';
        if (!$as['answers']) echo empty_state('No extra answers yet. Add answers for questions about refunds, payment methods, timings, office visits — anything visitors ask that isn\'t on your service pages.');
        else {
            echo '<div class="table"><table><thead><tr><th>Question</th><th>Answer</th><th>Status</th></tr></thead><tbody>';
            foreach ($as['answers'] as $x) echo '<tr onclick="location=\'/admin/?tab=assistant&answer=' . h($x['id']) . '\'"><td><a href="/admin/?tab=assistant&answer=' . h($x['id']) . '">' . h($x['q']) . '</a>' . ($x['keywords'] ? '<small>' . h($x['keywords']) . '</small>' : '') . '</td><td><small>' . h(mb_strimwidth($x['a'], 0, 120, '…')) . '</small></td><td>' . ($x['live'] ? '<span class="badge badge--green">Live</span>' : '<span class="badge badge--grey">Off</span>') . '</td></tr>';
            echo '</tbody></table></div>';
        }
        echo '</section>';

        echo '<div class="grid2">';
        // Settings
        echo '<form method="post" class="card stack">' . csrf_field() . '<input type="hidden" name="do" value="assistant_settings"><h2>Settings</h2>'
           . '<label class="check"><input type="checkbox" name="enabled" value="1"' . ($as['enabled'] ? ' checked' : '') . '> Show the assistant on the website</label>'
           . '<label>Name<input name="name" value="' . h($as['name']) . '" maxlength="60"></label>'
           . '<label>Welcome message<textarea name="welcome" rows="3" maxlength="600">' . h($as['welcome']) . '</textarea></label>'
           . '<button class="btn btn--primary">Save settings</button></form>';
        // What it knows
        echo '<section class="card stack"><h2>What it already knows</h2><ul class="checks">'
           . '<li class="is-ok"><b>' . $know['services'] . ' services</b> — description and the step-by-step “How it works” process from each service page</li>'
           . '<li class="is-ok"><b>' . $know['prices'] . ' prices</b> — your price lists (changes in <a href="/admin/?tab=prices">Prices</a> show automatically)</li>'
           . '<li class="is-ok"><b>' . $know['faqs'] . ' FAQs</b> — the questions on your service pages</li>'
           . '<li class="is-ok"><b>Consultations, University courses &amp; contact details</b></li>'
           . '<li class="is-ok"><b>' . count(array_filter($as['answers'], fn($x) => $x['live'])) . ' answers you added</b> — checked first</li></ul>'
           . '<p class="muted" style="margin:0"><small>When a page, price or FAQ on the website changes, the assistant learns it with the next website update.</small></p></section>';
        echo '</div>';

        // Recent questions
        $f = $filter === 'missed' ? 'missed' : ($filter === 'all' ? 'all' : '');
        $rows = array_values(array_filter($assistLog, function ($r) use ($f, $q) {
            if ($f === '' && ($r['kind'] ?? '') !== 'typed') return false;
            if ($f === 'missed' && (($r['hit'] ?? '') !== '' || ($r['kind'] ?? '') !== 'typed')) return false;
            return matches($r, $q, ['q', 'hitTitle', 'page']);
        }));
        echo '<section class="card"><div class="card__head"><h2>Question history</h2>' . ($assistLog ? '<form method="post" onsubmit="return confirm(\'Clear the whole question history?\')">' . csrf_field() . '<input type="hidden" name="do" value="assistant_log_clear"><button class="linkbtn linkbtn--danger">Clear history</button></form>' : '') . '</div>';
        echo toolbar('assistant', ['' => 'Typed questions', 'missed' => 'Not answered', 'all' => 'Everything (incl. buttons)'], $f, $q, 'Search questions…');
        if (!$rows) echo empty_state('No questions yet.');
        else {
            echo '<div class="table"><table><thead><tr><th>Question</th><th>Answer shown</th><th>Page</th><th>When</th></tr></thead><tbody>';
            foreach (array_slice($rows, 0, 100) as $r) {
                $ans = ($r['hit'] ?? '') === '' ? '<span class="badge badge--amber">Not answered</span>' . (!empty($r['handled']) ? ' <small>handled</small>' : '') : h($r['hitTitle']);
                echo '<tr><td>' . h($r['q']) . (($r['kind'] ?? '') === 'button' ? ' <small>button</small>' : '') . '</td><td>' . $ans . '</td><td><small>' . h($r['page']) . '</small></td><td><small>' . ago($r['at']) . '</small></td></tr>';
            }
            echo '</tbody></table></div>' . (count($rows) > 100 ? '<p class="muted"><small>Showing the latest 100 of ' . count($rows) . '.</small></p>' : '');
        }
        echo '<p class="muted" style="margin:10px 0 0"><small>Only the question text, the page and the time are saved (no names or IP addresses). The latest 3,000 are kept.</small></p></section>';
    }
}

// ===========================================================================
// SEO
// ===========================================================================
/** Every address that should be in Google: pages in the sitemaps plus published blog posts. */
function seo_index_urls(): array {
    $u = [];
    foreach (seo_sitemap_status() as $slug => $r) if ($r['in']) $u[] = seo_url($slug);
    foreach (blog_posts() as $p) if (blog_is_live($p) && empty($p['noindex']) && empty($p['canonical'])) $u[] = blog_url($p);
    return array_values(array_unique($u));
}
function gsc_inspect_link(string $url): string {
    $site = 'https://www.qalbeabbas.com/';
    try { require_once __DIR__ . '/../api/_google.php'; $g = g_settings(); if ($g['site'] !== '') $site = $g['site']; } catch (Throwable $e) {}
    return 'https://search.google.com/search-console/inspect?resource_id=' . rawurlencode($site) . '&id=' . rawurlencode($url);
}
function g_connected_for_sitemaps(): bool {
    try { require_once __DIR__ . '/../api/_google.php'; $g = g_settings(); return $g['key'] !== '' && $g['site'] !== ''; } catch (Throwable $e) { return false; }
}
function seo_page_tabs(string $slug, string $on): string {
    $c = '/admin/?tab=seo&content=' . h($slug);
    $tabs = ['seo' => ['/admin/?tab=seo&page=' . h($slug), 'SEO &amp; keywords'], 'text' => [$c, 'Edit text'], 'links' => [$c . '&part=links', 'Buttons'],
             'images' => ['/admin/?tab=seo&view=images&pg=' . h($slug), 'Images'], 'layout' => [$c . '&part=layout', 'Layout'], 'sections' => [$c . '&part=sections', 'Add content']];
    $out = '<nav class="subtabs" aria-label="Page editor">';
    foreach ($tabs as $k => [$u, $l]) $out .= '<a class="' . ($on === $k ? 'is-on' : '') . '" href="' . $u . '"' . ($on === $k ? ' aria-current="page"' : '') . '>' . $l . '</a>';
    return $out . '</nav>';
}
if ($tab === 'seo' && isset($_GET['page'])) {
    $slug = preg_replace('/[^a-z0-9-]/', '', (string)$_GET['page']);
    $pages = seo_pages();
    if (!isset($pages[$slug])) { echo empty_state('Page not found.'); }
    else {
        $html = seo_page_html($slug, $pages[$slug]);
        $def = seo_defaults($html);
        $o = seo_overrides()[$slug] ?? [];
        $e = seo_effective($def, $o);
        $checks = seo_checks($html, $e);
        $score = seo_score($checks);
        $url = seo_url($slug);
        $imgs = array_filter(qa_read('media'), fn($m) => ($m['kind'] ?? '') === 'image');
        echo '<a class="back" href="/admin/?tab=seo">' . icon('back') . 'All pages</a>';
        echo '<header class="head"><div><h1>' . h($slug === 'index' ? 'Home page' : ucwords(str_replace('-', ' ', $slug))) . '</h1><p class="muted"><a href="' . h($url) . '" target="_blank" rel="noopener">' . h($url) . '</a></p></div><div class="head__badges">' . score_badge($score) . words_badge(seo_word_count($html)) . ($o ? '<span class="badge badge--blue">Edited</span>' : '<span class="badge badge--grey">Original</span>') . '</div></header>' . seo_page_tabs($slug, 'seo');
        echo '<div class="grid2 grid2--wide"><form method="post" class="card stack seo-form">' . csrf_field() . '<input type="hidden" name="do" value="seo_page_save"><input type="hidden" name="page" value="' . h($slug) . '">'
           . '<h2>Google search result</h2>'
           . '<div class="serp"><span class="serp__url">' . h(preg_replace('#^https://#', '', $url)) . '</span><span class="serp__title" data-serp-title>' . h($e['title']) . '</span><span class="serp__desc" data-serp-desc>' . h($e['description']) . '</span></div>'
           . '<label>Focus keyword <small>The main search phrase this page should rank for (used for the checks).</small><input name="keyword" value="' . h($e['keyword']) . '" maxlength="80" placeholder="e.g. Amazon FBA services UK"></label>'
           . '<label>Meta title <small data-count="title">' . mb_strlen($e['title']) . ' / 60</small><input name="title" value="' . h($e['title']) . '" maxlength="120" data-max="60" data-serp="title" placeholder="' . h($def['title']) . '"></label>'
           . '<label>Meta description <small data-count="description">' . mb_strlen($e['description']) . ' / 160</small><textarea name="description" rows="3" maxlength="320" data-max="160" data-serp="desc" placeholder="' . h($def['description']) . '">' . h($e['description']) . '</textarea></label>'
           . '<h2 style="margin-top:8px">Social sharing (Facebook, WhatsApp, LinkedIn, X)</h2>'
           . '<label>Share title <small>Leave empty to use the meta title.</small><input name="ogTitle" value="' . h($o['ogTitle'] ?? '') . '" maxlength="120"></label>'
           . '<label>Share description <small>Leave empty to use the meta description.</small><textarea name="ogDescription" rows="2" maxlength="320">' . h($o['ogDescription'] ?? '') . '</textarea></label>'
           . '<label>Share image <small>1200×630 works best. Pick from the media library or paste a link.</small>';
        if ($imgs) {
            echo '<select data-pick-image><option value="">Choose from the media library…</option>';
            foreach ($imgs as $m) echo '<option value="' . h($m['url']) . '" data-alt="' . h($m['alt'] ?? '') . '"' . (($o['ogImage'] ?? '') === $m['url'] ? ' selected' : '') . '>' . h($m['name']) . '</option>';
            echo '</select>';
        }
        echo '<input name="ogImage" value="' . h($o['ogImage'] ?? '') . '" maxlength="500" placeholder="' . h($def['ogImage']) . '"></label>'
           . ($e['ogImage'] ? '<img class="seo-share" src="' . h($e['ogImage']) . '" alt="">' : '')
           . '<label>Share image description (alt text)<input name="ogImageAlt" value="' . h($o['ogImageAlt'] ?? '') . '" maxlength="200" placeholder="' . h($def['ogImageAlt']) . '"></label>'
           . '<label>Share card on X <small>Large image or small square</small><select name="twitterCard"><option value="summary_large_image"' . ($e['twitterCard'] !== 'summary' ? ' selected' : '') . '>Large image</option><option value="summary"' . ($e['twitterCard'] === 'summary' ? ' selected' : '') . '>Small image</option></select></label>'
           . '<h2 style="margin-top:8px">Advanced</h2>'
           . '<label>Secondary keywords <small>Other phrases this page covers, separated by commas. Kept as a note for planning; not shown on the page.</small><input name="keywords2" value="' . h($e['keywords2']) . '" maxlength="300" placeholder="e.g. FBA account management, Amazon PPC UK"></label>'
           . '<label>Canonical URL <small>Leave as is unless this content lives at another address.</small><input name="canonical" value="' . h($o['canonical'] ?? '') . '" maxlength="300" placeholder="' . h($def['canonical'] ?: $url) . '" spellcheck="false"></label>'
           . '<label class="check"><input type="checkbox" name="noindex" value="1"' . ($e['noindex'] ? ' checked' : '') . '> Hide this page from Google (noindex) and remove it from the sitemap</label>'
           . '<label class="check"><input type="checkbox" name="nofollow" value="1"' . ($e['nofollow'] ? ' checked' : '') . '> Ask search engines not to follow the links on this page (nofollow)</label>'
           . '<label>Extra schema (JSON-LD) <small>Already on this page: ' . h(implode(', ', seo_schema_types($html)) ?: 'none') . '. Paste extra structured data only if needed, e.g. a VideoObject.</small><textarea name="schema" rows="5" spellcheck="false" class="mono" placeholder="{&quot;@context&quot;: &quot;https://schema.org&quot;, &quot;@type&quot;: &quot;…&quot;}">' . h($e['schema'] !== '' ? json_encode(json_decode($e['schema'], true), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '') . '</textarea></label>'
           . '<div class="btn-row"><button class="btn btn--primary">Save SEO</button><a class="btn btn--ghost" href="' . h($url) . '" target="_blank" rel="noopener">View page</a></div></form>';
        echo '<section class="card"><div class="card__head"><h2>Page check</h2>' . score_badge($score) . '</div><ul class="checks">';
        foreach ($checks as [$label, $ok, $detail]) echo '<li class="' . ($ok ? 'is-ok' : 'is-no') . '"><b>' . h($label) . '</b>' . ($detail !== '' ? ' — <small class="muted">' . h($detail) . '</small>' : '') . '</li>';
        echo '</ul><p class="muted" style="margin:12px 0 0"><small>Headings, text, images and links come from the page itself. Title, description, share details and Google visibility are what you set here.</small></p>';
        if ($o) echo '<form method="post" style="margin-top:14px" onsubmit="return confirm(\'Go back to the original SEO for this page?\')">' . csrf_field() . '<input type="hidden" name="do" value="seo_page_reset"><input type="hidden" name="page" value="' . h($slug) . '"><button class="linkbtn linkbtn--danger">Reset to original</button></form>';
        // Keyword usage
        $use = seo_keyword_usage($html, $e, $slug);
        $yn = fn(bool $v) => $v ? '<span class="yn yn--y" title="Yes">✓</span>' : '<span class="yn yn--n" title="No">✗</span>';
        echo '<div class="kw-box"><h2>Keyword usage</h2>';
        if (!$use) echo '<p class="muted">Add a focus keyword (and secondary keywords) on the left to see where they appear.</p>';
        else {
            echo '<div class="table"><table class="kw-use"><thead><tr><th>Keyword</th><th>Title</th><th>Desc.</th><th>H1</th><th>H2/H3</th><th>Text</th></tr></thead><tbody>';
            foreach ($use as $u) echo '<tr><td>' . ($u['main'] ? '<b>' . h($u['kw']) . '</b><small class="muted"> main</small>' : h($u['kw'])) . '</td><td>' . $yn($u['title']) . '</td><td>' . $yn($u['desc']) . '</td><td>' . $yn($u['h1']) . '</td><td>' . $yn($u['h2']) . '</td><td><span class="' . ($u['count'] ? ($u['density'] > 3 ? 'bad' : 'ok') : 'bad') . '">' . $u['count'] . '×</span>' . ($u['density'] > 3 ? ' <small class="bad">too often</small>' : '') . '</td></tr>';
            echo '</tbody></table></div><p class="muted"><small>Missing from the text or headings? Add it with <a href="/admin/?tab=seo&content=' . h($slug) . '">Edit text</a> or <a href="/admin/?tab=seo&content=' . h($slug) . '&part=sections">Add content</a>.</small></p>';
        }
        $mine = array_map('mb_strtolower', seo_kw_list($e));
        $ideas = array_filter(seo_keyword_ideas($html, $e, 6), fn($i) => !in_array($i['kw'], $mine, true));
        if ($ideas) {
            echo '<h3 class="kw-h">Keyword ideas from this page</h3><div class="chipline">';
            foreach ($ideas as $i) echo '<span class="kw-chip">' . h($i['kw']) . '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="do" value="seo_kw_assign"><input type="hidden" name="back" value="page"><input type="hidden" name="page" value="' . h($slug) . '"><input type="hidden" name="kw" value="' . h($i['kw']) . '"><input type="hidden" name="as" value="' . (trim($e['keyword']) === '' ? 'focus' : 'secondary') . '"><button class="kw-chip__btn" title="' . (trim($e['keyword']) === '' ? 'Use as focus keyword' : 'Add as secondary keyword') . '">' . (trim($e['keyword']) === '' ? 'Use' : '+') . '</button></form></span>';
            echo '</div><p class="muted"><small>From this page\'s title and headings. Real searches: <a href="/admin/?tab=seo&view=keywords">Keywords</a>.</small></p>';
        }
        echo '</div>';
        echo '</section></div>';
        echo '<script>(function(){var f=document.querySelector(".seo-form");if(!f)return;'
           . 'f.querySelectorAll("[data-max]").forEach(function(el){var c=f.querySelector("[data-count=\'"+el.name+"\']"),t=f.querySelector(el.dataset.serp==="title"?"[data-serp-title]":"[data-serp-desc]");function u(){var v=el.value||el.placeholder;c.textContent=v.length+" / "+el.dataset.max;c.className=v.length>el.dataset.max*1.05?"bad":"";t.textContent=v;}el.addEventListener("input",u);u();});'
           . 'var p=f.querySelector("[data-pick-image]");if(p)p.addEventListener("change",function(){if(!p.value)return;f.ogImage.value=p.value;var a=p.options[p.selectedIndex].dataset.alt;if(a&&!f.ogImageAlt.value)f.ogImageAlt.value=a;});})();</script>';
    }
} elseif ($tab === 'seo' && isset($_GET['content'])) {
    $slug = preg_replace('/[^a-z0-9-]/', '', (string)$_GET['content']);
    $pages = seo_pages();
    if (!isset($pages[$slug])) { echo empty_state('Page not found.'); }
    else {
        $raw = (string)file_get_contents($pages[$slug]);
        $pc = pc_page($slug);
        $part = in_array($_GET['part'] ?? '', ['sections', 'links', 'layout'], true) ? $_GET['part'] : 'text';
        $url = seo_url($slug);
        $name = $slug === 'index' ? 'Home page' : ucwords(str_replace('-', ' ', $slug));
        echo '<a class="back" href="/admin/?tab=seo">' . icon('back') . 'All pages</a>';
        echo '<header class="head"><div><h1>' . h($name) . '</h1><p class="muted"><a href="' . h($url) . '" target="_blank" rel="noopener">' . h($url) . '</a></p></div><div class="head__badges">'
           . ($pc['texts'] ? '<span class="badge badge--blue">' . count($pc['texts']) . ' text edit' . (count($pc['texts']) === 1 ? '' : 's') . '</span>' : '')
           . ($pc['sections'] ? '<span class="badge badge--teal">' . count($pc['sections']) . ' added section' . (count($pc['sections']) === 1 ? '' : 's') . '</span>' : '')
           . '<a class="btn btn--ghost btn--sm" href="' . h($url) . '" target="_blank" rel="noopener">' . icon('ext') . 'View page</a></div></header>' . seo_page_tabs($slug, $part);

        if ($part === 'links') {
            $links = pc_links($raw);
            echo '<p class="muted pc-hint"><small>Change the words and the link of each button on this page. Leave the link as it is to keep it. Buttons that add to the cart or open forms stay as they are.</small></p>';
            echo '<form method="post" class="card card--flush alts lk-form">' . csrf_field() . '<input type="hidden" name="do" value="seo_pc_links_save"><input type="hidden" name="page" value="' . h($slug) . '">'
               . '<div class="card__head" style="padding:16px 20px 12px;margin:0"><h2>Buttons on this page</h2><small class="muted">In the order they appear</small></div>';
            if (!$links) echo '<div style="padding:20px">' . empty_state('This page has no buttons that can be edited here.') . '</div>';
            foreach ($links as $l) {
                $ed = $pc['links'][$l['key']] ?? null;
                $t = (string)($ed['text'] ?? $l['text']); $hr = (string)($ed['href'] ?? $l['href']);
                $nm = 'l[' . h($l['key']) . ']';
                echo '<div class="alt-row lk-row' . ($ed ? ' is-edited' : '') . '"><span class="lk-prev"><span class="lk-btn">' . h($t) . '</span></span><div class="alt-row__main">'
                   . '<div class="alt-row__top"><span class="badge badge--grey">Button ' . ($l['n'] + 1) . '</span>' . ($ed ? '<span class="badge badge--blue">Changed</span>' : '') . '</div>'
                   . '<div class="lk-fields"><label>Button text<input name="' . $nm . '[text]" value="' . h($t) . '" maxlength="80" data-orig="' . h($t) . '" data-lk-text></label>'
                   . '<label>Link<input name="' . $nm . '[href]" value="' . h($hr) . '" maxlength="500" data-orig="' . h($hr) . '" placeholder="/page, https://…, mailto: or tel:"></label></div>'
                   . ($ed ? '<small class="alt-row__pages">Original: “' . h($l['text']) . '” → <code>' . h($l['href']) . '</code> <button class="linkbtn" name="reset" value="' . h($l['key']) . '">Set back</button></small>' : '') . '</div></div>';
            }
            echo ($links ? '<div class="savebar bulk__save"><span class="muted" data-alt-dirty>No changes yet</span><button class="btn btn--primary">Save buttons</button></div>' : '') . '</form>';
            echo dirty_form_js('.lk-form', 'button');
        } elseif ($part === 'layout') {
            $base = pc_apply($raw, $slug, ['layout' => ['order' => [], 'hidden' => []]] + $pc);
            $blocks = pc_layout_blocks($base);
            $lay = $pc['layout'] + ['order' => [], 'hidden' => []];
            $rank = array_flip($lay['order']); $hid = array_flip($lay['hidden']);
            $prev = -1.0; $step = 0;
            foreach ($blocks as $i => $b) { if (isset($rank[$b['key']])) { $blocks[$i]['r'] = (float)$rank[$b['key']]; $prev = $blocks[$i]['r']; $step = 0; } else { $step++; $blocks[$i]['r'] = $prev + $step / 1000; } }
            usort($blocks, fn($x, $y) => $x['r'] <=> $y['r']);
            $changed = $lay['order'] || $lay['hidden'];
            echo '<p class="muted pc-hint"><small>Move sections up or down (or drag them by the handle) and hide the ones you don\'t want. Hidden sections are only hidden, never deleted: turn them on again any time. The main heading (H1) is usually in the first section, so keep that one visible.</small></p>';
            echo '<form method="post" class="card card--flush ly-form">' . csrf_field() . '<input type="hidden" name="do" value="seo_pc_layout_save"><input type="hidden" name="page" value="' . h($slug) . '">'
               . '<div class="card__head" style="padding:16px 20px 12px;margin:0"><h2>Sections on this page</h2>' . ($changed ? '<button class="linkbtn linkbtn--danger" name="reset" value="1" onclick="return confirm(\'Put every section back in its original place and show them all?\')">Set back to original</button>' : '<small class="muted">Top of the page first</small>') . '</div><ol class="ly-list">';
            foreach ($blocks as $i => $b) {
                $off = isset($hid[$b['key']]);
                echo '<li class="ly-row' . ($off ? ' is-off' : '') . '" draggable="true"><input type="hidden" name="order[]" value="' . h($b['key']) . '">'
                   . '<span class="ly-grip" aria-hidden="true">⋮⋮</span><span class="ly-n">' . ($i + 1) . '</span>'
                   . '<div class="ly-main"><b>' . h($b['label'] !== '' ? $b['label'] : 'Section without a heading') . '</b>' . (($tags = implode(' · ', array_filter([$b['hero'] ? 'Top banner' : '', $b['added'] ? 'Added by you' : '', $b['hidden'] ? 'Shown by the page only when it has something to show' : '']))) !== '' ? '<small class="muted">' . $tags . '</small>' : '') . '</div>'
                   . '<div class="ly-act"><button type="button" class="btn btn--ghost btn--sm" data-ly="up" aria-label="Move up">↑</button><button type="button" class="btn btn--ghost btn--sm" data-ly="down" aria-label="Move down">↓</button>'
                   . '<label class="check ly-show"><input type="checkbox" data-ly-show value="' . h($b['key']) . '"' . ($off ? '' : ' checked') . '> Show</label><input type="hidden" name="hidden[]" value="' . h($b['key']) . '"' . ($off ? '' : ' disabled') . '></div></li>';
            }
            echo '</ol><div class="savebar bulk__save"><span class="muted" data-ly-dirty>No changes yet</span><button class="btn btn--primary">Save layout</button></div></form>';
            echo '<script>(function(){var f=document.querySelector(".ly-form");if(!f)return;var list=f.querySelector(".ly-list"),lab=f.querySelector("[data-ly-dirty]"),dirty=false,drag=null;'
               . 'function mark(){dirty=true;lab.textContent="Not saved yet";[].forEach.call(list.children,function(li,i){li.querySelector(".ly-n").textContent=i+1;});}'
               . 'list.addEventListener("click",function(e){var b=e.target.closest("[data-ly]");if(!b)return;var li=b.closest("li");if(b.dataset.ly==="up"&&li.previousElementSibling)list.insertBefore(li,li.previousElementSibling);else if(b.dataset.ly==="down"&&li.nextElementSibling)list.insertBefore(li.nextElementSibling,li);else return;b.focus();mark();});'
               . 'list.addEventListener("change",function(e){var c=e.target.closest("[data-ly-show]");if(!c)return;var li=c.closest("li");li.classList.toggle("is-off",!c.checked);li.querySelector("input[name=\'hidden[]\']").disabled=c.checked;mark();});'
               . 'list.addEventListener("dragstart",function(e){drag=e.target.closest("li");if(drag){drag.classList.add("is-drag");e.dataTransfer.effectAllowed="move";}});'
               . 'list.addEventListener("dragend",function(){if(drag)drag.classList.remove("is-drag");drag=null;});'
               . 'list.addEventListener("dragover",function(e){if(!drag)return;e.preventDefault();var li=e.target.closest("li");if(!li||li===drag)return;var r=li.getBoundingClientRect();list.insertBefore(drag,(e.clientY-r.top)>r.height/2?li.nextElementSibling:li);mark();});'
               . 'f.addEventListener("submit",function(){dirty=false;});window.addEventListener("beforeunload",function(e){if(dirty){e.preventDefault();e.returnValue="";}});})();</script>';
        } elseif ($part === 'text') {
            $blocks = pc_blocks($raw);
            $keys = array_flip(array_column($blocks, 'key'));
            $stale = array_diff_key($pc['texts'], $keys);
            if ($stale) echo '<div class="notice">' . icon('warn') . '<p>' . count($stale) . ' earlier edit' . (count($stale) === 1 ? ' no longer matches' : 's no longer match') . ' the page (the page itself was updated), so ' . (count($stale) === 1 ? 'it is' : 'they are') . ' not shown. <button class="linkbtn" form="pc-reset" name="key" value="~stale">Remove ' . (count($stale) === 1 ? 'it' : 'them') . '</button></p></div>';
            echo '<form method="post" id="pc-reset" onsubmit="return confirm(\'Bring back the original text?\')">' . csrf_field() . '<input type="hidden" name="do" value="seo_pc_text_reset"><input type="hidden" name="page" value="' . h($slug) . '"></form>';
            echo '<div class="pc-tools card"><div class="pc-fmt" role="toolbar" aria-label="Text formatting"><button type="button" data-fmt="bold" title="Bold (Ctrl+B)"><b>B</b></button><button type="button" data-fmt="italic" title="Italic (Ctrl+I)"><i>I</i></button><button type="button" data-fmt="link" title="Add link">Link</button><button type="button" data-fmt="unlink" title="Remove link">Unlink</button><button type="button" data-fmt="removeFormat" title="Clear formatting">Clear</button></div>'
               . '<input type="search" placeholder="Find text on this page…" data-pc-find aria-label="Find text"><label class="check"><input type="checkbox" data-pc-edited> Only edited</label>'
               . ($pc['texts'] ? '<button class="linkbtn linkbtn--danger" form="pc-reset" name="key" value="*">Reset all text</button>' : '') . '</div>';
            echo '<p class="muted pc-hint"><small>Click any text to change it. Headings, paragraphs and list items can be edited; prices, buttons, forms and icons stay as they are. Shift+Enter adds a line break.</small></p>';
            echo '<form method="post" id="pc-form" class="pc-form">' . csrf_field() . '<input type="hidden" name="do" value="seo_pc_text_save"><input type="hidden" name="page" value="' . h($slug) . '">';
            $tagName = ['h1' => 'H1', 'h2' => 'H2', 'h3' => 'H3', 'h4' => 'H4', 'p' => 'Text', 'li' => 'List', 'figcaption' => 'Caption', 'blockquote' => 'Quote', 'dt' => 'Term', 'dd' => 'Detail'];
            $cur = null;
            foreach ($blocks as $b) {
                if ($cur !== $b['section']) {
                    if ($cur !== null) echo '</div></section>';
                    $cur = $b['section'];
                    echo '<section class="card pc-group"><h2 class="pc-group__t">' . h($cur !== '' ? mb_strimwidth($cur, 0, 90, '…') : 'Top of page') . '</h2><div class="pc-list">';
                }
                $ed = isset($pc['texts'][$b['key']]);
                $now = $ed ? $pc['texts'][$b['key']]['html'] : $b['inner'];
                echo '<div class="pc-row pc-row--' . $b['tag'] . ($ed ? ' is-edited' : '') . '"><span class="pc-tag">' . $tagName[$b['tag']] . '</span>'
                   . '<div class="pc-ed" contenteditable="true" spellcheck="true" data-key="' . h($b['key']) . '" data-orig="' . h($now) . '" role="textbox" aria-label="' . h($tagName[$b['tag']]) . '">' . $now . '</div>'
                   . ($ed ? '<button class="pc-reset" form="pc-reset" name="key" value="' . h($b['key']) . '" title="Original: ' . h(mb_strimwidth($b['text'], 0, 200, '…')) . '">Original</button>' : '') . '</div>';
            }
            if ($cur !== null) echo '</div></section>';
            if (!$blocks) echo empty_state('This page has no editable text blocks.');
            echo '<div class="savebar pc-save"><span class="muted" data-pc-count>No changes yet</span><button class="btn btn--primary">Save text</button></div></form>';
        } else {
            $anchors = pc_anchors($raw);
            $posLabel = fn(string $a) => $a === 'start' ? 'Top of the page' : ($a === 'end' ? 'End of the page' : 'After “' . ($anchors[$a] ?? 'a removed section') . '”');
            $edit = preg_replace('/[^a-z0-9]/', '', (string)($_GET['edit'] ?? ''));
            $cur = null;
            foreach ($pc['sections'] as $sec) if ($sec['id'] === $edit) $cur = $sec;
            if ($edit === 'new' || $cur) {
                $cur = $cur ?? ['id' => '', 'heading' => '', 'html' => '', 'after' => 'end', 'soft' => false, 'on' => true];
                $media = array_filter(qa_read('media'), fn($m) => ($m['kind'] ?? '') === 'image');
                echo '<form method="post" id="sec-form" class="card stack">' . csrf_field() . '<input type="hidden" name="do" value="seo_pc_section_save"><input type="hidden" name="page" value="' . h($slug) . '"><input type="hidden" name="id" value="' . h($cur['id']) . '">'
                   . '<div class="card__head"><h2>' . ($cur['id'] ? 'Edit section' : 'New section') . '</h2><a class="linkbtn" href="/admin/?tab=seo&content=' . h($slug) . '&part=sections">Cancel</a></div>'
                   . '<label>Heading <small>Shown as an H2. Using your keyword here helps.</small><input name="heading" value="' . h($cur['heading']) . '" maxlength="160" class="input--lg" placeholder="e.g. Frequently asked questions about Amazon FBA in the UK"></label>'
                   . '<div class="row2"><label>Where on the page<select name="after"><option value="start"' . ($cur['after'] === 'start' ? ' selected' : '') . '>Top of the page</option>';
                foreach ($anchors as $k => $lab) echo '<option value="' . h($k) . '"' . ($cur['after'] === $k ? ' selected' : '') . '>After “' . h($lab) . '”</option>';
                echo '<option value="end"' . ($cur['after'] === 'end' ? ' selected' : '') . '>End of the page</option></select></label>'
                   . '<div class="stack" style="gap:8px;justify-content:end"><label class="check"><input type="checkbox" name="soft" value="1"' . (!empty($cur['soft']) ? ' checked' : '') . '> Soft background (stands out from the section before)</label>'
                   . '<label class="check"><input type="checkbox" name="on" value="1"' . (!empty($cur['on']) ? ' checked' : '') . '> Show on the website</label></div></div>'
                   . '<div class="sec-ed"><div class="ed-bar" id="sec-bar"><button type="button" data-cmd="h3" title="Sub-heading">H3</button><button type="button" data-cmd="p" title="Normal text">¶</button><span></span><button type="button" data-cmd="bold"><b>B</b></button><button type="button" data-cmd="italic"><i>I</i></button><span></span>'
                   . '<button type="button" data-cmd="insertUnorderedList">• List</button><button type="button" data-cmd="insertOrderedList">1. List</button><button type="button" data-cmd="blockquote">“ ”</button><span></span><button type="button" data-cmd="link">Link</button><button type="button" data-cmd="unlink">Unlink</button>'
                   . ($media ? '<select data-cmd-img aria-label="Insert image"><option value="">Image…</option>' . implode('', array_map(fn($m) => '<option value="' . h($m['url']) . '" data-alt="' . h($m['alt'] ?? '') . '">' . h($m['name']) . '</option>', $media)) . '</select>' : '')
                   . '<button type="button" data-cmd="table">Table</button><span></span><button type="button" data-cmd="removeFormat">Clear</button><button type="button" data-cmd="source" title="Edit HTML">&lt;/&gt;</button></div>'
                   . '<div class="ed sec-ed__area" id="sec-ed" contenteditable="true">' . ($cur['html'] ?: '<p><br></p>') . '</div><textarea id="sec-src" class="ed-src" hidden></textarea><textarea name="html" hidden></textarea></div>'
                   . '<p class="muted"><small>Tips: answer real questions your clients ask, use your keyword naturally, and link to a related service page. Images come from the <a href="/admin/?tab=media">media library</a>.</small></p>'
                   . '<div class="btn-row"><button class="btn btn--primary">Save section</button></div></form>';
            } else {
                echo '<div class="sec-head"><p class="muted" style="margin:0">Add new content to this page: an FAQ, a guide, extra details for a keyword, an update. It appears in the page design and is read by Google.</p><a class="btn btn--primary" href="/admin/?tab=seo&content=' . h($slug) . '&part=sections&edit=new">+ Add a section</a></div>';
                if (!$pc['sections']) echo empty_state('No added sections yet.');
                else {
                    echo '<div class="sec-list">';
                    $cnt = count($pc['sections']);
                    foreach ($pc['sections'] as $i => $sec) {
                        $op = fn(string $o, string $label, string $cls = 'btn btn--ghost btn--sm', string $confirm = '') => '<form method="post" class="inline"' . ($confirm ? ' onsubmit="return confirm(\'' . $confirm . '\')"' : '') . '>' . csrf_field() . '<input type="hidden" name="do" value="seo_pc_section_do"><input type="hidden" name="page" value="' . h($slug) . '"><input type="hidden" name="id" value="' . h($sec['id']) . '"><input type="hidden" name="op" value="' . $o . '"><button class="' . $cls . '">' . $label . '</button></form>';
                        $words = str_word_count(strip_tags((string)$sec['html']));
                        echo '<article class="card sec-item' . (empty($sec['on']) ? ' is-off' : '') . '"><div class="sec-item__main"><div class="sec-item__top"><span class="badge badge--' . (!empty($sec['on']) ? 'green">Live' : 'grey">Hidden') . '</span><small class="muted">' . h($posLabel((string)$sec['after'])) . ' · ' . $words . ' words · ' . ago($sec['at'] ?? null) . '</small></div>'
                           . '<h3>' . h($sec['heading'] !== '' ? $sec['heading'] : '(no heading)') . '</h3><p class="muted">' . h(mb_strimwidth(trim(preg_replace('/\s+/', ' ', strip_tags(str_replace('<', ' <', (string)$sec['html'])))), 0, 180, '…')) . '</p></div>'
                           . '<div class="sec-item__actions"><a class="btn btn--primary btn--sm" href="/admin/?tab=seo&content=' . h($slug) . '&part=sections&edit=' . h($sec['id']) . '">Edit</a>'
                           . (!empty($sec['on']) ? '<a class="btn btn--ghost btn--sm" href="' . h($url) . '#qa-add-' . h($sec['id']) . '" target="_blank" rel="noopener">View</a>' : '')
                           . $op('toggle', !empty($sec['on']) ? 'Hide' : 'Show')
                           . ($i > 0 ? $op('up', '↑', 'btn btn--ghost btn--sm') : '') . ($i < $cnt - 1 ? $op('down', '↓', 'btn btn--ghost btn--sm') : '')
                           . $op('delete', 'Delete', 'linkbtn linkbtn--danger', 'Delete this section?') . '</div></article>';
                    }
                    echo '</div>';
                }
            }
        }
        echo '<script src="/admin/page-editor.js?v=1" defer></script>';
    }
} elseif ($tab === 'seo') {
    $posts = array_filter(blog_posts(), 'blog_is_live');
    $view = preg_replace('/[^a-z0-9]/', '', (string)($_GET['view'] ?? 'pages')) ?: 'pages';
    $views = ['pages' => 'Pages', 'bulk' => 'Edit all pages', 'images' => 'Images', 'keywords' => 'Keywords', 'analytics' => 'Analytics', 'audit' => 'Audit', 'redirects' => 'Redirects', '404' => '404 errors', 'robots' => 'Robots & sitemap', 'general' => 'General'];
    try { seo_snapshot(); } catch (Throwable $x) { /* the history is optional */ }
    if (!isset($views[$view])) $view = 'pages';
    $g = seo_global();
    $log404 = qa_read('seo-404');
    $views['404'] .= $log404 ? ' (' . count($log404) . ')' : '';
    echo '<header class="head"><div><h1>SEO</h1><p class="muted">Page SEO, site-wide tags, redirects, 404 errors, robots.txt, an audit and real Google numbers.</p></div></header>';
    echo '<div class="toolbar"><div class="chips">';
    foreach ($views as $k => $label) echo '<a class="chip' . ($k === $view ? ' is-on' : '') . '" href="/admin/?tab=seo' . ($k === 'pages' ? '' : '&view=' . $k) . '">' . h($label) . '</a>';
    echo '</div></div>';

    if ($view === 'pages') {
        $ov = seo_overrides();
        echo '<section class="card card--flush"><div class="card__head" style="padding:16px 20px 12px;margin:0"><h2>Page SEO</h2><small class="muted">Click a page to edit its title, description, keywords, canonical, share image, schema and visibility</small></div><div class="table"><table><thead><tr><th>Page</th><th>Meta title</th><th>Score</th><th>Words</th><th>Status</th><th>Edit</th></tr></thead><tbody>';
        $pcAll = pc_all();
        foreach (seo_pages() as $slug => $file) {
            $html = seo_page_html($slug, $file);
            $pc = ($pcAll[$slug] ?? []) + ['texts' => [], 'sections' => []];
            $pcN = count($pc['texts']) + count($pc['sections']);
            $o = $ov[$slug] ?? [];
            $e = seo_effective(seo_defaults($html), $o);
            $sc = seo_score(seo_checks($html, $e));
            $st = $e['noindex'] ? '<span class="badge badge--grey">Hidden</span>' : ($o ? '<span class="badge badge--blue">Edited</span>' : '<span class="badge badge--grey">Original</span>');
            echo '<tr onclick="location=\'/admin/?tab=seo&page=' . h($slug) . '\'"><td><a href="/admin/?tab=seo&page=' . h($slug) . '">' . h($slug === 'index' ? 'Home page' : '/' . $slug) . '</a></td><td><small style="color:var(--ink)">' . h(mb_strimwidth($e['title'], 0, 70, '…')) . '</small></td><td>' . score_badge($sc) . '</td><td>' . words_badge(seo_word_count($html)) . '</td><td>' . $st . ($pcN ? ' <span class="badge badge--teal">' . $pcN . ' content edit' . ($pcN === 1 ? '' : 's') . '</span>' : '') . '</td>'
               . '<td class="row-actions" onclick="event.stopPropagation()"><a class="btn btn--ghost btn--sm" href="/admin/?tab=seo&page=' . h($slug) . '">SEO</a><a class="btn btn--ghost btn--sm" href="/admin/?tab=seo&content=' . h($slug) . '">Content</a></td></tr>';
        }
        echo '</tbody></table></div></section>';
        echo '<p class="muted"><small>Page addresses (slugs) come from the page files and cannot be renamed here. If a page moves, add a 301 in <a href="/admin/?tab=seo&view=redirects">Redirects</a> so Google and old links follow it.</small></p>';
        echo '<section class="card"><div class="card__head"><h2>Blog SEO health</h2><a href="/admin/?tab=blog&new=1">+ New post</a></div>';
        $all = blog_posts();
        if (!$all) echo empty_state('No blog posts yet.');
        else {
            echo '<div class="table"><table><thead><tr><th>Post</th><th>Score</th><th>To improve</th></tr></thead><tbody>';
            foreach ($all as $p) {
                $chk = blog_seo_checks($p);
                $todo = array_slice(array_values(array_filter($chk['checks'], fn($c) => !$c['ok'])), 0, 3);
                echo '<tr onclick="location=\'/admin/?tab=blog&id=' . h($p['id']) . '\'"><td><a href="/admin/?tab=blog&id=' . h($p['id']) . '">' . h($p['title']) . '</a><small>' . post_badge($p) . '</small></td><td>' . score_badge($chk['score']) . '</td><td><small>' . ($todo ? implode('<br>', array_map(fn($c) => '• ' . h($c['text']), $todo)) : 'Looks great ✓') . '</small></td></tr>';
            }
            echo '</tbody></table></div>';
        }
        echo '</section>';
        echo '<section class="card"><h2>Writing tips that help ranking</h2><ul class="bul" style="margin-top:10px"><li>One clear topic per post, answering a real question your clients ask.</li><li>Use the focus keyword naturally in the title, first paragraph, one subheading and the URL — never repeat it unnaturally.</li><li>Add your own experience: real examples, numbers, screenshots. Google rewards first-hand expertise.</li><li>Link to a related service page and to official sources (Amazon, GOV.UK, IRS).</li><li>Update older posts when rules or fees change — the “Updated” date shows on the post.</li></ul></section>';
    }

    if ($view === 'images') {
        $pagesAll = seo_pages(); $altsAll = seo_alts();
        $pg = (string)($_GET['pg'] ?? '');
        $tile = fn(string $label, int $v, string $cls) => '<div class="audit-tile ' . $cls . '"><b>' . number_format($v) . '</b><span>' . h($label) . '</span></div>';
        $count = function (array $imgs, array $alts): array {
            $n = ['descriptive' => 0, 'decorative' => 0, 'missing' => 0];
            foreach ($imgs as $k => $r) $n[seo_alt_state(isset($alts[$k]) && array_key_exists('alt', $alts[$k]) ? (string)$alts[$k]['alt'] : $r['alt'])]++;
            return $n;
        };
        if ($pg === '' || !isset($pagesAll[$pg])) {
            // All pages: how many images each has and how many still need alt text.
            $rows = []; $tot = ['img' => 0, 'descriptive' => 0, 'decorative' => 0, 'missing' => 0, 'edited' => 0];
            foreach ($pagesAll as $slug => $file) {
                $imgs = seo_page_images($slug, $file); if (!$imgs) continue;
                $alts = (array)($altsAll[$slug] ?? []); $n = $count($imgs, $alts);
                $rows[$slug] = $n + ['img' => count($imgs), 'edited' => count(array_intersect_key($alts, $imgs))];
                foreach ($tot as $k => $_) $tot[$k] += $rows[$slug][$k];
            }
            echo '<div class="audit-tiles">' . $tile('Images on ' . count($rows) . ' pages', $tot['img'], 'audit-tile--ok') . $tile('With alt text', $tot['descriptive'], 'audit-tile--ok')
               . $tile('Empty alt (decorative)', $tot['decorative'], $tot['decorative'] ? 'alt-tile--info' : 'audit-tile--ok') . $tile('Missing alt', $tot['missing'], $tot['missing'] ? 'audit-tile--bad' : 'audit-tile--ok')
               . $tile('Changed by you', $tot['edited'], 'alt-tile--info') . '</div>';
            uasort($rows, fn($x, $y) => [$y['missing'], $y['decorative'], $y['img']] <=> [$x['missing'], $x['decorative'], $x['img']]);
            echo '<section class="card card--flush"><div class="card__head" style="padding:16px 20px 12px;margin:0"><h2>Images &amp; alt text</h2><small class="muted">Change pictures and alt text. Alt text tells Google and screen readers what an image shows. Each page keeps its own text. Click a page to see and edit its images.</small></div>'
               . '<div class="table"><table><thead><tr><th>Page</th><th>Images</th><th>Alt text</th><th>Changed</th><th>Edit</th></tr></thead><tbody>';
            foreach ($rows as $slug => $r) {
                $u = '/admin/?tab=seo&view=images&pg=' . h($slug);
                $st = ($r['missing'] ? '<span class="badge badge--red">' . $r['missing'] . ' missing</span> ' : '') . ($r['decorative'] ? '<span class="badge badge--amber">' . $r['decorative'] . ' empty</span> ' : '') . ($r['descriptive'] === $r['img'] ? '<span class="badge badge--green">All ' . $r['img'] . ' have alt</span>' : ($r['descriptive'] ? '<span class="badge badge--green">' . $r['descriptive'] . ' with alt</span>' : ''));
                echo '<tr onclick="location=\'' . $u . '\'"><td><a href="' . $u . '">' . h($slug === 'index' ? 'Home page' : '/' . $slug) . '</a></td><td>' . $r['img'] . '</td><td>' . $st . '</td><td>' . ($r['edited'] ? '<span class="badge badge--blue">' . $r['edited'] . '</span>' : '<span class="muted">—</span>') . '</td>'
                   . '<td class="row-actions" onclick="event.stopPropagation()"><a class="btn btn--ghost btn--sm" href="' . $u . '">Edit images</a></td></tr>';
            }
            echo '</tbody></table></div></section>';
        } else {
            $slug = $pg; $imgs = seo_page_images($slug, $pagesAll[$slug]); $alts = (array)($altsAll[$slug] ?? []); $n = $count($imgs, $alts);
            echo '<a class="back" href="/admin/?tab=seo&view=images">' . icon('back') . 'All pages</a>';
            echo '<header class="head"><div><h1>' . h($slug === 'index' ? 'Home page' : ucwords(str_replace('-', ' ', $slug))) . '</h1><p class="muted"><a href="' . h(seo_url($slug)) . '" target="_blank" rel="noopener">' . h(seo_url($slug)) . '</a></p></div></header>' . seo_page_tabs($slug, 'images');
            echo '<div class="audit-tiles">' . $tile('Images on this page', count($imgs), 'audit-tile--ok') . $tile('With alt text', $n['descriptive'], 'audit-tile--ok')
               . $tile('Empty alt (decorative)', $n['decorative'], $n['decorative'] ? 'alt-tile--info' : 'audit-tile--ok') . $tile('Missing alt', $n['missing'], $n['missing'] ? 'audit-tile--bad' : 'audit-tile--ok') . '</div>';
            echo '<form method="post" class="card card--flush alts">' . csrf_field() . '<input type="hidden" name="do" value="seo_alt_save"><input type="hidden" name="pg" value="' . h($slug) . '">'
               . '<div class="card__head" style="padding:16px 20px 12px;margin:0"><h2>Images on this page</h2><small class="muted">Change a picture or its alt text. In the order they appear; changes apply to this page only.</small></div><div class="alts__list">';
            if (!$imgs) echo '<div style="padding:20px">' . empty_state('This page has no images in its main part.') . '</div>';
            $media = array_values(array_filter(qa_read('media'), fn($m) => ($m['kind'] ?? '') === 'image'));
            $opts = implode('', array_map(fn($m) => '<option value="' . h($m['url']) . '">' . h(($m['name'] ?? '') !== '' ? $m['name'] : basename((string)$m['url'])) . '</option>', $media));
            foreach ($imgs as $k => $r) {
                $x = $alts[$k] ?? [];
                $ed = (bool)$x;
                $cur = array_key_exists('alt', $x) ? (string)$x['alt'] : (string)($r['alt'] ?? '');
                $st = seo_alt_state(array_key_exists('alt', $x) ? $cur : $r['alt']);
                $orig = preg_match('#^https?://#', $r['src']) ? $r['src'] : $k;
                $src = (string)($x['src'] ?? '');
                $thumb = $src !== '' ? $src : $orig;
                $badge = $st === 'descriptive' ? '<span class="badge badge--green">Has alt</span>' : ($st === 'decorative' ? '<span class="badge badge--amber">Empty alt</span>' : '<span class="badge badge--red">Missing alt</span>');
                echo '<div class="alt-row">'
                   . '<a class="alt-row__img" href="' . h($thumb) . '" target="_blank" rel="noopener" title="Open image"><img src="' . h($thumb) . '" alt="" loading="lazy" decoding="async" data-thumb data-orig-src="' . h($orig) . '"></a>'
                   . '<div class="alt-row__main"><div class="alt-row__top"><code title="' . h($k) . '">' . h(basename($k)) . '</code>' . $badge . ($src !== '' ? '<span class="badge badge--blue">New picture</span>' : '') . (array_key_exists('alt', $x) ? '<span class="badge badge--blue">Alt changed</span>' : '') . ($r['count'] > 1 ? '<span class="badge badge--grey">Shown ' . $r['count'] . '× on this page</span>' : '') . '</div>'
                   . '<input type="hidden" name="k[]" value="' . h($k) . '">'
                   . '<label class="alt-row__field"><input name="a[]" aria-label="Alt text for ' . h(basename($k)) . '" value="' . h($cur) . '" maxlength="200" placeholder="Empty: screen readers skip this image" data-orig="' . h($cur) . '"><small data-cnt>' . mb_strlen($cur) . ' / 125</small></label>'
                   . '<details class="img-swap"' . ($src !== '' ? ' open' : '') . '><summary>Change picture</summary><div class="img-swap__body">'
                   . ($media ? '<select data-img-pick aria-label="Pick from Media library"><option value="">Pick from Media library…</option>' . $opts . '</select>' : '<small class="muted">Upload pictures in <a href="/admin/?tab=media">Media library</a> to pick them here.</small>')
                   . '<input name="s[]" value="' . h($src) . '" maxlength="500" placeholder="or paste a picture address: /assets/img/… or https://…" data-orig="' . h($src) . '" data-img-src aria-label="New picture address">'
                   . '<small class="muted">Leave empty to keep the original picture. Use the same shape (wide or square) so the design stays neat.</small></div></details>'
                   . ($ed ? '<small class="alt-row__pages">' . (array_key_exists('alt', $x) ? 'Original alt: “' . h((string)($r['alt'] ?? '')) . '” · ' : '') . ($src !== '' ? 'Original picture: <a href="' . h($orig) . '" target="_blank" rel="noopener">' . h(basename($k)) . '</a> · ' : '') . '<button class="linkbtn" name="reset" value="' . h($k) . '">Set back to original</button></small>' : '') . '</div></div>';
            }
            echo '</div>' . ($imgs ? '<div class="savebar bulk__save"><span class="muted" data-alt-dirty>No changes yet</span><button class="btn btn--primary">Save images</button></div>' : '') . '</form>';
            echo '<section class="card"><h2>Good alt text</h2><ul class="bul" style="margin-top:10px"><li>Say what the image shows, in a short sentence: “Amazon warehouse shelves with packed boxes”.</li><li>Under 125 characters. No “image of…” or “photo of…”: screen readers already say it is an image.</li><li>Use a keyword only where it really describes the image; don\'t stuff keywords.</li><li>Leave it <b>empty</b> for decoration, or when the same name is written right next to the image (a flag or logo beside “eBay UK”), so screen readers don\'t read it twice.</li></ul></section>';
            echo dirty_form_js('.alts', 'image');
            echo '<script>(function(){document.querySelectorAll(".alt-row").forEach(function(r){var p=r.querySelector("[data-img-pick]"),i=r.querySelector("[data-img-src]"),t=r.querySelector("[data-thumb]");if(!i)return;function show(){t.src=i.value||t.dataset.origSrc;}if(p)p.addEventListener("change",function(){if(p.value){i.value=p.value;show();i.dispatchEvent(new Event("input",{bubbles:true}));}});i.addEventListener("change",show);});})();</script>';
        }
    }

    if ($view === 'bulk') {
        $ov = seo_overrides();
        echo '<form method="post" class="card card--flush bulk">' . csrf_field() . '<input type="hidden" name="do" value="seo_bulk_save">'
           . '<div class="card__head" style="padding:16px 20px 12px;margin:0"><h2>Edit all pages</h2><small class="muted">Change titles, descriptions and focus keywords of every page here, then save once</small></div>'
           . '<div class="bulk__filter"><input type="search" placeholder="Filter pages…" data-bulk-filter aria-label="Filter pages"><label class="check"><input type="checkbox" data-bulk-issues> Only pages with a length issue</label></div><div class="bulk__list">';
        foreach (seo_pages() as $slug => $file) {
            $html = (string)@file_get_contents($file);
            $def = seo_defaults($html); $o = $ov[$slug] ?? []; $e = seo_effective($def, $o);
            $tl = mb_strlen($e['title']); $dl = mb_strlen($e['description']);
            $bad = $tl < 30 || $tl > 62 || $dl < 110 || $dl > 165;
            $nm = 'p[' . h($slug) . ']';
            echo '<div class="bulk__row' . ($bad ? ' has-issue' : '') . '" data-slug="' . h($slug) . '">'
               . '<div class="bulk__page"><a href="/admin/?tab=seo&page=' . h($slug) . '"><b>' . h($slug === 'index' ? 'Home page' : '/' . $slug) . '</b></a>' . ($o ? ' <span class="badge badge--blue">Edited</span>' : '')
               . '<a class="bulk__ext" href="' . h(seo_url($slug)) . '" target="_blank" rel="noopener" title="View page">' . icon('ext') . '</a></div>'
               . '<label>Meta title <small data-cnt>' . $tl . ' / 60</small><input name="' . $nm . '[title]" value="' . h($e['title']) . '" maxlength="120" data-max="60" data-min="30"></label>'
               . '<label>Meta description <small data-cnt>' . $dl . ' / 160</small><textarea name="' . $nm . '[description]" rows="3" maxlength="320" data-max="160" data-min="110">' . h($e['description']) . '</textarea></label>'
               . '<div class="bulk__side"><label>Focus keyword<input name="' . $nm . '[keyword]" value="' . h($e['keyword']) . '" maxlength="80" placeholder="—"></label>'
               . '<label class="check"><input type="checkbox" name="' . $nm . '[noindex]" value="1"' . ($e['noindex'] ? ' checked' : '') . '> Hide from Google</label></div></div>';
        }
        echo '</div><div class="savebar bulk__save"><span class="muted" data-bulk-dirty>No changes yet</span><button class="btn btn--primary">Save all pages</button></div></form>';
        echo '<script>(function(){var f=document.querySelector(".bulk");if(!f)return;var dirty=0,lab=f.querySelector("[data-bulk-dirty]");'
           . 'f.querySelectorAll("[data-max]").forEach(function(el){var c=el.parentNode.querySelector("[data-cnt]");function u(){var n=el.value.length;c.textContent=n+" / "+el.dataset.max;c.className=(n>el.dataset.max*1.04||n<el.dataset.min)?"bad":"ok";}el.addEventListener("input",u);u();});'
           . 'f.addEventListener("input",function(e){if(e.target.matches("[data-bulk-filter]"))return;var r=e.target.closest(".bulk__row");if(r&&!r.classList.contains("is-dirty")){r.classList.add("is-dirty");dirty++;lab.textContent=dirty+" page"+(dirty>1?"s":"")+" changed";}});'
           . 'var q=f.querySelector("[data-bulk-filter]"),iss=f.querySelector("[data-bulk-issues]");function flt(){var v=q.value.toLowerCase();f.querySelectorAll(".bulk__row").forEach(function(r){r.hidden=(v&&r.dataset.slug.indexOf(v)<0&&r.textContent.toLowerCase().indexOf(v)<0)||(iss.checked&&!r.classList.contains("has-issue"));});}q.addEventListener("input",flt);iss.addEventListener("change",flt);'
           . 'f.addEventListener("submit",function(){f.querySelectorAll(".bulk__row:not(.is-dirty) input,.bulk__row:not(.is-dirty) textarea").forEach(function(el){el.disabled=true;});});'
           . 'window.addEventListener("beforeunload",function(e){if(dirty&&!f.dataset.sent){e.preventDefault();e.returnValue="";}});f.addEventListener("submit",function(){f.dataset.sent=1;});})();</script>';
    }

    if ($view === 'keywords') {
        $ov = seo_overrides();
        $kwBtn = function (string $slug, string $kw, string $as, string $label, string $cls = 'btn btn--ghost btn--sm') {
            return '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="do" value="seo_kw_assign"><input type="hidden" name="page" value="' . h($slug) . '"><input type="hidden" name="kw" value="' . h($kw) . '"><input type="hidden" name="as" value="' . $as . '"><button class="' . $cls . '">' . h($label) . '</button></form>';
        };
        // Keyword map
        $focusCount = [];
        foreach ($ov as $sl => $o) if (trim((string)($o['keyword'] ?? '')) !== '') $focusCount[mb_strtolower(trim($o['keyword']))][] = $sl;
        $pagesAll = seo_pages();
        $without = array_filter(array_keys($pagesAll), fn($sl) => trim((string)($ov[$sl]['keyword'] ?? '')) === '' && empty($ov[$sl]['noindex']));
        $dups = array_filter($focusCount, fn($l) => count($l) > 1);
        echo '<div class="audit-tiles">'
           . '<div class="audit-tile"><b>' . (count($pagesAll) - count($without)) . ' / ' . count($pagesAll) . '</b><span>Pages with a focus keyword</span></div>'
           . '<div class="audit-tile' . ($dups ? ' audit-tile--bad' : ' audit-tile--ok') . '"><b>' . count($dups) . '</b><span>Keywords used on 2+ pages (pages compete)</span></div>';
        $an = [];
        try { require_once __DIR__ . '/../api/_google.php'; $an = g_analytics(false); } catch (Throwable $x) {}
        $rec = !empty($an['gsc']['queryPage']) ? seo_gsc_recommendations($an['gsc']['queryPage'], $ov) : null;
        if ($rec) echo '<div class="audit-tile"><b>' . count($rec['quick']) . '</b><span>Quick-win searches (position 4–20)</span></div><div class="audit-tile"><b>' . count($rec['new']) . '</b><span>Searches not on your pages yet</span></div>';
        echo '</div>';
        if ($dups) {
            echo '<div class="notice">' . icon('warn') . '<p><b>Pages competing for the same keyword:</b> ';
            echo implode(' · ', array_map(fn($k, $l) => '“' . h($k) . '” on ' . h(implode(', ', array_map(fn($x) => $x === 'index' ? 'home' : '/' . $x, $l))), array_keys($dups), $dups));
            echo '. Give each page its own main keyword.</p></div>';
        }
        // Recommendations from Google (real searches)
        echo '<section class="card"><div class="card__head"><h2>Recommended keywords from Google</h2><span class="badge badge--' . ($rec ? 'green' : 'grey') . '">' . ($rec ? 'Real Search Console data · ' . h($an['gsc']['from'] . ' to ' . $an['gsc']['to']) : 'Not connected') . '</span></div>';
        if (!$rec) {
            echo '<p class="muted">Connect Search Console in <a href="/admin/?tab=seo&view=analytics">Analytics</a> to see the real searches people use to find each page: quick wins, searches with a low click rate and searches your pages do not mention yet. Google does not share search volumes through this connection; impressions show real demand instead.</p>';
        } else {
            $tbl = function (string $title, string $hint, array $rows, string $tip) use ($kwBtn) {
                echo '<h3 class="kw-h">' . h($title) . ' <small class="muted">' . h($hint) . '</small></h3>';
                if (!$rows) { echo '<p class="muted">None right now ✓</p>'; return; }
                echo '<div class="table"><table><thead><tr><th>Search</th><th>Page</th><th>Impr.</th><th>Clicks</th><th>Position</th><th>What to do</th><th></th></tr></thead><tbody>';
                foreach ($rows as $r) {
                    echo '<tr><td><b>' . h($r['query']) . '</b>' . ($r['targeted'] ? ' <span class="badge badge--blue">your keyword</span>' : '') . '</td><td><a href="/admin/?tab=seo&page=' . h($r['slug']) . '">' . h($r['slug'] === 'index' ? 'Home' : '/' . $r['slug']) . '</a></td>'
                       . '<td>' . number_format($r['impressions']) . '</td><td>' . number_format($r['clicks']) . '</td><td>' . round($r['position'], 1) . '</td><td><small>' . h($tip) . (!empty($r['missing']) ? ' Missing: <b>' . h(implode(', ', $r['missing'])) . '</b>' : '') . '</small></td>'
                       . '<td class="kw-actions">' . ($r['targeted'] ? '' : $kwBtn($r['slug'], $r['query'], 'focus', 'Make focus') . $kwBtn($r['slug'], $r['query'], 'secondary', '+ Secondary')) . '</td></tr>';
                }
                echo '</tbody></table></div>';
            };
            $tbl('Quick wins', 'Already on page 1–2: a little work can move these up', $rec['quick'], 'Use the phrase in a heading and the text; link to this page from related pages.');
            $tbl('Low click rate', 'Seen often on page 1 but rarely clicked', $rec['ctr'], 'Rewrite the meta title and description so they answer this search.');
            $tbl('Not on your page yet', 'Google shows the page for these, but the words are missing', $rec['new'], 'Add a short section or FAQ that covers this search.');
        }
        echo '</section>';
        // Map + ideas from the page's own words
        echo '<section class="card card--flush"><div class="card__head" style="padding:16px 20px 12px;margin:0"><h2>Keyword map &amp; ideas</h2><small class="muted">Ideas come from each page\'s own title and headings (no search volume). Pick one main keyword per page.</small></div>'
           . '<div class="table"><table class="kw-map"><thead><tr><th>Page</th><th>Focus keyword</th><th>Secondary</th><th>Ideas from the page</th></tr></thead><tbody>';
        foreach ($pagesAll as $slug => $file) {
            $o = $ov[$slug] ?? [];
            if (!empty($o['noindex'])) continue;
            $html = seo_page_html($slug, $file);
            $e = seo_effective(seo_defaults($html), $o);
            $mine = array_map('mb_strtolower', seo_kw_list($e));
            $ideas = array_filter(seo_keyword_ideas($html, $e, 4), fn($i) => !in_array($i['kw'], $mine, true));
            $fk = trim($e['keyword']);
            echo '<tr><td><a href="/admin/?tab=seo&page=' . h($slug) . '">' . h($slug === 'index' ? 'Home page' : '/' . $slug) . '</a></td>'
               . '<td>' . ($fk !== '' ? '<b>' . h($fk) . '</b>' . (isset($dups[mb_strtolower($fk)]) ? ' <span class="badge badge--amber">also on another page</span>' : '') : '<span class="badge badge--grey">None</span>') . '</td>'
               . '<td><small>' . h($e['keywords2'] ?: '—') . '</small></td><td class="kw-ideas">';
            foreach (array_slice($ideas, 0, 3) as $i) echo '<span class="kw-chip">' . h($i['kw']) . $kwBtn($slug, $i['kw'], $fk === '' ? 'focus' : 'secondary', $fk === '' ? 'Use' : '+', 'kw-chip__btn') . '</span>';
            if (!$ideas) echo '<small class="muted">—</small>';
            echo '</td></tr>';
        }
        echo '</tbody></table></div></section>';
        echo '<p class="muted"><small>Keyword tips: one main keyword per page; use it in the meta title, description, H1 and early in the text, naturally. Secondary keywords are close variations that fit the same page.</small></p>';
    }

    if ($view === 'general') {
        echo '<div class="grid2">';
        echo '<form method="post" class="card stack">' . csrf_field() . '<input type="hidden" name="do" value="seo_general_save"><h2>Analytics &amp; verification</h2>'
           . '<label>Google Analytics 4 measurement ID <small>Starts with G-. Loads only after a visitor accepts cookies.</small><input name="ga4" value="' . h($g['ga4']) . '" maxlength="24" placeholder="G-XXXXXXXXXX" spellcheck="false" autocomplete="off"></label>'
           . '<label>Google Tag Manager ID <small>Optional. Starts with GTM-. Also waits for cookie consent.</small><input name="gtm" value="' . h($g['gtm']) . '" maxlength="16" placeholder="GTM-XXXXXXX" spellcheck="false" autocomplete="off"></label>'
           . '<label>Google Search Console verification <small>Paste the code or the whole &lt;meta name="google-site-verification" …&gt; tag (HTML tag method).</small><input name="googleVerify" value="' . h($g['googleVerify']) . '" maxlength="300" spellcheck="false" autocomplete="off"></label>'
           . '<label>Bing Webmaster verification <small>Paste the code or the whole &lt;meta name="msvalidate.01" …&gt; tag.</small><input name="bingVerify" value="' . h($g['bingVerify']) . '" maxlength="300" spellcheck="false" autocomplete="off"></label>'
           . '<button class="btn btn--primary">Save</button>'
           . '<p class="muted"><small>These go into the &lt;head&gt; of every page and blog post. Leave a box empty to turn it off.</small></p></form>';
        echo '<section class="card stack"><h2>Connect Google Search Console</h2><ol class="steps"><li>Open <a href="https://search.google.com/search-console" target="_blank" rel="noopener">Google Search Console</a> → Add property → <b>URL prefix</b> → <code>' . h(QA_SITE) . '</code> (or a <b>Domain</b> property via DNS).</li>'
           . '<li>Choose <b>HTML tag</b> and paste it on the left, or <b>HTML file</b> and add the file below. Then press <b>Verify</b> in Google.</li>'
           . '<li>In Search Console → <b>Sitemaps</b>, submit <code>sitemap.xml</code> and <code>sitemap-blog.xml</code>.</li></ol>'
           . '<p class="muted">Bing: <a href="https://www.bing.com/webmasters" target="_blank" rel="noopener">Bing Webmaster Tools</a> can import everything from Google Search Console in one click.</p></section>';
        echo '</div>';
        $files = (array)($settings['verifyFiles'] ?? []);
        echo '<section class="card stack narrow"><h2>Verification files</h2>';
        if ($files) {
            echo '<ul class="list">';
            foreach ($files as $name => $body) echo '<li style="display:flex;align-items:center;gap:10px;padding:8px 0"><span class="grow"><a href="/' . h($name) . '" target="_blank" rel="noopener">/' . h($name) . '</a></span><form method="post">' . csrf_field() . '<input type="hidden" name="do" value="seo_verify_delete"><input type="hidden" name="file" value="' . h($name) . '"><button class="linkbtn linkbtn--danger">Remove</button></form></li>';
            echo '</ul>';
        }
        echo '<form method="post" class="stack">' . csrf_field() . '<input type="hidden" name="do" value="seo_verify_add"><label>File name<input name="file" placeholder="google1a2b3c4d5e6f.html" required></label><label>File contents<textarea name="body" rows="3" placeholder="google-site-verification: google1a2b3c4d5e6f.html" required></textarea></label><button class="btn btn--primary">Add verification file</button></form></section>';
    }

    if ($view === 'redirects') {
        $reds = seo_redirects();
        $pre = preg_replace('/[^\x21-\x7e]/', '', (string)($_GET['from'] ?? ''));
        echo '<form method="post" class="card stack">' . csrf_field() . '<input type="hidden" name="do" value="seo_redirect_add"><h2>Add a redirect</h2>'
           . '<div class="redir-row"><label>Old address <small>Starts with /</small><input name="from" value="' . h($pre) . '" maxlength="300" placeholder="/old-page" required spellcheck="false"></label>'
           . '<label>New address <small>/new-page or https://…</small><input name="to" maxlength="500" placeholder="/new-page" required spellcheck="false"></label>'
           . '<label>Type<select name="type"><option value="301">301 · moved for good</option><option value="302">302 · temporary</option></select></label></div>'
           . '<div class="btn-row"><button class="btn btn--primary">Save redirect</button></div>'
           . '<p class="muted"><small>Use 301 when a page has moved or been removed for good, so Google passes its ranking to the new page. Admin and API addresses cannot be redirected.</small></p></form>';
        echo '<section class="card card--flush"><div class="card__head" style="padding:16px 20px 12px;margin:0"><h2>Redirects</h2><small class="muted">' . count($reds) . ' saved</small></div>';
        if (!$reds) echo '<div style="padding:0 20px 20px">' . empty_state('No redirects yet.') . '</div>';
        else {
            echo '<div class="table"><table><thead><tr><th>Old address</th><th>New address</th><th>Type</th><th>Used</th><th></th></tr></thead><tbody>';
            foreach (array_reverse($reds) as $r) {
                echo '<tr><td><a href="' . h($r['from']) . '" target="_blank" rel="noopener"><code>' . h($r['from']) . '</code></a></td><td><code>' . h($r['to']) . '</code></td><td><span class="badge badge--' . ((int)$r['type'] === 301 ? 'blue' : 'amber') . '">' . (int)$r['type'] . '</span></td>'
                   . '<td><small>' . (int)($r['hits'] ?? 0) . '×' . (!empty($r['last']) ? ' · ' . ago($r['last']) : '') . '</small></td>'
                   . '<td><form method="post" onsubmit="return confirm(\'Remove this redirect?\')">' . csrf_field() . '<input type="hidden" name="do" value="seo_redirect_delete"><input type="hidden" name="from" value="' . h($r['from']) . '"><button class="linkbtn linkbtn--danger">Remove</button></form></td></tr>';
            }
            echo '</tbody></table></div>';
        }
        echo '</section>';
    }

    if ($view === '404') {
        uasort($log404, fn($a, $b) => strcmp((string)($b['last'] ?? ''), (string)($a['last'] ?? '')));
        echo '<section class="card card--flush"><div class="card__head" style="padding:16px 20px 12px;margin:0"><h2>Addresses that were not found</h2>'
           . ($log404 ? '<form method="post" onsubmit="return confirm(\'Clear the whole 404 log?\')">' . csrf_field() . '<input type="hidden" name="do" value="seo_404_delete"><input type="hidden" name="path" value="*"><button class="linkbtn linkbtn--danger">Clear all</button></form>' : '') . '</div>';
        if (!$log404) echo '<div style="padding:0 20px 20px">' . empty_state('No 404 errors logged yet. Broken addresses that visitors or Google open will appear here.') . '</div>';
        else {
            echo '<div class="table"><table><thead><tr><th>Address</th><th>Times</th><th>Last seen</th><th>Came from</th><th></th></tr></thead><tbody>';
            foreach ($log404 as $path => $r) {
                $refs = (array)($r['refs'] ?? []); arsort($refs);
                echo '<tr><td><code>' . h((string)$path) . '</code></td><td>' . (int)($r['count'] ?? 0) . '</td><td><small>' . ago($r['last'] ?? null) . '</small></td><td><small>' . ($refs ? h(implode(', ', array_slice(array_keys($refs), 0, 3))) : '—') . '</small></td>'
                   . '<td style="white-space:nowrap"><a class="btn btn--ghost btn--sm" href="/admin/?tab=seo&view=redirects&from=' . rawurlencode((string)$path) . '">Redirect</a> '
                   . '<form method="post" style="display:inline">' . csrf_field() . '<input type="hidden" name="do" value="seo_404_delete"><input type="hidden" name="path" value="' . h((string)$path) . '"><button class="linkbtn linkbtn--danger">Remove</button></form></td></tr>';
            }
            echo '</tbody></table></div>';
        }
        echo '</section><p class="muted"><small>Bot probes (wp-admin, .php, .env and similar) are not logged. The log keeps the 500 most recent addresses.</small></p>';
    }

    if ($view === 'robots') {
        echo '<div class="grid2">';
        echo '<form method="post" class="card stack">' . csrf_field() . '<input type="hidden" name="do" value="seo_robots_save"><h2>Extra robots.txt rules</h2>'
           . '<p class="muted"><small>Added at the end of the built-in robots.txt (which already allows search engines, blocks /admin and lists the sitemaps). One rule per line.</small></p>'
           . '<label>Rules<textarea name="robotsExtra" rows="8" spellcheck="false" placeholder="User-agent: *&#10;Disallow: /private-page">' . h($g['robotsExtra']) . '</textarea></label>'
           . (preg_match('#^\s*Disallow:\s*/\s*$#mi', $g['robotsExtra']) ? '<div class="notice">' . icon('warn') . '<p>A <code>Disallow: /</code> line blocks the whole website for that crawler. Make sure that is what you want.</p></div>' : '')
           . '<button class="btn btn--primary">Save rules</button></form>';
        echo '<section class="card stack"><h2>robots.txt now</h2><pre class="code-view">' . h(robots_preview()) . '</pre><a class="btn btn--ghost" href="/robots.txt" target="_blank" rel="noopener">Open /robots.txt</a></section>';
        echo '</div>';
        $sm = seo_sitemap_status();
        $inMain = count(array_filter($sm, fn($r) => $r['in'] && $r['where'] === 'sitemap.xml'));
        $inBlog = count(array_filter($sm, fn($r) => $r['in'] && $r['where'] === 'sitemap-blog.xml'));
        $out = count(array_filter($sm, fn($r) => !$r['in']));
        $blogLive = count($posts);
        echo '<section class="card"><div class="card__head"><h2>Sitemaps</h2><small class="muted">Update by themselves when pages, SEO or posts change</small></div>'
           . '<div class="audit-tiles"><div class="audit-tile audit-tile--ok"><b>' . $inMain . '</b><span>Pages in sitemap.xml</span></div><div class="audit-tile audit-tile--ok"><b>' . ($inBlog + $blogLive) . '</b><span>Guides &amp; posts in sitemap-blog.xml</span></div><div class="audit-tile"><b>' . $out . '</b><span>Pages left out on purpose</span></div><div class="audit-tile"><b>' . count($sm) . '</b><span>Pages on the website</span></div></div>'
           . '<div class="tools">'
           . '<a href="/sitemap_index.xml" target="_blank" rel="noopener"><b>sitemap_index.xml</b><small>Lists both sitemaps: submit this one</small></a>'
           . '<a href="/sitemap.xml" target="_blank" rel="noopener"><b>sitemap.xml</b><small>' . $inMain . ' pages with images</small></a>'
           . '<a href="/sitemap-blog.xml" target="_blank" rel="noopener"><b>sitemap-blog.xml</b><small>' . ($inBlog + $blogLive) . ' guides &amp; posts</small></a>'
           . '<a href="/sitemap" target="_blank" rel="noopener"><b>/sitemap</b><small>Sitemap page for visitors</small></a>'
           . '</div>';
        $gConnected = g_connected_for_sitemaps();
        echo '<div class="btn-row" style="margin-top:14px">' . ($gConnected ? '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="do" value="seo_sitemap_submit"><button class="btn btn--primary">Submit sitemaps to Google</button></form>' : '<a class="btn btn--ghost" href="/admin/?tab=seo&view=analytics">Connect Google to submit sitemaps from here</a>')
           . '<a class="btn btn--ghost" href="https://search.google.com/search-console/sitemaps" target="_blank" rel="noopener">Open Search Console sitemaps</a><a class="btn btn--ghost" href="https://www.bing.com/webmasters/sitemaps" target="_blank" rel="noopener">Open Bing sitemaps</a></div>'
           . '<p class="muted" style="margin:10px 0 0"><small>' . ($gConnected ? 'Submitting needs the service account as a <b>Full</b> user in Search Console (Restricted can only read). ' : '') . 'You only need to submit once; Google re-reads the sitemaps by itself.</small></p></section>';
        // --- Indexing: IndexNow (Bing & co) and Google's own index status ---
        require_once __DIR__ . '/../api/_indexnow.php';
        $ixUrls = seo_index_urls();
        $inx = qa_read('seo-indexnow');
        $gIdx = qa_read('seo-index');
        $gState = function (?array $r): array {   // [label, colour]
            if (!$r) return ['Not checked', 'grey'];
            if (!empty($r['error'])) return ['Error', 'red'];
            $c = (string)$r['coverage'];
            if ($r['verdict'] === 'PASS') return ['Indexed', 'green'];
            if ($c === '') return ['Unknown', 'grey'];
            return [$c, stripos($c, 'unknown') !== false || stripos($c, 'discovered') !== false || stripos($c, 'crawled') !== false ? 'amber' : 'red'];
        };
        $cnt = ['Indexed' => 0, 'other' => 0, 'none' => 0];
        foreach ($ixUrls as $u) { $l = $gState($gIdx[$u] ?? null)[0]; $cnt[$l === 'Indexed' ? 'Indexed' : ($l === 'Not checked' ? 'none' : 'other')]++; }
        echo '<section class="card" id="index"><div class="card__head"><h2>Indexing</h2><small class="muted">' . count($ixUrls) . ' addresses should be in search engines</small></div>'
           . '<div class="audit-tiles"><div class="audit-tile audit-tile--ok"><b>' . $cnt['Indexed'] . '</b><span>Indexed by Google</span></div><div class="audit-tile' . ($cnt['other'] ? ' audit-tile--bad' : '') . '"><b>' . $cnt['other'] . '</b><span>Not indexed yet</span></div><div class="audit-tile"><b>' . $cnt['none'] . '</b><span>Not checked yet</span></div>'
           . '<div class="audit-tile"><b>' . (!empty($inx['last']['ok']) ? '✓' : '—') . '</b><span>IndexNow' . (!empty($inx['last']) ? ': ' . h($inx['last']['msg']) . ', ' . h(ago($inx['last']['at'])) : ': not sent yet') . '</span></div></div>'
           . '<div class="ix-grid"><div class="ix-box"><h3>Google</h3><p class="muted"><small>Google decides itself what it indexes; nobody can force it. The sitemaps tell Google about every page. Here you can see Google\'s real status for each page (read-only check, up to 2,000 a day), and use <b>Request indexing</b> in Search Console for important pages (about 10 a day).</small></p>'
           . (g_connected_for_sitemaps() ? '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="do" value="seo_index_check"><button class="btn btn--primary btn--sm">Check Google index status (next 15)</button></form>' : '<a class="btn btn--ghost btn--sm" href="/admin/?tab=seo&view=analytics">Connect Google to see the status</a>')
           . '</div><div class="ix-box"><h3>Bing, Yandex &amp; others (IndexNow)</h3><p class="muted"><small>IndexNow tells Bing (whose results DuckDuckGo and Yahoo also use), Yandex, Seznam and Naver at once. After this, pages you change in the admin are sent by themselves.</small></p>'
           . '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="do" value="seo_indexnow_all"><button class="btn btn--primary btn--sm"' . (indexnow_key() === '' ? ' disabled' : '') . '>Send all ' . count($ixUrls) . ' pages now</button></form></div></div></section>';
        echo '<section class="card card--flush"><div class="card__head" style="padding:16px 20px 12px;margin:0"><h2>Every page</h2><input type="search" class="sm-find" placeholder="Filter…" aria-label="Filter pages" oninput="var q=this.value.toLowerCase();document.querySelectorAll(\'.sm-table tbody tr\').forEach(function(r){r.hidden=q&&r.textContent.toLowerCase().indexOf(q)<0})"></div>'
           . '<div class="table"><table class="sm-table"><thead><tr><th>Page</th><th>Sitemap</th><th>Google</th><th>Last change</th><th></th></tr></thead><tbody>';
        foreach ($sm as $slug => $r) {
            echo '<tr><td><a href="' . h(seo_url($slug)) . '" target="_blank" rel="noopener">' . h($slug === 'index' ? '/' : '/' . $slug) . '</a></td>'
               . '<td>' . ($r['in'] ? '<span class="badge badge--green">' . h($r['where']) . '</span>' : '<span class="badge badge--grey">Not listed</span> <small class="muted">' . h($r['reason']) . '</small>') . '</td>'
               . '<td>' . ($r['in'] ? (function () use ($gState, $gIdx, $slug) { $g = $gIdx[seo_url($slug)] ?? null; [$l, $c] = $gState($g); return '<span class="badge badge--' . $c . '" title="' . h($g['error'] ?? ($g && $g['lastCrawl'] ? 'Last crawled ' . date('j M Y', strtotime($g['lastCrawl'])) : '')) . '">' . h($l) . '</span>'; })() : '<small class="muted">—</small>') . '</td>'
               . '<td><small>' . h(date('j M Y', strtotime($r['lastmod']))) . '</small></td>'
               . '<td class="row-actions">' . ($r['in'] ? '<a class="btn btn--ghost btn--sm" href="' . h(gsc_inspect_link(seo_url($slug))) . '" target="_blank" rel="noopener" title="Open in Search Console, then press Request indexing">Request indexing</a>' : '') . '<a class="btn btn--ghost btn--sm" href="/admin/?tab=seo&page=' . h($slug) . '">' . ($r['in'] ? 'SEO' : 'Change') . '</a></td></tr>';
        }
        echo '</tbody></table></div></section>';
        echo '<section class="card"><div class="card__head"><h2>Tools</h2></div><div class="tools">'
           . '<a href="https://pagespeed.web.dev/analysis?url=' . rawurlencode(QA_SITE . '/') . '" target="_blank" rel="noopener"><b>PageSpeed Insights</b><small>Speed &amp; Core Web Vitals</small></a>'
           . '<a href="https://search.google.com/test/rich-results?url=' . rawurlencode(QA_SITE . '/') . '" target="_blank" rel="noopener"><b>Rich Results Test</b><small>Check structured data</small></a>'
           . '<a href="https://validator.schema.org/#url=' . rawurlencode(QA_SITE . '/') . '" target="_blank" rel="noopener"><b>Schema validator</b><small>All JSON-LD on a page</small></a>'
           . '<a href="https://search.google.com/search-console" target="_blank" rel="noopener"><b>Search Console</b><small>Clicks, rankings &amp; errors</small></a>'
           . '</div><p class="muted" style="margin:12px 0 0"><small>A page is left out of the sitemap when it is hidden from Google (noindex) or its canonical points to another page. Change either in the page\'s SEO settings and the sitemap follows straight away.</small></p></section>';
    }

    if ($view === 'audit') {
        $au = seo_audit();
        $withIssues = array_filter($au['pages'], fn($p) => $p['issues']);
        $tile = fn(string $label, int $n) => '<div class="audit-tile' . ($n ? ' audit-tile--bad' : ' audit-tile--ok') . '"><b>' . $n . '</b><span>' . h($label) . '</span></div>';
        $thin = array_filter($au['pages'], fn($p) => $p['words'] < 300 && !$p['noindex']);
        echo '<div class="audit-tiles">' . $tile('Pages to improve', count($withIssues)) . $tile('Pages under 300 words', count($thin)) . $tile('Broken internal links', count($au['broken'])) . $tile('Images without alt text', count($au['noAlt'])) . $tile('Duplicate titles', count($au['dupTitles'])) . $tile('Duplicate descriptions', count($au['dupDescs'])) . '</div>';
        echo '<section class="card card--flush"><div class="card__head" style="padding:16px 20px 12px;margin:0"><h2>Pages</h2><small class="muted">Titles 30–62 characters, descriptions 110–165, one H1</small></div><div class="table"><table><thead><tr><th>Page</th><th>Issues</th></tr></thead><tbody>';
        foreach ($au['pages'] as $slug => $p) echo '<tr onclick="location=\'/admin/?tab=seo&page=' . h($slug) . '\'"><td><a href="/admin/?tab=seo&page=' . h($slug) . '">' . h($slug === 'index' ? 'Home page' : '/' . $slug) . '</a></td><td><small>' . ($p['issues'] ? h(implode(' · ', $p['issues'])) : '<span class="ok">No issues ✓</span>') . '</small></td></tr>';
        echo '</tbody></table></div></section>';
        // Word count of every page, fewest first, so thin pages are easy to find.
        $wc = array_map(fn($p) => $p['words'], $au['pages']); asort($wc);
        $tot = array_sum($wc); $maxW = max(1, $wc ? max($wc) : 1);
        echo '<section class="card card--flush"><div class="card__head" style="padding:16px 20px 12px;margin:0"><h2>Word count</h2><small class="muted">' . count($wc) . ' pages · ' . number_format($tot) . ' words in all · average ' . number_format($wc ? (int)round($tot / count($wc)) : 0) . '. Counted in the main part of the page, without menu and footer. 300+ OK, 600+ good.</small></div>'
           . '<div class="table"><table class="wc-table"><thead><tr><th>Page</th><th>Words</th><th class="wc-bar-h">Compared with the longest page</th><th>Add text</th></tr></thead><tbody>';
        foreach ($wc as $slug => $w) {
            [$c, $l] = seo_words_band($w);
            $hid = $au['pages'][$slug]['noindex'];
            echo '<tr><td><a href="/admin/?tab=seo&page=' . h($slug) . '">' . h($slug === 'index' ? 'Home page' : '/' . $slug) . '</a>' . ($hid ? ' <small class="muted">hidden from Google</small>' : '') . '</td>'
               . '<td>' . words_badge($w) . ' <small class="muted">' . $l . '</small></td>'
               . '<td class="wc-bar-c"><span class="wc-bar" role="img" aria-label="' . number_format($w) . ' words"><i style="width:' . round(100 * $w / $maxW, 1) . '%"></i></span></td>'
               . '<td><a class="btn btn--ghost btn--sm" href="/admin/?tab=seo&content=' . h($slug) . '&part=sections">Add content</a></td></tr>';
        }
        echo '</tbody></table></div></section>';
        $list = function (string $title, array $rows, callable $fmt) { echo '<section class="card"><h2>' . h($title) . '</h2>' . ($rows ? '<ul class="bul" style="margin-top:10px">' . implode('', array_map(fn($r) => '<li>' . $fmt($r) . '</li>', $rows)) . '</ul>' : '<p class="muted ok">None found ✓</p>') . '</section>'; };
        echo '<div class="grid2">';
        $list('Broken internal links', $au['broken'], fn($r) => '<code>' . h($r['href']) . '</code> <small class="muted">on ' . h($r['page']) . '</small>');
        $list('Images without alt text', $au['noAlt'], fn($r) => '<code>' . h($r['src']) . '</code> <small class="muted">on ' . h($r['page']) . '</small>');
        $list('Duplicate titles', $au['dupTitles'], fn($r) => h(implode(', ', $r)));
        $list('Duplicate descriptions', $au['dupDescs'], fn($r) => h(implode(', ', $r)));
        echo '</div><p class="muted"><small>The audit reads the website pages on this server. Page speed and Core Web Vitals come from Google: use PageSpeed Insights in Robots &amp; sitemap.</small></p>';
    }

    if ($view === 'analytics') {
        require_once __DIR__ . '/../api/_google.php';
        $gs = g_settings();
        $k = $gs['key'] !== '' ? g_parse_key($gs['key']) : null;
        $email = is_array($k) ? $k[0] : '';
        $an = $gs['key'] !== '' ? g_analytics(false) : [];
        $n = fn($v) => number_format((float)$v);
        $logAll = qa_read('seo-log');
        $changeDays = array_values(array_unique(array_map(fn($l) => substr((string)$l['at'], 0, 10), $logAll)));
        $hist = qa_read('seo-history');
        // --- Your progress (our own checks, works without Google) ---
        echo '<section class="card"><div class="card__head"><h2>Your SEO progress</h2><small class="muted">From this website\'s own page checks, saved once a day</small></div>';
        if (!$hist) echo empty_state('The first daily snapshot is saved today. Come back tomorrow to see the trend.');
        else {
            $days = array_keys($hist); $first = $hist[$days[0]]; $last = $hist[end($days)];
            echo '<div class="audit-tiles">'
               . '<div class="audit-tile"><b>' . (int)$last['avg'] . '</b><span>Average SEO score now</span>' . (count($days) > 1 ? seo_delta((float)$last['avg'], (float)$first['avg'], false, 'int') . '<small class="muted">since ' . h(date('j M', strtotime($days[0]))) . '</small>' : '') . '</div>'
               . '<div class="audit-tile"><b>' . (int)$last['issues'] . '</b><span>Pages with issues</span>' . (count($days) > 1 ? seo_delta((float)$last['issues'], (float)$first['issues'], true, 'int') : '') . '</div>'
               . '<div class="audit-tile"><b>' . (int)($last['keywords'] ?? 0) . '</b><span>Pages with a focus keyword</span>' . (count($days) > 1 ? seo_delta((float)($last['keywords'] ?? 0), (float)($first['keywords'] ?? 0), false, 'int') : '') . '</div>'
               . '<div class="audit-tile"><b>' . count($logAll) . '</b><span>SEO changes made</span></div></div>';
            if (count($days) > 1) echo seo_chart(array_map(fn($d) => [$d, (int)$hist[$d]['avg']], $days), 'Average SEO score of all pages', 'score', $changeDays, false, 0, true);
            // Pages that improved most
            if (count($days) > 1) {
                $moves = [];
                foreach ((array)$last['pages'] as $sl => $sc) { $was = $first['pages'][$sl] ?? null; if ($was !== null && $sc !== $was) $moves[$sl] = $sc - $was; }
                arsort($moves);
                if ($moves) {
                    echo '<h3 class="kw-h">Page scores since ' . h(date('j M', strtotime($days[0]))) . '</h3><div class="chipline">';
                    foreach (array_slice($moves, 0, 12, true) as $sl => $dv) echo '<a class="kw-chip" href="/admin/?tab=seo&page=' . h($sl) . '">' . h($sl === 'index' ? 'home' : '/' . $sl) . ' <b class="' . ($dv > 0 ? 'ok' : 'bad') . '">' . ($dv > 0 ? '▲ +' : '▼ ') . $dv . '</b></a>';
                    echo '</div>';
                }
            }
        }
        echo '</section>';

        // --- Google numbers ---
        if ($gs['key'] === '' || ($gs['site'] === '' && $gs['ga4Property'] === '')) {
            echo '<div class="notice">' . icon('warn') . '<p>Google is not connected yet. Clicks, impressions, rankings and visitors appear here only after you connect it below. Nothing is estimated or made up.</p></div>';
        } else {
            echo '<div class="card__head an-head"><p class="muted" style="margin:0">' . (!empty($an['at']) ? 'From Google, ' . ago($an['at']) . ' (refreshes every 6 hours).' : '') . '</p><form method="post">' . csrf_field() . '<input type="hidden" name="do" value="seo_google_refresh"><button class="btn btn--ghost btn--sm">Refresh from Google</button></form></div>';
            if (!empty($an['gscError'])) echo '<div class="notice">' . icon('warn') . '<p><b>Search Console:</b> ' . h($an['gscError']) . '</p></div>';
            if (!empty($an['ga4Error'])) echo '<div class="notice">' . icon('warn') . '<p><b>Google Analytics:</b> ' . h($an['ga4Error']) . '</p></div>';
            $s = $an['gsc'] ?? null;
            if ($s && isset($s['prev'])) {
                $p = $s['prev'];
                echo '<section class="card"><div class="card__head"><h2>Google search: last 28 days vs the 28 before</h2><small class="muted">' . h(date('j M', strtotime($s['from'])) . ' – ' . date('j M', strtotime($s['to']))) . ' vs ' . h(date('j M', strtotime($s['prevFrom'])) . ' – ' . date('j M', strtotime($s['prevTo']))) . '</small></div><div class="audit-tiles">'
                   . '<div class="audit-tile"><b>' . $n($s['clicks']) . '</b><span>Clicks from Google</span>' . seo_delta($s['clicks'], $p['clicks']) . '<small class="muted">was ' . $n($p['clicks']) . '</small></div>'
                   . '<div class="audit-tile"><b>' . $n($s['impressions']) . '</b><span>Times shown in Google</span>' . seo_delta($s['impressions'], $p['impressions']) . '<small class="muted">was ' . $n($p['impressions']) . '</small></div>'
                   . '<div class="audit-tile"><b>' . round($s['ctr'] * 100, 1) . '%</b><span>Click rate</span>' . seo_delta($s['ctr'] * 100, $p['ctr'] * 100, false, 'pp') . '<small class="muted">was ' . round($p['ctr'] * 100, 1) . '%</small></div>'
                   . '<div class="audit-tile"><b>' . ($s['impressions'] ? round($s['position'], 1) : '—') . '</b><span>Average position (lower is better)</span>' . ($s['impressions'] && $p['impressions'] ? seo_delta($s['position'], $p['position'], true, 'abs') . '<small class="muted">was ' . round($p['position'], 1) . '</small>' : '') . '</div>';
                if (!empty($an['ga4']['prev'])) echo '<div class="audit-tile"><b>' . $n($an['ga4']['organic']['users']) . '</b><span>Visitors from Google (GA4)</span>' . seo_delta($an['ga4']['organic']['users'], $an['ga4']['prev']['organic']['users']) . '<small class="muted">was ' . $n($an['ga4']['prev']['organic']['users']) . '</small></div>';
                echo '</div>';
                if (!empty($s['daily'])) {
                    echo '<div class="lc-grid">'
                       . seo_chart(array_map(fn($d) => [$d['date'], $d['clicks']], $s['daily']), 'Clicks per day (last 90 days)', 'clicks', $changeDays)
                       . seo_chart(array_map(fn($d) => [$d['date'], $d['impressions']], $s['daily']), 'Impressions per day', 'impressions', $changeDays);
                    if (!empty($an['ga4']['daily'])) echo seo_chart(array_map(fn($d) => [$d['date'], $d['users']], $an['ga4']['daily']), 'Visitors from Google per day (GA4)', 'visitors', $changeDays);
                    echo '</div>' . ($changeDays ? '<p class="muted lc-note"><small><span class="lc-key"></span> Dashed lines mark days you changed SEO in the admin, so you can see what happened after.</small></p>' : '');
                }
                echo '</section>';
                // Keyword movers
                $prevQ = []; foreach ($s['allQueriesPrev'] as $r) $prevQ[$r['key']] = $r;
                $up = []; $down = []; $new = [];
                foreach ($s['allQueries'] as $r) {
                    if (!isset($prevQ[$r['key']])) { if ($r['impressions'] >= 5) $new[] = $r; continue; }
                    $dp = $prevQ[$r['key']]['position'] - $r['position'];
                    if ($r['impressions'] < 5) continue;
                    if ($dp >= 1) $up[] = $r + ['was' => $prevQ[$r['key']]['position']];
                    elseif ($dp <= -1) $down[] = $r + ['was' => $prevQ[$r['key']]['position']];
                }
                usort($up, fn($a, $b) => ($b['was'] - $b['position']) <=> ($a['was'] - $a['position']));
                usort($down, fn($a, $b) => ($a['was'] - $a['position']) <=> ($b['was'] - $b['position']));
                usort($new, fn($a, $b) => $b['impressions'] <=> $a['impressions']);
                $mv = function (string $title, array $rows, string $mode) {
                    echo '<section class="card card--flush"><div class="card__head" style="padding:16px 20px 12px;margin:0"><h2>' . h($title) . '</h2></div>';
                    if (!$rows) { echo '<div style="padding:0 20px 20px">' . empty_state('None in this period.') . '</div></section>'; return; }
                    echo '<div class="table"><table><thead><tr><th>Search</th><th>Position</th><th>Clicks</th></tr></thead><tbody>';
                    foreach (array_slice($rows, 0, 10) as $r) echo '<tr><td>' . h($r['key']) . '</td><td>' . round($r['position'], 1) . ($mode !== 'new' ? ' ' . seo_delta($r['position'], $r['was'], true, 'abs') : ' <span class="badge badge--blue">new</span>') . '</td><td>' . number_format($r['clicks']) . '</td></tr>';
                    echo '</tbody></table></div></section>';
                };
                echo '<div class="grid3">'; $mv('Keywords moving up', $up, 'up'); $mv('Keywords moving down', $down, 'down'); $mv('New keywords', $new, 'new'); echo '</div>';
                // Pages
                $prevP = []; foreach ($s['allPagesPrev'] as $r) $prevP[$r['key']] = $r;
                echo '<section class="card card--flush"><div class="card__head" style="padding:16px 20px 12px;margin:0"><h2>Pages from Google</h2><small class="muted">Clicks this period, with the change</small></div>';
                if (!$s['allPages']) echo '<div style="padding:0 20px 20px">' . empty_state('No data from Google for this period yet.') . '</div>';
                else {
                    echo '<div class="table"><table><thead><tr><th>Page</th><th>Clicks</th><th>Impressions</th><th>Position</th></tr></thead><tbody>';
                    foreach (array_slice($s['allPages'], 0, 15) as $r) { $pv = $prevP[$r['key']] ?? ['clicks' => 0, 'impressions' => 0, 'position' => 0];
                        echo '<tr><td><a href="' . h($r['key']) . '" target="_blank" rel="noopener">' . h(preg_replace('#^https?://[^/]+#', '', $r['key']) ?: '/') . '</a></td><td>' . number_format($r['clicks']) . ' ' . seo_delta($r['clicks'], $pv['clicks']) . '</td><td>' . number_format($r['impressions']) . ' ' . seo_delta($r['impressions'], $pv['impressions']) . '</td><td>' . round($r['position'], 1) . ($pv['position'] ? ' ' . seo_delta($r['position'], $pv['position'], true, 'abs') : '') . '</td></tr>'; }
                    echo '</tbody></table></div>';
                }
                echo '</section>';
                echo '<section class="card"><h2>Sitemaps in Search Console</h2>';
                if (!$s['sitemaps']) echo '<p class="muted">No sitemap submitted yet. Submit sitemap.xml and sitemap-blog.xml in Search Console.</p>';
                else { echo '<ul class="bul" style="margin-top:10px">'; foreach ($s['sitemaps'] as $m) echo '<li><code>' . h($m['path']) . '</code> · ' . $n($m['submitted']) . ' addresses submitted' . ($m['lastDownloaded'] ? ' · read by Google ' . ago($m['lastDownloaded']) : '') . ($m['errors'] ? ' · <b class="bad">' . (int)$m['errors'] . ' errors</b>' : '') . '</li>'; echo '</ul>'; }
                echo '<p class="muted" style="margin:10px 0 0"><small>Google does not give the number of indexed pages through its API. See it in Search Console → <a href="https://search.google.com/search-console/index" target="_blank" rel="noopener">Pages</a>.</small></p></section>';
            } elseif ($s) {
                echo '<div class="notice">' . icon('warn') . '<p>Press <b>Refresh from Google</b> to load the comparison and trend charts.</p></div>';
            } elseif (!empty($an['ga4'])) {
                echo '<div class="audit-tiles"><div class="audit-tile"><b>' . $n($an['ga4']['organic']['users']) . '</b><span>Visitors from Google (GA4, 28 days)</span>' . (!empty($an['ga4']['prev']) ? seo_delta($an['ga4']['organic']['users'], $an['ga4']['prev']['organic']['users']) : '') . '</div><div class="audit-tile"><b>' . $n($an['ga4']['all']['users']) . '</b><span>All visitors</span>' . (!empty($an['ga4']['prev']) ? seo_delta($an['ga4']['all']['users'], $an['ga4']['prev']['all']['users']) : '') . '</div></div>';
                if (!empty($an['ga4']['daily'])) echo seo_chart(array_map(fn($d) => [$d['date'], $d['users']], $an['ga4']['daily']), 'Visitors from Google per day (GA4)', 'visitors', $changeDays);
            }
        }
        echo SEO_CHART_JS;
        // Change log
        echo '<section class="card"><div class="card__head"><h2>Change log</h2><small class="muted">What was changed and when; compare with the charts above</small></div>';
        if (!$logAll) echo '<p class="muted">No SEO changes recorded yet.</p>';
        else { echo '<ul class="log">'; foreach (array_slice(array_reverse($logAll), 0, 25) as $l) echo '<li><time>' . h(date('j M Y, H:i', strtotime((string)$l['at']))) . '</time><span>' . ($l['page'] !== '' ? '<a href="/admin/?tab=seo&page=' . h($l['page']) . '">' . h($l['page'] === 'index' ? 'Home' : '/' . $l['page']) . '</a> · ' : '') . h($l['what']) . '</span></li>'; echo '</ul>'; }
        echo '</section>';
        if (is_owner()) {
            echo '<form method="post" class="card stack narrow">' . csrf_field() . '<input type="hidden" name="do" value="seo_google_save"><h2>Connect Google</h2>'
               . '<ol class="steps"><li>In <a href="https://console.cloud.google.com/" target="_blank" rel="noopener">Google Cloud</a>, create a project, turn on the <b>Google Search Console API</b> and the <b>Google Analytics Data API</b>.</li>'
               . '<li>Create a <b>service account</b>, then Keys → Add key → <b>JSON</b>. A file downloads.</li>'
               . '<li>Add the service account email as a user in Search Console (Settings → Users, <b>Restricted</b> is enough) and as a <b>Viewer</b> in GA4 (Admin → Property access).</li>'
               . '<li>Open the JSON file, copy everything and paste it below. Never send this key in chat or email.</li></ol>'
               . ($email !== '' ? '<p>Connected service account: <code>' . h($email) . '</code></p>' : '')
               . '<label>Service account key (JSON)' . ($gs['key'] !== '' ? ' <small class="ok">saved · paste a new one to replace it</small>' : '') . '<textarea name="key" rows="4" spellcheck="false" autocomplete="off" placeholder="' . ($gs['key'] !== '' ? '••••••••' : '{ &quot;type&quot;: &quot;service_account&quot;, … }') . '"></textarea></label>'
               . '<label>Search Console property <small>sc-domain:qalbeabbas.com for a Domain property, or ' . h(QA_SITE) . '/ for a URL prefix property</small><input name="site" value="' . h($gs['site']) . '" maxlength="200" spellcheck="false" placeholder="sc-domain:qalbeabbas.com"></label>'
               . '<label>GA4 property ID <small>Numbers only: GA4 → Admin → Property details (not the G- ID)</small><input name="ga4Property" value="' . h($gs['ga4Property']) . '" maxlength="20" inputmode="numeric" placeholder="123456789"></label>'
               . '<button class="btn btn--primary">Save connection</button></form>';
            if ($gs['key'] !== '') echo '<form method="post" class="narrow" onsubmit="return confirm(\'Remove the Google key and the saved numbers?\')">' . csrf_field() . '<input type="hidden" name="do" value="seo_google_save"><input type="hidden" name="remove" value="1"><button class="linkbtn linkbtn--danger">Remove Google connection</button></form>';
        } else {
            echo '<p class="muted">Only the owner can connect Google.</p>';
        }
    }
}

// ===========================================================================
// SETTINGS
// ===========================================================================
if ($tab === 'settings') {
    $mask = fn(string $v) => $v ? substr($v, 0, 8) . '••••••' . substr($v, -4) : '';
    $a = admin_data();
    echo '<header class="head"><div><h1>Settings</h1><p class="muted">Payments, notifications and your password.</p></div></header>';
    echo '<form method="post" class="grid2">' . csrf_field() . '<input type="hidden" name="do" value="settings_save">';
    echo '<section class="card stack"><h2>Payments</h2><p class="muted">Stripe API keys, the webhook and pay-by-link now have their own page.</p><a class="btn btn--ghost" href="/admin/?tab=payments">Open payment settings</a></section>';
    echo '<section class="card stack"><h2>Notifications &amp; website</h2>'
       . '<label>Send notifications to<input type="email" name="notifyEmail" value="' . h($settings['notifyEmail']) . '" required></label>'
       . '<label class="check"><input type="checkbox" name="hideSamples" value="1"' . ($settings['hideSamples'] ? ' checked' : '') . '> Hide all sample reviews on the website (show only approved real reviews)</label>'
       . '<button class="btn btn--primary">Save settings</button></section></form>';
    echo '<section class="card narrow"><div class="card__head"><h2>System check</h2><small class="muted">Where your data and photos are stored</small></div><ul class="checks">';
    foreach (qa_system_check() as [$label, $ok, $detail]) echo '<li class="' . ($ok ? 'is-ok' : 'is-no') . '"><b>' . h($label) . '</b>' . ($detail !== '' ? ' — <small class="muted">' . h($detail) . '</small>' : '') . '</li>';
    $photoCount = count(glob(qa_data_dir() . '/photos/*') ?: []);
    echo '</ul><p class="muted" style="margin:10px 0 0">Saved review photos: <b>' . $photoCount . '</b>. All records (bookings, enquiries, reviews, posts, prices) are kept as files in the private data folder above — outside the website folder, so updates never erase them and nobody can download them directly.</p></section>';
    $temp = using_temp_password();
    echo '<form method="post" class="card stack narrow" id="login">' . csrf_field() . '<input type="hidden" name="do" value="password_change"><h2>Login email &amp; password</h2>'
       . ($temp ? '<div class="notice">' . icon('warn') . '<p>You are using the temporary password. Choose your own password now.</p></div>' : '<p class="muted">Last sign-in: ' . when($a['lastLogin'] ?? null) . '. Leave the new password empty to change only the email.</p>')
       . '<label>Login email<input type="email" name="email" value="' . h(admin_email()) . '" autocomplete="username" required></label>'
       . '<label>Current password<input type="password" name="current" autocomplete="current-password" required></label>'
       . '<div class="row2"><label>New password<input type="password" name="password" autocomplete="new-password" minlength="10"' . ($temp ? ' required' : '') . '></label><label>Repeat new password<input type="password" name="password2" autocomplete="new-password" minlength="10"' . ($temp ? ' required' : '') . '></label></div>'
       . '<button class="btn btn--primary">Save login details</button></form>';
}

// ===========================================================================
// PAYMENTS (owner only): Stripe API keys, webhook, pay-by-link
// ===========================================================================
if ($tab === 'payments' && is_owner()) {
    $mask = fn(string $v) => $v ? substr($v, 0, 6) . '••••••••' . substr($v, -4) : '';
    $stripeOn = (string)$settings['stripeSecret'] !== '';
    $paypalOn = !empty($settings['paypalClientId']) && !empty($settings['paypalSecret']);
    $live = $stripeOn ? str_contains((string)$settings['stripeSecret'], '_live_') : (($settings['paypalMode'] ?? 'live') === 'live');
    $provider = $stripeOn ? 'Stripe' : ($paypalOn ? 'PayPal' : '');
    $savedApi = $stripeOn ? (string)($settings['stripePublishable'] ?? '') : (string)($settings['paypalClientId'] ?? '');
    $savedSec = $stripeOn ? (string)$settings['stripeSecret'] : (string)($settings['paypalSecret'] ?? '');
    echo '<header class="head"><div><h1>Payments</h1><p class="muted">Paste your API key and Secret key to take card payments.</p></div></header>';
    echo '<form method="post" class="card stack narrow">' . csrf_field() . '<input type="hidden" name="do" value="keys_save">'
       . '<div class="card__head"><h2>Card payments</h2>' . ($provider ? '<span class="badge badge--' . ($live ? 'green' : 'amber') . '">' . $provider . ' · ' . ($live ? 'Live' : 'Test mode') . '</span>' : '<span class="badge badge--grey">Off</span>') . '</div>'
       . '<label>API key' . ($savedApi ? ' <small class="ok">saved: ' . h($mask($savedApi)) . '</small>' : '') . '<input name="apiKey" autocomplete="off" spellcheck="false" placeholder="' . ($savedApi ? 'Paste a new key to replace it' : 'Paste your API key') . '" required></label>'
       . '<label>Secret key' . ($savedSec ? ' <small class="ok">saved: ' . h($mask($savedSec)) . '</small>' : '') . '<input type="password" name="secretKey" autocomplete="off" spellcheck="false" placeholder="' . ($savedSec ? 'Paste a new key to replace it' : 'Paste your Secret key') . '" required></label>'
       . '<button class="btn btn--primary">Save &amp; connect</button>'
       . '<p class="muted"><small>Works with Stripe or PayPal keys; the site detects which one and checks the keys when you save.</small></p></form>';
    if ($provider) echo '<form method="post" class="narrow" onsubmit="return confirm(\'Remove the payment keys and turn card payments off?\')">' . csrf_field() . '<input type="hidden" name="do" value="keys_save"><input type="hidden" name="removeKeys" value="1"><button class="linkbtn linkbtn--danger">Remove keys</button></form>';
}

// ===========================================================================
// MEDIA LIBRARY
// ===========================================================================
if ($tab === 'media') {
    $media = qa_read('media');
    $fmt = fn(int $b) => $b >= 1048576 ? round($b / 1048576, 1) . ' MB' : max(1, (int)round($b / 1024)) . ' KB';
    echo '<header class="head"><div><h1>Media library</h1><p class="muted">Upload images and PDFs once, then use them in blog posts, pages and as share images.</p></div></header>';
    echo '<form method="post" enctype="multipart/form-data" class="card upload-box">' . csrf_field() . '<input type="hidden" name="do" value="media_upload">'
       . '<label class="upload-drop">' . icon('image') . '<span><b>Choose files to upload</b><small>JPG, PNG, WebP, GIF or PDF · up to 15 MB each · images are resized to 1600px and converted to WebP</small></span><input type="file" name="files[]" accept="image/jpeg,image/png,image/webp,image/gif,application/pdf" multiple required></label>'
       . '<button class="btn btn--primary">Upload</button></form>';
    if (!$media) echo empty_state('No files yet. Upload your first image or PDF above.');
    else {
        echo '<div class="media-grid">';
        foreach ($media as $m) {
            $abs = QA_SITE . $m['url'];
            $isImg = ($m['kind'] ?? '') === 'image';
            $snippet = $isImg ? '<img src="' . $m['url'] . '" alt="' . ($m['alt'] ?? '') . '"' . (!empty($m['width']) ? ' width="' . (int)$m['width'] . '" height="' . (int)$m['height'] . '"' : '') . ' loading="lazy">' : '<a href="' . $m['url'] . '" target="_blank" rel="noopener">' . ($m['name'] ?? 'Download PDF') . '</a>';
            echo '<article class="media-item"><a class="media-item__thumb" href="' . h($m['url']) . '" target="_blank" rel="noopener">' . ($isImg ? '<img src="' . h($m['url']) . '" alt="" loading="lazy">' : '<span class="media-item__pdf">PDF</span>') . '</a>'
               . '<form method="post" class="media-item__body">' . csrf_field() . '<input type="hidden" name="do" value="media_update"><input type="hidden" name="id" value="' . h($m['id']) . '">'
               . '<input class="media-item__name" name="name" value="' . h($m['name'] ?? '') . '" aria-label="File name">'
               . '<small class="muted">' . ($isImg && !empty($m['width']) ? (int)$m['width'] . '×' . (int)$m['height'] . ' · ' : 'PDF · ') . $fmt((int)($m['size'] ?? 0)) . ' · ' . ago($m['createdAt'] ?? null) . '</small>'
               . ($isImg ? '<label>Alt text <small>Describe the image for Google and screen readers</small><input name="alt" value="' . h($m['alt'] ?? '') . '" maxlength="200"></label>' : '')
               . '<label>Link<input readonly value="' . h($abs) . '" onclick="this.select()"></label>'
               . '<label>HTML to paste<input readonly value="' . h($snippet) . '" onclick="this.select()"></label>'
               . '<div class="media-item__actions"><button class="btn btn--ghost btn--sm">Save</button></div></form>'
               . '<form method="post" class="media-item__del" onsubmit="return confirm(\'Delete this file permanently?\')">' . csrf_field() . '<input type="hidden" name="do" value="media_delete"><input type="hidden" name="id" value="' . h($m['id']) . '"><button class="linkbtn linkbtn--danger">Delete</button></form></article>';
        }
        echo '</div>';
    }
}

// ===========================================================================
// TEAM ACCESS (owner only) & MY ACCOUNT (team members)
// ===========================================================================
if ($tab === 'team' && is_owner()) {
    $team = team_all();
    $secIcon = ['orders' => 'cart', 'enquiries' => 'mail', 'reviews' => 'star', 'prices' => 'tag', 'members' => 'users', 'live' => 'video', 'screen' => 'screen', 'assistant' => 'bot', 'blog' => 'pen', 'freetools' => 'gift', 'media' => 'image', 'seo' => 'search'];
    $groups = ['Business' => ['orders', 'enquiries', 'reviews', 'prices', 'members'], 'Live' => ['live', 'screen'], 'Content' => ['assistant', 'blog', 'freetools', 'media', 'seo']];
    $presets = ['Sales & support' => ['orders', 'enquiries', 'reviews'], 'Content & SEO' => ['blog', 'freetools', 'media', 'seo'], 'Live & members' => ['live', 'screen', 'members'], 'Everything' => array_keys(TEAM_SECTIONS)];
    $permBoxes = function (array $on) use ($secIcon, $groups, $presets) {
        $o = '<div class="perm2" data-perm><div class="perm2__top"><span class="perm2__label">Sections they can open</span><span class="perm2__count" data-perm-count>' . count($on) . ' of ' . count(TEAM_SECTIONS) . '</span></div>'
           . '<div class="perm2__presets" role="group" aria-label="Quick choices">';
        foreach ($presets as $label => $keys) $o .= '<button type="button" class="perm2__preset" data-preset="' . h(implode(',', $keys)) . '">' . h($label) . '</button>';
        $o .= '<button type="button" class="perm2__preset perm2__preset--clear" data-preset="">Clear</button></div>';
        foreach ($groups as $g => $keys) {
            $o .= '<div class="perm2__group"><span class="perm2__g">' . h($g) . '</span><div class="perm2__grid">';
            foreach ($keys as $k) $o .= '<label class="perm2__tile"><input type="checkbox" name="perms[]" value="' . $k . '"' . (in_array($k, $on, true) ? ' checked' : '') . '><span class="perm2__ic">' . icon($secIcon[$k]) . '</span><span class="perm2__name">' . h(TEAM_SECTIONS[$k]) . '</span><span class="perm2__tick" aria-hidden="true"></span></label>';
            $o .= '</div></div>';
        }
        return $o . '<p class="muted perm2__note"><small>Everyone sees the dashboard (only the parts for their sections). Settings, Payments and Team access are for the owner only.</small></p></div>';
    };
    $status = fn(array $m) => empty($m['active']) ? ['Turned off', 'grey'] : (empty($m['passwordHash']) ? ['Invited', 'amber'] : ['Active', 'green']);
    $initials = function (string $n) { $p = preg_split('/\s+/', trim($n)); return mb_strtoupper(mb_substr($p[0] ?? '?', 0, 1) . (count($p) > 1 ? mb_substr(end($p), 0, 1) : '')); };
    $actions = function (array $m, bool $onPage) {
        $hid = csrf_field() . '<input type="hidden" name="id" value="' . h($m['id']) . '">' . ($onPage ? '<input type="hidden" name="back" value="1">' : '');
        $o = '';
        if (!empty($m['active'])) $o .= '<form method="post" class="inline">' . $hid . '<input type="hidden" name="do" value="team_resend"><button class="btn btn--ghost btn--sm" title="' . (empty($m['passwordHash']) ? 'Send the invitation email again' : 'Email a link to choose a new password') . '">' . icon('mail') . (empty($m['passwordHash']) ? 'Resend invite' : 'Reset password') . '</button></form>';
        $o .= '<form method="post" class="inline"' . (!empty($m['active']) ? ' onsubmit="return confirm(\'Turn off access for ' . h(addslashes($m['name'])) . '? They are signed out straight away.\')"' : '') . '>' . $hid . '<input type="hidden" name="do" value="team_toggle"><button class="btn btn--ghost btn--sm">' . (empty($m['active']) ? 'Turn on' : 'Turn off') . '</button></form>';
        $o .= '<form method="post" class="inline" onsubmit="return confirm(\'Remove ' . h(addslashes($m['name'])) . ' permanently? They can no longer sign in.\')">' . csrf_field() . '<input type="hidden" name="id" value="' . h($m['id']) . '"><input type="hidden" name="do" value="team_delete"><button class="linkbtn linkbtn--danger">Remove</button></form>';
        return $o;
    };
    $permJs = '<script>document.querySelectorAll("[data-perm]").forEach(function(w){var boxes=[].slice.call(w.querySelectorAll("input[type=checkbox]")),c=w.querySelector("[data-perm-count]");function u(){var n=boxes.filter(function(b){return b.checked}).length;c.textContent=n+" of "+boxes.length;c.classList.toggle("is-zero",!n);w.querySelectorAll("[data-preset]").forEach(function(p){var k=p.dataset.preset?p.dataset.preset.split(","):[];p.classList.toggle("is-on",k.length>0&&boxes.every(function(b){return (k.indexOf(b.value)>=0)===b.checked}));});}'
        . 'w.addEventListener("change",u);w.querySelectorAll("[data-preset]").forEach(function(p){p.addEventListener("click",function(){var k=p.dataset.preset?p.dataset.preset.split(","):[];boxes.forEach(function(b){b.checked=k.indexOf(b.value)>=0});u();});});'
        . 'var f=w.closest("form");if(f)f.addEventListener("submit",function(e){if(!boxes.some(function(b){return b.checked})){e.preventDefault();c.textContent="Choose at least one section";c.classList.add("is-zero");w.scrollIntoView({behavior:"smooth",block:"center"});}});u();});</script>';

    if ($id && ($m = team_find($id))) {
        [$st, $sc] = $status($m);
        echo '<a class="back" href="/admin/?tab=team">' . icon('back') . 'Team access</a>';
        echo '<header class="head team-head"><div class="team-who"><span class="team-av team-av--lg">' . h($initials($m['name'])) . '</span><div><h1>' . h($m['name']) . '</h1><p class="muted">' . h($m['email']) . '</p></div></div><div class="head__badges"><span class="badge badge--' . $sc . '">' . $st . '</span></div></header>';
        echo '<div class="team-layout"><form method="post" class="card stack">' . csrf_field() . '<input type="hidden" name="do" value="team_update"><input type="hidden" name="id" value="' . h($m['id']) . '">'
           . '<h2>Access</h2><label>Name<input name="name" value="' . h($m['name']) . '" maxlength="80" required></label>'
           . $permBoxes((array)($m['perms'] ?? []))
           . '<div class="btn-row"><button class="btn btn--primary">Save access</button><a class="btn btn--ghost" href="/admin/?tab=team">Cancel</a></div></form>';
        echo '<aside class="card stack team-side"><h2>Account</h2><dl class="team-dl"><div><dt>Status</dt><dd><span class="badge badge--' . $sc . '">' . $st . '</span></dd></div>'
           . '<div><dt>Last sign-in</dt><dd>' . (!empty($m['lastLogin']) ? h(ago($m['lastLogin'])) : 'Never') . '</dd></div>'
           . '<div><dt>Added</dt><dd>' . (!empty($m['createdAt']) ? h(ago($m['createdAt'])) : '—') . '</dd></div></dl>'
           . '<div class="team-side__actions">' . $actions($m, true) . '</div>'
           . '<p class="muted"><small>Turning access off signs them out straight away. A password reset emails them a link valid for 48 hours; you never see or send their password.</small></p></aside></div>';
        echo $permJs;
    } else {
        $n = ['all' => count($team), 'active' => 0, 'invited' => 0, 'off' => 0];
        foreach ($team as $m) { $s = $status($m)[0]; $n[$s === 'Active' ? 'active' : ($s === 'Invited' ? 'invited' : 'off')]++; }
        echo '<header class="head"><div><h1>Team access</h1><p class="muted">Give team members their own login and choose what each person can open.</p></div></header>';
        echo '<div class="team-stats"><div class="team-stat"><b>' . $n['all'] . '</b><span>Team members</span></div><div class="team-stat"><b class="ok">' . $n['active'] . '</b><span>Active</span></div><div class="team-stat"><b' . ($n['invited'] ? ' class="warn"' : '') . '>' . $n['invited'] . '</b><span>Waiting for invite</span></div><div class="team-stat"><b>' . $n['off'] . '</b><span>Turned off</span></div></div>';
        echo '<div class="team-layout"><section class="team-list">';
        if (!$team) echo '<div class="card">' . empty_state('No team members yet. Add the first one with the form.') . '</div>';
        else {
            if (count($team) > 3) echo '<input type="search" class="team-search" placeholder="Search team…" aria-label="Search team" oninput="var q=this.value.toLowerCase();document.querySelectorAll(\'.team-card\').forEach(function(c){c.hidden=q&&c.textContent.toLowerCase().indexOf(q)<0})">';
            foreach ($team as $m) {
                [$st, $sc] = $status($m);
                $perms = (array)($m['perms'] ?? []);
                $all = count($perms) === count(TEAM_SECTIONS);
                echo '<article class="card team-card' . (empty($m['active']) ? ' is-off' : '') . '"><div class="team-card__top"><span class="team-av">' . h($initials($m['name'])) . '</span>'
                   . '<div class="team-card__who"><a href="/admin/?tab=team&id=' . h($m['id']) . '"><b>' . h($m['name']) . '</b></a><small>' . h($m['email']) . '</small></div>'
                   . '<div class="team-card__meta"><span class="badge badge--' . $sc . '">' . $st . '</span><small class="muted">' . (!empty($m['lastLogin']) ? 'Signed in ' . h(ago($m['lastLogin'])) : 'Never signed in') . '</small></div></div>'
                   . '<div class="team-card__access"><span class="team-card__label">Access · ' . ($all ? 'all sections' : count($perms) . ' of ' . count(TEAM_SECTIONS)) . '</span><div class="team-chips">';
                if ($all) echo '<span class="team-chip team-chip--all">' . icon('check') . 'Everything except owner settings</span>';
                else foreach ($perms as $k) echo '<span class="team-chip">' . icon($secIcon[$k] ?? 'check') . h(TEAM_SECTIONS[$k] ?? $k) . '</span>';
                echo '</div></div><div class="team-card__actions"><a class="btn btn--primary btn--sm" href="/admin/?tab=team&id=' . h($m['id']) . '">Edit access</a>' . $actions($m, false) . '</div></article>';
            }
        }
        echo '</section><form method="post" class="card stack team-add">' . csrf_field() . '<input type="hidden" name="do" value="team_add"><div class="team-add__head"><span class="team-add__ic">' . icon('users') . '</span><div><h2>Add a team member</h2><small class="muted">They get an email to choose their own password (link valid for 48 hours).</small></div></div>'
           . '<label>Full name<input name="name" maxlength="80" required autocomplete="off" placeholder="e.g. Ayesha Khan"></label>'
           . '<label>Email<input type="email" name="email" maxlength="160" required autocomplete="off" placeholder="name@example.com"></label>'
           . $permBoxes(['orders', 'enquiries'])
           . '<button class="btn btn--primary">' . icon('mail') . 'Send invitation</button></form></div>';
        echo $permJs;
    }
}
if ($tab === 'account' && ($m = current_member())) {
    $labels = array_map(fn($k) => TEAM_SECTIONS[$k] ?? $k, (array)($m['perms'] ?? []));
    echo '<header class="head"><div><h1>My account</h1><p class="muted">' . h($m['email']) . ' · Access: ' . h(implode(', ', $labels)) . '</p></div></header>';
    echo '<form method="post" class="card stack narrow">' . csrf_field() . '<input type="hidden" name="do" value="my_password"><h2>Change password</h2>'
       . '<label>Current password<input type="password" name="current" autocomplete="current-password" required></label>'
       . '<div class="row2"><label>New password<input type="password" name="password" autocomplete="new-password" minlength="10" required></label><label>Repeat new password<input type="password" name="password2" autocomplete="new-password" minlength="10" required></label></div>'
       . '<button class="btn btn--primary">Save password</button></form>';
}

echo '</main><script>/* Phones: label each table cell with its column name so rows can show as cards */document.querySelectorAll(".main .table table").forEach(function(t){var h=[].map.call(t.querySelectorAll("thead th"),function(th){return th.textContent.trim()});t.querySelectorAll("tbody tr").forEach(function(tr){[].forEach.call(tr.children,function(td,i){if(i&&h[i]&&!td.hasAttribute("data-label"))td.setAttribute("data-label",h[i])})})});</script><script src="/assets/js/photo-crop.js?v=1" defer></script><script src="/admin/upload.js?v=2" defer></script></body></html>';
