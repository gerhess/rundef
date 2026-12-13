# RunDef — Relevamiento y arquitectura del MVP

## 1. Resumen ejecutivo

RunDef será una aplicación independiente. Dorla se utiliza únicamente como fuente de aprendizaje y de patrones técnicos. No existe dependencia de runtime, enlace simbólico ni acceso cruzado entre ambos proyectos.

El MVP demuestra que una aplicación concreta (Cliente, Producto y Pedido) puede definirse como metadata y ejecutarse mediante controladores, motores y componentes genéricos. No existen controladores, modelos ni componentes JavaScript específicos para esas tres entidades.

Principio rector:

> El código amplía capacidades universales; la configuración amplía soluciones.

## 2. Arquitectura detectada en Dorla

Dorla posee un front controller PHP que resuelve rutas por convención, un Registry como contenedor de servicios, Controller/Model base, Loader de modelos/vistas y un wrapper MySQLi. Las vistas PHP forman el layout y cargan módulos ES; AjaxService centraliza transporte y ModalService centraliza diálogos. Existe un WebComponent ABM que consume metadata y genera formularios/grillas.

Fortalezas:

- flujo MVC pequeño y comprensible;
- componentes AJAX, modal y ABM reutilizables conceptualmente;
- Bootstrap como lenguaje visual común;
- vistas livianas y módulos ES;
- metadata de campos como antecedente del runtime declarativo.

Acoplamientos/riesgos detectados:

- routing, autenticación, multi-base, CORS y bootstrap mezclados en `index.php`;
- rutas inferidas desde archivos/clases y métodos públicos sin catálogo explícito;
- Registry global sin contratos tipados;
- SQL armado manualmente y modelos conscientes de tablas físicas;
- errores HTML/JSON no uniformes;
- permisos aplicados de manera heterogénea por nivel/rol/controlador;
- autenticación y sesión ligadas a conceptos y dominios de Dorla;
- AjaxService depende de jQuery y cookies propias;
- ABM inspecciona tablas y está acoplado a endpoints `config/*`;
- BaseABM contiene replicación AMQ, una responsabilidad funcional;
- WebComponents incluyen estilos y decisiones funcionales internas;
- lógica ERP, AFIP, AMQ, sucursales y sincronización atraviesa capas genéricas.

## 3. Clasificación de componentes

### CORE REUTILIZABLE (como concepto)

- front controller y routing;
- Request/Response JSON;
- Controller base e inyección de servicios;
- acceso a base de datos;
- sesiones, autenticación y autorización;
- logging y manejo de excepciones;
- AjaxService, ModalService y LoadingService;
- layout Bootstrap y módulos ES;
- ABM/grilla/formulario dirigidos por metadata.

### CORE REUTILIZABLE CON REFACTOR

- `Action`/router: reemplazar descubrimiento de archivos por tabla de rutas explícita;
- `Registry`: reemplazar acceso mágico por contenedor pequeño con contratos;
- DB: PDO, parámetros preparados, transacciones y excepciones estructuradas;
- Loader: autoload PSR-4 simple, sin nombres de clase derivados de rutas;
- AjaxService: `fetch`, JSON uniforme, CSRF y errores tipados;
- ModalService: API por intención, sin dependencia obligatoria de jQuery;
- ABM: consumir metamodelo, no `INFORMATION_SCHEMA` ni tablas funcionales;
- permisos: recursos/acciones y reglas, no solamente niveles numéricos;
- layout: tokens CSS y componentes, no estilos embebidos por pantalla.

### LÓGICA FUNCIONAL DE DORLA — NO COPIAR

Ventas, compras, artículos, proveedores, clientes de Dorla, inventario, cajas, comprobantes, AFIP/ARCA, cuenta corriente, producción, presentaciones, AMQ, sincronización, reportes comerciales y reglas de sucursal.

### LEGACY / DESCARTABLE

- SQL concatenado;
- hashes MySQL heredados;
- `switch` funcionales extensos;
- rutas públicas implícitas;
- CORS abierto global;
- HTML de errores dentro de endpoints JSON;
- estilos y scripts específicos incrustados en vistas.

### DEPENDENCIAS TÉCNICAS

PHP 7.4, PDO MySQL, Apache/mod_rewrite, Bootstrap 4, Font Awesome y módulos ES nativos. El MVP evita Composer y Node para poder instalarse en el entorno existente; la arquitectura permite incorporarlos después.

## 4. Diagrama conceptual

```text
Browser
  └─ Frontend Runtime
      ├─ Screen/Form/Grid/Chart components
      ├─ Component + Action registries
      └─ Api/Modal/Loading/Notification services
            │ JSON
HTTP Kernel ─ Router ─ Auth/CSRF
            │
Runtime API Controller
  ├─ Definition Repository ─ Compiler ─ Runtime IR
  ├─ Data Engine
  ├─ Expression / Function / Rule Engine
  ├─ Query Engine
  ├─ Process / Event Engine
  ├─ Security Engine
  ├─ Analytics Engine
  └─ Audit / Dependency Graph / Capability Registry
            │
          MySQL
```

## 5. Estructura propuesta

```text
rundef/
├── app/                 # bootstrap y definiciones/packs semilla
├── config/              # configuración por ambiente, sin secretos versionados
├── database/            # esquema y migraciones
├── docs/                # arquitectura, contratos y guía
├── public/assets/       # runtime frontend y design tokens
├── src/
│   ├── Core/            # HTTP, DB, auth, logging
│   ├── Knowledge/       # definitions, compiler, graph
│   ├── Runtime/         # engines y execution context
│   └── Support/         # UUID, JSON, clock
├── storage/             # logs/cache/runtime IR
├── tests/               # pruebas sin framework externo
├── .htaccess
└── index.php
```

## 6. Metamodel V1

`definitions` proporciona identidad UUID estable, `code`, `namespace`, `type`, aplicación, versión, estado, herencia, metadata JSON y auditoría. Los objetos especializados se expresan mediante payload tipado compilable:

- Entity: atributos y relaciones;
- Expression: AST;
- Function/Rule: inputs, output y expresión;
- Query: source, filters, group, measures, sort, limit;
- Process: variables y pasos;
- Event: disparador y suscripciones;
- View: árbol de layout/componentes/bindings/acciones;
- Metric/Visualization/Dashboard;
- Connector/Transformation;
- Role/Permission;
- Theme/Skin;
- Capability.

Las referencias usan UUID o `namespace.code` resuelto a UUID durante compilación. Los nombres visibles nunca son claves.

## 7. Persistencia inicial

Estrategia híbrida:

- metadata normalizada en `definitions`, `definition_versions`, `definition_dependencies`;
- instancias dinámicas en `objects`;
- valores tipados en `object_values` (`string`, `integer`, `decimal`, `boolean`, `date`, `datetime`, `json`, `reference`);
- índices por entidad/atributo y columnas tipadas;
- relaciones N:N en `object_relations`;
- procesos en `process_instances` y `process_history`;
- auditoría en `execution_traces`;
- usuarios/roles/permisos en tablas propias del core.

El Data Engine es el único que conoce esta representación. Una futura estrategia materializada puede reemplazar entidades de alto volumen sin cambiar definiciones.

## 8. ExecutionContext

Contrato único: application, tenant, environment, user, roles, permissions, current entity/object, parameters, variables, locale, transaction y trace. Es inmutable por defecto; las variables locales se derivan mediante `withVariable`.

## 9. Runtime IR y compiler

El diseñador guarda JSON editable. El compiler:

1. valida esquema y tipos;
2. resuelve referencias;
3. registra dependencias;
4. detecta ciclos de funciones/reglas;
5. valida nodos y pasos mediante registries;
6. produce IR canónica versionada;
7. almacena errores o habilita publicación.

Solo definiciones `PUBLISHED` compiladas se ejecutan fuera del preview.

## 10. Engines

### Data Engine

CRUD genérico, validación de required/unique/type, relaciones, optimistic locking y eventos. No expone SQL.

### Expression Engine

AST seguro con CONSTANT, REFERENCE, VARIABLE, LOGICAL, COMPARISON, ARITHMETIC, FUNCTION_CALL, CONDITIONAL y COLLECTION_OPERATION. Handlers registrados evitan `eval` y grandes switches. Incluye límites de profundidad/pasos/colección.

### Function Engine

Funciones puras declarativas, argumentos tipados, memoización por ejecución, stack de llamadas y detección de recursión.

### Rule Engine

Evalúa condición y ramas declarativas, devuelve resultado y árbol de explicación con entradas y resultados hijos.

### Query Engine

Plan declarativo validado. En V1 opera sobre entidades mediante Data Engine, filtros AST, sort, limit y agregaciones COUNT/SUM/AVG/MIN/MAX/GROUP. No admite SQL libre.

### Process Engine

Registry de step handlers. V1: SET_VARIABLE, EVALUATE_RULE, QUERY, CREATE_ENTITY, UPDATE_ENTITY, CONDITION, EMIT_EVENT, RETURN y THROW. Mantiene estado e historial; el esquema contempla WAIT/retry/saga.

### Event Engine

Publica eventos del runtime y ejecuta suscripciones declarativas. V1 es síncrono; el contrato soporta cola futura.

### Integration Engine

Connectors registrados con configuración ambiental/secrets separados. HTTP será la primera capability; no se aceptan scripts arbitrarios.

### Security Engine

Autenticación con `password_hash`, sesión segura y CSRF. Autorización por permiso y, opcionalmente, Rule Engine para registro/atributo/componente/acción.

### Analytics Engine

Metric = query + expresión/agregación; Visualization = presentación. Dashboard solo compone visualizaciones.

## 11. Runtime API

Endpoints genéricos:

- `GET /api/runtime/catalog`
- `GET /api/runtime/view/{code}`
- `GET|POST|PUT|DELETE /api/runtime/data/{entity}[/{id}]`
- `POST /api/runtime/query/{code}`
- `POST /api/runtime/rule/{code}`
- `POST /api/runtime/process/{code}`
- `POST /api/runtime/action`
- `GET /api/runtime/dependencies/{definition}`
- `GET /api/runtime/trace/{id}`
- endpoints de Designer para drafts/validate/compile/publish.

Respuesta uniforme: `{success,data,effects,error,traceId}`.

## 12. UI Runtime y Component Registry

WebComponents genéricos: `dyn-screen`, `dyn-form`, `dyn-field`, `dyn-grid`, `dyn-card`, `dyn-modal`, `dyn-kpi`, `dyn-chart`. Cada tipo se registra con renderer, editor de propiedades y tipos compatibles. Bindings apuntan a atributos/variables/funciones/queries/contexto. Las reglas de UX pueden evaluarse en frontend, pero backend revalida seguridad y negocio.

## 13. Action Engine y servicios

Action handlers iniciales: EXECUTE_PROCESS, OPEN_VIEW, OPEN_MODAL, CLOSE_MODAL, SET_VALUE, REFRESH, SHOW_MESSAGE, CONFIRM y EMIT_EVENT. ModalService implementa info/success/warning/error/confirm/prompt. Notification, Navigation y Loading son servicios únicos consumidos por componentes.

## 14. Designer

IDE web con paleta, canvas, propiedades y tabs Data/Actions/Rules/Events/Dependencies/Preview. Drag & drop modifica un árbol JSON, nunca HTML. V1 permite crear/editar una vista, insertar container/row/column/card/form/grid/button/KPI/chart, configurar binding/props/acciones, guardar draft, validar y previsualizar.

## 15. Design System

Tokens CSS: colores, superficies, tipografía, espaciado, radio, sombra y densidad. Bootstrap aporta grid/utilidades; los componentes consumen tokens. Themes son definiciones, no CSS arbitrario.

## 16. Capability Registry

Cada capability declara código, tipos de entrada/salida, sync/async, determinismo y efectos. El registry permite descubrimiento y extensión sin modificar engines. Capacidades V1: NOW, UUID, ROUND, LENGTH, CONCAT y HTTP_CALL deshabilitada por defecto.

## 17. Versionado, dependencias y packs

Estados DRAFT/TEST/PUBLISHED/RETIRED. Publicar crea versión inmutable. El grafo registra referencias salientes/entrantes y bloquea publicación con dependencias inválidas. Packs son conjuntos de las mismas definiciones con orden Base → Pack → Vertical → Application → Customer Override.

## 18. Auditoría, observabilidad y explicación

Cada ejecución genera trace UUID, parent trace, definición/versión, inputs/outputs sanitizados, duración, resultado y error. Reglas conservan árbol explicativo. Logs JSON técnicos no sustituyen la auditoría funcional.

## 19. Testing declarativo

Los casos GIVEN/WHEN/THEN son definiciones TEST. El runner construye contexto aislado, ejecuta runtime y compara valores/trazas. Tests PHP adicionales validan seguridad y engines, no lógica de la demo.

## 20. Demo configurada

Un pack semilla define Cliente, Producto, Pedido e ItemPedido; vistas CRUD; selector/relation; función CreditoDisponible; regla PuedeAprobarPedido; query PedidosPorEstado; proceso AprobarPedido; métrica TotalPedidosPorEstado; dashboard. Todo se carga como metadata JSON, sin clases específicas.

## 21. Riesgos y mitigaciones

- EAV/performance: valores tipados, índices, paginación y futura materialización.
- lenguaje demasiado amplio: V1 pequeño con registries y límites.
- seguridad de expresiones: AST cerrado, sin eval/SQL/scripts.
- complejidad del diseñador: árbol y property editor antes que edición libre.
- referencias rotas: UUID, compiler y dependency graph.
- cambios productivos: versionado/publicación inmutable.
- loops/recursión: budgets de pasos/profundidad/tiempo.
- divergencia frontend/backend: backend autoritativo.
- observabilidad: trace desde la primera ejecución.

## 22. Orden de implementación

1. Core HTTP/config/DB/error/auth.
2. Esquema y Definition Repository.
3. ExecutionContext, registries y compiler mínimo.
4. Data + Expression engines.
5. Function + Rule + Query engines.
6. Process/Event/Audit.
7. Runtime API.
8. UI Runtime y servicios.
9. Designer V1.
10. Analytics/dashboard.
11. Pack demo y tests end-to-end.

## 23. Límites conscientes del MVP

WAIT persistente, colas, SAGA, conectores SOAP/SFTP, colaboración simultánea, materialización automática, DSL textual e IA quedan diseñados pero no completos. El MVP no simula estas capacidades: declara explícitamente cuáles están disponibles mediante Capability Registry.
