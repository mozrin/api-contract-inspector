# Changelog

## 0.1.2

- Added a reviewer-facing proof walkthrough of the existing optional-priority regression, including the comparison, identical HTTP request and verified outcomes.
- Documented how to reproduce the local CI gate and what remains before claiming real API adoption. No comparison or runtime behavior changed.

## 0.1.1

- Fixed a false breaking verdict when an open object gains a property with only annotations. Empty schemas and annotation-only schemas now accept the same values as an unrestricted property.
- Added CLI and engine regression tests for request and response direction, closed objects, required fields and unsupported constraints.

## 0.1.0

First feature release for the standalone package, CLI and Laravel workspace. The repository and package share this version.

- Compare the supported OpenAPI 3.1 subset and export deterministic JSON findings with source pointers.
- Generate and run the optional-priority client test against schema-backed fixtures.
- Inspect changes in English, Thai or Arabic, filter findings, and download reports and the sample test.
- Run the locked Docker build and isolated verification suite using the [quickstart](docs/Quickstart.md).

by-dolly
