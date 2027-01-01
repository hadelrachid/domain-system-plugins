<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_theme_studio\Contracts;

/**
 * Contrato (SRP/DIP) para manipulação isolada de temas em rascunho (nunca toca no tema ativo).
 */
interface ThemeDraftWorkspaceInterface
{
    /**
     * @return list<array<string, mixed>>
     */
    public function listInstalledThemes(): array;

    public function getActiveThemeSlug(): string;

    /**
     * @param array<string, mixed> $metadata
     * @return array<string, mixed>
     */
    public function createDraft(string $slug, array $metadata): array;

    /**
     * @return array{ok: bool, path: string, bytes: int, sha256: string}
     */
    public function writeFile(string $slug, string $relativePath, string $content, string $actorHash = 'system'): array;

    public function resolveDraftRoot(string $slug): ?string;
}
