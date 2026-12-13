# RunDef — informe consolidado de investigación

**Documento único para lectura, descarga y transferencia a ChatGPT.**

Fecha de auditoría: 8 de diciembre de 2026. Reúne el contexto de investigación, análisis arquitectónico, metamodelo, MCP, casos, fundamentos matemáticos, antecedentes, evidencia y catálogo estructurado. Basado en lectura estática del árbol de trabajo local; no se ejecutaron pruebas ni se inspeccionó una base viva.

## Índice

- [Contexto consolidado para ChatGPT](#contexto-consolidado-para-chatgpt)
- [1. Análisis fundacional](#1-análisis-fundacional)
- [2. Catálogo de capacidades (JSON)](#2-catálogo-de-capacidades-json)
- [3. Metamodelo de definiciones](#3-metamodelo-de-definiciones)
- [4. MCP e introspección](#4-mcp-e-introspección)
- [5. Casos de ejecución](#5-casos-de-ejecución)
- [6. Fundamentos matemáticos](#6-fundamentos-matemáticos)
- [7. Estado del arte](#7-estado-del-arte)
- [8. Evidencia y limitaciones](#8-evidencia-y-limitaciones)

---

## Contexto consolidado para ChatGPT

# RunDef — contexto de investigación para ChatGPT

**Fecha de corte:** 2026-12-08. Este documento sintetiza el análisis arquitectónico de RunDef. Se basa en inspección estática de un árbol de trabajo local modificado: HEAD `9fe1b65`, más archivos/cambios locales. No se modificó código/base de datos y no se ejecutaron tests. No confundir evidencia de código con verificación funcional en producción.

## Índice

1. [Conclusión ejecutiva](#conclusión-ejecutiva)
2. [Qué es RunDef](#qué-es-rundef)
3. [Metamodelo y unidad fundamental](#metamodelo-y-unidad-fundamental)
4. [Ejecución y semántica](#ejecución-y-semántica)
5. [Capacidades confirmadas](#capacidades-confirmadas)
6. [Reglas, optimización y estrategia](#reglas-optimización-y-estrategia)
7. [MCP e IA](#mcp-e-ia)
8. [Evolución/autoadaptación](#evoluciónautoadaptación)
9. [Ejemplos de repositorio](#ejemplos-de-repositorio)
10. [Propiedades formales y límites](#propiedades-formales-y-límites)
11. [Antecedentes](#antecedentes)
12. [Afirmaciones científicas admisibles y pendientes](#afirmaciones-científicas-admisibles-y-pendientes)
13. [Documentos ampliatorios](#documentos-ampliatorios)

## Conclusión ejecutiva

RunDef no es solamente un framework ni un lenguaje aislado: es una plataforma PHP con un metamodelo parcial, payloads de definición tipados, intérpretes especializados, persistencia de datos operativos, UI, permisos, integraciones, releases y herramientas de IA/MCP. Parte de una aplicación se declara; el host motor continúa siendo código convencional.

La formulación más honesta para el paradigma provisional sería: **aplicaciones configuradas mediante modelos tipados, versionados y ejecutados por motores de dominio, conectados a capacidades host y sometidos a políticas de autorización y publicación**. Introspección y evolución existen parcialmente; son gobernadas y no universales.

La frase “Everything is a definition” es una guía filosófica, no descripción literal: users, datos, conexiones, trazas, colas, UI/runtime primitives, seguridad, intérpretes, rutas y operaciones viven también en SQL/PHP/configuración de host. “Don't write applications. Define them” aplica a una porción cada vez mayor del comportamiento por aplicación, pero crear capacidad nueva o una semántica ausente exige código del motor.

## Qué es RunDef

- **Lenguaje:** hay árboles JSON de expresiones y payloads por tipo, pero no un lenguaje general único con gramática/semántica total.
- **Intérprete:** sí, varios engines especializados (expression/function/rule/query/process/event/entity lifecycle) delegan en handlers PHP.
- **Framework/plataforma:** sí; integra routing, UI, SQL/EAV, permisos, tenants, conectores, procesos e IA.
- **Máquina abstracta:** puede modelarse así a posteriori, pero aún no hay especificación formal publicada de una VM completa.
- **Unidad computacional:** una definición tipada interpretada con contexto, permisos, reader de versiones y capacidades.

Una definición tiene identificador y campos (application, namespace, code, type, name, JSON payload, status/version). Una aplicación es colección de definiciones más estado operativo y recursos host. Definiciones se relacionan por referencias y llamadas; el grafo es heterogéneo y puede contener ciclos.

`Compiler` reconoce 27 tipos: ENTITY, FUNCTION, RULE, QUERY, PROCESS, EVENT, VIEW, METRIC, VISUALIZATION, DASHBOARD, CONNECTOR, TRANSFORMATION, CONTRACT, API_ENDPOINT, AUTH_PROFILE, ROLE, PERMISSION, THEME, SKIN, CAPABILITY, TEST, LLM_MODEL, AGENT, SKILL, EXPERIMENT, MCP_SERVER, MCP_TOOL. La lista de tipos no demuestra que cada uno tenga validador/runtime completo. Entidades, funciones, reglas, consultas, procesos, eventos y vistas poseen mecanismos más concretos; validación de drafts y publicación son rutas diferenciadas.

Datos de negocio se almacenan en `objects`, `object_values`, `object_relations`, no como definiciones. Ejecuciones, trazas, checkpoints, effects, secrets y artifacts también tienen infraestructura propia.

## Metamodelo y unidad fundamental

El envelope común hace posible una abstracción `Definition`; los payloads tienen estructura y contratos distintos. `DefinitionRepository` lee/escribe configuración mutable. `DefinitionSnapshot` materializa colección de definiciones con digest; `ReleaseService` valida, publica por digest, activa por ambiente y realiza cambio/rollback de binding. `RuntimeFactory` ejecuta desde snapshot cuando hay release activo, o modo compatibilidad contra repository mutable.

La validación no es uniforme: puede guardarse draft antes de validar; contrato/referencias reciben checks al validar/publicar. Collector de referencias es acotado. `extends` se valida pero el merge en runtime no se observó. El repo mutable puede resolver referencias cortas ambiguas; snapshot impone más restricciones. Estas diferencias importan para reproducibilidad e integridad.

Documentos complementarios: [metamodelo](#3-metamodelo-de-definiciones), [catálogo JSON](#2-catálogo-de-capacidades-json), [límites/evidencia](#8-evidencia-y-limitaciones).

## Ejecución y semántica

Flujo: request/event → app/environment/release binding → DefinitionReader → autorización/contexto → engine específico → handlers y otros engines → DB/connector/durable effect → output/error + trace.

`Compiler::compile` genera IR metadata/wrapper de definición, no código nativo de cada aplicación. `ExpressionEngine` interpreta AST registrado (constante, variable, referencia, lógica, comparación, aritmética, condicional, calls, colecciones) bajo profundidad/pasos. `FunctionEngine` resuelve funciones y detecta recursion. `RuleEngine` evalúa when/then/else y produce una explicación mínima. `QueryEngine` filtra/ordena/agrega sobre filas cargadas en memoria con límites. `ProcessEngine` ejecuta handlers y control CONDITION/LOOP/WHILE/TRY con presupuesto; WHILE tiene `max_iterations` 1–1000. Procesos DURABLE usan otro runtime con checkpoint y efectos. `EventEngine` llama listeners/procesos; lifecycle puede disparar comportamiento alrededor de writes.

La semántica total debe incluir fallos, permisos y efectos. Escrituras locales son transaccionales/optimistic-lock en sus operaciones; lifecycle AFTER puede suceder luego del commit. Efectos remotos no se integran en una transacción DB general. Durability y outcome-unknown existen en partes del sistema, no como garantía global.

## Capacidades confirmadas

| Área | Qué se observa | Estado preciso |
|---|---|---|
| Modelado | Apps, defs tipadas, entidades/atributos/relaciones | Implementado, payload validation heterogénea |
| UI | VIEW/components/layout/actions, JS runtime | Implementado en catálogo; no todos se verificaron end-to-end |
| Rules/functions/expressions | AST y `when/then/else`; llamadas | Implementados como fragmentos limitados |
| Process/events | Procesos con pasos/control y eventos | Implementado; sync y durable diferenciados |
| Query/reporting | Query filter/sort/group/measures + metric/chart/dashboard | Implementado limitado, no analítica ilimitada |
| Access | auth, resources, runtime permissions, tenant support | Implementado con configuración/estado migratorio; no pentest |
| Integration | connectors, gateway, transforms/contracts/auth, queue | Implementado por código; no proveedor verificado aquí |
| Release | snapshot/digest, validation, activation, rollback | Implementado; pruebas existentes, no ejecutadas |
| AI assistant/API | contextual answer/proposal, data read depending permission, request capability | Implementado con proveedor/config y gates; no autonomía general |
| Agent/MCP | inbound definitions read/validate/propose; outbound catalog/tool | Implementado parcialmente, see separate protocol distinctions |
| Build/improvement | bounded bundle/policy/evidence, human review | pipeline de alcance limitado; no general synthesis |
| Experiment/skills | sandbox and runtime classes/tests | experimental/conditional by flags and limits |
| Arbitrary capability plugin | `CAPABILITY` JSON does not install PHP callable | No soportado declarativamente |
| General PDF/Excel | specific math paper service; no universal generator proved | Partially implemented/specific; generic feature not established |
| Formal verification | no complete verifier for app semantics | No soportada actualmente |

Catalog details including input/output/dependencies and file paths: [02_CAPABILITY_CATALOG.json](#2-catálogo-de-capacidades-json).

## Reglas, optimización y estrategia

RULE is a conditional expression with then/else, not a complete BRMS. No evidence of universal priority agenda/conflict resolution/inference chaining. Constraints may live in entity validation, contracts, permission checks, preconditions and test suites, but are not unified into a single constraint language.

Separate concepts:

- hard constraints/invariants: local validators/policies;
- behavior rules: `RULE` expression;
- strategies: compositions of processes/queries/rules, no universal strategy object;
- objectives/utility: no general objective calculus found;
- optimization: test/evidence/build pipeline is governed and scoped, not arbitrary optimizer.

TSP/resource allocation can in principle be represented as entity types, constraints encoded in rules/processes, objective data and an algorithm implemented as capability/process/connector. However, current definitions alone do not demonstrate generic optimization modelling, proof of optimality, a solver language, or separation among arbitrary algorithms. Solver construction still requires code/capability unless an appropriate runtime subset exists. Different methods could operate on same entities if compatible adapters are built; this is architectural potential, not verified feature.

## MCP e IA

There are two directions:

1. **Inbound:** RunDef exposes catalog/get definition/validate/propose using MCP stdio and REST Agent API. Proposal is pending, human-reviewed and does not imply publish. No process execution, general record CRUD, deletion or host capability installation. No prompts in the inbound server.
2. **Outbound:** RunDef discovers metadata from external MCP servers and stores digest/review. Tools can be invoked via a bound tool in durable process/agent after permission and human approval; network/schema/quota policies apply. Resource/prompt metadata are discoverable but `resources/read`/`prompts/get` are not implemented.

Assistant AI sees only supplied definitions/catalog/context and permissions. It may propose changes or, in permitted internal flow, request/read business data. It cannot reliably infer a missing operation from absence in one partial catalog. No assertion that AI can understand the full source/runtime. Details: [04_MCP_INTROSPECTION.md](#4-mcp-e-introspección).

## Evolución/autoadaptación

First-order editing within available types/nodes is implemented with drafts/proposals/validation/releases. Second-order capability extension requires host implementation and deployment; capability request is not installation. Third-order modification of compiler/interpreter/validation machinery by definitions was not found. Build/improvement observes a TEST suite, produces proposal/evidence, and routes through human review; not autonomous self-modification.

MAPE-K can be a lens for future design (observe, analyze, plan, execute, knowledge), but no fully automatic loop should be claimed. Autonomy is bounded by permissions/provider/configuration, and review gates matter.

## Ejemplos del repositorio

`demo.json`: 15 definitions — Cliente, Producto, Pedido; function `credito_disponible`; rules `puede_aprobar_pedido`, `autorizacion_avanzada_pedidos`; query `pedidos_por_estado`; process `aprobar_pedido`; metric/visualization and views for clients/products/orders/dashboard; base theme. A relation pattern links rules/process/query/entity; validate exact payload paths before describing an exact runtime result. Other examples include agent memory (ENTITY/SKILL), mathematical research (AGENT/ENTITY/EXPERIMENT/PROCESS/RULE/VIEW), and math paper (LLM_MODEL/PROCESS). More flows: [05_EXECUTION_CASE_STUDIES.md](#5-casos-de-ejecución).

## Propiedades formales y límites

Candidate configuration `C=(K,Σ,D,G,ρ,Π,S,H)` contains capability signatures, versioned definitions, dependency graph, environment snapshot, policies, state and host effects. A transition `⟨C,S,context,event⟩ → ⟨C,S',context',output,trace⟩` can represent actual execution. Determinism is conditional on fixed definitions/context/host replies. Snapshot digest provides a local immutability/reproducibility mechanism, but not full environment reproducibility.

Candidates for formal proof: snapshot non-fallback, expression totality in bounded pure fragment, permission preservation at operations, contract-preserving composition. Not established: Turing completeness, general termination, confluence, observational equivalence, global consistency, fully explanatory decisions, autonomous evolution, formal security. `WHILE` alone is insufficient to claim universality; it is bounded in synchronous process path.

## Antecedentes

MDA/MDE, executable UML, models-at-runtime, EUREMA, computational reflection/MOP, DMN/BPMN/CMMN, MAPE-K, low-code, and MCP are all relevant. Particularly close is EUREMA for executable runtime models/adaptation. These works prevent a broad novelty claim. Potential difference may be the integration across business app definitions, permissioned runtime, immutable releases and IA proposals, but needs systematic comparative analysis and measurement.

Sources: [OMG MDA](https://www.omg.org/mda/), [Models at Runtime review](https://doi.org/10.1007/s10270-013-0394-9), [EUREMA DOI](https://doi.org/10.1145/2555612), [Maes reflection DOI](https://doi.org/10.1145/74877.74910), [OMG DMN 1.5](https://www.omg.org/spec/DMN/1.5/), [Kephart & Chess MAPE-K](https://doi.org/10.1109/MC.2003.1160055), [MCP specification](https://github.com/modelcontextprotocol/modelcontextprotocol/tree/main/docs/specification).

## Afirmaciones científicas admisibles y pendientes

**Admisible:** “En el snapshot de código auditado, algunas capas de aplicación se expresan como definiciones JSON tipadas y son ejecutadas por engines PHP especializados; hay snapshots/versiones y flujos de propuesta gobernados.”

**No admisible sin más pruebas:** “Toda aplicación es una definición”, “RunDef se modifica autónomamente”, “la IA comprende o verifica todo”, “es universal/complete Turing”, “el cambio de definición siempre preserva comportamiento”, “RunDef es novedoso”, “todas las capacidades están probadas/production ready”.

Pendiente: limpiar/pinear commit; schema matrix; ejecutar tests aislados; formalizar subset y verificar en Lean; medir consistencia model-runtime; validar clientes MCP; auditar seguridad/tenants; comparación bibliográfica sistemática; especificación abierta y conformance suite.

## Documentos ampliatorios

- [01 Análisis fundacional](#1-análisis-fundacional)
- [02 Catálogo completo](#2-catálogo-de-capacidades-json)
- [03 Metamodelo](#3-metamodelo-de-definiciones)
- [04 MCP](#4-mcp-e-introspección)
- [05 Casos](#5-casos-de-ejecución)
- [06 Fundamentos matemáticos](#6-fundamentos-matemáticos)
- [07 Estado del arte](#7-estado-del-arte)
- [08 Evidencia y límites](#8-evidencia-y-limitaciones)

---

## 1. Análisis fundacional

**Fecha de auditoría:** 8 de diciembre de 2026  
**Alcance:** lectura estática del árbol de trabajo compartido; sin modificar código ni bases y sin ejecutar pruebas.  
**Identificación:** el repositorio se encuentra en `9fe1b65` con cambios locales y archivos no rastreados. Las conclusiones describen ese árbol de trabajo, no son reproducibles únicamente desde el commit.

## Resumen ejecutivo

RunDef es una aplicación PHP que combina un motor configurable de aplicaciones, un repositorio de definiciones JSON, varios intérpretes especializados, persistencia relacional de datos operativos, una interfaz web, integraciones y superficies de asistencia/API/MCP. La tesis “Don't write applications. Define them” describe una dirección arquitectónica: ciertos dominios de una aplicación se expresan como definiciones y se ejecutan mediante código del motor. No describe literalmente el sistema completo: intérpretes, conectores, componentes, permisos, rutas, tablas y operaciones siguen teniendo implementaciones convencionales.

Hallazgos de alta confianza:

1. Existe un catálogo de tipos configurables (27 tipos admitidos por `Compiler`), pero el nivel y la cobertura de validación y ejecución varían; aceptar un tipo no significa que tenga intérprete completo.
2. Las definiciones comparten un envoltorio (`namespace`, `code`, `type`, `name`, `payload`) y sus referencias se almacenan como JSON. Las relaciones no forman todavía un grafo semántico universal completo.
3. La ejecución es por motores PHP especializados. Existe un AST limitado para expresiones y motores para funciones, reglas, consultas, procesos, eventos y ciclo de vida de entidades. Los payloads no se compilan a código ejecutable general; el IR de `Compiler` es un envoltorio/registro de validación.
4. Hay publicación mediante snapshots inmutables con digest, activación por ambiente, permisos y rollback por cambio de binding. Esto aporta una frontera verificable entre borradores y versión ejecutada.
5. La interfaz MCP entrante permite descubrir/leer definiciones, validar y proponer cambios pendientes. No ejecuta procesos, no expone registros operativos en ese MCP y no permite que un agente publique libremente. En sentido separado, RunDef descubre catálogos MCP remotos y puede invocar herramientas bajo aprobaciones y controles.
6. Hay mecanismos de IA, propuestas, agentes/experimentos, construcción de bundles y mejora gobernada. No prueban una autoevolución general ni la modificación autónoma del motor.
7. La semántica total, completitud de Turing, confluencia, equivalencia de aplicaciones y seguridad formal no están establecidas.

**Definición científica provisional:** RunDef puede describirse como una plataforma de ejecución configurada por modelos heterogéneos versionados, interpretados por un conjunto de motores de dominio y conectados a capacidades de host explícitas, con mecanismos de introspección parcial y cambios gobernados. Esta definición es más precisa que “todo es una definición” y no presupone novedad.

## Evidencia y método

Se inspeccionaron documentos, definiciones de ejemplo, migraciones, clases centrales, rutas, catálogos, configuración sin volcar secretos y nombres/contenido de pruebas. Las pruebas existentes se citan como evidencia de cobertura prevista, pero **no fueron ejecutadas**. No se inspeccionó información transaccional real ni se determinó qué migraciones están aplicadas en una base activa.

Referencias principales del código: `src/Knowledge/{DefinitionReader,DefinitionRepository,DefinitionSnapshot,Compiler,ReleaseService,AuthoringService}.php`; `src/Runtime/RuntimeFactory.php`, `ExecutionContext.php`, `Engine/*.php`, `Registry/*.php`, `Audit/AuditLogger.php`, `Durable/*`; `src/AI/*`; `src/MCP/*`; `database/migrations/001_initial.sql` y `006`–`016`; `index.php`; `public/assets/js/app.js`; `tests/`.

## Origen y propósito recuperable

El README y los documentos de arquitectura presentan RunDef como entorno para construir aplicaciones mediante definiciones en vez de codificar cada aplicación desde cero. El repositorio muestra una plataforma empresarial generalista y una aplicación de demostración con clientes, productos, pedidos, reglas y vistas. El historial disponible parte de una publicación inicial y posteriores cambios de asistencia de IA/MCP; no permite reconstruir por sí solo toda la motivación histórica ni atribuir prioridad científica.

La unidad configurable es una **definición tipada**, identificada por aplicación, namespace, código y tipo; su payload JSON tiene forma específica al tipo. La aplicación es un conjunto de definiciones más configuración/identidad de aplicación y datos de ejecución. El motor y capacidades son código PHP, infraestructura SQL, autorizaciones y configuración de host.

Una persona autora necesita conocer el dominio, los esquemas y los contratos de nodos/pasos/componentes soportados. Un agente requiere además permisos, catálogo semántico suficientemente detallado, referencias completas y reglas de aprobación. La superficie actual ayuda parcialmente; no da un modelo exhaustivo del código ni del estado operativo.

## Inventario del metamodelo

`Compiler` enumera: `ENTITY`, `FUNCTION`, `RULE`, `QUERY`, `PROCESS`, `EVENT`, `VIEW`, `METRIC`, `VISUALIZATION`, `DASHBOARD`, `CONNECTOR`, `TRANSFORMATION`, `CONTRACT`, `API_ENDPOINT`, `AUTH_PROFILE`, `ROLE`, `PERMISSION`, `THEME`, `SKIN`, `CAPABILITY`, `TEST`, `LLM_MODEL`, `AGENT`, `SKILL`, `EXPERIMENT`, `MCP_SERVER`, `MCP_TOOL`.

Admite atributos como `STRING`, `INTEGER`, `DECIMAL`, `MONEY`, `BOOLEAN`, `DATE`, `DATETIME`, `ENUM`, `ENTITYREFERENCE`, `COLLECTION`, `JSON`, `OBJECT`. Las implementaciones no tienen profundidad uniforme. `CAPABILITY` como definición no registra un callable nuevo. `extends` se valida con restricciones, pero no se observó resolución/merge de herencia en runtime.

El catálogo completo está en [02_CAPABILITY_CATALOG.json](#2-catálogo-de-capacidades-json); el análisis de estructuras y niveles, en [03_DEFINITION_METAMODEL.md](#3-metamodelo-de-definiciones).

### Persistencia

Las migraciones iniciales modelan aplicaciones, definiciones, versiones y dependencias. Payloads permanecen JSON; datos operativos usan tablas convencionales `objects`, `object_values`, `object_relations`; ejecución utiliza trazas e instancias/checkpoints. Más migraciones agregan integraciones, solicitudes, releases, efectos durables, presupuestos, builds, catálogos MCP, artefactos, mejoras, tenants y documentos de investigación. Por tanto las definiciones gobiernan parte de la configuración, no todos los hechos ni todo estado del sistema.

El repositorio mutable resuelve definiciones desde almacenamiento de autoría. `DefinitionSnapshot` representa una colección inmutable y obtiene digest; `RuntimeFactory` usa el snapshot activo en modo release o el repositorio mutable en modo compatibilidad. El lookup por referencia corta en el repositorio mutable puede ser ambiguo entre namespaces; el snapshot rechaza duplicados/ambigüedad. Las dependencias detectadas por el repositorio corresponden a claves reconocidas, no a un análisis completo arbitrario de JSON.

## Capacidades y estado

La clasificación debe leerse como estado del código observado, no como certificación de producción:

| Área | Estado sustentado | Evidencia y límite |
|---|---|---|
| Definiciones, aplicaciones, entidades y atributos | IMPLEMENTADA; cobertura desigual | Repositorio/compiler/data engine y migración 001. Guardar un draft no equivale a validar. |
| Validación y publicación | IMPLEMENTADA | `AuthoringService`, `Compiler`, `DefinitionContractValidator`, `ReleaseService`; rutas distintas aplican checks distintos. |
| Snapshot/versionado por ambiente | IMPLEMENTADA; tests existentes | `DefinitionSnapshot`, `ReleaseService`, migración 006 y `definition_snapshot_test.php`, `release_runtime_test.php`; no ejecutados aquí. |
| Expresiones/funciones/reglas/consultas/procesos/eventos | IMPLEMENTADAS en subconjuntos definidos | Motores PHP separados; catálogos y límites. No hay semántica uniforme para todos los 27 tipos. |
| Persistencia EAV tipada y relaciones | IMPLEMENTADA | `DataEngine`, tablas `objects/object_values/object_relations`; límites de tipos y conversiones deben documentarse. |
| Vistas/componentes web | IMPLEMENTADA, cobertura de componentes desigual | Catálogo PHP y JS. Un componente declarado sin renderer/handler puede no funcionar; hay componentes de dominio. |
| Seguridad/permisos/tenants | IMPLEMENTADA parcialmente según configuración | `Auth`, autorización de runtime, tenant access y migración 014; el aislamiento depende de configuración y estado migratorio. No es certificación de seguridad. |
| Integraciones HTTP/conectores | IMPLEMENTADA con controles | `src/Integration`, gateway/worker, vault y tests; no se ejecutaron pruebas ni proveedores vivos. |
| MCP servidor de RunDef | IMPLEMENTADO para catálogo, lectura, validación y propuestas | `AgentMcpServer`, `AgentApiService`; no prompts, publicación directa, CRUD operativo general o extensión del motor. |
| Cliente MCP saliente | IMPLEMENTADO en flujos gobernados | Descubrimiento, revisión de catálogo y herramienta con aprobación. No implementa lectura de resources ni get de prompts; esquema JSON es subset. |
| Asistente IA | IMPLEMENTADO como asistencia condicionada a proveedor/permisos | `AssistantService`; consulta datos en flujos autorizados y prepara propuestas. El modelo externo no es semántica determinista del motor. |
| Agentes, skills, experimentos | IMPLEMENTACIÓN PARCIAL/EXPERIMENTAL | Tipos, runtimes y pruebas existen; sandbox/proveedor/configuración y workflows humanos condicionan su uso. No equivale a agente general autónomo. |
| Construcción de aplicación por IA | IMPLEMENTADA como pipeline restringido y aprobado, no universal | `AI/Build`, snapshots, evidence digests, tests; requiere políticas, bundle acotado y revisión humana. |
| Observación/mejora | IMPLEMENTADA de forma gobernada | `ImprovementService` evalúa suites definidas y vincula build; no aplica cambios por sí solo. |
| PDF/documentos de investigación | IMPLEMENTADA para caso específico | `Runtime/Mathematics/MathPaperService`; no prueba generación general PDF/Excel como capacidad declarativa universal. |
| Extensión por terceros sin cambios de host | NO SOPORTADA por evidencia inspeccionada | Registros de handlers/capacidades son PHP; no se acreditó un plugin loader genérico seguro. |
| Verificación formal general de aplicaciones | NO SOPORTADA | No se observó verificador semántico completo ni prueba de propiedades generales. |

Los contratos de parámetros, dependencias y MCP para cada capacidad se encuentran estructurados en JSON. Estado “IMPLEMENTADA” significa que hay código identificable; funcionalidad end-to-end queda “sin verificación funcional independiente” mientras las pruebas no se ejecuten en entorno aislado.

## Ejecución: definición a comportamiento

En una solicitud típica, `RuntimeFactory` selecciona aplicación, ambiente, identidad/tenant y reader (repositorio mutable o release snapshot); construye motores y servicios. Un motor recibe referencia tipada, consulta `DefinitionReader`, aplica permiso, crea o amplía `ExecutionContext` y evalúa payload con handlers PHP. Los motores pueden llamar a otros motores, a persistencia, conectores o procesos durable. Se registran trazas en los caminos envueltos por `AuditLogger`; los procesos durables añaden checkpoints, leases y efectos.

Secuencia conceptual:

```text
request/event → app + environment + release binding → DefinitionReader
→ permission/context → engine especializado → handlers/other engines
→ host effect (DB / connector / queued effect) → trace/result/error
```

No se observa generación de PHP a partir de cada app definition. `Compiler::compile` valida y conserva un IR tipo envoltorio con metadatos/payload; runtime ejecuta el payload mediante motores. El proceso en memoria y el runtime durable son rutas distintas. El `WHILE` sincrónico requiere `max_iterations` entre 1 y 1000; los motores limitan profundidad/pasos. Esto acota ciertos runs, pero no prueba terminación para toda interacción externa ni para el host.

### Efectos y consistencia

Escrituras EAV se hacen en transacciones locales, con `object_version` para conflictos optimistas. Lifecycle hooks BEFORE/AFTER pueden ejecutar reglas/procesos; efectos posteriores al commit no son la misma transacción que el cambio de datos. Procesos durables registran efectos con fences/leases. MCP remoto maneja incertidumbre después de un envío y evita reintento ciego. No se encontró garantía general de atomicidad entre varios recursos, ni reserva multi-recurso; el propio asistente documenta esta limitación en una orientación de dominio.

## Reglas y decisiones

`RULE` tiene `when`, `then`, `else`; el árbol de condición pasa al `ExpressionEngine`. AND/OR/NOT, comparación, aritmética, condición, referencia y llamadas tienen nodos registrados. La regla devuelve resultado, condición y explicación mínima (`node`, `value`). No se encontró un motor genérico con agenda, prioridades, resolución de conflictos, semántica temporal o optimización. Puede invocar otra regla por expresión, con detección de recursión.

Distinciones:

- Restricción de integridad: validación de atributos, contratos/permisos, checks del release; no es siempre una regla de negocio.
- Regla de comportamiento: evaluación `when/then/else`.
- Estrategia: composición de procesos/reglas; no hay marco universal de estrategia probado.
- Objetivo/utilidad: no se halló función de utilidad común a las definiciones empresariales.
- Optimización: build/improvement permiten proponer revisión de bundles mediante suite; no constituyen optimizador general.

IA puede producir una propuesta de regla y validar payload, pero la ejecución corriente de regla es determinista condicionada al contexto, definición y capacidades invocadas. Cuando hay proveedor, conector u otra fuente variable, la operación circundante deja de ser determinista en general.

## MCP e IA

La explicación detallada de ambos sentidos de MCP está en [04_MCP_INTROSPECTION.md](#4-mcp-e-introspección).

El servidor de RunDef expone catálogo/resumen, definición, validar y proponer. Las propuestas se someten a revisión; aprobar puede producir `APPROVED_DRAFT`, no activar release. No expone todos los datos, trazas, resultado de cada ejecución o todos los motivos de autorización. Los tipos MCP que acepta el catálogo de compilación son más amplios que la whitelist del API de propuestas.

Como cliente MCP, RunDef descubre metadata de tools/resources/templates/prompts, persiste digest y requiere review del catálogo. La invocación remota de tool es un paso de efecto sujeto a permiso/aprobación exacta, schema subset y política de red. La enumeración de resources/prompts no equivale a leerlos.

`AssistantService` arma contexto limitado, orientaciones, operaciones permitidas por rol y, si corresponde, consulta solo lectura; el proveedor puede ser modelo/API o Codex CLI. El servicio valida la forma de respuestas/propuestas. El asistente recomienda cambios; no es correcto afirmar que modifica silenciosamente la aplicación. No se verificó que las respuestas del modelo sean correctas en general.

## Casos de estudio observados

El archivo `app/definitions/demo.json` contiene 15 definiciones: entidades `cliente`, `producto`, `pedido`; función `credito_disponible`; reglas `puede_aprobar_pedido`, `autorizacion_avanzada_pedidos`; consulta `pedidos_por_estado`; proceso `aprobar_pedido`; métrica y visualización de pedidos; vistas de clientes, productos, pedidos y dashboard; tema base.

### A. Aprobar pedido

Cadena demostrativa de datos → consulta/regla → proceso → estado:

```text
pedido (ENTITY) → puede_aprobar_pedido (RULE)
→ aprobar_pedido (PROCESS) → pedido actualizado
```

El catálogo de definiciones y tests de `runtime_test.php` sustentan la presencia de estos patrones. La ejecución no fue repetida en este estudio. La existencia del enlace exacto de cada referencia debe contrastarse con el payload de demo antes de usar este fragmento como narración de salida funcional.

### B. Dashboard

`pedidos_por_estado` alimenta métrica/visualización y la vista dashboard. Esto muestra composición de definiciones de consulta y UI, no un lenguaje universal de reportes ni una garantía sobre volumen de datos.

### C. Datos

Una definición ENTITY lista atributos tipados; `DataEngine` valida required/enum/length, persiste valores tipados y aplica control de versión. Los datos existentes son filas operativas, no nuevas definiciones.

### D. Actualización propuesta por IA

El asistente inspecciona catálogo/contexto disponible, genera cambio completo, valida referencia/tipo/payload y presenta diff. Escritura depende de autorización y confirmación. Solicitudes de capacidades se registran como petición para revisión; aprobarlas no instala código.

### E. Herramienta MCP remota

Host configura endpoint y credencial; catálogo remoto se descubre y se aprueba por digest; MCP_TOOL liga herramienta; proceso durable o agente llega a una llamada, valida schema y obtiene aprobación humana antes del efecto. Un timeout post-envío puede terminar como resultado desconocido, sin reenviar automáticamente.

Más detalle y cinco recorridos en [05_EXECUTION_CASE_STUDIES.md](#5-casos-de-ejecución).

## Requerimientos, bugs y soporte

Las definiciones pueden servir para inspección estática: pantalla → acción → proceso/regla/consulta → entidad/capacidad. MCP y asistente exponen parte de ese contexto. Esto permite análisis funcional asistido, propuesta de cambios y algunos controles de referencia/tipo.

El diagnóstico causal general no está demostrado. Para separar fallos se necesita correlacionar: versión/digest, identity/permisos, datos, trace/checkpoint, logs de integración y resultado de proveedor. La explicación de RuleEngine es parcial; una traza completa y reproducible necesita que cada paso y efecto retenga entradas saneadas, versión exacta y decisiones. Secretos deben excluirse.

Preguntas de uso sobre campos y flujo se pueden responder a partir de definiciones si el catálogo expone todos los componentes relacionados. Preguntas sobre “qué registro ocurrió” requieren consulta de datos; la API MCP entrante no la ofrece, aunque el asistente interno sí puede consultar bajo permisos.

La documentación funcional generada puede describir la configuración versionada, pero debe etiquetar ambiente/release y señalar puntos externos que no se derivan de definiciones. Una definición no siempre es fuente única de verdad para capacidades PHP, configuración del host o proveedores.

## Pruebas y verificación

Hay tests para runtime, snapshots/releases, permisos, aislamiento de tenants, procesos durables, MCP discovery/calls/artifacts, builds, improvements, experiments, skills, API de agentes y proveedores. Su existencia prueba que fueron previstos como escenarios; en esta auditoría no se corrieron, así que no se califican como verificación actual. Parte de las suites son live acceptance o requieren proveedores y recursos externos.

Son candidatos a comprobación automatizable: referencias por tipo, claves de payload, componentes registrados, grafo de dependencias/ciclos, política de permisos, invariantes de transición y digest de snapshots. Conflictos semánticos generales, equivalencia de dos aplicaciones o terminación general no se resuelven solo con validación de esquema.

## Evolución y autorrepresentación

- **Primer orden:** editar definiciones dentro de los tipos/nodos/componentes disponibles. Está implementado con autoría, proposals, drafts y publicación gobernada.
- **Segundo orden:** añadir capacidad del runtime. Requiere registrar handler/código/configuración host; el payload `CAPABILITY` no basta. Existe solicitud administrativa, no instalación automática.
- **Meta-nivel:** cambiar cómo se validan/interpretan definiciones. No se encontró una definición capaz de modificar o sustituir el compiler/motores de forma segura y general.

Las herramientas Studio, tablas, APIs, autenticación y motores continúan siendo código convencional, por lo que la autorrepresentación es parcial.

## Propiedades computacionales preliminares

Formalización y estados completos en [06_MATHEMATICAL_FOUNDATIONS.md](#6-fundamentos-matemáticos).

| Propiedad | Dictamen preliminar |
|---|---|
| Interpretabilidad | Sí para subconjuntos específicos y con reader/capability disponibles. |
| Determinismo | Condicional: motores puros para entradas/definiciones fijas; efectos externos y proveedores pueden variar. |
| Composición | Parcial y tipada por motor/catálogos; referencias son heterogéneas. |
| Versionado reproducible | Release snapshot y digest ayudan; configuración host/servicios externos deben fijarse por separado. |
| Terminación | Límites de pasos/iteraciones en algunos motores; no es prueba semántica global. |
| Compleción/Turing | PENDIENTE. WHILE y expresiones no bastan para afirmar una simulación universal; límites imponen además cuotas. |
| Introspección | Parcial: catálogo, definiciones y algunos contratos; no source/runtime completo. |
| Evolución autónoma | No demostrada. Propuestas y builds son gobernados por permisos/revisión. |
| Equivalencia funcional | No se halló método general. |
| Integridad/seguridad formal | No establecida por inspección estática ni tests existentes. |

## Antecedentes y novedad

La premisa general de modelos que describen sistemas y se usan para generar/ejecutar aplicaciones tiene antecedentes sustanciales en MDA/MDE. Los modelos conectados al sistema en ejecución y adaptación se estudian como *models at runtime*. EUREMA propone modelos ejecutables de runtime megamodels e intérprete para lógica de adaptación. Reflection/MOP trata inspección/modificación de estructura computacional. DMN formaliza decisiones/reglas y está diseñado para convivir con BPMN/CMMN. MAPE-K ofrece un ciclo de gestión autoadaptativa. Low-code/no-code es categoría industrial amplia, no una semántica única.

La posible contribución no debe formularse como “inventar aplicaciones definibles”. Debe probarse con comparación exacta qué integración (por ejemplo, un grafo de definiciones que une datos, UI, procesos, permisos, artefactos de IA y releases) resulta distinta y cuáles propiedades medibles aporta. Referencias enlazadas y estado de verificación: [07_STATE_OF_THE_ART.md](#7-estado-del-arte).

## Límites, riesgos y apertura

Límites observados: payloads heterogéneos, validación no uniforme, resolución de referencias variable, necesidad de código para capacidades, semántica de datos/configuración repartida, limites de consulta en memoria, UI con componentes host, dependencia del proveedor de IA, límites de transacción entre efectos, y visión MCP parcial.

Una especificación abierta interoperable necesitaría fijar: esquema/metamodelo, semántica operacional, sistema de tipos y referencias, efectos/permisos, versionado/digest, errores y límites, reglas de migración, protocolo de capacidades y conformance tests. Los payloads actuales no bastan para garantizar portabilidad entre motores. No se inspeccionó aquí licencia ni se recomienda cambiarla.

## Respuestas a las preguntas fundamentales

1. **¿Qué es?** Plataforma configurable de runtime con definiciones de aplicación, motores especializados, persistencia e integraciones.
2. **¿Lenguaje/intérprete/framework?** Combinación: catálogo/metamodelo parcial, intérpretes de dominio, backend PHP, UI y servicios.
3. **Unidad computacional?** Definición tipada ejecutada por motor/handler, dentro de contexto y permisos.
4. **“Todo definición”?** Aspiración para configuración, no literal sobre implementación y estado operativo.
5. **Definición vs capacidad?** Payload/configuración versus operación executable del host; `CAPABILITY` metadata no instala callable.
6. **Aplicación vs programa?** Conjunto de definiciones y recursos de una app ejecutado por host runtime; no es autosuficiente ni portable por sí solo.
7. **Qué comprende IA?** El contexto/catálogos/defs autorizados que se le entregan, no el sistema completo.
8. **Qué puede modificar?** Proponer ciertos tipos y, según canal/permisos, preparar cambios de registros; revisión/publicación humana persiste.
9. **Cómo sabe qué falta?** Contrasta necesidad contra catálogos/contratos disponibles; inferencia acotada, no prueba de ausencia global.
10. **Cómo ampliar motor?** Código PHP, registro/configuración, seguridad, tests y despliegue; el flujo de solicitud no lo instala.
11. **Propiedades matemáticas?** Snapshot con digest, tipado parcial, límites operacionales y contratos locales son formalizables; no se probó propiedad global no trivial.
12. **Qué no se garantiza?** Turing, terminación general, confluencia, equivalencia, corrección global, determinismo externo, seguridad formal.
13. **Qué no se representa hoy?** Lo no cubierto por payloads/handlers, capacidades no implementadas o semánticas que requieren host code; no hay enumeración exhaustiva de aplicaciones imposibles.
14. **Límites teoría vs implementación?** Metamodelo y handlers insuficientes son implementación; complejidad/decidibilidad de propiedades universales son límites del modelo que deben formalizarse antes de clasificar.
15. **Aporte posible?** Integración semántica y ciclo gobernado de inspección/propuesta/snapshot, si se compara con antecedentes y mide propiedades.
16. **Riesgo de prioridad?** MDA/MDE, models-at-runtime, EUREMA, MOP, DMN/BPMN, MAPE-K y plataformas low-code son antecedentes cercanos.
17. **Siguiente investigación?** Definir el metamodelo ejecutable mínimo, sus interfaces de efecto, versionado, dependencias y semántica; verificar equivalencia entre modelo y traza real.
18. **Definición científica?** Plataforma de aplicaciones configurada por modelos tipados versionados, ejecutados por intérpretes de dominio y capacidades host bajo políticas y releases verificables; introspección y evolución son parciales y gobernadas.

## Estado de la auditoría

Este informe es una investigación arquitectónica, no paper revisado ni prueba de propiedades generales. La lectura del código fue estática; hay cambios locales no consolidados. Sin pruebas ejecutadas, deployment auditado o acceso a bases, no se certifica funcionamiento funcional en producción.

Su versión navegable se distribuye como `.md.txt` en `public/research/rundef_foundations/`; consulte [RUNDEF_RESEARCH_CONTEXT.md.txt](../../../public/research/rundef_foundations/RUNDEF_RESEARCH_CONTEXT.md.txt).

---

## 2. Catálogo de capacidades (JSON)

```json
{
  "title": "RunDef capability catalog",
  "audit_date": "2026-12-08",
  "scope": "Static inspection of local working tree; tests were not run. IMPLEMENTED means code was found, not production verification.",
  "evidence_root": "repository relative paths",
  "capabilities": [
    {
      "id": "application_management",
      "purpose": "Create/read/update/delete application containers and configuration",
      "status": "IMPLEMENTED_WITHOUT_FUNCTIONAL_VERIFICATION",
      "representation": "SQL application records and services",
      "inputs": [
        "application metadata",
        "actor/permissions"
      ],
      "outputs": [
        "application record"
      ],
      "dependencies": [
        "Database",
        "Auth"
      ],
      "constraints": [
        "deletion checks pending durable effects in newer code"
      ],
      "execution": "ApplicationRepository and HTTP routes",
      "composition": [
        "definitions",
        "releases",
        "tenants"
      ],
      "mcp_discovery": "Application identifier appears in scoped agent catalog; not general app administration",
      "mcp_configuration": "NOT_SUPPORTED via agent MCP",
      "example": "demo application",
      "evidence": [
        "src/Knowledge/ApplicationRepository.php",
        "database/migrations/001_initial.sql"
      ]
    },
    {
      "id": "typed_definitions",
      "purpose": "Store typed application definitions and payloads",
      "status": "IMPLEMENTED_WITHOUT_FUNCTIONAL_VERIFICATION",
      "representation": "application/namespace/code/type/name/status/version plus JSON payload",
      "inputs": [
        "definition envelope",
        "payload"
      ],
      "outputs": [
        "definition record"
      ],
      "dependencies": [
        "DefinitionReader",
        "DefinitionRepository",
        "Compiler"
      ],
      "constraints": [
        "saving a draft does not necessarily validate it; schema coverage differs by type"
      ],
      "execution": "DefinitionRepository / AuthoringService",
      "composition": [
        "typed references among definitions"
      ],
      "mcp_discovery": "catalog/get definition for permitted app",
      "mcp_configuration": "validated proposals for allowlisted types; approval required",
      "example": "demo.pedido ENTITY",
      "evidence": [
        "src/Knowledge/DefinitionReader.php",
        "src/Knowledge/DefinitionRepository.php",
        "src/Knowledge/Compiler.php",
        "database/migrations/001_initial.sql"
      ]
    },
    {
      "id": "entity_schema",
      "purpose": "Describe entity attributes, types, relations and lifecycle behavior",
      "status": "IMPLEMENTED_PARTIALLY",
      "representation": "ENTITY payload with attributes/relations/behaviors",
      "inputs": [
        "entity definition",
        "typed values"
      ],
      "outputs": [
        "validated entity instance"
      ],
      "dependencies": [
        "Compiler",
        "DataEngine",
        "EntityLifecycleEngine"
      ],
      "constraints": [
        "fixed supported type conversions; validation is not a general dependent type system"
      ],
      "execution": "DataEngine CRUD",
      "composition": [
        "views",
        "queries",
        "rules",
        "processes"
      ],
      "mcp_discovery": "Definitions/catalog only",
      "mcp_configuration": "ENTITY proposals allowed on supported agent channel",
      "example": "cliente, producto, pedido",
      "evidence": [
        "src/Knowledge/Compiler.php",
        "src/Runtime/Engine/DataEngine.php",
        "src/Runtime/Engine/EntityLifecycleEngine.php"
      ]
    },
    {
      "id": "business_data_eav",
      "purpose": "Persist operational records separately from definitions",
      "status": "IMPLEMENTED_WITHOUT_FUNCTIONAL_VERIFICATION",
      "representation": "objects + typed object_values + object_relations",
      "inputs": [
        "ENTITY ref",
        "data/context"
      ],
      "outputs": [
        "record/list"
      ],
      "dependencies": [
        "Database",
        "tenant",
        "runtime permissions"
      ],
      "constraints": [
        "list capped; optimistic object version; tenant scope"
      ],
      "execution": "DataEngine transaction and typed hydration",
      "composition": [
        "events",
        "lifecycle",
        "query",
        "process"
      ],
      "mcp_discovery": "Not exposed by inbound agent MCP",
      "mcp_configuration": "Assistant read-only lookup may be available under permission; agent API cannot CRUD",
      "example": "create/update Pedido",
      "evidence": [
        "src/Runtime/Engine/DataEngine.php",
        "database/migrations/001_initial.sql"
      ]
    },
    {
      "id": "expression_ast",
      "purpose": "Evaluate a bounded expression tree",
      "status": "IMPLEMENTED_WITHOUT_FUNCTIONAL_VERIFICATION",
      "representation": "JSON AST with typed nodes",
      "inputs": [
        "AST",
        "ExecutionContext"
      ],
      "outputs": [
        "scalar/array/error"
      ],
      "dependencies": [
        "registered PHP handlers",
        "context"
      ],
      "constraints": [
        "known node catalog, depth/step budget; calls may reach other engines"
      ],
      "execution": "ExpressionEngine interpreter",
      "composition": [
        "functions",
        "rules",
        "queries",
        "process steps"
      ],
      "mcp_discovery": "Expression node catalog exposed in agent runtime catalog",
      "mcp_configuration": "Proposals validated against supported nodes indirectly",
      "example": "comparison/logical condition",
      "evidence": [
        "src/Runtime/Engine/ExpressionEngine.php",
        "src/AI/AgentApiService.php"
      ]
    },
    {
      "id": "functions",
      "purpose": "Reusable named computations",
      "status": "IMPLEMENTED_WITHOUT_FUNCTIONAL_VERIFICATION",
      "representation": "FUNCTION payload expression/body",
      "inputs": [
        "arguments",
        "context"
      ],
      "outputs": [
        "value"
      ],
      "dependencies": [
        "ExpressionEngine",
        "permissions"
      ],
      "constraints": [
        "recursion detection; bounded expression execution"
      ],
      "execution": "FunctionEngine",
      "composition": [
        "expressions",
        "rules",
        "processes"
      ],
      "mcp_discovery": "Definition catalog and type metadata",
      "mcp_configuration": "FUNCTION proposal allowed",
      "example": "credito_disponible",
      "evidence": [
        "src/Runtime/Engine/FunctionEngine.php",
        "app/definitions/demo.json"
      ]
    },
    {
      "id": "business_rules",
      "purpose": "Evaluate conditional business behavior",
      "status": "IMPLEMENTED_PARTIALLY",
      "representation": "RULE.when / then / else expression trees",
      "inputs": [
        "arguments",
        "context"
      ],
      "outputs": [
        "result, condition, minimal explanation"
      ],
      "dependencies": [
        "ExpressionEngine",
        "DefinitionReader",
        "permission"
      ],
      "constraints": [
        "no universal priority/conflict agenda; explanation is not causal trace"
      ],
      "execution": "RuleEngine",
      "composition": [
        "processes",
        "functions",
        "expressions"
      ],
      "mcp_discovery": "Definitions and runtime catalogs",
      "mcp_configuration": "RULE proposals allowed",
      "example": "puede_aprobar_pedido",
      "evidence": [
        "src/Runtime/Engine/RuleEngine.php",
        "app/definitions/demo.json"
      ]
    },
    {
      "id": "query_engine",
      "purpose": "Filter, sort and aggregate entity records",
      "status": "IMPLEMENTED_PARTIALLY",
      "representation": "QUERY payload referring to source ENTITY and optional filter/sort/group/measures",
      "inputs": [
        "query ref",
        "parameters/context"
      ],
      "outputs": [
        "rows or aggregate rows"
      ],
      "dependencies": [
        "DataEngine",
        "ExpressionEngine"
      ],
      "constraints": [
        "bounded fetch; filtering/aggregation in memory; measures COUNT/SUM/AVG/MIN/MAX"
      ],
      "execution": "QueryEngine",
      "composition": [
        "views",
        "metrics",
        "processes"
      ],
      "mcp_discovery": "Definitions and process query steps; not operational data in agent MCP",
      "mcp_configuration": "QUERY proposals allowed",
      "example": "pedidos_por_estado",
      "evidence": [
        "src/Runtime/Engine/QueryEngine.php",
        "app/definitions/demo.json"
      ]
    },
    {
      "id": "process_runtime_sync",
      "purpose": "Run declared application steps",
      "status": "IMPLEMENTED_PARTIALLY",
      "representation": "PROCESS steps with nested branches/loops",
      "inputs": [
        "process ref",
        "input map/context"
      ],
      "outputs": [
        "result, variables, history"
      ],
      "dependencies": [
        "expressions/rules/queries/data/events/connectors"
      ],
      "constraints": [
        "step budget; WHILE max 1..1000; DURABLE process cannot run through sync method"
      ],
      "execution": "ProcessEngine interpreter",
      "composition": [
        "engines and handlers"
      ],
      "mcp_discovery": "Step catalog may be returned; MCP does not invoke processes",
      "mcp_configuration": "PROCESS proposal allowed subject to schema/references",
      "example": "aprobar_pedido",
      "evidence": [
        "src/Runtime/Engine/ProcessEngine.php",
        "src/Knowledge/DefinitionContractValidator.php"
      ]
    },
    {
      "id": "process_runtime_durable",
      "purpose": "Checkpointed process execution with durable effects",
      "status": "IMPLEMENTED_WITHOUT_FUNCTIONAL_VERIFICATION",
      "representation": "process instances/checkpoints/effects/leases",
      "inputs": [
        "process definition",
        "runtime context"
      ],
      "outputs": [
        "run status, checkpoints, effect results"
      ],
      "dependencies": [
        "database migrations 007/008",
        "worker and policy"
      ],
      "constraints": [
        "durability does not create distributed atomicity; uncertain external outcome handled explicitly"
      ],
      "execution": "Runtime/Durable process machine/runner/worker",
      "composition": [
        "connectors",
        "MCP tools",
        "experiments",
        "data"
      ],
      "mcp_discovery": "Not generally exposed as callable inbound MCP",
      "mcp_configuration": "Definitions can describe eligible durable process steps",
      "example": "durable process with MCP_CALL",
      "evidence": [
        "src/Runtime/Durable",
        "database/migrations/007_process_checkpoints.sql",
        "database/migrations/008_durable_operations.sql",
        "tests/durable_process_test.php"
      ]
    },
    {
      "id": "event_dispatch",
      "purpose": "Dispatch named events to configured handlers",
      "status": "IMPLEMENTED_PARTIALLY",
      "representation": "EVENT definition plus handler refs",
      "inputs": [
        "event name/payload/context"
      ],
      "outputs": [
        "handler results"
      ],
      "dependencies": [
        "EventEngine",
        "ProcessEngine"
      ],
      "constraints": [
        "dispatch semantics and registration are specific; no global event bus semantics proven"
      ],
      "execution": "EventEngine",
      "composition": [
        "processes",
        "lifecycle",
        "integration gateway"
      ],
      "mcp_discovery": "Definition catalog",
      "mcp_configuration": "EVENT proposals allowed",
      "example": "emit event from process step",
      "evidence": [
        "src/Runtime/Engine/EventEngine.php",
        "src/Runtime/Engine/ProcessEngine.php"
      ]
    },
    {
      "id": "entity_lifecycle",
      "purpose": "Run configured behaviors around entity writes",
      "status": "IMPLEMENTED_PARTIALLY",
      "representation": "ENTITY behavior hooks",
      "inputs": [
        "before/after event, old/new record, changed fields"
      ],
      "outputs": [
        "continue/reject and resulting state"
      ],
      "dependencies": [
        "DataEngine",
        "rules/processes"
      ],
      "constraints": [
        "AFTER hooks are not necessarily atomic with original transaction"
      ],
      "execution": "EntityLifecycleEngine",
      "composition": [
        "entity persistence",
        "rules",
        "processes"
      ],
      "mcp_discovery": "Entity definition only",
      "mcp_configuration": "Within ENTITY proposal where schema permits",
      "example": "BEFORE_UPDATE validation",
      "evidence": [
        "src/Runtime/Engine/EntityLifecycleEngine.php",
        "src/Runtime/Engine/DataEngine.php"
      ]
    },
    {
      "id": "views_and_components",
      "purpose": "Declare screens/layout/components/actions",
      "status": "IMPLEMENTED_PARTIALLY",
      "representation": "VIEW payload and PHP component catalog plus JS renderers",
      "inputs": [
        "view definition/context/data"
      ],
      "outputs": [
        "web UI"
      ],
      "dependencies": [
        "ViewComponentCatalog",
        "public/assets/js/app.js",
        "runtime endpoints"
      ],
      "constraints": [
        "declared catalog is not proof all render contexts work; domain components exist"
      ],
      "execution": "browser UI plus server-side definition endpoints",
      "composition": [
        "entities",
        "queries",
        "processes",
        "rules"
      ],
      "mcp_discovery": "view component types/contracts in agent catalog",
      "mcp_configuration": "VIEW proposals supported; only registered types should be used",
      "example": "clientes/products/dashboard views",
      "evidence": [
        "src/Runtime/Registry/ViewComponentCatalog.php",
        "public/assets/js/app.js",
        "app/definitions/demo.json"
      ]
    },
    {
      "id": "metrics_visualizations",
      "purpose": "Represent metrics and visual summaries",
      "status": "IMPLEMENTED_PARTIALLY",
      "representation": "METRIC/VISUALIZATION/DASHBOARD definitions",
      "inputs": [
        "query/result/context"
      ],
      "outputs": [
        "metric/visual UI"
      ],
      "dependencies": [
        "QueryEngine",
        "view components"
      ],
      "constraints": [
        "coverage limited to implemented renderer/contract"
      ],
      "execution": "runtime + frontend",
      "composition": [
        "QUERY",
        "VIEW"
      ],
      "mcp_discovery": "Definition metadata",
      "mcp_configuration": "Proposal subset includes these types",
      "example": "pedidos_estado_chart",
      "evidence": [
        "app/definitions/demo.json",
        "src/Knowledge/Compiler.php",
        "src/Runtime/Registry/ViewComponentCatalog.php"
      ]
    },
    {
      "id": "authorization",
      "purpose": "Enforce actor/application/resource permissions",
      "status": "IMPLEMENTED_WITHOUT_FUNCTIONAL_VERIFICATION",
      "representation": "users, roles, permissions, grants and runtime checks",
      "inputs": [
        "actor/context/resource/operation"
      ],
      "outputs": [
        "allow/deny"
      ],
      "dependencies": [
        "Auth",
        "RuntimeAuthorization",
        "database schema"
      ],
      "constraints": [
        "actual guarantee depends on route/method coverage and configuration"
      ],
      "execution": "request/runtime policy checks",
      "composition": [
        "all engines, releases, MCP, data"
      ],
      "mcp_discovery": "Agent identity scopes are explicit; secret not returned",
      "mcp_configuration": "Role/permission edits not agent-proposable via MCP",
      "example": "runtime.data.read",
      "evidence": [
        "src/Core/Security/Auth.php",
        "src/Runtime/RuntimeAuthorization.php",
        "database/migrations/001_initial.sql",
        "tests/authorization_test.php"
      ]
    },
    {
      "id": "tenant_isolation",
      "purpose": "Scope apps/data and access by tenant",
      "status": "IMPLEMENTED_PARTIALLY",
      "representation": "tenant IDs, memberships and access checks",
      "inputs": [
        "tenant, application, user"
      ],
      "outputs": [
        "scoped query/authorization"
      ],
      "dependencies": [
        "TenantAccess",
        "config and migration 014"
      ],
      "constraints": [
        "migration/config state matters; migration defaults do not imply production enablement"
      ],
      "execution": "tenant middleware/repository/data predicates",
      "composition": [
        "apps, records, integrations, agent API"
      ],
      "mcp_discovery": "Scoped to application identity",
      "mcp_configuration": "Host/admin only",
      "example": "tenant-scoped DataEngine query",
      "evidence": [
        "src/Core/Security/TenantAccess.php",
        "database/migrations/014_tenant_isolation.sql",
        "tests/tenant_isolation_test.php"
      ]
    },
    {
      "id": "release_snapshots",
      "purpose": "Pin immutable definition set per environment",
      "status": "IMPLEMENTED_WITHOUT_FUNCTIONAL_VERIFICATION",
      "representation": "DefinitionSnapshot manifest + digest + binding generation",
      "inputs": [
        "definitions,label,environment,actor"
      ],
      "outputs": [
        "release,digest,binding"
      ],
      "dependencies": [
        "Compiler",
        "DefinitionContractValidator",
        "ReleaseService",
        "Auth"
      ],
      "constraints": [
        "reproducibility does not pin all host/provider/environment settings"
      ],
      "execution": "prepare → validate → human activate; rollback by rebinding prior release",
      "composition": [
        "RuntimeFactory",
        "all definition engines"
      ],
      "mcp_discovery": "Release management is excluded from agent MCP",
      "mcp_configuration": "Human/admin routes only",
      "example": "publish and activate snapshot",
      "evidence": [
        "src/Knowledge/DefinitionSnapshot.php",
        "src/Knowledge/ReleaseService.php",
        "database/migrations/006_application_releases.sql",
        "tests/release_runtime_test.php"
      ]
    },
    {
      "id": "audit_traces",
      "purpose": "Record selected execution runs and failures",
      "status": "IMPLEMENTED_PARTIALLY",
      "representation": "execution_traces and process history/checkpoints",
      "inputs": [
        "engine type, definition, input digest/sanitized fields"
      ],
      "outputs": [
        "trace/status/duration/result/error"
      ],
      "dependencies": [
        "AuditLogger",
        "DB"
      ],
      "constraints": [
        "coverage varies; secrets/data sanitation and causal completeness not universal"
      ],
      "execution": "AuditLogger wrapper and durable process records",
      "composition": [
        "engines",
        "support/improvement"
      ],
      "mcp_discovery": "Not exposed as full trace API in MCP",
      "mcp_configuration": "Not applicable",
      "example": "run trace with error status",
      "evidence": [
        "src/Runtime/Audit/AuditLogger.php",
        "database/migrations/001_initial.sql",
        "database/migrations/008_durable_operations.sql"
      ]
    },
    {
      "id": "integration_gateway",
      "purpose": "Accept/process inbound business integration messages",
      "status": "IMPLEMENTED_WITHOUT_FUNCTIONAL_VERIFICATION",
      "representation": "API_ENDPOINT/CONTRACT/TRANSFORMATION/AUTH_PROFILE definitions plus message records",
      "inputs": [
        "HTTP message and credentials"
      ],
      "outputs": [
        "accepted response, queued/processed status"
      ],
      "dependencies": [
        "IntegrationGateway",
        "auth strategies",
        "codecs",
        "worker"
      ],
      "constraints": [
        "config/proxy/secret and deployment affect behavior"
      ],
      "execution": "HTTP route + gateway/worker",
      "composition": [
        "events",
        "processes",
        "entities"
      ],
      "mcp_discovery": "Definition catalog metadata; not route execution",
      "mcp_configuration": "Some integration definition proposals; secrets/endpoints host-managed",
      "example": "receive integration event",
      "evidence": [
        "src/Integration/IntegrationGateway.php",
        "src/Integration/IntegrationWorker.php",
        "docs/02-integraciones-empresariales.md"
      ]
    },
    {
      "id": "outbound_connectors",
      "purpose": "Call external services from runtime",
      "status": "IMPLEMENTED_PARTIALLY",
      "representation": "CONNECTOR definition + secret/config references",
      "inputs": [
        "operation/input/context"
      ],
      "outputs": [
        "decoded response or durable result"
      ],
      "dependencies": [
        "ConnectorEngine",
        "SecretVault",
        "network config",
        "authorization"
      ],
      "constraints": [
        "external side effects, timeout and response uncertainty"
      ],
      "execution": "connector invocation or durable operation",
      "composition": [
        "processes",
        "integration queue"
      ],
      "mcp_discovery": "Metadata may be cataloged; no execution in inbound MCP",
      "mcp_configuration": "Endpoint secret generally host-managed",
      "example": "INVOKE_CONNECTOR process step",
      "evidence": [
        "src/Integration/ConnectorEngine.php",
        "src/Integration/SecretVault.php",
        "docs/02-integraciones-empresariales.md"
      ]
    },
    {
      "id": "secrets_vault",
      "purpose": "Store protected integration/runtime secrets",
      "status": "IMPLEMENTED_WITHOUT_FUNCTIONAL_VERIFICATION",
      "representation": "encrypted vault rows and secret references",
      "inputs": [
        "secret value under privileged setup"
      ],
      "outputs": [
        "runtime-only decrypted credential"
      ],
      "dependencies": [
        "master key config",
        "SecretVault"
      ],
      "constraints": [
        "never expose via definition catalog; key management required"
      ],
      "execution": "host configuration and authorized runtime service",
      "composition": [
        "connectors",
        "MCP",
        "OAuth"
      ],
      "mcp_discovery": "References only, never secret values",
      "mcp_configuration": "No agent secret write",
      "example": "Bearer token secret_ref",
      "evidence": [
        "src/Integration/SecretVault.php",
        "database/migrations/002_integrations.sql"
      ]
    },
    {
      "id": "inbound_agent_api_mcp",
      "purpose": "Let trusted agents inspect/validate/propose definitions",
      "status": "IMPLEMENTED_PARTIALLY",
      "representation": "REST API + stdio JSON-RPC tools/resources",
      "inputs": [
        "scoped integration identity, app, definition reference or proposal"
      ],
      "outputs": [
        "catalog, definition, validation, pending proposal"
      ],
      "dependencies": [
        "AgentApiService",
        "AgentMcpServer",
        "auth/scopes/rate limits"
      ],
      "constraints": [
        "no delete/process execution/release activation/general records; type whitelist narrower than compiler"
      ],
      "execution": "REST routes or stdio MCP server",
      "composition": [
        "assistant and human proposal review"
      ],
      "mcp_discovery": "This is itself the discovery surface",
      "mcp_configuration": "Can propose allowlisted definition types; cannot install host capability",
      "example": "rundef_validate_definition",
      "evidence": [
        "src/MCP/AgentMcpServer.php",
        "src/AI/AgentApiService.php",
        "scripts/mcp-server.php",
        "tests/agent_api_test.php"
      ]
    },
    {
      "id": "outbound_mcp_discovery",
      "purpose": "Discover remote MCP server metadata and preserve reviewed catalog digest",
      "status": "IMPLEMENTED_PARTIALLY",
      "representation": "MCP_SERVER definition plus catalog snapshots/status",
      "inputs": [
        "trusted endpoint key, secret ref, server metadata"
      ],
      "outputs": [
        "remote tools/resources/templates/prompts metadata and digest"
      ],
      "dependencies": [
        "DiscoveryClient",
        "CatalogService",
        "network allowlist",
        "review"
      ],
      "constraints": [
        "discovery does not call tools; no resource read/prompt get; stale digest matters"
      ],
      "execution": "host-controlled discovery and human review",
      "composition": [
        "MCP_TOOL bindings and process execution later"
      ],
      "mcp_discovery": "Remote metadata discovery is the capability",
      "mcp_configuration": "MCP_SERVER not proposal-allowlisted through agent MCP",
      "example": "approve remote catalog digest",
      "evidence": [
        "src/MCP/DiscoveryClient.php",
        "src/MCP/CatalogService.php",
        "tests/mcp_discovery_test.php"
      ]
    },
    {
      "id": "outbound_mcp_tool_execution",
      "purpose": "Invoke approved remote MCP tools in controlled durable run",
      "status": "IMPLEMENTED_PARTIALLY",
      "representation": "MCP_TOOL binding + MCP_CALL effect",
      "inputs": [
        "tool args, approved server/catalog digest, human approval"
      ],
      "outputs": [
        "remote result/artifact or unknown outcome"
      ],
      "dependencies": [
        "ToolService",
        "ToolMachine",
        "SecretVault",
        "durable workflow"
      ],
      "constraints": [
        "human approval required, call count/size/quota limits, no automatic replay on uncertainty"
      ],
      "execution": "durable effect and network client",
      "composition": [
        "PROCESS/AGENT"
      ],
      "mcp_discovery": "Does not grant inbound users execution rights",
      "mcp_configuration": "Binding requires host/app management",
      "example": "MCP_CALL process step",
      "evidence": [
        "src/MCP/ToolService.php",
        "src/MCP/ToolMachine.php",
        "src/MCP/ToolSchema.php",
        "tests/mcp_tool_test.php"
      ]
    },
    {
      "id": "assistant",
      "purpose": "Answer operation questions and prepare governed proposals",
      "status": "IMPLEMENTED_PARTIALLY",
      "representation": "AssistantService prompt/context + structured response schema",
      "inputs": [
        "conversation, provider, user context and grants"
      ],
      "outputs": [
        "answer, lookup, proposal, capability gap"
      ],
      "dependencies": [
        "model/API or Codex CLI config",
        "catalog/compiler",
        "permissions"
      ],
      "constraints": [
        "LLM answer not proof; no direct process execution; provider must be configured"
      ],
      "execution": "AssistantService with validation and optional read-only business lookup",
      "composition": [
        "definitions, records read, capability request"
      ],
      "mcp_discovery": "Uses application catalog; not same as MCP server internals",
      "mcp_configuration": "Proposals only according to allowed operations",
      "example": "suggest update to VIEW/RULE",
      "evidence": [
        "src/AI/AssistantService.php",
        "src/AI/CodexCliProvider.php",
        "tests/assistant_update_definition_test.php"
      ]
    },
    {
      "id": "agent_runtime_skills",
      "purpose": "Run configured agent/skills logic with bounded tools",
      "status": "EXPERIMENTAL_OR_PARTIAL",
      "representation": "AGENT/LLM_MODEL/SKILL definitions and runtime classes",
      "inputs": [
        "agent definition, prompt/input, available tools/context"
      ],
      "outputs": [
        "structured result/action request"
      ],
      "dependencies": [
        "providers",
        "budget",
        "schemas",
        "permissions"
      ],
      "constraints": [
        "not a general autonomous app editor; human gates and allowlists apply"
      ],
      "execution": "AI Runtime and durable integrations",
      "composition": [
        "MCP tools, processes, skills"
      ],
      "mcp_discovery": "Definitions metadata only",
      "mcp_configuration": "Agent definitions allowlisted but runtime extension is bounded",
      "example": "agent-memory.example.json",
      "evidence": [
        "src/AI/Runtime/AgentRuntime.php",
        "src/AI/Skills",
        "src/Knowledge/Compiler.php",
        "tests/agent_runtime_test.php",
        "tests/skill_test.php"
      ]
    },
    {
      "id": "application_builds",
      "purpose": "Build bounded candidate bundles from goals and evidence",
      "status": "IMPLEMENTED_PARTIALLY",
      "representation": "application build plans, attempts, candidate snapshots/digests",
      "inputs": [
        "goal, model profile, process, suite, attempt limit"
      ],
      "outputs": [
        "candidate, evidence, review status"
      ],
      "dependencies": [
        "BuildService",
        "CandidateEvaluator",
        "proposal repo",
        "release service"
      ],
      "constraints": [
        "bundle types bounded; exact evidence/digests and human review; not arbitrary codegen"
      ],
      "execution": "build workflow and review endpoints",
      "composition": [
        "improvement policies and releases"
      ],
      "mcp_discovery": "Not direct release/build authority via MCP",
      "mcp_configuration": "Not freely invoked by agent MCP",
      "example": "candidate app bundle review",
      "evidence": [
        "src/AI/Build/BuildService.php",
        "database/migrations/010_application_builds.sql",
        "tests/application_build_test.php"
      ]
    },
    {
      "id": "improvement_observation",
      "purpose": "Run declared tests against active release and propose linked build if failed",
      "status": "IMPLEMENTED_PARTIALLY",
      "representation": "TEST improvement policy + evidence record",
      "inputs": [
        "active release, test reference, context"
      ],
      "outputs": [
        "HEALTHY/OPEN evidence and optional build link"
      ],
      "dependencies": [
        "ImprovementService",
        "CandidateEvaluator",
        "BuildService"
      ],
      "constraints": [
        "does not apply changes itself; policy/suite/release digest checked"
      ],
      "execution": "scan then propose/dismiss governed flow",
      "composition": [
        "test, build, release"
      ],
      "mcp_discovery": "No full improvement endpoint in agent MCP",
      "mcp_configuration": "Policy in TEST payload; operation human/app controlled",
      "example": "scan failing acceptance suite",
      "evidence": [
        "src/AI/Improvement/ImprovementService.php",
        "database/migrations/013_application_improvements.sql",
        "tests/improvement_test.php"
      ]
    },
    {
      "id": "experiments_sandbox",
      "purpose": "Run bounded Python experiment code as durable effect",
      "status": "EXPERIMENTAL",
      "representation": "EXPERIMENT metadata with schemas and resource limits",
      "inputs": [
        "code,input,limits"
      ],
      "outputs": [
        "validated output and receipt"
      ],
      "dependencies": [
        "PythonSandbox",
        "worker/effects",
        "feature flag",
        "authorization"
      ],
      "constraints": [
        "feature gated; CPU/wall/memory/output caps; implementation not production audit"
      ],
      "execution": "sandbox service invoked by durable effect",
      "composition": [
        "PROCESS experiment step"
      ],
      "mcp_discovery": "Definition metadata only",
      "mcp_configuration": "Experiment proposal limited and reviewed",
      "example": "mathematical-research.json",
      "evidence": [
        "src/Runtime/Experiments/ExperimentService.php",
        "src/Runtime/Experiments/PythonSandbox.php",
        "tests/experiment_test.php"
      ]
    },
    {
      "id": "artifact_storage",
      "purpose": "Store controlled execution artifacts",
      "status": "IMPLEMENTED_PARTIALLY",
      "representation": "encrypted artifact records, hash/type/quota metadata",
      "inputs": [
        "artifact bytes and policy"
      ],
      "outputs": [
        "reference/hash/download if authorized"
      ],
      "dependencies": [
        "ArtifactService",
        "SecretVault",
        "ACL/key config"
      ],
      "constraints": [
        "type/size/quota and authorization limits"
      ],
      "execution": "artifact API/runtime service",
      "composition": [
        "MCP result, math paper/build"
      ],
      "mcp_discovery": "Artifact references may be returned conditionally",
      "mcp_configuration": "No unrestricted file system access",
      "example": "tool result artifact",
      "evidence": [
        "src/Runtime/Artifacts/ArtifactService.php",
        "database/migrations/012_execution_artifacts.sql",
        "tests/mcp_artifact_test.php"
      ]
    },
    {
      "id": "math_paper_service",
      "purpose": "Generate/manage mathematical paper artifacts for a specialized workflow",
      "status": "IMPLEMENTED_SPECIFIC_CASE",
      "representation": "MathPaperService and encrypted paper tables",
      "inputs": [
        "paper content and authorized request"
      ],
      "outputs": [
        "paper artifact/reference"
      ],
      "dependencies": [
        "vault",
        "artifact storage",
        "authorization"
      ],
      "constraints": [
        "not a general PDF/Excel capability catalog"
      ],
      "execution": "specialized PHP service",
      "composition": [
        "math research workflows"
      ],
      "mcp_discovery": "Not general app capability",
      "mcp_configuration": "Specific feature only",
      "example": "mathematical proof paper",
      "evidence": [
        "src/Runtime/Mathematics/MathPaperService.php",
        "database/migrations/016_mathematical_papers.sql",
        "tests/math_paper_test.php"
      ]
    },
    {
      "id": "capability_registry",
      "purpose": "Expose callable host operations to expression/function runtime",
      "status": "IMPLEMENTED_PARTIALLY",
      "representation": "PHP callback registry plus descriptor catalog",
      "inputs": [
        "registered operation name/args"
      ],
      "outputs": [
        "host callable result"
      ],
      "dependencies": [
        "PHP handlers and validation"
      ],
      "constraints": [
        "not user-extensible via CAPABILITY JSON; implementation must be deployed"
      ],
      "execution": "CapabilityRegistry callback dispatch",
      "composition": [
        "functions/expressions/process"
      ],
      "mcp_discovery": "Some operation catalogs exposed, not handler internals",
      "mcp_configuration": "No host code registration via MCP",
      "example": "NOW/UUID/ROUND/CONCAT/LENGTH",
      "evidence": [
        "src/Runtime/Registry/CapabilityRegistry.php",
        "src/Runtime/Registry/HandlerRegistry.php"
      ]
    },
    {
      "id": "tests_validation",
      "purpose": "Test runtime behavior and validate definitions/contracts",
      "status": "IMPLEMENTED_PARTIALLY",
      "representation": "PHP automated tests and compiler/contract checks",
      "inputs": [
        "definition/test suite/runtime setup"
      ],
      "outputs": [
        "pass/fail/error/evidence"
      ],
      "dependencies": [
        "test runner, DB, fixtures, sometimes provider"
      ],
      "constraints": [
        "test presence is not successful execution; live suites external-dependent"
      ],
      "execution": "PHP tests and CandidateEvaluator",
      "composition": [
        "build/improvements/release"
      ],
      "mcp_discovery": "Validation tool available for proposed definition subset",
      "mcp_configuration": "Can validate; does not prove semantic correctness",
      "example": "runtime_test.php",
      "evidence": [
        "tests/runtime_test.php",
        "tests/release_runtime_test.php",
        "tests/mcp_tool_test.php",
        "src/Knowledge/Compiler.php"
      ]
    },
    {
      "id": "localization_and_themes",
      "purpose": "Represent locale-aware labels/theme settings",
      "status": "PARTIALLY_IMPLEMENTED",
      "representation": "theme definitions, app UI locale and labels",
      "inputs": [
        "theme/locale/context"
      ],
      "outputs": [
        "localized/styled UI"
      ],
      "dependencies": [
        "frontend and definition payload"
      ],
      "constraints": [
        "no complete locale management coverage audited"
      ],
      "execution": "view/UI runtime",
      "composition": [
        "views/components"
      ],
      "mcp_discovery": "May appear as definition summary",
      "mcp_configuration": "Theme not allowed in agent proposal whitelist",
      "example": "core.default THEME",
      "evidence": [
        "app/definitions/demo.json",
        "src/Knowledge/Compiler.php",
        "public/assets/js/app.js"
      ]
    }
  ]
}
```

---

## 3. Metamodelo de definiciones

## Sobre común

Una definición observada utiliza un sobre equivalente a:

```text
Definition = (id, application_id, namespace, code, type, name,
              payload: JSON, status, current_version, timestamps)
```

Las referencias se expresan principalmente dentro de payloads y con códigos cualificados como `namespace.code`. El repositorio JSON/SQL ofrece `list`, `find`, `require`. No todo payload dispone de un esquema general formal ni de validación igual.

## Grafo

Una aplicación se modela mejor como grafo etiquetado heterogéneo que como árbol: definiciones pueden referenciar múltiples objetos de diferentes tipos, y pueden aparecer ciclos de llamadas. Las aristas tienen etiquetas (`source`, `rule`, `process`, etc.) y algunas referencias viven dentro de AST o pasos anidados. El collector actual cubre claves conocidas, no cualquier JSON.

```mermaid
graph TD
  App[Aplicación] --> Defs[Definiciones tipadas]
  Defs --> E[ENTITY]
  Defs --> R[RULE / FUNCTION]
  Defs --> P[PROCESS / EVENT]
  Defs --> Q[QUERY]
  Defs --> V[VIEW / DASHBOARD]
  V --> P
  P --> R
  P --> Q
  P --> E
  P --> Cap[Capacidades host]
  App --> Data[Datos operativos SQL/EAV]
  App --> Rel[Release snapshots]
```

## Tipos observados

`Compiler::knownTypes` enumera 27: ENTITY, FUNCTION, RULE, QUERY, PROCESS, EVENT, VIEW, METRIC, VISUALIZATION, DASHBOARD, CONNECTOR, TRANSFORMATION, CONTRACT, API_ENDPOINT, AUTH_PROFILE, ROLE, PERMISSION, THEME, SKIN, CAPABILITY, TEST, LLM_MODEL, AGENT, SKILL, EXPERIMENT, MCP_SERVER, MCP_TOOL.

Los ejemplos `demo.json` contienen 15 definiciones y tipos ENTITY/FUNCTION/METRIC/PROCESS/QUERY/RULE/THEME/VIEW/VISUALIZATION; ejemplos no prueban cobertura completa.

## Ciclo de vida

1. Autor crea/guarda payload, posiblemente DRAFT.
2. Validación explícita ejecuta checks de Compiler; validadores de contrato se invocan en rutas de release.
3. `prepare` captura todas las definiciones en snapshot, valida referencias/contratos y produce digest.
4. Activación humana apunta ambiente a digest/release con generación esperada.
5. `RuntimeFactory` crea reader snapshot para solicitudes del ambiente; los borradores posteriores no alteran el snapshot activo.

La herencia `extends` pasa validación limitada pero no se observó merge de payload en runtime. Borrar una definición activa no debe confundirse con retirar el snapshot referenciado; `ApplicationRepository` y releases son componentes distintos.

## Datos distintos de metamodelo

Definiciones son configuración declarativa. Instancias de entidades, valores tipados, relaciones, eventos, traces, checkpoints, colas, artefactos y secretos viven en tablas/servicios diferentes. El principio “Everything is a definition” no abarca literalmente dichos datos ni el código ejecutor.

## Formalización propuesta

Sea `K` un conjunto de firmas de capacidades; `D` definiciones finitas versionadas; `G_D` un grafo de dependencias; `Π` políticas de permisos; `ρ` binding de release por ambiente; `S` estado de aplicación; `H` infraestructura/efectos de host. El tipo de definición determina un subconjunto de valores y un motor parcial `I_t`.

Una ejecución puede representarse como transición etiquetada:

```text
⟨D_ρ, S, ctx, event⟩ --engine/capability/effect--> ⟨D_ρ, S', ctx', output, trace⟩
```

La relación es determinista sólo si la definición activa, identidad/contexto, datos iniciales, versión del host y respuestas de todos los efectos son fijos, y los motores aplicables son deterministas. Errores son resultados de transición, no deben omitirse.

## Niveles de abstracción

| Nivel | Elementos | Estado |
|---|---|---|
| 0 Implementación | PHP, SQL, handlers, rutas, UI, políticas | Implementado de forma convencional |
| 1 Capacidades | firmas de nodos/pasos/operaciones y servicios | Parcial; muchos handlers están registrados en código |
| 2 Definiciones | payloads JSON tipados | Implementado, validación desigual |
| 3 Aplicación | conjunto de defs + datos/identidad/config | Implementado; no es un objeto puramente declarativo |
| 4 Ejecución | eventos, contextos, transiciones, efectos, resultados | Implementado por motores especializados y procesos durable |
| 5 Meta-evolución | editar compiler/intérprete/capacidades desde defs | No soportado por la evidencia actual |

La máquina puede inspeccionar parcialmente su configuración a través de catálogos, pero no se demuestra autorrepresentación completa o sustitución autónoma del motor.

---

## 4. MCP e introspección

## Dos direcciones que no deben confundirse

### RunDef como servidor para agentes (inbound)

`scripts/mcp-server.php` ejecuta `AgentMcpServer` por stdio. El servidor y `AgentApiService` ofrecen catálogo, lectura de definiciones, validación y propuesta. Tools observadas: `rundef_catalog`, `rundef_get_definition`, `rundef_validate_definition`, `rundef_propose_definition`. Resources: catálogo y URIs por definición. No se observaron prompts.

La API REST de agentes incluye catálogo/lectura/validación/proposals y revisión humana. Autenticación es identidad acotada a aplicación, scopes y rate limits. Las propuestas aceptadas quedan pendientes; la revisión puede producir `APPROVED_DRAFT`, que aún requiere guardado/publicación apropiada. MCP no ejecuta procesos ni expone un CRUD general de registros de negocio.

El catálogo enumera 19 tipos de propuesta; no es igual a los 27 tipos de `Compiler`. La whitelist excluye, entre otros, MCP_SERVER/MCP_TOOL, roles/permisos, tema/skin, CAPABILITY y TEST. Un agente no puede crear una nueva operación de host ni configurar un servidor saliente desde esta interfaz.

### RunDef como cliente de servidores MCP (outbound)

`MCP_SERVER` refiere a una clave de endpoint confiable y secret ref; la URL/config de red y secretos permanecen en host/vault. Discovery conserva catálogo y digest, puede enumerar tools/resources/templates/prompts y requiere revisión. Discovery por sí solo no ejecuta herramientas. La lectura `resources/read` y obtención `prompts/get` no se implementan según el test de discovery.

La llamada a tool requiere MCP_TOOL enlazado a servidor/catálogo aprobado, contrato/schema y permiso; paso durable solicita aprobación humana exacta antes de enviar. Existen límites de tiempo/tamaño, verificación TLS, política de red, no redirects, secret bearer desde bóveda y cuidado con outcome unknown/no replay. JSON Schema es un subset. Los artefactos están sujetos a política y almacenamiento protegido.

## Qué puede “comprender” el agente

Puede observar solo la información ofrecida por el catálogo, definiciones permitidas, contratos publicados, identidad/scopes y el contexto que el servicio asistente le entregue. No puede inferir que la ausencia en catálogo prueba que una capacidad no existe en el código host; como máximo detecta una brecha respecto de la superficie publicada. El catálogo no equivale a semántica completa ni incluye automáticamente trazas/datos operativos.

## Clasificación

| Función | Estado | Evidencia |
|---|---|---|
| Inbound catalog + definition read | Implementada; tests existentes | `AgentMcpServer`, `AgentApiService`, `tests/agent_api_test.php` |
| Validate without save | Implementada | API/MCP y prueba existente |
| Propose with human review | Implementada | Proposals persistentes, digest/base checks; revisión no publica por sí sola |
| MCP remote catalog discovery | Implementada | `CatalogService`, `DiscoveryClient`, `tests/mcp_discovery_test.php` |
| Remote tool call with approval | Implementada | `ToolService`, `ToolMachine`, `tests/mcp_tool_test.php` |
| Remote resource content / prompt retrieval | No soportada | Discovery metadata solamente |
| Full app/runtime introspection | No soportada | No se exponen todas las ejecuciones, datos ni causas |
| Add runtime capability via MCP | No soportada | El código de handlers es host-side |

Las pruebas fueron inspeccionadas, no ejecutadas en esta auditoría.

## Riesgos de interpretación

1. MCP es protocolo de transporte/interacción y no un metamodelo universal.
2. Listing tools o resources no concede permiso para ejecutarlos/leerlos.
3. Una propuesta de definición no equivale a código seguro ni a un release activo.
4. No se verificó conformidad integral con cada versión publicada del protocolo; hay negociación/metadata particular del código. No declarar compatibilidad universal sin clientes reales y pruebas de protocolo.
5. Nunca incluir secretos, credenciales, PII ni datos operativos sin la autorización y política correspondiente.

---

## 5. Casos de ejecución

La inspección usa ejemplos versionados en `app/definitions/demo.json`; el archivo tiene 15 defs. Casos de abajo describen estructuras y rutas del runtime, pero no se ejecutaron durante esta auditoría.

## Caso 1 — Pedido y regla de aprobación

**Requerimiento representado:** modelar pedido y evaluar si puede aprobarse.  
**Definiciones:** ENTITY `pedido`, RULE `puede_aprobar_pedido`, FUNCTION `credito_disponible`, PROCESS `aprobar_pedido`.  
**Flujo:** `ProcessEngine` procesa pasos declarados; puede llamar consulta/regla/función, actualizar entidad o retornar. `RuleEngine` evalúa `when`, luego rama `then`/`else`. `DataEngine` valida los atributos y persiste.  
**Resultado/restricción:** ejecución requiere permiso por operación; el resultado concreto y la referencia exacta deben confirmarse con payload y runtime. Cambios de datos son operaciones con versión optimista y lifecycle hooks.

## Caso 2 — Vista, grilla y acciones

**Requerimiento:** exponer clientes/productos/pedidos en vistas.  
**Definiciones:** ENTITY + VIEW del demo.  
**Representación:** componentes JSON referencian fuente/acciones; catálogo runtime `ViewComponentCatalog::TYPES` enumera `grid`, `kpi`, `chart`, `card`, `button`, estructuras de layout, `field`, `menu`, `region`, etc. UI JS realiza render/acciones.  
**Límite:** catálogo no garantiza que todo tipo se represente en todos los contextos ni que cada contrato se valide con igual cobertura. Componentes especializados (p. ej. administración de demora/pasos) son específicos de dominio, no operaciones universales.

## Caso 3 — Consulta y dashboard

**Requerimiento:** agrupar pedidos por estado y visualizar métrica.  
**Defs:** QUERY `pedidos_por_estado`, METRIC `pedidos_estado`, VISUALIZATION y VIEW `dashboard`.  
**Ejecución:** QueryEngine obtiene hasta `fetch_limit` (máx. fuente DataEngine list=500), aplica filtros/orden/agregaciones en memoria; medidas COUNT/SUM/AVG/MIN/MAX.  
**Límite:** no es un motor SQL analítico general ni garantiza agregación correcta sobre datos más allá del límite.

## Caso 4 — Lifecycle y consistencia

**Requerimiento:** aplicar comportamiento antes/después de crear, actualizar o borrar una entidad.  
**Mecanismo:** `EntityLifecycleEngine` ejecuta behaviors `BEFORE_*`, `AFTER_*`, `ON_CHANGE` con condiciones/reglas/procesos; BEFORE puede rechazar.  
**Secuencia:** validación y BEFORE → transacción local de registro/valores → lectura → AFTER.  
**Límite:** AFTER no es atómico con la transacción original; no se afirma semántica de rollback global o exclusividad entre procesos.

## Caso 5 — MCP + propuesta IA

**Requerimiento:** añadir un campo o regla tras una solicitud en lenguaje natural.  
**Ruta:** asistente aporta contexto y operación permitida por perfil; modelo genera propuesta de definición completa; servicio verifica JSON/tipo/referencias, muestra diff. API/MCP pueden dejar proposal pending; humano revisa. Release requiere preparación y activación explícitas.  
**Límite:** IA no cambia automáticamente motor/capability ni debe tratarse como validador semántico completo.

## Caso 6 — Conector y proceso durable

**Requerimiento:** invocar servicio externo como parte del flujo.  
**Defs/host:** CONNECTOR, contrato/transformation/auth profile, proceso durable; secretos en vault.  
**Ejecución:** gateway/worker y durable effects con checkpoints, autorización, idempotencia/reconciliación según operación.  
**Límite:** resultado remoto puede ser incierto luego del envío; transacciones locales no pueden atomizar un servidor remoto.

## Caso 7 — Política de mejora

`ImprovementService` observa un TEST con suite y policy enabled sobre un release activo, calcula evidencia determinista con `CandidateEvaluator`, guarda digest/status; solo OPEN puede iniciar build ligado, con comprobaciones de release/política/engine digest y revisión humana. Esto es evolución asistida y acotada, no aprendizaje autónomo general.

## Casos funcionales hipotéticos claramente separados

1. **Reutilizable con capacidades existentes:** agregar una vista sobre ENTITY existente, si componente y permisos están registrados.
2. **Cambiar regla:** proponer payload `RULE` y recorrer referencias; validar tipo/esquema; revisión y release.
3. **Nueva capacidad (PDF genérico):** requiere handler y renderer host, política de tamaño, acceso, storage, tests, exposición autorizada. `MathPaperService` cubre documentos específicos, pero no se observó generador general configurable PDF/Excel. Los casos 1–3 son análisis de posibilidades, no afirmaciones de que cualquier requerimiento sea ya soportado.

---

## 6. Fundamentos matemáticos

## Modelo candidato

Definimos una configuración abstracta `C=(K, Σ, D, G, ρ, Π, S, H)`:

- `K`: identificadores de capacidades host.
- `Σ`: firmas (tipos de entrada/salida, efectos, permisos, límites) de capacidades.
- `D`: definiciones tipadas y versionadas.
- `G`: grafo de referencias/depencias de las definiciones.
- `ρ`: ambiente → snapshot/digest activo.
- `Π`: política de autorización.
- `S`: estado de datos de la aplicación.
- `H`: proveedores y efectos del host (DB, red, reloj, IA, filesystem).

Un engine parcial `I_t` interpreta definiciones de tipo `t`. Un contexto `c` incluye identidad, tenant, ambiente, argumentos, variables, locale, trace y presupuestos. La semántica se expresa como relación etiquetada:

```text
⟨C, S, c, e⟩ → ⟨C, S', c', o, τ⟩
```

donde `e` es evento/solicitud, `o` resultado o error, `τ` traza de decisiones/efectos. Para efectos externos se permite no determinismo: respuestas no pueden deducirse solo desde `D`.

## Proposiciones locales plausibles

### P1 — Estabilidad de snapshot

**Enunciado condicionado:** si un runtime reader está ligado exclusivamente a `DefinitionSnapshot R` y sus métodos no consultan `DefinitionRepository` mutable como fallback, mutar el repositorio de autoría después de construir `R` no cambia la secuencia de definiciones observadas por ese reader.

**Evidencia de implementación:** `DefinitionSnapshot` almacena manifiesto, digest y validación; `RuntimeFactory` selecciona el snapshot activo. `tests/definition_snapshot_test.php` declara casos para borrador posterior, referencias ausentes y tamper.  
**Estado:** respaldado por estructura/código y tests existentes, prueba no ejecutada en esta auditoría. Una prueba matemática del código requeriría modelo de persistencia y concurrencia o verificación formal.

### P2 — Forma del AST

**Enunciado condicionado:** para una expresión finita que no invoque efectos no deterministas, con límites no excedidos y handlers puros, `ExpressionEngine` devuelve un valor determinado por AST/contexto.

**Estado:** candidato a probar revisando todos los handlers; no demostrado globalmente. Function/query/rule calls pueden llegar a datos y efectos de dominio.

### P3 — Límite de proceso síncrono

**Enunciado:** ejecución de proceso en memoria consume un presupuesto global de pasos y `WHILE` restringe iteraciones a máximo configurado 1000; el motor arroja error si excede el límite.

**Estado:** se observa en `ProcessEngine`; no equivale a terminación exitosa, ni cubre automáticamente durable workflows y esperas/servicios externos.

## Propiedades que no se deben atribuir

- **Turing-complete:** WHILE y aritmética no prueban completitud; hacen falta tipos de memoria/operaciones, control y codificación de simulación. Límites por ejecución y plugins alteran el modelo. Pendiente.
- **Confluencia:** no se define estrategia de reescritura universal; no acreditada.
- **Equivalencia de aplicaciones:** no hay decision procedure semántico; presumiblemente difícil/indecidible según lenguaje, pero no se infiere sin modelo.
- **Terminación universal:** límites y llamadas externas no dan garantía general de éxito/terminación del sistema completo.
- **Determinismo:** una llamada fija puede ser determinista dentro de condiciones, pero APIs externas, reloj, proveedores y concurrencia rompen determinismo de sistema.
- **Autoadaptación:** hay observar/proponer/construir/revisar, no ciclo automático completo con autorización irrestricta.
- **Compleción formal:** tipos JSON conocidos no establecen completitud semántica del lenguaje.

## Propiedad de composicionalidad por demostrar

Una definición `d` podría ser componible si su firma exporta referencias requeridas, permisos y efectos, y las firmas de dependencias satisfacen esos contratos. Hoy `DefinitionContractValidator` verifica subconjuntos. Una futura formalización puede definir composición parcial `d1 ⊙ d2` y probar preservación de well-typedness bajo condiciones. No afirmar cierre de todo el repositorio.

## Preguntas abiertas medibles

1. ¿Cuál es el grafo real de dependencias y qué referencias no indexa?
2. ¿Qué invariantes puede expresar cada tipo?
3. ¿Puede un release reproducir un resultado fijando versión de motor, config y servicios?
4. ¿Qué propiedades de workflow admiten model checking bajo límites finitos?
5. ¿Qué fragmento de expresiones/procesos tiene semántica total y verificable?
6. ¿Qué modificaciones preservan permisos, referencias y estado?
7. ¿Qué equivalencia entre dos snapshots puede comprobarse eficientemente?

La interpretación matemática no es formalización machine-checked. Lean se reservó para lemas que puedan aislarse; no se ejecutó Lean porque este informe no contiene un nuevo lema formalizado.

---

## 7. Estado del arte

La descripción “aplicaciones a partir de definiciones ejecutables” tiene antecedentes en ingeniería dirigida por modelos. Una contribución científica requiere especificar qué propiedades son distintas de las conocidas y compararlas con alcance equivalente.

| Línea | Antecedente y referencia | Relación/precaución |
|---|---|---|
| Model-Driven Architecture | OMG, [MDA](https://www.omg.org/mda/) | Modelos especifican funcionalidad separada de plataforma y transformaciones. Antecedente amplio a “define, don't write”. |
| Models at Runtime | Schmidt (ed.) y literatura relacionada; Vogel, Seibel, Giese, [The Role of Models and Megamodels at Runtime](https://arxiv.org/abs/1805.07396); revisión [DOI 10.1007/s10270-013-0394-9](https://doi.org/10.1007/s10270-013-0394-9) | Mantener modelos conectados con sistema vivo, para observar/razonar/adaptar. Sincronización modelo-runtime es cuestión central. |
| EUREMA | Thomas Vogel, Holger Giese, [Model-Driven Engineering of Self-Adaptive Software with EUREMA](https://doi.org/10.1145/2555612), [arXiv](https://arxiv.org/abs/1805.07353) | Modelos ejecutables y runtime interpreter para lógica de adaptación. Cercano a reglas/procesos y evolución, pero distinto alcance empresarial. |
| Reflexión / MOP | Pattie Maes, *Computational Reflection in Class-Based Object-Oriented Languages*, [DOI 10.1145/74877.74910](https://doi.org/10.1145/74877.74910) | Inspección/modificación meta-nivel. No implica aplicación universal definida por modelos ni gobierno de releases. |
| Decisiones | OMG [DMN](https://www.omg.org/dmn/), [DMN 1.5](https://www.omg.org/spec/DMN/1.5/) | Especificación precisa de decisiones/reglas; diseñada para complementar BPMN/CMMN. Regla `when/then/else` de RunDef no debe presentarse como novedad por sí misma. |
| Autoadaptación | Kephart y Chess, “The Vision of Autonomic Computing”, [DOI 10.1109/MC.2003.1160055](https://doi.org/10.1109/MC.2003.1160055) | MAPE-K: monitor-analyze-plan-execute sobre conocimiento. RunDef incluye piezas gobernadas, no necesariamente ciclo autónomo. |
| Low-code | Revisión sobre modelado low-code, [DOI 10.1007/s10270-021-00964-0](https://doi.org/10.1007/s10270-021-00964-0) | Campo diverso; “low-code” no tiene semántica única ni garantiza introspección/portabilidad. |
| MCP | [Especificación oficial](https://github.com/modelcontextprotocol/modelcontextprotocol/tree/main/docs/specification) | Protocolo de contexto/herramientas; no constituye metamodelo total. La versión exacta aplicable debe fijarse al validar interoperabilidad. |
| LLM en software engineering | Survey [arXiv:2312.15223](https://arxiv.org/abs/2312.15223), revisión [DOI 10.1145/3695988](https://doi.org/10.1145/3695988) | Asistencia de IA es área amplia; proponer modelo no equivale a cambio seguro, correcto y desplegado. |

## Posición prudente

El material inspeccionado respalda una implementación que integra varias familias de definiciones y motores con procesos de release, permisos y propuestas. No demuestra que esa combinación sea inédita; se necesita revisión sistemática de sistemas low-code/MDE, runtimes empresariales, rule engines y modelos de aplicación vivos.

La comparación futura debería evaluar al menos: metamodelo, ejecución interpretada/generada, live model, modificación runtime, cobertura semántica, introspección, versionado, governance, efectos, portabilidad, AI access, garantías formales.

Las referencias directas anteriores fueron consultadas online el 2026-12-08. Fecha/versiones pueden cambiar, especialmente especificación MCP; anclar versión y snapshot al paper.

---

## 8. Evidencia y limitaciones

## Qué se hizo

- Lectura estática de código, documentación, definiciones de ejemplo, migraciones y nombres/casos de tests.
- Revisión independiente en paralelo de definición/runtime, MCP/integraciones y antecedentes científicos.
- Consultas bibliográficas web a OMG, literatura MDE/Models at Runtime/EUREMA/DMN/MAPE-K.
- No se modificó aplicación ni base de datos. Los únicos archivos previstos son documentos de investigación.
- No se ejecutaron tests, no se inspeccionó DB viva, no se desplegó, no se usó proveedor externo de IA ni se probó cliente MCP real.

## Evidencia principal por afirmación

| Afirmación | Evidencia | Estado |
|---|---|---|
| Envoltorio y reader común | `DefinitionReader.php`, `DefinitionRepository.php`, migrations 001 | Implementación inspeccionada |
| 27 tipos registrados | `Compiler.php` knownTypes | Implementación inspeccionada; no todos con semántica completa |
| Engines especializados | `RuntimeFactory.php`, `Runtime/Engine/*` | Implementación inspeccionada |
| Releases inmutables por snapshot/digest | `DefinitionSnapshot.php`, `ReleaseService.php`, migrations 006 | Implementación + tests existentes, no corridos |
| MCP API limitada a read/validate/proposal | `AgentMcpServer.php`, `AgentApiService.php`, docs/agent_api.md | Implementación inspeccionada; test existente |
| MCP remoto con review y herramienta gobernada | `CatalogService`, `DiscoveryClient`, `ToolService`, `ToolMachine` | Implementación + tests existentes, no corridos |
| Build/improvement con revisión | `AI/Build`, `AI/Improvement`, migrations 010/013 | Implementación parcial/gobernada, no corrido end-to-end |
| Todo dato es definición | contradicho por `objects/object_values`, trazas, jobs y secretos | Refutado como descripción literal |
| Completitud Turing / equivalencia universal / autonomía | No hay prueba ni modelo completo inspeccionado | Pendiente; no atribuir |

## Limitaciones y riesgos técnicos observados

1. **Consistencia entre modelos y runtime:** la integridad semántica de referencias depende de ruta (draft, validate, release); no todas son iguales.
2. **Código host:** capabilities y componentes son registries/callables en PHP; definir metadata no inyecta implementación.
3. **Interoperabilidad:** JSON payloads y nombres no son aún una especificación neutral con semántica conformance.
4. **Reproducibilidad:** digest de snapshot fija definiciones pero no necesariamente el motor, config host, tiempo, proveedor o servidor externo.
5. **Escalabilidad:** QueryEngine aplica operaciones sobre conjuntos limitados cargados a memoria; no inferir capacidad de OLAP.
6. **Efectos:** DB, proceso, lifecycle y red no conforman una transacción distribuida única.
7. **Visibilidad de IA:** contexto incompleto puede causar omisiones; validar forma/ref no garantiza verdad del dominio.
8. **Seguridad:** existen controles importantes, pero lectura estática no es pentest ni auditoría de aislamiento exhaustiva. Migración 014 dice que tenant isolation se configura; no asumir activada.
9. **Pruebas:** suites existentes no se ejecutaron aquí. No etiquetar como verificado funcionalmente.
10. **Código local:** árbol dirty; análisis puede incluir cambios recientes no presentes en HEAD.

## Contribución potencial (no reivindicación)

La integración de modelos heterogéneos, contextos de ejecución, release digests, propuestas IA con revisión, build evidence y operaciones MCP gobernadas podría ser un caso de estudio útil. Aún faltan: modelo y semántica publicados, evaluación comparativa, trazabilidad entre modelo y ejecución, métricas de complejidad/impacto, usuarios/escenarios replicables y búsqueda bibliográfica sistemática. No declarar originalidad.

## Acciones científicas siguientes

1. Repetir análisis en un commit limpio de RunDef, registrar hash y entorno.
2. Crear matriz máquina-legible `type → schema → validator → engine → side effects → MCP/API exposure → test`.
3. Ejecutar tests en DB efímera/aislada; clasificar unit/runtime/live y capturar versiones.
4. Formalizar semantics for core expression/rule/process subset; comprobar contratos con Lean si el proof target es pequeño y todas las libs están disponibles.
5. Medir completitud de references catalog frente a AST/pasos reales; generar static impact graph.
6. Comparar con EUREMA, MDA, DMN/BPMN y plataformas representativas mediante criterios equivalentes.
7. Especificar capability signature/extension boundary con efectos, permisos, budgets, errors and determinism.

## No verificado

Producción/deployment, migraciones aplicadas, claves y configuración, rendimiento, concurrencia real, calidad de los outputs de modelos, interoperabilidad MCP con clientes externos, función de todos los componentes UI, y alcance completo de tests.
