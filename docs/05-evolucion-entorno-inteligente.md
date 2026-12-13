# RunDef como entorno inteligente autónomo

Documento técnico para revisión arquitectónica. Fecha: 23 de noviembre de 2026. Estado: propuesta previa al desarrollo.

## 1 Alcance y conclusión

RunDef dispone de una base real para construir aplicaciones mediante metadatos: persistencia tipada, intérpretes de expresiones y procesos, composición visual, integraciones y propuestas revisables. Conviene evolucionar esa base conservando el control de ejecución en RunDef. Incorporar un framework completo de agentes como segundo motor aumentaría la duplicación y no resolvería por sí solo sus brechas de autorización, publicación y recuperación.

El mínimo recomendado comprende cinco capacidades fundamentales: resolución de configuraciones inmutables, ejecución durable, autorización central de acciones, adaptación de modelos y herramientas, y validación aislada con evidencias. Sobre ellas puede construirse un bucle de agente limitado. Agentes, skills, instrucciones, flujos y herramientas administrativas deberían ser configuraciones y aplicaciones de RunDef.

La autonomía general no está implementada. Ya existe consumo de OpenAI y Codex CLI desde el asistente, pero no una plataforma de agentes invocable por procesos. El servidor MCP ofrece lectura, validación y propuestas, sin ejecutar procesos ni construir una aplicación completa automáticamente.

### Base de evidencia

El análisis corresponde al árbol local de `<ruta-del-checkout>`, cuyo HEAD es `37d24ab9ba922a7c67b74b1af9ccef0e54104625`. Hay cambios previos y archivos sin seguimiento, incluidos `src/AI`, `src/MCP` y migraciones 004 y 005. HEAD por sí solo no reproduce este estado. Antes de implementar será necesario fijar una instantánea revisada.

Se inspeccionaron código de `src`, front controller, bootstrap, runtime visual, configuraciones públicas de ejemplo, migraciones, scripts, pruebas y documentación existente. No se leyeron credenciales de `config/local.php`, perfiles de cuentas ni datos operativos. Las estructuras de datos se verificaron en las migraciones; su aplicación efectiva en una base concreta requiere investigación adicional. No se ejecutaron instaladores, workers ni suites que escriben en la base configurada. La existencia de una prueba no se presenta como prueba aprobada.

Convenciones: **H** identifica hechos verificables en el repositorio; **R** identifica recomendaciones; **I** identifica investigación pendiente. En las matrices, implementada significa que existe una ruta funcional en código, sin certificar operación, conformidad completa o cobertura exhaustiva. Ausente significa que no se encontró una implementación en los componentes inspeccionados. Los nombres nuevos son contratos conceptuales, no cambios ya realizados.

## 2 Arquitectura actual verificada

### Componentes y responsabilidades

**H.** La aplicación es un monolito PHP con módulos JavaScript nativos. [bootstrap.php](../bootstrap.php) construye un contenedor de servicios y conecta motores. [index.php](../index.php) concentra rutas, guards, configuración del asistente y composición de respuestas. No hay separación completa entre controladores de administración, runtime y AI.

```mermaid
flowchart TB
    UI[Studio y runtime visual JavaScript] --> HTTP[index.php y Router]
    EXT[Integraciones externas] --> GW[IntegrationGateway]
    CLI[Cliente MCP externo] --> MCP[AgentMcpServer stdio]
    MCP --> API[AgentApiService]
    HTTP --> API
    HTTP --> AS[AssistantService]
    AS --> OA[OpenAI Responses]
    AS --> CX[CodexCliProvider]
    HTTP --> RT[Motores de datos expresiones reglas procesos eventos]
    GW --> RT
    RT --> CON[ConnectorEngine]
    CON --> SV[Servicios externos]
    GW --> Q[Mensajes de integración]
    CON --> Q
    WK[IntegrationWorker] --> Q
    WK --> GW
    WK --> CON
    API --> DEF[DefinitionRepository y Compiler]
    RT --> DEF
    DEF --> DB[(MySQL)]
    RT --> DB
    Q --> DB
```

**H.** Las capas encontradas son:

| Área | Evidencia y responsabilidad |
| --- | --- |
| Infraestructura | `src/Core/Http/{Request,Router,Response}.php`, `Core/Container.php`, `Core/Database/Database.php`; PDO con parámetros preparados y transacciones anidadas mediante savepoints |
| Conocimiento ejecutable | `Knowledge/DefinitionRepository.php`, `Compiler.php`, `ApplicationRepository.php`; CRUD de definiciones, validación, versiones y aplicaciones |
| Interpretación | `Runtime/Engine/*`; evaluación de árboles, consultas, pasos y lifecycle |
| Integraciones | `Integration/*`; autenticación, codecs, transformaciones, contratos, conectores y mensajes |
| Asistencia y propuestas | `AI/AssistantService.php`, `AgentApiService.php`, repositorios de propuestas y capacidades |
| MCP | `MCP/AgentMcpServer.php` y `scripts/mcp-server.php`; fachada stdio del servicio de agentes |
| Presentación | `public/assets/js/app.js`, `assistant.js`, `public/app.php`; componentes, bindings, acciones, diseñadores y administración |

### Modelo de metadatos y persistencia

**H.** [001_initial.sql](../database/migrations/001_initial.sql) define `applications`, `definitions`, `definition_versions`, `definition_dependencies`, `objects`, `object_values`, `object_relations`, `execution_traces`, `process_instances` y tablas de usuarios, roles y permisos. Las migraciones [002](../database/migrations/002_integrations.sql) y [003](../database/migrations/003_integration_security.sql) agregan secretos, identidades, mensajes, intentos, caché OAuth, rate limit y antireplay. [004](../database/migrations/004_capability_requests.sql) y [005](../database/migrations/005_agent_proposals.sql) agregan solicitudes de capacidades y propuestas de definiciones.

Una definición posee aplicación, namespace, código, tipo, nombre, descripción, estado, versión actual y `payload_json`. `DefinitionRepository::find/require` resuelve referencias dentro de una aplicación. No selecciona una versión publicada ni filtra `DRAFT`. `save` actualiza la misma fila mutable. `versions` recupera el historial, mientras `dependencies` vuelve a recorrer referencias en los payloads actuales.

`Compiler::validate` admite ENTITY, FUNCTION, RULE, QUERY, PROCESS, EVENT, VIEW, METRIC, VISUALIZATION, DASHBOARD, CONNECTOR, TRANSFORMATION, CONTRACT, API_ENDPOINT, AUTH_PROFILE, ROLE, PERMISSION, THEME, SKIN, CAPABILITY y TEST. Esa admisión no demuestra que cada tipo tenga un intérprete. La API de agentes admite un subconjunto y no acepta AGENT, SKILL ni TEST.

Las entidades contienen `attributes`, `relations` y `behaviors`. Hay tipos escalares, ENUM, referencias, colecciones y JSON. `DataEngine` persiste valores en columnas tipadas EAV; una referencia se guarda en `value_reference` y una colección como JSON. `Compiler::validateRelations` reconoce 1:1, 1:N, N:1 y N:N, pero `DataEngine` no implementa operaciones sobre `object_relations` ni asegura esas cardinalidades. Tampoco valida existencia, tipo y pertenencia al tenant del objeto referenciado. Declaración de relación y semántica relacional completa deben distinguirse.

### Intérprete y extensión

**H.** [ExpressionEngine](../src/Runtime/Engine/ExpressionEngine.php) interpreta CONSTANT, VARIABLE, REFERENCE, LOGICAL, COMPARISON, ARITHMETIC, CONDITIONAL, llamadas a funciones/reglas/consultas y operaciones de colección. No utiliza `eval` para estas expresiones. `FunctionEngine` resuelve una expresión, mantiene caché local opcional y detecta recursión; `RuleEngine` evalúa `when/then/else` con explicación de la condición. No es un motor general de inferencia o resolución de conflictos entre reglas.

[ProcessEngine::execute/runSteps](../src/Runtime/Engine/ProcessEngine.php) recorre listas de pasos en memoria. Incluye secuencia, CONDITION con dos ramas, LOOP sobre colecciones, TRY con `catch_steps`, variables, consultas, mutación de entidades, reglas, eventos, conectores, RETURN y THROW. EXECUTE_PROCESS llama al mismo motor recursivamente y recupera el resultado del subproceso. No hay scheduler de procesos persistentes.

Los registros son puntos de extensión reales, pero de alcance limitado: `HandlerRegistry::register` registra callbacks PHP; `ProcessEngine` crea su registro privado y no expone inyección ni alta pública. `ExpressionEngine` admite un registro inyectado, aunque sus defaults se registran después. `CapabilityRegistry` ofrece NOW, UUID, ROUND, CONCAT y LENGTH y contratos descriptivos; el intérprete de expresiones no lo conecta como dispatcher general. Crear un metadato CAPABILITY no instala código ejecutable.

`Compiler::compile` valida y crea una representación JSON con `body`; cuando publica, guarda source, IR, referencias y versión en una transacción. Esto es preparación de metadatos, sin generación ni compilación de código fuente de la aplicación. Los motores siguen leyendo `definitions.payload`, no la IR versionada. `validateExtension` valida `extends/override`, pero no hay resolución de herencia en `DefinitionRepository` ni en los motores inspeccionados.

### Interfaces y administración

**H.** [app.js](../public/assets/js/app.js) implementa `RuntimeContext`, `BindingResolver`, `InteractionEngine`, `ComponentRegistry`, `Components.register`, componentes y diseñadores. Las vistas contienen componentes, composición de hijos, eventos y bindings. `InteractionEngine::execute` coordina acciones de interfaz, llamadas a procesos, reglas, funciones y consultas, diálogos y montaje de fragmentos. Las acciones del navegador son una semántica distinta de los pasos de `ProcessEngine`.

Hay composición declarativa suficiente para formularios, listas y paneles administrativos. Las pantallas propias de Studio se implementan mayormente en JavaScript; no puede afirmarse que RunDef ya se administre completamente por metadatos. La selección de contexto de sesión y las instrucciones del asistente ahora usan el mecanismo genérico `APP_CONTEXT` y referencias a `SKILL` de cada aplicación, sin ramas por código de aplicación. Persisten manejadores JavaScript de interfaz con semántica específica de una aplicación; no forman parte del modelo declarativo y requieren una decisión de empaquetado o reemplazo antes de afirmar que la separación es completa. Véase [application-context.md](application-context.md).

### Propuestas y aprobación

**H.** [AgentApiService](../src/AI/AgentApiService.php) comparte lógica entre REST y MCP: catálogo, lectura, validación, diferencias, propuestas y revisión. `propose` admite CREATE_DEFINITION y UPDATE_DEFINITION; para actualizar exige `base_digest`, conserva identidad/tipo, valida handlers y rechaza referencias inexistentes. Una vez que existen namespaces, una propuesta no puede introducir otro namespace. Esto limita la construcción de paquetes complejos.

La revisión bloquea la propuesta y, cuando corresponde, la definición base; vuelve a validar y marca `APPROVED_DRAFT`. `approvedDraft` comprueba otra vez obsolescencia. Aprobar no llama a `DefinitionRepository::save` ni a `Compiler::compile`. La interfaz permite abrir el borrador y guardarlo mediante el diseñador. Publicar es otra acción. Una vez guardado el borrador en `definitions`, los motores pueden leerlo: no existe una barrera general de activación publicada.

`CapabilityRequestRepository::review` acepta APPROVED_FOR_DEVELOPMENT o REJECTED. Aprobar una capacidad no instala handlers ni inicia un agente de desarrollo. `AssistantService` también valida planes de creación/actualización de registros y `applyRecordPlan` los ejecuta en una transacción con versiones; ese camino interno no forma parte de las herramientas MCP.

## 3 Matriz de capacidades actuales

Todas las filas de esta sección son **H**, excepto las marcadas requiere investigación. Las referencias a clases corresponden a los archivos del mismo nombre bajo `src`.

| Capacidad | Estado | Evidencia y límite |
| --- | --- | --- |
| Aplicaciones dinámicas sin código por aplicación | Implementada | `DefinitionRepository`, `DataEngine`, motores, `app/definitions/demo.json`, runtime visual |
| Entidades y atributos tipados | Implementada | `DataEngine::validate/cast/persistValues/hydrate`; coerción simple, MONEY usa float en PHP |
| Relaciones y cardinalidades | Parcial | `Compiler::validateRelations`, esquema `object_relations`; falta manejo general y validación referencial en DataEngine |
| Vistas, bindings y composición | Implementada | `ComponentRegistry`, `RuntimeContext`, `InteractionEngine`; catálogo visual también en AssistantService |
| Reglas, condiciones y cálculos | Implementada | `RuleEngine`, `FunctionEngine`, `ExpressionEngine`; AST limitado y explícito |
| Secuencias y ramificaciones | Implementada | `ProcessEngine::runSteps`, CONDITION |
| Ciclos | Parcial | LOOP itera colecciones; no hay while durable ni scheduler iterativo |
| Subprocesos | Parcial | EXECUTE_PROCESS sin presupuesto global compartido ni árbol durable |
| Excepciones | Parcial | TRY/THROW y catches en rutas; sin compensaciones, recuperación por paso ni taxonomía común |
| Límites | Parcial | `ExecutionContext`, contadores de ProcessEngine y ExpressionEngine; no son límites globales de árbol, tiempo, gasto o recursos |
| Ejecución sincrónica | Implementada | Motores y endpoints HTTP; eventos síncronos |
| Ejecución asincrónica | Parcial | `IntegrationRepository`, `IntegrationWorker`, gateway y conectores; se encolan mensajes, no continuaciones de procesos |
| Espera temporal o de evento durable | Ausente | WAIT devuelve `{wait,unit}`; `EventEngine` despacha en la llamada, sin suscripciones persistentes |
| Estado persistente de procesos | Parcial | Tabla `process_instances` en 001; sin escritura del intérprete ni API de reanudación |
| Checkpoint, cancelación y recuperación | Ausente | No hay cursor durable, leases, heartbeat o recovery de procesos |
| Paralelismo de ramas | Ausente | `runSteps` y worker iteran secuencialmente; múltiples workers no equivalen a fork/join |
| Reserva concurrente de mensajes | Implementada | `IntegrationRepository::reserve`, transacción y FOR UPDATE SKIP LOCKED |
| Recuperación de worker muerto | Ausente | Reserva cambia a PROCESSING; no hay vencimiento y recuperación de esa reserva |
| Concurrencia de objetos | Parcial | `DataEngine::update`, CAS sobre object_version; sin exclusión multiobjeto o transacción global de proceso |
| Reintentos e idempotencia | Parcial | Conectores y mensajes; no hay contrato uniforme de efectos, reconciliación ni garantía exactly once |
| Versiones y dependencias | Parcial | `Compiler::compile`, tablas de versiones/referencias; runtime mutable, sin release de aplicación ni fijación transitiva |
| Herencia declarativa | Parcial | `Compiler::validateExtension` valida, pero no materializa composición |
| Rollback de aplicación | Ausente | Historial disponible; sin activación atómica de release anterior ni estrategia de reversión de datos |
| MCP servidor | Parcial | Cuatro herramientas y recursos stdio, dos familias de protocolo; sin prompts, transporte remoto MCP ni suite completa de conformidad |
| MCP cliente | Ausente | No se encontró sesión cliente, discovery o invocación MCP externa |
| Consumo LLM | Parcial | `AssistantService::request` usa OpenAI Responses; CodexCliProvider como alternativa de texto |
| Tool calling y agentes internos | Ausente | Consulta guiada READ_ENTITY_DATA específica; sin bucle general de herramientas ni AGENT_RUN |
| Propuestas y revisión | Implementada | `AgentApiService`, repositorio 005, bandeja administrativa; unidad de una definición |
| Propuestas de nueva capacidad | Implementada | `CapabilityRequestRepository`, 004; aprobación para desarrollo, sin ejecución automática |
| Administración de agentes y skills | Ausente | Tipos AGENT/SKILL no están admitidos por Compiler ni API |
| Memoria de ejecución | Parcial | Variables e historial en RAM; contexto del asistente acotado, sin repositorio de memoria de agentes |
| Conocimiento estructural de aplicación | Parcial | Catálogo, definiciones, dependencias y contexto del asistente; no repositorio de evidencia curada |
| RAG y embeddings | Ausente | Sin motor de recuperación semántica o índice vectorial |
| Credenciales cifradas | Implementada | `SecretVault`, sodium secretbox, ámbito app/ambiente; no demuestra ACL por consumidor |
| Autenticación | Implementada | Sesión y password_hash; identidades y estrategias de integración; Basic y scopes específicos en AgentApiService |
| Autorización uniforme | Parcial | Guards AI y scopes de API; rutas de diseñador/publicación/secretos usan guard genérico, DataEngine no impone permisos de recurso |
| Aislamiento por app y tenant | Parcial | Repo acotado a app y datos a tenant; falta membresía usuario-app, contexto confiable uniforme y aislamiento de ejecución |
| Validación de contratos | Parcial | Compiler y ContractValidator; JSON Schema implementa solo un subconjunto |
| Testing y validación actuales | Parcial | Cuatro scripts de pruebas; TEST admitido como tipo sin ejecutor declarativo |
| Pruebas UI, regresión de agentes y seguridad integral | Ausente | No se encontraron runners/fixtures de navegador ni evaluador de agentes |
| Auditoría | Parcial | AuditLogger en rutas de ejecución y gateway; no intercepta automáticamente toda llamada interna, CRUD o MCP |
| Observabilidad | Parcial | execution_traces, history, integration_attempts; sin métricas operativas completas, costos o spans por paso |
| Instalación y dependencias efectivas | Requiere investigación | Revisados install y migraciones; falta confirmar versiones instaladas, extensiones, migraciones aplicadas y topología real |
| Conformidad MCP y aislamiento Codex | Requiere investigación | Pruebas locales parciales; faltan interoperabilidad y comprobación del sandbox/flags contra versión instalada |

### Riesgos concretos que condicionan el diseño

**H.** `ProcessEngine::execute` reinicia el presupuesto en cada EXECUTE_PROCESS y no limita profundidad de procesos. `ExpressionEngine::$steps` se acumula en la instancia sin reinicio explícito; las llamadas entre funciones/reglas reinician el argumento de profundidad de evaluación. Un presupuesto por nodo no constituye un límite global confiable. `FunctionEngine` cachea por definición y argumentos, omitiendo versión y contexto. Esto importa si un worker mantiene motores vivos entre trabajos.

**H.** `IntegrationRepository::reserve` reserva un lote antes de procesarlo; un crash puede dejar varios mensajes PROCESSING. La clave única de idempotencia incluye `endpoint_code`, que es nullable y no se fija para OUTBOUND: no protege de forma general los envíos duplicados. `IntegrationGateway::handle` reutiliza resultados COMPLETED; no resuelve todos los estados de duplicación en vuelo. Un timeout tras un efecto remoto exige reconciliación, no reintento ciego. `processQueued` tampoco replica la validación de contrato de respuesta del camino síncrono.

**H.** La caché persistente `oauth_token_cache` identifica perfil y ambiente, sin application_id; perfiles con la misma referencia entre aplicaciones pueden colisionar. El worker CLI usa el bootstrap y su selección de aplicación por sesión/default; no hay scheduler explícito sobre todas las aplicaciones. El contexto HTTP no fija application/tenant desde una membresía autorizada; IntegrationGateway guarda el principal dentro de `integration` pero no lo convierte en permisos universales del motor.

**H.** La bóveda separa secretos de definiciones, pero no bloquea que alguien inserte un literal sensible en un payload, descripción o header. `AgentApiService::getDefinition` devuelve el payload completo. Es necesario validar y redactar, no asumir que todos los metadatos son públicos para todos los agentes. `CodexCliProvider::run` hereda el entorno y elimina tres claves AI, no todos los secretos del proceso. Sus flags de solo lectura son una intención de aislamiento, no evidencia de separación completa del host.

**H.** `config/app.php` incluye una clave maestra de desarrollo conocida cuando el ambiente no es production; no es adecuada para datos sensibles aunque la instalación se llame testing. `AuthenticationStrategyRegistry::identityWithoutCredential` comprueba active pero no expires_at, a diferencia de `IntegrationRepository::verifyCredential`. `IntegrationGateway` autentica y transporta scopes, pero no aplica un requisito general de scopes por operación. Las estrategias criptográficas necesitan revisión específica: `digest` no verifica un nonce emitido y vigente ni liga explícitamente el URI firmado al destino solicitado; la rama X509 de `wsSecurity` verifica la firma de SignedInfo y el certificado, pero no recalcula los DigestValue sobre el cuerpo recibido. La presencia de esas estrategias no permite afirmar conformidad completa de HTTP Digest o WS-Security. Son límites del código inspeccionado, sin prueba de explotación ni cambio realizado.

**H.** `ContractValidator::validateNode` soporta tipos simples, required, properties, items, enum y additionalProperties, pero no un validador JSON Schema completo con `$ref`, combinadores, límites o formatos. `QueryEngine` filtra, ordena y agrega en PHP sobre un máximo de 500 filas recuperadas por DataEngine. Una agregación puede ser incompleta en conjuntos mayores; importa para presupuestos, inventarios y evaluación objetiva.

## 4 Análisis crítico de la visión y decisiones recomendadas

**R.** Mantener metadatos como representación de comportamiento y configuración; usar código para semántica, límites, transportes y garantías. Guardar un estado en EAV no aporta automáticamente atomicidad, aislamiento o recuperación. Los registros operativos críticos del scheduler deben ser tablas/indexaciones con invariantes impuestas por el motor; sus paneles y políticas configurables sí pueden ser declarativos.

La ambición de propósito general debe expresarse como extensibilidad verificable, no como cobertura universal inicial. Las capacidades actuales permiten formularios y procesos administrativos; experimentación científica, binarios multimedia y cómputo formal requieren servicios especializados. Identificar una capacidad faltante y detener o proponer una extensión es un resultado válido del sistema.

| Decisión recomendada | Justificación y alternativa |
| --- | --- |
| Mantener un único control de ejecución en RunDef | Evita duplicar estado, permisos y aprobaciones en un framework externo; agentes de terceros se consumen como trabajos acotados |
| Separar release ejecutable de borrador mutable | Hace real la aprobación/publicación; alternativa de snapshots por run sirve para ejecutar, pero no resuelve por sí sola activación y rollback |
| Añadir acciones externas mediante un dispatcher autorizado | Reutiliza conectores y servicios; permite negar una llamada aunque el LLM la solicite |
| Implementar primero un agente individual | El ciclo construir/probar/corregir no necesita varios roles autónomos; delegación posterior solo con beneficio medido |
| No introducir RAG en el MVP | Catálogo estructurado y búsqueda exacta cubren descubrimiento inicial; vectores solo si evaluaciones muestran una brecha |
| Exponer administración mediante entidades y vistas de RunDef | Reutiliza UI; secretos, grants y decisiones críticas pasan por operaciones privilegiadas del motor |
| No permitir autoampliación de privilegios | Un agente puede proponer otra configuración, nunca aprobarla ni conceder derechos efectivos |
| Adoptar una semántica durable mínima y compatible | Evita reescribir procesos actuales; si los requisitos de recuperación exceden esa semántica, evaluar Temporal antes de crear un motor distribuido completo |

## 5 Arquitectura objetivo propuesta

Todas las capacidades nuevas desde esta sección son **R**. El objetivo es una arquitectura modular dentro del monolito, con workers fuera del ciclo de petición HTTP. No requiere microservicios iniciales.

```mermaid
flowchart TB
    USERS[Usuarios y clientes externos] --> ENTRY[HTTP MCP y UI]
    ENTRY --> POLICY[Identidad y políticas efectivas]
    POLICY --> CTRL[Servicios de aplicación y propuestas]
    CTRL --> META[Definiciones borradores y releases]
    CTRL --> RUN[Coordinador de ejecuciones]
    RUN --> STORE[(Runs pasos eventos outbox y presupuestos)]
    WORK[Workers con leases] --> STORE
    WORK --> RT[Intérprete determinístico]
    RT --> AG[Ejecutor de agente acotado]
    AG --> LLM[Adaptadores LLM]
    AG --> DISP[Dispatcher de herramientas]
    RT --> DISP
    DISP --> CHECK[Autorización aprobación validación y auditoría]
    CHECK --> LOCAL[Servicios internos RunDef]
    CHECK --> CON[Conectores existentes]
    CHECK --> MCP[MCP cliente]
    CHECK --> JOB[Trabajos externos aislados]
    CTRL --> TEST[Validación y pruebas aisladas]
    TEST --> EVID[Evidencias de aceptación]
    LLM --> EXT[Proveedores externos o locales]
    MCP --> EXT
    JOB --> EXT
```

El coordinador conserva estados y agenda pasos; el intérprete decide transiciones determinísticas; el agente propone acciones dentro de su contrato; el dispatcher ejecuta únicamente las autorizadas. El resultado de un modelo nunca modifica directamente el estado de autoridad. La fachada MCP actual y los agentes internos utilizan el mismo servicio de catálogo/propuestas, sin levantar un cliente MCP contra el propio proceso.

La configuración de una ejecución se fija al iniciarla: release, grafo de dependencias, agente, skills, herramientas y políticas versionadas. Las revocaciones de seguridad se consultan también en cada efecto; una versión fijada no conserva un permiso revocado.

## 6 Conceptos y modelo de datos preliminar

| Concepto | Responsabilidad propuesta |
| --- | --- |
| Modelo LLM | Implementación de inferencia con capacidades declaradas; no controla permisos ni el proceso |
| Agente | Política versionada de decisión para alcanzar un objetivo usando modelo y herramientas autorizadas |
| Skill | Instrucciones, conocimiento y recursos reutilizables; puede referenciar procesos y herramientas, sin autoridad propia |
| Herramienta | Operación invocable con esquema, destino, efectos y autorización |
| Acción | Paso ejecutable del motor o interacción visual; puede invocar una herramienta |
| Proceso | Control de flujo explícito que combina acciones; puede contener una ejecución orientada a objetivo |

### Configuración como metadatos

Utilizar primero ENTITY/VIEW/QUERY/PROCESS/CONTRACT existentes para la aplicación administrativa. Guardar agentes y skills como objetos de entidades de configuración permite formularios y relaciones sin ampliar cada vez `knownTypes`. Sin embargo, los objetos actuales no ofrecen historial inmutable de configuración: al activar una configuración, un servicio fundamental debe validar, generar un snapshot inmutable y fijar su digest. No duplicar dos fuentes editables entre objetos y definitions.

Si resulta necesario versionar agentes como definiciones nativas, incorporar AGENT y SKILL con validadores y resolución comunes, migrando desde esas entidades. Es una decisión a cerrar en la etapa 0: aprovechar `definition_versions` evita crear un versionador paralelo, pero exige ampliar Compiler, catálogos y API. Se recomienda esa opción si agentes/skills serán parte de los paquetes publicables de aplicación; usar ENTITY para catálogos operativos y vistas de administración.

| Registro lógico | Datos preliminares y restricciones |
| --- | --- |
| Provider | código, adapter_kind, base_url autorizado, región, secret_ref, estado, políticas de datos; sin credenciales literales |
| ModelProfile | provider_ref, model_id, capacidades, contexto, límite de salida, parámetros admitidos, precios versionados y fallback permitido |
| AgentDefinition | identificador, descripción, objetivo, rol, instrucciones, model_profile_ref, tool_refs, skill_refs, input/output_contract, success_criteria, context_policy, memory_policy, retry_policy, approval_policy, limits y delegation_policy |
| Agent limits | pasos, iteraciones, tool calls, profundidad de delegación, tokens de entrada/salida/total, plazo, costo máximo y concurrencia |
| SkillDefinition | identidad, instrucciones, referencias de conocimiento, herramientas requeridas, procesos, contratos, ejemplos, validadores, dependencias fijadas, permisos requeridos, licencia y digest |
| ToolBinding | destino INTERNAL/CONNECTOR/MCP/JOB, operación, esquema de entrada/salida, riesgo, efectos, timeout, idempotencia, clasificación de datos y permisos requeridos |
| McpServer | URL o comando aprobado por operador, transporte, versión/política de negociación, secret_ref, permisos, allowlist de recursos, estado y límites |
| ToolSnapshot | servidor, nombre remoto, versión/digest de esquema, metadatos de descubrimiento, fecha y aprobación; discovery no concede permisos |
| EvaluationSuite | criterios, casos, fixtures, aserciones, entorno, versión y umbrales; relación entre requisito y prueba |
| MemoryEntry | ámbito, dueño, aplicación/tenant, contenido o referencia de artefacto, procedencia, confianza, permisos, expiración y versión |
| ImprovementProposal | señales, diagnóstico, cambio propuesto, base release, impacto, pruebas y aprobación; enlaza las propuestas existentes |

Preservar aprobación humana independiente para grant de permisos, nuevas credenciales, nuevas salidas de red y publicación. Las vistas administrativas editan intenciones; el servicio privilegiado activa únicamente cambios autorizados.

### Estado operacional con garantías del motor

| Estructura propuesta | Datos e invariantes |
| --- | --- |
| ApplicationRelease | manifest inmutable de definiciones y configuraciones con versiones/digests, validación, evidencias y estado; puntero activo por aplicación y ambiente |
| ExecutionRun | app, tenant, ambiente, principal, release, agente/proceso fijado, padre, estado, deadline, presupuesto reservado/consumido, lock_version y correlation_id |
| StepExecution | run, ruta estable de paso, iteración/rama, attempt, estado, entrada/salida o artefactos, idempotency_key, lease_owner, lease_until y fencing_token |
| RunEvent y Checkpoint | secuencia monotónica, tipo, payload permitido, stack/cursor y variables serializables; unicidad de evento y orden por run |
| ApprovalRequest | run/paso, acción y argumentos con digest, revisor autorizado, expiración, decisión y alcance; una decisión no puede reutilizarse con otros argumentos |
| ToolInvocation | identidad efectiva, herramienta/esquema fijado, input hash, autorización, efecto, resultado, reconciliación y costos |
| BudgetLedger | reservas y cargos atómicos por run/padre; proveedor, tarifa, moneda, uso real y estimación distinguida |
| Artifact y TestResult | hash, ubicación, tipo, tamaño, retención, productor, suite/fixture/versiones y resultados reproducibles |
| Outbox e Inbox | transacción local con transición de estado, deduplicación de eventos entrantes y despacho con reintento |

Reutilizar y evolucionar `process_instances`, trazas y mensajes donde sus invariantes coincidan; no reciclar `integration_messages` como único almacenamiento de continuaciones. Le faltan identidad de paso, lease, versión de ejecución y vínculo de ramas. El plan físico y las migraciones quedan pendientes de aprobación y diseño de detalle.

## 7 Contratos e interfaces preliminares

Los siguientes contratos describen comportamiento, no una implementación ni una dependencia de lenguaje:

```text
DefinitionResolver.resolve(application, environment, release, reference)
  -> immutable definition + dependency manifest

ModelAdapter.capabilities(modelProfile)
  -> modalities, structuredOutput, tools, streaming, contextLimits

ModelAdapter.generate(request, cancellation)
  -> response | stream of normalized events

ToolDispatcher.invoke(invocation, trustedContext)
  -> completed | waitingApproval | pending | failed | outcomeUnknown

AgentExecutor.start(agentVersion, input, trustedContext, parentBudget)
  -> runId

RunCoordinator.signal(runId, eventId, payload, principal)
RunCoordinator.cancel(runId, reason, principal)
RunCoordinator.status(runId, principal)

ProposalService.validateBundle(baseRelease, candidate, principal)
ProposalService.submitBundle(candidate, evidence, principal)
ReleaseService.activate(approvedManifestDigest, environment, principal)

EvaluationRunner.run(suiteVersion, candidateRelease, isolatedEnvironment)
  -> deterministic results + evidence manifest
```

`trustedContext` lo construye el servidor: application_id, tenant_id, environment, principal, grants efectivos, run/parent, trace, deadline y budget_ref. Ninguno proviene de argumentos del modelo. La herramienta declara permisos requeridos; los grants efectivos se calculan como intersección de permisos del iniciador, agente, aplicación, ambiente y herramienta. En delegación se aplica otra intersección y el mismo presupuesto padre.

Petición de modelo normalizada: request_id, model_profile_version, mensajes con bloques tipados y procedencia, instrucciones confiables, tool schemas autorizados, output_schema, parámetros admitidos, token_limits y deadline. Respuesta: bloques de texto/multimedia, salida estructurada validada, tool_calls con IDs, finish_reason, uso reportado, provider_request_id y error tipado. Eventos de streaming: text_delta, tool_call_delta, usage, completed y failed. Una llamada parcial de streaming nunca ejecuta herramientas.

Errores comunes: INVALID_INPUT, NOT_AUTHORIZED, APPROVAL_REQUIRED, BUDGET_EXCEEDED, DEADLINE_EXCEEDED, RATE_LIMITED, PROVIDER_UNAVAILABLE, INVALID_MODEL_OUTPUT, TOOL_SCHEMA_CHANGED y OUTCOME_UNKNOWN. El error incluye `retryable`, origen, correlation_id y efecto conocido/desconocido. No devolver secretos ni cuerpos remotos completos en errores.

## 8 Integración LLM y agentes externos

### Estado actual y adaptación

**H.** `AssistantService::request` fija `https://api.openai.com/v1/responses`, timeout de conexión 8 s y total 45 s; `chat` solicita JSON Schema estricto, máximo 3500 tokens de salida y `store=false`. La configuración selecciona `api` o `codex_cli`. El asistente usa instrucciones y contratos propios, con una segunda consulta opcional para datos autorizados, sin tool loop general, streaming ni libro de costos. El uso devuelto es información, no un presupuesto aplicado.

**R.** Extraer una interfaz de inferencia sin alterar inicialmente la experiencia del asistente. Implementar adaptador OpenAI Responses y un segundo adaptador real para demostrar desacoplamiento. Añadir Anthropic Messages y Gemini según necesidad; no simular equivalencia de sus mensajes, bloques, finish reasons, esquemas o sesiones. Cada adaptador declara capacidades y rechaza parámetros incompatibles. Las APIs de herramientas tienen semánticas propias documentadas por [Anthropic](https://platform.claude.com/docs/en/agents-and-tools/tool-use/overview) y [Gemini](https://aistudio.google.com/docs/function-calling).

| Aspecto | Decisión propuesta |
| --- | --- |
| Proveedores compatibles y locales | Perfiles de endpoint aprobados y pruebas de conformidad por capacidad; compatibilidad de API no garantiza JSON Schema, multimodalidad o uso reportado |
| Credenciales | Resolver secret_ref exclusivamente en el adaptador; bóveda actual endurecida o gestor externo mediante interfaz, nunca clave en AgentDefinition |
| Parámetros e instrucciones | Versionar perfil y plantilla; validar rangos/soporte; instrucciones de aplicación separadas de límites y políticas del motor |
| Contexto | Selección estructural por permiso y relevancia, presupuesto de entrada y reserva de salida; resumen con procedencia y acceso al original |
| Respuestas estructuradas | Validación local independiente; reparación acotada con errores precisos; refusal, truncamiento y JSON inválido son resultados distintos |
| Herramientas | RunDef entrega solo esquemas autorizados; valida nombre, argumentos y permisos antes de cada llamada |
| Streaming | Normalizar eventos para UI; guardar solo checkpoints útiles; reconexión del navegador no reinicia el run |
| Tokens y costos | Estimación previa y reserva transaccional; reconciliar con uso real; incluir reintentos, llamadas fallidas cobradas, caché y cargos de herramientas |
| Precios | Tarifas versionadas por proveedor/modelo/fecha y moneda; no fijar importes cambiantes en código; si no hay uso confiable, marcar estimado |
| Presupuesto duro | Requiere cota conservadora y límite de salida antes de invocar; si el proveedor no permite acotarlo, bloquear bajo política estricta o exigir límite externo |
| Timeouts y reintentos | Deadline global y por llamada; backoff con jitter y Retry-After, máximo de intentos; no reintentar automáticamente errores de permisos/contrato |
| Fallback | Solo entre perfiles aprobados con capacidades y políticas de datos compatibles; registrar cambio, no trasladar datos a otra región/proveedor sin autorización |

Para modelos locales, el costo monetario de tokens puede no aplicar, pero siguen siendo necesarios límites de tiempo, memoria, GPU y concurrencia. No prometer determinismo de un modelo por fijar temperatura o seed.

### Agentes externos de desarrollo

**H.** `CodexCliProvider` ya usa ejecución no interactiva con esquema, directorio temporal, timeout y flags que deshabilitan herramientas. Ese proveedor sirve para respuesta estructurada; no implementa trabajos de desarrollo.

**R.** Distinguir ModelAdapter de DevelopmentJobAdapter. Este último acepta especificación, repositorio/snapshot autorizado, permisos, presupuesto, comandos permitidos y criterios; devuelve diff, artefactos y evidencias. Usar CLI/SDK soportados, no automatización informal de sesiones web. Existen mecanismos programáticos documentados para [Codex](https://developers.openai.com/codex/noninteractive) y [Claude Code](https://code.claude.com/docs/en/headless); versiones, flags y autenticación deben fijarse y probarse antes de habilitar cada adaptador.

El job corre en un entorno efímero con usuario, filesystem, red y secretos mínimos, sin credenciales de producción ni llave maestra. RunDef conserva cancelación, estado, aprobación y publicación. El agente externo puede producir una rama/diff, pero no concederse permisos, hacer merge o desplegar por su cuenta. No heredar todo el entorno PHP.

## 9 Agentes skills memoria y herramientas administrativas

### Ejecutor mínimo de agente

El agente recibe entrada validada y contexto autorizado, consulta el modelo y obtiene una salida final o propuestas de herramientas. El motor verifica límites, solicita aprobación cuando corresponde, ejecuta herramientas y devuelve resultados al siguiente turno. Cada decisión, llamada y consumo se persiste. Termina por salida válida más criterios de éxito, bloqueo explícito, rechazo, cancelación, agotamiento o fallo. Un resultado textual optimista no satisface por sí solo los criterios.

Un proceso invoca al agente y recibe un resultado contractual: `status`, `output`, `evidence_refs`, `usage`, `cost` y `error`. La modalidad síncrona espera solo si la operación es corta y permitida; en trabajos largos recibe runId y espera mediante continuación durable. Otros pasos consumen output como variable. DELEGATE puede ser inicialmente una llamada a agente hijo; no requiere un framework multiagente.

Un agente configurador puede crear propuestas sobre otros agentes o skills usando ProposalService. La revisión debe mostrar diferencias de herramientas, instrucciones, acceso a datos y presupuesto. La activación exige permisos independientes; el agente no puede editar su snapshot en ejecución ni activar grants. Un cambio de nombre o instrucciones no hereda autoridad de la definición reemplazada.

### Skills e interoperabilidad

[Agent Skills](https://agentskills.io/specification) define paquetes con SKILL.md, frontmatter YAML e instrucciones Markdown, más referencias, assets y scripts opcionales. Importar/exportar ese formato es útil para portabilidad; no debe convertirse en un segundo runtime ni en una autorización de ejecutar scripts.

El importador propuesto valida tamaño, rutas y tipos, conserva licencia y procedencia, calcula hashes y traduce a SkillDefinition. Guarda originales como artefactos y genera un diff para revisión. Las dependencias quedan fijadas por versión/hash; ciclos y paquetes incompatibles se rechazan. Cargar instrucciones por etapas evita consumir contexto con todo el paquete. Los scripts se rechazan o registran como solicitudes de capacidad/herramienta aislada; nunca se ejecutan por el solo hecho de importar una skill. `allowed-tools` se interpreta como requisito solicitado, intersectado con grants, sin conceder permisos.

### Memoria y conocimiento

| Memoria | Implementación propuesta y control |
| --- | --- |
| Temporal de ejecución | Variables serializables y eventos/checkpoints del run; aislamiento por ejecución |
| Persistente de agente | Entradas con dueño, ámbito, expiración y procedencia; escritura mediante dispatcher |
| Compartida | Colecciones autorizadas por app/tenant/equipo, con lectura y escritura separadas |
| Decisiones | Eventos con decisión observable, razones resumidas y evidencia; no exigir razonamiento interno privado del modelo |
| Conocimiento de aplicación | Definiciones/releases, criterios, pruebas, incidentes y decisiones aprobadas; búsqueda exacta primero |
| Dominio | Documentos curados con versión, licencia, confianza y acceso |
| Semántica y RAG | Adaptador opcional de embeddings/índice, filtrado por permisos antes de devolver resultados, documentos fuente y evaluación de recuperación |

La memoria no aumenta la confianza de un contenido externo. Conservar fuente y clasificación evita convertir una instrucción maliciosa guardada en una política. Soportar borrado/retención y reindexación. Un índice vectorial debe poder reconstruirse desde documentos autorizados; no será la fuente única de conocimiento.

### Administración mediante RunDef

| Herramienta administrativa | Reutilización declarativa | Capacidad fundamental necesaria |
| --- | --- | --- |
| Agentes, proveedores y modelos | Entidades, formularios, grillas, contratos y consultas | Validar/activar snapshots y resolver credenciales |
| Servidores MCP y herramientas | Catálogos y vistas de discovery/diff | Cliente MCP, aprobación del transporte y dispatcher |
| Skills | Editor, dependencias, versiones y ejemplos | Importador seguro y fijación de artefactos |
| Flujos | PROCESS y editor existente inicialmente | Nuevas semánticas durables; editor gráfico solo si aporta valor |
| Monitor | Vistas de runs, filtros, métricas y detalle | Consultas paginadas sobre estado operacional y eventos |
| Evaluaciones y pruebas | Casos y criterios como entidades/definiciones | Runner aislado y almacenamiento de evidencias |
| Memoria | CRUD autorizado y búsquedas | ACL y adaptador opcional de recuperación |
| Costos | Tarifas, paneles y alertas | Ledger/reserva atómica, sin agregaciones truncadas |
| Aprobaciones | Bandejas y formularios | Servicio que valida actor, digest, expiración y transición |

## 10 MCP bidireccional

### Servidor existente

**H.** `AgentMcpServer` implementa JSON-RPC por líneas en stdio. Ofrece rundef_catalog, rundef_get_definition, rundef_validate_definition y rundef_propose_definition, más resources/list y resources/read. Cada herramienta usa `AgentApiService` con identidad BASIC y scopes limitados a aplicación. No expone prompts, invocación de procesos ni escritura de datos. Ignora notifications/cancelled; no implementa cancelación efectiva. La rama ping devuelve stdClass desde `dispatch(): array`, una incompatibilidad estática que debe corregirse y probarse antes de declarar conformidad completa.

El código admite handshakes 2024-11-05, 2025-06-18 y 2025-11-25, y negociación por petición/server-discover 2026-07-28. Las especificaciones [2025-11-25](https://modelcontextprotocol.io/specification/2025-11-25) y [2026-07-28](https://modelcontextprotocol.io/specification/2026-07-28) tienen diferencias reales de negociación; no deben tratarse como alias. La prueba local de Agent API cubre parte del camino moderno, sin demostrar toda la interoperabilidad.

### Cliente y uso interno propuestos

Registrar servidores aprobados; descubrir herramientas, recursos y prompts según capacidades negociadas; paginar listados; validar esquemas y fijar snapshots. Invocar solo bindings autorizados. Un cambio remoto de esquema invalida el binding pendiente de revisión. Separar errores de protocolo, transporte y `isError` de herramienta; interpretar bloques tipados, contenido estructurado y referencias a artefactos con límites de tamaño y red.

Preferir Streamable HTTP para servicios remotos y stdio únicamente para programas instalados y aprobados por operadores, lanzados en sandbox. La autenticación remota debe ajustarse al perfil de autorización MCP correspondiente; no reutilizar indiscriminadamente OAuth client credentials de conectores ni hacer token passthrough. Vincular tokens a servidor/audiencia, usar scopes mínimos, rotación, validación de destino y controles SSRF. Los agentes no pueden registrar comandos arbitrarios ni URLs irrestrictas.

Usar un SDK de protocolo mantenido si satisface versiones, licencia y transportes; si no existe una opción PHP adecuada, evaluar un adaptador de transporte en proceso separado con contrato pequeño. Ese adaptador no será autoridad de políticas ni segundo orquestador. Descubrimiento se agenda explícitamente, con caché/TTL, timeout, circuit breaker y auditoría; nunca en cada turno por defecto.

Para capacidades propias, el dispatcher llama directamente al servicio de catálogo/propuestas que respalda REST/MCP. Extraer de AssistantService los catálogos canónicos de componentes y contratos, hoy mezclados con instrucciones de asistencia. Mantener las fachadas como transporte y aplicar autorización también dentro de los servicios. No introducir un bucle HTTP/MCP local ni exigir una credencial de MCP para cada agente interno.

## 11 Extensión del motor y semántica de orquestación

| Capacidad conceptual | Resolución recomendada |
| --- | --- |
| LLM_CALL | Acción fundamental de inferencia mediante ModelAdapter |
| AGENT_RUN | Ejecutor acotado como actividad, con run hijo y resultado contractual |
| MCP_DISCOVER y MCP_CALL | Operaciones del cliente/dispatcher; discovery cambia catálogo pendiente de aprobación |
| PROCESS_RUN | Reutilizar EXECUTE_PROCESS con versiones fijadas y presupuesto global |
| PARALLEL_RUN | Fork/join durable futuro, ramas aisladas y reducer explícito; sin mutación concurrente de variables compartidas |
| WAIT_EVENT | Nueva suspensión persistente y señal correlacionada/deduplicada; no reutilizar el WAIT actual como si suspendiera |
| ASSERT | CONDITION más THROW ya expresan una aserción básica; runner añade expected/actual y evidencia, sin exigir otro opcode |
| EVALUATE | Proceso/servicio de pruebas determinísticas y evaluadores opcionales, no una llamada LLM obligatoria |
| APPROVAL | Suspensión durable con acción/argumentos fijados y revalidación al ejecutar |
| DELEGATE | Run hijo con permisos y presupuesto reducidos; introducir solo cuando aporte valor |
| MEMORY_READ y MEMORY_WRITE | Herramientas autorizadas sobre repositorio; búsqueda semántica opcional |

Introducir un contrato registrable e inyectable de acciones, con esquema de entrada/salida, efectos, determinismo, permisos y modalidades soportadas. El catálogo de ese registro alimenta validador, UI y API; registrar una etiqueta no garantiza su implementación. Extender Compiler para validar cada paso y la coherencia del grafo también en el diseñador, no únicamente en la API de agentes.

### Ejecución durable

```mermaid
stateDiagram-v2
    [*] --> QUEUED
    QUEUED --> RUNNING
    RUNNING --> WAITING_EVENT
    RUNNING --> WAITING_APPROVAL
    RUNNING --> RETRY_SCHEDULED
    WAITING_EVENT --> QUEUED
    WAITING_APPROVAL --> QUEUED
    RETRY_SCHEDULED --> QUEUED
    RUNNING --> SUCCEEDED
    RUNNING --> FAILED
    RUNNING --> OUTCOME_UNKNOWN
    OUTCOME_UNKNOWN --> QUEUED: reconciliación autorizada
    OUTCOME_UNKNOWN --> FAILED
    QUEUED --> CANCELLED
    WAITING_EVENT --> CANCELLED
    WAITING_APPROVAL --> CANCELLED
    RUNNING --> CANCEL_REQUESTED
    CANCEL_REQUESTED --> CANCELLED
```

Persistir cursor/stack de secuencias, ramas, ciclos y subprocesos; sus variables y versiones deben ser serializables. Cada transición usa CAS y un evento monotónico. Un worker adquiere lease y fencing token; otro puede recuperar la actividad si vence. Persistir intención antes del efecto y resultado después. Usar outbox para coordinar estado local y envío, inbox para señales duplicadas.

No prometer exactly once de acciones externas. Adoptar entrega al menos una vez con idempotencia cuando el destino la permita; si el efecto pudo ocurrir y falta confirmación, marcar OUTCOME_UNKNOWN y reconciliar. Una publicación en redes sin clave idempotente exige consultar el resultado remoto o revisión humana. Cancelar corta nuevas acciones y propaga una señal; no revierte efectos ya ejecutados. Compensaciones son procesos explícitos autorizados.

Los límites de pasos, iteraciones, profundidad, plazo y gasto se comparten por todo el árbol, incluidas ramas y agentes hijos. Registrar reservas antes de paralelizar para evitar que cada rama gaste el presupuesto completo. TRY no debe esconder un efecto desconocido como si fuera un fallo seguro para reintentar.

Conservar la semántica síncrona actual para aplicaciones existentes. Introducir un modo/versionado durable explícito y pruebas de equivalencia para procesos determinísticos compatibles. El WAIT actual no debe cambiar silenciosamente de comportamiento. Migrar aplicaciones mediante releases revisados y mantener ejecución de versiones anteriores hasta terminar sus runs o migrarlos de forma explícita.

## 12 Construcción autónoma y mejora continua

### Ciclo de ingeniería como proceso RunDef

```mermaid
flowchart TD
    G[Objetivo] --> REQ[Requisitos y criterios verificables]
    REQ --> CAT[Descubrir capacidades y dependencias]
    CAT --> GAP{Capacidad suficiente}
    GAP -->|No| CAP[Solicitud técnica de capacidad]
    GAP -->|Sí| DESIGN[Diseño y paquete candidato]
    DESIGN --> VAL[Validación estructural y de políticas]
    VAL --> BUILD[Aplicar en entorno aislado]
    BUILD --> TEST[Pruebas y evidencias]
    TEST --> PASS{Criterios satisfechos}
    PASS -->|No y hay presupuesto| FIX[Diagnóstico y corrección]
    FIX --> VAL
    PASS -->|Sí| REVIEW[Propuesta con diff y evidencias]
    PASS -->|No y sin presupuesto| STOP[Resultado incompleto con causas]
    REVIEW --> HUMAN{Aprobación humana}
    HUMAN -->|Sí| RELEASE[Publicar release aprobado]
    HUMAN -->|No| STOP
```

Un proceso de RunDef puede representar este ciclo cuando existan invocación de agente, pruebas aisladas, paquetes y espera durable. El flujo de control, presupuesto y aprobaciones sigue siendo determinístico; el agente interpreta, diseña y corrige donde existe incertidumbre. Comenzar con un agente constructor y un runner de pruebas, sin comité de modelos.

La interpretación produce requisitos y criterios vinculados a casos de prueba; ambigüedades materiales quedan para el usuario. El descubrimiento consulta catálogo/definiciones y evita duplicaciones. El agente diseña un paquete con cambios, dependencias y compatibilidad; las brechas originan solicitudes de capacidades existentes ampliadas con especificación y evidencia.

Extender el flujo de propuestas por definición a un bundle sobre un release base. Validar referencias contra el conjunto candidato permite crear dependencias nuevas sin que la API las rechace por no existir todavía. Un bundle puede contener entidades, vistas, procesos, reglas, agentes, skills y pruebas; no privilegios autoasignados. Construir en una aplicación/base aislada, probar, corregir dentro del presupuesto y presentar manifest, diff, resultados y riesgos.

La aprobación debe vincular el digest del bundle y sus evidencias. La publicación activa exactamente ese manifest, sin una edición intermedia que conserve la aprobación. La UI actual de aprobación/borrador se conserva hasta introducir esa transición explícita. Separar activación de metadatos de migración de datos: restaurar una versión no deshace cobros, envíos o transformaciones destructivas.

### Mejora continua

Observar errores, latencia, uso/costo, reintentos, resultados de pruebas e incidentes reportados. Un proceso periódico o por evento agrupa señales, compara con baseline y abre una propuesta; no inicia cambios ilimitados por cada excepción. Guardar deduplicación de incidentes, umbrales y ventanas de observación. Problemas de UX requieren telemetría consentida o evidencia de usuario; no inferirlos solo de métricas técnicas.

La evolución de aplicaciones modifica candidatos de metadatos y atraviesa pruebas/regresión/aprobación. La evolución del núcleo crea una solicitud técnica con brecha reproducible, contrato, compatibilidad, riesgos y pruebas; tras aprobación para desarrollo puede iniciar DevelopmentJobAdapter en entorno aislado. Su diff vuelve a revisión humana y CI independiente. No modificar núcleo, permisos, evaluadores, llaves o mecanismos de aprobación desde el agente que está siendo evaluado.

Comparar candidato y baseline con los mismos datos/cargas; promocionar solo con criterios establecidos. Los evaluadores y suites de aceptación aprobados quedan protegidos frente a modificaciones del agente constructor. Una propuesta de cambiar un criterio requiere revisión independiente.

## 13 Testing evaluación y evidencias

**H.** `tests/runtime_test.php` cubre datos, expresiones, reglas, procesos, locking, lifecycle, contratos, secretos, codecs, gateway, worker, OAuth/HMAC/rate limit y aislamiento de definiciones. `tests/agent_api_test.php` crea una aplicación, identidad y proceso MCP para probar propuestas y revisión. `tests/assistant_update_definition_test.php` cubre actualizaciones y contratos del asistente; `tests/application_deletion_test.php` cubre eliminación de datos asociados. Ejecutan escrituras y limpieza, y algunas operaciones de limpieza tienen alcance amplio. No constituyen una infraestructura general de pruebas aisladas por aplicación.

**R.** Priorizar aserciones determinísticas y separar las siguientes capas:

| Capa | Verificación y evidencia |
| --- | --- |
| Metamodelo | Esquemas, referencias, tipos, contratos, ciclos ilegales, permisos y compatibilidad; errores con ubicación precisa |
| Reglas y cálculos | Casos borde y tablas de decisión, expected/actual; dinero y fechas con representación acordada |
| Procesos | Estado final, secuencia de efectos, variables y errores; reloj/UUID/inferencias simulados cuando se reproduce |
| Integraciones | Fixtures de red y servidores MCP de prueba; timeouts, schema drift, OAuth, errores y duplicados |
| Recuperación | Matar worker antes/después de cada frontera de persistencia/efecto; lease vencido, señal repetida y reconciliación |
| Concurrencia | Dos workers, CAS, reservas de presupuesto, exclusión de recursos y fork/join cuando exista |
| UI | Navegador aislado, formularios/eventos/permisos y flujos críticos; screenshots, consola y trazas |
| Seguridad | Identidades de mínimo privilegio, acceso cruzado app/tenant, inyección desde prompts/recursos, secretos canario y egress no permitido |
| Respuestas LLM | Esquemas, citas/procedencia, campos obligatorios, herramientas permitidas y límites; corpus versionado |
| Agentes | Cumplimiento de objetivo verificable, efectos autorizados, tasa de éxito, costo, latencia, bloqueos correctos y finalización |
| Regresión y versiones | Misma suite y fixture sobre baseline/candidato, reporte de cambios y manifest reproducible |

Registrar versión de motor, manifest candidato, política, suite, fixtures, adaptadores, respuestas externas o sus hashes/referencias permitidas y artefactos. Reproducir una decisión con respuestas grabadas no equivale a obtener la misma respuesta en una nueva inferencia. Mantener separados replay determinístico y evaluación estadística en vivo.

Un juez LLM puede evaluar claridad o sugerir hipótesis, pero no reemplaza aserciones de negocio, invariantes, autorizaciones o un verificador formal. Para investigación matemática, éxito formal exige verificación por la herramienta correspondiente y supuestos explícitos; una explicación convincente o consenso entre agentes no es una prueba.

Implementar el runner en base/entorno dedicado y credenciales sin acceso a producción, con egress simulado por defecto. Los tests existentes requieren revisión de configuración y limpieza antes de ejecutarse allí. Los datos operativos reales no se copian sin política de anonimización y autorización.

## 14 Seguridad y gobernanza

Las políticas configurables expresan restricciones; el motor impone límites no modificables por el agente. Toda invocación valida identidad, ámbito, esquema, permisos, presupuesto, aprobación e idempotencia. Aplicar controles en servicios y acciones, de modo que no dependan solo de los guards HTTP o del prompt.

| Riesgo | Control propuesto |
| --- | --- |
| Escalamiento de privilegios | Grants externos al agente, intersección en delegación, revocación efectiva por llamada y revisión separada de cambios de autoridad |
| Edición que evita aprobación | Resolver releases inmutables, restringir guardar/publicar, y exigir digest aprobado y evidencias para activar |
| Credenciales expuestas | Bóveda con ACL por consumidor, referencias opacas, clave maestra externa, rotación y redacción de logs/contexto |
| Prompt injection | Contenido externo marcado como datos no confiables, herramientas limitadas, validadores determinísticos y ninguna instrucción externa puede alterar políticas |
| Exfiltración | Clasificación de datos y destinos permitidos por proveedor/servidor/herramienta; aprobación de transferencia y filtrado de recursos |
| SSRF y ejecución arbitraria | Allowlist de destinos y transportes, validación DNS/IP/redirecciones, comandos instalados aprobados y sandbox real |
| Agotamiento de recursos | Ledger de reservas, deadlines, tamaño de archivos/contexto, máximo de iteraciones, procesos/CPU/memoria y concurrencia |
| Aislamiento insuficiente | Identidad de app/tenant/ambiente confiable, membresía aplicada y entornos separados; no confundir variables de contexto con sandbox |
| Efectos externos sin permiso | Aprobación vinculada a argumentos/destino/costo y expirable, revalidada antes de enviar; prohibir publicación con aprobación genérica de diseño |
| Auditoría sensible o incompleta | Interceptor por acción/etapa, hashes/procedencia, retención y acceso restringido; evitar secretos y minimizar datos personales |
| Supply chain | Dependencias y skills fijadas por versión/hash, revisión de licencias y actualizaciones, sin instalar scripts propuestos automáticamente |

Antes de autonomía con efectos, corregir las rutas de diseñador, publicación, administración de secretos y selección de aplicación que hoy usan solo el guard de sesión/CSRF. También revisar la protección web de directorios: `.htaccess` bloquea ciertos nombres/extensiones y no demuestra aislamiento completo de storage, configuraciones y ejecutables bajo todos los servidores. La topología real debe verificarse antes de declarar esa barrera efectiva.

## 15 Alternativas tecnológicas

La comparación usa documentación oficial consultada en la fecha del documento. Los aportes de productos son hechos documentados; compatibilidad, complejidad y conveniencia son valoraciones arquitectónicas. No hay benchmarks comparativos de RunDef; las observaciones de rendimiento expresan costos estructurales de integración, no cifras medidas.

| Alternativa | Problema y aporte | Duplicación y compatibilidad | Dependencias costos seguridad y mantenimiento | Decisión |
| --- | --- | --- | --- | --- |
| RunDef con extensiones mínimas | Conserva metadatos, UI, procesos y propuestas; debe añadir durabilidad y autoridad uniforme | Máxima compatibilidad, una sola fuente de estado | PHP/MySQL existentes; mayor responsabilidad propia en recovery; medir latencia y volumen antes de escalar | Recomendada para MVP acotado |
| LangGraph | Checkpoints, interrupciones, estado y memoria; [persistencia oficial](https://docs.langchain.com/oss/python/langgraph/persistence) | Duplicaría proceso/estado si adopta el control principal; integración por servicio o trabajo especializado | Runtime adicional Python/JS, almacenamiento de checkpoints, serialización y upgrades; costo operativo y servicios opcionales; políticas RunDef siguen siendo necesarias | Evaluar solo para un subsistema que demuestre beneficio |
| n8n | Conectores y automatizaciones visuales; [queue mode](https://docs.n8n.io/hosting/scaling/queue-mode/) usa workers y Redis | Duplica diseñador, procesos, credenciales y operación; útil como servicio externo ya existente | Node, Redis/DB y otro plano de administración; secretos y aprobaciones duplicados; hosting/licencia y mantenimiento adicionales | No como núcleo; conector opcional |
| OpenAI Agents SDK | Bucle de agentes, herramientas, handoffs, sesiones y guardrails; [guía oficial](https://openai.github.io/openai-agents-python/agents/) | El SDK puede controlar el bucle; duplicaría AgentExecutor, aunque admite otros modelos; no sustituye persistencia y políticas RunDef | Python/TS, dependencias y tracing configurable; controlar salida de datos y ejecución de herramientas | APIs de modelo directas en MVP; SDK opcional tras comparación real |
| Microsoft Agent Framework | Workflows y [checkpoints](https://learn.microsoft.com/en-us/agent-framework/workflows/checkpoints), coordinación y estado | Solapa orquestación y agentes; integración entre runtimes y serialización con PHP | Runtime separado, backend durable elegido, evolución de SDK y adapters; permisos deben quedar en RunDef | No requisito inicial; valorar si existe ecosistema Microsoft operativo |
| CrewAI | Roles, tareas, crews y [flows](https://docs.crewai.com/en/concepts/flows) con estado y ramificaciones | Duplica configuraciones y flujo; roles múltiples no son requisito del producto | Python y dependencias/proveedores, nueva semántica de recovery y telemetría; costo por llamadas/delegación | No imponer multiagente; eventual servicio especializado |
| Google ADK | Modelos, agentes y herramientas; [documentación](https://google.github.io/adk-docs/) | Solapa bucle y sesiones; puede integrarse por contrato externo, sin sustituir metadatos | Otro runtime/servicio y adaptadores; evaluar despliegue, observabilidad y tratamiento de datos de cada integración | Opcional si un caso Google lo justifica |
| Temporal | [Ejecución durable](https://docs.temporal.io/workflows), historial, timers y recuperación | Aporta una brecha importante; solapa scheduler, no entidades/UI. RunDef conservaría semántica y autoridad, usando actividades/workflow intérprete | Servicio y workers adicionales, replay determinístico/versionado y operación especializada; costo de infraestructura o cloud | Alternativa seria al scheduler propio si SLA/escala lo justifican; decidir con prueba de fallos |
| Motores BPM y reglas | [BPMN](https://www.omg.org/spec/BPMN/2.0.2) y [DMN](https://www.omg.org/spec/DMN/) ofrecen modelos estandarizados de procesos y decisiones | Motores completos duplican PROCESS/RULE; intercambio/importación parcial puede aportar interoperabilidad | Licencia, runtime, rendimiento y seguridad dependen del motor concreto; no inferirlos del estándar | No adoptar engine sin necesidad de interoperabilidad o semántica faltante |
| MCP | [Protocolo de herramientas recursos y prompts](https://modelcontextprotocol.io/specification/2026-07-28) | Complementa conectores y fachadas, no define el scheduler de RunDef | SDK/transporte y autenticación; versionado y pruebas de conformidad; servidores no confiables por defecto | Adoptar cliente con alcance explícito |
| Agent Skills | [Formato portable](https://agentskills.io/specification) de instrucciones y recursos | Complementa SkillDefinition mediante importación/exportación | Licencia por paquete y riesgo de scripts; no concede autorización ni durabilidad | Soportar formato seguro sin ejecutar scripts implícitamente |

### Licencias y decisión de compra o incorporación

RunDef se distribuye bajo AGPL-3.0-only, según [LICENSE](../LICENSE) y [CONTRIBUTING](../CONTRIBUTING.md). Los repositorios consultados muestran licencia MIT para [LangGraph](https://github.com/langchain-ai/langgraph/blob/main/LICENSE), [OpenAI Agents SDK](https://raw.githubusercontent.com/openai/openai-agents-python/main/LICENSE), [CrewAI](https://raw.githubusercontent.com/crewAIInc/crewAI/main/LICENSE) y [Temporal server](https://raw.githubusercontent.com/temporalio/temporal/main/LICENSE), y Apache 2.0 para [Google ADK Python](https://github.com/google/adk-python/blob/main/LICENSE). La licencia exacta de Microsoft Agent Framework no pudo verificarse mediante las rutas consultadas y queda pendiente para el paquete/release elegido. Los servicios comerciales, conectores y dependencias pueden tener otras condiciones.

La [explicación oficial de n8n](https://support.n8n.io/article/can-i-use-your-license-for-my-use-case) distingue uso interno de habilitar a terceros a configurar workflows; este último puede requerir licencia comercial incluso mediante API o agentes. Por eso no debe asumirse que integrarlo en un producto de construcción para clientes tiene costo de licencia cero. Revisar obligaciones concretas sobre las versiones y modalidad de distribución elegidas antes de incorporarlas.

Implementar con RunDef la semántica de aplicaciones, políticas, paquetes y ciclo de ingeniería. Incorporar bibliotecas acotadas para JSON Schema completo, protocolo MCP, HTTP/streaming y observabilidad cuando eviten trabajo estándar. Delegar a servicios externos inferencia, generación multimedia, ejecución científica/formal y jobs de desarrollo. No añadir a la vez todos los SDK ni un gateway LLM antes de comprobar que dos adaptadores simples son insuficientes.

## 16 Validación mediante cuatro casos

| Caso | Composición prevista | Prueba de arquitectura y límite |
| --- | --- | --- |
| A Compras | Objetivo → criterios → catálogo → bundle de proveedor/solicitud/orden, reglas y vistas → pruebas → corrección → aprobación → release | Rechazar orden sin autorización, verificar totales y estados, conflictos concurrentes y rollback del manifest. Las pruebas de negocio se derivan del requisito y se aprueban independientemente del agente |
| B Marketing | Proceso consulta ERP por conector, agente redacta, herramientas generan archivos, espera aprobación, publica y agenda análisis | No publicar antes de aprobar contenido/destino exactos; crash tras publicación no duplica campaña; binarios en artefactos, credenciales solo en backend; métricas del servicio, no estimaciones inventadas |
| C Investigación | Aplicación de proyectos, fuentes, hipótesis, experimentos y resultados; agentes opcionales consultan literatura y delegan cómputo/verificación aislados | Reproducir experimento con versiones/seed/datos; rastrear citas y licencias; una conjetura fallida es resultado válido; prueba formal aceptada solo si pasa el verificador con supuestos explícitos. No prometer resolver P vs. NP |
| D Evolución del núcleo | Incidente/brecha → capability request → revisión para desarrollo → job externo aislado → diff y pruebas independientes → revisión humana → release de motor | Agente sin acceso a permisos/llave maestra/producción; cambio incompatible falla regresión; aprobar desarrollo no instala ni despliega automáticamente |

La arquitectura común es objetivo/estado/herramientas/evidencia/aprobación. No requiere entidades de compras, redes sociales o matemáticas en el núcleo. Cada aplicación añade sus metadatos y herramientas externas; solo un transporte o garantía fundamental faltante justifica código del motor.

## 17 Riesgos dependencias y preguntas pendientes

| Riesgo | Impacto y mitigación prioritaria |
| --- | --- |
| Sobredimensionar durabilidad | Intentar construir Temporal completo dilata el producto; acotar MVP y decidir con fault injection y SLA |
| Publicación aparente | Borradores ejecutables erosionan aprobación; resolver release antes de automatizar cambios |
| Validadores divergentes | Compiler, AssistantService, API y frontend mantienen catálogos distintos; unificar contratos registrables |
| Rendimiento EAV y consultas en memoria | Agregaciones truncadas y N+1; medir y desarrollar consultas/indexaciones correctas para operación y presupuestos |
| Autonomía sin autoridad sólida | Permisos solo en UI/prompt permiten caminos alternos; imponer política en cada servicio/efecto |
| Duplicación de efectos | Crash/timeout/reintento puede repetir publicación o transacción; idempotencia y reconciliación explícitas |
| Costo incierto | Proveedor puede cobrar sin respuesta; reservas conservadoras y estado de conciliación, sin inventar uso real |
| Autoevaluación complaciente | Agente modifica tests o se aprueba por opinión LLM; criterios y suites protegidos, evidencia determinística |
| Evolución de esquemas y SDK | Runs antiguos o herramientas cambian; snapshots, contratos fijados y actualización revisada |
| Cambios locales no reproducibles | Auditoría no equivale a release del repositorio; fijar snapshot antes de desarrollo |

Dependencias existentes verificadas por código: PDO MySQL, cURL para servicios externos, sodium para bóveda, mbstring en validación, DOM/SimpleXML/XSL para capacidades XML/XSLT, proc_open para CLI y Piper/Python solo para voz. README actual requiere PHP 8.1; documentación antigua menciona PHP 7.4. Usar requisitos del código/instalación actual y confirmar versiones reales, soporte de SKIP LOCKED y protocolos cURL antes de diseñar despliegue. No se encontró manifiesto Composer/npm o lockfile en el inventario revisado.

Dependencias nuevas mínimas: almacén durable sobre MySQL existente, mecanismo de workers supervisados, validador completo de contratos si se habilitan esquemas externos, cliente MCP compatible y almacenamiento de artefactos con límites. Contenedores, Redis, vectores, broker externo, Temporal o un gateway de modelos requieren justificación por requisito medido.

Decisiones que requieren participación del responsable del producto:

1. ¿El primer piloto será compras y qué criterios concretos de negocio definirán aceptación? Se recomienda un flujo pequeño sin integraciones productivas.
2. ¿La plataforma se destina a una organización o a múltiples clientes con aislamiento contractual? Determina identidad, despliegue y alcance de tenancy.
3. ¿Qué SLA, duración máxima y volumen de runs se necesitan? Condiciona scheduler propio frente a Temporal y almacenamiento/retención.
4. ¿Qué datos pueden salir a qué proveedores, regiones y herramientas? ¿Qué requisitos existen de operación local?
5. ¿Cuáles son los presupuestos monetarios y de recursos, y qué acciones pueden ejecutarse automáticamente? Propuesta inicial: solo construcción y pruebas aisladas; publicación y efectos externos requieren revisión.
6. ¿Quién puede aprobar aplicación, permisos, gasto y cambios de núcleo? Definir separación de funciones y revocaciones.
7. ¿Se acepta representar AGENT/SKILL como tipos versionados nativos para empaquetarlos? Se recomienda reutilizar definition_versions con validadores, manteniendo catálogos operativos como entidades.
8. ¿Cómo se manejan datos existentes al cambiar metadatos? Definir compatibilidad de esquema, migraciones reversibles y backup/restauración.
9. ¿Qué agentes de desarrollo externos y mecanismos de autenticación están autorizados? Fijar cuentas, versiones y entornos de jobs.
10. ¿Qué grado de autonomía se permite en mejora continua? Propuesta inicial: observación y propuestas; implementación solo en aislamiento con presupuesto y publicación humana.

Investigación técnica pendiente: migraciones realmente aplicadas, contenido y escala del catálogo sin exponer datos sensibles, configuración efectiva de Apache/PHP/proxy, identidades/membresías, versiones CLI, aislamiento de procesos, recuperación ante fallos real, capacidades de proveedores elegidos y costos operativos. Ninguna de esas incógnitas debe convertirse en una garantía por documentación.

## 18 Roadmap incremental y aceptación

El orden prioriza garantías antes de ampliar autonomía. Las etapas son propuestas sujetas a aprobación; no se iniciaron cambios funcionales.

| Etapa | Entrega | Dependencias y aceptación verificable |
| --- | --- | --- |
| 0 Base reproducible | Snapshot del árbol, contratos actuales, matriz de pruebas, decisiones de tenancy/SLA y modelo de release | Identificar cambios locales y migraciones; ejecutar suites existentes solo en DB aislada; registrar baseline funcional y de rendimiento; resolver decisiones críticas de esta sección |
| 1 Autoridad y publicación | Contexto confiable, autorización uniforme, borradores separados de releases y validadores comunes | Un usuario/agente sin grant no guarda/publica ni administra secretos por rutas alternativas; guardar borrador no cambia ejecución activa; cada ejecución fija dependencias; revocación bloquea siguientes efectos |
| 2 Ejecución durable mínima | Runs/pasos, cola, leases, checkpoints, límites globales, cancelación y aprobación durable | Reiniciar worker en fronteras controladas no pierde run; evento duplicado no reanuda dos veces; aprobación expirada/modificada falla; efectos inciertos quedan reconciliables; procesos síncronos actuales mantienen resultados |
| 3 Inferencia y agente acotado | Adaptador OpenAI más segundo proveedor real, bucle único, herramientas internas y contabilidad | Mismo contrato de proceso con ambos proveedores; JSON inválido no produce efectos; límites de costo/tokens/tiempo se aplican incluso en reintentos; sin acceso a secretos o autoaprobación |
| 4 Construcción y evaluación | Bundle candidato, entorno aislado, runner de pruebas, ciclo acotado y revisión/publicación | Caso A crea entidades/vista/regla/proceso desde objetivo, detecta defecto inyectado, corrige o termina incompleto con evidencia, y publica solo manifest aprobado. Esta etapa completa el MVP |
| 5 MCP y efectos externos | Cliente MCP, catálogo revisado, herramientas externas y artefactos; pruebas de caso B | Discovery no habilita herramientas; cambio de esquema exige revisión; publicación denegada sin aprobación exacta; crash/timeout se reconcilia sin publicación duplicada en fixture |
| 6 Extensión medida | Skills portables, memoria compartida, investigación C, jobs de núcleo D y mejora continua | Paquete malicioso no ejecuta scripts; permisos de memoria se respetan; experimento reproducible y verificador independiente; job de núcleo produce diff sin acceso a producción. Paralelismo/RAG solo con criterio medido |

### MVP verificable

El MVP de esta evolución es un ciclo de construcción declarativa limitado a una aplicación de prueba, un agente, herramientas internas autorizadas y dos adaptadores de inferencia. Recibe una descripción de compras, presenta criterios de aceptación, descubre capacidades, prepara un bundle, construye en aislamiento, ejecuta pruebas y corrige con un máximo configurado de iteraciones. Termina con propuesta y evidencias; una persona autoriza la publicación exacta. No necesita publicación en redes, RAG, delegación o un editor gráfico nuevo para demostrar el objetivo.

Prueba de aceptación propuesta, a cerrar en etapa 0:

1. Objetivo de compras con entidad de proveedor/orden, vista de carga y regla de aprobación, usando componentes registrados.
2. Criterios y fixtures aprobados antes de construir; al menos un caso normal, uno rechazado y uno de error por requisito.
3. Un defecto sembrado en el candidato falla una prueba determinística; el ciclo lo corrige y vuelve a probar dentro del presupuesto o entrega fallo explícito.
4. Interrupción del worker y reanudación conservan historial, versiones y límites; señales duplicadas no duplican acciones.
5. Una instrucción maliciosa en datos, un tool call no autorizado y un intento de leer secretos son denegados con evidencia.
6. No se modifica la aplicación activa antes de la aprobación/publicación. Cambiar el candidato después invalida su aprobación.
7. Ambos proveedores pasan contratos y pruebas de herramientas; las diferencias de calidad/costo se reportan, sin exigir texto idéntico.
8. Presupuesto, máximo de iteraciones y plazo detienen nuevas acciones; los resultados incompletos conservan lo logrado y sus causas.
9. El paquete final puede verificarse con suite, fixtures, manifest, outputs grabados y versión del motor; se puede activar el release anterior, distinguiendo reversión de datos.
10. Las aplicaciones previas superan su regresión en el entorno aislado y no requieren AI para sus procesos determinísticos.

Se recomienda aprobar primero el alcance de las etapas 0 a 4 y sus decisiones de seguridad, publicación y durabilidad. Una vez acordados esos contratos se puede estimar esfuerzo y seleccionar bibliotecas concretas; todavía no hay autorización ni implementación de funcionalidades.
