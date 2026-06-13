<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/inc/articles_avec_forum.php';

final class EstOuvertTest extends TestCase
{
    /** Ouvert ⟺ valeur effective ∉ {'', 'non'}. */
    public static function casDOuverture(): array
    {
        return [
            'pos explicite'         => ['pos', 'non', true],
            'pri explicite'         => ['pri', 'non', true],
            'abo explicite'         => ['abo', 'non', true],
            'non explicite'         => ['non', 'pos', false],
            'vide + global ouvert'  => ['',    'pos', true],
            'vide + global non'     => ['',    'non', false],
            'vide + global vide'    => ['',    '',    false],
            'null + global ouvert'  => [null,  'abo', true],
        ];
    }

    #[DataProvider('casDOuverture')]
    public function testEstOuvert(?string $champ, ?string $global, bool $attendu): void
    {
        $this->assertSame($attendu, articles_avec_forum_est_ouvert($champ, $global));
    }
}
