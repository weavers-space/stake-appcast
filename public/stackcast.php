<?php

ob_start();

header('X-Robots-Tag: noindex');

// CloudFlare remote ip address fix
if (isset($_SERVER['HTTP_CF_CONNECTING_IP'])) {
	$_SERVER['REMOTE_ADDR'] = $_SERVER['HTTP_CF_CONNECTING_IP'];
}

// The minimum secure version of Stacks. This should be updated when a new secure version is released.
const SECURE_STACKS_VERSION = 3942;

require_once __DIR__ . "/../config.php";
require_once __DIR__ . "/../YHStacksUpdate.php";
require_once __DIR__ . "/../AppcastLogger.php";

$log = new AppcastLogger([
    "prefix" => "stackcast",
    "level"  => 3,
    "path"   => BASE_DIR . "/logs"
]);

// Only allow IP addresses for testing. The file 'pause' must be created to enable this.
$accepted = ['0.0.0.0']; // Replace with your IP address
if (file_exists(BASE_DIR . '/pause') && !in_array($_SERVER['REMOTE_ADDR'], $accepted)) {
    exit();
}

$log->debug($_GET, 'GET');

try {
    if (!array_key_exists('HTTP_USER_AGENT', $_SERVER)) {
        throw new Exception("Bad User Agent");
    }
    $userAgent = $_SERVER['HTTP_USER_AGENT'];

    if (empty($userAgent)) {
        throw new Exception("Empty User Agent");
    }
    if (!strpos($userAgent, 'Sparkle')) {
        throw new Exception("Not a Sparkle update");
    }

    $exploded = explode("/", $userAgent);
    $stacksBuildString = end($exploded);
    $stacksBuild = intval($stacksBuildString);

    // Ensure Stacks secure version
    if ($stacksBuild < SECURE_STACKS_VERSION) {
        throw new Exception("No updates allowed for non-secure Stacks.");
    }

    $update = new YHStacksUpdate(BASE_DIR . '/' . PUBLIC_KEY, BASE_DIR . '/' . PRIVATE_KEY, SECRET_KEY);

    $stacksUpdateRequest = $update->stacksUpdateRequest();
    if (!$stacksUpdateRequest) {
        throw new Exception("Bad Request");
    }

    $log->debug($stacksUpdateRequest, 'STACKSINFO');

    $developerUpdateInfo = $update->developerUpdateInfo();
    if (!$developerUpdateInfo) {
        throw new Exception("Bad Update Info");
    }

    $log->debug($developerUpdateInfo, 'DEVINFO');

    $apiVersion = $stacksUpdateRequest->StackAPIVersion;
    $stackID = $developerUpdateInfo->id;
    $stackName = empty($_GET["stack"]) ? $developerUpdateInfo->filename : $_GET["stack"];

    // We could place more checks here for other info that we place
    // into the developer info JSON.

    // This is a section that adds the appearance of a random string to the url.
    // By using this clever users that figure out your URL scheme wont be able to get all your stacks for free.
    $secret = md5($stackName . SECRET_KEY);

    // The minimum API this script will serve updates for.
    $minAPIVersion = 11;

    // Dynamic Appcast URL
    $xmlfile = BASE_DIR . "/xml/Stacks/API$apiVersion/$stackName-$secret/$stackID.xml";
    $log->debug($xmlfile, 'APPCAST');

    while (!file_exists($xmlfile) && $apiVersion > $minAPIVersion) {
        // If the file does not exist, try the previous API version.
        $apiVersion--;
        $xmlfile = BASE_DIR . "/xml/Stacks/API$apiVersion/$stackName-$secret/$stackID.xml";
        $log->debug("Trying API$apiVersion: $xmlfile", 'APPCAST');
    }

    if (!file_exists($xmlfile)) {
        throw new Exception("Update not found.");
    }

    $log->info("$_SERVER[REMOTE_ADDR]: $_SERVER[HTTP_USER_AGENT]: API $apiVersion", 'UPDATE');

    // Set the content type to xml
    header("Content-Type: text/xml");
    header("Content-Disposition: attachment; filename=" . basename($xmlfile));
    header("Content-Length: " . filesize($xmlfile));

    // Tell the user-agent (Stacks) not to cache the file.
    header('Expires: 0');
    header('Cache-Control: must-revalidate');
    header('Pragma: public');

    // flush the output buffer
    ob_clean();
    flush();

    // read the data and send the file
    readfile($xmlfile);
} catch (Exception $e) {
    ob_clean();
    $message = ($e->getMessage()) ?: "";
    if (strpos($message, "not found") !== false) {
        header("HTTP/1.0 404 $message");
        $log->error("NOT FOUND: API$apiVersion/$stackName/$stackID");
    } else {
        header("HTTP/1.0 403 Forbidden - $message");
        $log->error("DENIED: $_SERVER[REMOTE_ADDR]: $_SERVER[HTTP_USER_AGENT]: $message");
    }
    ob_end_flush();
}
