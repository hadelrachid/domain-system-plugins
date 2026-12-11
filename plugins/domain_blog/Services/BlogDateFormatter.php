<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Services;

/**
 * Formatação de datas editoriais no padrão brasileiro (SRP).
 */
final class BlogDateFormatter
{
    public function formatPublishedBr(?string $datetime): string
    {
        if ($datetime === null || trim($datetime) === '') {
            return '';
        }
        $ts = strtotime($datetime);
        if ($ts === false) {
            return $datetime;
        }
        return date('d/m/Y \à\s H:i', $ts);
    }
}
