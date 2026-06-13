<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class PageDedieeTest extends TestCase
{
    private int $idOuvert;
    private int $idFerme;
    private ?string $metaOrig;

    protected function setUp(): void
    {
        include_spip('base/abstract_sql');
        include_spip('inc/meta');
        $this->metaOrig = $GLOBALS['meta']['forums_publics'] ?? null;
        ecrire_meta('forums_publics', 'non');
        $GLOBALS['meta']['forums_publics'] = 'non';
        $this->idOuvert = (int) sql_insertq('spip_articles', [
            'titre' => 'AAF page ouvert', 'statut' => 'publie', 'accepter_forum' => 'pos',
            'date' => date('Y-m-d H:i:s'),
        ]);
        $this->idFerme = (int) sql_insertq('spip_articles', [
            'titre' => 'AAF page ferme', 'statut' => 'publie', 'accepter_forum' => 'non',
            'date' => date('Y-m-d H:i:s'),
        ]);
    }

    protected function tearDown(): void
    {
        sql_delete('spip_articles', sql_in('id_article', [$this->idOuvert, $this->idFerme]));
        if ($this->metaOrig === null) {
            effacer_meta('forums_publics');
            unset($GLOBALS['meta']['forums_publics']);
        } else {
            ecrire_meta('forums_publics', $this->metaOrig);
            $GLOBALS['meta']['forums_publics'] = $this->metaOrig;
        }
    }

    public function testPageNeListeQueLesOuverts(): void
    {
        $html = recuperer_fond('prive/squelettes/contenu/articles_avec_forum', []);

        $this->assertStringContainsString('AAF page ouvert', $html);
        $this->assertStringNotContainsString('AAF page ferme', $html,
            'L\'article à forum fermé ne doit pas apparaître');
    }
}
