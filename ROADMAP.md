# RunDef roadmap

This roadmap distinguishes work present in the repository from proposed directions. It is not a delivery schedule or a claim that future items are implemented.

## Current repository capabilities

The source tree currently includes:

- A PHP runtime and RunDef Studio backed by MySQL.
- JSON-based application definitions and validation/compilation services.
- Runtime engines for data, entity lifecycle, expressions, functions, rules, queries, events, and processes.
- Definition release snapshots, authorization, audit records, and execution traces.
- Integration and MCP services, including reviewed external tool bindings.
- A workflow for validating and submitting AI-assisted definition proposals for human review.

This list describes code present in the repository; deployment-specific verification and feature coverage can differ.

## Near-term engineering directions

- Improve the public documentation and installation experience.
- Keep application-specific behavior in application definitions where the runtime supports it.
- Expand automated tests and document the boundaries of each runtime capability.
- Improve MCP discovery, review, and operational documentation.
- Clarify versioning and compatibility expectations for definitions and capabilities.

## Research directions

- Formalize Definition-Driven Computing (DDC) and compare it with related executable-model and rule-based approaches.
- Evaluate definition-based inspection and change workflows against comparable development tasks using reproducible criteria.
- Study compatibility, impact analysis, traceability, and governed evolution of definitions.
- Investigate decision and optimization capabilities without treating research hypotheses as product guarantees.
- Explore an interoperable specification and conformance tests after the model and contracts are sufficiently stable.

No claims are made here about reduced development cost, improved performance, token savings, scientific originality, or universal application expressiveness. Those questions require evidence and, where appropriate, independent review.
