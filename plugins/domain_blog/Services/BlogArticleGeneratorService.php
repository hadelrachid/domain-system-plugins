<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Services;

use DomainSystem\Plugins\domain_blog\Contracts\BlogAiConfigurationInterface;
use DomainSystem\Plugins\domain_blog\Contracts\BlogAiHttpGatewayInterface;
use DomainSystem\Plugins\domain_blog\Contracts\BlogArticleGeneratorInterface;
use DomainSystem\Plugins\domain_blog\Contracts\BlogBlueprintImporterInterface;
use DomainSystem\Plugins\domain_blog\Contracts\BlogPromptKitBuilderInterface;
use DomainSystem\Plugins\domain_blog\Contracts\ProductContextProviderInterface;
use DomainSystem\Plugins\domain_blog\DTO\BlogPostDto;
use Throwable;

/**
 * Orquestrador de Geração de Artigos do DomainBlog (SRP / DIP).
 *
 * Reutiliza `BlogPromptKitBuilderInterface` e `BlogBlueprintImporterInterface`
 * (os mesmos contratos do Modo Zero-API) para falar a linguagem oficial da régua de blocos.
 */
final class BlogArticleGeneratorService implements BlogArticleGeneratorInterface
{
    private readonly BlogAiConfigurationInterface $configStore;
    private readonly BlogAiHttpGatewayInterface $httpGateway;
    private readonly BlogPromptKitBuilderInterface $promptBuilder;
    private readonly BlogBlueprintImporterInterface $blueprintImporter;

    /**
     * @param ?callable(string, string, string, string): ?string $aiCaller Opcional para injeção em testes.
     */
    public function __construct(
        private readonly ProductContextProviderInterface $extractor,
        private readonly ContentBlockValidator $validator = new ContentBlockValidator(),
        ?string $configFile = null,
        ?callable $aiCaller = null,
        ?BlogAiConfigurationInterface $configStore = null,
        ?BlogAiHttpGatewayInterface $httpGateway = null,
        ?BlogPromptKitBuilderInterface $promptBuilder = null,
        ?BlogBlueprintImporterInterface $blueprintImporter = null
    ) {
        $this->configStore = $configStore ?? new BlogAiConfigStore($configFile);
        $this->httpGateway = $httpGateway ?? new BlogAiHttpGateway($aiCaller);
        $this->promptBuilder = $promptBuilder ?? new BlogPromptKitBuilder();
        $this->blueprintImporter = $blueprintImporter ?? new BlogBlueprintImporterService($this->validator);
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
                $prompt = $this->promptBuilder->buildPrompt($product, $focusPrompt, $availableCategories);
                // 25s por tentativa (máx. 2 tentativas <= 50s, sempre abaixo do set_time_limit(60))
                $rawJson = $this->httpGateway->call($provider, $apiKey, $model, $prompt, 25);
                if (is_string($rawJson) && trim($rawJson) !== '') {
                    $imported = $this->blueprintImporter->importRawPayload($rawJson, $product, $availableCategories);
                    if (!empty($imported['success']) && !empty($imported['draft'])) {
                        $label = BlogAiConfigStore::PROVIDER_LABELS[$provider] ?? ucfirst($provider);
                        return [
                            'success' => true,
                            'engine'  => $provider . ':' . $model,
                            'message' => "✨ Rascunho redigido por {$label} ({$model}) na régua oficial de blocos! Revise, edite como quiser e salve quando aprovar.",
                            'draft'   => $imported['draft'],
                        ];
                    }
                    $providerError = (string)($imported['message'] ?? 'A IA retornou resposta fora do formato JSON esperado.');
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
                        'a' => 'Você pode adquirir diretamente na loja oficial através dos botões deste guia, com pagamento seguro e código de rastreamento enviado por e-mail.',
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
