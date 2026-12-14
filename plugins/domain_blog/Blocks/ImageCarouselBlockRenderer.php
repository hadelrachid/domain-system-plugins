<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Blocks;

use DomainSystem\Plugins\domain_blog\Contracts\ContentBlockRendererInterface;
use DomainSystem\Plugins\domain_blog\DTO\ContentBlockDto;
use DomainSystem\Plugins\domain_blog\Services\BlogUrlSanitizer;

/**
 * Renderizador OCP de Galeria Carrossel responsiva (Mobile-first com CSS scroll-snap + setas + bolinhas).
 * Aceita `data['items']` como texto (1 imagem por linha: `URL | Legenda opcional`) ou lista estruturada.
 */
final class ImageCarouselBlockRenderer implements ContentBlockRendererInterface
{
    public const MAX_SLIDES = 24;

    public function supports(string $blockType): bool
    {
        return $blockType === 'image_carousel';
    }

    /**
     * Extrai e sanitiza os slides a partir de string multilinha ou array.
     *
     * @param mixed $rawItems
     * @return list<array{url: string, caption: string}>
     */
    public static function parseItems(mixed $rawItems): array
    {
        $entries = [];

        if (is_string($rawItems)) {
            $lines = preg_split('/\r?\n/', $rawItems) ?: [];
            foreach ($lines as $line) {
                $trimmed = trim($line);
                if ($trimmed === '') {
                    continue;
                }
                // Remove marcadores comuns de lista (*, -, •) caso o usuário cole uma lista Markdown
                $trimmed = (string)preg_replace('/^[\*\-•]\s+/', '', $trimmed);
                $parts = explode('|', $trimmed, 2);
                $url = BlogUrlSanitizer::sanitizeHttpOrLocalPath(trim($parts[0]));
                $caption = isset($parts[1]) ? trim($parts[1]) : '';
                if ($url !== '') {
                    $entries[] = ['url' => $url, 'caption' => $caption];
                }
            }
        } elseif (is_array($rawItems)) {
            foreach ($rawItems as $item) {
                if (is_string($item)) {
                    $parts = explode('|', trim($item), 2);
                    $url = BlogUrlSanitizer::sanitizeHttpOrLocalPath(trim($parts[0]));
                    $caption = isset($parts[1]) ? trim($parts[1]) : '';
                    if ($url !== '') {
                        $entries[] = ['url' => $url, 'caption' => $caption];
                    }
                } elseif (is_array($item)) {
                    $url = BlogUrlSanitizer::sanitizeHttpOrLocalPath(trim((string)($item['url'] ?? '')));
                    $caption = trim((string)($item['caption'] ?? ''));
                    if ($url !== '') {
                        $entries[] = ['url' => $url, 'caption' => $caption];
                    }
                }
            }
        }

        return array_slice($entries, 0, self::MAX_SLIDES);
    }

    public function render(ContentBlockDto $block, array $context = []): string
    {
        $slides = self::parseItems($block->data['items'] ?? ($block->data['urls'] ?? ''));
        if ($slides === []) {
            return '';
        }

        $title = trim((string)($block->data['title'] ?? ''));
        $total = count($slides);
        $cid = 'dblog-car-' . substr(md5($block->position . '|' . ($slides[0]['url'] ?? '') . '|' . $total), 0, 8);

        $html = '<section class="dblog-carousel" id="' . $cid . '" aria-label="' . htmlspecialchars($title !== '' ? $title : 'Galeria de imagens', ENT_QUOTES, 'UTF-8') . '">';
        $html .= '<div class="dblog-carousel-head">';
        if ($title !== '') {
            $html .= '<h3 class="dblog-carousel-title">' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h3>';
        } else {
            $html .= '<span class="dblog-carousel-hint">Deslize para ver mais fotos</span>';
        }
        $html .= '<span class="dblog-carousel-counter" data-car-counter>1 / ' . $total . '</span>';
        $html .= '</div>';

        $html .= '<div class="dblog-carousel-viewport">';
        if ($total > 1) {
            $html .= '<button type="button" class="dblog-car-nav dblog-car-prev" aria-label="Imagem anterior" onclick="window.dblogCarStep&&window.dblogCarStep(\'' . $cid . '\',-1)">&#8249;</button>';
        }

        $html .= '<div class="dblog-carousel-track" data-car-track onscroll="window.dblogCarSync&&window.dblogCarSync(\'' . $cid . '\')">';
        foreach ($slides as $idx => $slide) {
            $safeUrl = htmlspecialchars($slide['url'], ENT_QUOTES, 'UTF-8');
            $caption = $slide['caption'];
            $alt = htmlspecialchars($caption !== '' ? $caption : ($title !== '' ? "{$title} — Foto " . ($idx + 1) : 'Foto ' . ($idx + 1)), ENT_QUOTES, 'UTF-8');
            $html .= '<figure class="dblog-carousel-slide">';
            $html .= '<div class="dblog-carousel-media"><img src="' . $safeUrl . '" alt="' . $alt . '" loading="lazy" decoding="async" class="dblog-carousel-img"></div>';
            if ($caption !== '') {
                $html .= '<figcaption class="dblog-carousel-caption">' . htmlspecialchars($caption, ENT_QUOTES, 'UTF-8') . '</figcaption>';
            }
            $html .= '</figure>';
        }
        $html .= '</div>';

        if ($total > 1) {
            $html .= '<button type="button" class="dblog-car-nav dblog-car-next" aria-label="Próxima imagem" onclick="window.dblogCarStep&&window.dblogCarStep(\'' . $cid . '\',1)">&#8250;</button>';
        }
        $html .= '</div>';

        if ($total > 1) {
            $html .= '<div class="dblog-carousel-dots" role="tablist">';
            for ($i = 0; $i < $total; $i++) {
                $activeClass = $i === 0 ? ' is-active' : '';
                $html .= '<button type="button" class="dblog-car-dot' . $activeClass . '" data-car-dot="' . $i . '" aria-label="Ir para foto ' . ($i + 1) . '" onclick="window.dblogCarGo&&window.dblogCarGo(\'' . $cid . '\',' . $i . ')"></button>';
            }
            $html .= '</div>';
        }

        $html .= '</section>';

        // Micro-script idempotente (carregado uma única vez no window) para sincronizar setas, bolinhas e contador
        $html .= '<script>(function(){if(window.dblogCarGo)return;'
            . 'window.dblogCarGo=function(id,idx){var el=document.getElementById(id);if(!el)return;var t=el.querySelector("[data-car-track]");if(!t)return;var n=t.children.length;if(!n)return;var i=((idx%n)+n)%n;t.scrollTo({left:i*t.clientWidth,behavior:"smooth"});};'
            . 'window.dblogCarStep=function(id,d){var el=document.getElementById(id);if(!el)return;var t=el.querySelector("[data-car-track]");if(!t||!t.clientWidth)return;var cur=Math.round(t.scrollLeft/t.clientWidth);window.dblogCarGo(id,cur+d);};'
            . 'window.dblogCarSync=function(id){var el=document.getElementById(id);if(!el)return;var t=el.querySelector("[data-car-track]");if(!t||!t.clientWidth)return;var n=t.children.length;var cur=Math.max(0,Math.min(n-1,Math.round(t.scrollLeft/t.clientWidth)));var c=el.querySelector("[data-car-counter]");if(c)c.textContent=(cur+1)+" / "+n;el.querySelectorAll("[data-car-dot]").forEach(function(b,i){b.classList.toggle("is-active",i===cur);});};'
            . '})();</script>';

        return $html;
    }

    public function extractStructuredData(ContentBlockDto $block): ?array
    {
        return null;
    }
}
