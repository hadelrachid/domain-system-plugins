<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Services;

use DomainSystem\Plugins\domain_blog\Contracts\BlogArticleGeneratorInterface;
use DomainSystem\Plugins\domain_blog\DTO\BlogPostDto;
use Throwable;

/**
 * Gerador de Artigos de Blog com IA (Gemini API + Fallback Estruturado Inteligente).
 *
 * Ensina à IA a linguagem oficial da régua de blocos do DomainBlog:
 * heading, paragraph, divider, image, image_carousel, video, table,
 * product_offer, pros_cons, faq e cta_banner.
 *
 * Todo rascunho gerado passa obrigatoriamente pelo ContentBlockValidator antes
 * de ser devolvido ao editor visual para revisão e edição livre do humano.
 */
final class BlogArticleGeneratorService implements BlogArticleGeneratorInterface
{
    private const DEFAULT_GEMINI_MODEL = 'gemini-2.5-flash';

    /** @var ?callable(string, string, string): ?string */
    private $geminiCaller;

    /**
     * @param ?callable(string, string, string): ?string $geminiCaller (apiKey, model, prompt) => rawJsonText
     */
    public function __construct(
        private readonly ProductPageContextExtractor $extractor,
        private readonly ContentBlockValidator $validator = new ContentBlockValidator(),
        private readonly ?string $configFile = null,
        ?callable $geminiCaller = null
    ) {
        $this->geminiCaller = $geminiCaller;
    }

    public function generateFromProductUrl(
        string $productUrl,
        string $focusPrompt = '',
        array $availableCategories = []
    ): array {
        $product = $this->extractor->extract($productUrl);
        if ($product === null) {
            return [
                'success' => false,
                'engine'  => 'none',
                'message' => 'Não foi possível ler os dados deste link. Cole a URL completa de um produto publicado na sua loja (ex.: https://rachidd.com/produto/...).',
            ];
        }

        $apiKey = $this->resolveGeminiApiKey();
        $model = $this->resolveGeminiModel();
        $geminiError = '';

        if ($apiKey !== '') {
            try {
                $prompt = $this->buildBlockLanguagePrompt($product, $focusPrompt, $availableCategories);
                $rawJson = $this->callGemini($apiKey, $model, $prompt);
                if (is_string($rawJson) && trim($rawJson) !== '') {
                    $parsed = $this->decodeAiJson($rawJson);
                    if (is_array($parsed)) {
                        $draft = $this->normalizeAndValidateDraft($parsed, $product, $availableCategories);
                        if ($draft['blocks'] !== []) {
                            return [
                                'success' => true,
                                'engine'  => 'gemini:' . $model,
                                'message' => '✨ Rascunho gerado com Gemini IA seguindo a régua oficial de blocos! Revise, ajuste como quiser e salve quando estiver pronto.',
                                'draft'   => $draft,
                            ];
                        }
                    }
                }
                $geminiError = 'Resposta da Gemini API vazia ou fora do esquema JSON.';
            } catch (Throwable $e) {
                $geminiError = $e->getMessage();
            }
        }

        // Fallback inteligente estruturado (funciona instantaneamente mesmo sem API Key configurada)
        $fallbackDraft = $this->buildStructuredFallbackDraft($product, $focusPrompt, $availableCategories);
        $msg = $apiKey === ''
            ? '✨ Rascunho estruturado montado com os dados reais do produto (configure sua chave Gemini API em "⚙️ Configurar IA" para redação generativa avançada). Edite livremente antes de salvar!'
            : '✨ Rascunho estruturado montado com fallback local (Gemini indisponível: ' . mb_substr($geminiError, 0, 90) . '). Edite livremente antes de salvar!';

        return [
            'success' => true,
            'engine'  => 'structured_fallback',
            'message' => $msg,
            'draft'   => $fallbackDraft,
        ];
    }

    public function hasGeminiApiKey(): bool
    {
        return $this->resolveGeminiApiKey() !== '';
    }

    public function saveAiConfig(string $apiKey, string $model = self::DEFAULT_GEMINI_MODEL): bool
    {
        $path = $this->resolveConfigFilePath();
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $existing = [];
        if (is_file($path)) {
            $dec = json_decode((string)@file_get_contents($path), true);
            if (is_array($dec)) {
                $existing = $dec;
            }
        }
        $existing['gemini_api_key'] = trim($apiKey);
        $cleanModel = trim($model);
        $existing['gemini_model'] = $cleanModel !== '' ? $cleanModel : self::DEFAULT_GEMINI_MODEL;
        $existing['updated_at'] = date('Y-m-d H:i:s');

        $encoded = json_encode($existing, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($encoded === false) {
            return false;
        }
        return @file_put_contents($path, $encoded . "\n", LOCK_EX) !== false;
    }

    public function resolveGeminiModel(): string
    {
        $cfg = $this->loadConfig();
        $m = trim((string)($cfg['gemini_model'] ?? ''));
        return $m !== '' ? $m : self::DEFAULT_GEMINI_MODEL;
    }

    private function resolveGeminiApiKey(): string
    {
        $cfg = $this->loadConfig();
        $fromCfg = trim((string)($cfg['gemini_api_key'] ?? ''));
        if ($fromCfg !== '') {
            return $fromCfg;
        }
        $fromEnv = getenv('GEMINI_API_KEY');
        return is_string($fromEnv) ? trim($fromEnv) : '';
    }

    /**
     * @return array<string, mixed>
     */
    private function loadConfig(): array
    {
        $path = $this->resolveConfigFilePath();
        if (!is_file($path)) {
            return [];
        }
        $dec = json_decode((string)@file_get_contents($path), true);
        return is_array($dec) ? $dec : [];
    }

    private function resolveConfigFilePath(): string
    {
        if ($this->configFile !== null && $this->configFile !== '') {
            return $this->configFile;
        }
        $root = defined('DOMAIN_SYSTEM_ROOT') ? DOMAIN_SYSTEM_ROOT : dirname(__DIR__, 4);
        return $root . '/config/plugins/domain_blog.json';
    }

    /**
     * Prompt oficial que ensina a "Linguagem do DomainBlog" (todos os 11 tipos de blocos da régua).
     *
     * @param array<string, mixed> $product
     * @param array<int, string> $availableCategories
     */
    private function buildBlockLanguagePrompt(array $product, string $focusPrompt, array $availableCategories): string
    {
        $catsList = $availableCategories !== [] ? implode(', ', $availableCategories) : 'Geral';
        $productJson = json_encode([
            'title'             => $product['title'],
            'product_url'       => $product['product_url'],
            'price_brl'         => $product['price_brl'],
            'was_price_brl'     => $product['was_price_brl'],
            'category'          => $product['category'],
            'description'       => $product['description'],
            'main_image'        => $product['main_image'],
            'images'            => $product['images'],
            'variants_sample'   => array_slice((array)($product['variants'] ?? []), 0, 8),
            'delivery_estimate' => $product['delivery_estimate'],
            'rating'            => $product['rating'],
            'badge'             => $product['badge'],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $focusLine = trim($focusPrompt) !== ''
            ? "Foco/palavras-chave adicionais solicitadas pelo editor humano: {$focusPrompt}"
            : 'Foco: artigo de review completo e fundo de funil (SEO Google + Google Ads), persuasivo, honesto e sem promessas exageradas.';

        return <<<PROMPT
Você é o redator-chefe de SEO e conversão do DomainBlog (pt-BR).
Sua tarefa é ler os dados REAIS do produto abaixo e montar um artigo completo usando EXCLUSIVAMENTE a linguagem de blocos da régua do DomainBlog, retornando APENAS um objeto JSON válido (sem markdown ```json).

=== DADOS REAIS DO PRODUTO ===
{$productJson}

Categorias disponíveis no blog: {$catsList}
{$focusLine}

=== LINGUAGEM OFICIAL DA RÉGUA DE BLOCOS DO DOMAINBLOG ===
Cada item em "blocks" DEVE ser {"type": "...", "data": {...}} seguindo um destes tipos:
1. "heading": {"level": 2 ou 3, "text": "Subtítulo otimizado para SEO"}
2. "paragraph": {"text": "Parágrafo envolvente. Aceita **negrito** e listas com '- item'"}
3. "divider": {"variant": "gold" | "subtle" | "dots"}
4. "image": {"url": "URL real do produto", "alt": "Texto alt SEO", "caption": "Legenda"}
5. "image_carousel": {"slides": [{"url": "URL real", "alt": "Alt SEO", "caption": "Legenda"}], "caption": "Legenda geral"} (use quando houver 2+ imagens reais do produto)
6. "table": {"caption": "Título da tabela", "headers": ["Coluna 1", "Coluna 2"], "rows": [["Valor 1", "Valor 2"]]}
7. "product_offer": {"title": "Nome do produto", "product_url": "URL EXATA do produto", "image_url": "URL EXATA da foto principal", "badge": "Selo", "was_price_brl": 0.0, "price_brl": 0.0, "cta_label": "Ver Tamanhos e Comprar Agora →"}
8. "pros_cons": {"pros": ["Ponto positivo 1", "..."], "cons": ["Ponto de atenção 1", "..."]}
9. "faq": {"items": [{"q": "Pergunta frequente de comprador?", "a": "Resposta clara e direta."}]}
10. "cta_banner": {"title": "Chamada final", "subtitle": "Subtítulo persuasivo", "cta_label": "Garantir Oferta na Loja →", "cta_url": "URL EXATA do produto"}

=== REGRAS OBRIGATÓRIAS ===
- NUNCA invente URLs de imagem ou de produto: use SOMENTE as URLs presentes nos dados reais do produto.
- NUNCA invente preços diferentes de price_brl e was_price_brl fornecidos.
- Estruture o artigo com 10 a 14 blocos bem distribuídos: introdução (paragraph), heading H2, benefícios, image_carousel (se houver 2+ fotos) ou image, product_offer no meio do texto, divider ("gold"), table técnica/comparativa, pros_cons, divider ("dots"), faq (4 a 5 perguntas de fundo de funil) e cta_banner final.
- Escolha "category" exatamente entre as categorias disponíveis quando alguma combinar.

=== FORMATO EXATO DA RESPOSTA JSON ===
{
  "title": "Título SEO atraente (55-70 caracteres)",
  "slug": "slug-seo-amigavel",
  "excerpt": "Meta descrição persuasiva (130-155 caracteres)",
  "category": "Categoria escolhida",
  "tags": ["tag1", "tag2", "tag3", "tag4"],
  "blocks": [ ... ]
}
PROMPT;
    }

    private function callGemini(string $apiKey, string $model, string $prompt): ?string
    {
        if ($this->geminiCaller !== null) {
            return ($this->geminiCaller)($apiKey, $model, $prompt);
        }

        if (!function_exists('curl_init')) {
            throw new \RuntimeException('Extensão cURL indisponível no PHP.');
        }

        $endpoint = sprintf(
            'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent?key=%s',
            rawurlencode($model),
            rawurlencode($apiKey)
        );

        $payload = json_encode([
            'contents' => [
                ['parts' => [['text' => $prompt]]],
            ],
            'generationConfig' => [
                'temperature'      => 0.65,
                'responseMimeType' => 'application/json',
            ],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $ch = curl_init($endpoint);
        if ($ch === false) {
            throw new \RuntimeException('Falha ao inicializar cURL para Gemini API.');
        }

        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 35,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        ]);

        $raw = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if (!is_string($raw) || $curlErr !== '') {
            throw new \RuntimeException('Erro de rede na Gemini API: ' . $curlErr);
        }

        $decoded = json_decode($raw, true);
        if ($httpCode < 200 || $httpCode >= 300) {
            $errMsg = is_array($decoded) ? (string)($decoded['error']['message'] ?? "HTTP {$httpCode}") : "HTTP {$httpCode}";
            throw new \RuntimeException($errMsg);
        }

        $text = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? null;
        return is_string($text) ? $text : null;
    }

    /**
     * @return ?array<string, mixed>
     */
    private function decodeAiJson(string $raw): ?array
    {
        $clean = trim($raw);
        $clean = (string)preg_replace('/^```(?:json)?\s*/i', '', $clean);
        $clean = (string)preg_replace('/\s*```$/', '', $clean);
        $decoded = json_decode($clean, true);
        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Sanitiza e valida o rascunho da IA pelo ContentBlockValidator oficial.
     *
     * @param array<string, mixed> $rawDraft
     * @param array<string, mixed> $product
     * @param array<int, string> $availableCategories
     * @return array{title: string, slug: string, excerpt: string, category: string, cover_image_url: string, tags: list<string>, blocks: list<array{type: string, data: array<string, mixed>}>}
     */
    private function normalizeAndValidateDraft(array $rawDraft, array $product, array $availableCategories): array
    {
        $title = trim((string)($rawDraft['title'] ?? ''));
        if ($title === '') {
            $title = $product['title'] . ': Vale a Pena? Análise Completa';
        }
        $slug = BlogPostDto::generateSlug((string)($rawDraft['slug'] ?? $title));
        $excerpt = mb_substr(trim((string)($rawDraft['excerpt'] ?? '')), 0, 220);
        if ($excerpt === '') {
            $excerpt = 'Confira nossa análise completa de ' . $product['title'] . ', detalhes, prós, contras e onde comprar com segurança.';
        }

        $category = $this->resolveBestCategory(
            (string)($rawDraft['category'] ?? $product['category'] ?? 'Geral'),
            $availableCategories
        );

        $tags = [];
        if (is_array($rawDraft['tags'] ?? null)) {
            foreach ($rawDraft['tags'] as $t) {
                $ts = trim((string)$t);
                if ($ts !== '' && !in_array($ts, $tags, true)) {
                    $tags[] = $ts;
                }
            }
        }
        $tags = array_slice($tags, 0, 8);

        $rawBlocks = is_array($rawDraft['blocks'] ?? null) ? $rawDraft['blocks'] : [];
        // Garante que product_offer e cta_banner usem sempre a URL/preços reais do produto
        foreach ($rawBlocks as $idx => $blk) {
            if (!is_array($blk)) {
                continue;
            }
            $type = strtolower(trim((string)($blk['type'] ?? '')));
            $data = is_array($blk['data'] ?? null) ? $blk['data'] : [];
            if ($type === 'product_offer') {
                $data['product_url'] = $product['product_url'];
                if (empty($data['image_url']) && !empty($product['main_image'])) {
                    $data['image_url'] = $product['main_image'];
                }
                if ((float)($product['price_brl'] ?? 0) > 0) {
                    $data['price_brl'] = (float)$product['price_brl'];
                }
                if ((float)($product['was_price_brl'] ?? 0) > (float)($product['price_brl'] ?? 0)) {
                    $data['was_price_brl'] = (float)$product['was_price_brl'];
                }
                $rawBlocks[$idx]['data'] = $data;
            } elseif ($type === 'cta_banner') {
                $data['cta_url'] = $product['product_url'];
                $rawBlocks[$idx]['data'] = $data;
            }
        }

        $validated = $this->validator->validateAndHydrate($rawBlocks);
        $blocksOut = array_map(static fn ($dto): array => $dto->toArray(), $validated);

        return [
            'title'           => $title,
            'slug'            => $slug,
            'excerpt'         => $excerpt,
            'category'        => $category,
            'cover_image_url' => (string)($product['main_image'] ?? ''),
            'tags'            => $tags,
            'blocks'          => $blocksOut,
        ];
    }

    /**
     * Monta um artigo estruturado completo usando todos os blocos principais da régua
     * diretamente a partir dos dados reais do produto (funciona mesmo sem API Key).
     *
     * @param array<string, mixed> $product
     * @param array<int, string> $availableCategories
     * @return array{title: string, slug: string, excerpt: string, category: string, cover_image_url: string, tags: list<string>, blocks: list<array{type: string, data: array<string, mixed>}>}
     */
    private function buildStructuredFallbackDraft(array $product, string $focusPrompt, array $availableCategories): array
    {
        $prodTitle = (string)$product['title'];
        $prodUrl = (string)$product['product_url'];
        $mainImage = (string)($product['main_image'] ?? '');
        $images = is_array($product['images'] ?? null) ? $product['images'] : [];
        $price = round((float)($product['price_brl'] ?? 0.0), 2);
        $wasPrice = round((float)($product['was_price_brl'] ?? 0.0), 2);
        $desc = trim((string)($product['description'] ?? ''));
        $delivery = trim((string)($product['delivery_estimate'] ?? ''));
        $rating = (float)($product['rating'] ?? 4.8);
        $badge = (string)($product['badge'] ?? 'Compra Protegida • Envio Rastreado');

        $articleTitle = mb_strlen($prodTitle) > 52
            ? mb_substr($prodTitle, 0, 49) . '... Vale a Pena? Guia Completo'
            : "{$prodTitle}: Vale a Pena? Review e Guia de Compra";

        $excerpt = "Análise completa de {$prodTitle}: detalhes reais, especificações, prós e contras e link oficial com compra protegida.";
        $category = $this->resolveBestCategory((string)($product['category'] ?? 'Geral'), $availableCategories);

        $blocks = [];
        $blocks[] = [
            'type' => 'paragraph',
            'data' => [
                'text' => "Se você está pesquisando sobre **{$prodTitle}** antes de fechar a compra, reunimos neste guia prático tudo o que realmente importa: acabamento, especificações, pontos fortes, dúvidas frequentes e acesso direto à oferta oficial."
                    . ($focusPrompt !== '' ? "\n\n**Destaque deste guia:** {$focusPrompt}" : ''),
            ],
        ];

        $blocks[] = ['type' => 'heading', 'data' => ['level' => 2, 'text' => "Por que {$prodTitle} chama atenção?"]];
        $blocks[] = [
            'type' => 'paragraph',
            'data' => [
                'text' => $desc !== ''
                    ? mb_substr($desc, 0, 520)
                    : "O modelo **{$prodTitle}** combina praticidade no uso diário com excelente custo-benefício, sendo uma das opções mais procuradas da categoria **{$category}**.",
            ],
        ];

        if (count($images) >= 2) {
            $slides = [];
            foreach (array_slice($images, 0, 8) as $idx => $imgUrl) {
                $slides[] = [
                    'url'     => $imgUrl,
                    'alt'     => "{$prodTitle} — foto " . ($idx + 1),
                    'caption' => "Detalhe " . ($idx + 1) . " — {$prodTitle}",
                ];
            }
            $blocks[] = [
                'type' => 'image_carousel',
                'data' => [
                    'slides'  => $slides,
                    'caption' => "Galeria real de fotos — {$prodTitle}",
                ],
            ];
        } elseif ($mainImage !== '') {
            $blocks[] = [
                'type' => 'image',
                'data' => [
                    'url'     => $mainImage,
                    'alt'     => $prodTitle,
                    'caption' => "Visual oficial de {$prodTitle}",
                ],
            ];
        }

        $blocks[] = [
            'type' => 'product_offer',
            'data' => [
                'title'         => $prodTitle,
                'product_url'   => $prodUrl,
                'image_url'     => $mainImage,
                'badge'         => $badge,
                'was_price_brl' => $wasPrice > $price ? $wasPrice : 0.0,
                'price_brl'     => $price,
                'cta_label'     => 'Ver Detalhes e Comprar Agora →',
            ],
        ];

        $blocks[] = ['type' => 'divider', 'data' => ['variant' => 'gold']];

        $tableRows = [
            ['Produto', $prodTitle],
            ['Categoria', $category],
            ['Avaliação Média', number_format($rating, 1, ',', '.') . ' / 5,0 ★'],
            ['Entrega', $delivery !== '' ? $delivery : 'Envio com código de rastreamento online'],
            ['Garantia', 'Compra Protegida + 7 dias para devolução (CDC Art. 49)'],
        ];
        if ($price > 0) {
            $tableRows[] = ['Preço Atual na Loja', 'R$ ' . number_format($price, 2, ',', '.')];
        }
        $blocks[] = [
            'type' => 'table',
            'data' => [
                'caption' => 'Resumo Técnico e Informações de Compra',
                'headers' => ['Característica', 'Detalhe'],
                'rows'    => $tableRows,
            ],
        ];

        $blocks[] = ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Prós e Pontos de Atenção']];
        $blocks[] = [
            'type' => 'pros_cons',
            'data' => [
                'pros' => [
                    'Ótimo custo-benefício na categoria ' . $category,
                    'Compra 100% protegida com acompanhamento de rastreio',
                    'Avaliação positiva entre compradores (' . number_format($rating, 1, ',', '.') . '★)',
                ],
                'cons' => [
                    'Estoque sujeito à disponibilidade das variações mais procuradas',
                    'Verifique atentamente as especificações/tamanhos antes de finalizar',
                ],
            ],
        ];

        $blocks[] = ['type' => 'divider', 'data' => ['variant' => 'dots']];
        $blocks[] = ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Perguntas Frequentes (FAQ)']];
        $blocks[] = [
            'type' => 'faq',
            'data' => [
                'items' => [
                    [
                        'q' => "Onde comprar {$prodTitle} com segurança?",
                        'a' => 'Você pode adquirir diretamente na loja oficial RachidD.com através dos botões deste guia, com pagamento seguro e código de rastreamento enviado por e-mail.',
                    ],
                    [
                        'q' => 'O pedido acompanha código de rastreio?',
                        'a' => 'Sim! Assim que o pedido é despachado, você recebe o código de rastreio por e-mail e pode acompanhar cada movimentação na página de rastreamento da loja.',
                    ],
                    [
                        'q' => 'Qual é o prazo de entrega estimado?',
                        'a' => $delivery !== '' ? $delivery . '.' : 'O prazo varia conforme a região e a modalidade de envio escolhida no checkout, sempre com acompanhamento passo a passo.',
                    ],
                    [
                        'q' => 'Posso trocar ou devolver se não servir ou não gostar?',
                        'a' => 'Sim, todas as compras contam com garantia de arrependimento de 7 dias após o recebimento (CDC Art. 49) e suporte direto pela loja.',
                    ],
                ],
            ],
        ];

        $blocks[] = [
            'type' => 'cta_banner',
            'data' => [
                'title'     => "Pronto para garantir {$prodTitle}?",
                'subtitle'  => 'Confira disponibilidade atualizada, variações e condições especiais direto na loja oficial.',
                'cta_label' => 'Acessar Oferta Oficial →',
                'cta_url'   => $prodUrl,
            ],
        ];

        $validated = $this->validator->validateAndHydrate($blocks);
        $blocksOut = array_map(static fn ($dto): array => $dto->toArray(), $validated);

        $tags = array_values(array_unique(array_filter([
            $category,
            'Review',
            'Guia de Compra',
            'Oferta',
        ])));

        return [
            'title'           => $articleTitle,
            'slug'            => BlogPostDto::generateSlug($articleTitle),
            'excerpt'         => mb_substr($excerpt, 0, 220),
            'category'        => $category,
            'cover_image_url' => $mainImage,
            'tags'            => $tags,
            'blocks'          => $blocksOut,
        ];
    }

    /**
     * @param array<int, string> $availableCategories
     */
    private function resolveBestCategory(string $candidate, array $availableCategories): string
    {
        $clean = trim($candidate);
        if ($availableCategories === []) {
            return $clean !== '' ? $clean : 'Geral';
        }
        foreach ($availableCategories as $cat) {
            if (mb_strtolower($cat, 'UTF-8') === mb_strtolower($clean, 'UTF-8')) {
                return $cat;
            }
        }
        foreach ($availableCategories as $cat) {
            if ($clean !== '' && (str_contains(mb_strtolower($cat, 'UTF-8'), mb_strtolower($clean, 'UTF-8')) || str_contains(mb_strtolower($clean, 'UTF-8'), mb_strtolower($cat, 'UTF-8')))) {
                return $cat;
            }
        }
        return $availableCategories[0];
    }
}
