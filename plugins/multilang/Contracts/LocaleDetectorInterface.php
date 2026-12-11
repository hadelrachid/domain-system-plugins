<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\multilang\Contracts;

use DomainSystem\Core\Http\Request;
use DomainSystem\Plugins\multilang\DTO\VisitorLocaleDto;

interface LocaleDetectorInterface
{
    public function detect(Request $request): VisitorLocaleDto;
}
