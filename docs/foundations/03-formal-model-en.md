# Definition-Driven Computing — Formal Model

**Research working paper · Gerardo Hess · December 2026 · version 0.4**

[PDF original](pdf/RunDef_Formal_Model_EN.pdf)

---

A formal framework for executable, introspective and evolving systems

Gerardo Hess

December 2026

Don’t write applications. Define them.

### Abstract

We propose a model of computing systems in which application structure and behavior
are represented by typed, versioned definitions interpreted by executable capabilities. This
representation also serves as an introspection surface for human and artificial agents. We
distinguish definition evolution from capability extension and formalize conditions for
composition, impact analysis and governed evolution. We present elementary results on
version isolation, compatible extension and invariant preservation, together with a limit on
identifying capabilities from partial catalogs. RunDef provides an architectural reference
case; the available analysis is static and does not constitute conformance verification.
The originality and empirical advantages of the framework remain open to comparative
evaluation.

Keywords: executable models, operational semantics, introspection, capabilities, governed
evolution, artificial intelligence.

## 1    Problem statement

A business application combines data structures, interfaces, rules, processes, permissions,
integrations and decision mechanisms. In a conventional system, some knowledge of these
elements is dispersed across code, schemas, configuration and documentation. The goal of
this work is not to eliminate code, but to move the application-specific specification into a
representation that common mechanisms can interpret, inspect and modify.
The research hypothesis is that a representation shared by execution and introspection can
reduce the gap between functional knowledge and effective behavior, and facilitate governed
software modification. This hypothesis requires measurement and does not follow merely from
the existence of a metamodel.
The formulation distinguishes three components: the abstract framework, its future concrete
specification and RunDef as a candidate reference implementation. We do not assume that
every program is representable or that every syntactically valid definition is correct.

## 2    Computational model

Definition 1 (Capability). A capability k is an operation available in the runtime. Its abstract
contract is expressed as
$$
\sigma(k) = (X_k, Y_k, E_k, P_k, B_k),
$$
where $X_k$ is the input domain, $Y_k$ the outcome domain (including errors), $E_k$ the permitted
effects, $P_k$ the authorization conditions and $B_k$ the execution limits. The contract describes
the capability; it does not replace its implementation.

Definition 2 (Executable definition). Let T be a set of definition types. A definition is a tuple

$$d = (i, t, v, p), \quad t \in T$$

with identity i, type t, version v and structured payload p. Each type has a domain of admissible
payloads and a partial interpretation. References to other definitions and required operations
are derived from p according to the semantics of the type.

Types may represent entities, fields, views, functions, rules, processes, events or agents. A
screen field may be a substructure of a view definition rather than an independently persisted
definition. This distinction avoids confusing a semantic unit with its storage.

Definition 3 (Configuration). A runtime configuration is represented by

$$C = (K, \Sigma, D, G, \rho, \Pi, H)$$

where K is the set of capabilities, Σ their contracts, D the repository of versioned definitions,
G the labeled dependency graph, ρ the selection of active versions per environment, Π the
authorization policies and H the implementation and effects environment. Operational state
 $s \in S$ is kept separate from definitions.

Let $D_\rho$ be the active collection and c the execution context (identity, arguments, environment and budget). Execution of an event e is modeled by the relation

$$\langle C, s, c, e \rangle \longrightarrow \langle s', c', o, \tau \rangle$$

where o is an outcome or error and τ a trace. The relation can admit multiple outcomes when
concurrency, clocks, external services or AI models intervene. Determinism guarantees require
fixing those factors.

## 3    Expressiveness and extension

Let L(K) be the set of well-formed definitions closed under the capabilities and references
required by the language associated with K. Membership in L(K) does not imply absence of
runtime errors. Define A(K) as the set of admissible applications under that language, the
contracts and the fixed policies.

Proposition 1 (Conservative extension). If  $K \subseteq K' $ and the extension preserves the types,
contracts, interpretations and admissibility criteria of all prior definitions, then

$$A(K) \subseteq A(K').$$

Proof. Let $A \in A(K)$. Every operation required by $A$ belongs to $K$ and, by inclusion, to
 $K'$. References, types and admissibility criteria are preserved by hypothesis. Therefore
$A \in A(K')$.

The inclusion may be strict, but need not be: a new capability may be redundant or expressible by composition of prior capabilities. Guaranteeing observational equivalence additionally
requires preserving the semantics of old executions under a comparable environment.
This principle explains extension through generic capabilities: a PDF generator can be
reused for invoices, reports and certificates without implementing each case separately. Adding
it is not merely a metadata edit if the runtime lacks the executable operation.

## 4    Introspection and accessible knowledge

Let $V_a(C)$ be the view of the configuration that agent a can inspect according to its permissions.
It includes exposed definitions, signatures and relationships but may omit data, code, effects
and internal capabilities. A query q receives that view as evidence and, where appropriate,
authorized traces or state.

Proposition 2 (Identification limit). Suppose there exist configurations $C_1$ and $C_2$ with
$V_a(C_1) = V_a(C_2)$, such that a capability k is present in one and absent from the other. No
procedure observing only $V_a$ can correctly decide in both configurations whether k exists.

Proof. The observable inputs are identical. A deterministic procedure returns the same answer
in both cases, although the correct answers differ. A randomized procedure induces the same
answer distribution and likewise cannot guarantee correctness in both cases.

Consequently, absence of a capability from the catalog does not establish its global
nonexistence. For a request q already translated into formal requirements Q(q), the observable
gap is defined by
$$M_a(q) = Q(q) \setminus K_a,$$
where $K_a$ represents capabilities declared available to the agent. Interpretation must distinguish
absent, unexposed, unauthorized and incompatible capabilities. Translating natural language
into Q(q) can be uncertain and requires validation.

## 5    Dependencies and impact analysis

Let $G = (D_\rho, E)$ be a directed graph with edge x → y when x depends on y. For a set of
modified definitions U , define potential structural impact as

$$I_G(U) = \{x \in D_\rho : \exists u \in U, \ x \leadsto u\}$$

including paths of length zero.

Proposition 3 (Locality of structural impact). If all relevant dependencies are represented in
G, definitions outside $I_G(U)$ have no transitive dependency on U .

Proof. Such a dependency would create a path to an element of U , contradicting the definition
of $I_G(U)$.

The set can be computed by reverse graph traversal in time $O(|D_\rho| + |E|)$ given an
adjacency-list representation. The result is a set of candidates for review, not a proof of
behavioral equivalence. To guarantee noninterference, dependencies through shared state,
permissions, effects, dynamic references and external resources must also be included.
This structure enables linking requirements, definitions and tests, and guides incident
diagnosis. A stock error, for example, may require examining a view, its action, the sales
process, a rule, persisted state and permissions. Declarative inspection identifies potential
causes; a concrete trace allows them to be tested.

Theorem 1 (Noninterference under dependency closure). Let A and A′ be two applications
with the same capabilities and contracts, initial state and context. Let U be the identities of
definitions differing between them, and G a graph containing every potential dependency in
either application, including dynamic references. Suppose the semantics of a pure fragment is
deterministic, each step inspects only definitions reachable from the operation root r, and both
executions are finite. If $r \notin I_G(U)$, the two executions of r produce the same result.

Proof. Let L be the set of vertices reachable from r in G. By hypothesis L ∩ U = ∅; hence the
inspectable definitions coincide. Both executions start with equal context and state. Suppose
local evaluation configurations coincide after j steps. The next step can inspect only definitions
in L and unchanged capabilities. Purity and determinism imply that the step and its local
result coincide. By induction, configurations coincide through termination, including the
terminal result or error.

Closure is required over both models to account for dependency changes. This result does
not cover changes to policies, shared state, external effects or capabilities, nor does it prove
that the graph extracted from code is complete. In particular, it must not be applied to an
operation reading data affected by a migration outside its syntactic references.

## 6    Governed evolution

We distinguish two evolution operators: $\Delta_D$ changes definitions using existing capabilities; $\Delta_K$
changes or extends the runtime’s capabilities. A third level, modifying the interpreters and
validators themselves, is considered future research. AI generates proposals; it is not identified
with publishing authority.
Let $V$ be a validation predicate and $P$ a change authorization predicate. A proposal
δ produces a candidate configuration C ′ ; activation requires $V(C') \land P(C, \delta)$, plus relevant
operational conditions (migrations, effects and version transition).

Theorem 2 (Inductive invariant preservation). Let $F(C, s)$ be an invariant over configuration
and state. Suppose it holds initially and every execution transition and authorized activation
preserves $F$, including state migrations. Then $F$ holds in every state reachable by a finite
sequence of those transitions.

Proof. By induction on sequence length. The base case is the initial configuration. If $F$ holds
before a transition, the corresponding preservation hypothesis implies that it holds afterwards.
The conclusion follows for every finite length.

The theorem does not prove that existing validators preserve invariants. It establishes the
formal obligation of each operation and evolution mechanism. Human approval alone is also
not a proof of correctness.

Proposition 4 (Authoring isolation). If a reader resolves all its definitions exclusively against
an immutable snapshot $D_\rho$ , without fallback to the mutable repository, subsequent authoring
changes do not alter the definitions returned by that reader while the same binding is maintained.

Proof. The result of each query depends on the same snapshot and key, and does not depend
on the modified authoring state.

Pinning a snapshot does not by itself guarantee reproduction of external effects or rollback
of data or operations already performed.

## 7    Decisions and optimization

Business rules can specify constraints, policies or strategies. In an extension of the model, let
$D_{\mathrm{adm}}(s)$ be the set of permitted actions in state $s$. A policy $\pi$ assigns an admissible action
to each relevant state. Given a performance function $J$ and a set of candidate policies $\mathcal{P}$, we
formulate

$$\sup_{\pi \in \mathcal{P}} J(\pi), \qquad \pi(s) \in D_{\mathrm{adm}}(s).$$

Existence of a maximum, its efficient computation and the possibility of estimating J must be
studied case by case. Declarative description of an optimization problem does not eliminate
its computational complexity.
An AI agent may suggest alternative policies and an evaluator may compare them against
scenarios or historical data. If only changes satisfying $J(\pi_{t+1}) \ge J(\pi_t)$ under a fixed evaluator
are accepted, the evaluated sequence is nondecreasing. This does not guarantee production improvement, policy convergence or global optimality. In RunDef, general objective computation
and policy optimization are future proposals, not features demonstrated by the report.

## 8     RunDef as a reference case

The December 8, 2026 audit report describes a PHP repository with SQL persistence, JSON
definitions and specialized engines. The compiler recognizes 27 types, with uneven validation
and execution coverage. Operational data are stored separately. The order example uses entities,
a credit function, rules, processes, queries and views. Snapshot mechanisms, environment-specific publishing, permissions and change proposals with human review were observed
[1].
Inbound MCP provides catalog, retrieval, validation and definition proposal operations; it
does not grant general process execution, operational CRUD or code installation. A list of 19
supported proposal types is reported. Outbound MCP enables discovery of external tools and,
through governed workflows, certain calls. The system includes bounded proposal construction
and evaluation mechanisms, but general self-evolution has not been established.
The principle Everything is a definition denotes a design aspiration for configurable
application elements, not a literal claim about operational data, secrets or the executable core.
Likewise, not generating application-specific code does not mean having no code or executable
languages.

## 9     Related work

OMG’s Model Driven Architecture separates business and platform models [2]. Research on
models at runtime studies representations linked to live systems [3]. EUREMA provides a
particularly close precedent: an executable megamodel language for building and adapting
adaptation engines [4]. Autonomic computing addresses monitoring, analysis, planning and
execution loops [5]. DMN formalizes business decisions and rules [6]. Computational reflection
provides mechanisms for introspection and structural modification [7].
These precedents rule out a broad claim to having invented executable models or adaptive
software. The comparative question is whether an integrated application metamodel, explicit
capabilities, agent introspection and governed activation offer measurable guarantees or
advantages not obtained in the same way by existing solutions. MCP is an interaction interface,
not a guarantee of semantic understanding [8].

## 10      Validation program and open problems

To turn this framework into a testable scientific contribution, we propose:
1. Pin a clean commit and reproducible environment; execute isolated test suites and record
failures, versions and coverage.
2. Specify a fragment of expressions, rules and processes with types, effects, errors and
budgets. Prove determinism and termination of the fragment under explicit hypotheses;
verify selected lemmas in Lean 4.

3. Build a per-type conformance matrix: schema, interpreter, validation, capabilities,
permissions, effects, exposure and tests. Measure dependency graph completeness.

4. Evaluate requirements, bug diagnosis and rule-change tasks against a conventional
application of comparable functionality. Measure time, correctness, false diagnoses,
regressions and validation cost; repeat with different agents.

5. Investigate extension contracts, migration and portability, and systematically compare
RunDef with prior work. Publish a PHP-independent specification and conformance
suite.

Turing completeness, general application equivalence, formal security, autonomous optimization
and performance superiority are not established here. The mathematical results above are
deductions from the abstract model, not proofs of the code. The audit was based on static
inspection of HEAD 9fe1b65 with local changes; it did not run tests or inspect a live database.
This version has not been peer reviewed or mechanically verified. Token reduction through
structured introspection and supervised continuous operation are research hypotheses, not
results established by the propositions in this work.

## 11     Conclusion

The proposal positions executable definitions and capabilities as two complementary software
layers. Introspection enables inspection of the available representation; governed evolution
enables change proposals without equating proposal generation with execution correctness or
authorization. RunDef provides a concrete architecture on which to investigate these properties.
The scientific contribution must be established through formal specification, conformance
testing and reproducible comparison.

References
[1] RunDef consolidated research report, December 8, 2026. Internal static working-tree audit.
Document supplied by the author; unpublished.

[2] Object Management Group. Model Driven Architecture. https://www.omg.org/mda/.

[3] M. Szvetits and U. Zdun. Systematic literature review of the objectives, techniques, kinds,
and architectures of models at runtime. Software & Systems Modeling 15, 31–69 (2016).
https://doi.org/10.1007/s10270-013-0394-9.

[4] T. Vogel and H. Giese. Model-Driven Engineering of Self-Adaptive Software with EUREMA.
ACM Transactions on Autonomous and Adaptive Systems (2014). https://doi.org/10.1145/2555612

[5] J. O. Kephart and D. M. Chess. The Vision of Autonomic Computing. Computer (2003).
https://doi.org/10.1109/MC.2003.1160055.

[6] Object Management Group. Decision Model and Notation. https://www.omg.org/dmn/.

[7] P. Maes. Concepts and Experiments in Computational Reflection (1987). https://doi.org/10.1145/38807.38821.

[8] Model     Context  Protocol.  Specification repository.   https://github.com/modelcontextprotocol/modelcontextprotocol. Applicable protocol version remains to
be pinned.
