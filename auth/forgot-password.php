<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

use Rivora\Auth\PasswordResetMailer;

$message = '';
$devLink = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $message = 'If an active account uses that email, password reset instructions are available.';

    if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $account = db()->prepare("SELECT id FROM users WHERE email=? AND status='active' LIMIT 1");
        $account->execute([$email]);
        $user = $account->fetch();

        if ($user) {
            $mailer = PasswordResetMailer::fromEnvironment();
            $localRecoveryEnabled = getenv('APP_ENV') === 'local'
                && getenv('RIVORA_SHOW_RESET_LINK') === '1';
            $resetId = null;
            $token = null;

            if ($mailer->isConfigured() || $localRecoveryEnabled) {
                $pdo = db();
                $pdo->beginTransaction();
                try {
                    // Serialize requests per account so concurrent submissions cannot bypass the limit.
                    $lock = $pdo->prepare("SELECT id FROM users WHERE id=? AND status='active' FOR UPDATE");
                    $lock->execute([$user['id']]);
                    $activeUser = $lock->fetch();

                    if ($activeUser) {
                        $recent = $pdo->prepare(
                            'SELECT COUNT(*) FROM password_resets '
                            . 'WHERE user_id=? AND created_at>=DATE_SUB(NOW(), INTERVAL 15 MINUTE)'
                        );
                        $recent->execute([$user['id']]);

                        if ((int)$recent->fetchColumn() < 3) {
                            $token = bin2hex(random_bytes(32));
                            $insert = $pdo->prepare(
                                'INSERT INTO password_resets (user_id,token_hash,expires_at) '
                                . 'VALUES (?,?,DATE_ADD(NOW(),INTERVAL 30 MINUTE))'
                            );
                            $insert->execute([$user['id'], hash('sha256', $token)]);
                            $resetId = (int)$pdo->lastInsertId();
                        }
                    }

                    $pdo->commit();
                } catch (Throwable $exception) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $exception;
                }
            }

            if ($token !== null && $resetId !== null) {
                $resetUrl = url('auth/reset-password.php?token=' . $token);
                $delivered = false;

                if ($mailer->isConfigured()) {
                    try {
                        $delivered = $mailer->send($email, $resetUrl);
                    } catch (Throwable $exception) {
                        error_log('Rivora password reset email delivery failed.');
                    }
                }

                if ($localRecoveryEnabled) {
                    $devLink = $resetUrl;
                }

                if (!$delivered && !$localRecoveryEnabled) {
                    // Keep failed deliveries in the request window, but make their tokens unusable.
                    db()->prepare('UPDATE password_resets SET used_at=NOW() WHERE id=? AND used_at IS NULL')
                        ->execute([$resetId]);
                }
            }
        }
    }
}

$pageTitle = 'Reset your password — Rivora';
require __DIR__ . '/../includes/header.php';
?>
<section class="auth-shell auth-single">
    <div class="auth-card">
        <span class="eyebrow">Account recovery</span>
        <h2>Forgot your password?</h2>
        <p class="muted">Enter your account email. Reset links are single-use and expire after 30 minutes.</p>
        <?php if ($message): ?>
            <div class="form-alert form-success" role="status"><?= e($message) ?></div>
        <?php endif; ?>
        <?php if ($devLink): ?>
            <div class="dev-reset">
                <strong>Development-only reset link</strong>
                <a href="<?= e($devLink) ?>"><?= e($devLink) ?></a>
                <small>Visible only when APP_ENV=local and RIVORA_SHOW_RESET_LINK=1.</small>
            </div>
        <?php endif; ?>
        <form class="stack-form" method="post">
            <?= csrf_field() ?>
            <label>Email<input type="email" name="email" required autocomplete="email"></label>
            <button class="button button-wide" type="submit">Request reset link</button>
        </form>
        <p class="auth-switch"><a href="<?= e(url('auth/login.php')) ?>">Back to sign in</a></p>
    </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
