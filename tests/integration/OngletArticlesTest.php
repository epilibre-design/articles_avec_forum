<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class OngletArticlesTest extends TestCase
{
    public function testOngletInjecteSurPageArticles(): void
    {
        $html = recuperer_fond('prive/squelettes/contenu/articles', []);

        $this->assertStringContainsString('exec=articles_avec_forum', $html,
            'L\'onglet doit pointer vers la page dédiée');
    }
}
