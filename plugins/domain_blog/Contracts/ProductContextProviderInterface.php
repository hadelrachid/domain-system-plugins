<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Contracts;

/**
 * Contrato desacoplado (DIP) para extrair metadados reais de um produto
 * (título, preços, galeria, descrição, prazo) a partir de uma URL ou slug.
 */
interface ProductContextProviderInterface
{
    /**
     * @return ?array{
     *   title: string,
     *   slug: string,
     *   product_url: string,
     *   price_brl: float,
     *   was_price_brl: float,
     *   category: string,
     *   description: string,
     *   main_image: string,
     *   images: list<string>,
     *   variants: list<array<string, mixed>>,
     *   delivery_estimate: string,
     *   rating: float,
     *   orders_count: int,
     *   badge: string,
     *   source: string
     * }
     */
    public function extract(string $rawUrl): ?array;
}
