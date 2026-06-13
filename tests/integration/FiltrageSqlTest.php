<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/inc/articles_avec_forum.php';

final class FiltrageSqlTest extends TestCase
{
    private array $ids = [];

    protected function setUp(): void
    {
        include_spip('base/abstract_sql');
        foreach (['pos', 'pri', 'abo', 'non', ''] as $valeur) {
            $this->ids[$valeur] = (int) sql_insertq('spip_articles', [
                'titre'          => 'AAF test ' . ($valeur ?: 'vide'),
                'statut'         => 'publie',
                'accepter_forum' => $valeur,
            ]);
        }
    }

    protected function tearDown(): void
    {
        if ($this->ids) {
            sql_delete('spip_articles', sql_in('id_article', array_map('intval', $this->ids)));
        }
    }

    private function selectionne(string $where): array
    {
        $rows = sql_allfetsel('id_article', 'spip_articles',
            [$where, sql_in('id_article', array_map('intval', $this->ids))]);
        return array_map('intval', array_column($rows, 'id_article'));
    }

    public function testBrancheGlobalOuvert(): void
    {
        $selection = $this->selectionne(articles_avec_forum_condition_sql('pos'));
        $this->assertContains($this->ids['pos'], $selection);
        $this->assertContains($this->ids['abo'], $selection);
        $this->assertContains($this->ids[''],  $selection, 'Le vide hérite du global ouvert');
        $this->assertNotContains($this->ids['non'], $selection);
    }

    public function testBrancheGlobalFerme(): void
    {
        $selection = $this->selectionne(articles_avec_forum_condition_sql('non'));
        $this->assertContains($this->ids['pos'], $selection);
        $this->assertContains($this->ids['pri'], $selection);
        $this->assertNotContains($this->ids[''],  $selection, 'Le vide est exclu si global fermé');
        $this->assertNotContains($this->ids['non'], $selection);
    }
}
