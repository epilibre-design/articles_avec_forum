<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/inc/articles_avec_forum.php';

final class InjecterMarqueursTest extends TestCase
{
    private function fixture(): string
    {
        return file_get_contents(dirname(__DIR__) . '/fixtures/liste_articles.html');
    }

    public function testMarqueurSurLesLignesOuvertesSeulement(): void
    {
        $html = articles_avec_forum_injecter_marqueurs(
            $this->fixture(),
            [12 => 'A posteriori'] // seul l'article 12 est ouvert
        );

        $this->assertSame(1, substr_count($html, 'marqueur-forum-ouvert'));
        $this->assertStringContainsString('title="A posteriori"', $html);
        // La ligne fermée reste intacte, sans marqueur.
        $this->assertStringContainsString('Article fermé trente-quatre</strong></a>', $html);
    }

    public function testNoOpSiAucunOuvert(): void
    {
        $html = $this->fixture();
        $this->assertSame($html, articles_avec_forum_injecter_marqueurs($html, []));
    }

    public function testIdempotent(): void
    {
        $once = articles_avec_forum_injecter_marqueurs($this->fixture(), [12 => 'A posteriori']);
        $twice = articles_avec_forum_injecter_marqueurs($once, [12 => 'A posteriori']);

        $this->assertSame($once, $twice, 'Double passage ne doit pas dupliquer le marqueur');
    }

    public function testPlusieursOuvertsChacunSonLibelle(): void
    {
        $html = articles_avec_forum_injecter_marqueurs(
            $this->fixture(),
            [12 => 'A posteriori', 34 => 'A priori']
        );

        $this->assertSame(2, substr_count($html, 'marqueur-forum-ouvert'));
        $this->assertStringContainsString('title="A posteriori"', $html);
        $this->assertStringContainsString('title="A priori"', $html);
        // Chaque marqueur suit immédiatement l'ancre titre de sa propre ligne.
        $this->assertStringContainsString('Article ouvert douze</strong></a><span class="marqueur-forum-ouvert" title="A posteriori"></span>', $html);
        $this->assertStringContainsString('Article fermé trente-quatre</strong></a><span class="marqueur-forum-ouvert" title="A priori"></span>', $html);
    }
}
