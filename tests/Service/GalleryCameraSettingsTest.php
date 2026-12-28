<?php

declare(strict_types=1);

namespace Tests\Service;

use App\Service\GalleryCameraSettings;
use PHPUnit\Framework\TestCase;

/**
 * Règles communes à la page de contrôle (sleepTime ramené aux bornes) et au connecteur MCP (refus).
 */
final class GalleryCameraSettingsTest extends TestCase
{
    public function testPageKeepsClampingSleepTimeAndRefusingOtherValues(): void
    {
        self::assertSame('10', GalleryCameraSettings::normalizeForPage('sleepTime', '3'));
        self::assertSame('10', GalleryCameraSettings::normalizeForPage('sleepTime', 'abc'));
        self::assertSame('86400', GalleryCameraSettings::normalizeForPage('sleepTime', '999999'));
        self::assertSame('600', GalleryCameraSettings::normalizeForPage('sleepTime', '600'));
        self::assertSame('auto', GalleryCameraSettings::normalizeForPage('wbMode', ''));
        self::assertSame('0', GalleryCameraSettings::normalizeForPage('wbMode', '0'));
        self::assertNull(GalleryCameraSettings::normalizeForPage('aeLevel', '3'));
        // La page règle une heure à la fois : la paire n'y est pas vérifiée.
        self::assertSame('20', GalleryCameraSettings::normalizeForPage('photoStartHour', '20'));
    }

    public function testValidateAcceptsAutoAndBounds(): void
    {
        self::assertSame(
            ['aeLevel' => '-2', 'wbMode' => '0', 'contrast' => 'auto', 'sleepTime' => '86400'],
            GalleryCameraSettings::validate(['aeLevel' => -2, 'wbMode' => 0, 'contrast' => 'auto', 'sleepTime' => 86400], [])
        );
        self::assertSame(['photoStartHour' => '0', 'photoEndHour' => '24'], GalleryCameraSettings::validate(['photoStartHour' => 0, 'photoEndHour' => 24], []));
        self::assertSame(['photoStartHour' => 'auto', 'photoEndHour' => 'auto'], GalleryCameraSettings::validate(['photoStartHour' => 'auto', 'photoEndHour' => 'auto'], ['photoStartHour' => '8', 'photoEndHour' => '18']));
    }

    public function testHoursUseTheStoredValueOfTheOtherOne(): void
    {
        $stored = ['photoStartHour' => '8', 'photoEndHour' => '18'];
        self::assertSame(['photoEndHour' => '12'], GalleryCameraSettings::validate(['photoEndHour' => 12], $stored));
        $this->assertRefused(['photoEndHour' => 8], $stored, 'avant');
        $this->assertRefused(['photoStartHour' => 18], $stored, 'avant');
        $this->assertRefused(['photoStartHour' => 'auto'], $stored, 'vont ensemble');
        $this->assertRefused(['photoStartHour' => 8], ['photoStartHour' => 'auto', 'photoEndHour' => 'auto'], 'vont ensemble');
        $this->assertRefused(['photoStartHour' => 8], [], 'vont ensemble');
        // Une paire incohérente déjà en base ne bloque pas un réglage sans rapport.
        self::assertSame(['aeLevel' => '1'], GalleryCameraSettings::validate(['aeLevel' => 1], ['photoStartHour' => '20', 'photoEndHour' => '5']));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function refusedValues(): iterable
    {
        yield 'rien' => [[], 'au moins un réglage'];
        yield 'veille trop courte' => [['sleepTime' => 9], 'entre 10 et 86400'];
        yield 'veille trop longue' => [['sleepTime' => 86401], 'entre 10 et 86400'];
        yield 'veille auto' => [['sleepTime' => 'auto'], 'entre 10 et 86400'];
        yield 'exposition' => [['aeLevel' => 3], 'de -2 à 2'];
        yield 'balance' => [['wbMode' => 5], 'de 0 à 4'];
        yield 'vide' => [['wbMode' => ''], 'de 0 à 4'];
        yield 'booléen' => [['brightness' => true], 'de -2 à 2'];
        yield 'réveil forcé' => [['forceWakeUp' => 1], 'pas modifiable'];
        yield 'remise à zéro' => [['resetMode' => 1], 'pas modifiable'];
        yield 'adresse' => [['mail' => 'x'], 'pas modifiable'];
    }

    /**
     * @dataProvider refusedValues
     * @param array<string, mixed> $requested
     */
    public function testValidateRefuses(array $requested, string $expected): void
    {
        $this->assertRefused($requested, [], $expected);
    }

    /**
     * @param array<string, mixed>  $requested
     * @param array<string, string> $stored
     */
    private function assertRefused(array $requested, array $stored, string $expected): void
    {
        try {
            GalleryCameraSettings::validate($requested, $stored);
            self::fail('accepté : ' . json_encode($requested));
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString($expected, $e->getMessage());
        }
    }
}
