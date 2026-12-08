<?php
// Kontrollerar och normaliserar indentering (inledande tabbar, extra grundindentering efter <?php)
// och saknad avslutande radbrytning i PHP, JS och CSS.
// Körs med: php normalizeIndent.php [--fix] [--width=4] [sökväg ...]   Utan --fix skrivs ingenting.

const DEFAULT_PATHS = array('finalfs/www', '.agents');
const EXCLUDED_PATHS = array('finalfs/www/plugins/', 'finalfs/www/demokarta/', 'finalfs/www/preview/', 'finalfs/www/img/');
const EXTENSIONS = array('php', 'js', 'css');

function sourceFiles(array $paths): array
{
    $files = array();
    foreach ($paths as $path) {
        if (is_file($path)) {
            $files[] = $path;
            continue;
        }
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $name = str_replace('\\', '/', $file->getPathname());
            if (in_array($file->getExtension(), EXTENSIONS, true) && !isExcluded($name)) {
                $files[] = $name;
            }
        }
    }
    sort($files);
    return $files;
}

function isExcluded(string $path): bool
{
    foreach (EXCLUDED_PATHS as $excluded) {
        if (strpos($path, $excluded) === 0) {
            return true;
        }
    }
    return false;
}

// Tabbar räknas som hopp till nästa tabbstopp, så blandad indentering får rätt bredd.
function expandLeadingWhitespace(string $leading, int $width): string
{
    $column = 0;
    foreach (str_split($leading) as $char) {
        $column = $char === "\t" ? (intdiv($column, $width) + 1) * $width : $column + 1;
    }
    return str_repeat(' ', $column);
}

// Rader vars inledande tecken ligger inne i en sträng, heredoc eller inline-HTML är innehåll, inte indentering.
function protectedLines(string $source): array
{
    $contentTokens = array(T_INLINE_HTML, T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_START_HEREDOC, T_END_HEREDOC);
    $protected = array();
    $line = 0;
    $atLineStart = true;
    foreach (token_get_all($source) as $token) {
        $text = is_array($token) ? $token[1] : $token;
        $newlines = substr_count($text, "\n");
        if (is_array($token) && in_array($token[0], $contentTokens, true)) {
            if ($atLineStart) {
                $protected[$line] = true;
            }
            $inside = $newlines - (substr($text, -1) === "\n" ? 1 : 0);
            for ($i = 1; $i <= $inside; $i++) {
                $protected[$line + $i] = true;
            }
        }
        $line += $newlines;
        $atLineStart = substr($text, -1) === "\n";
    }
    return $protected;
}

function significantTokens(string $source): array
{
    $tokens = array();
    foreach (token_get_all($source, TOKEN_PARSE) as $token) {
        if (is_array($token)) {
            if (!in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true)) {
                $tokens[] = array($token[0], $token[1]);
            }
        } else {
            $tokens[] = $token;
        }
    }
    return $tokens;
}

function hasInlineHtml(string $source): bool
{
    foreach (token_get_all($source) as $token) {
        if (is_array($token) && $token[0] === T_INLINE_HTML) {
            return true;
        }
    }
    return false;
}

function normalizeSource(string $source, string $extension, int $width): array
{
    $lines = preg_split('/(?<=\n)/', $source, -1, PREG_SPLIT_NO_EMPTY);
    if ($extension === 'js') {
        foreach ($lines as $line) {
            if (substr_count($line, '`') % 2 === 1) {
                return array('text' => $source, 'changed' => 0, 'dedented' => 0, 'addedNewline' => false, 'skipped' => 0, 'error' => 'flerradig mallsträng, granska manuellt');
            }
        }
    }
    $protected = $extension === 'php' ? protectedLines($source) : array();
    $changed = 0;
    $skipped = 0;
    foreach ($lines as $index => $line) {
        if (!preg_match('/^([ \t]*\t[ \t]*)\S/', $line, $match)) {
            continue;
        }
        if (isset($protected[$index])) {
            $skipped++;
            continue;
        }
        $lines[$index] = expandLeadingWhitespace($match[1], $width).substr($line, strlen($match[1]));
        $changed++;
    }

    $dedented = 0;
    if ($extension === 'php' && !empty($lines) && preg_match('/^<\?php\b/', $lines[0]) && !hasInlineHtml($source)) {
        $minIndent = null;
        foreach ($lines as $index => $line) {
            if ($index === 0 || isset($protected[$index]) || trim($line) === '') {
                continue;
            }
            if (preg_match('/^( +)/', $line, $match)) {
                $indent = strlen($match[1]);
                $minIndent = $minIndent === null ? $indent : min($minIndent, $indent);
            } else {
                $minIndent = 0;
                break;
            }
        }
        if ($minIndent !== null && $minIndent >= $width) {
            foreach ($lines as $index => $line) {
                if ($index === 0 || isset($protected[$index])) {
                    continue;
                }
                if (trim($line) === '') {
                    continue;
                }
                if (strncmp($line, str_repeat(' ', $minIndent), $minIndent) === 0) {
                    $lines[$index] = substr($line, $minIndent);
                    $dedented++;
                }
            }
        }
    }

    $text = implode('', $lines);
    $addedNewline = false;
    if ($text !== '' && substr($text, -1) !== "\n") {
        $text .= "\n";
        $addedNewline = true;
    }

    $error = null;
    if ($extension === 'php' && ($changed > 0 || $dedented > 0 || $addedNewline)) {
        try {
            $compareText = $addedNewline ? substr($text, 0, -1) : $text;
            if (significantTokens($source) !== significantTokens($compareText)) {
                $error = 'koden skulle ändras, hoppar över filen';
            }
        } catch (ParseError $exception) {
            $error = 'kunde inte tolkas: '.$exception->getMessage();
        }
    }
    return array('text' => $text, 'changed' => $changed, 'dedented' => $dedented, 'addedNewline' => $addedNewline, 'skipped' => $skipped, 'error' => $error);
}

chdir(dirname(__DIR__, 4));
$fix = false;
$width = 4;
$paths = array();
foreach (array_slice($argv, 1) as $argument) {
    if ($argument === '--fix') {
        $fix = true;
    } elseif (preg_match('/^--width=([1-9]\d*)$/', $argument, $match)) {
        $width = (int) $match[1];
    } else {
        $paths[] = $argument;
    }
}

$files = sourceFiles($paths ?: DEFAULT_PATHS);
$filesToChange = 0;
$filesWithSkipped = 0;
$lineTotal = 0;
$dedentTotal = 0;
$newlineTotal = 0;
$skippedTotal = 0;
$errors = 0;
foreach ($files as $file) {
    $source = file_get_contents($file);
    $result = normalizeSource($source, pathinfo($file, PATHINFO_EXTENSION), $width);
    if ($result['error'] !== null) {
        $errors++;
        echo "$file: {$result['error']}\n";
        continue;
    }
    $hasChanges = $result['changed'] > 0 || $result['dedented'] > 0 || $result['addedNewline'];
    if (!$hasChanges && $result['skipped'] === 0) {
        continue;
    }
    if ($hasChanges) {
        $filesToChange++;
    }
    if ($result['skipped'] > 0) {
        $filesWithSkipped++;
    }
    $lineTotal += $result['changed'];
    $dedentTotal += $result['dedented'];
    if ($result['addedNewline']) {
        $newlineTotal++;
    }
    $skippedTotal += $result['skipped'];
    $details = array();
    if ($result['changed'] > 0) {
        $details[] = "{$result['changed']} tabbrader";
    }
    if ($result['dedented'] > 0) {
        $details[] = "{$result['dedented']} grundindenterade rader";
    }
    if ($result['addedNewline']) {
        $details[] = 'saknar slutradbrytning';
    }
    if ($result['skipped'] > 0) {
        $details[] = "{$result['skipped']} skyddade rader med tabb kvar (sträng, heredoc eller inline-HTML)";
    }
    echo "$file: ".implode(', ', $details)."\n";
    if ($fix && $hasChanges) {
        file_put_contents($file, $result['text']);
    }
}

echo 'Kontrollerade '.count($files)." filer.\n";
$action = $fix ? 'Ändrade' : 'Att ändra (kör med --fix):';
echo "$action $filesToChange filer ($lineTotal tabbrader, $dedentTotal grundindenterade rader, $newlineTotal slutradbrytningar); $skippedTotal skyddade rader i $filesWithSkipped filer lämnades orörda; $errors filer hoppades över.\n";
exit($errors > 0 || (!$fix && $filesToChange > 0) ? 1 : 0);
