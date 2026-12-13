# Fundamentos de RunDef — análisis arquitectónico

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

El catálogo completo está en [02_CAPABILITY_CATALOG.json](02_CAPABILITY_CATALOG.json); el análisis de estructuras y niveles, en [03_DEFINITION_METAMODEL.md](03_DEFINITION_METAMODEL.md).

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

La explicación detallada de ambos sentidos de MCP está en [04_MCP_INTROSPECTION.md](04_MCP_INTROSPECTION.md).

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

Más detalle y cinco recorridos en [05_EXECUTION_CASE_STUDIES.md](05_EXECUTION_CASE_STUDIES.md).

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

Formalización y estados completos en [06_MATHEMATICAL_FOUNDATIONS.md](06_MATHEMATICAL_FOUNDATIONS.md).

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

La posible contribución no debe formularse como “inventar aplicaciones definibles”. Debe probarse con comparación exacta qué integración (por ejemplo, un grafo de definiciones que une datos, UI, procesos, permisos, artefactos de IA y releases) resulta distinta y cuáles propiedades medibles aporta. Referencias enlazadas y estado de verificación: [07_STATE_OF_THE_ART.md](07_STATE_OF_THE_ART.md).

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
