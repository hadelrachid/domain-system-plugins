<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Services;

use DomainSystem\Plugins\domain_blog\DTO\ContentBlockDto;
use InvalidArgumentException;

/**
 * Validador estrutural de blocos do DomainBlog (SRP).
 * Garante rejeição explícita com a posição do bloco inválido, sem descarte silencioso.
 */
final class ContentBlockValidator
{
    public const MAX_BLOCKS = 120;
    public const MAX_TEXT_LENGTH = 20000;

    /**
     * Valida e converte o array decodificado de `blocks_json` em `list<ContentBlockDto>`.
     *
     * @param array<mixed> $rawBlocks
     * @return list<ContentBlockDto>
     */
    public function validateAndHydrate(array $rawBlocks): array
    {
        if (count($rawBlocks) > self::MAX_BLOCKS) {
            throw new InvalidArgumentException('Limite máximo de ' . self::MAX_BLOCKS . ' blocos por conteúdo excedido.');
        }

        $hydrated = [];
        foreach (array_values($rawBlocks) as $idx => $rawBlock) {
            $humanPos = $idx + 1;
            if (!is_array($rawBlock)) {
                throw new InvalidArgumentException("Bloco #{$humanPos} inválido: estrutura esperada é um objeto JSON.");
            }

            $type = strtolower(trim((string)($rawBlock['type'] ?? '')));
            if ($type === '' || preg_match('/^[a-z0-9_]{2,40}$/', $type) !== 1) {
                throw new InvalidArgumentException("Bloco #{$humanPos} inválido: tipo de bloco ausente ou malformado.");
            }

            $data = $rawBlock['data'] ?? [];
            if (!is_array($data)) {
                throw new InvalidArgumentException("Bloco #{$humanPos} ({$type}) inválido: campo 'data' deve ser um objeto.");
            }

            $this->validateByType($type, $data, $humanPos);
            $this->validateStyle($data, $type, $humanPos);
            $hydrated[] = ContentBlockDto::fromArray($rawBlock, $idx);
        }

        return $hydrated;
    }

    /**
     * Valida o sub-objeto opcional `data['style']` para impedir CSS/HTML injection.
     *
     * @param array<string, mixed> $data
     */
    private function validateStyle(array $data, string $type, int $pos): void
    {
        if (!array_key_exists('style', $data)) {
            return;
        }
        if (!is_array($data['style'])) {
            throw new InvalidArgumentException("Bloco #{$pos} ({$type}): campo 'style' deve ser um objeto.");
        }
        $style = $data['style'];
        foreach (['text_color', 'bg_color'] as $colorKey) {
            if (!array_key_exists($colorKey, $style)) {
                continue;
            }
            if (!is_string($style[$colorKey]) && !is_null($style[$colorKey])) {
                throw new InvalidArgumentException("Bloco #{$pos} ({$type}): cor '{$colorKey}' deve ser texto.");
            }
            $val = trim((string)($style[$colorKey] ?? ''));
            if ($val !== '' && BlogBlockStyleRenderer::sanitizeHexColor($val) === '') {
                throw new InvalidArgumentException("Bloco #{$pos} ({$type}): cor '{$colorKey}' inválida (use formato #RRGGBB).");
            }
        }

        $whitelists = [
            'font_weight' => ['400', '500', '600', '700', '800', '900'],
            'font_style'  => ['normal', 'italic'],
            'text_align'  => ['left', 'center', 'right', 'justify'],
            'font_size'   => ['sm', 'md', 'lg', 'xl'],
        ];
        foreach ($whitelists as $key => $allowed) {
            if (!array_key_exists($key, $style)) {
                continue;
            }
            if (!is_scalar($style[$key]) && !is_null($style[$key])) {
                throw new InvalidArgumentException("Bloco #{$pos} ({$type}): propriedade '{$key}' inválida.");
            }
            $val = strtolower(trim((string)($style[$key] ?? '')));
            if ($val !== '' && !in_array($val, $allowed, true)) {
                throw new InvalidArgumentException("Bloco #{$pos} ({$type}): valor inválido para '{$key}'.");
            }
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function validateByType(string $type, array $data, int $pos): void
    {
        switch ($type) {
            case 'paragraph':
            case 'heading':
                $text = (string)($data['text'] ?? '');
                if (mb_strlen($text, 'UTF-8') > self::MAX_TEXT_LENGTH) {
                    throw new InvalidArgumentException("Bloco #{$pos} ({$type}) excede o limite de " . self::MAX_TEXT_LENGTH . ' caracteres.');
                }
                if ($type === 'heading' && isset($data['level']) && !is_numeric($data['level'])) {
                    throw new InvalidArgumentException("Bloco #{$pos} (heading): nível inválido.");
                }
                break;

            case 'image':
                $url = trim((string)($data['url'] ?? ''));
                if ($url !== '' && BlogUrlSanitizer::sanitizeHttpOrLocalPath($url) === '') {
                    throw new InvalidArgumentException("Bloco #{$pos} (image): URL da imagem inválida ou insegura.");
                }
                break;

            case 'image_carousel':
                $rawItems = $data['items'] ?? ($data['urls'] ?? '');
                $lines = [];
                if (is_string($rawItems)) {
                    $lines = array_filter(array_map('trim', preg_split('/\r?\n/', $rawItems) ?: []), static fn ($l) => $l !== '');
                } elseif (is_array($rawItems)) {
                    foreach ($rawItems as $it) {
                        $lines[] = is_array($it) ? trim((string)($it['url'] ?? '')) : trim((string)$it);
                    }
                    $lines = array_filter($lines, static fn ($l) => $l !== '');
                }
                foreach ($lines as $line) {
                    $cleanLine = (string)preg_replace('/^[\*\-•]\s+/', '', $line);
                    $parts = explode('|', $cleanLine, 2);
                    $u = trim($parts[0]);
                    if ($u !== '' && BlogUrlSanitizer::sanitizeHttpOrLocalPath($u) === '') {
                        throw new InvalidArgumentException("Bloco #{$pos} (image_carousel): URL da imagem inválida ou insegura.");
                    }
                }
                break;

            case 'video':
                $vUrl = trim((string)($data['url'] ?? ''));
                if ($vUrl !== '') {
                    $cleanV = BlogUrlSanitizer::sanitizeHttpOrLocalPath($vUrl);
                    if ($cleanV === '' || \DomainSystem\Plugins\domain_blog\Blocks\VideoBlockRenderer::resolveEmbed($cleanV) === null) {
                        throw new InvalidArgumentException("Bloco #{$pos} (video): informe uma URL válida do YouTube, Vimeo ou arquivo .mp4/.webm.");
                    }
                }
                break;

            case 'product_offer':
                $pUrl = trim((string)($data['product_url'] ?? ''));
                if ($pUrl !== '' && BlogUrlSanitizer::sanitizeHttpOrLocalPath($pUrl) === '') {
                    $preview = mb_substr(preg_replace('/\s+/', ' ', $pUrl) ?? $pUrl, 0, 60, 'UTF-8');
                    throw new InvalidArgumentException("Bloco #{$pos} (product_offer): URL do produto inválida ou insegura (recebido: \"{$preview}\") — use https://... ou /produto/...");
                }
                $imgUrl = trim((string)($data['image_url'] ?? ''));
                if ($imgUrl !== '' && BlogUrlSanitizer::sanitizeHttpOrLocalPath($imgUrl) === '') {
                    throw new InvalidArgumentException("Bloco #{$pos} (product_offer): URL da foto inválida ou insegura.");
                }
                foreach (['price_brl', 'was_price_brl'] as $priceKey) {
                    if (isset($data[$priceKey]) && $data[$priceKey] !== '' && (!is_numeric($data[$priceKey]) || (float)$data[$priceKey] < 0.0)) {
                        throw new InvalidArgumentException("Bloco #{$pos} (product_offer): campo '{$priceKey}' deve ser numérico e não negativo.");
                    }
                }
                break;

            case 'affiliate_offer':
                $aUrl = trim((string)($data['affiliate_url'] ?? ''));
                if ($aUrl !== '') {
                    $cleanAff = BlogUrlSanitizer::sanitizeHttpOrLocalPath($aUrl);
                    if ($cleanAff === '' || preg_match('#^https?://#i', $cleanAff) !== 1) {
                        $preview = mb_substr(preg_replace('/\s+/', ' ', $aUrl) ?? $aUrl, 0, 60, 'UTF-8');
                        throw new InvalidArgumentException("Bloco #{$pos} (affiliate_offer): URL de afiliado inválida ou insegura (recebido: \"{$preview}\") — use https://...");
                    }
                }
                $aImg = trim((string)($data['image_url'] ?? ''));
                if ($aImg !== '' && BlogUrlSanitizer::sanitizeHttpOrLocalPath($aImg) === '') {
                    throw new InvalidArgumentException("Bloco #{$pos} (affiliate_offer): URL da foto inválida ou insegura.");
                }
                break;

            case 'cta_banner':
                $cUrl = trim((string)($data['cta_url'] ?? ''));
                if ($cUrl !== '' && BlogUrlSanitizer::sanitizeHttpOrLocalPath($cUrl) === '') {
                    throw new InvalidArgumentException("Bloco #{$pos} (cta_banner): URL de destino inválida ou insegura.");
                }
                break;

            case 'divider':
                $variant = strtolower(trim((string)($data['variant'] ?? 'gold')));
                if ($variant !== '' && !in_array($variant, \DomainSystem\Plugins\domain_blog\Blocks\DividerBlockRenderer::ALLOWED_VARIANTS, true)) {
                    throw new InvalidArgumentException("Bloco #{$pos} (divider): variante inválida.");
                }
                break;

            case 'table':
                $rows = \DomainSystem\Plugins\domain_blog\Blocks\TableBlockRenderer::parseRows($data['rows'] ?? []);
                if (count($rows) > 100) {
                    throw new InvalidArgumentException("Bloco #{$pos} (table): limite máximo de 100 linhas excedido.");
                }
                break;

            case 'faq':
                if (isset($data['items']) && !is_array($data['items'])) {
                    throw new InvalidArgumentException("Bloco #{$pos} (faq): campo 'items' deve ser uma lista.");
                }
                if (is_array($data['items'] ?? null)) {
                    foreach ($data['items'] as $qi => $item) {
                        if (!is_array($item)) {
                            $qNum = (int)$qi + 1;
                            throw new InvalidArgumentException("Bloco #{$pos} (faq): pergunta #{$qNum} malformada.");
                        }
                    }
                }
                break;

            case 'callout':
                $cVariant = strtolower(trim((string)($data['variant'] ?? 'tip')));
                if ($cVariant !== '' && !in_array($cVariant, \DomainSystem\Plugins\domain_blog\Blocks\CalloutBlockRenderer::ALLOWED_VARIANTS, true)) {
                    throw new InvalidArgumentException("Bloco #{$pos} (callout): variante inválida (use tip, warning, summary ou danger).");
                }
                $cText = (string)($data['text'] ?? '');
                if (mb_strlen($cText, 'UTF-8') > self::MAX_TEXT_LENGTH) {
                    throw new InvalidArgumentException("Bloco #{$pos} (callout) excede o limite de caracteres.");
                }
                break;

            case 'review_verdict':
                if (isset($data['score']) && trim((string)$data['score']) !== '') {
                    $sNorm = str_replace(',', '.', trim((string)$data['score']));
                    if (!is_numeric($sNorm) || (float)$sNorm < 0.0 || (float)$sNorm > 10.0) {
                        throw new InvalidArgumentException("Bloco #{$pos} (review_verdict): nota deve estar entre 0 e 10.");
                    }
                }
                break;

            case 'comparison_grid':
                if (isset($data['items']) && !is_array($data['items'])) {
                    throw new InvalidArgumentException("Bloco #{$pos} (comparison_grid): campo 'items' deve ser uma lista.");
                }
                if (is_array($data['items'] ?? null)) {
                    foreach ($data['items'] as $ci => $cItem) {
                        if (!is_array($cItem)) {
                            $cNum = (int)$ci + 1;
                            throw new InvalidArgumentException("Bloco #{$pos} (comparison_grid): item #{$cNum} malformado.");
                        }
                        foreach (['image_url', 'cta_url'] as $uKey) {
                            $uVal = trim((string)($cItem[$uKey] ?? ''));
                            if ($uVal !== '' && BlogUrlSanitizer::sanitizeHttpOrLocalPath($uVal) === '') {
                                $cNum = (int)$ci + 1;
                                throw new InvalidArgumentException("Bloco #{$pos} (comparison_grid): URL '{$uKey}' inválida no item #{$cNum}.");
                            }
                        }
                    }
                }
                break;

            case 'coupon_box':
                $cpUrl = trim((string)($data['cta_url'] ?? ''));
                if ($cpUrl !== '' && BlogUrlSanitizer::sanitizeHttpOrLocalPath($cpUrl) === '') {
                    throw new InvalidArgumentException("Bloco #{$pos} (coupon_box): URL de destino inválida ou insegura.");
                }
                break;

            case 'steps':
                $stepItems = \DomainSystem\Plugins\domain_blog\Blocks\StepsBlockRenderer::parseSteps($data['items'] ?? [], 31);
                if (count($stepItems) > 30) {
                    throw new InvalidArgumentException("Bloco #{$pos} (steps): limite máximo de 30 passos excedido.");
                }
                break;

            case 'toc':
                if (isset($data['max_level']) && !is_numeric($data['max_level'])) {
                    throw new InvalidArgumentException("Bloco #{$pos} (toc): max_level inválido.");
                }
                break;
        }
    }
}
