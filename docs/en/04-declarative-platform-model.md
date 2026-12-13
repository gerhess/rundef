# Declarative platform model

This document is an English guide to the larger Spanish Codex implementation prompt in [`../prompt_codex_plataforma_declarativa_dorla.md`](../prompt_codex_plataforma_declarativa_dorla.md). The prompt is an internal design artifact; this guide summarizes its architecture and requirements for English-speaking contributors.

## Core rule

Build general-purpose capabilities in the platform and describe application-specific behavior with declarative definitions. Do not add a branch to the universal runtime for one application or business domain.

## Knowledge model

Applications own namespaced, versioned definitions. The model covers entities, typed attributes, relationships, expressions, functions, rules, queries, processes, events, views, components, actions, dashboards, metrics, connectors, authentication profiles, contracts, and transformations.

Definitions refer to one another using qualified identifiers such as `sales.order`. A compiler validates types and references, records dependencies, and creates a runtime representation. Published definitions retain their source, validation report, version, and compiled form.

## Runtime engines

- The data engine validates and persists typed values and relationships.
- The expression engine evaluates a safe tree of constants, references, operators, and registered functions.
- Function and rule engines provide reusable calculation and decision behavior.
- The query engine retrieves and aggregates data from definitions.
- The process engine coordinates steps, state, rules, data changes, events, and connectors.
- The event engine dispatches configured lifecycle and application events.
- Integration engines validate, authenticate, transform, queue, and dispatch external messages.

All engines receive a shared execution context with application, tenant, environment, identity, variables, and resource limits. Database changes use transactions; object versions support optimistic concurrency. Errors use structured responses and execution traces.

## Interface runtime

Views are metadata, rendered by a component registry. Components expose explicit inputs, outputs, bindings, and supported events. The action engine can update state, navigate, show messages, open dialogs, invoke definitions, and mount reusable regions. UI effects are returned through a consistent API protocol.

The design system uses shared tokens and reusable components. Applications can compose views and fragments without embedding their business logic in frontend code.

## Integrations and security

Inbound endpoints and outbound connectors reference authentication profiles, contracts, and transformations. Secrets belong in an encrypted environment-specific vault. External messages support authentication, replay protection, rate limits, validation, idempotency, correlation, retries, asynchronous processing, and dead-letter handling.

The runtime must enforce authorization, CSRF for browser mutations, input validation, resource limits, safe expression evaluation, and auditability. Secrets and private credentials must never be stored in application definitions or source control.

## Developer workflow

1. Add a capability to a reusable engine or registry.
2. Define and validate its metadata contract.
3. Add declarative examples that exercise the capability.
4. Verify dependencies, permissions, persistence behavior, traces, and errors.
5. Document compatibility and migration requirements.

The inventory and sales demo illustrates this approach: its model, rules, processes, views, and sample records are stored in the application package and executed by the same runtime used by other applications.
