<?php

namespace App\Services;

use App\Http\Controllers\Erp\ModuleController;

/**
 * Central registry for Phase 1 module navigation metadata.
 */
class ModuleRegistry
{
    /**
     * @return array<string, array{slug: string, title: string}>
     */
    public static function all(): array
    {
        $out = [];
        foreach (ModuleController::MODULES as $key => [$slug, $title]) {
            $out[$key] = compact('slug', 'title');
        }

        return $out;
    }

    public static function slugFor(string $moduleKey): ?string
    {
        return ModuleController::MODULES[$moduleKey][0] ?? null;
    }
}
