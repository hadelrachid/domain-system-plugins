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

        return <<<HTML
<div style="display:flex; flex-direction:column; gap:14px;">
    <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px; text-align:center;">
        <div style="background:rgba(56,189,248,0.08); border:1px solid rgba(56,189,248,0.28); border-radius:8px; padding:12px 8px;">
            <div style="font-size:24px; font-weight:800; color:#38bdf8;">{$published}</div>
            <div style="font-size:11.5px; color:var(--text-muted);">Publicados</div>
        </div>
        <div style="background:rgba(168,85,247,0.08); border:1px solid rgba(168,85,247,0.28); border-radius:8px; padding:12px 8px;">
            <div style="font-size:24px; font-weight:800; color:#c084fc;">{$drafts}</div>
            <div style="font-size:11.5px; color:var(--text-muted);">Rascunhos</div>
        </div>
    </div>
    <div style="display:flex; gap:8px;">
        <a href="{$e($baseUrl . '/admin/blog')}" class="btn" style="flex:1; font-size:11px !important; padding:6px 10px !important;">✍️ Artigos</a>
        <a href="{$e($baseUrl . '/admin/blog/new')}" class="btn btn-activate" style="flex:1; font-size:11px !important; padding:6px 10px !important;">+ Novo Post</a>
    </div>
</div>
HTML;
    }
}
