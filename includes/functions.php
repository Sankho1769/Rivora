<?php
declare(strict_types=1);

function db(): PDO { global $pdo; if (!$pdo instanceof PDO) $pdo = require __DIR__ . '/../config/database.php'; return $pdo; }
function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function url(string $path = ''): string { return rtrim(base_url(), '/') . '/' . ltrim($path, '/'); }
function base_url(): string {
    $script = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    foreach (['/auth', '/posts', '/profile', '/admin', '/api', '/errors'] as $suffix) {
        if (str_ends_with($script, $suffix)) $script = substr($script, 0, -strlen($suffix));
    }
    return rtrim($script, '/');
}
function redirect(string $path): never {
    if (preg_match('/[\r\n]/', $path)) $path = 'index.php';
    $path = safe_return_path($path);
    header('Location: ' . url($path));
    exit;
}
function current_user(): ?array {
    static $user = false;
    if ($user !== false) return $user;
    if (empty($_SESSION['user_id'])) return $user = null;
    $statement = db()->prepare('SELECT id, full_name, username, email, avatar, bio, role, status, auth_version FROM users WHERE id = ? LIMIT 1');
    $statement->execute([(int)$_SESSION['user_id']]);
    $user = $statement->fetch() ?: null;
    if ($user && ($user['status'] !== 'active'
        || !\Rivora\Auth\AuthVersionPolicy::isCurrent($_SESSION['auth_version'] ?? null, (int)$user['auth_version']))) {
        $passwordChanged = \Rivora\Auth\AuthVersionPolicy::isCurrent(
            $_SESSION['auth_version'] ?? null,
            (int)$user['auth_version']
        ) === false;
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['flashes'][] = [
            'type' => 'info',
            'message' => $passwordChanged
                ? 'Your password changed. Please sign in again.'
                : 'Your account is no longer active. Please contact an administrator.',
        ];
        $user = null;
    }
    return $user;
}
function require_user(): array {
    $user = current_user();
    if (!$user) { $_SESSION['intended_url'] = $_SERVER['REQUEST_URI'] ?? url(); flash('info', 'Please sign in to continue.'); redirect('auth/login.php'); }
    return $user;
}
function require_admin(): array { $user = require_user(); if ($user['role'] !== 'admin') { http_response_code(403); require __DIR__ . '/../errors/403.php'; exit; } return $user; }
function csrf_token(): string { if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); return $_SESSION['csrf_token']; }
function csrf_field(): string { return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">'; }
function verify_csrf(): void {
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) { http_response_code(419); exit('Your session expired. Refresh the page and try again.'); }
}
function flash(?string $type = null, ?string $message = null): ?array {
    if ($message !== null) { $_SESSION['flashes'][] = ['type' => $type ?? 'info', 'message' => $message]; return null; }
    $items = $_SESSION['flashes'] ?? []; unset($_SESSION['flashes']); return $items;
}
function slugify(string $text): string { $text = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) ?: $text; $text = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $text) ?? ''); return trim($text, '-') ?: 'discussion'; }
function unique_slug(string $title, ?int $excludeId = null): string {
    $base = substr(slugify($title), 0, 150); $slug = $base; $n = 2;
    while (true) { $sql = 'SELECT id FROM discussions WHERE slug = ?' . ($excludeId ? ' AND id <> ?' : '') . ' LIMIT 1'; $st = db()->prepare($sql); $st->execute($excludeId ? [$slug, $excludeId] : [$slug]); if (!$st->fetch()) return $slug; $slug = $base . '-' . $n++; }
}
function time_ago(string $date): string {
    $seconds = max(0, time() - strtotime($date));
    if ($seconds < 60) return 'just now'; if ($seconds < 3600) return floor($seconds / 60) . ' min ago'; if ($seconds < 86400) return floor($seconds / 3600) . ' hr ago'; if ($seconds < 2592000) return floor($seconds / 86400) . ' days ago'; return date('M j, Y', strtotime($date));
}
function avatar_url(?string $avatar, ?string $name = null): string {
    if ($avatar && preg_match('~^uploads/avatars/[a-f0-9]{40}\.(?:jpg|png|webp)$~', $avatar) && is_file(__DIR__ . '/../' . $avatar)) return url($avatar);
    $num = (int)(crc32(strtolower((string)$name)) % 6) + 1;
    return url('Rivora-assets/avatars/avatar-0' . $num . '.png');
}
function get_categories(bool $activeOnly = true): array { $sql = 'SELECT * FROM categories' . ($activeOnly ? " WHERE status='active'" : '') . ' ORDER BY name'; return db()->query($sql)->fetchAll(); }
function category_by_id(int $id): ?array { $s = db()->prepare('SELECT * FROM categories WHERE id=? AND status=\'active\''); $s->execute([$id]); return $s->fetch() ?: null; }
function notify(int $userId, ?int $actorId, ?int $discussionId, string $type, string $message): void {
    if ($userId === $actorId) return;
    $s = db()->prepare('INSERT INTO notifications (user_id,actor_id,discussion_id,type,message) VALUES (?,?,?,?,?)'); $s->execute([$userId,$actorId,$discussionId,$type,$message]);
}
function audit(string $action, string $entity, ?int $entityId, array $details = []): void {
    $s = db()->prepare('INSERT INTO audit_logs (user_id,action,entity_type,entity_id,details) VALUES (?,?,?,?,?)');
    $s->execute([current_user()['id'] ?? null,$action,$entity,$entityId,json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
}
function excerpt(string $content, int $length = 190): string { $plain = trim(preg_replace('/\s+/u', ' ', strip_tags($content)) ?? ''); return mb_strlen($plain) > $length ? mb_substr($plain,0,$length-1) . '…' : $plain; }
function valid_id(mixed $value): int { $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]); return $id ? (int)$id : 0; }
function safe_return_path(?string $path, string $fallback = 'index.php'): string {
    if ($path === null) return $fallback;
    return \Rivora\Security\RedirectPolicy::localDestination($path, base_url(), $fallback);
}
function discussion_rows(array $options = []): array {
    $where = ["d.status='published'", 'd.deleted_at IS NULL', "u.status='active'", "c.status='active'"];
    $params = [];
    if (!empty($options['q'])) { $like = '%' . $options['q'] . '%'; $where[] = '(d.title LIKE ? OR d.content LIKE ? OR c.name LIKE ? OR u.username LIKE ? OR u.full_name LIKE ?)'; array_push($params,$like,$like,$like,$like,$like); }
    if (!empty($options['category'])) { $where[] = 'c.slug=?'; $params[] = $options['category']; }
    if (!empty($options['user_id'])) { $where[] = 'd.user_id=?'; $params[] = (int)$options['user_id']; }
    if (!empty($options['unanswered'])) $where[] = "NOT EXISTS (SELECT 1 FROM replies rr WHERE rr.discussion_id=d.id AND rr.deleted_at IS NULL)";
    if (isset($options['bookmark_user'])) { $where[] = 'EXISTS (SELECT 1 FROM bookmarks bx WHERE bx.discussion_id=d.id AND bx.user_id=?)'; $params[] = (int)$options['bookmark_user']; }
    if (isset($options['reply_user'])) { $where[] = 'EXISTS (SELECT 1 FROM replies rx WHERE rx.discussion_id=d.id AND rx.user_id=? AND rx.deleted_at IS NULL)'; $params[] = (int)$options['reply_user']; }
    $sort = match ($options['sort'] ?? 'latest') {
        'popular' => 'score DESC, d.created_at DESC',
        'trending' => 'recent_score DESC, score DESC, d.created_at DESC',
        'unanswered' => 'd.created_at DESC',
        default => 'd.is_pinned DESC, d.created_at DESC',
    };
    $viewerId = (int)($options['viewer_id'] ?? 0);
    $sql = 'SELECT d.id,d.user_id,d.category_id,d.title,d.slug,d.content,d.view_count,d.is_pinned,d.is_locked,d.created_at,d.updated_at,u.full_name,u.username,u.avatar,c.name AS category_name,c.slug AS category_slug,c.icon AS category_icon,COALESCE(r.reply_count,0) AS reply_count,COALESCE(votes.score,0) AS score,COALESCE(votes.my_vote,0) AS my_vote,COALESCE(b.id,0) AS is_bookmarked,COALESCE(votes.upvotes,0) AS upvotes,COALESCE(votes.downvotes,0) AS downvotes,COALESCE(r.recent_replies,0) AS recent_replies,(COALESCE(votes.recent_upvotes,0)+COALESCE(r.recent_replies,0)*2+COALESCE(d.view_count,0)*0.05) AS recent_score FROM discussions d JOIN users u ON u.id=d.user_id JOIN categories c ON c.id=d.category_id LEFT JOIN (SELECT discussion_id,COUNT(*) AS reply_count,SUM(created_at>=DATE_SUB(NOW(),INTERVAL 14 DAY)) AS recent_replies FROM replies WHERE deleted_at IS NULL GROUP BY discussion_id) r ON r.discussion_id=d.id LEFT JOIN (SELECT discussion_id,SUM(vote_type) AS score,SUM(vote_type=1) AS upvotes,SUM(vote_type=-1) AS downvotes,SUM(CASE WHEN vote_type=1 AND created_at>=DATE_SUB(NOW(),INTERVAL 14 DAY) THEN 1 ELSE 0 END) AS recent_upvotes,SUM(CASE WHEN user_id=' . $viewerId . ' THEN vote_type ELSE 0 END) AS my_vote FROM discussion_votes GROUP BY discussion_id) votes ON votes.discussion_id=d.id LEFT JOIN bookmarks b ON b.discussion_id=d.id AND b.user_id=' . $viewerId . ' WHERE ' . implode(' AND ',$where) . " ORDER BY {$sort}";
    if (isset($options['limit'])) { $sql .= ' LIMIT ? OFFSET ?'; $params[] = (int)$options['limit']; $params[] = (int)($options['offset'] ?? 0); }
    $s=db()->prepare($sql); $s->execute($params); return $s->fetchAll();
}
function discussion_count(array $options = []): int {
    $where=["d.status='published'",'d.deleted_at IS NULL',"u.status='active'","c.status='active'"]; $params=[];
    if (!empty($options['q'])) { $like='%'.$options['q'].'%'; $where[]='(d.title LIKE ? OR d.content LIKE ? OR c.name LIKE ? OR u.username LIKE ? OR u.full_name LIKE ?)'; array_push($params,$like,$like,$like,$like,$like); }
    if (!empty($options['category'])) {$where[]='c.slug=?';$params[]=$options['category'];}
    if (!empty($options['user_id'])) {$where[]='d.user_id=?';$params[]=(int)$options['user_id'];}
    if (!empty($options['unanswered'])) $where[]="NOT EXISTS (SELECT 1 FROM replies rr WHERE rr.discussion_id=d.id AND rr.deleted_at IS NULL)";
    if (isset($options['bookmark_user'])) {$where[]='EXISTS (SELECT 1 FROM bookmarks bx WHERE bx.discussion_id=d.id AND bx.user_id=?)';$params[]=(int)$options['bookmark_user'];}
    if (isset($options['reply_user'])) {$where[]='EXISTS (SELECT 1 FROM replies rx WHERE rx.discussion_id=d.id AND rx.user_id=? AND rx.deleted_at IS NULL)';$params[]=(int)$options['reply_user'];}
    $s=db()->prepare('SELECT COUNT(*) FROM discussions d JOIN users u ON u.id=d.user_id JOIN categories c ON c.id=d.category_id WHERE '.implode(' AND ',$where));$s->execute($params);return (int)$s->fetchColumn();
}
function render_discussion_row(array $d): void { ?>
<article class="discussion-row">
    <a class="row-avatar" href="<?= e(url('profile/index.php?u='.rawurlencode($d['username']))) ?>" aria-label="<?= e('View '.$d['full_name'].' profile') ?>"><img src="<?= e(avatar_url($d['avatar'],$d['full_name'])) ?>" alt=""></a>
    <div class="row-main"><div class="row-kicker"><a class="category-tag" href="<?= e(url('discussions.php?category='.rawurlencode($d['category_slug']))) ?>"><?= e($d['category_name']) ?></a><?php if ($d['is_pinned']): ?><span class="pin-label">Pinned</span><?php endif; ?><?php if ($d['is_locked']): ?><span class="pin-label">Locked</span><?php endif; ?></div>
        <h3><a href="<?= e(url('thread.php?slug='.rawurlencode($d['slug']))) ?>"><?= e($d['title']) ?></a></h3><p class="row-excerpt"><?= e(excerpt($d['content'])) ?></p>
        <div class="row-meta"><a href="<?= e(url('profile/index.php?u='.rawurlencode($d['username']))) ?>"><?= e($d['full_name']) ?></a><span>·</span><time datetime="<?= e($d['created_at']) ?>"><?= e(time_ago($d['created_at'])) ?></time><span>·</span><span><?= (int)$d['view_count'] ?> views</span></div>
    </div>
    <div class="row-stats"><span class="stat"><img src="<?= e(url('Rivora-assets/icons/ui/reply.svg')) ?>" alt=""><?= (int)$d['reply_count'] ?></span><span class="stat"><img src="<?= e(url('Rivora-assets/icons/ui/like.svg')) ?>" alt=""><?= (int)$d['score'] ?></span><button class="icon-button bookmark-button <?= $d['is_bookmarked'] ? 'is-active' : '' ?>" type="button" aria-label="<?= $d['is_bookmarked'] ? 'Remove bookmark' : 'Bookmark discussion' ?>" data-action="bookmark" data-id="<?= (int)$d['id'] ?>" <?= empty(current_user()) ? 'data-guest="1"' : '' ?>><img src="<?= e(url('Rivora-assets/icons/ui/bookmark.svg')) ?>" alt=""></button></div>
</article><?php }
