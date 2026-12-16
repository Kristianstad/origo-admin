<?php
declare(strict_types=1);

// Returns the iframe URL for the news module matching how authorization was invoked.
function newsIframeSrc(string $formAction): string
{
    return basename($formAction) === 'authorization-loader.php'
        ? dirname($formAction) . '/news-loader.php'
        : './news.php';
}
