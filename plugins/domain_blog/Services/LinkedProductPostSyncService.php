<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Services;

use DomainSystem\Plugins\domain_blog\Contracts\BlogAiConfigurationInterface;
use DomainSystem\Plugins\domain_blog\Contracts\BlogPostRepositoryInterface;
use DomainSystem\Plugins\domain_blog\DTO\BlogPostDto;

/**
 * Ponte desacoplada entre eventos de disponibilidade de produto (`domain_drop.product.*`)
 * e o ciclo de pausa/reativação de artigos vinculados no DomainBlog (SRP / DIP).
 *
 * - Nunca publica rascunhos (`draft`).
 * - Preserva `slug` e `published_at` ao alternar entre `published` <-> `paused`.
 */
final class LinkedProductPostSyncService
{
    public function __construct(
        private readonly BlogPostRepositoryInterface $repo,
        private readonly ?BlogAiConfigurationInterface $config = null
    ) {
    }

    /**
     * Pausa automaticamente artigos publicados vinculados ao `$productId` quando o produto sai do ar.
     */
    public function handleProductUnavailable(int $productId, string $reason = ''): int
    {
        if ($productId <= 0 || !$this->isAutoPauseEnabled()) {
            return 0;
        }

        $pausedCount = 0;
        $offset = 0;
        $chunkSize = 200;
        while (true) {
            $posts = $this->repo->listAll(['status' => BlogPostDto::STATUS_PUBLISHED], $chunkSize, $offset);
            if ($posts === []) {
                break;
            }
            foreach ($posts as $post) {
                if ($post->id === null || $post->id <= 0) {
                    continue;
                }
                if (!in_array($productId, $post->getAllLinkedProductIds(), true)) {
                    continue;
                }
                $this->repo->save(new BlogPostDto(
                    title: $post->title,
                    slug: $post->slug,
                    type: $post->type,
                    excerpt: $post->excerpt,
                    coverImageUrl: $post->coverImageUrl,
                    category: $post->category,
                    tags: $post->tags,
                    blocks: $post->blocks,
                    status: BlogPostDto::STATUS_PAUSED,
                    publishedAt: $post->publishedAt,
                    id: $post->id,
                    createdAt: $post->createdAt,
                    updatedAt: $post->updatedAt,
                    linkedProductId: $post->linkedProductId
                ));
                $pausedCount++;
            }
            if (count($posts) < $chunkSize) {
                break;
            }
            $offset += $chunkSize;
        }

        return $pausedCount;
    }

    /**
     * Reativa automaticamente artigos pausados vinculados ao `$productId` quando o produto volta ao ar.
     */
    public function handleProductAvailable(int $productId): int
    {
        if ($productId <= 0 || !$this->isAutoResumeEnabled()) {
            return 0;
        }

        $resumedCount = 0;
        $offset = 0;
        $chunkSize = 200;
        while (true) {
            $posts = $this->repo->listAll(['status' => BlogPostDto::STATUS_PAUSED], $chunkSize, $offset);
            if ($posts === []) {
                break;
            }
            foreach ($posts as $post) {
                if ($post->id === null || $post->id <= 0) {
                    continue;
                }
                if (!in_array($productId, $post->getAllLinkedProductIds(), true)) {
                    continue;
                }
                $this->repo->save(new BlogPostDto(
                    title: $post->title,
                    slug: $post->slug,
                    type: $post->type,
                    excerpt: $post->excerpt,
                    coverImageUrl: $post->coverImageUrl,
                    category: $post->category,
                    tags: $post->tags,
                    blocks: $post->blocks,
                    status: BlogPostDto::STATUS_PUBLISHED,
                    publishedAt: $post->publishedAt,
                    id: $post->id,
                    createdAt: $post->createdAt,
                    updatedAt: $post->updatedAt,
                    linkedProductId: $post->linkedProductId
                ));
                $resumedCount++;
            }
            if (count($posts) < $chunkSize) {
                break;
            }
            $offset += $chunkSize;
        }

        return $resumedCount;
    }

    private function isAutoPauseEnabled(): bool
    {
        if ($this->config === null) {
            return true;
        }
        $summary = $this->config->getAiConfigSummary();
        return !array_key_exists('auto_pause_on_product_unavailable', $summary)
            || (bool)$summary['auto_pause_on_product_unavailable'];
    }

    private function isAutoResumeEnabled(): bool
    {
        if ($this->config === null) {
            return true;
        }
        $summary = $this->config->getAiConfigSummary();
        return !array_key_exists('auto_resume_on_product_available', $summary)
            || (bool)$summary['auto_resume_on_product_available'];
    }
}
