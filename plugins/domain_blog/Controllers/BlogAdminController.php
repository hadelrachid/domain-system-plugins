<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Controllers;

use DomainSystem\Core\Contracts\ResponseInterface;
use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Response;
use DomainSystem\Core\Http\Responses\ViewResponse;
use DomainSystem\Plugins\domain_blog\Contracts\BlogCategoryRepositoryInterface;
use DomainSystem\Plugins\domain_blog\Contracts\BlogPostRepositoryInterface;
use DomainSystem\Plugins\domain_blog\DTO\BlogCategoryDto;
use DomainSystem\Plugins\domain_blog\DTO\BlogPostDto;
use DomainSystem\Plugins\domain_blog\DTO\ContentBlockDto;
use DomainSystem\Plugins\domain_blog\Services\BlogReadingTimeCalculator;
use Throwable;

/**
 * Controlador Administrativo do DomainBlog (Lista de Artigos, Categorias & Editor em Blocos).
 */
final class BlogAdminController
{
    private readonly BlogReadingTimeCalculator $readingTime;

    public function __construct(
        private readonly BlogPostRepositoryInterface $repo,
        private readonly SessionManagerInterface $session,
        private readonly ?BlogCategoryRepositoryInterface $categoryRepo = null,
        ?BlogReadingTimeCalculator $readingTime = null
    ) {
        $this->readingTime = $readingTime ?? new BlogReadingTimeCalculator();
    }

    public function index(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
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
        if (in_array($filterStatus, ['draft', 'published'], true)) {
            $filters['status'] = $filterStatus;
        }
        if ($filterQ !== '') {
            $filters['q'] = $filterQ;
        }

        $posts = $this->repo->listAll($filters, 100, 0);
        $categories = $this->categoryRepo !== null ? $this->categoryRepo->listAll() : [];

        $flashSuccess = $this->session->get('flash_success');
        $flashError = $this->session->get('flash_error');
        $this->session->remove('flash_success');
        $this->session->remove('flash_error');

        return new ViewResponse($this->renderView(dirname(__DIR__) . '/views/admin/index.php', [
            'title'        => 'DomainBlog — Artigos & Landing Pages',
            'baseUrl'      => $baseUrl,
            'posts'        => $posts,
            'categories'   => $categories,
            'filterCat'    => $filterCat,
            'filterType'   => $filterType,
            'filterStatus' => $filterStatus,
            'filterQ'      => $filterQ,
            'readingTime'  => $this->readingTime,
            'csrfToken'    => $this->session->getCsrfToken(),
            'flashSuccess' => is_string($flashSuccess) ? $flashSuccess : null,
            'flashError'   => is_string($flashError) ? $flashError : null,
        ]), true);
    }

    public function categories(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        $categories = $this->categoryRepo !== null ? $this->categoryRepo->listAll() : [];

        $flashSuccess = $this->session->get('flash_success');
        $flashError = $this->session->get('flash_error');
        $this->session->remove('flash_success');
        $this->session->remove('flash_error');

        return new ViewResponse($this->renderView(dirname(__DIR__) . '/views/admin/categories.php', [
            'title'        => 'Categorias do Blog — DomainBlog',
            'baseUrl'      => $baseUrl,
            'categories'   => $categories,
            'csrfToken'    => $this->session->getCsrfToken(),
            'flashSuccess' => is_string($flashSuccess) ? $flashSuccess : null,
            'flashError'   => is_string($flashError) ? $flashError : null,
        ]), true);
    }

    public function saveCategory(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        $token = (string)$request->input('csrf_token', (string)$request->input('_csrf', ''));
        if ($token === '' || !hash_equals((string)$this->session->getCsrfToken(), $token)) {
            $this->session->set('flash_error', 'Token de segurança inválido.');
            return Response::redirect($baseUrl . '/admin/blog/categories');
        }

        if ($this->categoryRepo === null) {
            $this->session->set('flash_error', 'Repositório de categorias indisponível.');
            return Response::redirect($baseUrl . '/admin/blog/categories');
        }

        try {
            $name = trim((string)$request->input('name', ''));
            if (mb_strlen($name) < 2) {
                throw new \InvalidArgumentException('Informe um nome com pelo menos 2 caracteres.');
            }
            $rawSlug = trim((string)$request->input('slug', ''));
            $slug = $rawSlug !== '' ? BlogCategoryDto::generateSlug($rawSlug) : BlogCategoryDto::generateSlug($name);
            $desc = trim((string)$request->input('description', ''));
            $color = BlogCategoryDto::sanitizeColor((string)$request->input('color', '#d97706'));

            $this->categoryRepo->save(new BlogCategoryDto(
                name: $name,
                slug: $slug,
                description: $desc,
                color: $color
            ));
            $this->session->set('flash_success', "✅ Categoria \"{$name}\" salva com sucesso.");
        } catch (Throwable $e) {
            $this->session->set('flash_error', 'Erro ao salvar categoria: ' . $e->getMessage());
        }

        return Response::redirect($baseUrl . '/admin/blog/categories');
    }

    public function deleteCategory(Request $request, int|string $id): ResponseInterface
    {
        $id = (int)$id;
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        $token = (string)$request->input('csrf_token', (string)$request->input('_csrf', ''));
        if ($token === '' || !hash_equals((string)$this->session->getCsrfToken(), $token)) {
            $this->session->set('flash_error', 'Token de segurança inválido.');
            return Response::redirect($baseUrl . '/admin/blog/categories');
        }

        if ($this->categoryRepo !== null) {
            $this->categoryRepo->delete($id);
            $this->session->set('flash_success', "🗑️ Categoria #{$id} removida.");
        }
        return Response::redirect($baseUrl . '/admin/blog/categories');
    }

    public function create(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        $defaultType = strtolower(trim((string)$request->input('type', BlogPostDto::TYPE_ARTICLE)));
        if (!in_array($defaultType, [BlogPostDto::TYPE_ARTICLE, BlogPostDto::TYPE_LANDING_PAGE], true)) {
            $defaultType = BlogPostDto::TYPE_ARTICLE;
        }
        $categories = $this->categoryRepo !== null ? $this->categoryRepo->listAll() : [];

        return new ViewResponse($this->renderView(dirname(__DIR__) . '/views/admin/editor.php', [
            'title'      => 'Novo Conteúdo — DomainBlog',
            'baseUrl'    => $baseUrl,
            'post'       => new BlogPostDto(title: '', slug: '', type: $defaultType),
            'categories' => $categories,
            'csrfToken'  => $this->session->getCsrfToken(),
        ]), true);
    }

    public function edit(Request $request, int|string $id): ResponseInterface
    {
        $id = (int)$id;
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        $post = $this->repo->findById($id);
        if ($post === null) {
            $this->session->set('flash_error', "Conteúdo #{$id} não encontrado.");
            return Response::redirect($baseUrl . '/admin/blog');
        }
        $categories = $this->categoryRepo !== null ? $this->categoryRepo->listAll() : [];

        return new ViewResponse($this->renderView(dirname(__DIR__) . '/views/admin/editor.php', [
            'title'      => 'Editar: ' . $post->title,
            'baseUrl'    => $baseUrl,
            'post'       => $post,
            'categories' => $categories,
            'csrfToken'  => $this->session->getCsrfToken(),
        ]), true);
    }

    public function save(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        $token = (string)$request->input('csrf_token', (string)$request->input('_csrf', ''));
        if ($token === '' || !hash_equals((string)$this->session->getCsrfToken(), $token)) {
            $this->session->set('flash_error', 'Token de segurança inválido.');
            return Response::redirect($baseUrl . '/admin/blog');
        }

        try {
            $id = (int)$request->input('id', 0);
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

            $status = strtolower(trim((string)$request->input('status', 'draft')));
            if (!in_array($status, ['draft', 'published'], true)) {
                $status = 'draft';
            }

            $tagsRaw = trim((string)$request->input('tags', ''));
            $tags = array_values(array_filter(array_map('trim', explode(',', $tagsRaw)), static fn (string $v): bool => $v !== ''));

            $blocks = [];
            $blocksJson = (string)$request->input('blocks_json', '[]');
            $decoded = @json_decode($blocksJson, true);
            if (is_array($decoded)) {
                foreach ($decoded as $idx => $rawBlock) {
                    if (is_array($rawBlock)) {
                        $blocks[] = ContentBlockDto::fromArray($rawBlock, (int)$idx);
                    }
                }
            }

            $existing = $id > 0 ? $this->repo->findById($id) : null;

            $rawCover = trim((string)$request->input('cover_image_url', ''));
            $safeCover = '';
            if ($rawCover !== '') {
                if ((str_starts_with($rawCover, '/') && !str_starts_with($rawCover, '//'))
                    || (preg_match('#^https?://#i', $rawCover) && filter_var($rawCover, FILTER_VALIDATE_URL))
                ) {
                    $safeCover = preg_replace('/[\r\n\0"\'<>]/', '', $rawCover) ?: '';
                }
            }

            $categoryName = trim((string)$request->input('category', 'Geral')) ?: 'Geral';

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
                id: $id > 0 ? $id : null
            );

            $savedId = $this->repo->save($post);
            $this->session->set('flash_success', "✅ Conteúdo \"{$title}\" salvo com sucesso (#{$savedId}).");
            return Response::redirect($baseUrl . '/admin/blog/' . $savedId . '/edit');
        } catch (Throwable $e) {
            $this->session->set('flash_error', 'Erro ao salvar conteúdo: ' . $e->getMessage());
            return Response::redirect($baseUrl . '/admin/blog');
        }
    }

    public function delete(Request $request, int|string $id): ResponseInterface
    {
        $id = (int)$id;
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        $token = (string)$request->input('csrf_token', (string)$request->input('_csrf', ''));
        if ($token === '' || !hash_equals((string)$this->session->getCsrfToken(), $token)) {
            $this->session->set('flash_error', 'Token de segurança inválido.');
            return Response::redirect($baseUrl . '/admin/blog');
        }

        $this->repo->delete($id);
        $this->session->set('flash_success', "🗑️ Conteúdo #{$id} excluído.");
        return Response::redirect($baseUrl . '/admin/blog');
    }

    /**
     * @param array<string, mixed> $vars
     */
    private function renderView(string $viewFile, array $vars): string
    {
        extract($vars, EXTR_SKIP);
        ob_start();
        include $viewFile;
        return (string)ob_get_clean();
    }
}
