<?php

/**
 * Render JavaScript tags
 * 
 * Supports:
 *   include(assets/file.js)         → minify
 *   include_minify(assets/file.js)  → minify
 *   include_nominify(assets/file.js)→ skip minification (for already minified bundles)
 */
use MatthiasMullie\Minify;

function renderJavaScriptTags(array $items): string
{
    $output = [];

    foreach ($items as $original) {
        $item = trim($original);
        if ($item === '') {
            continue;
        }

        // Try to match the three variants
        if (preg_match('#^(include|include_minify|include_nominify)\s*\(\s*(.+?)\s*\)$#i', $item, $m)) {
            $command  = strtolower($m[1]);
            $resource = $m[2];

            $content = fetchResourceContent($resource);

            if ($content === false) {
                require "./constants/proxyRoot.php";
                $escaped = htmlspecialchars($resource, ENT_QUOTES, 'UTF-8');
                $url = $proxyRoot . $_SERVER["REQUEST_URI"] . (strpos($_SERVER["REQUEST_URI"], '?') !== false ? '&' : '?') . 'badJson=y';
                echo '<script>alert("Filen ' . $escaped . ' kunde inte läsas! Ingen konfiguration skriven.");';
                echo '</script>';
                exit;
            }

            // Decide whether to minify or not
            $shouldMinify = ($command !== 'include_nominify');

            if ($shouldMinify) {
                $jsMinifier = new Minify\JS($content);
                $processedContent = $jsMinifier->minify();
            } else {
                $processedContent = $content;
            }

            // Ensure </script> does not break HTML
            $processedContent = str_replace('</script>', '<\/script>', $processedContent);
            $processedContent = str_replace('<!--', '<\!--', $processedContent);

            $output[] = "\t\t<script>\n\t\t\t{$processedContent}\n\t\t</script>";
            continue;
        }

        // Regular <script src="...">
        $src = htmlspecialchars($item, ENT_QUOTES, 'UTF-8');
        $output[] = "\t\t<script src=\"{$src}\"></script>";
    }

    return "\n" . implode(PHP_EOL, $output);
}
