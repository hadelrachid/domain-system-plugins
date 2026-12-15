<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Services;

use DomainSystem\Plugins\domain_blog\Contracts\BlogPromptKitBuilderInterface;

/**
 * Construtor do Prompt Kit oficial da linguagem de blocos do DomainBlog (`domain_blog.blueprint.v1`).
 * Funciona tanto com contexto real de um produto da loja quanto para artigos editoriais livres.
 */
final class BlogPromptKitBuilder implements BlogPromptKitBuilderInterface
{
    public function buildPrompt(
        ?array $productContext = null,
        string $focusPrompt = '',
        array $availableCategories = []
    ): string {
        $catsList = $availableCategories !== [] ? implode(', ', $availableCategories) : 'Geral';
        $focusLine = trim($focusPrompt) !== ''
            ? "Foco/palavras-chave adicionais solicitadas pelo editor humano: {$focusPrompt}"
            : 'Foco: artigo de review completo e fundo de funil (SEO Google + Google Ads), persuasivo, honesto e sem promessas exageradas.';

        if (is_array($productContext) && !empty($productContext['title'])) {
            $productJson = json_encode([
                'title'             => $productContext['title'] ?? '',
                'product_url'       => $productContext['product_url'] ?? '',
                'price_brl'         => $productContext['price_brl'] ?? 0.0,
                'was_price_brl'     => $productContext['was_price_brl'] ?? 0.0,
                'category'          => $productContext['category'] ?? 'Geral',
                'description'       => $productContext['description'] ?? '',
                'main_image'        => $productContext['main_image'] ?? '',
                'images'            => $productContext['images'] ?? [],
                'variants_sample'   => array_slice((array)($productContext['variants'] ?? []), 0, 8),
                'delivery_estimate' => $productContext['delivery_estimate'] ?? '',
                'rating'            => $productContext['rating'] ?? 4.8,
                'badge'             => $productContext['badge'] ?? '',
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            $contextBlock = "=== DADOS REAIS DO PRODUTO ===\n{$productJson}";
            $extraRule = "- NUNCA invente URLs de imagem ou de produto: use SOMENTE as URLs presentes nos dados reais do produto.\n"
                . "- NUNCA invente preços diferentes de price_brl e was_price_brl fornecidos.\n"
                . "- Estruture o artigo com 10 a 14 blocos bem distribuídos: introdução (paragraph), heading H2, benefícios, image_carousel (se houver 2+ fotos) ou image, product_offer no meio do texto, divider (\"gold\"), table técnica/comparativa, pros_cons, divider (\"dots\"), faq (4 a 5 perguntas de fundo de funil) e cta_banner final.";
        } else {
            $contextBlock = "=== MODO ARTIGO EDITORIAL LIVRE ===\nCrie um artigo completo e aprofundado sobre o tema/palavras-chave informados abaixo.";
            $extraRule = "- NÃO invente URLs falsas de imagem ou vídeo (só use bloco image/image_carousel/video se o editor forneceu URLs reais).\n"
                . "- Estruture o artigo com 8 a 12 blocos bem distribuídos: introdução (paragraph), headings H2/H3, parágrafos ricos, divider (\"gold\" ou \"dots\"), table comparativa, pros_cons e faq (4 a 5 perguntas).";
        }

        return <<<PROMPT
Você é o redator-chefe de SEO e conversão do DomainBlog (pt-BR).
Sua tarefa é montar um artigo completo usando EXCLUSIVAMENTE a linguagem oficial da régua de blocos do DomainBlog (`domain_blog.blueprint.v1`), retornando APENAS um objeto JSON válido (sem explicações antes ou depois).

{$contextBlock}

Categorias disponíveis no blog: {$catsList}
{$focusLine}

=== LINGUAGEM OFICIAL DA RÉGUA DE BLOCOS DO DOMAINBLOG ===
Cada item em "blocks" DEVE ser {"type": "...", "data": {...}} seguindo um destes tipos:
1. "heading": {"level": 2 ou 3, "text": "Subtítulo otimizado para SEO"}
2. "paragraph": {"text": "Parágrafo envolvente. Aceita **negrito** e listas com '- item'"}
3. "divider": {"variant": "gold" | "subtle" | "dots"}
4. "image": {"url": "URL real", "alt": "Texto alt SEO", "caption": "Legenda"}
5. "image_carousel": {"title": "Título/legenda da galeria", "items": [{"url": "URL real", "caption": "Legenda da foto"}]}
6. "video": {"url": "URL oficial YouTube ou Vimeo", "caption": "Legenda/título do vídeo"}
7. "table": {"caption": "Título da tabela", "headers": ["Coluna 1", "Coluna 2"], "rows": [["Valor 1", "Valor 2"]]}
8. "product_offer": {"title": "Nome do produto", "product_url": "URL EXATA do produto", "image_url": "URL EXATA da foto principal", "badge": "Selo", "was_price_brl": 0.0, "price_brl": 0.0, "cta_label": "Ver Tamanhos e Comprar Agora →"}
9. "pros_cons": {"pros": ["Ponto positivo 1", "..."], "cons": ["Ponto de atenção 1", "..."]}
10. "faq": {"items": [{"q": "Pergunta frequente de comprador?", "a": "Resposta clara e direta."}]}
11. "cta_banner": {"title": "Chamada final", "subtitle": "Subtítulo persuasivo", "cta_label": "Garantir Oferta na Loja →", "cta_url": "URL EXATA do produto"}

=== REGRAS OBRIGATÓRIAS ===
{$extraRule}
- Escolha "category" exatamente entre as categorias disponíveis quando alguma combinar.

=== FORMATO EXATO DA RESPOSTA JSON ===
{
  "schema": "domain_blog.blueprint.v1",
  "title": "Título SEO atraente (55-70 caracteres)",
  "slug": "slug-seo-amigavel",
  "excerpt": "Meta descrição persuasiva (130-155 caracteres)",
  "category": "Categoria escolhida",
  "cover_image_url": "URL real da imagem de capa (ou vazio)",
  "tags": ["tag1", "tag2", "tag3", "tag4"],
  "blocks": [ ... ]
}
PROMPT;
    }
}
