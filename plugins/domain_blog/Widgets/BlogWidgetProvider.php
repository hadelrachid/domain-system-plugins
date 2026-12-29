<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Widgets;

use DomainSystem\Core\Contracts\DashboardWidgetProviderInterface;
use PDO;

/**
 * Widget editorial e acesso rápido do DomainBlog no Dashboard Principal (/admin).
 */
final class BlogWidgetProvider implements DashboardWidgetProviderInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function getProviderName(): string
    {
        return 'DomainBlog (Editorial & Reviews)';
    }

    public function getAvailableWidgets(): array
    {
        return [
            'domain_blog_overview' => [
                'title'       => '✍️ DomainBlog — Acesso Rápido',
                'description' => 'Resumo de artigos publicados, rascunhos e atalho para criar novo post.',
            ],
        ];
    }

    public function renderWidget(string $widgetId): string
    {
        if ($widgetId !== 'domain_blog_overview') {
            return '';
        }

        $published = 0;
        $drafts = 0;

        try {
            $published = (int)$this->pdo->query("SELECT COUNT(*) FROM blog_posts WHERE status = 'published'")->fetchColumn();
            $drafts = (int)$this->pdo->query("SELECT COUNT(*) FROM blog_posts WHERE status = 'draft'")->fetchColumn();
        } catch (\Throwable $e) {
            // Tabela ainda não inicializada
        }

        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

        $linkStyle = 'display:inline-flex; align-items:center; justify-content:center; gap:6px; padding:8px 10px; border-radius:7px; text-decoration:none; font-size:12px; font-weight:600; color:#e2e8f0; background:rgba(56,189,248,0.1); border:1px solid rgba(56,189,248,0.32); white-space:nowrap; box-sizing:border-box;';
        $ctaStyle = 'display:inline-flex; align-items:center; justify-content:center; gap:6px; padding:8px 10px; border-radius:7px; text-decoration:none; font-size:12px; font-weight:700; color:#ecfdf5; background:linear-gradient(135deg, rgba(16,185,129,0.22), rgba(5,150,105,0.38)); border:1px solid rgba(16,185,129,0.55); white-space:nowrap; box-sizing:border-box;';

        return <<<HTML
<div style="display:flex; flex-direction:column; gap:12px;">
    <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px; text-align:center;">
        <div style="background:rgba(56,189,248,0.08); border:1px solid rgba(56,189,248,0.28); border-radius:8px; padding:12px 8px;">
            <div style="font-size:23px; font-weight:800; color:#38bdf8; line-height:1.1;">{$published}</div>
            <div style="font-size:11.5px; color:var(--text-muted); margin-top:4px;">Publicados</div>
        </div>
        <div style="background:rgba(168,85,247,0.08); border:1px solid rgba(168,85,247,0.28); border-radius:8px; padding:12px 8px;">
            <div style="font-size:23px; font-weight:800; color:#c084fc; line-height:1.1;">{$drafts}</div>
            <div style="font-size:11.5px; color:var(--text-muted); margin-top:4px;">Rascunhos</div>
        </div>
    </div>
    <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
        <a href="{$e($baseUrl . '/admin/blog')}" style="{$linkStyle}">✍️ Artigos</a>
        <a href="{$e($baseUrl . '/admin/blog/new')}" style="{$ctaStyle}">+ Novo Post</a>
    </div>
</div>
HTML;
    }
}
