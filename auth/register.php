<?php
require_once __DIR__ . '/../includes/bootstrap.php';
if (current_user()) redirect('index.php');

$errors = [];
$name = '';
$username = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name = trim((string)($_POST['full_name'] ?? ''));
    $username = strtolower(trim((string)($_POST['username'] ?? '')));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');

    if (mb_strlen($name) < 2 || mb_strlen($name) > 120) $errors[] = 'Enter a name between 2 and 120 characters.';
    if (!preg_match('/^[a-z0-9_]{3,32}$/', $username)) $errors[] = 'Username must be 3–32 characters using letters, numbers, or underscores.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) $errors[] = 'Enter a valid email address.';
    if (strlen($password) < 8 || strlen($password) > 200) $errors[] = 'Password must be at least 8 characters.';
    if ($password !== $confirm) $errors[] = 'The passwords do not match.';

    if (!$errors) {
        $check = db()->prepare('SELECT id FROM users WHERE username=? OR email=? LIMIT 1');
        $check->execute([$username, $email]);
        if ($check->fetch()) {
            $errors[] = 'An account with those details could not be created. Check the username and email, then try again.';
        } else {
            try {
                $insert = db()->prepare('INSERT INTO users (full_name,username,email,password_hash) VALUES (?,?,?,?)');
                $insert->execute([$name, $username, $email, password_hash($password, PASSWORD_DEFAULT)]);
            } catch (PDOException $exception) {
                if ($exception->getCode() !== '23000') throw $exception;
                $errors[] = 'An account with those details could not be created. Check the username and email, then try again.';
            }
            if (!$errors) {
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int)db()->lastInsertId();
                $_SESSION['auth_version'] = 0;
                $_SESSION['authenticated_at'] = time();
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                flash('success', 'Welcome to Rivora. Your account is ready.');
                $next = safe_return_path($_SESSION['intended_url'] ?? null);
                unset($_SESSION['intended_url']);
                redirect($next);
            }
        }
    }
}

$pageTitle = 'Join Rivora';
require __DIR__ . '/../includes/header.php';
?>
<section class="auth-shell">
    <div class="auth-art"><img src="<?= e(url('Rivora-assets/illustrations/success.png')) ?>" alt=""><span class="eyebrow">A community of curious minds</span><h1>Make space<br>for good ideas.</h1><p>Join thoughtful conversations and share what you know.</p></div>
    <div class="auth-card">
        <span class="eyebrow">Create your account</span><h2>Join Rivora</h2><p class="muted">A few details and you’re in.</p>
        <?php if ($errors): ?><div class="form-alert" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
        <form method="post" class="stack-form" data-validate>
            <?= csrf_field() ?>
            <label>Full name<input name="full_name" required maxlength="120" autocomplete="name" value="<?= e($name) ?>"></label>
            <label>Username<input name="username" required minlength="3" maxlength="32" pattern="[A-Za-z0-9_]+" autocomplete="username" value="<?= e($username) ?>"><small>3–32 letters, numbers, or underscores</small></label>
            <label>Email<input type="email" name="email" required maxlength="190" autocomplete="email" value="<?= e($email) ?>"></label>
            <div class="form-grid"><label>Password<input type="password" name="password" required minlength="8" autocomplete="new-password"></label><label>Confirm password<input type="password" name="confirm_password" required minlength="8" autocomplete="new-password"></label></div>
            <button class="button button-wide" type="submit">Create account <span aria-hidden="true">→</span></button>
        </form>
        <p class="auth-switch">Already a member? <a href="<?= e(url('auth/login.php')) ?>">Sign in</a></p>
    </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
