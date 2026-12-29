<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\Widgets;

use DomainSystem\Core\Contracts\DashboardWidgetProviderInterface;
use PDO;

/**
 * Widget de resumo financeiro e acesso rápido do DomainCommerce no Dashboard Principal (/admin).
 */
final class CommerceWidgetProvider implements DashboardWidgetProviderInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function getProviderName(): string
    {
        return 'DomainCommerce (Vendas & Pagamentos)';
    }

    public function getAvailableWidgets(): array
    {
        return [
            'commerce_overview' => [
                'title'       => '💳 DomainCommerce — Vendas & Acesso Rápido',
                'description' => 'Resumo de pedidos pagos no mês, faturamento e pedidos pendentes.',
            ],
        ];
    }

    public function renderWidget(string $widgetId): string
    {
        if ($widgetId !== 'commerce_overview') {
            return '';
        }

        $paidCount = 0;
        $pendingCount = 0;
        $revenue = 0.0;

        try {
            $startOfMonth = date('Y-m-01 00:00:00');
            $stmt = $this->pdo->prepare("SELECT COUNT(*) AS cnt, COALESCE(SUM(total), 0) AS rev FROM commerce_orders WHERE status = 'paid' AND created_at >= ?");
            $stmt->execute([$startOfMonth]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $paidCount = (int)($row['cnt'] ?? 0);
            $revenue = (float)($row['rev'] ?? 0.0);

            $pendingCount = (int)$this->pdo->query("SELECT COUNT(*) FROM commerce_orders WHERE status = 'pending'")->fetchColumn();
        } catch (\Throwable $e) {
            // Tabela ainda não inicializada
        }

        $revFmt = 'R$ ' . number_format($revenue, 2, ',', '.');
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

        return <<<HTML
<div style="display:flex; flex-direction:column; gap:14px;">
    <div style="text-align:center; background:rgba(0,210,132,0.08); border:1px solid rgba(0,210,132,0.28); border-radius:8px; padding:12px;">
        <div style="font-size:24px; font-weight:800; color:#00d284;">{$e($revFmt)}</div>
        <div style="font-size:11.5px; color:var(--text-muted); margin-top:2px;">Faturamento Pago (Mês)</div>
    </div>
    <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px; text-align:center;">
        <div style="background:rgba(255,255,255,0.04); border:1px solid var(--border); border-radius:6px; padding:8px;">
            <strong style="color:#6ee7b7; font-size:16px;">{$paidCount}</strong>
            <div style="font-size:11px; color:var(--text-muted);">Pagos (Mês)</div>
        </div>
        <div style="background:rgba(255,255,255,0.04); border:1px solid var(--border); border-radius:6px; padding:8px;">
            <strong style="color:#fcd34d; font-size:16px;">{$pendingCount}</strong>
            <div style="font-size:11px; color:var(--text-muted);">Pendentes</div>
        </div>
    </div>
    <div style="display:flex; gap:8px;">
        <a href="{$e($baseUrl . '/admin/commerce')}" class="btn btn-activate" style="flex:1; font-size:11px !important; padding:6px 10px !important;">💳 Painel Vendas</a>
        <a href="{$e($baseUrl . '/admin/commerce/settings')}" class="btn" style="flex:1; font-size:11px !important; padding:6px 10px !important;">⚙️ Gateways</a>
    </div>
</div>
HTML;
    }
}
