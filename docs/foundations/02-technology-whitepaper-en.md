# RunDef — Definition-Driven Computing

**Foundational whitepaper · Gerardo Hess · December 2026 · v0.3**

[PDF original](pdf/RunDef_Whitepaper_EN.pdf)

---

Don’t write applications.
Define them.
An extensible architecture for executable, introspective and intelligent applications.

### Abstract

RunDef proposes separating application-specific behavior from the generic capabilities that
execute it. Entities, interfaces, rules and processes are expressed through typed definitions
interpreted by the runtime. The same representation enables human and AI agents to inspect
the system, analyze needs and propose governed changes. The model distinguishes application
evolution from the addition of capabilities and proposes a path towards decision optimization.
This document presents the architecture, related work, an illustrative case and the conditions
needed to validate its benefits.

Gerardo Hess
Software architecture · December 2026

Based on an internal static audit dated December 8, 2026. Design examples are not production test results.
Openness is an intention; no claim is made that a public license or interoperable specification already exists.

## 01 / THE PROBLEM

From programming solutions to defining
applications
Business knowledge is distributed across source code, documentation, data structures, configuration and people.
A seemingly simple change, such as blocking a credit sale when debt is overdue, may require locating a screen,
understanding a service, changing conditions, updating documentation and preparing tests. Even when AI
accelerates code generation, it must reconstruct some of this knowledge before making changes.
RunDef proposes moving part of the application-specific implementation into a shared representation. A screen
definition includes its composition and actions; a rule definition expresses conditions and outcomes; a process
definition connects operations. The runtime supplies the semantics and capabilities that make these structures
executable. There is no need for a code generator for each supported screen or rule.

The hypothesis we want to test
When the representation used for execution is also available for introspection, the effort of reconstructing
functional knowledge may be reduced. This could improve requirements analysis, support, diagnosis and software
evolution. It is a measurable hypothesis, not a guaranteed consequence of using declarative models.

| Topic | Conventional approach | RunDef approach |
|---|---|---|
| Unit of change | Code, configuration, and models | Definitions within existing capabilities |
| Execution | Application-specific implementation | Model interpretation by shared engines |
| Knowledge | Reconstruction from multiple sources | Inspection of definitions and authorized evidence |
| New operations | Implementation according to architecture | Extension of a reusable capability |
| AI | Assistance with engineering tasks | Model introspection and proposals, as well as runtime engineering |

The comparison is conceptual: conventional systems can also include models, introspection and plugins. Actual
advantages must be demonstrated against equivalent alternatives.

The aim is not to eliminate code. It is to separate the code that implements capabilities from the
definitions that compose applications.

## PERSPECTIVE / ABSTRACTION

Beyond generating code
Author’s motivation. Throughout my career as a developer, I have believed that building software should
depend more on understanding needs, defining business rules and designing architecture than on the language
used. A screen could be information about its structure and behavior rather than application-specific code. I
also envisioned systems that could make decisions and work without constant intervention. Scarcity of time
limited that pursuit; AI made it feasible to start realizing it.
Frameworks abstract implementation mechanisms. RunDef explores an additional level of abstraction: representing
the application on an extensible runtime. This is not an absolute distinction: declarative frameworks and model
engines already apply related ideas.

Conventional development
Requirement → application-specific code → testing and deployment

AI-assisted development
Requirement → AI and code → testing and deployment

Requirement → definitions → validation and activation
↓
Runtime + reusable capabilities → running application

Economic hypothesis: token consumption
An agent connected through MCP can discover the authorized catalog and inspect or modify only the relevant
definitions. Compared with iterative code generation, this could reduce processed context, tokens and iterations.
This is not a guaranteed property of MCP: lengthy responses, tools and validations also have costs. Equivalent
tasks must be compared with the same model and acceptance criteria, counting all tokens and tool calls. The
cost of building and maintaining the runtime must be accounted for separately.
Execution without permanent AI dependency. Ordinary operations requiring only deterministic capabilities
do not need to invoke language models; processes that explicitly use them may consume tokens.

## 02 / THE PARADIGM

The definition as a semantic unit
A definition is an identifiable, typed and versionable structure that expresses part of an application’s behavior or
structure. It can include substructures and references to other definitions. A field, for example, can exist within
a view rather than as an independent record.

| Definition type | Knowledge represented |
|---|---|
| Entity | Attributes, types, relationships, and validations |
| View | Fields, grids, layout, and actions |
| Function and rule | Calculations, conditions, outcomes, and references |
| Process and event | Steps, transitions, and triggers |
| Query and metric | Selection, grouping, and presentation of information |
| Connector and contract | Service interactions, parameters, and transformations |
| Role and permission | Access conditions and authorized operations |
| Agent and tool | Configuration of interaction with AI or external tools |

Minimal model
We represent the declarative part of an application as A = (D, G), where D is the set of active definitions and
G their dependencies. Business state s is kept separate. A runtime capability k has inputs, outputs, permitted
effects, authorization requirements and limits.

⟨A, K, s, c, e⟩ −→ ⟨s′ , o, τ ⟩

The runtime receives an application, capabilities K, state, context c and event e; it returns a new state, an
outcome or error o and a trace τ . The relation can be nondeterministic when external services, clocks or
concurrency are involved.

An important qualification
Everything is a definition is a principle for application modeling within the supported domain. Customer records,
secrets, external resources and the runtime implementation are not necessarily definitions. Types have uneven
coverage, and not every accepted definition executes correctly.

## 03 / CAPABILITIES

A runtime that can extend its repertoire
A definition alone does not create an operation unknown to the runtime. If the language can express a report
but there is no PDF generation capability, native output cannot be obtained simply by declaring a new type.
The capability must be implemented or integrated and its contract exposed.
For a definition d, let Req(d) be the set of required capabilities, determined within a specific language and
context. The gap relative to the repertoire is

M (d) = Req(d) \ K.

If the set is empty, types, dependencies, permissions and operating conditions still need verification. If it is not
empty, the definition cannot execute using those capabilities. Absence from a partial catalog does not prove
that the operation is absent from the host.

Two levels of growth
First order: editing definitions with the existing repertoire. Adding a screen, a credit condition or a new process
may be an authoring operation rather than runtime development.
Second order: adding a generic operation. An export capability could serve quotes, invoices, certificates and
reports. It requires implementation, registration, testing and deployment. No general declarative capability
installer has been established in RunDef.

Compatible extension
If K ⊆ K ′ and previous contracts and interpretations are preserved, the space of representable applications does
not decrease. This does not imply exponential growth, automatic compatibility or improved performance. A new
component may be redundant.

Developing a capability once allows its reuse across compatible applications; this is the multiplier effect
we seek to measure.

Proposed extension contract
Each capability should publish identity, version, parameters, results, errors, effects, permissions, dependencies
and execution budget. An open specification should enable conformance testing of independent implementations.

## 04 / EXECUTION

From definitions to observable behavior
RunDef has specialized engines for expressions, functions, rules, queries, processes, events and entity behavior.
Views use web components implemented in the host. Persistence uses typed JSON definitions interpreted by the
engines; no application-specific PHP code generation was observed.

Event / request
Identity, context and environment

↓

Definition resolution
Active snapshot or compatibility mode

↓

Engines and capabilities
Authorization, evaluation, composition and effects

↓

State, result, error and trace

Observed operational limits
The audit identifies execution budgets and iteration limits in synchronous processes. Durable processes with
checkpoints and recorded effects exist. Local transactions do not guarantee atomicity with remote systems; an
external call can leave an uncertain outcome. Queries have load and aggregation limits. These issues must
be addressed in any semantics and safety specification. The continuous-operation vision combines events and
durable processes with supervision, bounded retries and human intervention for exceptions. It does not mean a
single infinite execution or guarantee permanent availability.

## 05 / INTELLIGENCE

A system that can be inspected
The Model Context Protocol (MCP) enables external agents to interact with RunDef through a structured
interface. The declarative representation provides information that can be inspected without necessarily examining
all runtime code.

Two directions of interaction
RunDef as a server: catalog, definition retrieval, validation and modification proposals. Agents receive
information scoped to their identity and permissions. Proposals await review; they are not automatically
published. The audited interface does not expose general process execution or general operational CRUD.
RunDef as a client: discovery of external MCP catalogs and invocation of certain tools within governed flows.
Approvals, contracts and network policies apply. Listing resources or prompts does not imply the ability to
retrieve them; that retrieval was not observed as implemented.

Illustrative case: exporting sales to PDF
1. The agent interprets the requirement and inspects authorized entities, views, queries and capabilities.
2. It identifies which data are modeled and which output operation is needed.
3. If it does not find a general generator, it reports a gap relative to the catalog and asks whether another
admissible integration exists.
4. If the gap is confirmed, it proposes developing or integrating a PDF capability with a contract and tests.
5. Once the capability is incorporated, the report can be defined by composing queries, a template and export,
if the metamodel supports it.

This case is a proposed workflow, not an executed test. The internal report identifies a specific research-document
service but does not establish a universal PDF/Excel generator.

AI must not invent capabilities. It must distinguish what is available, unexposed, unauthorized and
what requires development.

## 06 / EVOLUTION

Rules, decisions and objectives
A business makes decisions under constraints. A rule can impose a mandatory condition or express a strategy
intended to improve an outcome. Confusing the two may turn a changeable policy into a rigid rule.

Let Dadm (s) be the set of admissible actions in state s. A policy π chooses a permitted action. A function J(π)
measures its performance under a specified evaluation scenario. Future research proposes seeking policies that
improve performance without violating invariants:

sup J(π),      π(s) ∈ Dadm (s).
π∈P

We do not assume that an attainable optimum exists, that it can be computed efficiently, or that simulated
improvements persist in production.

Conceptual example: prioritizing requests
A request handling system uses arrival order. An alternative strategy weights age, urgency and available resources.
AI could propose a new rule and an evaluator could compare both policies on historical scenarios; permissions
and resource limits must remain mandatory.

Initial policy                          Candidate

Decision                              Arrival order                           Weighted priority
Constraints                           Permissions and resources               Same constraints
Evaluation                            Response time, compliance               Same metrics and scenarios
Activation                            Current version                         Validation and approval

What exists and what is missing
The audited runtime has conditional rules, processes and bounded proposal, evaluation and improvement
mechanisms. No universal objective language, general optimizer or complete autonomous loop was identified.
Adding these is a development and research goal, not a certified feature. Formalizing an optimization problem
does not remove its computational difficulty.

## 07 / LIFECYCLE

The shared representation as an
engineering tool
The same definition can support execution and answer questions about an application. If catalogs, contracts and
dependencies are sufficiently complete, agents can trace relationships between screens, actions, processes, rules
and entities. Diagnosing a real execution also requires authorized state and traces.

Activity                       Proposed use of RunDef

Requirements                   Identify existing definitions, detect capability gaps and propose changes.
Functional analysis            Examine rules, constraints and relationships; detect possible conflicts.
Development                    Create or modify definitions within the supported language.
QA                             Validate structures, references and contracts; guide regression testing.
Support                        Explain fields and operations; inspect authorized incident evidence.
Optimization                   Propose rule changes and compare outcomes against defined criteria.

Diagnostic case: sale without stock
A screen allows a sale to be confirmed. The agent follows its action to the process, inspects validation rules and
checks whether a stock condition is involved. A missing rule may be a hypothesis. Incorrect data, concurrency
or a runtime defect may also be involved. Establishing the cause requires the active version, inputs, permissions,
traces and relevant operational state.

Impact analysis
If an edge x → y means x depends on y, definitions reaching a changed element form the potential structural
impact set. Reverse traversal costs O(|D| + |E|) with adjacency lists. Graph coverage is decisive: shared
resources and dynamic references can create unindexed dependencies. An impact set does not by itself prove
absence of regressions.

## 08 / GOVERNANCE

Changing without confusing proposals
with authorization
The runtime must maintain an explicit boundary between authoring and execution. RunDef includes drafts,
validation, snapshots with digests, environment-specific activation and rollback of version bindings. Compatibility
mode, which reads the mutable repository, has different guarantees from release mode.

Proposal → Validation → Review → Release → Activation

AI-generated proposals must be subject to authorization and review. Schema validity does not establish functional
correctness. A snapshot can pin execution definitions if there is no fallback to the mutable repository; it does
not freeze data, remote services or host code.

Required controls

- Application, tenant, environment and active version identity; role-scoped catalogs and permissions.

- Validation of types, references, contracts and invariants, plus behavioral tests appropriate to the risk of the
change.

- Execution evidence: traces correlated with version, context and results, excluding secrets.

- Data migration policies and treatment of external effects. Returning to a previous version does not
automatically undo completed operations.

- Explicit management of new capabilities, limits and security review; no arbitrary code installation through a
definition proposal.

A realistic assessment of autonomy
Agents can participate in authoring and analysis without receiving deployment permission. Human approval is
an accountability control, not a mathematical proof. AI provider independence, catalog quality and execution
reproducibility are objectives to validate.

## 09 / EVIDENCE

What exists in RunDef and how to
demonstrate it
The December 8, 2026 audit examined source code and existing tests without running them or inspecting a
production database. The working tree contained local changes, so the reported commit does not reproduce
that state by itself.

Area                                 Evidence and scope

Metamodel                            27 recognized types; uneven validation and runtime coverage.
Applications                         Separate entities and operational data, views, rules, functions, processes
and queries.
Runtime                              Specialized interpretation, synchronous and durable execution.
MCP and AI                           Inspection, validation and proposals; external tools in governed paths.
Releases                             Snapshots and environment-specific activation; tests present but not executed.
Improvement                          Bounded evaluation and proposal pipeline; no general self-evolution.

Proposed reproducible demonstration
The repository contains a customer, product and order example: entities, a credit function, approval rules, a
process, queries, metrics and views. A public demonstration should pin the version and environment, import
the example and record an order; inspect its rule and propose a change; validate, publish and compare two
executions; request an unavailable capability and verify the diagnosis. Include a negative case: an invalid or
unauthorized proposal that cannot be activated.

Comparative evaluation
Measure input, output and reasoning tokens where available, tool calls, analysis time, accuracy, modification
effort, passed tests, regressions, cost and latency. Include capability development and maintenance effort with
explicit amortization. Compare with an equivalent application and agents using conventional code access; control
experience, task size and budget. Publish artifacts, versions, negative results and replication protocols. No
benchmark yet establishes superiority.

## 10 / ECOSYSTEM

A specification that can outlive the
runtime
RunDef aspires to become a reference implementation of a definition-driven computing model. For third parties
to build compatible runtimes, a language-independent specification is needed: metamodel, types and references,
operational semantics, effects, permissions, errors, versioning, migrations, capability extension and a conformance
suite. Current payloads do not guarantee portability.
The proposed ecosystem includes an openly usable foundation, contributions and voluntary memberships, funding
for new capabilities and support or integration services. Free commercial use and redistribution terms depend on
a future explicit license. Adoption requires documentation, reproducible examples and transparent governance,
not merely releasing a repository.

Related work and scientific position
Model-driven architecture, models at runtime, EUREMA, computational reflection, DMN and autonomic
computing anticipate important aspects of the proposal. The distinguishing value worth investigating is
the integration of executable representations, explicit capabilities, agent introspection and governed evolution
throughout the lifecycle of business applications. No scientific priority or superiority is claimed without evaluation.

Research directions
Formalize an executable fragment, prove its properties, complete the capability catalog, measure dependency
coverage, evaluate release controls, test MCP interoperability and publish comparative cases. The companion
paper develops conditional results for the abstract model; it does not automatically verify the implementation.

We do not merely want to accelerate software writing. We want its knowledge to be executable,
inspectable and responsibly modifiable.

## APPENDIX / BIBLIOGRAPHY

References and further reading
These sources situate RunDef within executable models, software adaptation, decisions and agent interaction.
The companion paper develops the formalization; this bibliography is not an exhaustive systematic review.

OMG. Model Driven Architecture and Decision Model and Notation. https://www.omg.org/mda/; https://www.omg.org/spec/DMN/1.5/.
T. Vogel and H. Giese (2014). Model-Driven Engineering of Self-Adaptive Software with EUREMA. https://doi.org/10.1145/2555612
M. Szvetits and U. Zdun (2016). Systematic literature review of the objectives, techniques, kinds, and
architectures of models at runtime. https://doi.org/10.1007/s10270-013-0394-9.
J. O. Kephart and D. M. Chess (2003). The Vision of Autonomic Computing. https://doi.org/10.1109/MC.2003.1160055.
P. Maes (1987). Concepts and Experiments in Computational Reflection. https://doi.org/10.1145/38807.38821
Model Context Protocol. Official specification.
https://modelcontextprotocol.io/specification/. Applicable version remains to be pinned.
RunDef. Consolidated research report, December 8, 2026. Unpublished internal static audit.
