<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\multilang\Contracts;

interface TranslatorInterface
{
    /**
     * @param array<string, string|int|float> $params
     */
    public function translate(string $key, ?string $locale = null, array $params = [], ?string $default = null): string;

    /**
     * Permite que outros plugins registrem traduções extras via hook (OCP).
     *
     * @param array<string, string> $entries
     */
    public function registerEntries(string $locale, array $entries): void;
}
