# Design and development decisions

## Why the example uses an optional field

The release demonstrates a case that a required-field checklist misses. An existing client sends a string under an undeclared key. Adding a typed optional property changes the accepted value set. The closed-object control establishes that the same change can also be compatible under a different baseline.

## Why there are two tests

The generated client asserts what the baseline promises. It should fail against the candidate. The [demonstration](../engine/tests/demo.php) verifies that this failure is the intended one. It checks the HTTP status and validation details, so a transport error cannot substitute for evidence.

The [fixture server](../engine/tests/fixtures/server.php) validates each request using the selected document. There is no special case for priority. The [positive controls](../engine/tests/ProofTest.php) check omission, an integer and a different key.

## Why the CLI and UI share a package

CI needs a reproducible result without a browser or Laravel installation. The framework-independent report lets the workspace show the same evidence without maintaining a second rule set. JSON Pointers survive mapping reordering. Source line numbers, clock time and filesystem paths would make the output depend on formatting or execution context.

## Why uncertain comparisons remain visible

Version 0.1.0 limits its claims to documented rules. A composition keyword, dialect mismatch or recursive reference can change the meaning of a schema. An inconclusive result keeps the reviewer informed. A separate proven break still blocks the release.

## Why the application is isolated

Submitted contracts may contain private examples. The workspace avoids durable document storage, uses escaped Blade output and sends no external requests for references. The browser keeps the draft in memory. The Compose setup exercises the application without publishing a port. Routing and deployment are separate decisions.

## Development workflow

Use the [quickstart](Quickstart.md) to build and check both dependency trees. The engine uses PHP 8.5, Symfony YAML, Opis JSON Schema and Pest. The application uses Laravel 13, Blade, TypeScript and build-only Vite. Chromium runs the browser workflow through Playwright.

For a new comparison rule, add a positive case, an opposite-direction case and an inconclusive case where the evidence is insufficient. Check the source pointers and stable report output. Run both Pest suites and the browser test before changing the documented support matrix.

Live capture, runtime authentication probes and latency analysis belong to v2. The current tests exercise only synthetic local endpoints.

by-dolly
