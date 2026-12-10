<?php

require_once __DIR__ . '/../includes/bootstrap.php';

$user = require_user();
$categories = get_categories();
$errors = [];
$title = trim((string)($_POST['title'] ?? ''));
$content = trim((string)($_POST['content'] ?? ''));
$categoryId = valid_id($_POST['category_id'] ?? 0);
$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$submissionToken = $isPost
    ? (string)($_POST['submission_token'] ?? '')
    : bin2hex(random_bytes(32));

if ($isPost) {
    verify_csrf();

    if (!preg_match('/^[a-f0-9]{64}$/i', $submissionToken)) {
        $errors[] = 'Refresh the form and try again.';
    }
    if (mb_strlen($title) < 8 || mb_strlen($title) > 180) {
        $errors[] = 'Title must be between 8 and 180 characters.';
    }
    if (mb_strlen($content) < 20 || mb_strlen($content) > 20000) {
        $errors[] = 'Write between 20 and 20,000 characters.';
    }
    if (!category_by_id($categoryId)) {
        $errors[] = 'Choose an available category.';
    }

    $file = $_FILES['attachment'] ?? null;
    $mime = '';
    if (is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $errors[] = 'The image could not be uploaded.';
        } elseif ((int)($file['size'] ?? 0) > 5 * 1024 * 1024) {
            $errors[] = 'Images must be 5 MB or smaller.';
        } else {
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file((string)$file['tmp_name']);
            if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                $errors[] = 'Use a JPG, PNG, or WebP image.';
            }
        }
    }

    if ($errors === []) {
        $pdo = db();
        $pdo->beginTransaction();
        $stored = null;

        try {
            $slug = unique_slug($title);
            $result = \Rivora\Discussions\DiscussionWrites::create(
                $pdo,
                (int)$user['id'],
                $categoryId,
                $title,
                $slug,
                $content,
                $submissionToken
            );
            $discussionId = $result['id'];

            if (!$result['created']) {
                $pdo->rollBack();
                flash('success', 'Your discussion was already published.');
                redirect('thread.php?slug=' . rawurlencode($result['slug']));
            }

            if (is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                $extension = match ($mime) {
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    default => 'webp',
                };
                $name = bin2hex(random_bytes(20)) . '.' . $extension;
                $relativePath = 'uploads/discussions/' . $name;
                $destination = __DIR__ . '/../' . $relativePath;
                if (!move_uploaded_file((string)$file['tmp_name'], $destination)) {
                    throw new RuntimeException('Could not store attachment.');
                }
                $stored = $destination;

                $attachment = $pdo->prepare(
                    'INSERT INTO attachments ' .
                    '(discussion_id, user_id, file_name, file_path, mime_type, file_size) ' .
                    'VALUES (?, ?, ?, ?, ?, ?)'
                );
                $attachment->execute([
                    $discussionId,
                    $user['id'],
                    basename((string)$file['name']),
                    $relativePath,
                    $mime,
                    (int)$file['size'],
                ]);
            }

            audit('discussion.created', 'discussion', $discussionId, ['title' => $title]);
            $pdo->commit();
            flash('success', 'Your discussion is live.');
            redirect('thread.php?slug=' . rawurlencode($slug));
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($stored !== null && is_file($stored)) {
                unlink($stored);
            }
            $errors[] = 'We could not save that discussion. Please try again.';
            \Rivora\Support\StructuredLogger::write(
                'error',
                'discussion.create_failed',
                \Rivora\Support\StructuredLogger::exceptionContext($exception)
            );
        }
    }
}

$pageTitle = 'Start a discussion — Rivora';
require __DIR__ . '/../includes/header.php';
?>
<section class="wrap form-page">
    <a class="back-link" href="<?= e(url('discussions.php')) ?>">← Back to discussions</a>
    <div class="form-page-heading">
        <span class="eyebrow">Start a conversation</span>
        <h1>Write a new post</h1>
        <p>Share a clear question, idea, or discovery. The best conversations start with context.</p>
    </div>
    <?php if ($errors): ?>
        <div class="form-alert" role="alert">
            <ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>
    <form class="content-form" method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="submission_token" value="<?= e($submissionToken) ?>">
        <label>Discussion title
            <input name="title" required minlength="8" maxlength="180" value="<?= e($title) ?>"
                   placeholder="What would you like to talk about?">
        </label>
        <label>Category
            <select name="category_id" required>
                <option value="">Choose a category</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= (int)$category['id'] ?>"
                        <?= $categoryId === (int)$category['id'] ? 'selected' : '' ?>>
                        <?= e($category['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Your post
            <textarea name="content" rows="12" required minlength="20" maxlength="20000"
                      placeholder="Add the context people need to join in…"><?= e($content) ?></textarea>
            <small>Plain text. Links and scripts are shown as text for safety.</small>
        </label>
        <label class="upload-field">Optional image attachment
            <input type="file" name="attachment" accept="image/png,image/jpeg,image/webp">
            <small>JPG, PNG, or WebP · maximum 5 MB</small>
        </label>
        <div class="form-actions">
            <a class="button button-quiet" href="<?= e(url('discussions.php')) ?>">Cancel</a>
            <button class="button" type="submit">Publish discussion <span aria-hidden="true">→</span></button>
        </div>
    </form>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
