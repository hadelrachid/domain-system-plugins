<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Services;

use DomainSystem\Plugins\domain_blog\Contracts\BlogBlueprintImporterInterface;
use DomainSystem\Plugins\domain_blog\DTO\BlogPostDto;
use Throwable;

/**
 * Importador e validador de Blueprints JSON (`domain_blog.blueprint.v1`) (SRP).
 *
 * Aceita JSON puro ou colado de qualquer chat de IA (mesmo com cercas ```json e texto ao redor),
 * valida bloco a bloco via ContentBlockValidator (descartando apenas blocos inválidos),
 * blinda preço e URL reais quando há produto de referência e devolve o rascunho pronto para o editor.
 */
final class BlogBlueprintImporterService implements BlogBlueprintImporterInterface
{
    /** @var list<string> */
    public const ALLOWED_BLUEPRINT_TYPES = [
        'heading',
        'paragraph',
        'divider',
        'image',
        'image_carousel',
        'video',
        'table',
        'product_offer',
        'affiliate_offer',
        'review_verdict',
        'comparison_grid',
        'coupon_box',
        'callout',
        'steps',
        'toc',
        'pros_cons',
        'faq',
        'cta_banner',
    ];

    public function __construct(
        private readonly ContentBlockValidator $validator = new ContentBlockValidator()
    ) {
    }

    public function importRawPayload(
        string $rawPayload,
        ?array $referenceProduct = null,
        array $availableCategories = []
    ): array {
        $parsed = $this->decodeJson($rawPayload);
        if ($parsed === null) {
            return [
                'success'          => false,
                'message'          => 'Não foi possível ler um JSON válido no texto colado. Copie o bloco JSON gerado pela IA (começando com "{" e terminando com "}") e tente novamente.',
                'blocks_accepted'  => 0,
                'blocks_discarded' => 0,
            ];
        }

        $product = is_array($referenceProduct) ? $referenceProduct : [];
        $title = trim((string)($parsed['title'] ?? ''));
        if ($title === '' && !empty($product['title'])) {
            $title = (string)$product['title'] . ': Vale a Pena? Análise Completa';
        }
        $slug = BlogPostDto::generateSlug((string)($parsed['slug'] ?? ($title !== '' ? $title : 'artigo-blueprint')));
        $excerpt = mb_substr(trim((string)($parsed['excerpt'] ?? '')), 0, 220);
        if ($excerpt === '' && !empty($product['title'])) {
            $excerpt = 'Confira nossa análise completa de ' . (string)$product['title'] . ', detalhes, prós, contras e onde comprar com segurança.';
        }

        $category = $this->resolveBestCategory(
            (string)($parsed['category'] ?? ($product['category'] ?? 'Geral')),
            $availableCategories
        );

        $coverImage = BlogUrlSanitizer::sanitizeHttpOrLocalPath((string)($parsed['cover_image_url'] ?? ''));
        if ($coverImage === '' && !empty($product['main_image'])) {
            $coverImage = BlogUrlSanitizer::sanitizeHttpOrLocalPath((string)$product['main_image']);
        }

        $tags = [];
        if (is_array($parsed['tags'] ?? null)) {
            foreach ($parsed['tags'] as $t) {
                $ts = trim((string)$t);
                if ($ts !== '' && !in_array($ts, $tags, true)) {
                    $tags[] = $ts;
                }
            }
        }
        $tags = array_slice($tags, 0, 8);

        $rawBlocks = is_array($parsed['blocks'] ?? null) ? $parsed['blocks'] : [];
        $blocksOut = [];
        $discarded = 0;

        foreach ($rawBlocks as $blk) {
            if (!is_array($blk)) {
                $discarded++;
                continue;
            }
            $blkType = strtolower(trim((string)($blk['type'] ?? '')));
            if (!in_array($blkType, self::ALLOWED_BLUEPRINT_TYPES, true)) {
                $discarded++;
                continue;
            }
            $blk = $this->normalizeBlock($blk, $product);
            try {
                $one = $this->validator->validateAndHydrate([$blk]);
                if (isset($one[0])) {
                    $arr = $one[0]->toArray();
                    $arr['position'] = count($blocksOut);
                    $blocksOut[] = $arr;
                } else {
                    $discarded++;
                }
            } catch (Throwable) {
                $discarded++;
            }
        }

        if ($blocksOut === []) {
            return [
                'success'          => false,
                'message'          => 'O JSON foi lido, mas nenhum bloco passou na validação da régua oficial do DomainBlog.',
                'blocks_accepted'  => 0,
                'blocks_discarded' => $discarded,
            ];
        }

        $accepted = count($blocksOut);
        $msg = $discarded > 0
            ? "🧩 Blueprint importado! {$accepted} bloco(s) montado(s) no editor ({$discarded} bloco(s) inválido(s) descartado(s) com segurança). Revise e edite à vontade!"
            : "🧩 Blueprint importado com sucesso! {$accepted} bloco(s) montado(s) no editor. Revise no Preview Ao Vivo e salve quando aprovar!";

        return [
            'success'          => true,
            'message'          => $msg,
            'blocks_accepted'  => $accepted,
            'blocks_discarded' => $discarded,
            'draft'            => [
                'title'           => $title,
                'slug'            => $slug,
                'excerpt'         => $excerpt,
                'category'        => $category,
                'cover_image_url' => $coverImage,
                'tags'            => $tags,
                'blocks'          => $blocksOut,
            ],
        ];
    }

    /**
     * @return ?array<string, mixed>
     */
    private function decodeJson(string $raw): ?array
    {
        $clean = trim($raw);
        if ($clean === '') {
            return null;
        }
        $clean = (string)preg_replace('/^```(?:json)?\s*/i', '', $clean);
        $clean = (string)preg_replace('/\s*```$/', '', $clean);
        $decoded = json_decode($clean, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        // Extrai o primeiro objeto JSON balanceado caso a IA tenha enviado prosa antes/depois
        $firstBrace = strpos($clean, '{');
        $lastBrace = strrpos($clean, '}');
        if ($firstBrace !== false && $lastBrace !== false && $lastBrace > $firstBrace) {
            $slice = substr($clean, $firstBrace, $lastBrace - $firstBrace + 1);
            $decoded = json_decode($slice, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return null;
    }

    /**
     * @param array<string, mixed> $blk
     * @param array<string, mixed> $product
     * @return array<string, mixed>
     */
    private function normalizeBlock(array $blk, array $product): array
    {
        $type = strtolower(trim((string)($blk['type'] ?? '')));
        $data = is_array($blk['data'] ?? null) ? $blk['data'] : [];

        if ($type === 'product_offer' && !empty($product['product_url'])) {
            $data['product_url'] = (string)$product['product_url'];
            if (empty($data['image_url']) && !empty($product['main_image'])) {
                $data['image_url'] = (string)$product['main_image'];
            }
            if ((float)($product['price_brl'] ?? 0) > 0) {
                $data['price_brl'] = (float)$product['price_brl'];
            }
            if ((float)($product['was_price_brl'] ?? 0) > (float)($product['price_brl'] ?? 0)) {
                $data['was_price_brl'] = (float)$product['was_price_brl'];
            }
        } elseif ($type === 'cta_banner' && !empty($product['product_url'])) {
            $data['cta_url'] = (string)$product['product_url'];
        } elseif ($type === 'video') {
            if (empty($data['caption']) && !empty($data['title']) && is_string($data['title'])) {
                $data['caption'] = $data['title'];
                unset($data['title']);
            }
        } elseif ($type === 'image_carousel') {
            if (empty($data['items']) && !empty($data['slides']) && is_array($data['slides'])) {
                $data['items'] = $data['slides'];
                unset($data['slides']);
            }
            if (empty($data['title']) && !empty($data['caption']) && is_string($data['caption'])) {
                $data['title'] = $data['caption'];
                unset($data['caption']);
            }
        }

        $blk['data'] = $data;
        return $blk;
    }

    /**
     * @param array<int, string> $availableCategories
     */
    private function resolveBestCategory(string $candidate, array $availableCategories): string
    {
        $clean = trim($candidate);
        if ($availableCategories === []) {
            return $clean !== '' ? $clean : 'Geral';
        }
        foreach ($availableCategories as $cat) {
            if (mb_strtolower($cat, 'UTF-8') === mb_strtolower($clean, 'UTF-8')) {
                return $cat;
            }
        }
        foreach ($availableCategories as $cat) {
            if ($clean !== '' && (str_contains(mb_strtolower($cat, 'UTF-8'), mb_strtolower($clean, 'UTF-8')) || str_contains(mb_strtolower($clean, 'UTF-8'), mb_strtolower($cat, 'UTF-8')))) {
                return $cat;
            }
        }
        return $availableCategories[0];
    }
}
