<?php

declare(strict_types=1);

namespace App\Repository;

/**
 * Colonne attendue absente : migration additive pas encore appliquée (CRON AutoMigrate /
 * outil MCP iot_migrate). L'appelant répond « migration en attente » plutôt qu'une 500.
 */
final class MissingColumnException extends \RuntimeException
{
}
