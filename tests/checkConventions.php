<?php
declare(strict_types=1);
// Checks repository conventions across the entire codebase:
// - LF line endings and trailing newline in text files
// - JavaScript syntax (node --check) in finalfs/www/adm/js-functions/
// - File structure rules (one function per file in functions/ and js-functions/, one variable per file in constants/)
//
// Usage:
//   php tests/checkConventions.php [--require-node]

$repoRoot = dirname(__DIR__);
chdir($repoRoot);

$cliArgs = $_SERVER['argv'] ?? array();
$requireNode = is_array($cliArgs) && in_array('--require-node', $cliArgs, true);
$errors = array();
$warnings = array();

function isExcludedPath(string $path): bool
{
    $prefixes = array(
        '.git/',
        'finalfs/www/plugins/',
        'finalfs/www/demokarta/',
        'finalfs/www/preview/',
        'finalfs/www/img/',
        'finalfs/www/composer/',
    );
    foreach ($prefixes as $prefix) {
        if (strpos($path, $prefix) === 0) {
            return true;
        }
    }
    return false;
}

function isRepoTextFile(string $path): bool
{
    $extensions = array('php', 'js', 'css', 'md', 'sql', 'sh', 'html', 'json', 'yml', 'yaml', 'txt', 'neon');
    $names = array('Dockerfile', 'Dockerfile.dev', '.gitattributes', '.dockerignore', '.gitignore', '.editorconfig');
    return in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), $extensions, true)
        || in_array(basename($path), $names, true)
        || strpos($path, 'finalfs/start/') === 0;
}

/**
 * Returns names of all top-level functions (brace depth 0) in a PHP file.
 *
 * @return array<int, string>
 */
function phpTopLevelFunctions(string $source): array
{
    $tokens = token_get_all($source);
    $names = array();
    $depth = 0;
    $expectName = false;
    foreach ($tokens as $token) {
        if (is_array($token)) {
            if ($token[0] === T_FUNCTION && $depth === 0) {
                $expectName = true;
            } elseif ($expectName && $token[0] === T_STRING) {
                $names[] = $token[1];
                $expectName = false;
            } elseif ($token[0] === T_CURLY_OPEN || $token[0] === T_DOLLAR_OPEN_CURLY_BRACES) {
                $depth++;
            }
        } else {
            if ($token === '{') {
                $depth++;
            } elseif ($token === '}') {
                $depth = max(0, $depth - 1);
            } elseif ($expectName && $token === '(') {
                // Anonymous function / closure
                $expectName = false;
            }
        }
    }
    return $names;
}

/**
 * Returns names of all top-level variables assigned in a constants file.
 *
 * @return array<int, string>
 */
function phpTopLevelAssignedVars(string $source): array
{
    $tokens = token_get_all($source);
    $vars = array();
    $depth = 0;
    $count = count($tokens);
    for ($i = 0; $i < $count; $i++) {
        $token = $tokens[$i];
        if (!is_array($token)) {
            if ($token === '{') {
                $depth++;
            } elseif ($token === '}') {
                $depth = max(0, $depth - 1);
            }
            continue;
        }
        if ($token[0] === T_CURLY_OPEN || $token[0] === T_DOLLAR_OPEN_CURLY_BRACES) {
            $depth++;
            continue;
        }
        if ($depth !== 0 || $token[0] !== T_VARIABLE) {
            continue;
        }
        for ($j = $i + 1; $j < $count; $j++) {
            $next = $tokens[$j];
            if (is_array($next) && in_array($next[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true)) {
                continue;
            }
            if ($next === '=') {
                $vars[ltrim($token[1], '$')] = true;
            }
            break;
        }
    }
    return array_keys($vars);
}

/**
 * Returns names of named top-level functions in a JS file (start of line without indentation).
 *
 * @return array<int, string>
 */
function jsTopLevelFunctions(string $source): array
{
    $names = array();
    $lines = preg_split('/\r?\n/', $source) ?: array();
    foreach ($lines as $line) {
        if (preg_match('/^(?:async\s+)?function\s+([A-Za-z_$][A-Za-z0-9_$]*)\s*\(/', $line, $match) === 1) {
            $names[] = $match[1];
        }
    }
    return $names;
}

// 1. LF line endings and trailing newline in relevant text files
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator('.', FilesystemIterator::SKIP_DOTS));
$checkedTextFiles = 0;
foreach ($iterator as $file) {
    /** @var SplFileInfo $file */
    if (!$file->isFile()) {
        continue;
    }
    $path = preg_replace('#^\./#', '', str_replace('\\', '/', $file->getPathname())) ?? '';
    if (isExcludedPath($path) || !isRepoTextFile($path)) {
        continue;
    }
    $checkedTextFiles++;
    $content = file_get_contents($path);
    if ($content === false) {
        $errors[] = "{$path}: kunde inte läsas";
        continue;
    }
    if (strpos($content, "\r\n") !== false) {
        $errors[] = "{$path}: innehåller CRLF, förväntat LF";
    }
    if ($content !== '' && substr($content, -1) !== "\n") {
        $errors[] = "{$path}: saknar avslutande radbrytning";
    }
}

// 2. File structure: PHP helper functions in functions/<dir>/*.php
$checkedPhpHelpers = 0;
foreach (glob('finalfs/www/adm/functions/*/*.php') ?: array() as $file) {
    $checkedPhpHelpers++;
    $expected = pathinfo($file, PATHINFO_FILENAME);
    $source = file_get_contents($file);
    if ($source === false) {
        $errors[] = "{$file}: kunde inte läsas";
        continue;
    }
    $functions = phpTopLevelFunctions($source);
    if ($functions !== array($expected)) {
        $found = empty($functions) ? 'ingen funktion' : implode(', ', $functions);
        $errors[] = "{$file}: förväntade exakt en toppnivåfunktion '{$expected}', hittade: {$found}";
    }
}

// 3. File structure + syntax: JS helper functions in js-functions/<dir>/*.js
$nodeExit = 1;
$nodeOut = array();
exec('node --version 2>&1', $nodeOut, $nodeExit);
$nodeAvailable = ($nodeExit === 0);
if (!$nodeAvailable) {
    if ($requireNode) {
        $errors[] = 'node saknas i PATH men --require-node angavs';
    } else {
        $warnings[] = 'JavaScript-syntax (node --check) hoppades över eftersom node saknas';
    }
}

$checkedJsHelpers = 0;
foreach (glob('finalfs/www/adm/js-functions/*/*.js') ?: array() as $file) {
    $checkedJsHelpers++;
    $expected = pathinfo($file, PATHINFO_FILENAME);
    $source = file_get_contents($file);
    if ($source === false) {
        $errors[] = "{$file}: kunde inte läsas";
        continue;
    }
    $functions = jsTopLevelFunctions($source);
    if ($functions !== array($expected)) {
        $found = empty($functions) ? 'ingen funktion' : implode(', ', $functions);
        $errors[] = "{$file}: förväntade exakt en toppnivåfunktion '{$expected}', hittade: {$found}";
    }
    if ($nodeAvailable) {
        $syntaxOut = array();
        $syntaxExit = 0;
        exec('node --check ' . escapeshellarg($file) . ' 2>&1', $syntaxOut, $syntaxExit);
        if ($syntaxExit !== 0) {
            $errors[] = "{$file}: JavaScript-syntaxfel\n  " . implode("\n  ", $syntaxOut);
        }
    }
}

// 4. File structure: constant files in constants/*.php
$checkedConstants = 0;
foreach (glob('finalfs/www/adm/constants/*.php') ?: array() as $file) {
    $checkedConstants++;
    $expected = pathinfo($file, PATHINFO_FILENAME);
    $source = file_get_contents($file);
    if ($source === false) {
        $errors[] = "{$file}: kunde inte läsas";
        continue;
    }
    $vars = phpTopLevelAssignedVars($source);
    if ($vars !== array($expected)) {
        $found = empty($vars) ? 'ingen variabel' : implode(', ', $vars);
        $errors[] = "{$file}: förväntade exakt en toppnivåvariabel '\${$expected}', hittade: {$found}";
    }
}

// 5. Explicit common/ dependencies in entry points that do not call includeDirectory(.../functions/common)
/**
 * @param array<string, string> $commonFuncs
 * @return string[]
 */
function phpReferencedCommonFunctions(string $source, array $commonFuncs): array
{
    $tokens = token_get_all($source);
    $refs = array();
    $count = count($tokens);
    for ($i = 0; $i < $count; $i++) {
        if (!is_array($tokens[$i])) {
            continue;
        }
        if ($tokens[$i][0] === T_STRING && isset($commonFuncs[$tokens[$i][1]])) {
            $prev = $i - 1;
            while ($prev >= 0 && is_array($tokens[$prev]) && $tokens[$prev][0] === T_WHITESPACE) {
                $prev--;
            }
            if ($prev >= 0 && is_array($tokens[$prev]) && in_array($tokens[$prev][0], array(T_FUNCTION, T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_NEW), true)) {
                continue;
            }
            $next = $i + 1;
            while ($next < $count && is_array($tokens[$next]) && $tokens[$next][0] === T_WHITESPACE) {
                $next++;
            }
            if ($next < $count && $tokens[$next] === '(') {
                $refs[$tokens[$i][1]] = true;
            }
        } elseif ($tokens[$i][0] === T_CONSTANT_ENCAPSED_STRING) {
            $val = trim($tokens[$i][1], "'\"");
            if (isset($commonFuncs[$val])) {
                $refs[$val] = true;
            }
        }
    }
    return array_keys($refs);
}

$commonFuncs = array();
foreach (glob('finalfs/www/adm/functions/common/*.php') ?: array() as $commonFile) {
    $commonFuncs[pathinfo($commonFile, PATHINFO_FILENAME)] = $commonFile;
}

$checkedExplicitEntries = 0;
foreach (glob('finalfs/www/adm/*.php') ?: array() as $entryFile) {
    $source = file_get_contents($entryFile);
    if ($source === false) {
        $errors[] = "{$entryFile}: kunde inte läsas";
        continue;
    }
    // Strip comments before checking includeDirectory calls so commented-out lines do not count.
    $codeOnly = '';
    foreach (token_get_all($source) as $token) {
        if (is_array($token)) {
            if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                continue;
            }
            $codeOnly .= $token[1];
        } else {
            $codeOnly .= $token;
        }
    }
    if (preg_match('#includeDirectory\s*\([^)]*functions/common#', $codeOnly) === 1) {
        continue;
    }
    $checkedExplicitEntries++;

    $loaded = array();
    if (preg_match_all('#functions/common/([A-Za-z0-9_]+)\.php#', $codeOnly, $loadedMatches) > 0) {
        $loaded = array_values(array_unique($loadedMatches[1]));
    }
    sort($loaded);

    $scanFiles = array($entryFile);
    if (preg_match_all('#includeDirectory\s*\([^)]*functions/([A-Za-z0-9_]+)#', $codeOnly, $dirMatches) > 0) {
        foreach (array_unique($dirMatches[1]) as $moduleDir) {
            if ($moduleDir === 'common') {
                continue;
            }
            foreach (glob("finalfs/www/adm/functions/{$moduleDir}/*.php") ?: array() as $modFile) {
                $scanFiles[] = $modFile;
            }
        }
    }

    $needed = array();
    $queue = array();
    foreach ($scanFiles as $scanFile) {
        $scanSource = file_get_contents($scanFile);
        if ($scanSource === false) {
            continue;
        }
        foreach (phpReferencedCommonFunctions($scanSource, $commonFuncs) as $fn) {
            if (!isset($needed[$fn])) {
                $needed[$fn] = true;
                $queue[] = $fn;
            }
        }
    }
    while (!empty($queue)) {
        $fn = array_shift($queue);
        $commonSource = file_get_contents($commonFuncs[$fn]);
        if ($commonSource === false) {
            continue;
        }
        foreach (phpReferencedCommonFunctions($commonSource, $commonFuncs) as $subFn) {
            if (!isset($needed[$subFn])) {
                $needed[$subFn] = true;
                $queue[] = $subFn;
            }
        }
    }
    $neededList = array_keys($needed);
    sort($neededList);

    $missing = array_diff($neededList, $loaded);
    $extra = array_diff($loaded, $neededList);
    if (!empty($missing)) {
        $errors[] = "{$entryFile}: saknar require_once för common-funktioner: " . implode(', ', $missing);
    }
    if (!empty($extra)) {
        $errors[] = "{$entryFile}: laddar oanvända common-funktioner: " . implode(', ', $extra);
    }
}

echo "Kontrollerade {$checkedTextFiles} textfiler, {$checkedPhpHelpers} PHP-hjälpfiler, {$checkedJsHelpers} JS-hjälpfiler, {$checkedConstants} konstantfiler och {$checkedExplicitEntries} explicita entry points.\n";
foreach ($warnings as $warning) {
    echo "Varning: {$warning}\n";
}
foreach ($errors as $error) {
    fwrite(STDERR, "FEL: {$error}\n");
}
echo empty($errors) ? "OK.\n" : "Misslyckades.\n";
exit(empty($errors) ? 0 : 1);
