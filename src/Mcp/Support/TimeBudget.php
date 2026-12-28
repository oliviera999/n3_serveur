<?php

declare(strict_types=1);

namespace App\Mcp\Support;

/**
 * Budget de temps d'un traitement long (hébergement mutualisé) : l'appelant s'arrête de lui-même et
 * rend un résultat partiel signalé, plutôt que d'être coupé par `max_execution_time`.
 */
final class TimeBudget
{
    public const DEFAULT_SECONDS = 20.0;

    private float $startedAt;

    /**
     * @param (\Closure(): float)|null $clock secondes ; horloge monotone par défaut (injectée par les tests)
     */
    public function __construct(private float $seconds = self::DEFAULT_SECONDS, private ?\Closure $clock = null)
    {
        $this->startedAt = $this->now();
    }

    /** Même budget, compté à partir de maintenant. */
    public function start(): self
    {
        return new self($this->seconds, $this->clock);
    }

    public function isSpent(): bool
    {
        return $this->now() - $this->startedAt >= $this->seconds;
    }

    private function now(): float
    {
        return $this->clock !== null ? ($this->clock)() : hrtime(true) / 1e9;
    }
}
