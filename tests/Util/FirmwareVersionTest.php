<?php

declare(strict_types=1);

namespace Tests\Util;

use App\Util\FirmwareVersion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FirmwareVersionTest extends TestCase
{
    /** @return iterable<string, array{?string, ?string, ?int}> */
    public static function cases(): iterable
    {
        yield 'mineur à deux chiffres' => ['15.9', '15.36', -1];
        yield '2.85 est plus récent que 2.9' => ['2.85', '2.9', 1];
        yield 'zéro de tête' => ['15.09', '15.9', 0];
        yield 'correctif absent = 0, comme les cartes' => ['4.67', '4.67.0', 0];
        yield 'correctif' => ['4.67.2', '4.67.10', -1];
        yield 'majeur' => ['3.0', '2.99', 1];
        yield 'suffixe ignoré' => ['2.85-dev', '2.85', 0];
        yield 'illisible' => ['inconnue', '2.85', null];
        yield 'une seule composante' => ['15', '15.36', null];
        yield 'absente' => [null, '15.36', null];
    }

    #[DataProvider('cases')]
    public function testComparesLikeTheBoards(?string $a, ?string $b, ?int $expected): void
    {
        self::assertSame($expected, FirmwareVersion::compare($a, $b));
    }
}
