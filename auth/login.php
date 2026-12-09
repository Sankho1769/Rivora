<?php
require_once __DIR__ . '/../includes/bootstrap.php';
if (current_user()) redirect('index.php');
$errors = [];
$identifier = trim((string)($_POST['identifier'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $identifier = mb_substr(trim((string)($_POST['identifier'] ?? '')), 0, 190);
    $password = (string)($_POST['password'] ?? '');
    $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 0, 45);
    $recent = db()->prepare("SELECT COUNT(*) FROM login_attempts WHERE ip_address=? AND success=0 AND attempted_at>=DATE_SUB(NOW(),INTERVAL 15 MINUTE)");
    $recent->execute([$ip]);
    $recentIdentifier = db()->prepare("SELECT COUNT(*) FROM login_attempts WHERE identifier=? AND success=0 AND attempted_at>=DATE_SUB(NOW(),INTERVAL 15 MINUTE)");
    $recentIdentifier->execute([strtolower($identifier)]);
    $limited = (int)$recent->fetchColumn() >= 8 || (int)$recentIdentifier->fetchColumn() >= 8;
    $candidate = null;
    if (!$limited && $identifier !== '') {
        $query = db()->prepare("SELECT id,full_name,username,password_hash,auth_version FROM users WHERE (email=? OR username=?) AND status='active' LIMIT 1");
        $query->execute([$identifier, strtolower($identifier)]);
        $candidate = $query->fetch() ?: null;
    }
    $success = $candidate && password_verify($password, $candidate['password_hash']);
    db()->prepare('INSERT INTO login_attempts (identifier,ip_address,success) VALUES (?,?,?)')->execute([strtolower($identifier), $ip, $success ? 1 : 0]);
    if ($success) {
        if (password_needs_rehash($candidate['password_hash'], PASSWORD_DEFAULT)) {
            db()->prepare('UPDATE users SET password_hash=? WHERE id=? AND password_hash=?')->execute([
                password_hash($password, PASSWORD_DEFAULT),
                $candidate['id'],
                $candidate['password_hash'],
            ]);
        }
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$candidate['id'];
        $_SESSION['auth_version'] = (int)$candidate['auth_version'];
        $_SESSION['authenticated_at'] = time();
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        db()->prepare('UPDATE users SET last_login_at=NOW() WHERE id=?')->execute([$candidate['id']]);
        $next = safe_return_path($_SESSION['intended_url'] ?? $_POST['next'] ?? null);
        unset($_SESSION['intended_url']);
        flash('success', 'Welcome back, ' . $candidate['full_name'] . '.');
        redirect($next);
    }
    $errors[] = $limited ? 'Too many sign-in attempts. Please wait 15 minutes and try again.' : 'That sign-in did not work. Check your details and try again.';
}

$next = safe_return_path($_GET['next'] ?? null);
$pageTitle = 'Sign in — Rivora';
require __DIR__ . '/../includes/header.php';
?>
<section class="auth-shell">
    <div class="auth-art"><img src="<?= e(url('Rivora-assets/decorations/olive-branch.png')) ?>" alt=""><span class="eyebrow">Good conversations begin here</span><h1>Pick up where<br>curiosity leads.</h1><p>Your community is right where you left it.</p></div>
    <div class="auth-card">
        <span class="eyebrow">Welcome back</span><h2>Sign in</h2><p class="muted">Continue the conversation.</p>
        <?php if ($errors): ?><div class="form-alert" role="alert"><?= e($errors[0]) ?></div><?php endif; ?>
        <form method="post" class="stack-form">
            <?= csrf_field() ?><input type="hidden" name="next" value="<?= e($next) ?>">
            <label>Email or username<input name="identifier" required autocomplete="username" value="<?= e($identifier) ?>"></label>
            <label>Password<input type="password" name="password" required autocomplete="current-password"></label>
            <div class="form-between"><span></span><a href="<?= e(url('auth/forgot-password.php')) ?>">Forgot password?</a></div>
            <button class="button button-wide" type="submit">Sign in <span aria-hidden="true">→</span></button>
        </form>
        <p class="auth-switch">New to Rivora? <a href="<?= e(url('auth/register.php')) ?>">Create an account</a></p>
    </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
