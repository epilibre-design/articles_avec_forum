<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class PluginActifTest extends TestCase
{
    public function testSpipEstBootstrappe(): void
    {
        $this->assertTrue(defined('_SPIP_TEST_INC'), 'Bootstrap SPIP non chargé');
        $this->assertTrue(defined('_ECRIRE_INC_VERSION'), 'SPIP core non initialisé');
    }

    public function testPluginEstActif(): void
    {
        include_spip('inc/plugin');
        $plugins = liste_plugin_actifs();
        $prefixes = array_map('strtolower', array_keys($plugins));
        $this->assertContains('articles_avec_forum', $prefixes, 'Le plugin n\'est pas actif');
    }

    public function testForumEstActif(): void
    {
        include_spip('inc/plugin');
        $plugins = liste_plugin_actifs();
        $prefixes = array_map('strtolower', array_keys($plugins));
        $this->assertContains('forum', $prefixes, 'La dépendance forum n\'est pas active');
    }
}
