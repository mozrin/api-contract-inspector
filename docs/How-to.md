# How to use API Contract Inspector

## Compare your contracts in CI

Install the standalone package with `composer install -d engine --no-dev`. Pass the released document first and the proposed document second. Both may be JSON or YAML.

```sh
php engine/bin/inspect released.yaml proposed.json > report.json
```

Keep the report as a CI artifact. A nonzero exit is intentional when a break is proven, the comparison is inconclusive, or input is invalid. See [exit codes](Comparison-rules.md#exit-codes). Invalid input produces a diagnostic on stderr. The JSON report can contain contract details, so restrict artifact access.

## Read a finding

Start with the operation and impact. Follow each JSON Pointer in its own input document. For the sample, the baseline points to `additionalProperties` and the candidate points to `properties/priority`. In a pointer, `~1` represents a slash and `~0` a tilde. An absent side uses a null pointer.

The original contract allowed a string at priority. The new contract applies an integer constraint even though the field is optional. A request without priority still passes. To preserve existing clients, accept the old string values or coordinate a migration before tightening the contract.

## Use the workspace

Open the application through your configured development route. The included Compose setup is for isolated verification. It does not publish a host port or provision a tunnel.

1. Paste or upload the baseline and candidate. Use **Load example** to compare the bundled contracts immediately.
2. Select **Compare contracts**. Correct any source errors in place and retry.
3. Read the verdict and counts. Filter by endpoint and classification. The JSON download includes the full report, even when a filter hides findings.
4. Expand **View runnable test** on the sample finding. Download the PHP test or inspect the source. Other findings may have no generated test.
5. Use the language menu for English, Thai, or Arabic. The theme control changes contrast. The workspace holds drafts in the current page and keeps them when switching language.

## Run the downloaded test

Use a disposable environment where creating an order is safe. The test sends a real POST and expects HTTP 201. Supply a base URL without a trailing operation path.

```sh
php verify-priority.php https://test.example
```

Exit 0 means the server returned 201. Exit 1 means the status differed. Exit 3 indicates a usage or transport failure. Inspect the returned response before attributing a failure to a contract change. The local demonstration additionally checks the specific validation error.

## Troubleshooting

- For missing frontend assets, rebuild with `docker compose --profile verification build`.
- For an expired form token, copy your drafts before reloading. The server uses Laravel session and request-forgery protection.
- For an external reference, bundle the relevant schema in the same document and reference it with an internal JSON Pointer.
- For unsupported constructs, inspect the indicated pointer manually. An inconclusive verdict means the engine could not establish compatibility.

by-dolly
