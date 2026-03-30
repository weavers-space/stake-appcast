# Stacks Appcast Server for stake

A secure update server for Stacks plugins. Works with the stake cli tool to handle the full release lifecycle — stake publishes updates, this server delivers them to users via Sparkle.

## How It Works

1. **You release a stack** with `stake release` — stake compiles the stack, uploads the encrypted zip to S3, and POSTs the Sparkle XML feed to `newcast.php`
2. **A user opens Stacks** — the app checks for updates by hitting `stackcast.php`
3. **stackcast.php** verifies the request is from Stacks (via Sparkle signature verification), looks up the correct appcast XML, and serves it back

## Files

| File | Purpose |
|---|---|
| `config.php` | Shared configuration — keys, passphrase |
| `public/stackcast.php` | Serves update feeds to Stacks/Sparkle clients |
| `public/newcast.php` | Receives new appcast XML from `stake release` |
| `YHStacksUpdate.php` | Verifies signed Sparkle update requests |
| `AppcastLogger.php` | Simple file-based logger with monthly rotation |
| `stack_public_key.pem` | Stacks public key for signature verification |
| `sample-appcast.xml` | Example Sparkle feed XML for reference |

## Setup

### 1. Generate your keys

You need an RSA key pair for signing updates. Stake's `genkey` tool can generate these, or use openssl:

```bash
openssl genrsa -aes256 -out dev_private.pem 2048
openssl rsa -in dev_private.pem -pubout -out dev_public.pem
```

### 2. Configure `config.php`

Update the values in `config.php`:

```php
<?php
const PUBLIC_KEY  = "stack_public_key.pem";  // Stacks public key (included in repo)
const PRIVATE_KEY = "dev_private.pem";       // Your private key filename
const SECRET_KEY  = "your-passphrase-here";  // Must match passphrase in stake.yml
```

`SECRET_KEY` serves double duty:
- Used to generate the MD5 secret in appcast URLs (prevents URL guessing)
- Used to authenticate `newcast.php` requests (bearer token)

### 3. Configure `stake.yml`

In your stacks repository's `stake.yml`, point to your server:

```yaml
passphrase  : "your-passphrase-here"
public_key  : dev_public.pem
private_key : dev_private.pem
appcast_url : "https://your-server.com/stackcast.php?stack={basename}"
newcast_url : https://your-server.com/newcast.php
```

The `passphrase` must match `SECRET_KEY` in `config.php`.

### 4. Deploy to your server

Upload to your web server and set `public/` as the document root. Only the `public/` directory is web-accessible — config, keys, logs, and XML data are stored outside the docroot for security.

```
your-server/
  config.php               # Outside docroot (not web-accessible)
  YHStacksUpdate.php
  AppcastLogger.php
  stack_public_key.pem
  dev_private.pem          # Your private key (keep secure!)
  xml/                     # Created automatically by newcast.php
  logs/                    # Created automatically by AppcastLogger
  public/                  # Set this as your document root
    .htaccess
    stackcast.php
    newcast.php
    index.html
```

Make sure `xml/` and `logs/` are writable by the web server.

### 6. S3 Storage

Appcast zips (the encrypted stack downloads) are stored on S3. Configure your S3 buckets in `stake.yml`:

```yaml
s3_downloads_bucket : your-downloads-bucket
s3_appcast_bucket   : your-appcast-bucket
s3_archive_bucket   : your-archive-bucket
s3_region           : us-east-1
s3_profile          : default
```

Stake uploads the encrypted zip to the appcast bucket. The XML feed (served by this script) points to that S3 URL.

## How Updates Are Secured

### Publishing (newcast.php)

When `stake release` publishes an update, it sends the appcast XML to `newcast.php` with an `Authorization: Bearer <passphrase>` header. The script validates the token against `SECRET_KEY` before writing the XML file. Unauthorized requests get a 403.

### Serving (stackcast.php)

When Stacks checks for updates, `stackcast.php` verifies the request through multiple layers:

1. **User agent check** — must contain "Sparkle"
2. **Stacks version check** — must be a secure version (build >= 3942)
3. **Signature verification** — the update request is signed by Stacks using its private key; we verify with the Stacks public key
4. **Developer info verification** — developer update info embedded in the stack is signed with your public key; we verify with your private key
5. **URL obfuscation** — appcast paths include an MD5 hash of the stack name + passphrase, making URLs unguessable

### URL Structure

Appcast XML files are stored at:

```
xml/Stacks/API{version}/{stackName}-{md5secret}/{bundleID}.xml
```

The script automatically falls back to lower API versions if the requested version doesn't have a specific feed.

## Logging

Logs are written to `logs/` (outside the docroot) with monthly rotation. Configure the log level in the `AppcastLogger` constructor:

| Level | Constant | Description |
|---|---|---|
| 0 | DISABLE | No logging |
| 1 | ERROR | Errors only (denied requests, missing updates) |
| 2 | WARN | Warnings |
| 3 | INFO | Successful updates + above |
| 4 | DEBUG | Everything including request details |

## Maintenance Mode

Create a file named `pause` in the project root (not `public/`) to block all update requests except from whitelisted IPs. Edit the `$accepted` array in `stackcast.php` to set your IP. Remove the `pause` file to resume normal operation.

## Requirements

- PHP 8.2+
- OpenSSL PHP extension
- cURL PHP extension (for fetching Stacks public key on first run)
- Apache with `mod_rewrite` (for `.htaccess` rules)
