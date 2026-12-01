<?php

namespace App\Services\Article;

use HTMLPurifier;
use HTMLPurifier_Config;

class ArticleHtmlSanitizer
{
    public function sanitize(?string $html): ?string
    {
        if ($html === null) {
            return null;
        }

        $config = HTMLPurifier_Config::createDefault();
        $config->set('HTML.Allowed', 'p,br,h1,h2,h3,h4,strong,b,em,i,u,ul,ol,li,blockquote,a[href|title],pre,code,hr');
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true, 'tel' => true]);
        $config->set('Attr.EnableID', false);
        $config->set('HTML.SafeIframe', false);
        $config->set('Core.Encoding', 'UTF-8');

        return (new HTMLPurifier($config))->purify($html);
    }

    public function hasMeaningfulText(?string $html): bool
    {
        $text = html_entity_decode(strip_tags($html ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text) ?? '') !== '';
    }
}
