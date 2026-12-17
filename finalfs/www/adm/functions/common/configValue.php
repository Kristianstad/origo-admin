<?php
declare(strict_types=1);

// Loads a constant file from finalfs/www/adm/constants/<name>.php via __DIR__ (cwd-independent) and returns $<name>.
function configValue(string $name): mixed
{
    if (preg_match('/^[A-Za-z0-9_]+$/', $name) !== 1) {
        throw new InvalidArgumentException("Invalid config constant name: {$name}");
    }

    static $cache = [];
    if (array_key_exists($name, $cache)) {
        return $cache[$name];
    }

    $path = __DIR__ . '/../../constants/' . $name . '.php';
    if (!is_file($path)) {
        throw new RuntimeException("Config constant file not found: {$name}");
    }

    $value = (static function (string $__configFile, string $__configVar): mixed {
        require $__configFile;
        $defined = get_defined_vars();
        if (!array_key_exists($__configVar, $defined)) {
            throw new RuntimeException("Config constant \${$__configVar} was not defined in {$__configVar}.php");
        }
        return $defined[$__configVar];
    })($path, $name);

    $cache[$name] = $value;
    return $value;
}
