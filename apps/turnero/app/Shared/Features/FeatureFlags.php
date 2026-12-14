<?php

namespace App\Shared\Features;

use Illuminate\Contracts\Config\Repository;

/**
 * Único punto de lectura de las banderas de sede.
 */
final class FeatureFlags
{
    public function __construct(private readonly Repository $config) {}

    public function enabled(Feature $feature): bool
    {
        return (bool) $this->config->get("turnero.features.{$feature->value}", false);
    }

    /**
     * Estado de todas las banderas, para exponerlo al frontend (F3-02).
     *
     * @return array<string, bool>
     */
    public function all(): array
    {
        $flags = [];

        foreach (Feature::cases() as $feature) {
            $flags[$feature->value] = $this->enabled($feature);
        }

        return $flags;
    }
}
