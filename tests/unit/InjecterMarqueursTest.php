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

    public function testMarqueurInsereDansLAncreEtNonApres(): void
    {
        // Piste A : le marqueur est un enfant *inline* de l'ancre (avant </a>),
        // sinon il retombe sous le titre quand l'ancre est en display:block.
        $html = articles_avec_forum_injecter_marqueurs($this->fixture(), [12 => 'A posteriori']);

        $this->assertStringContainsString(
            'Article ouvert douze</strong><span class="marqueur-forum-ouvert" title="A posteriori">',
            $html,
            'Le marqueur doit suivre le titre, à l\'intérieur de l\'ancre'
        );
        // …et il se referme avant la fermeture de l'ancre.
        $this->assertStringContainsString('</span></a>', $html);
        $this->assertStringNotContainsString('</a><span class="marqueur-forum-ouvert"', $html);
    }

    public function testIconeSvgAutonomeEmbarquee(): void
    {
        // Piste B : l'icône est un SVG inline (currentColor) → visible même si
        // le CSS du plugin n'est pas chargé / est servi en cache.
        $html = articles_avec_forum_injecter_marqueurs($this->fixture(), [12 => 'A posteriori']);

        $this->assertStringContainsString('title="A posteriori"><svg', $html);
        $this->assertStringContainsString('fill="currentColor"', $html);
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
        // Chaque marqueur est inséré dans l'ancre titre de sa propre ligne,
        // juste après le titre et avant la fermeture </a>.
        $this->assertStringContainsString('Article ouvert douze</strong><span class="marqueur-forum-ouvert" title="A posteriori"><svg', $html);
        $this->assertStringContainsString('Article fermé trente-quatre</strong><span class="marqueur-forum-ouvert" title="A priori"><svg', $html);
        // Les deux marqueurs sont bien internes aux ancres (… </span></a>).
        $this->assertSame(2, substr_count($html, '</span></a>'));
    }
}
