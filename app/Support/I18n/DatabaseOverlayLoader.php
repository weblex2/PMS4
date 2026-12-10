<?php

namespace App\Support\I18n;

use Illuminate\Contracts\Translation\Loader;
use Illuminate\Support\Arr;

/**
 * Dekorator um den FileLoader: Dateiwerte bleiben Ausgangsstand, DB-Overrides gewinnen.
 */
class DatabaseOverlayLoader implements Loader
{
    public function __construct(private Loader $inner, private TranslationOverrides $overrides) {}

    public function load($locale, $group, $namespace = null)
    {
        $lines = $this->inner->load($locale, $group, $namespace);
        $overrides = $this->overrides->forLocale((string) $locale)[$namespace ?? '*'][$group] ?? [];

        if ($overrides === []) {
            return $lines;
        }

        // JSON-Schlüssel sind Sätze mit Punkten: flach übernehmen.
        if ($group === '*' && $namespace === '*') {
            return array_merge($lines, $overrides);
        }

        return array_replace_recursive($lines, Arr::undot($overrides));
    }

    public function addNamespace($namespace, $hint)
    {
        $this->inner->addNamespace($namespace, $hint);
    }

    public function addJsonPath($path)
    {
        $this->inner->addJsonPath($path);
    }

    public function namespaces()
    {
        return $this->inner->namespaces();
    }

    /** addPath(), paths(), jsonPaths() des FileLoaders. */
    public function __call($method, $parameters)
    {
        return $this->inner->{$method}(...$parameters);
    }
}
