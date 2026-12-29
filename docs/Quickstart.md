# Quickstart

Use Docker with Compose v2, Git, and a POSIX shell. The build downloads locked dependencies. The comparison, demonstration, and browser checks then run in isolated containers. No database, public hostname, or host port is required.

## Run the demonstration

From the repository root, create a local key once. Skip this step if you already have a working `.env`. Keep the key private.

```sh
umask 077
cp .env.example .env
docker run --rm -v "$PWD:/app" -w /app composer:2.11.3 php -r 'file_put_contents(".env", str_replace("APP_KEY=\n", "APP_KEY=base64:".base64_encode(random_bytes(32))."\n", file_get_contents(".env")));'
docker compose --profile verification build
docker compose run --rm server composer demo -d engine
```

The demonstration generates a PHP client test, starts two loopback HTTP fixtures, and runs the same test twice. Expect this output.

```text
BASELINE
POST /orders {"priority":"high"}
Expected 201, received 201
PASS
CANDIDATE
POST /orders {"priority":"high"}
Expected 201, received 400
FAIL: {"pointer":"/priority","keyword":"type","expected":"integer"}
Verified: the identical request passes the baseline and fails the candidate at /priority.
```

The demonstration exits 0 only when it sees both expected outcomes. The client test itself exits 1 against the candidate.

## Inspect the report

```sh
docker compose run --rm server php engine/bin/inspect engine/tests/fixtures/baseline.json engine/tests/fixtures/candidate.json
```

This command deliberately exits 1. Look for `request.property-narrowed`, the example payload, and both source pointers. Compare the baseline with itself for a zero exit code.

## Verify the application

```sh
docker compose run --rm server composer test -d engine
docker compose run --rm server composer test
docker compose run --rm browser
docker compose down
```

The browser command starts Laravel and runs Chromium in its network namespace. It checks the sample, downloads, keyboard controls, filters, Arabic layout, upload, and validation at desktop and mobile widths. The site has no host-facing URL. For an interactive workspace, use an approved project ingress. See [How to](How-to.md).

## Run the engine alone

From the root, with PHP 8.5.12 or a later 8.5 patch and Composer 2 installed, run the following commands. The engine requires no Laravel setup.

```sh
composer install -d engine
php engine/bin/inspect engine/tests/fixtures/baseline.json engine/tests/fixtures/candidate.json
composer demo -d engine
```

by-dolly
