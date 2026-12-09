<?php

declare(strict_types=1);

namespace Rivora\Tests\Unit;

require_once __DIR__ . '/../../includes/functions.php';

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class AvatarUrlTest extends TestCase
{
    #[DataProvider('supportedExtensions')]
    public function testReturnsThePublicPathForStoredAvatarUploads(string $extension): void
    {
        $filename = bin2hex(random_bytes(20)) . '.' . $extension;
        $relativePath = 'uploads/avatars/' . $filename;
        $absolutePath = __DIR__ . '/../../' . $relativePath;
        $_SERVER['SCRIPT_NAME'] = '/profile/index.php';
        file_put_contents($absolutePath, 'temporary upload fixture');

        try {
            self::assertSame('/' . $relativePath, avatar_url($relativePath, 'Test Member'));
        } finally {
            unlink($absolutePath);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function supportedExtensions(): iterable
    {
        yield 'JPEG' => ['jpg'];
        yield 'PNG' => ['png'];
        yield 'WebP' => ['webp'];
    }

    public function testRejectsTraversalAndUnapprovedExtensions(): void
    {
        $_SERVER['SCRIPT_NAME'] = '/profile/index.php';
        $fallback = avatar_url(null, 'A');

        self::assertSame($fallback, avatar_url('uploads/avatars/../../config/local.php', 'A'));
        self::assertSame($fallback, avatar_url('uploads/avatars/' . str_repeat('a', 40) . '.svg', 'A'));
    }
}
