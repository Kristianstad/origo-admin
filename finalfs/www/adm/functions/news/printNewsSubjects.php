<?php

    function printNewsSubjects($dbh, $username, $userNews, string $csrfToken = '')
    {
        if (!empty($userNews))
        {
            require('./constants/proxyRoot.php');
            $formAction=$proxyRoot.$_SERVER["PHP_SELF"];
            $safeAction=escapeHtml($formAction);
            $safeCsrfToken=escapeHtml($csrfToken);
            echo '<table>';
            foreach ($userNews as $aNews)
            {
                if (!in_array($username, $aNews['deletes']))
                {
                    $safeNewId=escapeHtml((string) $aNews['new_id']);
                    echo '<tr><td><li><a href="'.$safeAction.'?action=load&newId='.urlencode($aNews['new_id']).'&return=text">';
                    if (!in_array($username, $aNews['reads']))
                    {
                        echo '<b>';
                        printNews($dbh, $username, $aNews, array('abstract'));
                        echo '</b>';
                    }
                    else
                    {
                        printNews($dbh, $username, $aNews, array('abstract'));
                    }
                    echo '</a></li></td><td><form class="newsDeleteForm" method="post" action="'.$safeAction.'">';
                    echo '<input type="hidden" name="action" value="delete">';
                    echo '<input type="hidden" name="newId" value="'.$safeNewId.'">';
                    echo '<input type="hidden" name="csrf_token" value="'.$safeCsrfToken.'">';
                    echo '<button class="newsDeleteButton" type="submit" title="Radera" aria-label="Radera"><span aria-hidden="true">&#x1F5D1;&#xFE0E;</span></button>';
                    echo '</form></td></tr>';
                }
            }
            echo '</table>';
        }
        else
        {
            echo 'Det finns inga nyheter.';
        }
    }
