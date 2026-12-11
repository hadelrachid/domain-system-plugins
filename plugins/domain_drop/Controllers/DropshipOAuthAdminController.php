<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Controllers;

use DomainSystem\Core\Contracts\ResponseInterface;
use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Response;
use DomainSystem\Core\Http\Responses\JsonResponse;
use DomainSystem\Core\Http\Responses\ViewResponse;
use DomainSystem\Plugins\domain_drop\Contracts\AliExpressApiClientInterface;
use DomainSystem\Plugins\domain_drop\Contracts\AliExpressAuthorizationUrlBuilderInterface;
use DomainSystem\Plugins\domain_drop\Contracts\TokenExchangeServiceInterface;
use DomainSystem\Plugins\domain_drop\Services\AtomicConfigStorage;
use Throwable;

/**
 * Controller especializado em Autenticação OAuth2 e Conectividade com AliExpress (SRP).
 */
class DropshipOAuthAdminController
{
    private string $configFile;
    private ?string $basePathRoot = null;

    public function __construct(
        private readonly SessionManagerInterface $session,
        ?string $basePath = null,
        private readonly ?AliExpressApiClientInterface $apiClient = null,
        private readonly ?AliExpressAuthorizationUrlBuilderInterface $authUrlBuilder = null,
        private readonly ?TokenExchangeServiceInterface $tokenExchangeService = null
    ) {
        $root = $basePath ?? (defined('DOMAIN_SYSTEM_ROOT') ? DOMAIN_SYSTEM_ROOT : dirname(__DIR__, 4));
        $this->basePathRoot = $root;
        $this->configFile = $root . '/config/plugins/domain_drop.json';
    }

    public function testConnection(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';

        if (!$this->verifyCsrf($request)) {
            if ($this->isAjaxOrJson($request)) {
                return new JsonResponse(['success' => false, 'status' => 'error', 'message' => 'Token de segurança expirado. Atualize a página e tente novamente.'], 403);
            }
            $this->session->setFlash('error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/dropship/settings');
        }

        $config = $this->loadConfig();
        $appKey = trim((string)$request->input('app_key', $config['app_key'] ?? ''));
        $appSecret = trim((string)$request->input('app_secret', ''));
        if ($appSecret === '' || str_starts_with($appSecret, '***') || str_starts_with($appSecret, '•••')) {
            $appSecret = (string)($config['app_secret'] ?? '');
        }
        $accessToken = trim((string)$request->input('access_token', ''));
        if ($accessToken === '' || str_starts_with($accessToken, '***') || str_starts_with($accessToken, '•••')) {
            $accessToken = (string)($config['access_token'] ?? '');
        }
        $gatewayUrl = (string)($config['gateway_url'] ?? 'https://api-sg.aliexpress.com/sync');

        if ($appKey === '' || $appSecret === '') {
            $msg = '❌ O AppKey e o AppSecret são obrigatórios para testar a conexão com o servidor do AliExpress.';
            if ($this->isAjaxOrJson($request)) {
                return new JsonResponse(['success' => false, 'status' => 'error', 'message' => $msg], 400);
            }
            $this->session->setFlash('error', $msg);
            return Response::redirect($baseUrl . '/admin/dropship/settings');
        }

        try {
            $regionCtx = \DomainSystem\Plugins\domain_drop\Helpers\StoreRegionResolver::resolve();
            $client = ($this->apiClient !== null && !$this->apiClient instanceof \DomainSystem\Plugins\domain_drop\Services\AliExpressApiClient)
                ? $this->apiClient
                : new \DomainSystem\Plugins\domain_drop\Services\AliExpressApiClient(
                    appKey: $appKey,
                    appSecret: $appSecret,
                    gatewayUrl: $gatewayUrl,
                    timeout: 10,
                    accessToken: $accessToken !== '' ? $accessToken : null,
                    defaultShipToCountry: $regionCtx['ship_to_country'],
                    defaultTargetCurrency: $regionCtx['target_currency'],
                    defaultTargetLanguage: $regionCtx['target_language'],
                    defaultLocale: $regionCtx['local']
                );

            // Testa endpoint de detalhes de produto no gateway oficial do AliExpress
            $res = $client->getProductDetails('1005006093867086');

            // Sucesso Total
            $usageStats = (new \DomainSystem\Plugins\domain_drop\Services\ApiUsageTracker($this->basePathRoot))->getUsageStats();
            $msg = "✔️ Conexão e sincronização 100% estabelecidas com o servidor do AliExpress! Protocolo HMAC-SHA256 validado e credenciais operantes.";
            if ($this->isAjaxOrJson($request)) {
                return new JsonResponse([
                    'success'   => true,
                    'status'    => 'ok',
                    'message'   => $msg,
                    'api_usage' => $usageStats,
                ]);
            }

            $this->session->setFlash('success', $msg);
            return Response::redirect($baseUrl . '/admin/dropship/settings');

        } catch (\DomainSystem\Plugins\domain_drop\Exceptions\AliExpressApiException $e) {
            $errCode = (string)$e->type;
            $errMsg = $e->getMessage();

            if (str_contains(strtolower($errMsg), 'access_token') || str_contains($errCode, 'MissingParameter') || str_contains($errCode, 'IllegalAccessToken') || str_contains($errCode, 'InvalidAccessToken') || str_contains($errCode, 'InvalidSession')) {
                $status = 'warning';
                $msg = "⚠️ Conexão física OK com o servidor do AliExpress (api-sg.aliexpress.com), mas a aplicação está em modo TEST ou o Access Token OAuth ainda não foi fornecido. Gere/cole o Access Token no campo abaixo ou clique em 'Apply Online' no portal openservice.aliexpress.com.";
            } elseif (str_contains($errCode, 'InvalidAppKey') || str_contains($errMsg, 'AppKey') || str_contains($errCode, 'IncompleteSignature') || str_contains($errCode, 'Signature')) {
                $status = 'error';
                $msg = "❌ Credenciais inválidas. O servidor do AliExpress rejeitou o AppKey ou AppSecret informados. Verifique se foram digitados corretamente ou gere novas credenciais no portal openservice.aliexpress.com.";
            } else {
                $status = 'warning';
                $msg = "⚠️ Resposta do Servidor AliExpress: {$errMsg}. Verifique as permissões da aplicação no painel de desenvolvedores.";
            }

            if ($this->isAjaxOrJson($request)) {
                $usageStats = (new \DomainSystem\Plugins\domain_drop\Services\ApiUsageTracker($this->basePathRoot))->getUsageStats();
                return new JsonResponse([
                    'success'   => false,
                    'status'    => $status,
                    'message'   => $msg,
                    'code'      => $errCode,
                    'api_usage' => $usageStats,
                ]);
            }

            $this->session->setFlash($status === 'warning' ? 'warning' : 'error', $msg);
            return Response::redirect($baseUrl . '/admin/dropship/settings');
        } catch (Throwable $e) {
            $msg = "❌ Falha de rede ao conectar com o servidor do AliExpress: " . $e->getMessage() . ". Verifique se o servidor possui saída HTTPS para api-sg.aliexpress.com.";
            if ($this->isAjaxOrJson($request)) {
                return new JsonResponse(['success' => false, 'status' => 'error', 'message' => $msg], 500);
            }
            $this->session->setFlash('error', $msg);
            return Response::redirect($baseUrl . '/admin/dropship/settings');
        }
    }

    /**
     * Inicia o fluxo OAuth2 Server-side oficial do AliExpress Open Platform.
     */
    public function oauthAuthorize(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $config = $this->loadConfig();
        $appKey = trim((string)($config['app_key'] ?? ''));
        $appSecret = trim((string)($config['app_secret'] ?? ''));

        if ($appKey === '' || $appSecret === '') {
            $this->session->setFlash('error', 'Informe e salve o AppKey e AppSecret antes de autorizar via OAuth2.');
            return Response::redirect($baseUrl . '/admin/dropship/settings');
        }

        $state = $this->generateSignedState($appSecret);
        $this->session->set('dropship_oauth_state', $state);

        $callbackUrl = $this->resolveOAuthCallbackUrl($baseUrl);
        $urlBuilder = $this->authUrlBuilder ?? new \DomainSystem\Plugins\domain_drop\Services\OAuth\AliExpressAuthorizationUrlBuilder($appKey);

        return Response::redirect($urlBuilder->build($callbackUrl, $state));
    }

    /**
     * Recebe o retorno OAuth2 (?code=...) do AliExpress e troca por access_token + refresh_token.
     */
    public function oauthCallback(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $code = trim((string)$request->input('code', ''));
        $state = trim((string)$request->input('state', ''));
        $expectedState = (string)$this->session->get('dropship_oauth_state', '');
        $this->session->remove('dropship_oauth_state');

        $config = $this->loadConfig();
        $appKey = trim((string)($config['app_key'] ?? ''));
        $appSecret = trim((string)($config['app_secret'] ?? ''));

        $isLoggedIn = $this->session->has('user_id');
        $isSuccess = false;
        $errorMessage = null;
        $account = null;
        $expiresInDays = 30;

        // Validação estrita do State OAuth2 (Claude Audit Item 1)
        $isStateValid = false;
        if ($state !== '') {
            if ($expectedState !== '' && hash_equals($expectedState, $state)) {
                $isStateValid = true;
            } elseif ($appSecret !== '' && $this->verifySignedState($state, $appSecret)) {
                $isStateValid = true;
            }
        }

        if (!$isStateValid) {
            $errorMessage = 'Falha de segurança OAuth2 (state inválido, expirado ou ausente). Tente conectar novamente.';
        } elseif ($code === '') {
            $errDesc = trim((string)($request->input('error_description', '') ?: $request->input('error', 'Autorização cancelada ou código ausente.')));
            $errorMessage = 'AliExpress OAuth2 não retornou o código de autorização: ' . $errDesc;
        } else {
            $config = $this->loadConfig();
            $appKey = trim((string)($config['app_key'] ?? ''));
            $appSecret = trim((string)($config['app_secret'] ?? ''));

            if ($appKey === '' || $appSecret === '') {
                $errorMessage = 'AppKey ou AppSecret não configurados para concluir a troca de token OAuth2.';
            } else {
                try {
                    if ($this->tokenExchangeService !== null) {
                        $token = $this->tokenExchangeService->exchangeCode($code);
                    } elseif ($this->apiClient !== null && !$this->apiClient instanceof \DomainSystem\Plugins\domain_drop\Services\AliExpressApiClient) {
                        $tokenData = $this->apiClient->createAccessToken($code);
                        $token = \DomainSystem\Plugins\domain_drop\ValueObjects\AliExpressToken::fromApiResponse($tokenData);
                        $tokenRepo = new \DomainSystem\Plugins\domain_drop\Services\OAuth\ConfigOAuthTokenRepository($this->basePathRoot);
                        $tokenRepo->store($token);
                    } else {
                        $httpClient = new \DomainSystem\Plugins\domain_drop\Services\OAuth\IopSdkHttpClient(
                            appKey: $appKey,
                            appSecret: $appSecret,
                            gatewayUrl: (string)($config['gateway_url'] ?? 'https://api-sg.aliexpress.com/rest')
                        );
                        $tokenRepo = new \DomainSystem\Plugins\domain_drop\Services\OAuth\ConfigOAuthTokenRepository($this->basePathRoot);
                        $service = new \DomainSystem\Plugins\domain_drop\Services\OAuth\TokenExchangeService($httpClient, $tokenRepo);
                        $token = $service->exchangeCode($code);
                    }

                    $account = $token->account;
                    $expiresInDays = max(1, (int)round($token->expiresIn / 86400));
                    $isSuccess = true;
                } catch (Throwable $e) {
                    $errorMessage = 'Falha ao trocar o código OAuth2 pelo Access Token: ' . $e->getMessage();
                }
            }
        }

        // Auditoria em arquivo de log
        try {
            $logDir = dirname($this->configFile, 3) . '/storage/logs';
            if (!is_dir($logDir)) {
                @mkdir($logDir, 0755, true);
            }
            $logLine = sprintf(
                "[%s] IP: %s | Code: %s | State: %s | Status: %s | Msg: %s\n",
                date('Y-m-d H:i:s'),
                (string)($request->server['REMOTE_ADDR'] ?? 'unknown'),
                $code !== '' ? (substr($code, 0, 10) . '...') : 'empty',
                $state,
                $isSuccess ? 'SUCCESS' : 'ERROR',
                $errorMessage ?? 'Access token exchanged and saved successfully'
            );
            @file_put_contents($logDir . '/aliexpress_oauth.log', $logLine, FILE_APPEND);
        } catch (Throwable $e) {
        }

        if ($isSuccess) {
            $this->session->setFlash('success', '✔️ Conta AliExpress autorizada via OAuth2! Access Token salvo com sucesso.');
        } else {
            $this->session->setFlash('error', $errorMessage ?: 'Erro desconhecido na autorização OAuth2.');
        }

        if ($isLoggedIn) {
            return Response::redirect($baseUrl . '/admin/dropship/settings');
        }

        // Renderiza a tela informativa se a sessão não estiver aberta no contexto cross-site
        ob_start();
        $success = $isSuccess;
        $error = $errorMessage;
        $codeSnippet = $code !== '' ? (substr($code, 0, 12) . '...') : null;
        include dirname(__DIR__) . '/views/admin/oauth_status.php';
        $content = ob_get_clean();

        return new ViewResponse($content ?: '', wrapLayout: false);
    }

    public function generateSignedState(string $appSecret): string
    {
        $nonce = bin2hex(random_bytes(16));
        $timestamp = (string)time();
        $payload = $nonce . '.' . $timestamp;
        $sig = hash_hmac('sha256', $payload, $appSecret);
        return $payload . '.' . $sig;
    }

    public function verifySignedState(string $state, string $appSecret, int $ttl = 600): bool
    {
        $parts = explode('.', $state);
        if (count($parts) !== 3) {
            return false;
        }

        $nonce = (string)$parts[0];
        $timestampStr = (string)$parts[1];
        $sig = (string)$parts[2];
        if (!ctype_digit($timestampStr)) {
            return false;
        }

        $timestamp = (int)$timestampStr;
        $now = time();
        if ($timestamp < ($now - $ttl) || $timestamp > ($now + 60)) {
            return false;
        }

        $payload = $nonce . '.' . $timestampStr;
        $expectedSig = hash_hmac('sha256', $payload, $appSecret);

        return hash_equals($expectedSig, $sig);
    }

    private function resolveOAuthCallbackUrl(string $baseUrl): string
    {
        $config = $this->loadConfig();
        $configuredUri = trim((string)($config['oauth_redirect_uri'] ?? ($config['callback_url'] ?? '')));
        if ($configuredUri !== '') {
            return $configuredUri;
        }

        if (str_starts_with($baseUrl, 'http://') || str_starts_with($baseUrl, 'https://')) {
            return rtrim($baseUrl, '/') . '/admin/dropship/callback';
        }
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'
            || (int)($_SERVER['SERVER_PORT'] ?? 80) === 443;
        $scheme = $isHttps ? 'https' : 'http';
        $rawHost = (string)($_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost'));
        $host = preg_match('/^[a-zA-Z0-9.-]+(?::\d{1,5})?$/', $rawHost) ? $rawHost : 'localhost';
        return $scheme . '://' . $host . $baseUrl . '/admin/dropship/callback';
    }

    private function verifyCsrf(Request $request): bool
    {
        $token = (string)$request->input('csrf_token', (string)$request->input('_csrf', (string)($request->server['HTTP_X_CSRF_TOKEN'] ?? '')));
        $expected = (string)$this->session->getCsrfToken();
        return $token !== '' && hash_equals($expected, $token);
    }

    private function isAjaxOrJson(Request $request): bool
    {
        $serverAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
        $serverFetch = !empty($_SERVER['HTTP_SEC_FETCH_DEST']) && $_SERVER['HTTP_SEC_FETCH_DEST'] === 'empty';
        $serverAccept = !empty($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json');
        $reqIsAjax = method_exists($request, 'isAjax') && $request->isAjax();
        return $serverAjax || $serverFetch || $serverAccept || $reqIsAjax;
    }

    private function loadConfig(): array
    {
        $config = AtomicConfigStorage::read($this->configFile);
        if (!empty($config)) {
            return $config;
        }
        return [
            'app_key' => '558628',
            'app_secret' => '',
            'default_markup_percent' => 30.0,
            'min_profit_margin_brl' => 10.0,
        ];
    }
}
