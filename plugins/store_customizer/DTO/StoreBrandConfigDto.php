<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\store_customizer\DTO;

/**
 * DTO imutável da Identidade Visual White-Label de uma loja DomainSystem (DIP / SRP).
 * Consumido por temas desacoplados (como `dropstore_theme`) sem acoplamento a arquivos de config.
 */
final readonly class StoreBrandConfigDto
{
    /**
     * @param array<string, string> $socialLinks
     * @param list<array{label: string, url: string}> $customHeaderLinks
     */
    public function __construct(
        public string $storeName = 'Minha Loja Oficial',
        public string $tagline = 'Curadoria Exclusiva & Envio Rastreado',
        public string $logoUrl = '',
        public string $faviconUrl = '',
        public string $ogImageUrl = '',
        public string $themeMode = 'light',
        public string $primaryColor = '#111827',
        public string $accentColor = '#d97706',
        public string $topBarText = '🚚 Envio Rastreado para todo o Brasil • Pagamento 100% Protegido',
        public string $heroTitle = 'Produtos Selecionados para o Seu Dia a Dia',
        public string $heroSubtitle = 'Ofertas escolhidas com carinho, pagamento seguro via Pix ou Cartão e acompanhamento de entrega em tempo real.',
        public string $heroCtaLabel = 'Ver Catálogo Completo',
        public string $heroCtaUrl = '/loja',
        public string $supportEmail = '',
        public string $whatsappNumber = '',
        public string $gtmId = '',
        public array $socialLinks = [],
        public array $customHeaderLinks = [],
        public string $footerAbout = 'Loja online com curadoria dedicada, checkout seguro e suporte humano.',
        public string $footerLegalNotice = ''
    ) {
    }

    public static function defaults(): self
    {
        return new self();
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $defaults = self::defaults();

        $mode = strtolower(trim((string)($data['theme_mode'] ?? $defaults->themeMode)));
        if (!in_array($mode, ['light', 'dark'], true)) {
            $mode = 'light';
        }

        $socialKeys = ['instagram', 'tiktok', 'facebook', 'youtube', 'pinterest'];
        $socialLinks = [];
        $rawSocial = is_array($data['social_links'] ?? null) ? $data['social_links'] : [];
        foreach ($socialKeys as $k) {
            $val = self::sanitizeUrl((string)($rawSocial[$k] ?? ($data['social_' . $k] ?? '')));
            if ($val !== '') {
                $socialLinks[$k] = $val;
            }
        }

        $headerLinks = [];
        $rawHeader = $data['custom_header_links'] ?? [];
        if (is_string($rawHeader) && trim($rawHeader) !== '') {
            // Suporta formato linha por linha: "Label | /url"
            foreach (preg_split('/\r?\n/', trim($rawHeader)) ?: [] as $line) {
                $parts = array_map('trim', explode('|', $line, 2));
                if (count($parts) === 2 && $parts[0] !== '' && $parts[1] !== '') {
                    $safeUrl = self::sanitizeUrlOrPath($parts[1]);
                    if ($safeUrl !== '') {
                        $headerLinks[] = ['label' => mb_substr($parts[0], 0, 40), 'url' => $safeUrl];
                    }
                }
            }
        } elseif (is_array($rawHeader)) {
            foreach ($rawHeader as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $label = trim((string)($item['label'] ?? ''));
                $url = self::sanitizeUrlOrPath((string)($item['url'] ?? ''));
                if ($label !== '' && $url !== '') {
                    $headerLinks[] = ['label' => mb_substr($label, 0, 40), 'url' => $url];
                }
            }
        }

        $gtm = strtoupper(trim((string)($data['gtm_id'] ?? '')));
        if ($gtm !== '' && !preg_match('/^(GTM-[A-Z0-9]+|G-[A-Z0-9]+)$/', $gtm)) {
            $gtm = '';
        }

        $whatsapp = preg_replace('/\D/', '', (string)($data['whatsapp_number'] ?? '')) ?: '';

        $storeName = trim((string)($data['store_name'] ?? ''));
        $heroTitle = trim((string)($data['hero_title'] ?? ''));
        $heroCtaLabel = trim((string)($data['hero_cta_label'] ?? ''));

        return new self(
            storeName: $storeName !== '' ? mb_substr($storeName, 0, 80) : $defaults->storeName,
            tagline: mb_substr(trim((string)($data['tagline'] ?? $defaults->tagline)), 0, 140),
            logoUrl: self::sanitizeUrlOrPath((string)($data['logo_url'] ?? '')),
            faviconUrl: self::sanitizeUrlOrPath((string)($data['favicon_url'] ?? '')),
            ogImageUrl: self::sanitizeUrlOrPath((string)($data['og_image_url'] ?? '')),
            themeMode: $mode,
            primaryColor: self::sanitizeHexColor((string)($data['primary_color'] ?? $defaults->primaryColor), $defaults->primaryColor),
            accentColor: self::sanitizeHexColor((string)($data['accent_color'] ?? $defaults->accentColor), $defaults->accentColor),
            topBarText: mb_substr(trim((string)($data['top_bar_text'] ?? $defaults->topBarText)), 0, 180),
            heroTitle: $heroTitle !== '' ? mb_substr($heroTitle, 0, 140) : $defaults->heroTitle,
            heroSubtitle: mb_substr(trim((string)($data['hero_subtitle'] ?? $defaults->heroSubtitle)), 0, 320),
            heroCtaLabel: $heroCtaLabel !== '' ? mb_substr($heroCtaLabel, 0, 48) : $defaults->heroCtaLabel,
            heroCtaUrl: self::sanitizeUrlOrPath((string)($data['hero_cta_url'] ?? $defaults->heroCtaUrl)) ?: '/loja',
            supportEmail: filter_var(trim((string)($data['support_email'] ?? '')), FILTER_VALIDATE_EMAIL) ? trim((string)$data['support_email']) : '',
            whatsappNumber: $whatsapp,
            gtmId: $gtm,
            socialLinks: $socialLinks,
            customHeaderLinks: array_slice($headerLinks, 0, 8),
            footerAbout: mb_substr(trim((string)($data['footer_about'] ?? $defaults->footerAbout)), 0, 400),
            footerLegalNotice: mb_substr(trim((string)($data['footer_legal_notice'] ?? '')), 0, 220)
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'store_name'          => $this->storeName,
            'tagline'             => $this->tagline,
            'logo_url'            => $this->logoUrl,
            'favicon_url'         => $this->faviconUrl,
            'og_image_url'        => $this->ogImageUrl,
            'theme_mode'          => $this->themeMode,
            'primary_color'       => $this->primaryColor,
            'accent_color'        => $this->accentColor,
            'top_bar_text'        => $this->topBarText,
            'hero_title'          => $this->heroTitle,
            'hero_subtitle'       => $this->heroSubtitle,
            'hero_cta_label'      => $this->heroCtaLabel,
            'hero_cta_url'        => $this->heroCtaUrl,
            'support_email'       => $this->supportEmail,
            'whatsapp_number'     => $this->whatsappNumber,
            'gtm_id'              => $this->gtmId,
            'social_links'        => $this->socialLinks,
            'custom_header_links' => $this->customHeaderLinks,
            'footer_about'        => $this->footerAbout,
            'footer_legal_notice' => $this->footerLegalNotice,
        ];
    }

    private static function sanitizeHexColor(string $color, string $fallback): string
    {
        $color = trim($color);
        if (preg_match('/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', $color)) {
            return strtolower($color);
        }
        return $fallback;
    }

    private static function sanitizeUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $url) && filter_var($url, FILTER_VALIDATE_URL)) {
            return $url;
        }
        return '';
    }

    private static function sanitizeUrlOrPath(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if (str_starts_with($value, '/') && !str_starts_with($value, '//')) {
            return preg_replace('/[\r\n\0"\'<>]/', '', $value) ?: '';
        }
        return self::sanitizeUrl($value);
    }
}
