<?php
function narrowFilter($filter, $condition, $parameters = array())
{
    return array(
        "condition" => $filter["condition"] . " AND $condition",
        "parameters" => $filter["parameters"] + $parameters
    );
}

function logFilter($skipDomains, $version, $locale)
{
    $filter = array("condition" => "locale != 'C'", "parameters" => array());

    foreach($skipDomains as $i => $skipDomain)
    {
        $filter = narrowFilter($filter, "email NOT LIKE :skipDomain$i",
            array("skipDomain$i" => "%$skipDomain"));
    }

    if($version !== "")
        $filter = narrowFilter($filter, "version LIKE :version", array("version" => "%$version%"));

    if($locale !== "")
        $filter = narrowFilter($filter, "locale = :locale", array("locale" => $locale));

    return $filter;
}

function selectFromLog($db, $columns, $filter, $clauses = "")
{
    $statement = $db->prepare("SELECT $columns FROM log WHERE {$filter['condition']} $clauses");
    $statement->execute($filter["parameters"]);

    return $statement;
}

function earliestUse($db, $filter)
{
    return (int)selectFromLog($db, "min(time)", $filter)->fetchColumn();
}

function productsByUse($db, $filter)
{
    return selectFromLog($db, "product", narrowFilter($filter, "product IS NOT NULL"),
        "GROUP BY product ORDER BY COUNT(*) DESC")->fetchAll(PDO::FETCH_COLUMN);
}

// The addresses are the keys of the returned array
function verifiedEmails($db)
{
    $statement = $db->query("SELECT lower(address) FROM emails WHERE verified = 1");
    return array_flip($statement->fetchAll(PDO::FETCH_COLUMN));
}

function withoutRareEntries($counts)
{
    $total = array_sum($counts);

    return array_filter($counts, function($count) use ($total)
    {
        return ($count * 100) / $total > 1.0;
    });
}

function domainOf($email)
{
    return substr(strrchr($email, "@"), 1);
}

function osVersionsByProductVersion($db, $filter)
{
    $osVersions = array();

    foreach(selectFromLog($db, "version, os", $filter) as $row)
    {
        list($kernel, , $osName, $osVersion) = array_pad(explode(" ", $row["os"]), 4, "");

        if($kernel === "linux")
        {
            $osVersion = "$osName $osVersion";
            $osName = $kernel;
        }

        $osVersions[$row["version"]][$osName][] = $osVersion;
    }

    return $osVersions;
}

function versionStatistics($db, $filter)
{
    $versions = array();

    foreach(osVersionsByProductVersion($db, $filter) as $version => $osVersions)
    {
        $osCounts = array_map("count", $osVersions);
        arsort($osCounts);

        $versions[$version] = array(
            "count" => array_sum($osCounts),
            "osCounts" => $osCounts,
            "osVersionCounts" => array_map("array_count_values", $osVersions)
        );
    }

    uasort($versions, function($a, $b) { return $b["count"] - $a["count"]; });

    $commonVersions = withoutRareEntries(array_map(function($version)
    {
        return $version["count"];
    }, $versions));

    return array_intersect_key($versions, $commonVersions);
}

function localeCounts($db, $filter)
{
    $counts = selectFromLog($db, "locale, COUNT(*)", $filter,
        "GROUP BY locale ORDER BY COUNT(*) DESC, locale")->fetchAll(PDO::FETCH_KEY_PAIR);

    return withoutRareEntries($counts);
}

function userStatistics($db, $allTime, $inRange)
{
    $firstUses = selectFromLog($db, "lower(email), min(time)", $allTime,
        "GROUP BY lower(email)")->fetchAll(PDO::FETCH_KEY_PAIR);

    // SQLite takes the plain columns from the row that has max(time)
    $users = selectFromLog($db,
        "lower(email) AS address, COUNT(*) AS uses, max(time) AS lastUse, ip, locale, version, os",
        $inRange, "GROUP BY lower(email) ORDER BY max(time) DESC")->fetchAll(PDO::FETCH_ASSOC);

    return array_map(function($user) use ($firstUses)
    {
        $secondsUsed = $user["lastUse"] - $firstUses[$user["address"]];
        $monthsUsed = $secondsUsed / daysInSeconds(31);

        $user["secondsUsed"] = $secondsUsed;
        $user["usesPerMonth"] = $monthsUsed > 1 ? round($user["uses"] / $monthsUsed, 2) : null;

        return $user;
    }, $users);
}

function productStatistics($db, $allTime, $inRange, $product, $verifiedEmails)
{
    $allTime = narrowFilter($allTime, "product = :product", array("product" => $product));
    $inRange = narrowFilter($inRange, "product = :product", array("product" => $product));

    $emails = selectFromLog($db, "lower(email)", $inRange,
        "ORDER BY time DESC")->fetchAll(PDO::FETCH_COLUMN);

    $verifiedUses = array_filter($emails, function($email) use ($verifiedEmails)
    {
        return isset($verifiedEmails[$email]);
    });

    return array(
        "count" => count($emails),
        // The keys of these two are in order of most recent use
        "emailCounts" => array_count_values($emails),
        "domainCounts" => array_count_values(array_map("domainOf", $verifiedUses)),
        "versions" => versionStatistics($db, $inRange),
        "localeCounts" => localeCounts($db, $inRange),
        "users" => userStatistics($db, $allTime, $inRange)
    );
}
?>
