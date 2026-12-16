<?php
declare(strict_types=1);

use MatthiasMullie\Minify;

// Renders CSS (<link>/<style>) or JS (<script>) tags for writeConfig, throwing RuntimeException if an included asset cannot be read.
function renderAssetTags(array $items, string $type): string
{
    if ($type !== 'css' && $type !== 'js') {
        throw new InvalidArgumentException("Unsupported asset type: {$type}");
    }

    $pattern = $type === 'css'
        ? '#^(include)\s*\(\s*(.+?)\s*\)$#i'
        : '#^(include|include_minify|include_nominify)\s*\(\s*(.+?)\s*\)$#i';

    $output = [];

    foreach ($items as $original) {
        $item = trim((string) $original);
        if ($item === '') {
            continue;
        }

        if (preg_match($pattern, $item, $m) === 1) {
            $command  = strtolower($m[1]);
            $resource = $m[2];
            $content  = fetchResourceContent($resource);

            if ($content === false) {
                $prefix = $type === 'css' ? 'CSS-filen ' : 'Filen ';
                throw new RuntimeException($prefix . $resource . ' kunde inte läsas! Ingen konfiguration skriven.');
            }

            if ($type === 'css') {
                $minifier = new Minify\CSS($content);
                $processed = $minifier->minify();
                $output[] = "\t\t<style>\n\t\t\t{$processed}\n\t\t</style>";
            } else {
                $processed = ($command !== 'include_nominify')
                    ? (new Minify\JS($content))->minify()
                    : $content;
                $processed = str_replace('</script>', '<\/script>', $processed);
                $processed = str_replace('<!--', '<\!--', $processed);
                $output[] = "\t\t<script>\n\t\t\t{$processed}\n\t\t</script>";
            }
            continue;
        }

        $escaped = htmlspecialchars($item, ENT_QUOTES, 'UTF-8');
        if ($type === 'css') {
            $output[] = "\t\t<link rel=\"stylesheet\" href=\"{$escaped}\">";
        } else {
            $output[] = "\t\t<script src=\"{$escaped}\"></script>";
        }
    }

    return "\n" . implode(PHP_EOL, $output);
}
