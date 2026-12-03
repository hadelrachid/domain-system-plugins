<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\seo\Controllers;

use DomainSystem\Core\Contracts\ResponseInterface;
use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Response;
use DomainSystem\Core\Http\Responses\JsonResponse;
use DomainSystem\Plugins\seo\Contracts\RedirectRepositoryInterface;
use DomainSystem\Plugins\seo\Contracts\RedirectResolverInterface;

/**
 * Controlador Administrativo de Redirecionamentos 301/302 (SRP / DIP).
 */
class SeoRedirectAdminController
{
    public function __construct(
        private readonly RedirectRepositoryInterface $repository,
        private readonly RedirectResolverInterface $resolver,
        private readonly ?SessionManagerInterface $session = null
    ) {}

    public function index(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        $rules = $this->repository->listAll();

        if ($this->isAjax($request)) {
            return new JsonResponse([
                'success'   => true,
                'redirects' => $rules,
            ]);
        }

        return Response::redirect($baseUrl . '/admin/seo#redirects');
    }

    public function save(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';

        if (!$this->validateCsrf($request)) {
            return $this->respondError($request, $baseUrl, 'Token CSRF inválido ou expirado.', 403);
        }

        $rawSource = trim((string)$request->input('source_path', ''));
        $rawTarget = trim((string)$request->input('target_url', ''));
        $statusCode = (int)$request->input('status_code', 301);
        $statusCode = in_array($statusCode, [301, 302], true) ? $statusCode : 301;

        $sourcePath = $this->resolver->normalizePath($rawSource);
        if ($sourcePath === '' || $sourcePath === '/' || str_starts_with($sourcePath, '/admin')) {
            return $this->respondError(
                $request,
                $baseUrl,
                'Caminho de origem inválido. Informe um caminho público (ex: /produto-antigo) e não utilize / ou /admin.',
                422
            );
        }

        if (!$this->resolver->isSafeTarget($rawTarget)) {
            return $this->respondError(
                $request,
                $baseUrl,
                'URL de destino insegura ou inválida. Use um caminho interno (/destino) ou URL https:// válida.',
                422
            );
        }

        if (!$this->resolver->validateNoLoop($sourcePath, $rawTarget)) {
            return $this->respondError(
                $request,
                $baseUrl,
                'Redirecionamento bloqueado: esta regra criaria um loop infinito (A → B → A).',
                422
            );
        }

        $saved = $this->repository->save($sourcePath, $rawTarget, $statusCode);
        if (!$saved) {
            return $this->respondError($request, $baseUrl, 'Falha ao salvar regra de redirecionamento.', 500);
        }

        $message = "Redirecionamento {$statusCode} salvo: {$sourcePath} → {$rawTarget}";

        if ($this->isAjax($request)) {
            return new JsonResponse([
                'success'   => true,
                'message'   => $message,
                'redirects' => $this->repository->listAll(),
            ]);
        }

        if ($this->session) {
            $this->session->setFlash('success', $message);
        }
        return Response::redirect($baseUrl . '/admin/seo#redirects');
    }

    public function delete(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';

        if (!$this->validateCsrf($request)) {
            return $this->respondError($request, $baseUrl, 'Token CSRF inválido ou expirado.', 403);
        }

        $id = (int)$request->input('id', 0);
        if ($id <= 0) {
            return $this->respondError($request, $baseUrl, 'ID de redirecionamento inválido.', 422);
        }

        $deleted = $this->repository->delete($id);
        if (!$deleted) {
            return $this->respondError($request, $baseUrl, 'Regra de redirecionamento não encontrada.', 404);
        }

        $message = 'Regra de redirecionamento removida com sucesso.';

        if ($this->isAjax($request)) {
            return new JsonResponse([
                'success'   => true,
                'message'   => $message,
                'redirects' => $this->repository->listAll(),
            ]);
        }

        if ($this->session) {
            $this->session->setFlash('success', $message);
        }
        return Response::redirect($baseUrl . '/admin/seo#redirects');
    }

    private function validateCsrf(Request $request): bool
    {
        if ($this->session === null) {
            return false;
        }

        $expected = (string)$this->session->getCsrfToken();
        if ($expected === '') {
            return false;
        }

        $provided = (string)$request->input('csrf_token', '');
        if ($provided === '') {
            $provided = (string)$request->header('X-CSRF-Token');
        }

        return $provided !== '' && hash_equals($expected, $provided);
    }

    private function respondError(Request $request, string $baseUrl, string $message, int $status): ResponseInterface
    {
        if ($this->isAjax($request)) {
            return new JsonResponse([
                'success' => false,
                'message' => $message,
            ], $status);
        }

        if ($this->session) {
            $this->session->setFlash('error', $message);
        }
        return Response::redirect($baseUrl . '/admin/seo#redirects');
    }

    private function isAjax(Request $request): bool
    {
        return str_contains(strtolower((string)$request->header('Accept')), 'application/json')
            || str_contains(strtolower((string)$request->header('X-Requested-With')), 'xmlhttprequest');
    }
}
