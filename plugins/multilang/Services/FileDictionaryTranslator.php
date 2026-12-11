<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\multilang\Services;

use DomainSystem\Plugins\multilang\Contracts\TranslatorInterface;

/**
 * Tradutor de dicionários locais PHP (0 ms, sem chamadas externas) com extensibilidade OCP.
 */
final class FileDictionaryTranslator implements TranslatorInterface
{
    /** @var array<string, array<string, string>> */
    private array $dictionaries = [];

    public function __construct(
        private readonly string $langDir,
        private readonly string $fallbackLocale = 'pt-BR'
    ) {
    }

    public function translate(string $key, ?string $locale = null, array $params = [], ?string $default = null): string
    {
        $targetLocale = $locale ?: $this->fallbackLocale;
        $dict = $this->loadDictionary($targetLocale);

        $value = $dict[$key] ?? null;
        if ($value === null && $targetLocale !== $this->fallbackLocale) {
            $fallback = $this->loadDictionary($this->fallbackLocale);
            $value = $fallback[$key] ?? null;
        }
        $result = $value ?? ($default ?? $key);

        if ($params !== []) {
            $replace = [];
            foreach ($params as $pKey => $pVal) {
                $replace[':' . $pKey] = (string)$pVal;
            }
            $result = strtr($result, $replace);
        }

        return $result;
    }

    public function registerEntries(string $locale, array $entries): void
    {
        $dict = $this->loadDictionary($locale);
        foreach ($entries as $k => $v) {
            $dict[(string)$k] = (string)$v;
        }
        $this->dictionaries[$locale] = $dict;
    }

    /**
     * @return array<string, string>
     */
    private function loadDictionary(string $locale): array
    {
        if (isset($this->dictionaries[$locale])) {
            return $this->dictionaries[$locale];
        }

        $safeLocale = preg_replace('/[^a-zA-Z0-9_-]/', '', $locale) ?? 'pt-BR';
        $file = rtrim($this->langDir, '/\\') . DIRECTORY_SEPARATOR . $safeLocale . '.php';
        if (is_file($file)) {
            $loaded = require $file;
            if (is_array($loaded)) {
                $this->dictionaries[$locale] = $loaded;
                return $this->dictionaries[$locale];
            }
        }

        $this->dictionaries[$locale] = [];
        return [];
    }
}
