<?php

declare(strict_types=1);

return [
    'id'           => 'store_customizer',
    'title'        => 'Store Customizer (Identidade Visual, Paletas & Páginas Institucionais)',
    'subtitle'     => 'Personalize logotipo, favicon, paletas Claro/Escuro, animações, redes sociais e páginas LGPD/Termos/Sobre/Contato em poucos cliques.',
    'badge'        => 'Identidade & Vitrine • Store Customizer v1.3.2',
    'accent_color' => '#0ea5e9',
    'admin_url'    => '/admin/store-customizer',
    'view'         => 'content.php',
    'checklist'    => [
        [
            'id'    => 'store-customizer-brand',
            'label' => '1. Acessar /admin/store-customizer, definir Nome e Subtítulo da loja e enviar o Logotipo e Favicon oficiais.',
        ],
        [
            'id'    => 'store-customizer-palette',
            'label' => '2. Escolher uma das 6 paletas prontas em 1 clique (Modo Claro ou Escuro) ou ajustar Cor Primária e Cor de Destaque.',
        ],
        [
            'id'    => 'store-customizer-animations',
            'label' => '3. Verificar a opção de animações suaves nos cards de Produtos e Blog e testar a vitrine no desktop e no menu mobile.',
        ],
        [
            'id'    => 'store-customizer-socials',
            'label' => '4. Adicionar suas redes sociais pelo botão "+ Adicionar Rede" e confirmar os ícones SVG no rodapé da loja.',
        ],
        [
            'id'    => 'store-customizer-legal',
            'label' => '5. Revisar ou personalizar /sobre, /privacidade (LGPD) e /termos (CDC) usando o editor (Texto, Markdown ou HTML Seguro) e o botão Visualizar.',
        ],
        [
            'id'    => 'store-customizer-contact',
            'label' => '6. Testar o envio de uma mensagem real em /contato (com o plugin DomainMail configurado) para validar o atendimento.',
        ],
    ],
];
