<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/inc/articles_avec_forum.php';

final class InjecterOngletTest extends TestCase
{
    private function fixture(): string
    {
        return file_get_contents(dirname(__DIR__) . '/fixtures/articles.html');
    }

    public function testOngletAjouteDansLeUl(): void
    {
        $html = articles_avec_forum_injecter_onglet(
            $this->fixture(),
            '?exec=articles_avec_forum',
            'Forum ouvert'
        );

        $this->assertStringContainsString('?exec=articles_avec_forum', $html);
        $this->assertStringContainsString('Forum ouvert', $html);
        $this->assertSame(3, substr_count($html, '<li'));
    }

    public function testIdempotent(): void
    {
        $once = articles_avec_forum_injecter_onglet($this->fixture(), '?exec=articles_avec_forum', 'Forum ouvert');
        $twice = articles_avec_forum_injecter_onglet($once, '?exec=articles_avec_forum', 'Forum ouvert');

        $this->assertSame($once, $twice, 'Double passage ne doit pas dupliquer l\'onglet');
    }

    public function testNoOpSiMotifAbsent(): void
    {
        $html = '<div>aucune barre d\'onglets ici</div>';
        $this->assertSame($html, articles_avec_forum_injecter_onglet($html, '?exec=x', 'X'));
    }

    public function testUrlMultiParametresEstEchappee(): void
    {
        // Une URL SPIP réelle contient des & qui doivent devenir &amp; en attribut.
        $url = '?exec=articles_avec_forum&statut=tous';
        $html = articles_avec_forum_injecter_onglet($this->fixture(), $url, 'Forum ouvert');

        $this->assertStringContainsString('href="?exec=articles_avec_forum&amp;statut=tous"', $html);
        $this->assertStringNotContainsString('href="?exec=articles_avec_forum&statut=tous"', $html);
    }

    public function testIdempotentAvecUrlMultiParametres(): void
    {
        $url = '?exec=articles_avec_forum&statut=tous';
        $once = articles_avec_forum_injecter_onglet($this->fixture(), $url, 'Forum ouvert');
        $twice = articles_avec_forum_injecter_onglet($once, $url, 'Forum ouvert');

        $this->assertSame($once, $twice, 'L\'idempotence doit tenir même avec une URL échappée');
        $this->assertSame(3, substr_count($twice, '<li'));
    }
}
