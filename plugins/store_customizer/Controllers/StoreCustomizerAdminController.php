<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\store_customizer\Controllers;

use DomainSystem\Core\Contracts\ResponseInterface;
use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Response;
use DomainSystem\Core\Http\Responses\ViewResponse;
use DomainSystem\Plugins\store_customizer\Contracts\StoreBrandRepositoryInterface;
use DomainSystem\Plugins\store_customizer\DTO\StoreBrandConfigDto;
use Throwable;

/**
 * Controlador Administrativo do Painel White-Label Store Customizer (SRP / DIP).
 */
final class StoreCustomizerAdminController
{
    public function __construct(
        private readonly StoreBrandRepositoryInterface $brandRepo,
        private readonly SessionManagerInterface $session
    ) {
    }

    public function index(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        $brand = $this->brandRepo->load();

        $flashSuccess = $this->session->get('flash_success');
        $flashError = $this->session->get('flash_error');
        $this->session->remove('flash_success');
        $this->session->remove('flash_error');

        $viewFile = dirname(__DIR__) . '/views/admin/index.php';
        $csrfToken = $this->session->getCsrfToken();
        $flashSuccess = is_string($flashSuccess) ? $flashSuccess : null;
        $flashError = is_string($flashError) ? $flashError : null;

        ob_start();
        include $viewFile;
        $html = (string)ob_get_clean();

        return new ViewResponse($html, true);
    }

    public function save(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        $token = (string)$request->input('csrf_token', (string)$request->input('_csrf', ''));
        $expected = (string)$this->session->getCsrfToken();

        if ($token === '' || !hash_equals($expected, $token)) {
            $this->session->set('flash_error', 'Token de segurança inválido. Recarregue a página e tente novamente.');
            return Response::redirect($baseUrl . '/admin/store-customizer');
        }

        try {
            $config = StoreBrandConfigDto::fromArray([
                'store_name'          => $request->input('store_name', ''),
                'tagline'             => $request->input('tagline', ''),
                'logo_url'            => $request->input('logo_url', ''),
                'favicon_url'         => $request->input('favicon_url', ''),
                'og_image_url'        => $request->input('og_image_url', ''),
                'theme_mode'          => $request->input('theme_mode', 'light'),
                'primary_color'       => $request->input('primary_color', '#111827'),
                'accent_color'        => $request->input('accent_color', '#d97706'),
                'top_bar_text'        => $request->input('top_bar_text', ''),
                'hero_title'          => $request->input('hero_title', ''),
                'hero_subtitle'       => $request->input('hero_subtitle', ''),
                'hero_cta_label'      => $request->input('hero_cta_label', ''),
                'hero_cta_url'        => $request->input('hero_cta_url', '/loja'),
                'support_email'       => $request->input('support_email', ''),
                'whatsapp_number'     => $request->input('whatsapp_number', ''),
                'gtm_id'              => $request->input('gtm_id', ''),
                'social_instagram'    => $request->input('social_instagram', ''),
                'social_tiktok'       => $request->input('social_tiktok', ''),
                'social_facebook'     => $request->input('social_facebook', ''),
                'social_youtube'      => $request->input('social_youtube', ''),
                'social_pinterest'    => $request->input('social_pinterest', ''),
                'custom_header_links' => $request->input('custom_header_links', ''),
                'footer_about'        => $request->input('footer_about', ''),
                'footer_legal_notice' => $request->input('footer_legal_notice', ''),
            ]);

            $this->brandRepo->save($config);
            $this->session->set('flash_success', '✅ Identidade visual salva! As alterações já estão refletidas na vitrine.');
        } catch (Throwable $e) {
            $this->session->set('flash_error', 'Erro ao salvar identidade visual: ' . $e->getMessage());
        }

        return Response::redirect($baseUrl . '/admin/store-customizer');
    }
}
