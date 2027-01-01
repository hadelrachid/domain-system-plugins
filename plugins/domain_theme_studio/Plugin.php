<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_theme_studio;

use DomainSystem\Core\Contracts\OsConnectorInterface;
use DomainSystem\Core\Contracts\OsExtensionInterface;
use DomainSystem\Core\Contracts\OsRuntimeInterface;
use DomainSystem\Core\Plugin\AbstractPlugin;
use DomainSystem\Plugins\domain_theme_studio\Contracts\ThemeDraftWorkspaceInterface;
use DomainSystem\Plugins\domain_theme_studio\Contracts\ThemeSecurityGuardInterface;
use DomainSystem\Plugins\domain_theme_studio\Mcp\ThemeBuildFromBlueprintTool;
use DomainSystem\Plugins\domain_theme_studio\Mcp\ThemeCreateDraftTool;
use DomainSystem\Plugins\domain_theme_studio\Mcp\ThemeGetArchitectureSpecTool;
use DomainSystem\Plugins\domain_theme_studio\Mcp\ThemeListInstalledTool;
use DomainSystem\Plugins\domain_theme_studio\Mcp\ThemeValidateAndPreviewTool;
use DomainSystem\Plugins\domain_theme_studio\Mcp\ThemeWriteFileTool;
use DomainSystem\Plugins\domain_theme_studio\Services\ThemeArchitectureSpecProvider;
use DomainSystem\Plugins\domain_theme_studio\Services\ThemeBlueprintCompilerService;
use DomainSystem\Plugins\domain_theme_studio\Services\ThemeCodeSecurityGuard;
use DomainSystem\Plugins\domain_theme_studio\Services\ThemeDraftWorkspaceService;
use DomainSystem\Plugins\domain_theme_studio\Services\ThemeSmokeValidatorService;
use Throwable;

/**
 * Plugin Ring 3: DomainThemeStudio — Construtor de Temas Responsivos via IA + LEGO + DomainMCP.
 */
final class Plugin extends AbstractPlugin implements OsExtensionInterface
{
    public function register(): void
    {
    }

    public function osRegister(OsConnectorInterface $os): void
    {
        $os->listenHook('domain_mcp.register');
    }

    public function osBoot(OsRuntimeInterface $runtime): void
    {
        $runtime->singleton(
            ThemeSecurityGuardInterface::class,
            static fn (): ThemeSecurityGuardInterface => new ThemeCodeSecurityGuard()
        );

        $runtime->singleton(
            ThemeDraftWorkspaceInterface::class,
            static fn (): ThemeDraftWorkspaceInterface => new ThemeDraftWorkspaceService(
                $runtime->make(ThemeSecurityGuardInterface::class)
            )
        );

        $runtime->singleton(
            ThemeArchitectureSpecProvider::class,
            static fn (): ThemeArchitectureSpecProvider => new ThemeArchitectureSpecProvider()
        );

        $runtime->singleton(
            ThemeBlueprintCompilerService::class,
            static fn (): ThemeBlueprintCompilerService => new ThemeBlueprintCompilerService(
                $runtime->make(ThemeDraftWorkspaceInterface::class),
                $runtime->make(ThemeSecurityGuardInterface::class)
            )
        );

        $runtime->singleton(
            ThemeSmokeValidatorService::class,
            static fn (): ThemeSmokeValidatorService => new ThemeSmokeValidatorService(
                $runtime->make(ThemeDraftWorkspaceInterface::class),
                $runtime->make(ThemeSecurityGuardInterface::class)
            )
        );

        $runtime->onHook('domain_mcp.register', static function (mixed $registry) use ($runtime): void {
            if (!interface_exists(\DomainSystem\Plugins\domain_mcp\Contracts\McpRegistryInterface::class)) {
                return;
            }
            if (!$registry instanceof \DomainSystem\Plugins\domain_mcp\Contracts\McpRegistryInterface) {
                return;
            }

            try {
                $workspace = $runtime->make(ThemeDraftWorkspaceInterface::class);
                $specProvider = $runtime->make(ThemeArchitectureSpecProvider::class);
                $compiler = $runtime->make(ThemeBlueprintCompilerService::class);
                $validator = $runtime->make(ThemeSmokeValidatorService::class);

                $registry->registerTool(new ThemeGetArchitectureSpecTool($specProvider), 'domain_theme_studio');
                $registry->registerTool(new ThemeListInstalledTool($workspace), 'domain_theme_studio');
                $registry->registerTool(new ThemeCreateDraftTool($workspace), 'domain_theme_studio');
                $registry->registerTool(new ThemeBuildFromBlueprintTool($compiler), 'domain_theme_studio');
                $registry->registerTool(new ThemeWriteFileTool($workspace), 'domain_theme_studio');
                $registry->registerTool(new ThemeValidateAndPreviewTool($validator), 'domain_theme_studio');
            } catch (Throwable $e) {
                error_log('[DomainThemeStudio][domain_mcp.register] ' . $e->getMessage());
            }
        });
    }
}
