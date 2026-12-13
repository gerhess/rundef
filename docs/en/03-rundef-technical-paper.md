# RunDef

## A declarative platform for executable business applications

### Abstract

RunDef designs, configures, and runs business applications from declarative definitions. Instead of implementing every screen, entity, rule, process, and integration as isolated code, an application is described by a shared metamodel and executed by universal engines.

This lets one platform model different scenarios—sales, logistics, reception, inventory, online commerce, or administrative tools—without binding its core to one domain. Code provides general capabilities; configuration expresses the behavior of each solution.

## The problem

Business applications often grow as separate modules, each with its own forms, states, validations, events, APIs, and security rules. Over time this creates duplication, hidden dependencies, difficult audits, and changes that touch many layers.

RunDef separates two responsibilities: the platform implements engines and technical contracts, while each application declares its entities, attributes, rules, processes, screens, and integrations as versioned metadata.

## Design principles

### Declarative and executable

Definitions are active runtime inputs. RunDef validates, compiles, and executes them. A process can evaluate a rule, an entity change can trigger an event, and an external endpoint can invoke a process through configured contracts and security.

### Universal capabilities

The core provides reusable persistence, expressions, rules, queries, processes, events, visual components, authentication, and integration. It does not contain the specific business logic of an ERP, an online store, or a logistics application.

### Composition and traceability

Applications compose existing definitions. Views can include reusable components; processes can reuse rules, functions, queries, and connectors. Execution context, correlation, dependencies, history, and audit traces make it possible to identify the definitions behind a result.

## Functional model

Knowledge is organized as versioned definitions under a namespace:

- **Entities and attributes** describe data, relationships, collections, and validation.
- **Functions and expressions** compute values through safe operation trees.
- **Rules** evaluate conditions and return decisions.
- **Processes** coordinate steps, variables, queries, data changes, conditions, events, and connectors.
- **Events and lifecycle behaviors** react to configured operations such as `BEFORE_CREATE` and `AFTER_UPDATE`.
- **Queries, metrics, and dashboards** retrieve and present data.
- **Views, components, and actions** describe screens, forms, grids, dialogs, reusable fragments, and frontend events.
- **Endpoints, connectors, contracts, and transformations** describe communication with external systems.

Definitions reference one another by `namespace.code`. The compiler resolves references, records the dependency graph, and prevents invalid or unpublished definitions from executing.

## Building applications

RunDef Studio provides a visual workspace to explore knowledge, create definitions, and edit their properties. The interface designer configures components, bindings, and events such as change, focus, click, submit, and backend response. Actions can update variables, navigate, open dialogs, run processes, evaluate rules, or mount components.

Dialogs can represent processes, confirmations, data selection, or domain-specific workflows. Dynamic regions can depend on variables, rules, permissions, or process results. Screens and components share an explicit execution context for variables, inputs, outputs, and events.

## Processes, states, and rules

RunDef does not assume every entity has a state. An application declares a state attribute when needed and defines the rules and processes that use it. A sales order might move from `PENDING` to `CREDIT_DELAYED` and then `APPROVED`; another entity can use a different lifecycle or none at all.

Changes can run validations before saving, trigger later processes, publish integration events, or update other entities. Outcomes can include decisions, explanations, data mutations, or asynchronous work.

## Enterprise integration

Integration is part of the same declarative model.

### Inbound

Published `API_ENDPOINT` definitions receive external calls under `/api/external/...`. An endpoint can define method, route, formats, authentication, contracts, transformations, idempotency, rate limits, and dispatch to a process or event. JSON, XML, and SOAP are supported. Asynchronous requests are queued and return a message identifier.

### Outbound

`CONNECTOR` definitions describe operations against external services. The runtime supports REST/HTTP, JSON, XML, SOAP, forms, FTP/FTPS, and SFTP/SCP. A process can call an operation synchronously or enqueue it for later execution.

### Security and contracts

Authentication profiles support API Key, Bearer, Basic, Digest, OAuth2 Client Credentials, JWT HS256/RS256, HMAC, mTLS, WS-Security, credentials over TLS, and SSH keys. Secrets, certificates, private keys, and OAuth tokens are encrypted in an environment-specific vault.

Contracts validate JSON Schema or XSD before and after operations. Identity, mapping, templates, and XSLT transformations adapt external formats to the internal model.

### Operations

The platform records correlation, idempotency, attempts, backoff retries, dead-letter messages, and execution traces. Operators can inspect and reprocess messages. OpenAPI and WSDL specifications are generated from configured endpoints.

## Technical architecture

The frontend runtime renders metadata-driven components and sends JSON requests through the HTTP kernel. The API routes requests to application-scoped repositories and engines. MySQL stores definitions, versions, dependencies, business objects, typed values, relations, process instances, users, and traces.

The compiler validates definitions and produces runtime representations. The data engine handles typed persistence; expression, function, and rule engines evaluate logic; the query engine reads and aggregates data; process and event engines coordinate operations; the integration gateway and worker manage external messages.

## Execution lifecycle

1. Resolve the active application and execution context.
2. Load the published definition and its dependencies.
3. Validate inputs and enforce runtime limits.
4. Execute the requested operation through its engine.
5. Persist changes in transactions and dispatch configured lifecycle behavior.
6. Record outcomes, errors, timing, and correlation in execution traces.
7. Return a structured response and UI effects.

## Security and governance

The runtime uses prepared statements, CSRF protection for authenticated mutations, password hashing, environment-scoped encrypted secrets, rate limiting, replay protection, idempotency, and execution limits. Definitions are validated before publication and retain version history and dependency information.

Production deployments must set a dedicated stable `RUNDEF_MASTER_KEY`, disable debug output, use HTTPS, protect local configuration, and run workers under a process supervisor.

## Quality and evolution

The architecture aims to make behavior inspectable and changes traceable. Declarative tests and simulations can validate definitions before publication. New capabilities should enter through reusable registries and engine contracts rather than application-specific branches.

The planned evolution includes stronger authorization administration, expanded visual designers, richer simulation, additional persistence adapters, and developer tooling while preserving the universal runtime boundary.

## Conclusion

RunDef treats an application as executable, versioned knowledge. A shared metamodel, universal engines, reusable interface components, and explicit integration contracts let teams model business solutions without duplicating their behavior across custom code paths.
