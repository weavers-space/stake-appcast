<?php
/**
 * Every stack update coming from Stacks 3.5+ is signed and can be verified as coming from Stacks.
 * To verify an update, pass the info from two of the HTTP headers to the verify functions below.
 */
use Exception;

class YHStacksUpdate
{
    const STACKS_PUBLIC_KEY_URL = "https://yourhead.com/appcast/RW6/Stacks3/stack_public_key.pem";

    private string $stacksSignature = '';
    private ?object $stacksInfo = null;
    private string $stacksInfoJSON = '';

    private string $developerSignature = '';
    private ?object $developerInfo = null;
    private string $developerInfoJSON = '';

    public function __construct(
        private string $stacksPublicKeyFilename       = "stack_public_key.pem",
        private string $developerPrivateKeyFilename   = "developer_private_key.pem",
        private string $developerPrivateKeyPassphrase = ""
    ) {
        $headers = apache_request_headers();
        $headers = array_change_key_case($headers, CASE_LOWER);

        if ($headers) $this->setStacksInfo($headers);
        if ($this->stacksInfo) $this->setDeveloperInfo($this->stacksInfo);
    }

    /**
     * Verified data — verify the signatures and return the data only if valid.
     */
    public function stacksUpdateRequest(): object|false
    {
        if (!$this->verifyStacksUpdateRequest()) return false;
        return $this->stacksInfo;
    }

    public function developerUpdateInfo(): object|false
    {
        if (!$this->verifyDeveloperUpdateInfo()) return false;
        return $this->developerInfo;
    }

    /**
     * Verify signatures — compare the decrypted signature with the hashed data.
     */
    public function verifyStacksUpdateRequest(): bool
    {
        $hash = $this->publicDecrypt($this->stacksSignature, $this->stackPublicKey());
        $digest = $this->digest($this->stacksInfoJSON);
        if ($hash !== $digest) throw new Exception("Invalid Stacks signature");
        return true;
    }

    public function verifyDeveloperUpdateInfo(): bool
    {
        $hash = $this->privateDecrypt($this->developerSignature, $this->developerPrivateKey());
        $digest = $this->digest($this->developerInfoJSON);
        if ($hash !== $digest) throw new Exception("Invalid developer signature");
        return true;
    }

    /**
     * Extract HTTP header info — signed data is in the HTTP headers.
     */
    private function setStacksInfo(array $headers): void
    {
        if (array_key_exists('signature', $headers)) $this->stacksSignature = $headers['signature'];
        if (array_key_exists('stackupdateinfo', $headers)) $this->stacksInfoJSON = $headers['stackupdateinfo'];

        if ($this->stacksInfoJSON) {
            $this->stacksInfo = json_decode($this->stacksInfoJSON);
        }
    }

    private function setDeveloperInfo(object $stacksInfo): void
    {
        if (property_exists($stacksInfo, 'DeveloperSignature')) $this->developerSignature = $stacksInfo->DeveloperSignature;
        if (property_exists($stacksInfo, 'DeveloperInfo')) $this->developerInfoJSON = $stacksInfo->DeveloperInfo;

        if ($this->developerInfoJSON) {
            $this->developerInfo = json_decode($this->developerInfoJSON);
        }
    }

    /**
     * MD5 digest hash — used to verify signatures.
     */
    private function digest(string $data): string
    {
        $digest = openssl_digest($data, "md5", true);
        if (!$digest) throw new Exception("Could not create digest.");
        return $digest;
    }

    /**
     * RSA keys — the stack public key and the developer private key.
     */
    private function stackPublicOnlineKey(): string|false
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, self::STACKS_PUBLIC_KEY_URL);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HEADER, false);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        $results = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        return $httpCode !== 200 ? false : $results;
    }

    private function stackPublicKey(): string
    {
        $publicKey = false;
        if (!file_exists($this->stacksPublicKeyFilename)) {
			file_put_contents($this->stacksPublicKeyFilename, $this->stackPublicOnlineKey());
		}
		$publicKey = file_get_contents($this->stacksPublicKeyFilename);

        if (!$publicKey) throw new Exception("Stacks public key could not be read.");
        return $publicKey;
    }

    private function developerPrivateKey(): \OpenSSLAsymmetricKey
    {
        $privateKey = false;
        if (file_exists($this->developerPrivateKeyFilename)) {
            $privateKey = openssl_get_privatekey('file://' . $this->developerPrivateKeyFilename, $this->developerPrivateKeyPassphrase);
        }

        if (!$privateKey) throw new Exception("Developer private key could not be read.");
        return $privateKey;
    }

    /**
     * Decrypt signatures using RSA key pairs.
     */
    private function publicDecrypt(string $data64, string $key): string
    {
        $success = openssl_public_decrypt(base64_decode($data64), $decrypted, $key);
        if (!$success) throw new Exception("Public decrypt: Bad signature");
        return $decrypted;
    }

    private function privateDecrypt(string $data64, \OpenSSLAsymmetricKey $key): string
    {
        $success = openssl_private_decrypt(base64_decode($data64), $decrypted, $key);
        if (!$success) throw new Exception("Private decrypt: Bad signature");
        return $decrypted;
    }
}
