<?php

function printKeywordCategoryScripts(array $keywordCategorized, array $categoriesByTable): string
{
    $updateSelects = '';
    foreach ($keywordCategorized as $categorized) {
        $categories = $categoriesByTable[$categorized];
        $sanitizedCategories = array();
        foreach ($categories as $category => $member) {
            $categoryKey = str_replace(array('-', '+', '/'), '', str_replace(' ', '_', $category));
            $sanitizedCategories[$categoryKey] = $member;
        }
        echo "var {$categorized}Categories = " . jsonForInlineJs(array_keys($sanitizedCategories)) . ";\n";
        $updateSelects .= "updateSelect('{$categorized}Categories', {$categorized}Categories);";
        foreach ($sanitizedCategories as $categoryKey => $member) {
            $member = array_merge(array(''), $member);
            echo "var {$categorized}{$categoryKey} = " . jsonForInlineJs($member) . ";\n";
        }
    }
    return $updateSelects;
}
