# API Contract Inspector

![API Contract Inspector](assets/wordmark.png)

Compare two OpenAPI 3.1 contracts, identify affected clients, and reproduce a breaking request. The CLI and Laravel workspace use the same PHP engine.

## Watch the 72-second proof

![Reviewer walkthrough: schema comparison, affected request, and observed baseline and candidate HTTP results](assets/reviewer-walkthrough.gif)

[Read the walkthrough and reproduce the result](docs/Reviewer-walkthrough.md) · [Quickstart wiki](https://github.com/mozrin/api-contract-inspector/wiki/Quickstart) · [Annotation-only correction (PR #10)](https://github.com/mozrin/api-contract-inspector/pull/10)

A seemingly additive change is not always compatible: the baseline allows arbitrary properties; the candidate declares optional integer `priority`. An existing client sending `{"priority":"high"}` now receives a type error.

| Identical request | Baseline | Candidate |
| --- | --- | --- |
| `POST /orders` with string priority | 201, pass | 400, fail at `/priority` |

These are synthetic loopback HTTP fixtures. The generated test expects the baseline contract; the demo verifies that its failure is the intended type regression, not a connection failure. The [0.1.1 release](https://github.com/mozrin/api-contract-inspector/tree/0.1.1) also corrected the converse case: adding only a description to an undeclared property in an open object does not constrain accepted values.

## Start here

- [Quickstart](docs/Quickstart.md) runs the demonstration and browser checks from a clean checkout.
- [How to](docs/How-to.md) covers CI, the workspace, and running a downloaded test.
- [Comparison rules](docs/Comparison-rules.md) explains the supported subset, limits, and exit codes.
- [Architecture](docs/Architecture.md) and [Development decisions](docs/Development-decisions.md) explain the implementation.

The standalone package lives in [engine](engine/). The local CI gate is reproducible; a real API adoption pilot remains a separate milestone, not an existing deployment. Live capture, runtime authentication probes, and latency analysis are deferred to v2.

by-dolly
