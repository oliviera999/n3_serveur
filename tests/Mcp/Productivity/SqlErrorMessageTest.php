<?php

declare(strict_types=1);

namespace Tests\Mcp\Productivity;

use App\Mcp\Sql\SqlErrorMessage;
use PHPUnit\Framework\TestCase;

/**
 * Messages d'erreur SQL montrés par iot_sql_select : utiles pour corriger la requête, sans donnée.
 * Textes relevés sur MariaDB 10.11 et MySQL 8.
 */
final class SqlErrorMessageTest extends TestCase
{
    private static function describe(int $code, string $detail, string $driver = 'mysql'): string
    {
        $e = new \PDOException('SQLSTATE[HY000]: General error: ' . $code . ' ' . $detail);
        $e->errorInfo = ['HY000', $code, $detail];

        return SqlErrorMessage::describe($e, $driver);
    }

    public function testNamesOfTheQueryStayReadable(): void
    {
        self::assertSame(
            "Erreur SQL 1054 : Unknown column 'nope' in 'SELECT' — Colonne inconnue : voir iot_db_schema.",
            self::describe(1054, "Unknown column 'nope' in 'SELECT'")
        );
        self::assertStringContainsString('Délai dépassé', self::describe(1969, 'Query execution was interrupted (max_statement_time exceeded)'));
        self::assertStringContainsString('READ ONLY', self::describe(1792, 'Cannot execute statement in a READ ONLY transaction'));
        self::assertSame('Erreur SQL 1 : no such column: nope', self::describe(1, 'no such column: nope', 'sqlite'));
    }

    public function testDatabaseNameIsRemoved(): void
    {
        $e = new \PDOException('x');
        $e->errorInfo = ['42S22', 1055, "'compte_iot.u.name' isn't in GROUP BY"];
        self::assertStringNotContainsString('compte_iot', SqlErrorMessage::describe($e, 'mysql', 'compte_iot'));
        $e->errorInfo = ['42000', 1142, 'SELECT command denied for table `compte_iot`.`n3_users`'];
        self::assertStringContainsString('table `n3_users`', SqlErrorMessage::describe($e, 'mysql', 'compte_iot'));
    }

    public function testSyntaxErrorKeepsThePositionWithoutTheLiterals(): void
    {
        $prefix = 'You have an error in your SQL syntax; check the manual that corresponds to your MariaDB server version for the right syntax to use near ';
        $text = self::describe(1064, $prefix . "'FRM u WHERE email='eleve.dupont@example.test' AND x=\"MotDePasse12\" AND y='coup' at line 2");
        self::assertStringContainsString('FRM u WHERE email=', $text);
        self::assertStringContainsString('at line 2', $text);
        foreach (['dupont', 'example', 'MotDePasse12', 'coup'] as $leak) {
            self::assertStringNotContainsString($leak, $text);
        }
    }

    /**
     * @return iterable<string, array{int, string, list<string>}>
     */
    public static function leakingMessages(): iterable
    {
        yield 'valeur lue par XPATH' => [1105, "XPATH syntax error: '~eleve.dupont@example.test'", ['dupont', '~']];
        yield 'valeur lue coupée' => [1105, "XPATH syntax error: '~O'Brien.secret@exa'", ['Brien', 'secret', '@exa']];
        yield 'valeur coupée sans guillemet fermant' => [1105, "XPATH syntax error: '~MotDePasse12", ['MotDePasse12']];
        yield 'expression coupée' => [1690, "BIGINT value is out of range in '(1 + <cache>('Jean Dupont, 12 rue X", ['Dupont', 'rue']];
        yield 'conversion' => [1292, "Truncated incorrect DOUBLE value: 'MotDePasse12'", ['MotDePasse12']];
        yield 'compte de la base' => [1142, "SELECT command denied to user 'n3_ro'@'10.1.2.3' for table `n3`.`secret`", ['n3_ro', '10.1.2.3']];
        yield 'doublon' => [1062, "Duplicate entry 'eleve.dupont@example.test-1' for key 'group_key'", ['dupont']];
        yield 'fichier' => [29, "File '/home/compte/iot/var/x.txt' not found (Errcode: 13)", ['/home', 'compte']];
        yield 'fichier sans guillemets' => [3, 'Error writing file /tmp/mysql/ab12.MYD (Errcode: 28)', ['/tmp', 'ab12']];
        yield 'adresse dans un nom' => [1054, "Unknown column 'eleve.dupont@example.test' in 'WHERE'", ['dupont', '@example']];
        yield 'adresse coupée dans un nom' => [1054, "Unknown column 'eleve.dupont@exa' in 'WHERE'", ['dupont', '@exa']];
        yield 'jeton' => [1054, "Unknown column 'ghp_abcdefghijklmnopqrstuvwxyz0123456789' in 'WHERE'", ['ghp_', 'abcdefgh']];
    }

    /**
     * @dataProvider leakingMessages
     * @param list<string> $leaks
     */
    public function testValuesAccountsPathsAndAddressesAreMasked(int $code, string $detail, array $leaks): void
    {
        $text = self::describe($code, $detail);
        self::assertStringStartsWith('Erreur SQL ' . $code . ' : ', $text);
        foreach ($leaks as $leak) {
            self::assertStringNotContainsString($leak, $text);
        }
    }

    public function testLengthIsBounded(): void
    {
        self::assertLessThan(400, mb_strlen(self::describe(1054, "Unknown column '" . str_repeat('é', 2000) . "' in 'SELECT'")));
    }
}
