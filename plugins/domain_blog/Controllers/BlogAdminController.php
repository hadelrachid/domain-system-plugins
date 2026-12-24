<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Controllers;

use DomainSystem\Core\Contracts\ResponseInterface;
use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Response;
use DomainSystem\Core\Http\Responses\JsonResponse;
use DomainSystem\Core\Http\Responses\ViewResponse;
use DomainSystem\Plugins\domain_blog\Contracts\BlogAiConfigurationInterface;
use DomainSystem\Plugins\domain_blog\Contracts\BlogAiProviderTesterInterface;
use DomainSystem\Plugins\domain_blog\Contracts\BlogArticleGeneratorInterface;
use DomainSystem\Plugins\domain_blog\Contracts\BlogBlueprintImporterInterface;
use DomainSystem\Plugins\domain_blog\Contracts\BlogCategoryRepositoryInterface;
use DomainSystem\Plugins\domain_blog\Contracts\BlogPostMetricsRepositoryInterface;
use DomainSystem\Plugins\domain_blog\Contracts\BlogPostRepositoryInterface;
use DomainSystem\Plugins\domain_blog\Contracts\BlogPromptKitBuilderInterface;
use DomainSystem\Plugins\domain_blog\Contracts\ProductContextProviderInterface;
use DomainSystem\Plugins\domain_blog\DTO\BlogCategoryDto;
use DomainSystem\Plugins\domain_blog\DTO\BlogPostDto;
use DomainSystem\Plugins\domain_blog\Services\BlogDateFormatter;
use DomainSystem\Plugins\domain_blog\Services\BlogReadingTimeCalculator;
use DomainSystem\Plugins\domain_blog\Services\BlogUrlSanitizer;
use DomainSystem\Plugins\domain_blog\Services\BlogViewRenderer;
use DomainSystem\Plugins\domain_blog\Services\ContentBlockValidator;
use JsonException;
use Throwable;

/**
 * Controlador Administrativo do DomainBlog (Lista de Artigos, Categorias & Editor em Blocos).
 */
final class BlogAdminController
{
    private readonly BlogReadingTimeCalculator $readingTime;
    private readonly BlogDateFormatter $dateFormatter;
    private readonly BlogViewRenderer $viewRenderer;
    private readonly ContentBlockValidator $blockValidator;

    public function __construct(
        private readonly BlogPostRepositoryInterface $repo,
        private readonly SessionManagerInterface $session,
        private readonly ?BlogCategoryRepositoryInterface $categoryRepo = null,
        ?BlogReadingTimeCalculator $readingTime = null,
        ?BlogDateFormatter $dateFormatter = null,
        ?BlogViewRenderer $viewRenderer = null,
        ?ContentBlockValidator $blockValidator = null,
        private readonly ?BlogArticleGeneratorInterface $articleGenerator = null,
        private readonly ?BlogAiConfigurationInterface $aiConfig = null,
        private readonly ?BlogAiProviderTesterInterface $aiTester = null,
        private readonly ?BlogPromptKitBuilderInterface $promptKitBuilder = null,
        private readonly ?BlogBlueprintImporterInterface $blueprintImporter = null,
        private readonly ?ProductContextProviderInterface $productContextProvider = null
    ) {
        $this->readingTime = $readingTime ?? new BlogReadingTimeCalculator();
        $this->dateFormatter = $dateFormatter ?? new BlogDateFormatter();
        $this->viewRenderer = $viewRenderer ?? new BlogViewRenderer();
        $this->blockValidator = $blockValidator ?? new ContentBlockValidator();
    }

    public function index(Request $request): ResponseInterface
    {
        $baseUrl = $this->resolveBaseUrl();
        $filterCat = trim((string)$request->input('category', ''));
        $filterType = trim((string)$request->input('type', ''));
        $filterStatus = trim((string)$request->input('status', ''));
        $filterQ = trim((string)$request->input('q', ''));

        $filters = [];
        if ($filterCat !== '') {
            $filters['category'] = $filterCat;
        }
        if (in_array($filterType, [BlogPostDto::TYPE_ARTICLE, BlogPostDto::TYPE_LANDING_PAGE], true)) {
            $filters['type'] = $filterType;
        }
        if (in_array($filterStatus, BlogPostDto::ALLOWED_STATUSES, true)) {
            $filters['status'] = $filterStatus;
        }
        if ($filterQ !== '') {
            $filters['q'] = $filterQ;
        }

        $posts = $this->repo->listAll($filters, 100, 0);
        $categories = $this->categoryRepo !== null ? $this->categoryRepo->listAll() : [];
        [$flashSuccess, $flashError] = $this->consumeFlash();

        return new ViewResponse($this->viewRenderer->render(dirname(__DIR__) . '/views/admin/index.php', [
            'baseUrl'       => $baseUrl,
            'posts'         => $posts,
            'categories'    => $categories,
            'filterCat'     => $filterCat,
            'filterType'    => $filterType,
            'filterStatus'  => $filterStatus,
            'filterQ'       => $filterQ,
            'readingTime'   => $this->readingTime,
            'dateFormatter' => $this->dateFormatter,
            'csrfToken'     => $this->session->getCsrfToken(),
            'flashSuccess'  => $flashSuccess,
            'flashError'    => $flashError,
        ]), true);
    }

    public function categories(Request $request): ResponseInterface
    {
        $baseUrl = $this->resolveBaseUrl();
        $categories = $this->categoryRepo !== null ? $this->categoryRepo->listAll() : [];
        $postCounts = $this->repo->countByCategories(false);

        $editId = (int)$request->input('edit', 0);
        $editingCategory = ($editId > 0 && $this->categoryRepo !== null)
            ? $this->categoryRepo->findById($editId)
            : null;

        [$flashSuccess, $flashError] = $this->consumeFlash();

        return new ViewResponse($this->viewRenderer->render(dirname(__DIR__) . '/views/admin/categories.php', [
            'baseUrl'         => $baseUrl,
            'categories'      => $categories,
            'postCounts'      => $postCounts,
            'editingCategory' => $editingCategory,
            'csrfToken'       => $this->session->getCsrfToken(),
            'flashSuccess'    => $flashSuccess,
            'flashError'      => $flashError,
        ]), true);
    }

    public function saveCategory(Request $request): ResponseInterface
    {
        $baseUrl = $this->resolveBaseUrl();
        if (!$this->validateCsrf($request)) {
            $this->session->set('flash_error', 'Token de segurança inválido.');
            return Response::redirect($baseUrl . '/admin/blog/categories');
        }

        if ($this->categoryRepo === null) {
            $this->session->set('flash_error', 'Repositório de categorias indisponível.');
            return Response::redirect($baseUrl . '/admin/blog/categories');
        }

        try {
            $id = (int)$request->input('id', 0);
            $name = trim((string)$request->input('name', ''));
            if (mb_strlen($name) < 2) {
                throw new \InvalidArgumentException('Informe um nome com pelo menos 2 caracteres.');
            }

            $existingByName = $this->categoryRepo->findByName($name);
            if ($existingByName !== null && $existingByName->id !== $id) {
                throw new \InvalidArgumentException("Já existe uma categoria chamada \"{$name}\".");
            }

            $rawSlug = trim((string)$request->input('slug', ''));
            $slug = $rawSlug !== '' ? BlogCategoryDto::generateSlug($rawSlug) : BlogCategoryDto::generateSlug($name);
            $desc = trim((string)$request->input('description', ''));
            $color = BlogCategoryDto::sanitizeColor((string)$request->input('color', '#d97706'));

            $previousCategory = ($id > 0) ? $this->categoryRepo->findById($id) : null;

            $this->categoryRepo->save(new BlogCategoryDto(
                name: $name,
                slug: $slug,
                description: $desc,
                color: $color,
                id: $id > 0 ? $id : null
            ));
            if ($previousCategory !== null && $previousCategory->name !== $name) {
                $this->repo->renameCategory($previousCategory->name, $name);
            }
            $action = $id > 0 ? 'atualizada' : 'criada';
            $this->session->set('flash_success', "✅ Categoria \"{$name}\" {$action} com sucesso.");
        } catch (Throwable $e) {
            $this->session->set('flash_error', 'Erro ao salvar categoria: ' . $e->getMessage());
        }

        return Response::redirect($baseUrl . '/admin/blog/categories');
    }

    public function deleteCategory(Request $request, mixed $id): ResponseInterface
    {
        $id = (int)$id;
        $baseUrl = $this->resolveBaseUrl();
        if (!$this->validateCsrf($request)) {
            $this->session->set('flash_error', 'Token de segurança inválido.');
            return Response::redirect($baseUrl . '/admin/blog/categories');
        }

        if ($this->categoryRepo !== null) {
            $cat = $this->categoryRepo->findById($id);
            if ($cat !== null) {
                $counts = $this->repo->countByCategories(false);
                $linked = $counts[mb_strtolower(trim($cat->name), 'UTF-8')] ?? 0;
                if ($linked > 0) {
                    $this->session->set(
                        'flash_error',
                        "Não é possível excluir \"{$cat->name}\": existem {$linked} artigo(s) vinculado(s). Reatribua-os antes de excluir."
                    );
                    return Response::redirect($baseUrl . '/admin/blog/categories');
                }
            }
            $this->categoryRepo->delete($id);
            $this->session->set('flash_success', "🗑️ Categoria #{$id} removida.");
        }
        return Response::redirect($baseUrl . '/admin/blog/categories');
    }

    public function create(Request $request): ResponseInterface
    {
        $baseUrl = $this->resolveBaseUrl();
        $defaultType = strtolower(trim((string)$request->input('type', BlogPostDto::TYPE_ARTICLE)));
        if (!in_array($defaultType, [BlogPostDto::TYPE_ARTICLE, BlogPostDto::TYPE_LANDING_PAGE], true)) {
            $defaultType = BlogPostDto::TYPE_ARTICLE;
        }
        $categories = $this->categoryRepo !== null ? $this->categoryRepo->listAll() : [];
        [$flashSuccess, $flashError] = $this->consumeFlash();

        $aiSummary = $this->resolveAiSummary();

        return new ViewResponse($this->viewRenderer->render(dirname(__DIR__) . '/views/admin/editor.php', [
            'baseUrl'      => $baseUrl,
            'post'         => new BlogPostDto(title: '', slug: '', type: $defaultType),
            'categories'   => $categories,
            'csrfToken'    => $this->session->getCsrfToken(),
            'flashSuccess' => $flashSuccess,
            'flashError'   => $flashError,
            'aiSummary'    => $aiSummary,
            'aiHasKey'     => !empty($aiSummary['active_ready']),
            'aiModel'      => (string)($aiSummary['active_model'] ?? 'gemini-3.5-flash-lite'),
        ]), true);
    }

    public function edit(Request $request, mixed $id): ResponseInterface
    {
        $id = (int)$id;
        $baseUrl = $this->resolveBaseUrl();
        $post = $this->repo->findById($id);
        if ($post === null) {
            $this->session->set('flash_error', "Conteúdo #{$id} não encontrado.");
            return Response::redirect($baseUrl . '/admin/blog');
        }
        $categories = $this->categoryRepo !== null ? $this->categoryRepo->listAll() : [];
        [$flashSuccess, $flashError] = $this->consumeFlash();
        $aiSummary = $this->resolveAiSummary();

        return new ViewResponse($this->viewRenderer->render(dirname(__DIR__) . '/views/admin/editor.php', [
            'baseUrl'      => $baseUrl,
            'post'         => $post,
            'categories'   => $categories,
            'csrfToken'    => $this->session->getCsrfToken(),
            'flashSuccess' => $flashSuccess,
            'flashError'   => $flashError,
            'aiSummary'    => $aiSummary,
            'aiHasKey'     => !empty($aiSummary['active_ready']),
            'aiModel'      => (string)($aiSummary['active_model'] ?? 'gemini-3.5-flash-lite'),
        ]), true);
    }

    /**
     * Página dedicada de configuração de IA no submenu do Blog: GET /admin/blog/ai-settings
     */
    public function aiSettings(Request $request): ResponseInterface
    {
        $baseUrl = $this->resolveBaseUrl();
        [$flashSuccess, $flashError] = $this->consumeFlash();

        return new ViewResponse($this->viewRenderer->render(dirname(__DIR__) . '/views/admin/ai_settings.php', [
            'baseUrl'      => $baseUrl,
            'csrfToken'    => $this->session->getCsrfToken(),
            'aiSummary'    => $this->resolveAiSummary(),
            'flashSuccess' => $flashSuccess,
            'flashError'   => $flashError,
        ]), true);
    }

    /**
     * Salva provedor ativo e tokens/API Keys (Gemini, ChatGPT, Claude): POST /admin/blog/ai-settings/save
     */
    public function saveAiSettings(Request $request): ResponseInterface
    {
        $baseUrl = $this->resolveBaseUrl();
        if (!$this->validateCsrf($request)) {
            $this->session->set('flash_error', 'Token de segurança inválido.');
            return Response::redirect($baseUrl . '/admin/blog/ai-settings');
        }
        if ($this->aiConfig === null) {
            $this->session->set('flash_error', 'Serviço de configuração de IA indisponível.');
            return Response::redirect($baseUrl . '/admin/blog/ai-settings');
        }

        $ok = $this->aiConfig->saveMultiProviderConfig([
            'provider'            => (string)$request->input('provider', 'gemini'),
            'gemini_api_key'      => (string)$request->input('gemini_api_key', ''),
            'gemini_model'        => (string)$request->input('gemini_model', ''),
            'clear_gemini_key'    => $request->input('clear_gemini_key', '') !== '',
            'openai_api_key'      => (string)$request->input('openai_api_key', ''),
            'openai_model'        => (string)$request->input('openai_model', ''),
            'clear_openai_key'    => $request->input('clear_openai_key', '') !== '',
            'anthropic_api_key'   => (string)$request->input('anthropic_api_key', ''),
            'anthropic_model'     => (string)$request->input('anthropic_model', ''),
            'clear_anthropic_key' => $request->input('clear_anthropic_key', '') !== '',
            'deepseek_api_key'                  => (string)$request->input('deepseek_api_key', ''),
            'deepseek_model'                    => (string)$request->input('deepseek_model', ''),
            'clear_deepseek_key'                => $request->input('clear_deepseek_key', '') !== '',
            'auto_pause_on_product_unavailable' => $request->input('auto_pause_on_product_unavailable', '') !== '',
            'auto_resume_on_product_available'  => $request->input('auto_resume_on_product_available', '') !== '',
        ]);

        if ($ok) {
            $summary = $this->resolveAiSummary();
            $label = (string)($summary['active_label'] ?? 'IA');
            $activeProv = (string)($summary['active_provider'] ?? 'local');
            if ($activeProv !== 'local' && empty($summary['active_ready'])) {
                $this->session->set('flash_success', "✅ Configurações salvas (Provedor: {$label}). Atenção: cole a API Key desse provedor para ativar a geração por IA.");
            } else {
                $this->session->set('flash_success', "✅ Configurações de IA salvas! Provedor ativo: {$label}.");
            }
        } else {
            $this->session->set('flash_error', 'Não foi possível gravar o arquivo de configuração de IA.');
        }

        return Response::redirect($baseUrl . '/admin/blog/ai-settings');
    }

    /**
     * Endpoint AJAX (POST /admin/blog/ai-settings/test): testa conexão real com Gemini, ChatGPT ou Claude.
     */
    public function testAiConnection(Request $request): ResponseInterface
    {
        if (!$this->validateCsrf($request)) {
            return new JsonResponse(['success' => false, 'message' => 'Token de segurança inválido.'], 403);
        }
        if ($this->aiTester === null) {
            return new JsonResponse(['success' => false, 'message' => 'Serviço de teste de IA indisponível.'], 503);
        }

        $provider = strtolower(trim((string)$request->input('provider', '')));
        $overrideKey = trim((string)$request->input('api_key', ''));
        $overrideModel = trim((string)$request->input('model', ''));

        if (function_exists('session_status') && session_status() === PHP_SESSION_ACTIVE) {
            @session_write_close();
        }
        $res = $this->aiTester->testProviderConnection($provider, $overrideKey, $overrideModel);
        return new JsonResponse($res, !empty($res['success']) ? 200 : 422);
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveAiSummary(): array
    {
        if ($this->aiConfig !== null) {
            return $this->aiConfig->getAiConfigSummary();
        }
        return [
            'active_provider' => 'local',
            'active_label'    => 'Modo Estruturado Local (sem API Key)',
            'active_model'    => 'local',
            'active_ready'    => false,
            'providers'       => [],
        ];
    }

    /**
     * Endpoint AJAX (POST /admin/blog/ai-generate): gera rascunho estruturado de artigo
     * a partir do link de um produto da loja, devolvendo JSON para o editor humano revisar e editar.
     */
    public function aiGenerate(Request $request): ResponseInterface
    {
        if (!$this->validateCsrf($request)) {
            return new JsonResponse(['success' => false, 'message' => 'Token de segurança inválido.'], 403);
        }
        if ($this->articleGenerator === null) {
            return new JsonResponse(['success' => false, 'message' => 'Gerador de artigos indisponível.'], 503);
        }

        $productUrl = trim((string)$request->input('product_url', ''));
        $focusPrompt = trim((string)$request->input('focus_prompt', ''));
        if ($productUrl === '') {
            return new JsonResponse(['success' => false, 'message' => 'Informe o link do produto na loja (ex.: https://rachidd.com/produto/...).'], 422);
        }

        $catNames = [];
        if ($this->categoryRepo !== null) {
            foreach ($this->categoryRepo->listAll() as $c) {
                $catNames[] = $c->name;
            }
        }

        // Libera lock da sessão PHP e amplia tempo de execução para chamada externa de IA
        if (function_exists('session_status') && session_status() === PHP_SESSION_ACTIVE) {
            @session_write_close();
        }
        if (PHP_SAPI !== 'cli' && function_exists('set_time_limit')) {
            @set_time_limit(60);
        }

        $res = $this->articleGenerator->generateFromProductUrl($productUrl, $focusPrompt, $catNames);
        return new JsonResponse($res, !empty($res['success']) ? 200 : 422);
    }

    /**
     * Modo Zero-API (POST /admin/blog/prompt-kit): monta o Prompt Kit oficial da régua de blocos
     * (com dados reais do produto quando o link é informado) para colar em qualquer IA gratuita.
     */
    public function buildPromptKit(Request $request): ResponseInterface
    {
        if (!$this->validateCsrf($request)) {
            return new JsonResponse(['success' => false, 'message' => 'Token de segurança inválido.'], 403);
        }

        $builder = $this->promptKitBuilder ?? new \DomainSystem\Plugins\domain_blog\Services\BlogPromptKitBuilder();
        $productUrl = trim((string)$request->input('product_url', ''));
        $focusPrompt = trim((string)$request->input('focus_prompt', ''));
        $selectedCategory = trim((string)$request->input('selected_category', ''));
        $coverImageUrl = BlogUrlSanitizer::sanitizeHttpOrLocalPath((string)$request->input('cover_image_url', ''));

        $rawExtra = $request->input('extra_images', '');
        $extraImages = [];
        if (is_array($rawExtra)) {
            $candidates = $rawExtra;
        } else {
            $rawStr = trim((string)$rawExtra);
            $decodedExtra = $rawStr !== '' ? json_decode($rawStr, true) : null;
            $candidates = is_array($decodedExtra)
                ? $decodedExtra
                : (preg_split('/[\r\n]+/', $rawStr) ?: []);
        }
        foreach ($candidates as $imgUrl) {
            $cleanUrl = BlogUrlSanitizer::sanitizeHttpOrLocalPath((string)$imgUrl);
            if ($cleanUrl !== '' && !in_array($cleanUrl, $extraImages, true)) {
                $extraImages[] = $cleanUrl;
            }
            if (count($extraImages) >= 20) {
                break;
            }
        }

        $productContext = null;
        $productFound = false;
        if ($productUrl !== '' && $this->productContextProvider !== null) {
            $productContext = $this->productContextProvider->extract($productUrl);
            $productFound = is_array($productContext);
        }

        $catNames = [];
        if ($this->categoryRepo !== null) {
            foreach ($this->categoryRepo->listAll() as $c) {
                $catNames[] = $c->name;
            }
        }

        $overrides = [];
        if ($selectedCategory !== '') {
            $overrides['selected_category'] = $selectedCategory;
        }
        if ($coverImageUrl !== '') {
            $overrides['cover_image_url'] = $coverImageUrl;
        }
        if ($extraImages !== []) {
            $overrides['extra_images'] = $extraImages;
        }

        $prompt = $builder->buildPrompt($productContext, $focusPrompt, $catNames, $overrides);

        $details = [];
        if ($selectedCategory !== '') {
            $details[] = 'Categoria: ' . $selectedCategory;
        }
        if ($coverImageUrl !== '') {
            $details[] = 'Capa incluída';
        }
        if ($extraImages !== []) {
            $details[] = count($extraImages) . ' foto(s) extras p/ Carrossel';
        }
        $detailsSuffix = $details !== [] ? ' (' . implode(' · ', $details) . ')' : '';

        $msg = $productFound
            ? "📋 Prompt Kit copiado com os dados reais do produto + manual dos 18 blocos{$detailsSuffix}! Cole no ChatGPT, Gemini, Claude ou DeepSeek."
            : ($productUrl !== ''
                ? "📋 Prompt Kit copiado em modo livre{$detailsSuffix} (link não encontrado no catálogo local). Cole na sua IA preferida!"
                : "📋 Prompt Kit editorial copiado com o manual dos 18 blocos{$detailsSuffix}! Cole na sua IA preferida e traga o JSON de volta.");

        return new JsonResponse([
            'success'            => true,
            'product_found'      => $productFound,
            'extra_images_count' => count($extraImages),
            'prompt'             => $prompt,
            'message'            => $msg,
        ], 200);
    }

    /**
     * Modo Zero-API (POST /admin/blog/import-blueprint): valida o JSON colado de qualquer IA
     * bloco a bloco, blinda URL/preço reais quando houver produto de referência e devolve rascunho.
     */
    public function importBlueprint(Request $request): ResponseInterface
    {
        if (!$this->validateCsrf($request)) {
            return new JsonResponse(['success' => false, 'message' => 'Token de segurança inválido.'], 403);
        }

        $rawBlueprint = trim((string)$request->input('raw_blueprint', ''));
        if ($rawBlueprint === '') {
            return new JsonResponse(['success' => false, 'message' => 'Cole o JSON devolvido pela IA antes de importar.'], 422);
        }

        $importer = $this->blueprintImporter ?? new \DomainSystem\Plugins\domain_blog\Services\BlogBlueprintImporterService($this->blockValidator);
        $productUrl = trim((string)$request->input('product_url', ''));
        $referenceProduct = ($productUrl !== '' && $this->productContextProvider !== null)
            ? $this->productContextProvider->extract($productUrl)
            : null;

        $catNames = [];
        if ($this->categoryRepo !== null) {
            foreach ($this->categoryRepo->listAll() as $c) {
                $catNames[] = $c->name;
            }
        }

        $res = $importer->importRawPayload($rawBlueprint, $referenceProduct, $catNames);
        return new JsonResponse($res, !empty($res['success']) ? 200 : 422);
    }

    public function save(Request $request): ResponseInterface
    {
        $baseUrl = $this->resolveBaseUrl();
        if (!$this->validateCsrf($request)) {
            $this->session->set('flash_error', 'Token de segurança inválido.');
            return Response::redirect($baseUrl . '/admin/blog');
        }

        $id = (int)$request->input('id', 0);

        try {
            $title = trim((string)$request->input('title', ''));
            if (mb_strlen($title) < 3) {
                throw new \InvalidArgumentException('Informe um título com pelo menos 3 caracteres.');
            }

            $rawSlug = trim((string)$request->input('slug', ''));
            $slug = $rawSlug !== '' ? BlogPostDto::generateSlug($rawSlug) : BlogPostDto::generateSlug($title);

            $type = strtolower(trim((string)$request->input('type', BlogPostDto::TYPE_ARTICLE)));
            if (!in_array($type, [BlogPostDto::TYPE_ARTICLE, BlogPostDto::TYPE_LANDING_PAGE], true)) {
                $type = BlogPostDto::TYPE_ARTICLE;
            }

            $status = strtolower(trim((string)$request->input('status', BlogPostDto::STATUS_DRAFT)));
            if (!in_array($status, BlogPostDto::ALLOWED_STATUSES, true)) {
                $status = BlogPostDto::STATUS_DRAFT;
            }

            $tagsRaw = trim((string)$request->input('tags', ''));
            $tags = array_values(array_filter(array_map('trim', explode(',', $tagsRaw)), static fn (string $v): bool => $v !== ''));

            $blocks = [];
            $blocksJson = trim((string)$request->input('blocks_json', '[]'));
            if ($blocksJson !== '') {
                try {
                    $decoded = json_decode($blocksJson, true, 512, JSON_THROW_ON_ERROR);
                } catch (JsonException) {
                    throw new \InvalidArgumentException('Estrutura de blocos (JSON) inválida ou corrompida. Nenhum dado foi sobrescrito.');
                }
                if (!is_array($decoded)) {
                    throw new \InvalidArgumentException('Estrutura de blocos inválida: esperado um array JSON.');
                }
                $blocks = $this->blockValidator->validateAndHydrate($decoded);
            }

            $existing = $id > 0 ? $this->repo->findById($id) : null;
            $safeCover = BlogUrlSanitizer::sanitizeHttpOrLocalPath((string)$request->input('cover_image_url', ''));
            $categoryName = trim((string)$request->input('category', 'Geral')) ?: 'Geral';

            $rawLinkedProductId = (int)$request->input('linked_product_id', 0);
            $linkedProductId = $rawLinkedProductId > 0 ? $rawLinkedProductId : null;

            $post = new BlogPostDto(
                title: $title,
                slug: $slug,
                type: $type,
                excerpt: trim((string)$request->input('excerpt', '')),
                coverImageUrl: $safeCover,
                category: $categoryName,
                tags: $tags,
                blocks: $blocks,
                status: $status,
                publishedAt: $existing?->publishedAt,
                id: $id > 0 ? $id : null,
                linkedProductId: $linkedProductId
            );

            $savedId = $this->repo->save($post);
            $this->session->set('flash_success', "✅ Conteúdo \"{$title}\" salvo com sucesso (#{$savedId}).");
            return Response::redirect($baseUrl . '/admin/blog/' . $savedId . '/edit');
        } catch (Throwable $e) {
            $this->session->set('flash_error', 'Erro ao salvar conteúdo: ' . $e->getMessage());
            $fallback = $id > 0 ? ($baseUrl . '/admin/blog/' . $id . '/edit') : ($baseUrl . '/admin/blog');
            return Response::redirect($fallback);
        }
    }

    public function togglePause(Request $request, mixed $id): ResponseInterface
    {
        $id = (int)$id;
        $baseUrl = $this->resolveBaseUrl();
        $returnTo = strtolower(trim((string)$request->input('return_to', 'list')));
        $redirectUrl = ($returnTo === 'edit' && $id > 0)
            ? ($baseUrl . '/admin/blog/' . $id . '/edit')
            : ($baseUrl . '/admin/blog');

        if (!$this->validateCsrf($request)) {
            $this->session->set('flash_error', 'Token de segurança inválido.');
            return Response::redirect($redirectUrl);
        }

        $post = $this->repo->findById($id);
        if ($post === null) {
            $this->session->set('flash_error', "Conteúdo #{$id} não encontrado.");
            return Response::redirect($baseUrl . '/admin/blog');
        }

        $newStatus = $post->status === BlogPostDto::STATUS_PUBLISHED
            ? BlogPostDto::STATUS_PAUSED
            : BlogPostDto::STATUS_PUBLISHED;

        $updated = new BlogPostDto(
            title: $post->title,
            slug: $post->slug,
            type: $post->type,
            excerpt: $post->excerpt,
            coverImageUrl: $post->coverImageUrl,
            category: $post->category,
            tags: $post->tags,
            blocks: $post->blocks,
            status: $newStatus,
            publishedAt: $post->publishedAt,
            id: $post->id,
            createdAt: $post->createdAt,
            updatedAt: $post->updatedAt
        );

        $this->repo->save($updated);

        if ($newStatus === BlogPostDto::STATUS_PAUSED) {
            $this->session->set(
                'flash_success',
                "⏸️ Post \"{$post->title}\" pausado! Ele foi retirado temporariamente do blog e do sitemap para você trocar os links de produto."
            );
        } else {
            $this->session->set(
                'flash_success',
                "▶️ Post \"{$post->title}\" reativado e publicado no blog!"
            );
        }

        return Response::redirect($redirectUrl);
    }

    public function delete(Request $request, mixed $id): ResponseInterface
    {
        $id = (int)$id;
        $baseUrl = $this->resolveBaseUrl();
        if (!$this->validateCsrf($request)) {
            $this->session->set('flash_error', 'Token de segurança inválido.');
            return Response::redirect($baseUrl . '/admin/blog');
        }

        $this->repo->delete($id);
        $this->session->set('flash_success', "🗑️ Conteúdo #{$id} excluído.");
        return Response::redirect($baseUrl . '/admin/blog');
    }

    public function resetMetrics(Request $request): ResponseInterface
    {
        $baseUrl = $this->resolveBaseUrl();
        if (!$this->validateCsrf($request)) {
            $this->session->set('flash_error', 'Token de segurança inválido.');
            return Response::redirect($baseUrl . '/admin/blog');
        }

        $postId = (int)$request->input('post_id', 0);
        if ($this->repo instanceof BlogPostMetricsRepositoryInterface) {
            $this->repo->resetMetrics($postId > 0 ? $postId : null);
            $this->session->set(
                'flash_success',
                $postId > 0
                    ? '🧹 Métricas deste artigo zeradas com sucesso.'
                    : '🧹 Todas as visitas e cliques do Blog foram zerados com sucesso!'
            );
        }

        return Response::redirect($baseUrl . '/admin/blog');
    }

    private function validateCsrf(Request $request): bool
    {
        $token = (string)$request->input('csrf_token', (string)$request->input('_csrf', ''));
        return $token !== '' && hash_equals((string)$this->session->getCsrfToken(), $token);
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function consumeFlash(): array
    {
        $flashSuccess = $this->session->get('flash_success');
        $flashError = $this->session->get('flash_error');
        $this->session->remove('flash_success');
        $this->session->remove('flash_error');

        return [
            is_string($flashSuccess) ? $flashSuccess : null,
            is_string($flashError) ? $flashError : null,
        ];
    }

    private function resolveBaseUrl(): string
    {
        return defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
    }
}
