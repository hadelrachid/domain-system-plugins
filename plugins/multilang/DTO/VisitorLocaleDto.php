<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\multilang\DTO;

/**
 * Value Object imutável que representa o contexto de idioma, país e moeda resolvido para a requisição.
 */
final class VisitorLocaleDto
{
    public function __construct(
        public readonly string $locale,      // ex: pt-BR, es-ES, en-US
        public readonly string $language,    // ex: pt, es, en
        public readonly string $countryCode, // ex: BR, ES, US
        public readonly string $currency,    // ex: BRL, EUR, USD, GBP
        public readonly string $source = 'default' // cookie | query | header_country | accept_language | store_fixed | default
    ) {
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return [
            'locale'       => $this->locale,
            'language'     => $this->language,
            'country_code' => $this->countryCode,
            'currency'     => $this->currency,
            'source'       => $this->source,
        ];
    }
}
