<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Services;

use DomainSystem\Plugins\domain_blog\Contracts\BlogArticleGeneratorInterface;
use DomainSystem\Plugins\domain_blog\Contracts\ProductContextProviderInterface;
use DomainSystem\Plugins\domain_blog\DTO\BlogPostDto;
use Throwable;

/**
 * Orquestrador de Geração de Artigos do DomainBlog (SRP).
 *
 * Responsabilidade única: receber a URL de um produto, consultar o contexto via
 * `ProductContextProviderInterface`, solicitar o rascunho estruturado na linguagem
 * da régua de blocos ao `BlogAiHttpGateway` (com configurações do `BlogAiConfigStore`),
 * validar bloco a bloco pelo `ContentBlockValidator` e acionar fallback estruturado se necessário.
 */
final class BlogArticleGeneratorService implements BlogArticleGeneratorInterface
{
    private readonly BlogAiConfigStore $configStore;
    private readonly BlogAiHttpGateway $httpGateway;

    /**
     * @param ?callable(string, string, string, string): ?string $aiCaller Opcional para injeção em testes.
     */
    public function __construct(
        private readonly ProductContextProviderInterface $extractor,
        private readonly ContentBlockValidator $validator = new ContentBlockValidator(),
        ?string $configFile = null,
        ?callable $aiCaller = null,
        ?BlogAiConfigStore $configStore = null,
        ?BlogAiHttpGateway $httpGateway = null
    ) {
        $this->configStore = $configStore ?? new BlogAiConfigStore($configFile);
        $this->httpGateway = $httpGateway ?? new BlogAiHttpGateway($aiCaller);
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

        $provider = $this->configStore->resolveActiveProvider();
        $apiKey = $provider !== BlogAiConfigStore::PROVIDER_LOCAL ? $this->configStore->resolveProviderApiKey($provider) : '';
        $model = $provider !== BlogAiConfigStore::PROVIDER_LOCAL ? $this->configStore->resolveProviderModel($provider) : 'local';
        $providerError = '';

        if ($provider !== BlogAiConfigStore::PROVIDER_LOCAL && $apiKey !== '') {
            try {
                $prompt = $this->buildBlockLanguagePrompt($product, $focusPrompt, $availableCategories);
                $rawJson = $this->httpGateway->call($provider, $apiKey, $model, $prompt, 50);
                if (is_string($rawJson) && trim($rawJson) !== '') {
                    $parsed = $this->decodeAiJson($rawJson);
                    if (is_array($parsed)) {
                        $draft = $this->normalizeAndValidateDraft($parsed, $product, $availableCategories);
                        if ($draft['blocks'] !== []) {
                            $label = BlogAiConfigStore::PROVIDER_LABELS[$provider] ?? ucfirst($provider);
                            return [
                                'success' => true,
                                'engine'  => $provider . ':' . $model,
                                'message' => "✨ Rascunho redigido por {$label} ({$model}) na régua oficial de blocos! Revise, edite como quiser e salve quando aprovar.",
                                'draft'   => $draft,
                            ];
                        }
                        $providerError = 'A IA respondeu JSON, mas nenhum bloco passou na validação.';
                    } else {
                        $providerError = 'A IA retornou texto fora do formato JSON (possível truncamento).';
                    }
                } else {
                    $providerError = 'A API da IA retornou resposta vazia.';
                }
            } catch (Throwable $e) {
                $providerError = $e->getMessage();
            }
        }

        $fallbackDraft = $this->buildStructuredFallbackDraft($product, $focusPrompt, $availableCategories);
        if ($provider === BlogAiConfigStore::PROVIDER_LOCAL || $apiKey === '') {
            $msg = '⚠️ Modo Estruturado Local usado (nenhuma IA ativa com API Key salva em Blog → 🤖 Configurar IA). Edite o rascunho livremente!';
        } else {
            $label = BlogAiConfigStore::PROVIDER_LABELS[$provider] ?? $provider;
            $msg = "⚠️ {$label} ({$model}) falhou e o rascunho caiu no Fallback Local. Motivo: " . mb_substr($providerError, 0, 180);
        }

        return [
            'success' => true,
            'engine'  => 'structured_fallback',
            'message' => $msg,
            'draft'   => $fallbackDraft,
        ];
    }

    /**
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
5. "image_carousel": {"title": "Título/legenda da galeria", "items": [{"url": "URL real do produto", "caption": "Legenda da foto"}]} (use quando houver 2+ imagens reais do produto)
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

    /**
     * @return ?array<string, mixed>
     */
    private function decodeAiJson(string $raw): ?array
    {
        $clean = trim($raw);
        $clean = (string)preg_replace('/^```(?:json)?\s*/i', '', $clean);
        $clean = (string)preg_replace('/\s*```$/', '', $clean);
        $decoded = json_decode($clean, true);
        if (is_array($decoded)) {
            return $decoded;
        }
        $firstBrace = strpos($clean, '{');
        $lastBrace = strrpos($clean, '}');
        if ($firstBrace !== false && $lastBrace !== false && $lastBrace > $firstBrace) {
            $slice = substr($clean, $firstBrace, $lastBrace - $firstBrace + 1);
            $decoded = json_decode($slice, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return null;
    }

    /**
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
            } elseif ($type === 'image_carousel') {
                if (empty($data['items']) && !empty($data['slides']) && is_array($data['slides'])) {
                    $data['items'] = $data['slides'];
                    unset($data['slides']);
                }
                if (empty($data['title']) && !empty($data['caption']) && is_string($data['caption'])) {
                    $data['title'] = $data['caption'];
                    unset($data['caption']);
                }
                $rawBlocks[$idx]['data'] = $data;
            }
        }

        $blocksOut = [];
        foreach ($rawBlocks as $blk) {
            if (!is_array($blk)) {
                continue;
            }
            try {
                $one = $this->validator->validateAndHydrate([$blk]);
                if (isset($one[0])) {
                    $arr = $one[0]->toArray();
                    $arr['position'] = count($blocksOut);
                    $blocksOut[] = $arr;
                }
            } catch (Throwable) {
                continue;
            }
        }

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
        $safeDescSnippet = $desc !== '' ? $this->truncateCleanSentence($desc, 480) : '';
        $blocks[] = [
            'type' => 'paragraph',
            'data' => [
                'text' => $safeDescSnippet !== ''
                    ? $safeDescSnippet
                    : "O modelo **{$prodTitle}** combina praticidade no uso diário com excelente custo-benefício, sendo uma das opções mais procuradas da categoria **{$category}**.",
            ],
        ];

        if (count($images) >= 2) {
            $items = [];
            foreach (array_slice($images, 0, 8) as $idx => $imgUrl) {
                $items[] = [
                    'url'     => $imgUrl,
                    'caption' => "Detalhe " . ($idx + 1) . " — {$prodTitle}",
                ];
            }
            $blocks[] = [
                'type' => 'image_carousel',
                'data' => [
                    'title' => "Galeria real de fotos — {$prodTitle}",
                    'items' => $items,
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
     * Trunca um texto longo sem cortar palavras ao meio.
     */
    private function truncateCleanSentence(string $text, int $maxLen): string
    {
        $clean = trim((string)preg_replace('/\s+/', ' ', $text));
        if (mb_strlen($clean) <= $maxLen) {
            return $clean;
        }
        $slice = mb_substr($clean, 0, $maxLen);
        $lastSpace = mb_strrpos($slice, ' ');
        if ($lastSpace !== false && $lastSpace > (int)($maxLen * 0.6)) {
            $slice = mb_substr($slice, 0, $lastSpace);
        }
        return rtrim($slice, " ,;:-") . '…';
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
