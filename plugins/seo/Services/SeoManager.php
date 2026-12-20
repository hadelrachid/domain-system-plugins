<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\seo\Services;

use DomainSystem\Plugins\seo\Contracts\SeoManagerInterface;
use DomainSystem\Plugins\seo\Contracts\SocialCardMetaBuilderInterface;
use DomainSystem\Plugins\seo\Contracts\StructuredDataBuilderInterface;

class SeoManager implements SeoManagerInterface
{
    private string $title = 'Domain System OS';
    private string $description = '';
    private string $canonical = '';
    private string $favicon = '';
    /** @var array<int, array{type: string, name: string, content: string}> */
    private array $metaTags = [];
    /** @var array<int, array<string, mixed>> */
    private array $jsonLdSchemas = [];
    /** @var array<string, mixed> */
    private array $socialCardData = [];
    private ?AssetPipeline $pipeline = null;
    private StructuredDataBuilderInterface $schemaBuilder;
    private SocialCardMetaBuilderInterface $socialBuilder;

    public function __construct(
        ?AssetPipeline $pipeline = null,
        ?StructuredDataBuilderInterface $schemaBuilder = null,
        ?SocialCardMetaBuilderInterface $socialBuilder = null
    ) {
        $this->pipeline = $pipeline;
        $this->schemaBuilder = $schemaBuilder ?? new SchemaOrgBuilder();
        $this->socialBuilder = $socialBuilder ?? new SocialCardMetaBuilder();
    }

    public function getAssetPipeline(): AssetPipeline
    {
        if ($this->pipeline === null) {
            $baseDir = dirname(__DIR__, 4);
            $cacheDir = $baseDir . '/public/assets/cache';
            $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
            $this->pipeline = new AssetPipeline(
                new NativeAssetMinifier(),
                $cacheDir,
                $baseUrl . '/assets/cache'
            );
        }
        return $this->pipeline;
    }

    public function enqueueCss(string $absolutePath): self
    {
        $this->getAssetPipeline()->enqueueCss($absolutePath);
        return $this;
    }

    public function enqueueJs(string $absolutePath): self
    {
        $this->getAssetPipeline()->enqueueJs($absolutePath);
        return $this;
    }

    public function renderCssTags(): string
    {
        return $this->getAssetPipeline()->renderCssTags();
    }

    public function renderJsTags(): string
    {
        return $this->getAssetPipeline()->renderJsTags();
    }

    public function setTitle(string $title): self
    {
        $this->title = $title;
        return $this;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setDescription(string $description): self
    {
        $this->description = $description;
        return $this;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function hasSocialCard(): bool
    {
        return !empty($this->socialCardData);
    }

    public function hasJsonLd(): bool
    {
        return !empty($this->jsonLdSchemas);
    }

    public function setCanonical(string $url): self
    {
        $this->canonical = $url;
        return $this;
    }

    public function getCanonical(): string
    {
        return $this->canonical;
    }

    public function addMeta(string $name, string $content, string $type = 'name'): self
    {
        $this->metaTags[] = [
            'type' => $type,
            'name' => $name,
            'content' => $content
        ];
        return $this;
    }

    public function setFavicon(string $url): self
    {
        $this->favicon = $url;
        return $this;
    }

    public function addJsonLd(array $schema): self
    {
        if (!empty($schema)) {
            $this->jsonLdSchemas[] = $schema;
        }
        return $this;
    }

    public function setSocialCard(array $cardData): self
    {
        $this->socialCardData = $cardData;
        return $this;
    }

    /**
     * Reinicia todo o estado mutável da página (isolamento entre requisições em workers persistentes).
     */
    public function reset(): void
    {
        $this->title = 'Domain System OS';
        $this->description = '';
        $this->canonical = '';
        $this->favicon = '';
        $this->metaTags = [];
        $this->jsonLdSchemas = [];
        $this->socialCardData = [];
        if ($this->pipeline !== null) {
            $this->pipeline->reset();
        }
    }

    public function generateTags(): string
    {
        $html = "<title>" . htmlspecialchars($this->title, ENT_QUOTES, 'UTF-8') . "</title>\n";

        if (!empty($this->favicon)) {
            $type = str_ends_with(strtolower($this->favicon), '.svg') ? 'image/svg+xml' : 'image/x-icon';
            $html .= "<link rel=\"icon\" type=\"{$type}\" href=\"" . htmlspecialchars($this->favicon, ENT_QUOTES, 'UTF-8') . "\">\n";
        }

        if (!empty($this->description)) {
            $html .= "<meta name=\"description\" content=\"" . htmlspecialchars($this->description, ENT_QUOTES, 'UTF-8') . "\">\n";
        }

        if (!empty($this->canonical)) {
            $html .= "<link rel=\"canonical\" href=\"" . htmlspecialchars($this->canonical, ENT_QUOTES, 'UTF-8') . "\">\n";
        }

        if (!empty($this->socialCardData)) {
            foreach ($this->socialBuilder->buildOpenGraphAndTwitter($this->socialCardData) as $cardMeta) {
                $attr = $cardMeta['type'] === 'property' ? 'property' : 'name';
                $html .= "<meta {$attr}=\"" . htmlspecialchars($cardMeta['name'], ENT_QUOTES, 'UTF-8') . "\" content=\"" . htmlspecialchars($cardMeta['content'], ENT_QUOTES, 'UTF-8') . "\">\n";
            }
        }

        foreach ($this->metaTags as $meta) {
            $type = $meta['type'] === 'property' ? 'property' : 'name';
            $html .= "<meta {$type}=\"" . htmlspecialchars($meta['name'], ENT_QUOTES, 'UTF-8') . "\" content=\"" . htmlspecialchars($meta['content'], ENT_QUOTES, 'UTF-8') . "\">\n";
        }

        if (!empty($this->jsonLdSchemas)) {
            $html .= $this->schemaBuilder->renderScripts($this->jsonLdSchemas);
        }

        return $html;
    }
}
