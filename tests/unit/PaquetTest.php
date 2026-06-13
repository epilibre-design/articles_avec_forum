<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class PaquetTest extends TestCase
{
    public function testPaquetXmlEstValide(): void
    {
        $xml = simplexml_load_file(dirname(__DIR__, 2) . '/paquet.xml');
        $this->assertNotFalse($xml, 'paquet.xml doit être un XML valide');
        $this->assertSame('articles_avec_forum', (string) $xml['prefix']);
    }

    public function testPaquetDeclareNecessiteForum(): void
    {
        $xml = simplexml_load_file(dirname(__DIR__, 2) . '/paquet.xml');
        $ids = [];
        foreach ($xml->necessite as $n) {
            $ids[] = (string) $n['id'];
        }
        $this->assertContains('forum', $ids, 'Le plugin doit dépendre de forum');
    }
}
