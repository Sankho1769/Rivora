<?php
$pageTitle = $pageTitle ?? 'Rivora — Good conversations begin here';
$user = current_user();
$flashes = flash();
$unreadCount = 0;
if ($user) {
    $notificationCount = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0');
    $notificationCount->execute([$user['id']]);
    $unreadCount = (int)$notificationCount->fetchColumn();
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#fff8ed">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <meta name="app-base" content="<?= e(base_url()) ?>">
    <title><?= e($pageTitle) ?></title>
    <link rel="icon" href="<?= e(url('Rivora-assets/brand/favicon.ico')) ?>">
    <link rel="stylesheet" href="<?= e(url('assets/css/rivora.css')) ?>">
    <script defer src="<?= e(url('assets/js/app.js')) ?>"></script>
</head>
<body>
<a class="skip-link" href="#main">Skip to content</a>
<header class="site-header">
    <div class="header-inner">
        <a class="brand" href="<?= e(url()) ?>"><img src="<?= e(url('Rivora-assets/brand/logo.svg')) ?>" alt="Rivora"></a>
        <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="main-nav">Menu</button>
        <nav id="main-nav" class="main-nav" aria-label="Main navigation">
            <a href="<?= e(url()) ?>">Home</a>
            <a href="<?= e(url('discussions.php')) ?>">Discussions</a>
            <a href="<?= e(url('members.php')) ?>">Members</a>
            <a href="<?= e(url('about.php')) ?>">About</a>
        </nav>
        <div class="header-actions">
            <a class="icon-button search-link" href="<?= e(url('discussions.php?focus=1')) ?>" aria-label="Search Rivora"><img src="<?= e(url('Rivora-assets/icons/ui/search.svg')) ?>" alt=""></a>
            <button class="theme-toggle icon-button" type="button" aria-label="Switch color theme"><img src="<?= e(url('Rivora-assets/icons/ui/moon.svg')) ?>" alt=""></button>
            <?php if ($user): ?>
                <a class="notification-link icon-button" href="<?= e(url('profile/notifications.php')) ?>" aria-label="Notifications<?= $unreadCount ? ' ('.$unreadCount.' unread)' : '' ?>">
                    <img src="<?= e(url('Rivora-assets/icons/ui/notification.svg')) ?>" alt="">
                    <?php if ($unreadCount): ?><span class="notification-dot"></span><?php endif; ?>
                </a>
                <details class="profile-menu">
                    <summary><img src="<?= e(avatar_url($user['avatar'],$user['full_name'])) ?>" alt=""><span><?= e($user['full_name']) ?></span></summary>
                    <div class="profile-dropdown">
                        <a href="<?= e(url('profile/index.php?u='.rawurlencode($user['username']))) ?>">My profile</a>
                        <a href="<?= e(url('profile/discussions.php')) ?>">My discussions</a>
                        <a href="<?= e(url('profile/bookmarks.php')) ?>">Bookmarks</a>
                        <?php if ($user['role'] === 'admin'): ?><a href="<?= e(url('admin/index.php')) ?>">Admin dashboard</a><?php endif; ?>
                        <form method="post" action="<?= e(url('auth/logout.php')) ?>"><?= csrf_field() ?><button type="submit">Sign out</button></form>
                    </div>
                </details>
            <?php else: ?>
                <a class="text-link" href="<?= e(url('auth/login.php')) ?>">Sign in</a>
                <a class="button button-small" href="<?= e(url('auth/register.php')) ?>">Join now</a>
            <?php endif; ?>
        </div>
    </div>
</header>
<?php if ($flashes): ?>
<div class="toast-stack" aria-live="polite">
    <?php foreach ($flashes as $item): ?><div class="toast toast-<?= e($item['type']) ?>"><?= e($item['message']) ?></div><?php endforeach; ?>
</div>
<?php endif; ?>
<main id="main">
