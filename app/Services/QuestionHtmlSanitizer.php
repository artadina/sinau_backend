<?php

namespace App\Services;

use App\Models\Module;
use HTMLPurifier;
use HTMLPurifier_Config;

class QuestionHtmlSanitizer
{
    // FR-A05, FR-A11, AC-60, AC-62: sanitize formatting and this module's private question images.
    public function sanitize(?string $html, Module $module): string
    {
        $html = trim($html ?? '');

        if ($html === '') {
            return '';
        }

        $imagePrefix = '/modules/'.$module->id.'/question-images/';
        $html = preg_replace_callback('/<img\b[^>]*>/i', function (array $matches) use ($imagePrefix): string {
            if (! preg_match('/\bsrc\s*=\s*(["\'])(.*?)\1/i', $matches[0], $srcMatch)) {
                return '';
            }

            $src = html_entity_decode($srcMatch[2], ENT_QUOTES | ENT_HTML5);
            $validImageUrl = str_starts_with($src, $imagePrefix)
                && preg_match('/^[a-f0-9-]{36}\.(?:jpg|png)$/i', substr($src, strlen($imagePrefix)));

            return $validImageUrl ? $matches[0] : '';
        }, $html) ?? '';

        $config = HTMLPurifier_Config::createDefault();
        $config->set('HTML.Allowed', 'p,br,strong,b,em,i,u,ul,ol,li,img[src|alt]');
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true]);
        $config->set('Cache.SerializerPath', storage_path('framework/cache'));

        return (new HTMLPurifier($config))->purify($html);
    }
}
