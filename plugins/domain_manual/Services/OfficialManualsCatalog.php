<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_manual\Services;

/**
 * Catálogo oficial de manuais pré-escritos do DomainSystem OS (SRP).
 * Novos manuais adicionados aqui são sincronizados automaticamente em instalações
 * existentes sem jamais sobrescrever manuais já editados pelo administrador.
 */
final class OfficialManualsCatalog
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function all(): array
    {
        return [
            self::primeirosPassos(),
            self::storeCustomizer(),
            self::domainMail(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function primeirosPassos(): array
    {
        return [
            'slug'        => 'primeiros-passos',
            'plugin_slug' => '',
            'category'    => 'core',
            'title'       => 'Primeiros Passos no DomainSystem OS',
            'subtitle'    => 'Como organizar sua plataforma, ativar temas/plugins e publicar sua loja em minutos.',
            'icon'        => '🚀',
            'admin_url'   => '/admin',
            'status'      => 'published',
            'sort_order'  => 1,
            'blocks_json' => [
                [
                    'type'    => 'markdown',
                    'heading' => 'Bem-vindo à Central de Manuais',
                    'content' => "Esta central organiza os tutoriais do **Sistema Base (Core OS)** e de **cada Plugin instalado** de forma limpa e editável.\n\nVocê pode editar qualquer guia clicando em **Editar Manual** no topo direito para incluir:\n- Textos e instruções em Markdown\n- Prints de tela e diagramas\n- Vídeos tutoriais do YouTube\n- Caixas de dica/atenção e checklists passo a passo",
                ],
                [
                    'type'    => 'callout',
                    'tone'    => 'tip',
                    'title'   => 'Ordem recomendada de configuração',
                    'content' => "1. Escolha e ative seu tema em `/admin/themes` (ex.: **DropStore Theme**).\n2. Personalize logo, cores e páginas legais no **Store Customizer**.\n3. Configure o envio de e-mails no **DomainMail (SMTP)**.\n4. Conecte pagamentos (**DomainCommerce**) e catálogo (**DomainDrop** / **DomainBlog**).",
                ],
                [
                    'type'  => 'checklist',
                    'title' => 'Checklist Inicial da Plataforma',
                    'items' => [
                        'Ativar o tema da vitrine em /admin/themes',
                        'Definir logotipo, paleta e páginas LGPD/Termos no Store Customizer',
                        'Configurar e testar o envio SMTP no DomainMail',
                        'Publicar os primeiros produtos ou artigos no Blog',
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function storeCustomizer(): array
    {
        return [
            'slug'        => 'store_customizer',
            'plugin_slug' => 'store_customizer',
            'category'    => 'plugin',
            'title'       => 'Store Customizer — Identidade Visual & Páginas Institucionais',
            'subtitle'    => 'Personalize logo, favicon, paletas Claro/Escuro, animações, redes sociais e páginas LGPD/Termos/Contato.',
            'icon'        => '🎨',
            'admin_url'   => '/admin/store-customizer',
            'status'      => 'published',
            'sort_order'  => 10,
            'blocks_json' => [
                [
                    'type'    => 'markdown',
                    'heading' => '1. Identidade da Marca & Paletas em 1 Clique',
                    'content' => "O **Store Customizer** permite configurar toda a identidade visual do tema `dropstore_theme` sem tocar em código:\n- **Logo e Favicon:** envie PNG, JPG, WebP, SVG seguro ou ICO (até 2 MB).\n- **6 Paletas Prontas:** alterne entre Modo Claro e Modo Escuro com 1 clique ou escolha suas próprias cores Primária e de Destaque.\n- **Animações nos Cards:** ative ou desative o efeito suave ao passar o mouse nos cards de Produtos e Blog.",
                ],
                [
                    'type'    => 'markdown',
                    'heading' => '2. Redes Sociais & Páginas Legais',
                    'content' => "Use o botão **+ Adicionar Rede** para conectar Instagram, YouTube, TikTok, WhatsApp, Facebook, X, LinkedIn e Pinterest com ícones SVG no rodapé.\n\nNas páginas `/sobre`, `/privacidade` (LGPD), `/termos` (CDC 7 dias) e `/contato`, use o editor multi-modo (**Texto**, **Markdown** ou **HTML Seguro**) com pré-visualização instantânea ou deixe em branco para usar os modelos jurídicos automáticos.",
                ],
                [
                    'type'    => 'callout',
                    'tone'    => 'info',
                    'title'   => 'Dica: adicione aqui seu vídeo tutorial do YouTube!',
                    'content' => 'Clique em **Editar Manual** no topo direito e adicione um bloco **🎬 Vídeo do YouTube** com o link da aula gravada sobre o Store Customizer.',
                ],
                [
                    'type'  => 'checklist',
                    'title' => 'Passo a Passo de Configuração',
                    'items' => [
                        'Enviar logotipo e favicon oficiais em /admin/store-customizer',
                        'Selecionar uma paleta Claro ou Escuro e salvar',
                        'Adicionar suas redes sociais com o botão "+ Adicionar Rede"',
                        'Revisar /sobre, /privacidade, /termos e testar o formulário /contato',
                    ],
                ],
            ],
        ];
    }

    /**
     * Dia 2 do Roteiro Oficial: DomainMail (SMTP Autenticado & Monitor Global de Envios).
     *
     * @return array<string, mixed>
     */
    private static function domainMail(): array
    {
        return [
            'slug'        => 'domain_mail',
            'plugin_slug' => 'domain_mail',
            'category'    => 'plugin',
            'title'       => 'DomainMail — E-mail Transacional & SMTP Autenticado',
            'subtitle'    => 'Configure seu servidor SMTP (Hostinger, Gmail, Brevo, Zoho) com senha criptografada AES-256-GCM e alimente todos os avisos da plataforma.',
            'icon'        => '📧',
            'admin_url'   => '/admin/mail',
            'status'      => 'published',
            'sort_order'  => 20,
            'blocks_json' => [
                [
                    'type'    => 'markdown',
                    'heading' => '1. Para que serve o DomainMail?',
                    'content' => "O **DomainMail** é a central oficial de comunicação por e-mail do **DomainSystem OS**. Em vez de cada plugin pedir configurações separadas de SMTP, você configura **uma única vez** em `/admin/mail` e o sistema injeta automaticamente o canal autenticado (`core.mailer`) em toda a plataforma:\n- **DomainDrop (4 Etapas):** confirmação de pagamento, separação no fornecedor, código de rastreio postado e entrega confirmada.\n- **DomainCommerce:** recibos de pedido pago e notificações financeiras.\n- **Store Customizer (`/contato`):** envio das mensagens do formulário de atendimento.\n- **Auth (Usuários):** recuperação de senha e boas-vindas.",
                ],
                [
                    'type'    => 'markdown',
                    'heading' => '2. Configurações Recomendadas por Provedor',
                    'content' => "Escolha o provedor que você usa e preencha os campos em `/admin/mail`:\n- **Hostinger (Recomendado para domínio próprio):** Host `smtp.hostinger.com` • Porta `465` • Criptografia `SSL` • Usuário `contato@seudominio.com`.\n- **Gmail / Google Workspace:** Host `smtp.gmail.com` • Porta `587` • Criptografia `TLS` • Use uma **Senha de App** (não a senha comum da conta).\n- **Brevo (Sendinblue):** Host `smtp-relay.brevo.com` • Porta `587` • Criptografia `TLS` • Chave SMTP gerada no painel da Brevo.\n- **Zoho Mail:** Host `smtp.zoho.com` • Porta `465` • Criptografia `SSL`.",
                ],
                [
                    'type'    => 'callout',
                    'tone'    => 'success',
                    'title'   => 'Segurança de Credenciais (AES-256-GCM)',
                    'content' => 'A senha SMTP **nunca** é salva em texto puro. Ela é criptografada com **AES-256-GCM** usando a chave `APP_KEY` do seu servidor. Use o ícone de **olhinho (👁️)** no campo de senha para conferir a digitação antes de salvar.',
                ],
                [
                    'type'    => 'callout',
                    'tone'    => 'warning',
                    'title'   => 'Atenção ao Remetente (E-mail "De:")',
                    'content' => 'Na Hostinger e na maioria dos provedores SMTP, o **E-mail Remetente** precisa ser exatamente igual ao **Usuário SMTP** autenticado (ex.: `contato@seudominio.com`). Se colocar um e-mail diferente, o servidor pode recusar a entrega ou jogar a mensagem no Spam.',
                ],
                [
                    'type'    => 'markdown',
                    'heading' => '3. Como Testar & Monitorar Envios',
                    'content' => "1. Salve suas credenciais SMTP em `/admin/mail`.\n2. Na seção **Enviar E-mail de Teste**, digite seu e-mail pessoal e clique em **Disparar Teste SMTP**.\n3. Confira a mensagem verde de confirmação e verifique sua caixa de entrada.\n4. Acompanhe o **Histórico Global de Envios** na parte inferior da tela para auditar entregas com sucesso ou diagnosticar falhas de autenticação/timeout.",
                ],
                [
                    'type'  => 'checklist',
                    'title' => 'Checklist de Ativação do DomainMail',
                    'items' => [
                        'Criar ou confirmar a conta de e-mail oficial do domínio (ex.: contato@seudominio.com)',
                        'Preencher Host, Porta, Criptografia (SSL/TLS), Usuário e Senha em /admin/mail',
                        'Definir Nome do Remetente (ex.: Nome da sua Loja) e salvar',
                        'Disparar um E-mail de Teste e confirmar o recebimento na caixa de entrada',
                        'Testar o formulário /contato da loja para validar a integração ponta a ponta',
                    ],
                ],
            ],
        ];
    }
}
