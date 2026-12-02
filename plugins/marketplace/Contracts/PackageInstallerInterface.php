<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\marketplace\Contracts;

use DomainSystem\Plugins\marketplace\DTO\InstallResult;
use DomainSystem\Plugins\marketplace\DTO\MarketplaceItem;

/**
 * Contrato para instalação/atualização atômica e Zero-Trust de pacotes remotos (SHA-256 + ZipSlip).
 */
interface PackageInstallerInterface
{
    public function install(MarketplaceItem $item, string $targetBaseDir, string $type = 'plugin'): InstallResult;
}
