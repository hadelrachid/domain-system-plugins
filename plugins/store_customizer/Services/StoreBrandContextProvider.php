<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\store_customizer\Services;

use DomainSystem\Plugins\store_customizer\Contracts\StoreBrandContextProviderInterface;
use DomainSystem\Plugins\store_customizer\Contracts\StoreBrandRepositoryInterface;
use DomainSystem\Plugins\store_customizer\DTO\StoreBrandConfigDto;

/**
 * Resolve o contexto de identidade visual da loja para injeção desacoplada nos hooks do FlexTheme (SRP / DIP).
 */
final class StoreBrandContextProvider implements StoreBrandContextProviderInterface
{
    public function __construct(
        private readonly StoreBrandRepositoryInterface $brandRepo
    ) {
    }

    public function getBrandConfig(): StoreBrandConfigDto
    {
        return $this->brandRepo->load();
    }

    public function buildThemePayload(string $baseUrl = ''): array
    {
        $brand = $this->brandRepo->load();
        $cleanBase = rtrim($baseUrl, '/');

        $payload = $brand->toArray();
        $payload['logo_url_resolved'] = $this->resolveAsset($brand->logoUrl, $cleanBase);
        $payload['favicon_url_resolved'] = $this->resolveAsset($brand->faviconUrl, $cleanBase);
        $payload['og_image_url_resolved'] = $this->resolveAsset($brand->ogImageUrl, $cleanBase);
        $payload['whatsapp_url'] = $brand->whatsappNumber !== ''
            ? 'https://wa.me/' . $brand->whatsappNumber
            : '';
        $aboutResolved = $brand->resolvedAboutContent();
        $privacyResolved = $brand->resolvedPrivacyContent();
        $termsResolved = $brand->resolvedTermsContent();
        $contactResolved = $brand->resolvedContactIntro();

        $payload['about_page_content_resolved'] = $aboutResolved;
        $payload['privacy_page_content_resolved'] = $privacyResolved;
        $payload['terms_page_content_resolved'] = $termsResolved;
        $payload['contact_page_intro_resolved'] = $contactResolved;

        // Quando o conteúdo é padrão (campo customizado vazio), renderiza sempre como Markdown rico
        $payload['about_page_html'] = InstitutionalContentRenderer::render(
            $aboutResolved,
            $brand->aboutPageContent !== '' ? $brand->aboutPageFormat : InstitutionalContentRenderer::FORMAT_MARKDOWN
        );
        $payload['privacy_page_html'] = InstitutionalContentRenderer::render(
            $privacyResolved,
            $brand->privacyPageContent !== '' ? $brand->privacyPageFormat : InstitutionalContentRenderer::FORMAT_MARKDOWN
        );
        $payload['terms_page_html'] = InstitutionalContentRenderer::render(
            $termsResolved,
            $brand->termsPageContent !== '' ? $brand->termsPageFormat : InstitutionalContentRenderer::FORMAT_MARKDOWN
        );
        $payload['contact_page_html'] = InstitutionalContentRenderer::render(
            $contactResolved,
            $brand->contactPageIntro !== '' ? $brand->contactPageFormat : InstitutionalContentRenderer::FORMAT_MARKDOWN
        );

        return $payload;
    }

    private function resolveAsset(string $path, string $cleanBase): string
    {
        if ($path === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }
        return $cleanBase . '/' . ltrim($path, '/');
    }
}
