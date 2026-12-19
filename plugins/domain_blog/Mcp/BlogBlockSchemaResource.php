<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Mcp;

use DomainSystem\Plugins\domain_blog\Contracts\BlogPromptKitBuilderInterface;
use DomainSystem\Plugins\domain_mcp\Contracts\McpResourceInterface;
use DomainSystem\Plugins\domain_mcp\DTO\McpAuthContext;

/**
 * Resource MCP que expõe a especificação formal dos 11 blocos do DomainBlog (`domain_blog.blueprint.v1`).
 */
final class BlogBlockSchemaResource implements McpResourceInterface
{
    public const URI = 'domainsystem://blog/block-schema';

    public function __construct(
        private readonly BlogPromptKitBuilderInterface $promptKitBuilder
    ) {
    }

    public function getUri(): string
    {
        return self::URI;
    }

    public function getName(): string
    {
        return 'DomainBlog Block Schema (v1)';
    }

    public function getDescription(): string
    {
        return 'Especificação oficial domain_blog.blueprint.v1 contendo os 11 tipos de blocos aceitos pelo DomainBlog.';
    }

    public function getMimeType(): string
    {
        return 'application/json';
    }

    public function getRequiredScope(): string
    {
        return 'blog:read';
    }

    public function matchesUri(string $uri): bool
    {
        return trim($uri) === self::URI;
    }

    public function read(string $uri, McpAuthContext $context): string
    {
        $schema = [
            'schema'            => 'domain_blog.blueprint.v1',
            'supported_blocks'  => [
                'heading'        => ['level' => '2|3', 'text' => 'string'],
                'paragraph'      => ['text' => 'string'],
                'divider'        => [],
                'image'          => ['url' => 'https://... ou /...', 'alt' => 'string', 'caption' => 'string'],
                'image_carousel' => ['items' => [['url' => 'string', 'alt' => 'string', 'title' => 'string']]],
                'video'          => ['url' => 'YouTube/Vimeo URL', 'caption' => 'string'],
                'table'          => ['headers' => ['string'], 'rows' => [['string']]],
                'product_offer'   => ['title' => 'string', 'price' => 'float', 'old_price' => 'float', 'image_url' => 'string', 'cta_text' => 'string', 'product_url' => 'string', 'badge' => 'string'],
                'affiliate_offer' => ['title' => 'string', 'affiliate_url' => 'https://...', 'partner_name' => 'AliExpress|Amazon|Mercado Livre|Shopee|Hotmart|Eduzz|Monetizze|Kiwify|...', 'image_url' => 'string', 'badge' => 'string', 'price_label' => 'string', 'cta_label' => 'string', 'disclosure' => 'string'],
                'review_verdict'  => ['title' => 'string', 'score' => '0..10', 'badge' => 'string', 'summary' => 'string', 'criteria' => [['label' => 'string', 'score' => '0..10']]],
                'comparison_grid' => ['title' => 'string', 'items' => [['name' => 'string', 'badge' => 'string', 'image_url' => 'string', 'price_label' => 'string', 'highlights' => ['string'], 'cta_label' => 'string', 'cta_url' => 'string']]],
                'coupon_box'      => ['code' => 'string', 'title' => 'string', 'description' => 'string', 'expires_label' => 'string', 'cta_label' => 'string', 'cta_url' => 'string'],
                'callout'         => ['variant' => 'tip|warning|summary|danger', 'title' => 'string', 'text' => 'string'],
                'steps'           => ['title' => 'string', 'items' => [['title' => 'string', 'description' => 'string']]],
                'toc'             => ['title' => 'string', 'max_level' => '2|3|4'],
                'pros_cons'       => ['pros' => ['string'], 'cons' => ['string']],
                'faq'            => ['items' => [['question' => 'string', 'answer' => 'string']]],
                'cta_banner'     => ['title' => 'string', 'subtitle' => 'string', 'button_text' => 'string', 'button_url' => 'string'],
            ],
            'prompt_guidelines' => $this->promptKitBuilder->buildPrompt(null, '', []),
        ];

        return (string)json_encode($schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
