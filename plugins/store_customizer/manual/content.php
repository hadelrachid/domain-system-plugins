<?php
$safeBase = htmlspecialchars(rtrim((string)($baseUrl ?? ''), '/'), ENT_QUOTES, 'UTF-8');
?>
<div style="color: var(--text-main, #c5c6c7); font-size: 14px; line-height: 1.75;">
    <p style="margin-top: 0;">
        O <strong>Store Customizer (v1.3.2)</strong> é a central de identidade visual e páginas institucionais do <strong>DomainSystem OS</strong>. Ele permite que qualquer lojista transforme o tema genérico <code>dropstore_theme</code> em uma loja própria e profissional em minutos — sem editar uma única linha de código.
    </p>

    <!-- ATALHOS RÁPIDOS -->
    <div style="display: flex; flex-wrap: wrap; gap: 10px; margin: 16px 0 24px;">
        <a href="<?= $safeBase ?>/admin/store-customizer" style="background: rgba(14, 165, 233, 0.14); border: 1px solid rgba(14, 165, 233, 0.45); color: #38bdf8; padding: 8px 14px; border-radius: 8px; text-decoration: none; font-weight: 700; font-size: 13px;">
            🎨 Abrir Painel do Store Customizer
        </a>
        <a href="<?= $safeBase ?>/admin/themes" style="background: rgba(255, 255, 255, 0.04); border: 1px solid rgba(255, 255, 255, 0.14); color: #e2e8f0; padding: 8px 14px; border-radius: 8px; text-decoration: none; font-weight: 600; font-size: 13px;">
            🧩 Gerenciar Temas (Botão ⚙️ Configurações)
        </a>
        <a href="<?= $safeBase ?>/sobre" target="_blank" rel="noopener" style="background: rgba(255, 255, 255, 0.04); border: 1px solid rgba(255, 255, 255, 0.14); color: #cbd5e1; padding: 8px 14px; border-radius: 8px; text-decoration: none; font-size: 13px;">
            ↗ /sobre
        </a>
        <a href="<?= $safeBase ?>/privacidade" target="_blank" rel="noopener" style="background: rgba(255, 255, 255, 0.04); border: 1px solid rgba(255, 255, 255, 0.14); color: #cbd5e1; padding: 8px 14px; border-radius: 8px; text-decoration: none; font-size: 13px;">
            ↗ /privacidade
        </a>
        <a href="<?= $safeBase ?>/termos" target="_blank" rel="noopener" style="background: rgba(255, 255, 255, 0.04); border: 1px solid rgba(255, 255, 255, 0.14); color: #cbd5e1; padding: 8px 14px; border-radius: 8px; text-decoration: none; font-size: 13px;">
            ↗ /termos
        </a>
        <a href="<?= $safeBase ?>/contato" target="_blank" rel="noopener" style="background: rgba(255, 255, 255, 0.04); border: 1px solid rgba(255, 255, 255, 0.14); color: #cbd5e1; padding: 8px 14px; border-radius: 8px; text-decoration: none; font-size: 13px;">
            ↗ /contato
        </a>
    </div>

    <!-- SEÇÃO 1: IDENTIDADE DA MARCA -->
    <h3 style="color: #38bdf8; font-size: 15px; margin: 22px 0 12px;">1. Identidade da Marca (Logo, Favicon &amp; Textos do Topo)</h3>
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 14px; margin-bottom: 22px;">
        <div style="background: rgba(14, 165, 233, 0.07); border: 1px solid rgba(14, 165, 233, 0.28); border-radius: 8px; padding: 14px 16px;">
            <div style="color: #38bdf8; font-weight: 800; font-size: 13px; margin-bottom: 6px;">🏷️ Nome, Subtítulo &amp; Slogan</div>
            <div style="color: var(--text-muted, #94a3b8); font-size: 12.5px; line-height: 1.6;">
                Defina o nome oficial da loja, subtítulo institucional, CNPJ/CPF (opcional), e-mail de atendimento, WhatsApp e endereço comercial. Esses dados preenchem automaticamente o cabeçalho, o rodapé e os textos legais padrão.
            </div>
        </div>

        <div style="background: rgba(16, 185, 129, 0.07); border: 1px solid rgba(16, 185, 129, 0.28); border-radius: 8px; padding: 14px 16px;">
            <div style="color: #34d399; font-weight: 800; font-size: 13px; margin-bottom: 6px;">🖼️ Upload Seguro de Logo &amp; Favicon</div>
            <div style="color: var(--text-muted, #94a3b8); font-size: 12.5px; line-height: 1.6;">
                Envie diretamente <strong>PNG, JPG, WebP, SVG ou ICO</strong> (até 2 MB). Arquivos SVG passam por validação estrutural com <code>DOMDocument</code> (bloqueando scripts/eventos) e arquivos antigos são removidos automaticamente ao substituir a marca.
            </div>
        </div>
    </div>

    <!-- SEÇÃO 2: PALETAS E MODO CLARO/ESCURO -->
    <h3 style="color: #38bdf8; font-size: 15px; margin: 22px 0 12px;">2. Paletas de Cores em 1 Clique, Modo Claro/Escuro &amp; Animações</h3>
    <p style="margin: 0 0 12px; color: var(--text-muted, #94a3b8);">
        Na seção <strong>Paleta de Cores &amp; Modo da Vitrine</strong>, você pode alternar entre <strong>Modo Claro</strong> e <strong>Modo Escuro</strong> ou aplicar uma das 6 paletas pré-calibradas com contraste validado:
    </p>
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 10px; margin-bottom: 16px;">
        <div style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.1); border-radius: 8px; padding: 10px 12px; font-size: 12.5px;">
            <strong>☀️ Boutique Claro &amp; Âmbar</strong><br><span style="color:#94a3b8;">Modo Claro • Sofisticado e acolhedor</span>
        </div>
        <div style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.1); border-radius: 8px; padding: 10px 12px; font-size: 12.5px;">
            <strong>🌙 Tech Dark &amp; Ciano</strong><br><span style="color:#94a3b8;">Modo Escuro • Eletrônicos e gadgets</span>
        </div>
        <div style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.1); border-radius: 8px; padding: 10px 12px; font-size: 12.5px;">
            <strong>👑 Luxo Preto &amp; Ouro</strong><br><span style="color:#94a3b8;">Modo Escuro • Relógios e joias</span>
        </div>
        <div style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.1); border-radius: 8px; padding: 10px 12px; font-size: 12.5px;">
            <strong>🌸 Moda Rose Elegante</strong><br><span style="color:#94a3b8;">Modo Claro • Moda, beleza e lifestyle</span>
        </div>
        <div style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.1); border-radius: 8px; padding: 10px 12px; font-size: 12.5px;">
            <strong>⚡ Esporte &amp; Energia</strong><br><span style="color:#94a3b8;">Modo Claro • Fitness e outdoor</span>
        </div>
        <div style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.1); border-radius: 8px; padding: 10px 12px; font-size: 12.5px;">
            <strong>💎 Clean Azul Corporativo</strong><br><span style="color:#94a3b8;">Modo Claro • Loja geral e tecnologia</span>
        </div>
    </div>
    <p style="margin: 0 0 22px; font-size: 13px; color: var(--text-muted, #94a3b8);">
        ✨ <strong>Animações nos Cards:</strong> mantenha marcada a opção <em>"Ativar animações suaves nos cards de Produtos e Blog"</em> para efeito de elevação e zoom sutil ao passar o mouse (respeitando automaticamente <code>prefers-reduced-motion</code>).
    </p>

    <!-- SEÇÃO 3: REDES SOCIAIS DINÂMICAS -->
    <h3 style="color: #38bdf8; font-size: 15px; margin: 22px 0 12px;">3. Redes Sociais Dinâmicas com Ícones SVG</h3>
    <div style="background: rgba(255, 255, 255, 0.03); border: 1px solid rgba(255, 255, 255, 0.1); border-radius: 8px; padding: 14px 16px; margin-bottom: 22px;">
        <p style="margin: 0 0 8px;">
            Use o botão <strong>+ Adicionar Rede</strong> para incluir apenas os canais que sua loja realmente utiliza. Suporta <strong>Instagram, YouTube, Facebook, TikTok, X (Twitter), WhatsApp, LinkedIn e Pinterest</strong>.
        </p>
        <p style="margin: 0; font-size: 12.5px; color: var(--text-muted, #94a3b8);">
            O tema <code>dropstore_theme</code> renderiza automaticamente botões circulares com ícones SVG nativos no rodapé e valida todas as URLs (aceitando apenas links <code>http://</code> ou <code>https://</code> seguros).
        </p>
    </div>

    <!-- SEÇÃO 4: PÁGINAS INSTITUCIONAIS MULTI-MODO -->
    <h3 style="color: #38bdf8; font-size: 15px; margin: 22px 0 12px;">4. Editor Multi-Modo de Páginas Institucionais</h3>
    <p style="margin: 0 0 10px;">
        O plugin publica e gerencia 4 rotas essenciais para confiança, SEO e aprovação em gateways de pagamento: <code>/sobre</code>, <code>/privacidade</code> (LGPD), <code>/termos</code> (CDC 7 dias) e <code>/contato</code>.
    </p>
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; margin-bottom: 14px;">
        <div style="background: rgba(14, 165, 233, 0.06); border: 1px solid rgba(14, 165, 233, 0.25); border-radius: 8px; padding: 12px 14px;">
            <strong style="color: #38bdf8; font-size: 13px;">📝 Texto Simples</strong>
            <p style="margin: 6px 0 0; font-size: 12.5px; color: var(--text-muted, #94a3b8);">Escreva normalmente com quebras de linha. Todo HTML é escapado automaticamente.</p>
        </div>
        <div style="background: rgba(168, 85, 247, 0.06); border: 1px solid rgba(168, 85, 247, 0.25); border-radius: 8px; padding: 12px 14px;">
            <strong style="color: #c084fc; font-size: 13px;">✨ Markdown (Recomendado)</strong>
            <p style="margin: 6px 0 0; font-size: 12.5px; color: var(--text-muted, #94a3b8);">Use a barra de formatação (Títulos, Negrito, Itálico, Listas, Links e Citações) com conversão limpa.</p>
        </div>
        <div style="background: rgba(245, 158, 11, 0.06); border: 1px solid rgba(245, 158, 11, 0.25); border-radius: 8px; padding: 12px 14px;">
            <strong style="color: #fbbf24; font-size: 13px;">&lt;/&gt; HTML Seguro</strong>
            <p style="margin: 6px 0 0; font-size: 12.5px; color: var(--text-muted, #94a3b8);">Permite tags estruturais, mas passa por sanitização estrita com <code>DOMDocument</code> contra XSS.</p>
        </div>
    </div>
    <p style="margin: 0 0 22px; font-size: 12.5px; color: var(--text-muted, #94a3b8);">
        💡 <strong>Dica de ouro:</strong> se deixar qualquer campo em branco, o sistema exibe automaticamente um modelo jurídico profissional preenchido com o nome, CNPJ e e-mail da sua loja. Clique em <strong>"Carregar Padrão"</strong> se quiser puxar esse modelo para o editor e apenas ajustar detalhes, e use <strong>"Visualizar"</strong> para conferir antes de salvar.
    </p>

    <!-- SEÇÃO 5: INTEGRAÇÃO COM O ECOSSISTEMA -->
    <h3 style="color: #38bdf8; font-size: 15px; margin: 22px 0 12px;">5. Integração Automática com o Ecossistema (Ring 3)</h3>
    <ul style="margin: 0 0 8px; padding-left: 20px; color: var(--text-muted, #94a3b8); font-size: 13px;">
        <li><strong>DropStore Theme:</strong> recebe automaticamente todas as variáveis de marca, cores, modo claro/escuro e redes sociais via <code>StoreCustomizerRepository</code>.</li>
        <li><strong>DomainMail (SMTP):</strong> o formulário <code>/contato</code> utiliza o link <code>core.mailer</code> para disparar e-mails autenticados ao dono da loja, com proteção CSRF, honeypot anti-bot, bloqueio de injeção CRLF e cooldown de 30 segundos por sessão.</li>
        <li><strong>Plugin SEO:</strong> injeta <code>&lt;title&gt;</code> e <code>&lt;meta name="description"&gt;</code> exclusivos em cada página institucional e registra todas as rotas no <code>sitemap.xml</code> sem duplicação.</li>
    </ul>
</div>
