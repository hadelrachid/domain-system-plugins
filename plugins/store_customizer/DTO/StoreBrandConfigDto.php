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
        public string $footerLegalNotice = '',
        public string $businessHours = 'Segunda a Sexta, das 09h às 18h',
        public string $aboutPageContent = '',
        public string $privacyPageContent = '',
        public string $termsPageContent = '',
        public string $contactPageIntro = '',
        public string $aboutPageFormat = 'markdown',
        public string $privacyPageFormat = 'markdown',
        public string $termsPageFormat = 'markdown',
        public string $contactPageFormat = 'markdown',
        public bool $enableCardAnimations = true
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

        $socialKeys = ['instagram', 'tiktok', 'facebook', 'youtube', 'pinterest', 'x', 'linkedin', 'telegram'];
        $socialLinks = [];
        $rawSocial = is_array($data['social_links'] ?? null) ? $data['social_links'] : [];
        foreach ($socialKeys as $k) {
            $val = self::sanitizeUrl((string)($rawSocial[$k] ?? ($data['social_' . $k] ?? '')));
            if ($val !== '') {
                $socialLinks[$k] = $val;
            }
        }
        // Suporta formato dinâmico do painel (+ Adicionar Rede Social: social_network[] + social_url[])
        if (is_array($data['social_network'] ?? null) && is_array($data['social_url'] ?? null)) {
            $nets = $data['social_network'];
            $urls = $data['social_url'];
            foreach ($nets as $idx => $netKey) {
                $k = strtolower(trim((string)$netKey));
                if (!in_array($k, $socialKeys, true)) {
                    continue;
                }
                $u = self::sanitizeUrl((string)($urls[$idx] ?? ''));
                if ($u !== '') {
                    $socialLinks[$k] = $u;
                }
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
            footerLegalNotice: mb_substr(trim((string)($data['footer_legal_notice'] ?? '')), 0, 220),
            businessHours: mb_substr(trim((string)($data['business_hours'] ?? $defaults->businessHours)), 0, 120),
            aboutPageContent: mb_substr(trim((string)($data['about_page_content'] ?? '')), 0, 8000),
            privacyPageContent: mb_substr(trim((string)($data['privacy_page_content'] ?? '')), 0, 12000),
            termsPageContent: mb_substr(trim((string)($data['terms_page_content'] ?? '')), 0, 12000),
            contactPageIntro: mb_substr(trim((string)($data['contact_page_intro'] ?? '')), 0, 1200),
            aboutPageFormat: self::sanitizeFormat((string)($data['about_page_format'] ?? 'markdown')),
            privacyPageFormat: self::sanitizeFormat((string)($data['privacy_page_format'] ?? 'markdown')),
            termsPageFormat: self::sanitizeFormat((string)($data['terms_page_format'] ?? 'markdown')),
            contactPageFormat: self::sanitizeFormat((string)($data['contact_page_format'] ?? 'markdown')),
            enableCardAnimations: array_key_exists('enable_card_animations', $data) ? (bool)$data['enable_card_animations'] : true
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'store_name'           => $this->storeName,
            'tagline'              => $this->tagline,
            'logo_url'             => $this->logoUrl,
            'favicon_url'          => $this->faviconUrl,
            'og_image_url'         => $this->ogImageUrl,
            'theme_mode'           => $this->themeMode,
            'primary_color'        => $this->primaryColor,
            'accent_color'         => $this->accentColor,
            'top_bar_text'         => $this->topBarText,
            'hero_title'           => $this->heroTitle,
            'hero_subtitle'        => $this->heroSubtitle,
            'hero_cta_label'       => $this->heroCtaLabel,
            'hero_cta_url'         => $this->heroCtaUrl,
            'support_email'        => $this->supportEmail,
            'whatsapp_number'      => $this->whatsappNumber,
            'gtm_id'               => $this->gtmId,
            'social_links'         => $this->socialLinks,
            'custom_header_links'  => $this->customHeaderLinks,
            'footer_about'         => $this->footerAbout,
            'footer_legal_notice'  => $this->footerLegalNotice,
            'business_hours'       => $this->businessHours,
            'about_page_content'   => $this->aboutPageContent,
            'privacy_page_content' => $this->privacyPageContent,
            'terms_page_content'   => $this->termsPageContent,
            'contact_page_intro'   => $this->contactPageIntro,
            'about_page_format'    => $this->aboutPageFormat,
            'privacy_page_format'  => $this->privacyPageFormat,
            'terms_page_format'      => $this->termsPageFormat,
            'contact_page_format'    => $this->contactPageFormat,
            'enable_card_animations' => $this->enableCardAnimations,
        ];
    }

    public function resolvedAboutContent(): string
    {
        if ($this->aboutPageContent !== '') {
            return $this->aboutPageContent;
        }
        $legalLine = $this->footerLegalNotice !== '' ? "\n\n**Dados institucionais:** {$this->footerLegalNotice}." : '';
        return "A **{$this->storeName}** nasceu com o propósito de oferecer **{$this->tagline}**, combinando curadoria criteriosa de produtos, pagamento protegido e atendimento humano do pedido até a entrega.\n\n{$this->footerAbout}\n\n## Nossos Pilares\n\n- **Curadoria de confiança:** seleção rigorosa de fornecedores e ofertas verificadas.\n- **Compra 100% protegida:** checkout criptografado com Pix e Cartão.\n- **Rastreio transparente:** acompanhamento por e-mail em cada etapa da entrega.{$legalLine}";
    }

    public function resolvedPrivacyContent(): string
    {
        if ($this->privacyPageContent !== '') {
            return $this->privacyPageContent;
        }
        $contact = $this->supportEmail !== '' ? $this->supportEmail : 'nosso canal oficial de atendimento';
        $legal = $this->footerLegalNotice !== '' ? " ({$this->footerLegalNotice})" : '';
        return "A **{$this->storeName}**{$legal} respeita a sua privacidade e trata todos os dados pessoais em conformidade com a **Lei Geral de Proteção de Dados (LGPD — Lei nº 13.709/2018)**.\n\n## 1. Coleta de Dados\nColetamos apenas os dados estritamente necessários para processar pedidos, emitir comprovantes, acompanhar entregas e prestar suporte (nome, e-mail, endereço de entrega, telefone e CPF quando exigido pela transportadora ou gateway de pagamento).\n\n## 2. Segurança e Pagamentos\nTodas as páginas trafegam sob criptografia **HTTPS/SSL**. Dados financeiros de cartão ou Pix são processados diretamente por gateways certificados — não armazenamos dados completos de cartão de crédito em nossos servidores.\n\n## 3. Compartilhamento Estrito\nSeus dados são compartilhados somente com os parceiros indispensáveis para concluir sua compra (intermediadores de pagamento e transportadoras responsáveis pela entrega).\n\n## 4. Seus Direitos (LGPD)\nVocê pode solicitar acesso, correção ou exclusão dos seus dados pessoais a qualquer momento entrando em contato pelo e-mail **{$contact}**.";
    }

    public function resolvedTermsContent(): string
    {
        if ($this->termsPageContent !== '') {
            return $this->termsPageContent;
        }
        $contact = $this->supportEmail !== '' ? $this->supportEmail : 'nosso canal oficial de atendimento';
        return "Ao navegar e realizar compras na **{$this->storeName}**, você concorda com os termos e condições abaixo.\n\n## 1. Pedidos e Estoque\nOs preços e disponibilidades exibidos na loja são atualizados continuamente. A confirmação definitiva ocorre após a aprovação do pagamento pelo gateway selecionado.\n\n## 2. Prazos de Envio e Rastreamento\nTodos os pedidos possuem código de rastreamento e acompanhamento por e-mail. Os prazos estimados são exibidos na página de cada produto antes da compra.\n\n## 3. Direito de Arrependimento e Trocas (CDC)\nEm conformidade com o **Código de Defesa do Consumidor (Art. 49)**, você tem até **7 (sete) dias corridos** após o recebimento para solicitar devolução ou troca em caso de arrependimento, defeito ou divergência.\n\n## 4. Suporte ao Cliente\nEm caso de dúvidas sobre pedidos, prazos ou garantias, nossa equipe atende em **{$this->businessHours}** pelo e-mail **{$contact}**.";
    }

    public function resolvedContactIntro(): string
    {
        if ($this->contactPageIntro !== '') {
            return $this->contactPageIntro;
        }
        return "Precisa de ajuda com um pedido, dúvida sobre medidas ou quer falar com a equipe da **{$this->storeName}**? Escolha um dos nossos canais abaixo ou envie uma mensagem pelo formulário.";
    }

    private static function sanitizeFormat(string $format): string
    {
        $f = strtolower(trim($format));
        return in_array($f, ['text', 'markdown', 'html'], true) ? $f : 'markdown';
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
