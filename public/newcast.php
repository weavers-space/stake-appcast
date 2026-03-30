<?php
header('X-Robots-Tag: noindex');

require_once __DIR__ . "/../config.php";

try {
	// Validate bearer token — must match the passphrase from stake.yml
	$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
	if (!preg_match('/^Bearer\s+(.+)$/i', $auth, $matches) || $matches[1] !== SECRET_KEY) {
		throw new Exception("Unauthorized");
	}

	if ($_SERVER['REQUEST_METHOD'] !== 'POST' || count($_POST) === 0) throw new Exception("Invalid Request");
	if (empty($_POST["xml"]) || empty($_POST["min_api"]) || empty($_POST["basename"]) || empty($_POST["bundle_id"]) || empty($_POST["secret"])) {
		throw new Exception("Invalid Request Parameters");
	}

	$xml       = $_POST["xml"];
	$minAPI    = intval($_POST["min_api"]);
	$basename  = $_POST["basename"];
	$bundleID  = $_POST["bundle_id"];
	$secret    = $_POST["secret"];
	$maxAPI    = 15;

	for ($api = $minAPI; $api <= $maxAPI; $api++) {
		$dir = BASE_DIR . "/xml/Stacks/API{$api}/{$basename}-{$secret}";
		$xmlfile = "{$dir}/{$bundleID}.xml";
		mkdir($dir, 0777, true);
		file_put_contents($xmlfile, $xml);
	}

	echo "Success";

} catch (Exception $e) {
	$message = ($e->getMessage()) ?: "";
	header("HTTP/1.0 403 Forbidden - " . $message);
}
