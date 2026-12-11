<?php

declare(strict_types=1);

/**
 * @var \DomainSystem\Plugins\multilang\DTO\MultilangConfigDto $config
 * @var list<array{id: int, entity_type: string, entity_id: string, locale: string, title: string, subtitle: string, description: string, updated_at: string}> $translations
 * @var \DomainSystem\Plugins\multilang\Contracts\CurrencyFormatterInterface $formatter
 * @var string $csrfToken
 * @var string $baseUrl
 * @var ?string $flashSuccess
 * @var ?string $flashError
 */
$esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
?>
<div style="max-width: 1120px; margin: 0 auto; padding: 24px 18px; color: #f8fafc; font-family: system-ui, -apple-system, sans-serif;">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
        <div>
            <h1 style="margin: 0; font-size: 23px; font-weight: 800;">🌐 DomainMultiLang — Idiomas &amp; Moedas</h1>
            <p style="margin: 4px 0 0; color: #94a3b8; font-size: 13.5px;">Configure sua loja para operar no Brasil (R$), Espanha/Europa (€), EUA ($) ou modo global automático.</p>
        </div>
        <div style="background: rgba(212,175,55,0.14); border: 1px solid rgba(212,175,55,0.4); color: #F0D060; padding: 8px 14px; border-radius: 10px; font-size: 13px; font-weight: 800;">
            Ativo: <?= $esc($config->defaultCountry) ?> • <?= $esc($config->defaultLocale) ?> • <?= $esc($config->defaultCurrency) ?> (<?= $esc($formatter->format(1250.00, $config->defaultCurrency)) ?>)
        </div>
    </div>

    <?php if (!empty($flashSuccess)): ?>
        <div style="background: rgba(16,185,129,0.16); border: 1px solid rgba(16,185,129,0.45); color: #6ee7b7; padding: 12px 16px; border-radius: 10px; margin-bottom: 16px; font-weight: 600;">
            ✅ <?= $esc($flashSuccess) ?>
        </div>
    <?php endif; ?>
    <?php if (!empty($flashError)): ?>
        <div style="background: rgba(239,68,68,0.16); border: 1px solid rgba(239,68,68,0.45); color: #fca5a5; padding: 12px 16px; border-radius: 10px; margin-bottom: 16px; font-weight: 600;">
            ⚠️ <?= $esc($flashError) ?>
        </div>
    <?php endif; ?>

    <!-- Presets 1-Clique -->
    <section style="background: #141a24; border: 1px solid rgba(255,255,255,0.1); border-radius: 12px; padding: 18px; margin-bottom: 20px;">
        <h2 style="margin: 0 0 12px; font-size: 15px; font-weight: 800; color: #F0D060;">⚡ Presets Rápidos (1 Clique)</h2>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 10px;">
            <?php
            $presets = [
                ['key' => 'BR',     'title' => '🇧🇷 Loja Brasil (BRL)',       'desc' => 'pt-BR • R$ 1.250,00 • AliExpress BR'],
                ['key' => 'ES',     'title' => '🇪🇸 Loja Espanha (EUR)',      'desc' => 'es-ES • 1.250,00 € • AliExpress ES'],
                ['key' => 'GB',     'title' => '🇬🇧 Loja Reino Unido (GBP)',  'desc' => 'en-US • £1,250.00 • AliExpress GB'],
                ['key' => 'US',     'title' => '🇺🇸 Loja EUA (USD)',          'desc' => 'en-US • $1,250.00 • AliExpress US'],
                ['key' => 'GLOBAL', 'title' => '🌐 Loja Global (Automático)', 'desc' => 'Detecta país/idioma do visitante'],
            ];
            foreach ($presets as $p):
            ?>
                <form method="POST" action="<?= $esc($baseUrl) ?>/admin/multilang/preset" style="margin: 0;">
                    <input type="hidden" name="csrf_token" value="<?= $esc($csrfToken) ?>">
                    <input type="hidden" name="preset" value="<?= $esc($p['key']) ?>">
                    <button type="submit" style="width: 100%; text-align: left; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #f8fafc; padding: 12px 14px; border-radius: 10px; cursor: pointer;">
                        <div style="font-weight: 800; font-size: 13.5px; margin-bottom: 3px;"><?= $esc($p['title']) ?></div>
                        <div style="font-size: 11.5px; color: #94a3b8;"><?= $esc($p['desc']) ?></div>
                    </button>
                </form>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- Configurações Detalhadas & Câmbio -->
    <form method="POST" action="<?= $esc($baseUrl) ?>/admin/multilang/save" style="background: #141a24; border: 1px solid rgba(255,255,255,0.1); border-radius: 12px; padding: 20px; margin-bottom: 22px; display: grid; gap: 16px;">
        <input type="hidden" name="csrf_token" value="<?= $esc($csrfToken) ?>">
        <h2 style="margin: 0; font-size: 15px; font-weight: 800; color: #fff;">⚙️ Configurações da Loja &amp; Taxas de Câmbio</h2>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px;">
            <div>
                <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 700;">Idioma Padrão</label>
                <select name="default_locale" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.18); color: #fff; padding: 9px; border-radius: 7px;">
                    <option value="pt-BR" <?= $config->defaultLocale === 'pt-BR' ? 'selected' : '' ?>>🇧🇷 Português (pt-BR)</option>
                    <option value="es-ES" <?= $config->defaultLocale === 'es-ES' ? 'selected' : '' ?>>🇪🇸 Español (es-ES)</option>
                    <option value="en-US" <?= $config->defaultLocale === 'en-US' ? 'selected' : '' ?>>🇺🇸 English (en-US)</option>
                </select>
            </div>
            <div>
                <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 700;">Moeda Padrão de Exibição</label>
                <select name="default_currency" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.18); color: #fff; padding: 9px; border-radius: 7px;">
                    <option value="BRL" <?= $config->defaultCurrency === 'BRL' ? 'selected' : '' ?>>BRL — Real (R$ 12,00)</option>
                    <option value="EUR" <?= $config->defaultCurrency === 'EUR' ? 'selected' : '' ?>>EUR — Euro (12,00 €)</option>
                    <option value="USD" <?= $config->defaultCurrency === 'USD' ? 'selected' : '' ?>>USD — Dollar ($12.00)</option>
                    <option value="GBP" <?= $config->defaultCurrency === 'GBP' ? 'selected' : '' ?>>GBP — Pound (£12.00)</option>
                </select>
            </div>
            <div>
                <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 700;">Moeda Base do Banco</label>
                <select name="base_currency" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.18); color: #fff; padding: 9px; border-radius: 7px;">
                    <option value="BRL" <?= $config->baseCurrency === 'BRL' ? 'selected' : '' ?>>BRL</option>
                    <option value="EUR" <?= $config->baseCurrency === 'EUR' ? 'selected' : '' ?>>EUR</option>
                    <option value="USD" <?= $config->baseCurrency === 'USD' ? 'selected' : '' ?>>USD</option>
                    <option value="GBP" <?= $config->baseCurrency === 'GBP' ? 'selected' : '' ?>>GBP</option>
                </select>
            </div>
            <div>
                <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 700;">País Padrão (ISO-2)</label>
                <input type="text" name="default_country" maxlength="2" value="<?= $esc($config->defaultCountry) ?>" placeholder="BR / ES / US" style="width: 100%; box-sizing: border-box; background: #0c1117; border: 1px solid rgba(255,255,255,0.18); color: #fff; padding: 9px; border-radius: 7px; text-transform: uppercase;">
            </div>
        </div>

        <label style="display: inline-flex; align-items: center; gap: 8px; font-size: 13px; color: #e2e8f0; cursor: pointer;">
            <input type="checkbox" name="auto_detect" value="1" <?= $config->autoDetect ? 'checked' : '' ?>>
            <span>Detectar automaticamente idioma e moeda pelo país/navegador do visitante (CF-IPCountry / Accept-Language)</span>
        </label>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; padding-top: 8px; border-top: 1px solid rgba(255,255,255,0.08);">
            <div>
                <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 700;">1 USD em BRL (R$)</label>
                <input type="text" name="rate_brl" value="<?= $esc((string)($config->exchangeRates['BRL'] ?? 5.50)) ?>" style="width: 100%; box-sizing: border-box; background: #0c1117; border: 1px solid rgba(255,255,255,0.18); color: #fff; padding: 9px; border-radius: 7px;">
            </div>
            <div>
                <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 700;">1 USD em EUR (€)</label>
                <input type="text" name="rate_eur" value="<?= $esc((string)($config->exchangeRates['EUR'] ?? 0.92)) ?>" style="width: 100%; box-sizing: border-box; background: #0c1117; border: 1px solid rgba(255,255,255,0.18); color: #fff; padding: 9px; border-radius: 7px;">
            </div>
            <div>
                <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 700;">1 USD em GBP (£)</label>
                <input type="text" name="rate_gbp" value="<?= $esc((string)($config->exchangeRates['GBP'] ?? 0.79)) ?>" style="width: 100%; box-sizing: border-box; background: #0c1117; border: 1px solid rgba(255,255,255,0.18); color: #fff; padding: 9px; border-radius: 7px;">
            </div>
        </div>

        <div style="display: flex; justify-content: flex-end;">
            <button type="submit" style="background: linear-gradient(135deg, #10b981, #059669); border: none; color: #fff; padding: 10px 22px; border-radius: 8px; font-size: 13.5px; font-weight: 800; cursor: pointer;">💾 Salvar Configurações</button>
        </div>
    </form>

    <!-- Cache de Traduções de Catálogo -->
    <section style="background: #141a24; border: 1px solid rgba(255,255,255,0.1); border-radius: 12px; padding: 20px;">
        <h2 style="margin: 0 0 12px; font-size: 15px; font-weight: 800; color: #fff;">🗂️ Traduções de Catálogo (Produtos, Artigos &amp; Páginas)</h2>
        <form method="POST" action="<?= $esc($baseUrl) ?>/admin/multilang/translations/save" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 10px; margin-bottom: 16px;">
            <input type="hidden" name="csrf_token" value="<?= $esc($csrfToken) ?>">
            <select name="entity_type" style="background: #0c1117; border: 1px solid rgba(255,255,255,0.18); color: #fff; padding: 8px; border-radius: 7px;">
                <option value="product">Produto</option>
                <option value="blog_post">Artigo de Blog</option>
                <option value="page">Página</option>
                <option value="course">Curso</option>
            </select>
            <input type="text" name="entity_id" required placeholder="ID ou Slug (ex: 4341)" style="background: #0c1117; border: 1px solid rgba(255,255,255,0.18); color: #fff; padding: 8px; border-radius: 7px;">
            <select name="locale" style="background: #0c1117; border: 1px solid rgba(255,255,255,0.18); color: #fff; padding: 8px; border-radius: 7px;">
                <option value="es-ES">🇪🇸 es-ES</option>
                <option value="en-US">🇺🇸 en-US</option>
                <option value="pt-BR">🇧🇷 pt-BR</option>
            </select>
            <input type="text" name="title" required placeholder="Título traduzido *" style="background: #0c1117; border: 1px solid rgba(255,255,255,0.18); color: #fff; padding: 8px; border-radius: 7px;">
            <button type="submit" style="background: #D4AF37; border: none; color: #0b0f17; padding: 8px 14px; border-radius: 7px; font-weight: 800; cursor: pointer;">+ Salvar Tradução</button>
        </form>

        <?php if ($translations === []): ?>
            <p style="margin: 0; color: #94a3b8; font-size: 13px;">Nenhuma tradução personalizada cadastrada ainda.</p>
        <?php else: ?>
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; font-size: 13px;">
                    <thead>
                        <tr style="border-bottom: 1px solid rgba(255,255,255,0.12); text-align: left; color: #94a3b8;">
                            <th style="padding: 8px;">Tipo</th>
                            <th style="padding: 8px;">ID</th>
                            <th style="padding: 8px;">Idioma</th>
                            <th style="padding: 8px;">Título Traduzido</th>
                            <th style="padding: 8px; text-align: right;">Ação</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($translations as $tr): ?>
                            <tr style="border-bottom: 1px solid rgba(255,255,255,0.06);">
                                <td style="padding: 8px;"><?= $esc($tr['entity_type']) ?></td>
                                <td style="padding: 8px;"><code><?= $esc($tr['entity_id']) ?></code></td>
                                <td style="padding: 8px;"><?= $esc($tr['locale']) ?></td>
                                <td style="padding: 8px; font-weight: 700;"><?= $esc($tr['title']) ?></td>
                                <td style="padding: 8px; text-align: right;">
                                    <form method="POST" action="<?= $esc($baseUrl) ?>/admin/multilang/translations/<?= (int)$tr['id'] ?>/delete" style="display: inline;">
                                        <input type="hidden" name="csrf_token" value="<?= $esc($csrfToken) ?>">
                                        <button type="submit" style="background: rgba(239,68,68,0.18); border: 1px solid rgba(239,68,68,0.4); color: #fca5a5; padding: 4px 9px; border-radius: 6px; font-size: 11.5px; cursor: pointer;">Remover</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>
