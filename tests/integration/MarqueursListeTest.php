<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class MarqueursListeTest extends TestCase
{
    private int $idOuvert;
    private int $idFerme;
    private ?string $metaOrig;

    protected function setUp(): void
    {
        include_spip('base/abstract_sql');
        include_spip('inc/meta');
        $this->metaOrig = $GLOBALS['meta']['forums_publics'] ?? null;
        ecrire_meta('forums_publics', 'non'); // global fermé → explicites seuls
        $GLOBALS['meta']['forums_publics'] = 'non';
        $this->idOuvert = (int) sql_insertq('spip_articles', [
            'titre' => 'AAF ouvert', 'statut' => 'publie', 'accepter_forum' => 'pos',
            'date' => date('Y-m-d H:i:s'),
        ]);
        $this->idFerme = (int) sql_insertq('spip_articles', [
            'titre' => 'AAF ferme', 'statut' => 'publie', 'accepter_forum' => 'non',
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

    public function testMarqueurPresentPourOuvertSeulement(): void
    {
        $html = recuperer_fond('prive/objets/liste/articles', [
            'id_article' => [$this->idOuvert, $this->idFerme],
        ]);

        // Le marqueur doit être inséré DANS l'ancre titre de l'article OUVERT,
        // avant la fermeture </a> (Piste A). Motif tempéré (l'ancre réelle
        // contient <strong>…</strong>).
        $motifOuvert = '#<a[^>]*id_article=' . $this->idOuvert
            . '\b[^>]*>(?:(?!</a>).)*<span class="marqueur-forum-ouvert"(?:(?!</a>).)*</a>#s';
        $this->assertMatchesRegularExpression($motifOuvert, $html,
            'Le marqueur doit être interne à l\'ancre de l\'article ouvert');

        // Le marqueur ne doit JAMAIS apparaître dans l'ancre de l'article FERMÉ.
        $motifFerme = '#<a[^>]*id_article=' . $this->idFerme
            . '\b[^>]*>(?:(?!</a>).)*<span class="marqueur-forum-ouvert"(?:(?!</a>).)*</a>#s';
        $this->assertDoesNotMatchRegularExpression($motifFerme, $html,
            'Aucun marqueur ne doit apparaître dans l\'ancre de l\'article fermé');
    }
}
