<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_media\Services;

use DomainSystem\Plugins\domain_media\Contracts\MediaVariantGeneratorInterface;

/**
 * Gerador nativo de variantes otimizadas (`thumb` 160x160 e `gallery` 800x800) via PHP GD em WebP.
 *
 * - Preserva proporção original (sem distorção) e transparência alfa.
 * - Nunca amplia imagens menores que o alvo.
 * - Preserva GIFs animados sem destruir frames.
 * - Fallback gracioso para o binário original caso GD ou WebP não estejam disponíveis.
 */
final class GdMediaVariantGenerator implements MediaVariantGeneratorInterface
{
    public const THUMB_MAX_DIM = 160;
    public const GALLERY_MAX_DIM = 800;
    public const WEBP_QUALITY_THUMB = 78;
    public const WEBP_QUALITY_GALLERY = 82;

    public function __construct(
        private readonly bool $forceDisableGd = false
    ) {
    }

    public function generateVariants(string $binary, string $mime): array
    {
        $origExt = $this->extFromMime($mime);
        $fallback = [
            'body' => $binary,
            'ext'  => $origExt,
            'mime' => $mime,
        ];

        if (
            $this->forceDisableGd
            || !function_exists('imagecreatefromstring')
            || !function_exists('imagewebp')
            || $mime === 'image/gif'
        ) {
            return [
                'original' => $fallback,
                'gallery'  => $fallback,
                'thumb'    => $fallback,
                'resized'  => false,
            ];
        }

        $src = @imagecreatefromstring($binary);
        if (!$src instanceof \GdImage) {
            return [
                'original' => $fallback,
                'gallery'  => $fallback,
                'thumb'    => $fallback,
                'resized'  => false,
            ];
        }

        try {
            $srcW = imagesx($src);
            $srcH = imagesy($src);
            if ($srcW <= 0 || $srcH <= 0) {
                return [
                    'original' => $fallback,
                    'gallery'  => $fallback,
                    'thumb'    => $fallback,
                    'resized'  => false,
                ];
            }

            $galleryBin = $this->resizeToWebp($src, $srcW, $srcH, self::GALLERY_MAX_DIM, self::WEBP_QUALITY_GALLERY);
            $thumbBin = $this->resizeToWebp($src, $srcW, $srcH, self::THUMB_MAX_DIM, self::WEBP_QUALITY_THUMB);

            $gallery = $galleryBin !== null
                ? ['body' => $galleryBin, 'ext' => 'webp', 'mime' => 'image/webp']
                : $fallback;
            $thumb = $thumbBin !== null
                ? ['body' => $thumbBin, 'ext' => 'webp', 'mime' => 'image/webp']
                : $fallback;

            return [
                'original' => $fallback,
                'gallery'  => $gallery,
                'thumb'    => $thumb,
                'resized'  => ($galleryBin !== null || $thumbBin !== null),
            ];
        } finally {
            imagedestroy($src);
        }
    }

    private function resizeToWebp(\GdImage $src, int $srcW, int $srcH, int $maxDim, int $quality): ?string
    {
        $scale = min(1.0, $maxDim / max($srcW, $srcH));
        $dstW = max(1, (int)round($srcW * $scale));
        $dstH = max(1, (int)round($srcH * $scale));

        $dst = imagecreatetruecolor($dstW, $dstH);
        if (!$dst instanceof \GdImage) {
            return null;
        }

        try {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
            imagefilledrectangle($dst, 0, 0, $dstW, $dstH, $transparent);

            imagecopyresampled($dst, $src, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);

            ob_start();
            $ok = @imagewebp($dst, null, $quality);
            $webp = (string)ob_get_clean();

            return ($ok && $webp !== '') ? $webp : null;
        } finally {
            imagedestroy($dst);
        }
    }

    private function extFromMime(string $mime): string
    {
        return match (strtolower(trim($mime))) {
            'image/webp' => 'webp',
            'image/png'  => 'png',
            'image/gif'  => 'gif',
            default      => 'jpg',
        };
    }
}
