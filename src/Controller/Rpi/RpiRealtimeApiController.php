<?php

declare(strict_types=1);

namespace App\Controller\Rpi;

use App\Controller\AbstractRealtimeApiController;
use App\Service\Realtime\RpiRealtimeDataProvider;

/**
 * Contrôleur API temps réel du Raspberry Pi + BME280 (`/rpi[-test]/api/realtime/*`).
 * Famille « mesure seule » : outputs/state et alerts/active renvoient des listes vides.
 */
class RpiRealtimeApiController extends AbstractRealtimeApiController
{
    public function __construct(RpiRealtimeDataProvider $provider)
    {
        parent::__construct($provider);
    }
}
