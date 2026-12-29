# API Contract Inspector

![API Contract Inspector](assets/wordmark.png)

Compare two OpenAPI 3.1 contracts, identify affected clients, and reproduce a breaking request. The CLI and Laravel workspace use the same PHP engine.

**0.1.0** includes a runnable example where an optional integer field breaks an existing client. The same `POST /orders` request returns 201 against the baseline and 400 against the candidate.

## Start here

[Browse the project wiki](https://github.com/mozrin/api-contract-inspector/wiki) for the complete guide and the verified `priority` example.

- [Quickstart](docs/Quickstart.md) runs the demonstration and browser checks from a clean checkout.
- [How to](docs/How-to.md) covers CI, the workspace, and running a downloaded test.
- [Comparison rules](docs/Comparison-rules.md) explains the supported subset, limits, and exit codes.
- [Architecture](docs/Architecture.md) and [Development decisions](docs/Development-decisions.md) explain the implementation.

The standalone package lives in [engine](engine/). Live capture, runtime authentication probes, and latency analysis are deferred to v2.

by-dolly
