<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Services;

use DomainSystem\Plugins\domain_drop\Contracts\DropshipCatalogRepositoryInterface;
use DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto;

/**
 * Serviço de Avaliações Reais de Produtos do DomainDrop (SRP / SOLID).
 *
 * Elimina depoimentos fictícios hardcoded e gerencia avaliações reais enviadas
 * por clientes ou cadastradas no catálogo, com cálculo exato de médias e distribuição.
 */
final class ProductReviewService
{
    private const MAX_REVIEWS_PER_PRODUCT = 100;

    public function __construct(
        private readonly DropshipCatalogRepositoryInterface $catalogRepo
    ) {
    }

    /**
     * Retorna a lista normalizada de avaliações reais salvas no produto (mais recentes primeiro).
     *
     * @return array<int, array{
     *   id: string,
     *   author: string,
     *   rating: int,
     *   comment: string,
     *   verified_purchase: bool,
     *   country: string,
     *   created_at: string
     * }>
     */
    public function getReviews(DropshipProductDto $product): array
    {
        $raw = $product->attributes['reviews'] ?? [];
        if (!is_array($raw)) {
            return [];
        }

        $clean = [];
        foreach ($raw as $idx => $item) {
            if (!is_array($item)) {
                continue;
            }
            $author = trim(strip_tags((string)($item['author'] ?? '')));
            $comment = trim(strip_tags((string)($item['comment'] ?? '')));
            if ($author === '' || $comment === '') {
                continue;
            }
            $rating = max(1, min(5, (int)($item['rating'] ?? 5)));
            $clean[] = [
                'id'                => (string)($item['id'] ?? ('rev_' . $idx)),
                'author'            => mb_substr($author, 0, 80),
                'rating'            => $rating,
                'comment'           => mb_substr($comment, 0, 1000),
                'verified_purchase' => !empty($item['verified_purchase']),
                'country'           => trim(strip_tags((string)($item['country'] ?? 'Brasil'))) ?: 'Brasil',
                'created_at'        => (string)($item['created_at'] ?? date('Y-m-d H:i:s')),
            ];
        }

        usort($clean, static fn (array $a, array $b): int => strcmp($b['created_at'], $a['created_at']));

        return $clean;
    }

    /**
     * Calcula a média real e a distribuição percentual (5★ a 1★) com base nas avaliações reais.
     *
     * @return array{
     *   count: int,
     *   average: float,
     *   distribution: array<int, array{stars: int, count: int, percent: int}>
     * }
     */
    public function getRatingSummary(DropshipProductDto $product): array
    {
        $reviews = $this->getReviews($product);
        $count = count($reviews);

        $buckets = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
        $sum = 0;
        foreach ($reviews as $r) {
            $stars = $r['rating'];
            $buckets[$stars] = ($buckets[$stars] ?? 0) + 1;
            $sum += $stars;
        }

        $distribution = [];
        foreach ([5, 4, 3, 2, 1] as $stars) {
            $c = $buckets[$stars];
            $pct = $count > 0 ? (int)round(($c / $count) * 100) : 0;
            $distribution[$stars] = [
                'stars'   => $stars,
                'count'   => $c,
                'percent' => $pct,
            ];
        }

        $avg = $count > 0
            ? round($sum / $count, 1)
            : round(max(0.0, min(5.0, (float)$product->rating)), 1);

        return [
            'count'        => $count,
            'average'      => $avg,
            'distribution' => $distribution,
        ];
    }

    /**
     * Valida, sanitiza e persiste uma nova avaliação real no produto.
     *
     * @return array{success: bool, message: string, review?: array<string, mixed>}
     */
    public function addReview(
        int $productId,
        string $authorName,
        int $rating,
        string $comment,
        bool $verifiedPurchase = false,
        string $country = 'Brasil'
    ): array {
        $product = $this->catalogRepo->findById($productId);
        if ($product === null) {
            return ['success' => false, 'message' => 'Produto não encontrado.'];
        }

        $cleanAuthor = trim(strip_tags($authorName));
        $cleanComment = trim(strip_tags($comment));
        $cleanCountry = trim(strip_tags($country)) ?: 'Brasil';

        if (mb_strlen($cleanAuthor) < 2) {
            return ['success' => false, 'message' => 'Informe seu nome (mínimo 2 caracteres).'];
        }
        if (mb_strlen($cleanComment) < 5) {
            return ['success' => false, 'message' => 'Escreva um comentário com pelo menos 5 caracteres.'];
        }

        $safeRating = max(1, min(5, $rating));
        $newReview = [
            'id'                => 'rev_' . bin2hex(random_bytes(4)),
            'author'            => mb_substr($cleanAuthor, 0, 80),
            'rating'            => $safeRating,
            'comment'           => mb_substr($cleanComment, 0, 1000),
            'verified_purchase' => $verifiedPurchase,
            'country'           => mb_substr($cleanCountry, 0, 40),
            'created_at'        => date('Y-m-d H:i:s'),
        ];

        $existing = $this->getReviews($product);
        array_unshift($existing, $newReview);
        $existing = array_slice($existing, 0, self::MAX_REVIEWS_PER_PRODUCT);

        $attrs = $product->attributes;
        $attrs['reviews'] = $existing;
        $attrs['reviews_count'] = count($existing);

        // Recalcula rating médio real do produto
        $sum = 0;
        foreach ($existing as $r) {
            $sum += (int)$r['rating'];
        }
        $newAvg = round($sum / count($existing), 1);

        $updated = new DropshipProductDto(
            aliexpressId: $product->aliexpressId,
            title: $product->title,
            slug: $product->slug,
            costPriceUsd: $product->costPriceUsd,
            salePriceBrl: $product->salePriceBrl,
            mainImageUrl: $product->mainImageUrl,
            images: $product->images,
            category: $product->category,
            description: $product->description,
            rating: $newAvg,
            ordersCount: $product->ordersCount,
            attributes: $attrs,
            status: $product->status,
            id: $product->id,
            updatedAt: date('Y-m-d H:i:s'),
            createdAt: $product->createdAt
        );

        $this->catalogRepo->save($updated);

        return [
            'success' => true,
            'message' => 'Avaliação publicada com sucesso! Obrigado pelo seu comentário.',
            'review'  => $newReview,
        ];
    }
}
