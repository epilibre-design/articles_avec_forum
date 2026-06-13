<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class PaquetTest extends TestCase
{
    private function paquetXml(): SimpleXMLElement
    {
        $xml = simplexml_load_file(dirname(__DIR__, 2) . '/paquet.xml');
        $this->assertNotFalse($xml, 'paquet.xml doit être un XML valide');

        return $xml;
    }

    public function testPaquetXmlEstValide(): void
    {
        $this->assertSame('articles_avec_forum', (string) $this->paquetXml()['prefix']);
    }

    public function testPaquetDeclareNecessiteForum(): void
    {
        $noms = [];
        foreach ($this->paquetXml()->necessite as $n) {
            $noms[] = (string) $n['nom'];
        }
        $this->assertContains('forum', $noms, 'Le plugin doit dépendre de forum');
    }
}
