<?php
function escape($text)
{
    return htmlspecialchars((string)$text, ENT_QUOTES | ENT_SUBSTITUTE);
}

function percentage($count, $total, $decimals = 0)
{
    return round(($count * 100) / $total, $decimals);
}

function firstResultLink($text)
{
    // DuckDuckGo only redirects to the result when there is no referrer
    return "<a rel=\"noreferrer\" href=\"https://duckduckgo.com/?q=" .
        urlencode("!ducky $text") . "\">" . escape($text) . "</a>";
}

function mailToLink($email)
{
    return "<a href=\"mailto:" . escape($email) . "?subject=Graphia\">" .
        escape($email) . "</a>";
}

function recentList($counts, $formatElement)
{
    $maxElements = 5;
    $recent = array_slice(array_keys($counts), 0, $maxElements);

    return implode("", array_map(function($element) use ($formatElement)
    {
        return $formatElement($element) . "<br>";
    }, $recent));
}

function summariseCounts($counts, $formatElement)
{
    $maxElements = 4;

    arsort($counts);
    $total = array_sum($counts);
    $top = array_slice($counts, 0, $maxElements, true);
    $others = $total - array_sum($top);

    $summary = "";
    foreach($top as $element => $count)
        $summary .= $formatElement($element) . " (" . percentage($count, $total) . "%)<br>";

    if($others > 0)
        $summary .= "Others (" . percentage($others, $total) . "%)";

    return $summary;
}

function osVersionSummary($counts)
{
    arsort($counts);
    $total = array_sum($counts);

    $lines = array();
    foreach($counts as $osVersion => $count)
    {
        $percentage = percentage($count, $total) ?: "<1";
        $lines[] = "$osVersion ($percentage%)";
    }

    return implode("\n", $lines);
}

// The thresholds are in descending order
function highlightClass($value, $thresholds)
{
    foreach($thresholds as $i => $threshold)
    {
        if($value >= $threshold)
            return "highlight" . ($i + 1);
    }

    return "";
}

function daysInSeconds($days)
{
    return $days * 24 * 60 * 60;
}

function secondsToSpan($seconds)
{
    if($seconds === 0)
        return "Once";

    $minuteInSecs = 60;
    $hourInSecs = $minuteInSecs * 60;

    $dtF = new DateTime('@0');
    $dtT = new DateTime("@$seconds");
    $span = $dtF->diff($dtT);

    if($seconds < $minuteInSecs)
        return $span->format('%s seconds');
    else if($seconds < $hourInSecs)
        return $span->format('%i minutes');
    else if($seconds < daysInSeconds(1))
        return $span->format('%h hours');
    else if($seconds < daysInSeconds(31))
        return $span->format('%a days');
    else if($seconds < daysInSeconds(365))
        return $span->format('%m months %d days');

    return $span->format('%y years %m months');
}

function epochTimeToHumanReadable($time)
{
    $tz = 'Europe/London';
    $now = new DateTime("now", new DateTimeZone($tz));
    $now->setTime(0, 0);

    $dt = clone $now;
    $dt->setTimestamp($time);

    $dtDateOnly = clone $dt;
    $dtDateOnly->setTime(0, 0);

    $diff = $dtDateOnly->diff($now);
    $daysDiff = $diff->days;

    if($daysDiff == 0)
        return $dt->format('H:i') . " Today";
    else if($daysDiff == 1)
        return $dt->format('H:i') . " Yesterday";
    else if($daysDiff < 7)
        return $dt->format('H:i l');

    return $dt->format('H:i d-m-Y');
}
?>
