<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/inc/articles_avec_forum.php';

final class ConditionSqlTest extends TestCase
{
    public function testGlobalOuvertIncluitLeVideHerite(): void
    {
        $this->assertSame(
            "accepter_forum != 'non'",
            articles_avec_forum_condition_sql('pos')
        );
    }

    public function testGlobalFermeNExigeQueLesExplicites(): void
    {
        $this->assertSame(
            "accepter_forum NOT IN ('', 'non')",
            articles_avec_forum_condition_sql('non')
        );
    }

    public function testGlobalAbsentTraiteCommeFerme(): void
    {
        $this->assertSame(
            "accepter_forum NOT IN ('', 'non')",
            articles_avec_forum_condition_sql('')
        );
    }
}
