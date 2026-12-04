<?php

function printUniqueLogins(array $lastlogins): void
{
    $tz = new DateTimeZone('Europe/Stockholm');
    echo '<br><b>Antal unika AD-användare som har loggat in i någon karta</b><br>';

    $lastloginDayTimestamps = array();
    foreach (array_filter($lastlogins) as $date) {
        $lastloginDayTimestamps[] = (new DateTime(substr((string) $date, 0, 10), $tz))
            ->setTime(0, 0, 0)
            ->getTimestamp();
    }

    $today = (new DateTime('today', $tz))->setTime(0, 0, 0);
    $todayTimestamp = $today->getTimestamp();
    $firstDayOfWeek = (new DateTime('Monday this week', $tz))->setTime(0, 0, 0);
    $firstDayOfMonth = (new DateTime('first day of this month', $tz))->setTime(0, 0, 0);
    $firstDayOfYear = (new DateTime('first day of this year', $tz))->setTime(0, 0, 0);
    $oneWeekAgo = (new DateTime('today -1 week', $tz))->setTime(0, 0, 0);
    $oneMonthAgo = (new DateTime('today -1 month', $tz))->setTime(0, 0, 0);
    $oneYearAgo = (new DateTime('today -1 year', $tz))->setTime(0, 0, 0);

    $swedishMonths = array(
        1 => 'januari',
        2 => 'februari',
        3 => 'mars',
        4 => 'april',
        5 => 'maj',
        6 => 'juni',
        7 => 'juli',
        8 => 'augusti',
        9 => 'september',
        10 => 'oktober',
        11 => 'november',
        12 => 'december',
    );
    $monthName = $swedishMonths[(int) $firstDayOfMonth->format('n')];

    $periods = array(
        'Idag, ' . $today->format('Y-m-d') => $todayTimestamp,
        'Vecka ' . $firstDayOfWeek->format('W') => $firstDayOfWeek->getTimestamp(),
        $monthName => $firstDayOfMonth->getTimestamp(),
        $firstDayOfYear->format('Y') => $firstDayOfYear->getTimestamp(),
        'Sedan ' . $oneWeekAgo->format('Y-m-d') => $oneWeekAgo->getTimestamp(),
        'Sedan ' . $oneMonthAgo->format('Y-m-d') => $oneMonthAgo->getTimestamp(),
        'Sedan ' . $oneYearAgo->format('Y-m-d') => $oneYearAgo->getTimestamp(),
    );

    foreach ($periods as $label => $fromTimestamp) {
        echo $label . ': ' . countLoginsSince($lastloginDayTimestamps, $fromTimestamp, $todayTimestamp) . '<br>';
    }
}
