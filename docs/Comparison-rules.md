# Comparison rules

## Supported subset

Version 0.1.1 compares documents within OpenAPI 3.1. It accepts JSON and YAML, validates the document envelope and supported operation and schema shapes, and resolves internal JSON Pointers. It is a compatibility checker with partial structural validation. Use a full OpenAPI validator for specification conformance.

OpenAPI 3.0, cross-version comparisons and unfamiliar document dialects return inconclusive. The supported schema dialects are the OpenAPI 3.1 base dialect and JSON Schema 2020-12, within the subset below.

| Surface | What the engine checks |
| --- | --- |
| Operations | Exact HTTP method and path. Removal breaks existing callers. |
| Requests | Parameter identity and requiredness, body requiredness, media types, scalar type and enum changes, object properties, required fields, boolean additionalProperties and array items. |
| Responses | Documented status codes, media types, scalar values, object fields and guarantees. The direction reverses because clients consume responses. |
| Authentication | Inherited and operation-level security requirements. Alternatives use OR, schemes within one requirement use AND. Added schemes or scopes may exclude an existing credential. |
| Metadata | Operation summary, description, identifier and deprecation changes are informational. |

Properties have an effective schema even when absent from the properties map. An open object accepts arbitrary values by default. A closed object prohibits undeclared keys. Adding optional integer priority narrows the open baseline and widens the closed one.

An empty property schema or one containing only annotations such as a description accepts every value. On an open object, adding it changes neither the accepted requests nor the possible responses. On a closed object, adding the same property expands the allowed set. Existing requests remain valid, but clients may receive a new response field. Requiredness is checked separately.

## Limits and unsupported cases

- Each document is limited to 512 KiB of UTF-8 input, 48 levels of nesting and 40,000 expanded nodes.
- YAML aliases are disabled. Reference expansion is limited to 256 traversals and 16 chained references. External references and unresolved internal references are input errors. The engine never fetches reference targets from the filesystem or network.
- Recursive references and reference siblings require review. Unsupported schema keywords such as composition, formats and numeric bounds yield inconclusive findings when encountered in compared schemas. Schema-valued additional properties, type unions and complex enums are outside the supported subset.
- The engine compares declared contracts. It does not infer runtime behavior, discover renamed paths, or prove arbitrary schema inclusion. Inspect changed serialization, security definitions and default response coverage manually.
- Generated tests cover the demonstrated priority regression. A verified example may be available even when a test is unavailable.

## Exit codes

| Code | Result |
| --- | --- |
| 0 | Compatible under the supported rules, including informational changes. |
| 1 | Breaking. A proven break takes precedence over inconclusive findings. |
| 2 | Inconclusive. Review the unsupported construct or version. |
| 3 | Invalid input, invocation or execution failure. |

The report preserves all findings. Mapping keys are sorted before comparison. Locations use JSON Pointers, with no timestamps, filesystem names or line and column numbers. Arrays retain their document order.

by-dolly
