# Architecture

The package under [engine](../engine/) owns the comparison contract. Laravel consumes it through a Composer path dependency. The standalone installation has its own lockfile and requires neither Laravel nor an application key.

```text
CLI arguments                  Laravel form
     |                              |
     +--------- Inspector ----------+
                   |
           Document + Pointer
                   |
       OperationComparison + Schema
                   |
                 Report
                /      \
     JSON and exit code  ClientTest
                             |
                       PHP test source
```

## Inputs and trust boundaries

[Document](../engine/src/Document.php) parses UTF-8 JSON or YAML, sorts object keys, expands internal references and tracks source pointers. Maps and lists remain distinct. A traversal budget covers expansion as well as the original document. A reference cycle produces an inconclusive finding so unrelated operations can still be checked.

[Inspector](../engine/src/Inspector.php) selects the supported dialect and indexes operations. [Operation](../engine/src/Operation.php) validates the supported shapes and applies parameter and security inheritance. [OperationComparison](../engine/src/OperationComparison.php) handles endpoint-level changes. [Schema](../engine/src/Schema.php) compares the effective schemas of properties, including the fallback for undeclared keys.

The engine can produce a synthetic example for a top-level JSON request property. Opis validates the example against both request schemas before the report includes it. Only an example accepted by the baseline and rejected by the candidate qualifies.

## Outputs

[Report](../engine/src/Report.php) owns the verdict, counts, findings and JSON serialization. [The CLI](../engine/bin/inspect) writes that JSON and returns the matching exit code. [The Laravel controller](../app/Http/Controllers/InspectorController.php) supplies the same report to Blade. TypeScript handles local file selection, filtering and downloads. The exported JSON ignores the current filters.

[ClientTest](../engine/src/ClientTest.php) inserts the verified example into a fixed PHP template. The workspace displays and downloads source. It never executes the test or connects to a target API. The development demonstration runs the generated script against local fixtures.

## Runtime

Docker builds the assets once through Vite. Laravel serves those files and the workspace. The isolated verification server has no external network. A Chromium container shares its network namespace. Laravel sessions hold request-forgery state. The application has no account system, database, capture history or background worker.

by-dolly
