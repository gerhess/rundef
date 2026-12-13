# RunDef — MVP review and architecture

## 1. Executive summary

RunDef is an independent application runtime. A business application is described as metadata and executed through generic controllers, engines, and components. The runtime is not tied to a particular business domain.

The MVP demonstrates entities, attributes, rules, functions, queries, processes, events, views, integrations, and sample data stored as declarative definitions. Application-specific behavior belongs in those definitions.

> Code extends universal capabilities; configuration describes solutions.

## 2. Architectural principles

- Keep HTTP routing, authentication, authorization, persistence, and runtime execution behind explicit services.
- Use prepared statements, transactions, structured errors, and a small dependency container.
- Drive forms, grids, views, and actions from metadata.
- Keep application-specific business behavior out of the universal runtime.
- Version definitions, track their dependencies, and retain execution traces.

## 3. Component classification

### Reusable core capabilities

- HTTP front controller, router, request and response objects.
- Database access, sessions, authentication, authorization, logging, and exception handling.
- API, modal, loading, and notification services.
- Metadata-driven forms, grids, views, and dashboards.
- Definition repositories, compiler, runtime engines, and integration gateway.

### Capabilities that require careful refactoring as the project grows

- Keep route registration explicit and independent of file naming conventions.
- Use typed service contracts and prepared database operations.
- Keep authorization tied to resources and actions rather than UI visibility.
- Keep styles and interaction behavior in reusable components instead of screen-specific code.

### Domain logic

Business-specific rules belong to application definitions. The runtime should provide reusable data, expression, rule, process, event, query, security, and integration capabilities without embedding one application's business process.

## 4. Conceptual architecture

```text
Browser
  └─ Frontend runtime
      ├─ Screen, form, grid, and chart components
      ├─ Component and action registries
      └─ API, modal, loading, and notification services
            │ JSON
HTTP kernel ─ Router ─ Authentication / CSRF
            │
Runtime API
  ├─ Definition repository ─ Compiler ─ Runtime IR
  ├─ Data engine
  ├─ Expression / function / rule engines
  ├─ Query engine
  ├─ Process / event engines
  └─ Integration gateway / worker
            │
        MySQL persistence
```

## 5. Repository structure

```text
app/          Declarative application definitions
config/       Runtime and local configuration
database/     SQL migrations
docs/         Architecture and product documentation
public/       Frontend and static assets
scripts/      Installation and worker commands
src/          Universal runtime
tests/        Automated tests
```

## 6. Metamodel and persistence

Definitions are scoped to an application and identified by `namespace.code`. The metamodel includes entities and attributes, relationships, functions, rules, queries, processes, events, views, metrics, visualizations, connectors, contracts, transformations, and authentication profiles.

The initial persistence model separates applications, definitions, definition versions, dependency links, business objects, typed values, relations, process instances, users, and execution traces. Migrations are recorded in `schema_migrations` and can be applied repeatedly.

## 7. Execution context and runtime IR

Engines receive an execution context with tenant, user, environment, variables, and limits. The compiler validates a definition and can produce an intermediate representation containing its qualified code, version, body, and resolved references. Published definitions retain source, compiled representation, and validation results.

## 8. Runtime engines

- **Data engine:** validates entity attributes and persists typed values and relationships.
- **Expression engine:** evaluates safe expression trees and references.
- **Function engine:** computes reusable values.
- **Rule engine:** evaluates conditions and returns decisions.
- **Query engine:** retrieves, groups, and aggregates application data.
- **Process engine:** orchestrates steps, variables, rules, events, and connectors.
- **Event engine:** dispatches configured events.
- **Integration engine:** validates, transforms, authenticates, queues, and dispatches external messages.
- **Security services:** manage sessions, CSRF, authentication, secrets, and access checks.

## 9. Runtime API

The HTTP API provides authentication, application selection, definition catalog and detail, data CRUD, query and engine execution, interface design, integration administration, OpenAPI, and WSDL. External integration endpoints use `/api/external/...` and the authentication configured in each endpoint.

## 10. User interface runtime

Views describe components and their bindings. The component registry creates grids, charts, cards, fields, containers, tabs, and reusable regions. The interaction engine connects UI events to actions such as navigation, variable updates, dialogs, processes, rules, and functions.

The language selector currently provides Spanish and English for the platform interface and the bundled demo. Application definitions should keep stable technical codes while providing localized display labels when applications need additional translations.

## 11. Definitions, versions, and traceability

Definitions reference other definitions through qualified codes. The compiler records dependencies and reports unresolved references. Published versions store the source payload, runtime representation, and validation. Execution traces retain the operation type, status, timing, inputs, outputs, and errors.

## 12. Demo application

The inventory and sales demo is a declarative application package. Its entities, rules, processes, views, and sample records are stored as JSON and installed through the normal application and runtime APIs. The runtime does not contain demo-specific business behavior.

## 13. Risks and mitigations

- **Dynamic definitions:** validate payloads before publishing and execute only supported operations.
- **Secrets:** store credentials in the encrypted vault and never in definitions or source control.
- **Concurrency:** use optimistic object versions and database transactions.
- **Integration retries:** retain message attempts, idempotency, correlation, and dead-letter status.
- **Runtime limits:** enforce depth, step, and collection limits in execution contexts.

## 14. MVP boundaries

The MVP establishes the declarative model and generic runtime. It does not claim to provide every enterprise feature, a complete permission administration experience, or a production deployment profile for every hosting environment. Those capabilities should be added as reusable platform features and documented with their compatibility requirements.
