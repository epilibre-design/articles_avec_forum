<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/inc/articles_avec_forum.php';

final class LibelleModerationTest extends TestCase
{
    public function testCodesConnus(): void
    {
        $this->assertSame('articles_avec_forum:moderation_pos', articles_avec_forum_libelle_moderation('pos'));
        $this->assertSame('articles_avec_forum:moderation_pri', articles_avec_forum_libelle_moderation('pri'));
        $this->assertSame('articles_avec_forum:moderation_abo', articles_avec_forum_libelle_moderation('abo'));
        $this->assertSame('articles_avec_forum:moderation_non', articles_avec_forum_libelle_moderation('non'));
    }

    public function testCodeInconnuFallback(): void
    {
        $this->assertSame('articles_avec_forum:moderation_inconnu', articles_avec_forum_libelle_moderation('xyz'));
        $this->assertSame('articles_avec_forum:moderation_inconnu', articles_avec_forum_libelle_moderation(''));
    }
}
