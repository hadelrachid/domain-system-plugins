<?php
/**
 * View Pública: Política de Trocas, Devoluções & Reembolso (/politica-de-devolucao)
 * Compatível com o Código de Defesa do Consumidor (CDC) e políticas do Google Merchant Center.
 *
 * @var string $baseUrl
 */
$baseUrl = $baseUrl ?? '';
?>
<section class="ds-policy-page">
    <style>
        .ds-policy-page {
            max-width: 960px;
            margin: 0 auto;
            padding: 32px 16px 64px;
            color: #e2e8f0;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
        }
        .ds-policy-page * { box-sizing: border-box; }
        .ds-policy-hero {
            background: linear-gradient(135deg, rgba(16,185,129,0.12) 0%, rgba(15,20,28,0.95) 100%);
            border: 1px solid rgba(16,185,129,0.35);
            border-radius: 16px;
            padding: 32px 24px;
            margin-bottom: 26px;
            text-align: center;
        }
        .ds-policy-hero h1 { font-size: clamp(1.5rem, 3vw, 2.15rem); font-weight: 800; color: #fff; margin: 0 0 10px 0; }
        .ds-policy-hero p { color: #cbd5e1; font-size: 0.96rem; max-width: 720px; margin: 0 auto; line-height: 1.6; }
        .ds-policy-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 18px;
            margin-bottom: 24px;
        }
        .ds-policy-card {
            background: #0f141c;
            border: 1px solid rgba(255,255,255,0.09);
            border-radius: 12px;
            padding: 22px;
        }
        .ds-policy-card h2 {
            color: #F0D060;
            font-size: 1.05rem;
            font-weight: 800;
            margin: 0 0 10px 0;
        }
        .ds-policy-card p, .ds-policy-card li {
            color: #cbd5e1;
            font-size: 0.92rem;
            line-height: 1.6;
        }
        .ds-policy-card ul { padding-left: 18px; margin: 8px 0 0; }
        .ds-policy-cta {
            text-align: center;
            background: rgba(212,175,55,0.08);
            border: 1px solid rgba(212,175,55,0.3);
            border-radius: 12px;
            padding: 22px;
        }
        .ds-policy-cta a {
            display: inline-block;
            margin: 6px;
            padding: 10px 18px;
            border-radius: 8px;
            font-weight: 800;
            text-decoration: none;
            font-size: 0.9rem;
        }
    </style>

    <header class="ds-policy-hero">
        <h1>🛡️ Política de Trocas, Devoluções &amp; Reembolso</h1>
        <p>Na <strong>RachidD.com</strong> sua compra é 100% protegida pelo Código de Defesa do Consumidor (Art. 49 do CDC). Aceitamos devoluções e trocas de forma simples, transparente e sem custos escondidos.</p>
    </header>

    <div class="ds-policy-grid">
        <article class="ds-policy-card">
            <h2>1. Direito de Arrependimento (7 dias)</h2>
            <p>Você tem até <strong>7 (sete) dias corridos</strong> após o recebimento do pedido para solicitar a devolução ou troca, mesmo sem defeito, desde que o produto esteja sem sinais de uso e na embalagem original com todos os acessórios.</p>
        </article>

        <article class="ds-policy-card">
            <h2>2. Produto com Defeito ou Divergente</h2>
            <p>Caso o item chegue avariado, incompleto, diferente do anunciado ou apresente defeito de fabricação, entre em contato conosco enviando fotos ou um vídeo curto. Garantimos <strong>reenvio gratuito ou reembolso integral</strong>.</p>
        </article>

        <article class="ds-policy-card">
            <h2>3. Custo de Devolução &amp; Reposição</h2>
            <ul>
                <li><strong>Taxa de reposição de estoque:</strong> R$ 0,00 (sem custo).</li>
                <li><strong>Logística reversa:</strong> geramos etiqueta/instruções de postagem pelos Correios ou ponto de devolução sem ônus para o consumidor nos casos previstos pelo CDC.</li>
            </ul>
        </article>

        <article class="ds-policy-card">
            <h2>4. Prazo de Reembolso</h2>
            <ul>
                <li><strong>Pix:</strong> estorno em até <strong>5 dias úteis</strong> após a confirmação da devolução ou aprovação da disputa.</li>
                <li><strong>Cartão de Crédito:</strong> estorno solicitado imediatamente à operadora (Mercado Pago / Stripe / PayPal), constando na fatura seguinte conforme o banco emissor.</li>
            </ul>
        </article>
    </div>

    <div class="ds-policy-cta">
        <h2 style="color:#fff;margin:0 0 8px;font-size:1.1rem;">Como Solicitar sua Troca ou Devolução?</h2>
        <p style="color:#cbd5e1;font-size:0.92rem;margin:0 0 14px;">
            Abra uma solicitação direto pelo seu painel em <strong>Minha Conta</strong> ou envie um e-mail para <a href="mailto:contato@rachidd.com" style="color:#F0D060;padding:0;margin:0;">contato@rachidd.com</a> informando o número do pedido.
        </p>
        <a href="<?= htmlspecialchars($baseUrl) ?>/minha-conta" style="background:linear-gradient(135deg,#F0D060,#D4AF37);color:#0b0f17;">📦 Acessar Minha Conta</a>
        <a href="<?= htmlspecialchars($baseUrl) ?>/politica-de-envio" style="background:rgba(255,255,255,0.08);border:1px solid rgba(255,255,255,0.18);color:#fff;">🚚 Ver Política de Envio</a>
        <p style="color:#94a3b8;font-size:0.8rem;margin:14px 0 0;">
            67.761.709 MAURA PEREIRA DE AZEVEDO &bull; CNPJ: 67.761.709/0001-80 &bull; Atendimento: contato@rachidd.com
        </p>
    </div>
</section>
