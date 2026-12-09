<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$token = (string)($_GET['token'] ?? $_POST['token'] ?? '');
$errors = [];
$reset = null;
if (preg_match('/^[a-f0-9]{64}$/', $token)) {
    $statement = db()->prepare('SELECT id,user_id FROM password_resets WHERE token_hash=? AND used_at IS NULL AND expires_at>NOW() LIMIT 1');
    $statement->execute([hash('sha256', $token)]);
    $reset = $statement->fetch() ?: null;
}
$valid = (bool)$reset;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $password = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');
    if (!$valid) $errors[] = 'This reset link is invalid or has expired.';
    if (strlen($password) < 8 || strlen($password) > 200) $errors[] = 'Password must be at least 8 characters.';
    if ($password !== $confirm) $errors[] = 'The passwords do not match.';

    if (!$errors) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $claim = $pdo->prepare('SELECT id,user_id FROM password_resets WHERE token_hash=? AND used_at IS NULL AND expires_at>NOW() FOR UPDATE');
            $claim->execute([hash('sha256', $token)]);
            $lockedReset = $claim->fetch();
            if (!$lockedReset || (int)$lockedReset['user_id'] !== (int)$reset['user_id']) {
                $pdo->rollBack();
                $valid = false;
                $errors[] = 'This reset link is invalid or has expired.';
            } else {
                $updatedUser = $pdo->prepare(
                    'UPDATE users SET password_hash=?,auth_version=auth_version+1 WHERE id=?'
                );
                $updatedUser->execute([password_hash($password, PASSWORD_DEFAULT), $lockedReset['user_id']]);
                if ($updatedUser->rowCount() !== 1) {
                    throw new RuntimeException('Password reset account could not be updated.');
                }
                $used = $pdo->prepare('UPDATE password_resets SET used_at=NOW() WHERE id=? AND used_at IS NULL');
                $used->execute([$lockedReset['id']]);
                if ($used->rowCount() !== 1) throw new RuntimeException('Password reset token was already used.');
                $pdo->prepare('DELETE FROM remember_tokens WHERE user_id=?')->execute([$lockedReset['user_id']]);
                $pdo->commit();
                flash('success', 'Password updated. Sign in with your new password.');
                redirect('auth/login.php');
            }
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $exception;
        }
    }
}

$pageTitle = 'Choose a new password — Rivora';
require __DIR__ . '/../includes/header.php';
?>
<section class="auth-shell auth-single">
    <div class="auth-card">
        <span class="eyebrow">Account recovery</span><h2>Choose a new password</h2>
        <?php if (!$valid): ?>
            <div class="form-alert" role="alert">This reset link is invalid or has expired. Request another link to continue.</div>
            <a class="button button-wide" href="<?= e(url('auth/forgot-password.php')) ?>">Request another link</a>
        <?php else: ?>
            <?php if ($errors): ?><div class="form-alert" role="alert"><?php foreach ($errors as $error): ?><p><?= e($error) ?></p><?php endforeach; ?></div><?php endif; ?>
            <form class="stack-form" method="post">
                <?= csrf_field() ?><input type="hidden" name="token" value="<?= e($token) ?>">
                <label>New password<input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
                <label>Confirm new password<input type="password" name="confirm_password" required minlength="8" autocomplete="new-password"></label>
                <button class="button button-wide" type="submit">Save new password</button>
            </form>
        <?php endif; ?>
    </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
