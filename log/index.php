<?php
require_once("../settings.php");
require_once("statistics.php");
require_once("format.php");

function dateParameter($name, $default)
{
    $date = $_GET[$name] ?? "";
    return strtotime($date) ? $date : $default;
}

function urlWithParameter($name, $value)
{
    return "?" . http_build_query(array_merge($_GET, array($name => $value)));
}

function urlWithoutParameter($name)
{
    return "?" . http_build_query(array_diff_key($_GET, array($name => "")));
}

$versionFilter = $_GET["version"] ?? "";
$localeFilter = $_GET["locale"] ?? "";
$skipDomainsText = trim($_GET["skipDomains"] ?? "");
$skipDomains = preg_split("/[\s,]+/", $skipDomainsText, -1, PREG_SPLIT_NO_EMPTY);

if(!isset($_GET["noSkip"]))
    $skipDomains[] = "graphia.app";

try
{
    $db = database();
    $allTime = logFilter($skipDomains, $versionFilter, $localeFilter);

    $earliestDate = date("Y-m-d", earliestUse($db, logFilter(array(), "", "")));
    $defaultFromDate = max($earliestDate, date("Y-m-d", strtotime("-28 days")));
    $fromDate = dateParameter("from-date", $defaultFromDate);
    $toDate = dateParameter("to-date", date("Y-m-d"));

    $inRange = narrowFilter($allTime, "time BETWEEN :from AND :to",
        array("from" => strtotime($fromDate), "to" => strtotime("$toDate + 1 day")));

    $verifiedEmails = verifiedEmails($db);
    $statistics = logStatistics($db, $allTime, $inRange, $verifiedEmails);
}
catch(Exception $e)
{
    http_response_code(500);
    exit(escape($e->getMessage()));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<title>Graphia Tracking Log</title>
<link rel="stylesheet" href="https://stackpath.bootstrapcdn.com/bootstrap/4.3.1/css/bootstrap.min.css" integrity="sha384-ggOyR0iXCbMQv3Xipma34MD+dH/1fQ784/j6cY/iJTQUOhcWr7x9JvoRxT2MZw1T" crossorigin="anonymous">
<style>
.highlight1 { background-color: firebrick; color: white; }
.highlight2 { background-color: chocolate; color: white; }
.highlight3 { background-color: gold; color: black; }
</style>
</head>
<body>
<script src="https://code.jquery.com/jquery-3.3.1.slim.min.js" integrity="sha384-q8i/X+965DzO0rT7abK41JStQIAqVgRVzpbzo5smXKp4YfRvH+8abtTE1Pi6jizo" crossorigin="anonymous"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/popper.js/1.14.7/umd/popper.min.js" integrity="sha384-UO2eT0CpHqdSJQ6hJty5KVphtPhzWj9WO1clHTMGa3JDZwrnQq4sF86dIHNDz0W1" crossorigin="anonymous"></script>
<script src="https://stackpath.bootstrapcdn.com/bootstrap/4.3.1/js/bootstrap.min.js" integrity="sha384-JjSmVgyd0p3pXB1rRibZUAYoIIy6OrQ6VrjIEaFf/nJGzIxFDsf4x0xIM+B07jRM" crossorigin="anonymous"></script>
<div class="content">

<nav id="auth-navbar" class="navbar sticky-top navbar-light bg-light">
<a class="navbar-brand" href="?">Graphia Tracking Log</a>
<div>
<?php foreach(array("version" => $versionFilter, "locale" => $localeFilter) as $name => $value): ?>
<?php if($value !== ""): ?>
<a class="btn btn-sm btn-outline-primary" title="Remove <?= $name ?> filter" href="<?= escape(urlWithoutParameter($name)) ?>"><?= escape($value) ?> &times;</a>
<?php endif; ?>
<?php endforeach; ?>
</div>

<form class="form-inline" action="#">
<?php foreach(array_diff_key($_GET, array_flip(array("from-date", "to-date", "skipDomains"))) as $name => $value): ?>
<input type="hidden" name="<?= escape($name) ?>" value="<?= escape($value) ?>">
<?php endforeach; ?>
Date Range:
<input class="form-control" type="date" name="from-date" min="<?= $earliestDate ?>" value="<?= escape($fromDate) ?>"> -
<input class="form-control" type="date" name="to-date" min="<?= $earliestDate ?>" value="<?= escape($toDate) ?>">
&nbsp;
Skip Domains:
<input class="form-control" type="text" name="skipDomains" value="<?= escape($skipDomainsText) ?>">
&nbsp;
  <input class="btn btn-primary" type="submit" value="Apply">
</form>

</nav>

<script>
function lookupIp(ip)
{
    var req = new XMLHttpRequest();
    req.addEventListener("load", function()
    {
        var hostname = this.responseText;

        document.querySelectorAll("[data-ip]").forEach(function(element)
        {
            if(element.dataset.ip === ip)
                element.innerText = hostname;
        });
    });

    req.open("GET", "reversednslookup.php?ip=" + encodeURIComponent(ip));
    req.send();
}
</script>

<?php if($statistics["count"] === 0): ?>
<p class="p-3">No entries match these filters</p>
<?php
else:
    $numUsers = count($statistics["emailCounts"]);

    $emailLink = function($email) use ($verifiedEmails)
    {
        return isset($verifiedEmails[$email]) ? mailToLink($email) : escape($email);
    };
?>
<table class="table">
<tr>
<th>Count</th>
<th>Users</th>
<th>Count per User</th>
<th colspan="2">Domains</th>
<th colspan="2">Email addresses</th>
</tr>
<tr>
<td><?= $statistics["count"] ?></td>
<td><?= $numUsers ?></td>
<td><?= round($statistics["count"] / $numUsers, 1) ?></td>
<td><strong>Recent</strong>:<br><?= recentList($statistics["domainCounts"], "googleLuckyLink") ?></td>
<td><strong>Overall</strong>:<br><?= summariseCounts($statistics["domainCounts"], "googleLuckyLink") ?></td>
<td><strong>Recent</strong>:<br><?= recentList($statistics["emailCounts"], $emailLink) ?></td>
<td><strong>Overall</strong>:<br><?= summariseCounts($statistics["emailCounts"], $emailLink) ?></td>
</tr>
</table>

<table class="table">
<tr>
<?php foreach($statistics["versions"] as $version => $versionData): ?>
<th><a href="<?= escape(urlWithParameter("version", $version)) ?>"><?= escape($version) ?></a> (<?= percentage($versionData["count"], $statistics["count"], 1) ?>%)</th>
<?php endforeach; ?>
</tr>
<tr>
<?php foreach($statistics["versions"] as $versionData): ?>
<td>
<?php foreach($versionData["osCounts"] as $osName => $osCount): ?>
<div data-toggle="tooltip" title="<?= escape(osVersionSummary($versionData["osVersionCounts"][$osName])) ?>"><?= escape($osName) ?> (<?= percentage($osCount, $versionData["count"]) ?>%)</div>
<?php endforeach; ?>
</td>
<?php endforeach; ?>
</tr>
</table>

<table class="table">
<tr>
<?php foreach(array_keys($statistics["localeCounts"]) as $locale): ?>
<th><a href="<?= escape(urlWithParameter("locale", $locale)) ?>"><?= escape($locale) ?></a></th>
<?php endforeach; ?>
</tr>
<tr>
<?php foreach($statistics["localeCounts"] as $count): ?>
<td><?= percentage($count, array_sum($statistics["localeCounts"])) ?>%</td>
<?php endforeach; ?>
</tr>
</table>

<table class="table">
<tr>
<th>Email Address</th>
<th>Uses in Date Range</th>
<th>Time Since First Use</th>
<th>Overall Uses Per Month</th>
<th>Locale</th>
<th>Version</th>
<th>Last Used</th>
<th>IP Address</th>
</tr>
<?php foreach($statistics["users"] as $user): ?>
<tr>
<td><?= $emailLink($user["address"]) ?></td>
<td class="<?= highlightClass($user["uses"], array(20, 15, 10)) ?>"><?= $user["uses"] ?></td>
<td class="<?= highlightClass($user["secondsUsed"], array_map("daysInSeconds", array(365, 6 * 31, 31))) ?>"><?= secondsToSpan($user["secondsUsed"]) ?></td>
<td class="<?= highlightClass($user["usesPerMonth"], array(5, 1, 0.3)) ?>"><?= $user["usesPerMonth"] ?></td>
<td><?= escape($user["locale"]) ?></td>
<td><?= escape($user["version"]) ?><?= $user["os"] != "" ? escape(" ({$user['os']})") : "" ?></td>
<td><?= epochTimeToHumanReadable($user["lastUse"]) ?></td>
<td><a href="#" data-ip="<?= escape($user["ip"]) ?>" onclick="lookupIp(this.dataset.ip); return false;"><?= escape($user["ip"]) ?></a></td>
</tr>
<?php endforeach; ?>
</table>
<?php endif; ?>

</div>
</body>
</html>
