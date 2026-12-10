<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Controllers;

use DomainSystem\Core\Contracts\ResponseInterface;
use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Response;
use DomainSystem\Core\Http\Responses\ViewResponse;
use DomainSystem\Plugins\domain_blog\Contracts\BlogPostRepositoryInterface;
use DomainSystem\Plugins\domain_blog\DTO\BlogPostDto;
use DomainSystem\Plugins\domain_blog\DTO\ContentBlockDto;
use Throwable;

/**
 * Controlador Administrativo do DomainBlog (Artigos, Reviews & Landing Pages em Blocos).
 */
final class BlogAdminController
{
    public function __construct(
        private readonly BlogPostRepositoryInterface $repo,
        private readonly SessionManagerInterface $session
    ) {
    }

    public function index(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        $posts = $this->repo->listAll([], 100, 0);

        $flashSuccess = $this->session->get('flash_success');
        $flashError = $this->session->get('flash_error');
        $this->session->remove('flash_success');
        $this->session->remove('flash_error');

        return new ViewResponse($this->renderView(dirname(__DIR__) . '/views/admin/index.php', [
            'title'        => 'DomainBlog — Artigos & Landing Pages',
            'baseUrl'      => $baseUrl,
            'posts'        => $posts,
            'csrfToken'    => $this->session->getCsrfToken(),
            'flashSuccess' => is_string($flashSuccess) ? $flashSuccess : null,
            'flashError'   => is_string($flashError) ? $flashError : null,
        ]), true);
    }

    public function create(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        $defaultType = strtolower(trim((string)$request->input('type', BlogPostDto::TYPE_ARTICLE)));
        if (!in_array($defaultType, [BlogPostDto::TYPE_ARTICLE, BlogPostDto::TYPE_LANDING_PAGE], true)) {
            $defaultType = BlogPostDto::TYPE_ARTICLE;
        }

        return new ViewResponse($this->renderView(dirname(__DIR__) . '/views/admin/editor.php', [
            'title'     => 'Novo Conteúdo — DomainBlog',
            'baseUrl'   => $baseUrl,
            'post'      => new BlogPostDto(title: '', slug: '', type: $defaultType),
            'csrfToken' => $this->session->getCsrfToken(),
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

        return new ViewResponse($this->renderView(dirname(__DIR__) . '/views/admin/editor.php', [
            'title'     => 'Editar: ' . $post->title,
            'baseUrl'   => $baseUrl,
            'post'      => $post,
            'csrfToken' => $this->session->getCsrfToken(),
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

            $post = new BlogPostDto(
                title: $title,
                slug: $slug,
                type: $type,
                excerpt: trim((string)$request->input('excerpt', '')),
                coverImageUrl: $safeCover,
                category: trim((string)$request->input('category', 'Geral')) ?: 'Geral',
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
