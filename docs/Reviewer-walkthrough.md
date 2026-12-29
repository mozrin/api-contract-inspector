# Reviewer walkthrough

## 0–15 seconds: understand the contract change

Open [baseline.json](../engine/tests/fixtures/baseline.json) and [candidate.json](../engine/tests/fixtures/candidate.json). Both have an open request object for `POST /orders`. The candidate adds a property named `priority` with type integer. Because the original open object allowed any value at that key, its optional status does not protect a client sending a string.

## 15–35 seconds: reproduce the comparison

From the repository root, use the supported PHP 8.5 patch runtime and Composer 2, or the isolated Docker setup in the [Quickstart](Quickstart.md).

```sh
composer install -d engine
php engine/bin/inspect engine/tests/fixtures/baseline.json engine/tests/fixtures/candidate.json
```

The command intentionally exits 1. The report identifies `POST /orders`, the `request.property-narrowed` finding, the baseline and candidate JSON Pointers, and the example request containing a string priority. The result is not evidence that all additive changes break clients.

## 35–55 seconds: run the generated test against both fixtures

```sh
composer demo -d engine
```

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

The [demonstration](../engine/tests/demo.php) generates the same PHP client test from the comparison finding and runs it against two [schema-backed loopback fixtures](../engine/tests/fixtures/server.php). The client exits 0 against the baseline and 1 against the candidate. The overall demo exits 0 only if both observed outcomes and the exact validation error match. No real order is created.

## 55–72 seconds: verify the compatibility gate

The corrected annotation-only rule is covered by [PR #10](https://github.com/mozrin/api-contract-inspector/pull/10). Reproduce the annotation-only comparison without modifying either bundled fixture:

```sh
annotation=$(mktemp)
trap 'rm -f "$annotation"' EXIT
php -r '
$contract = json_decode(file_get_contents($argv[1]));
$schema = $contract->paths->{"/orders"}->post->requestBody->content->{"application/json"}->schema;
$schema->properties->priority = (object) ["description" => "Optional priority"];
file_put_contents($argv[2], json_encode($contract));
' engine/tests/fixtures/candidate.json "$annotation"
php engine/bin/inspect engine/tests/fixtures/baseline.json "$annotation"
```

Expect a compatible verdict, an empty findings list, and exit 0. The regression matrix also includes identical contracts, typed narrowing, unsupported versions and invalid input.

```sh
composer test -d engine
```

For a local CI-style gate, after installing the engine, pass the released document first and proposed document second:

```sh
php engine/bin/inspect released.yaml proposed.yaml > report.json
```

The command's exit status is the gate. Exit 0 means compatible under the supported rules, 1 means a proven break, 2 means inconclusive, and 3 means invalid input or execution failure. Retain the report in a permission-restricted artifact store; do not conceal nonzero exits or expose contract contents. Use the [comparison rules](Comparison-rules.md) and [How to](How-to.md) before integrating.

## Next milestone: prove the gate on a real API

The example above verifies synthetic local fixtures; it is not evidence of adoption by a deployed API. The next pilot should use an authorized actual API contract's released and proposed revisions, pinned by commit/tag, run in that API's existing local or separately approved CI environment. Record:

- the exact revisions, engine version and supported schema-dialect coverage;
- a compatible change plus an intentionally breaking negative control;
- report JSON, exit status, and the expected blocking/pass behavior;
- artifact access and any unsupported findings; no credentials or production requests.

Only claim real API CI adoption after that evidence exists. No GitHub Actions workflow is required for this local demonstration.

[Back to project README](../README.md) · [Quickstart wiki](https://github.com/mozrin/api-contract-inspector/wiki/Quickstart)

by-dolly
