<?php

declare(strict_types=1);

namespace Tests\Service;

use App\Service\TemplateRenderer;
use PHPUnit\Framework\TestCase;

/**
 * Menu (6.69.0) : une seule entrée Raspberry ; les entrées propres à un Pi, encore actives en
 * base (`rpi-<device>`, créées avant la page à sélecteur), ne s'affichent plus.
 */
final class TemplateRendererNavTest extends TestCase
{
    public function testPerDeviceRaspberryEntriesAreRecognised(): void
    {
        self::assertTrue(TemplateRenderer::isPerDeviceRpiNavKey('rpi-raspn3-0765'));
        self::assertTrue(TemplateRenderer::isPerDeviceRpiNavKey('rpi-test-raspn3-0765'));
        self::assertFalse(TemplateRenderer::isPerDeviceRpiNavKey('rpi'));
        self::assertFalse(TemplateRenderer::isPerDeviceRpiNavKey('rpi-test'));
        self::assertFalse(TemplateRenderer::isPerDeviceRpiNavKey('rpi-control'));
        self::assertFalse(TemplateRenderer::isPerDeviceRpiNavKey('rpi-control-test'));
        self::assertFalse(TemplateRenderer::isPerDeviceRpiNavKey('aquaponie'));
    }
}
