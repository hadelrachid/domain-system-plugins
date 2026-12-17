<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Services;

use DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto;
use Throwable;

/**
 * Serviço de apresentação internacionalizada de produtos (SRP / DIP).
 *
 * Consulta o repositório de traduções do DomainMultiLang (`ContentTranslationRepositoryInterface`)
 * sem acoplar o DTO original do produto e com fallback seguro para o idioma-base da loja.
 */
final class LocalizedProductPresenter
{
    /** @var callable(string): string|null */
    private $mediaUrlResolver;

    /**
     * @param ?callable(string): string $mediaUrlResolver
     */
    public function __construct(
        private readonly ?object $translationRepo = null,
        private readonly ?object $multilangManager = null,
        ?callable $mediaUrlResolver = null
    ) {
        $this->mediaUrlResolver = $mediaUrlResolver;
    }

    /**
     * Retorna os campos textuais apresentados para o idioma ativo sem mutar o DTO original.
     *
     * @return array{title: string, subtitle: string, description: string, locale: string, is_translated: bool}
     */
    public function present(DropshipProductDto $product, ?string $locale = null): array
    {
        $activeLocale = $this->resolveLocale($locale);
        $defaultLocale = $this->resolveDefaultLocale();

        $base = [
            'title'         => $product->title,
            'subtitle'      => (string)($product->attributes['subtitle'] ?? ''),
            'description'   => $product->description,
            'locale'        => $activeLocale,
            'is_translated' => false,
        ];

        // Se o idioma ativo já é o idioma-base e nenhum override explícito foi passado, evita consulta extra
        if ($locale === null && $activeLocale === $defaultLocale) {
            return $base;
        }

        $repo = $this->resolveTranslationRepo();
        if ($repo === null || !method_exists($repo, 'find')) {
            return $base;
        }

        $found = null;
        try {
            if ($product->id !== null && $product->id > 0) {
                $found = $repo->find('product', (string)$product->id, $activeLocale);
            }
            if (!is_array($found) && trim($product->aliexpressId) !== '') {
                $found = $repo->find('product', trim($product->aliexpressId), $activeLocale);
            }
        } catch (Throwable) {
            return $base;
        }

        if (!is_array($found)) {
            return $base;
        }

        $translatedTitle = trim((string)($found['title'] ?? ''));
        $translatedSubtitle = trim((string)($found['subtitle'] ?? ''));
        $translatedDesc = trim((string)($found['description'] ?? ''));

        if ($translatedTitle === '' && $translatedDesc === '' && $translatedSubtitle === '') {
            return $base;
        }

        return [
            'title'         => $translatedTitle !== '' ? $translatedTitle : $product->title,
            'subtitle'      => $translatedSubtitle !== '' ? $translatedSubtitle : $base['subtitle'],
            'description'   => $translatedDesc !== '' ? $translatedDesc : $product->description,
            'locale'        => $activeLocale,
            'is_translated' => true,
        ];
    }

    /**
     * Retorna uma cópia imutável do DTO com título/descrição localizados para renderização na vitrine,
     * preservando intacta a instância original do produto.
     */
    public function presentDto(DropshipProductDto $product, ?string $locale = null): DropshipProductDto
    {
        $presented = $this->present($product, $locale);
        $prodIdStr = (string)($product->id ?? $product->aliexpressId);
        $resolvedMain = $this->resolveMediaUrl($product->mainImageUrl, 'gallery', $prodIdStr);
        $mediaChanged = ($resolvedMain !== $product->mainImageUrl);

        $resolvedImages = $product->images;
        $thumbImages = [];
        if ($this->mediaUrlResolver !== null && $resolvedImages !== []) {
            $mappedImages = [];
            foreach ($resolvedImages as $img) {
                $orig = (string)$img;
                $res = $this->resolveMediaUrl($orig, 'gallery', $prodIdStr);
                $resThumb = $this->resolveMediaUrl($orig, 'thumb', $prodIdStr);
                if ($res !== $orig || $resThumb !== $orig) {
                    $mediaChanged = true;
                }
                $mappedImages[] = $res;
                $thumbImages[] = $resThumb;
            }
            $resolvedImages = $mappedImages;
        }

        $attrs = $product->attributes;
        if ($thumbImages !== []) {
            $attrs['thumb_images'] = $thumbImages;
        }
        if ($this->mediaUrlResolver !== null && !empty($attrs['variants']) && is_array($attrs['variants'])) {
            foreach ($attrs['variants'] as &$variant) {
                if (!is_array($variant)) {
                    continue;
                }
                foreach (['image', 'image_url'] as $imgKey) {
                    if (!empty($variant[$imgKey]) && is_string($variant[$imgKey])) {
                        $origVarImg = $variant[$imgKey];
                        $resVarImg = $this->resolveMediaUrl($origVarImg, 'gallery', $prodIdStr);
                        $resVarThumb = $this->resolveMediaUrl($origVarImg, 'thumb', $prodIdStr);
                        if ($resVarImg !== $origVarImg || $resVarThumb !== $origVarImg) {
                            $variant[$imgKey] = $resVarImg;
                            $variant['thumb_image'] = $resVarThumb;
                            $mediaChanged = true;
                        }
                    }
                }
            }
            unset($variant);
        }

        if (!$presented['is_translated'] && !$mediaChanged) {
            return $product;
        }

        if ($presented['is_translated']) {
            if ($presented['subtitle'] !== '') {
                $attrs['subtitle'] = $presented['subtitle'];
            }
            $attrs['presented_locale'] = $presented['locale'];
        }

        return new DropshipProductDto(
            aliexpressId: $product->aliexpressId,
            title: $presented['title'],
            slug: $product->slug,
            costPriceUsd: $product->costPriceUsd,
            salePriceBrl: $product->salePriceBrl,
            mainImageUrl: $resolvedMain,
            images: $resolvedImages,
            category: $product->category,
            description: $presented['description'],
            rating: $product->rating,
            ordersCount: $product->ordersCount,
            attributes: $attrs,
            status: $product->status,
            id: $product->id,
            updatedAt: $product->updatedAt,
            createdAt: $product->createdAt
        );
    }

    public function resolveMediaUrl(string $url, string $variant = 'gallery', string $productId = ''): string
    {
        $clean = trim($url);
        if ($clean === '' || $this->mediaUrlResolver === null) {
            return $url;
        }
        try {
            $resolved = ($this->mediaUrlResolver)($clean, $variant, $productId);
            if (is_string($resolved) && trim($resolved) !== '') {
                return trim($resolved);
            }
        } catch (Throwable) {
        }
        return $url;
    }

    public function getActiveLocale(): string
    {
        return $this->resolveLocale(null);
    }

    private function resolveLocale(?string $explicit): string
    {
        if ($explicit !== null && trim($explicit) !== '') {
            return trim($explicit);
        }
        $ml = $this->resolveMultilangManager();
        if ($ml !== null) {
            try {
                if (method_exists($ml, 'getLocaleCode')) {
                    $loc = trim((string)$ml->getLocaleCode());
                    if ($loc !== '') {
                        return $loc;
                    }
                }
                if (method_exists($ml, 'getCurrentLocale')) {
                    $cur = $ml->getCurrentLocale();
                    if (is_object($cur) && isset($cur->locale) && is_string($cur->locale) && trim($cur->locale) !== '') {
                        return trim($cur->locale);
                    }
                    if (is_string($cur) && trim($cur) !== '') {
                        return trim($cur);
                    }
                }
            } catch (Throwable) {
            }
        }
        return 'pt-BR';
    }

    private function resolveDefaultLocale(): string
    {
        $ml = $this->resolveMultilangManager();
        if ($ml !== null && method_exists($ml, 'getConfig')) {
            try {
                $cfg = $ml->getConfig();
                if (is_object($cfg) && !empty($cfg->defaultLocale)) {
                    return (string)$cfg->defaultLocale;
                }
            } catch (Throwable) {
            }
        }
        return 'pt-BR';
    }

    /**
     * Formata um valor em BRL (moeda-base) para a moeda ativa do visitante via `core.i18n`.
     */
    public function formatMoney(float $brlAmount): string
    {
        $ml = $this->resolveMultilangManager();
        if ($ml !== null && method_exists($ml, 'formatFromBase')) {
            try {
                return (string)$ml->formatFromBase($brlAmount);
            } catch (Throwable) {
            }
        }
        return 'R$ ' . number_format($brlAmount, 2, ',', '.');
    }

    private function resolveMultilangManager(): ?object
    {
        if ($this->multilangManager !== null) {
            return $this->multilangManager;
        }
        try {
            $app = $GLOBALS['app'] ?? null;
            if (is_object($app) && method_exists($app, 'getContainer')) {
                $container = $app->getContainer();
                if (is_object($container) && method_exists($container, 'has') && $container->has('core.i18n')) {
                    $ml = $container->make('core.i18n');
                    return is_object($ml) ? $ml : null;
                }
            }
        } catch (Throwable) {
        }
        return null;
    }

    private function resolveTranslationRepo(): ?object
    {
        if ($this->translationRepo !== null) {
            return $this->translationRepo;
        }
        $iface = 'DomainSystem\\Plugins\\multilang\\Contracts\\ContentTranslationRepositoryInterface';
        if (!interface_exists($iface)) {
            return null;
        }
        try {
            $app = $GLOBALS['app'] ?? null;
            if (is_object($app) && method_exists($app, 'getContainer')) {
                $container = $app->getContainer();
                if (is_object($container) && method_exists($container, 'has') && $container->has($iface)) {
                    $repo = $container->make($iface);
                    return is_object($repo) ? $repo : null;
                }
            }
        } catch (Throwable) {
        }
        return null;
    }
}
