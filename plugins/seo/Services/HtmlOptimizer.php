<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\seo\Services;

use DomainSystem\Plugins\seo\Contracts\HtmlOptimizerInterface;

class HtmlOptimizer implements HtmlOptimizerInterface
{
    public function compressHtml(string $html): string
    {
        $original = $html;
        $protected = [];
        $i = 0;

        $protect = static function (array $matches) use (&$protected, &$i): string {
            $placeholder = "\x01P{$i}\x02";
            $protected[$placeholder] = $matches[0];
            $i++;
            return $placeholder;
        };

        // 1. Proteger <pre>, <code>, <script>, <style>, <textarea>
        $step1 = preg_replace_callback('/<(pre|code|script|style|textarea)\b[^>]*>.*?<\/\1>/is', $protect, $html);
        if ($step1 === null) {
            return $original;
        }

        // 2. Remove comentários HTML (exceto condicionais IE)
        $step2 = preg_replace('/<!--(?!\s*(?:\[if [^\]]+]|<!|>))(?:(?!-->).)*-->/s', '', $step1);
        if ($step2 === null) {
            return $original;
        }

        // 3. Colapsa quebras de linha e múltiplos espaços em um único espaço
        $step3 = preg_replace('/\s+/', ' ', $step2);
        if ($step3 === null) {
            return $original;
        }

        // 4. Restaura conteúdos protegidos
        return trim(strtr($step3, $protected));
    }
}
