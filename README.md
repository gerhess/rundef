# RunDef

**Don't write applications. Define them.**<br>
**DEFINE · UNDERSTAND · RUN · DECIDE · EVOLVE**

[Español](README.es.md) · [Foundational documents](docs/foundations/README.md) · [License](LICENSE) · [Contributing](CONTRIBUTING.en.md)

RunDef is an application-development environment built around executable definitions and reusable runtime capabilities. Its design direction is **Definition-Driven Computing (DDC)**: represent supported application structure and behavior as definitions, then have a shared runtime validate, inspect, and execute them.

Project started on **September 18, 2026**. This public documentation edition is dated **December 12, 2026**.

DDC is a proposed conceptual model, not a published standard or a claim that every part of an application can be defined without code. The runtime and its capabilities remain implemented software. When a requirement exceeds those capabilities, the runtime must be extended.

## How it is organized

- **Definitions** describe supported application elements such as entities, attributes, relationships, views, rules, functions, queries, events, processes, and integrations.
- **Capabilities** implement operations that definitions can invoke. Definitions cannot create an operation that the runtime does not provide.
- **Runtime** validates and interprets definitions, manages application state and effects, and records execution evidence.
- **RunDef Studio** provides tools for configuring applications and their definitions.
- **MCP integration** exposes authorized discovery and reading of definitions, validation of proposed changes, and a review workflow. A proposal is not applied automatically; authorized human review remains part of the current workflow.

This approach differs in emphasis from conventional application development, where application behavior is commonly distributed across source code, configuration, schemas, and documentation. It also differs from AI-assisted code generation: RunDef exposes parts of its application model for structured inspection and governed proposals. These are architectural distinctions, not claims of superior cost, speed, correctness, or token efficiency. Such benefits require comparative evidence.

## Current implementation

The repository contains a PHP and MySQL runtime and Studio, JSON-based application definitions, and engines for data, entity lifecycle, expressions, functions, rules, queries, events, and processes. It also includes access controls, audit and execution traces, versioned releases of application definitions, an integration framework for configured integrations, and MCP services.

The MCP agent interface currently supports catalog and definition access, validation, and submission of definition proposals for review. External MCP tools can also be discovered and invoked through configured, reviewed bindings. Check the [agent API guide](docs/agent_api.md) for the current interface and its limits.

These statements describe capabilities represented in the current source tree. They do not certify every deployment or imply that every modeled feature has been independently validated in production. The initial tagged software release is [v0.1.0](https://github.com/gerhess/rundef/tree/v0.1.0), dated December 12, 2026. Versions shown on the foundational papers are document versions, not software releases.

## Foundational documents

Read the Markdown editions directly on GitHub or open the original PDFs from the [document index](docs/foundations/README.md):

- [Manifesto](docs/foundations/01-manifesto-en.md) ([PDF](docs/foundations/pdf/RunDef_Manifesto_EN.pdf))
- [Technology whitepaper](docs/foundations/02-technology-whitepaper-en.md) ([PDF](docs/foundations/pdf/RunDef_Whitepaper_EN.pdf))
- [Formal model and mathematical foundations](docs/foundations/03-formal-model-en.md) ([PDF](docs/foundations/pdf/RunDef_Formal_Model_EN.pdf))

Spanish editions are linked from the same index. The formal model is a research working paper; its propositions and the proposed DDC model should be read with the qualifications stated in the paper.

## Get started

### Requirements

- PHP 8.2 with `pdo_mysql` and `json` enabled.
- MySQL 8 or MariaDB 10.6 or later.
- A database and account for RunDef. The installer can create the database if the account has permission; otherwise, create it and grant access first.

### Install

From the repository root, run the interactive installer:

```bash
php8.2 scripts/install.php
```

It creates the local database configuration, applies the migrations included in the repository, and prepares RunDef Studio. Choose an initial administrator password of at least 12 characters.

For a non-interactive installation, set the database values and an administrator password in the environment, then run:

```bash
RUNDEF_DB_HOST=localhost \
RUNDEF_DB_PORT=3306 \
RUNDEF_DB_NAME=rundef \
RUNDEF_DB_USER=rundef \
RUNDEF_DB_PASSWORD='change-me' \
RUNDEF_ADMIN_PASSWORD='a-password-at-least-12-characters' \
RUNDEF_NON_INTERACTIVE=1 \
php8.2 scripts/install.php --no-interaction
```

Keep `config/local.php` and all real credentials outside version control. Start the development server with:

```bash
php8.2 -S 127.0.0.1:8000
```

Open <http://127.0.0.1:8000> and sign in as `admin`. For installation details, integrations, and testing requirements, see the [documentation index](docs/README.md) and the [MCP agent API guide](docs/agent_api.md).

## Research directions

The foundational documents propose questions about executable models, introspection, governed evolution, and decision support. These are research directions, not established guarantees. The repository's [roadmap](ROADMAP.md) separates current implementation from proposed work.

## Contributing

Contributions are welcome. Start with [CONTRIBUTING](CONTRIBUTING.en.md), which describes the project conventions, tests, and review process. Please distinguish implemented behavior from proposals and include evidence for claims about the system.

## Citation

See [CITATION.cff](CITATION.cff) for the software citation and the current version.
