<?php

function printManagePageStart(
    ?string $view,
    array $configTables,
    ?string $focusTable,
    array $inheritPosts,
    array $currentSkin,
    array $keywordCategorized,
    array $categoriesByTable,
    array $categoryPosts,
    array $idPosts,
    string $errorAlert = ''
): void {
    echo <<<HTML
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8"/>
    <title>Administrationsverktyg för Origo</title>
    <link rel="shortcut icon" href="../img/png/logo.png">
    <script>
        let topFrame="";
HTML;

    includeDirectory('./js-functions/manage');
    echo "preservePageScroll();\n";
    $updateSelects = printKeywordCategoryScripts($keywordCategorized, $categoriesByTable);

    echo <<<HTML
    </script>
    <style>
HTML;

    printSkinVariables($currentSkin);
    require('./styles/common.css');
    require('./styles/manage.css');

    echo <<<HTML
    </style>
</head>
<body>

    <!-- Print the top buttons, including radio buttons to change view -->
    <form id="helpForm" action="help.php" target="topFrame">
        <button title="Visa/dölj hjälptext" class="topButton" onclick="toggleTopFrame('help');" type="submit">Hjälp</button>
    </form>
HTML;

    if ($view === 'Verktyg') {
        echo <<<HTML
    <form action="read_json.php" target="topFrame">
        <button title="Importera konfiguration från JSON-fil" class="topButton" onclick="toggleTopFrame('read_json');" type="submit">Importera JSON</button>
    </form>
    <form action="sql_import.php" target="topFrame">
        <button title="Kör SQL mot admin-databasen" class="topButton" onclick="toggleTopFrame('sql_import');" type="submit">Importera SQL</button>
    </form>
HTML;
        printRebuildRestrictedCacheButton();
    }
    if ($view === 'Sök') {
        printClearSearchCacheButton();
    }

    printViewSwitcher($view);

    echo <<<HTML

    <!-- Initialize iframes "topFrame" and "hiddenFrame", start hidden -->
    <iframe id="topFrame" name="topFrame" style="display:none;resize:vertical"></iframe>
    <iframe id="hiddenFrame" name="hiddenFrame" style="display:none"></iframe>

    <!-- Initialize form "multiselectForm" and set its target to topFrame -->
    <form id="multiselectForm" action="multiselect.php" method="get" target="topFrame"></form>

    <!-- Print a row of selection forms. What columns shown depends on the selected view -->
HTML;

    printHeadForms($view, $configTables, $focusTable, $inheritPosts);

    echo "\n    <script>\n";

    if ($errorAlert !== '') {
        echo $errorAlert;
    }

    echo $updateSelects;

    foreach ($categoryPosts as $postName => $category) {
        $table = substr($postName, 0, -8);
        $type = tableType($table);
        if (isset($idPosts[$type . 'Id'])) {
            $id = $idPosts[$type . 'Id'];
            $safeCategory = preg_replace('/[^A-Za-z0-9_\x80-\xff]/', '', str_replace(' ', '_', $category));
            $tableCategoriesJs = jsonForInlineJs($table . 'Categories');
            $typeSelectJs = jsonForInlineJs($type . 'Select');
            $categoryJs = jsonForInlineJs($category);
            $idJs = jsonForInlineJs($id);
            echo "document.getElementById({$tableCategoriesJs}).value={$categoryJs};\n";
            echo "updateSelect({$typeSelectJs}, {$table}{$safeCategory});\n";
            echo "document.getElementById({$typeSelectJs}).value={$idJs};\n";
        }
    }

    echo "    </script>\n";
}
