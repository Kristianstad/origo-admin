<?php
declare(strict_types=1);

function topFormHelpButton(string $helpId): string
{
    $safeHelpId = htmlspecialchars($helpId, ENT_QUOTES, 'UTF-8');
    return '<button aria-label="Hjälp" class="smallHelpButton" type="button" data-help-id="' . $safeHelpId . '">?</button>';
}
