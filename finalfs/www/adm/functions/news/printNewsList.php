<?php

function printNewsList($userNews)
{
    $newsDate = array();
    foreach ($userNews as $key => $row)
    {
        $newsDate[$key] = $row['date'];
    }
    if (!empty($newsDate))
    {
        array_multisort($newsDate, SORT_DESC, $userNews);
    }
    $userNewsList=array_column($userNews, 'new_id');
    echo json_encode($userNewsList);
}
