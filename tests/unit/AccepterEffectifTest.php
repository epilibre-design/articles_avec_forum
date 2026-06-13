<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/inc/articles_avec_forum.php';

final class AccepterEffectifTest extends TestCase
{
    public function testChampArticlePrimeSurGlobal(): void
    {
        $this->assertSame('pos', articles_avec_forum_accepter_effectif('pos', 'non'));
    }

    public function testChampVideHeriteDuGlobal(): void
    {
        $this->assertSame('abo', articles_avec_forum_accepter_effectif('', 'abo'));
    }

    public function testChampNullHeriteDuGlobal(): void
    {
        $this->assertSame('pri', articles_avec_forum_accepter_effectif(null, 'pri'));
    }

    public function testTroncatureTroisCaracteres(): void
    {
        $this->assertSame('pos', articles_avec_forum_accepter_effectif('posteriori', null));
    }

    public function testToutVideRetourneChaineVide(): void
    {
        $this->assertSame('', articles_avec_forum_accepter_effectif('', ''));
        $this->assertSame('', articles_avec_forum_accepter_effectif(null, null));
    }
}
