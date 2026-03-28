<?php
header('X-Robots-Tag: noindex');

require_once __DIR__ . "/config.php";

try {
	// Validate bearer token — must match the passphrase from stake.yml
	$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
	if (!preg_match('/^Bearer\s+(.+)$/i', $auth, $matches) || $matches[1] !== SECRET_KEY) {
		throw new Exception("Unauthorized");
	}

	if ($_SERVER['REQUEST_METHOD'] !== 'POST' || count($_POST) === 0) throw new Exception("Invalid Request");
	if (empty($_POST["xml"])||empty($_POST["name"])) throw new Exception("Invalid Request Parameters");

	$xml  = $_POST["xml"];
	$name = $_POST["name"];

	$xmlfile = "xml/$name";
	$dir = dirname($xmlfile);

	mkdir($dir, 0777, true);
	file_put_contents($xmlfile, $xml);

	echo "Success";

} catch (Exception $e) {
	$message = ($e->getMessage()) ?: "";
	header("HTTP/1.0 403 Forbidden - " . $message);
}
