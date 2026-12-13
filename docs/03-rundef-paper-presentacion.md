# RunDef

## Plataforma declarativa para construir aplicaciones empresariales ejecutables

### Resumen

RunDef es una plataforma para diseñar, configurar y ejecutar aplicaciones de negocio a partir de definiciones declarativas. En lugar de implementar cada pantalla, entidad, regla, proceso e integración como código aislado, la aplicación se describe mediante un metamodelo común y es ejecutada por motores universales.

El enfoque permite que una misma plataforma modele escenarios muy distintos —gestión comercial, logística, recepción, depósitos, venta online o aplicaciones administrativas— sin atar el núcleo a un dominio específico. El código aporta capacidades generales; la configuración expresa el comportamiento particular de cada solución.

RunDef combina un diseñador visual, un runtime de ejecución, persistencia dinámica tipada, automatización de procesos, componentes de interfaz e integraciones empresariales. El resultado es una base para crear aplicaciones consistentes, versionables y extensibles sin duplicar lógica en cada proyecto.

Cada solución se organiza como una aplicación independiente. El usuario ingresa primero a un panel de aplicaciones con tarjetas; al seleccionar una tarjeta, RunDef carga el contexto, las definiciones, los datos, las pantallas y las integraciones de esa aplicación. El menú de trabajo se genera con las pantallas configuradas y la configuración de reglas, funciones, procesos, entidades e integraciones queda disponible desde el acceso de configuración de la aplicación.

## El problema

Las aplicaciones empresariales suelen crecer como conjuntos de módulos independientes. Cada módulo termina definiendo sus propios formularios, estados, validaciones, eventos, APIs y reglas de seguridad. Con el tiempo aparecen duplicación, dependencias ocultas, procesos difíciles de auditar y cambios que requieren modificar muchas capas.

RunDef aborda ese problema separando dos responsabilidades:

- la plataforma implementa motores, capacidades técnicas y contratos de ejecución;
- cada aplicación define entidades, atributos, reglas, procesos, pantallas e integraciones mediante metadata versionada.

Esta separación permite reutilizar capacidades sin imponer un proceso de negocio único. Por ejemplo, el estado de un pedido, una recepción de camiones o una operación de depósito es un atributo configurable de la entidad; las reglas y procesos determinan cómo cambia y qué consecuencias produce.

## Principios de diseño

### Declarativo y ejecutable

Las definiciones no son documentación pasiva. Se validan, compilan y ejecutan mediante motores especializados. Una regla puede ser evaluada por un proceso, un evento puede dispararse ante un cambio de atributo y un endpoint externo puede invocar ese proceso con contratos y seguridad configurables.

### Capacidades universales

RunDef no contiene la lógica particular de un ERP, e-commerce o sistema logístico. Contiene capacidades reutilizables: persistencia, expresiones, reglas, queries, procesos, eventos, componentes visuales, autenticación e integración.

### Composición

Las aplicaciones se construyen componiendo definiciones existentes. Las pantallas pueden incluir componentes reutilizables de forma estática o dinámica, y los procesos pueden reutilizar reglas, funciones, queries y conectores.

### Trazabilidad

Las ejecuciones mantienen contexto, correlación, dependencias, historial y auditoría. Esto permite saber qué definición produjo un resultado y qué regla o integración intervino.

## Modelo funcional

El conocimiento de una aplicación se organiza en definiciones versionadas dentro de un namespace. Entre sus principales tipos se encuentran:

- **Entidades y atributos:** representan información de negocio, relaciones, colecciones, validaciones y atributos como estados.
- **Funciones y expresiones:** calculan valores mediante un árbol seguro de operaciones, referencias, variables y funciones registradas.
- **Reglas:** evalúan condiciones, devuelven resultados y explican las decisiones tomadas.
- **Procesos:** coordinan pasos, variables, consultas, creación y actualización de entidades, condiciones, eventos e invocación de conectores.
- **Eventos y ciclo de vida:** reaccionan ante acciones o cambios como `BEFORE_CREATE`, `AFTER_UPDATE` u otros eventos configurados.
- **Queries, métricas y dashboards:** consultan datos y los presentan como indicadores, grillas o visualizaciones.
- **Vistas, componentes y acciones:** describen pantallas, formularios, grillas, botones, diálogos, fragmentos dinámicos y eventos del frontend.
- **Endpoints, conectores, contratos y transformaciones:** definen comunicación con sistemas externos.

Una definición puede referenciar a otra por `namespace.code`. El compilador resuelve esas referencias, registra el grafo de dependencias y evita ejecutar definiciones inválidas o no publicadas.

## Experiencia de construcción

RunDef Studio ofrece un espacio visual para explorar el conocimiento, crear definiciones y editar sus propiedades. El diseñador de pantallas trabaja con componentes y bindings; permite configurar eventos como cambio, foco, clic, envío y respuesta del backend. Las acciones pueden modificar variables, navegar, abrir diálogos, ejecutar procesos, llamar reglas o montar componentes.

Los diálogos no están limitados a ABM. También pueden representar procesos, confirmaciones, selección de información o circuitos específicos. Las regiones y bloques dinámicos pueden aparecer según variables, reglas, permisos o resultados de procesos.

El mismo contexto de ejecución se comparte entre pantalla, componentes y backend mediante un protocolo explícito de variables, entradas, salidas y eventos. Esto evita depender de sesiones web como mecanismo implícito de comunicación entre bloques.

## Procesos, estados y reglas

RunDef no presupone que todas las entidades tengan estados. Cuando una entidad necesita un circuito, se define un atributo —por ejemplo `estado`— y se configuran reglas y procesos que lo utilizan. Así, un pedido puede pasar de `PENDIENTE` a `DEMORADO_CREDITO` y luego a `APROBADO`, mientras otra entidad puede utilizar estados completamente distintos o no tenerlos.

Los cambios pueden disparar validaciones antes de guardar, procesos posteriores, eventos de integración o actualizaciones de otras entidades. El resultado puede ser una decisión, una explicación, una modificación de datos o una espera asincrónica.

## Integración empresarial

La integración se modela como parte del mismo conocimiento declarativo.

### Entrada

Los `API_ENDPOINT` publicados reciben llamadas externas bajo `/api/external/...`. Cada endpoint puede definir método, ruta, formatos, autenticación, contratos, transformaciones, idempotencia, límite de consumo y destino a proceso o evento.

Se admiten JSON, XML y SOAP, incluyendo operaciones SOAP y generación de respuestas y faults. Las solicitudes asincrónicas se encolan y devuelven un identificador de mensaje.

### Salida

Los `CONNECTOR` describen operaciones contra servicios externos. El runtime soporta REST/HTTP, JSON, XML, SOAP, formularios, FTP/FTPS y SFTP/SCP. Un proceso puede invocar una operación de forma síncrona o encolarla para ejecución posterior.

### Seguridad

Los perfiles de autenticación soportan API Key, Bearer, Basic, Digest, OAuth2 Client Credentials, JWT HS256/RS256, HMAC, mTLS, WS-Security, credenciales planas sobre TLS y claves SSH. Los secretos, certificados, claves privadas y tokens OAuth se almacenan cifrados en una bóveda por ambiente.

### Contratos y transformaciones

Los contratos validan JSON Schema o XSD antes y después de una operación. Las transformaciones permiten identidad, mapping, templates y XSLT para adaptar formatos externos al modelo interno.

### Operación

La plataforma mantiene correlación, idempotencia, intentos, reintentos con backoff, dead-letter y trazas. El centro de operación permite inspeccionar mensajes y reprocesar fallos. También se publican especificaciones OpenAPI y WSDL a partir de endpoints configurados.

## Arquitectura técnica

RunDef está organizada en capas con responsabilidades separadas:

```text
Diseñador / Frontend Runtime
          │ JSON y acciones declarativas
HTTP Kernel, Router, Auth y CSRF
          │
Runtime API y Definition Repository
          ├─ Compiler y grafo de dependencias
          ├─ Data / Expression / Function / Rule Engines
          ├─ Query / Process / Event Engines
          ├─ Integration Gateway / Connector Engine / Worker
          ├─ Audit Logger y Execution Context
          └─ Capability Registry
          │
MySQL: metadata, objetos tipados, versiones, colas y trazas
```

El `ExecutionContext` unifica ambiente, aplicación, usuario, roles, permisos, tenant, parámetros, variables, entidad actual y trace ID. Los motores reciben este contexto para que una misma definición se comporte de forma consistente en una pantalla, una API, un proceso en segundo plano o una prueba.

La metadata se almacena separada de las instancias de negocio. El Data Engine administra objetos dinámicos con valores tipados, relaciones y optimistic locking, de manera que los motores no dependan de tablas específicas de un dominio.

## Módulos técnicos y capacidades

### Core HTTP, seguridad y repositorio de conocimiento

El núcleo HTTP concentra requests, routing explícito, respuestas JSON uniformes, errores y contenidos XML. Autenticación, sesiones y CSRF protegen Studio y las rutas administrativas; las APIs externas se mantienen separadas de la sesión web.

El repositorio de conocimiento administra identidad, namespace, tipo, metadata, estados, versiones y dependencias de cada definición. Las referencias legibles namespace.code se resuelven a identificadores estables, por lo que los nombres visibles pueden evolucionar sin romper relaciones internas.

### Compiler y Runtime IR

El compilador valida estructura, campos obligatorios, referencias, tipos de entrada y salida, nodos de expresión, pasos de proceso, contratos, formatos, operaciones de conectores y estrategias de autenticación. También detecta ciclos y restricciones de publicación. Una definición válida puede convertirse en una representación intermedia canónica; el runtime debe ejecutar definiciones publicadas y compiladas, mientras que el preview permite revisar cambios antes de habilitarlos.

### Data, Expression, Function y Rule Engines

El Data Engine abstrae creación, consulta, actualización y eliminación de objetos, validación de tipos, required, unique, referencias, colecciones, optimistic locking y eventos de ciclo de vida. Los motores superiores no construyen SQL ni conocen tablas funcionales.

El Expression Engine ejecuta un AST seguro con constantes, referencias, variables, operaciones aritméticas y lógicas, comparaciones, condicionales, colecciones y llamadas registradas. No utiliza eval ni permite código arbitrario. El Function Engine agrega funciones puras, entradas y salidas tipadas, límites de profundidad y control de recursión. El Rule Engine compone expresiones en decisiones con ramas then y else, y devuelve una explicación estructurada del resultado.

### Query, Process y Event Engines

El Query Engine interpreta consultas declarativas con filtros, proyección, ordenamiento, límites, agrupación y medidas COUNT, SUM, AVG, MIN y MAX. Las consultas pueden reutilizarse desde dashboards, procesos, funciones y APIs sin SQL libre.

El Process Engine ejecuta pasos mediante handlers registrados: variables, reglas, queries, creación y actualización de entidades, condiciones, eventos, retorno, errores controlados e invocación de conectores. El Event Engine publica eventos del runtime y resuelve suscriptores declarativos ante acciones, cambios de datos, finalización de procesos o mensajes externos.

### Frontend Runtime y Design System

El frontend utiliza servicios comunes de API, modales, notificaciones, loading y bindings. Un registro de componentes renderiza formularios, grillas, botones, diálogos, layouts, bloques reutilizables, métricas y dashboards desde metadata.

El contexto de interacción contiene estado local, variables, inputs, outputs y referencias al registro actual. Las acciones declarativas pueden asignar valores, emitir eventos, navegar, abrir diálogos, ejecutar procesos, reglas, funciones o queries, y montar o desmontar componentes. Así, el comportamiento de una pantalla se configura por componente sin crear JavaScript específico para cada formulario.

### Integration Gateway y Connector Engine

El Integration Gateway resuelve un endpoint publicado, negocia formato, autentica, valida contrato, transforma la entrada y despacha a un proceso o evento. Luego transforma la salida y serializa JSON, XML o SOAP, conservando correlación y errores.

El Connector Engine resuelve conector y operación, construye solicitudes, aplica headers, TLS, autenticación, timeout, retry y backoff, ejecuta la comunicación externa y decodifica la respuesta. La misma operación puede invocarse de forma síncrona o encolada.

### Secret Vault, contratos y transformaciones

La bóveda cifra secretos con una clave maestra por ambiente y sólo resuelve valores durante el uso. El administrador ve código, tipo y vencimiento, pero nunca el secreto. Allí se almacenan tokens, passwords, certificados, claves privadas y credenciales OAuth.

El Contract Validator valida JSON Schema y XSD para solicitudes y respuestas. El Transformation Engine ofrece identidad, mapping por rutas, defaults, casteos, templates y XSLT, aislando el modelo interno de los formatos externos.

### Queue, Worker y operación

Los mensajes de integración registran dirección, endpoint o conector, correlación, idempotencia, estado, intentos, request, response, error y trace ID. El worker reserva mensajes, ejecuta, registra cada intento y decide completar, reintentar o enviar a dead-letter.

El centro de operación permite consultar estados, inspeccionar intentos, ejecutar el worker y reprocesar fallos. También pueden aplicarse ventanas de rate-limit y protección antireplay para firmas HMAC mediante timestamp, nonce y almacenamiento temporal.

## Ciclo técnico de una operación

El flujo general es: definición editable, validación del Compiler, resolución de referencias y dependencias, publicación de versión, creación del ExecutionContext, ejecución del motor especializado y registro de auditoría, trace, historial y respuesta.

Los límites de profundidad, pasos, colecciones y tiempo de ejecución reducen ciclos y procesos no controlados. Los registries de capabilities, funciones, nodos, pasos, componentes y autenticación permiten incorporar capacidades nuevas sin alterar el lenguaje declarativo.

## Persistencia y extensibilidad

MySQL separa metadata, objetos dinámicos, valores tipados, relaciones, versiones, procesos, auditoría, mensajes de integración, intentos, tokens OAuth y controles de seguridad. Las migraciones incrementales permiten ampliar el runtime sin romper definiciones existentes. En escenarios de alto volumen pueden agregarse materializaciones e índices especializados manteniendo el mismo contrato declarativo.

Una extensión incorpora un handler técnico, declara entradas y salidas, registra validaciones y respeta el ExecutionContext, los límites de seguridad y la trazabilidad común. Esta frontera permite sumar proveedores de mensajería, formatos, componentes visuales o servicios internos sin convertir cada solución funcional en una modificación del núcleo.

## Funcionamiento interno del core

El core ejecuta definiciones mediante una cadena común. Una petición de usuario, una API externa, un evento o un worker crean o reciben un ExecutionContext. Este contexto contiene aplicación, tenant, ambiente, usuario, roles, permisos, parámetros, variables, locale, trace ID y límites de ejecución. Cada motor recibe el mismo contexto y devuelve un resultado estructurado; por eso una regla puede usarse indistintamente desde un formulario, un proceso o una integración.

El repositorio carga la definición publicada y el compilador verifica su tipo, payload, referencias y dependencias. Luego el runtime selecciona el motor correspondiente. El Data Engine resuelve datos; el Expression Engine evalúa valores; el Function o Rule Engine encapsula lógica reutilizable; el Process Engine coordina pasos; y el Integration Gateway adapta la entrada o salida externa. AuditLogger registra la ejecución, duración, estado y trace ID.

El contexto se trata como inmutable por defecto. Cuando un paso necesita una variable nueva, se crea una derivación del contexto mediante withVariable. De esta forma, los datos de una rama o de una iteración no se mezclan accidentalmente con otras ejecuciones.

## Árboles de expresiones

Las fórmulas no se guardan como texto para ejecutar. Se representan como árboles de nodos tipados, también llamados AST. Cada nodo declara su tipo y sus hijos. Los nodos básicos incluyen CONSTANT, VARIABLE y REFERENCE; los compuestos incluyen LOGICAL, COMPARISON, ARITHMETIC, CONDITIONAL, FUNCTION_CALL, RULE_CALL, QUERY_CALL y COLLECTION_OPERATION.

Una condición de crédito puede componerse con un nodo lógico AND que contenga una referencia a cliente.activo, una comparación entre el crédito disponible y pedido.total, y una comparación entre pedido.estado y una constante PENDIENTE. Cada comparación recibe sus propios subárboles aritméticos o de referencia.

La relación entre los árboles puede visualizarse así:

    PROCESO aprobar_pedido
    ├── QUERY obtener_cliente
    ├── FUNCTION credito_disponible
    │   └── EXPRESSION ARITHMETIC
    │       ├── REFERENCE cliente.limite_credito
    │       └── REFERENCE cliente.deuda_actual
    ├── RULE puede_aprobar_pedido
    │   ├── WHEN LOGICAL AND
    │   │   ├── FUNCTION credito_disponible
    │   │   └── COMPARISON >= pedido.total
    │   ├── THEN CONSTANT APROBADO
    │   └── ELSE CONSTANT DEMORADO_CREDITO
    └── CONDITION
        ├── TRUE: UPDATE_ENTITY pedido.estado
        └── FALSE: EMIT_EVENT pedido.demorado

La composición no copia la lógica: el proceso referencia la función y la regla por código calificado. El compilador registra esas dependencias y el runtime las resuelve contra la versión publicada.

El evaluador visita el árbol de forma recursiva y delega cada nodo en un handler registrado. AND y OR aplican cortocircuito; CONDITIONAL evalúa sólo la rama elegida; COLLECTION_OPERATION puede contar, filtrar, mapear, sumar o comprobar ANY y ALL. Las referencias recorren rutas del contexto como current, variables, parámetros o datos de la operación.

El motor impone profundidad máxima y presupuesto de pasos. También detecta divisiones por cero, operadores desconocidos y referencias no disponibles. Las llamadas a funciones, reglas y queries vuelven a sus motores respectivos, manteniendo una única semántica de contexto y límites.

## Árboles de funciones

Una función es una definición con entradas, salida y una expresión raíz. Al invocarla, el Function Engine carga la función publicada, crea un contexto derivado con sus argumentos como variables, verifica que no exista una llamada recursiva en la pila, evalúa su árbol mediante Expression Engine, devuelve el valor tipado y libera la pila.

Las funciones declaradas como cacheables pueden memorizar el resultado por definición y argumentos durante la ejecución. Esto es útil para cálculos puros y repetidos, sin convertir funciones con efectos laterales en operaciones cacheadas.

## Árboles de reglas y explicación de decisiones

Una regla posee una expresión when y dos subárboles de resultado: then y else. El Rule Engine evalúa when, selecciona una sola rama y evalúa su resultado. Una rama puede ser una constante, una fórmula, una llamada a función u otra regla.

El retorno incluye el código calificado de la regla, el valor obtenido, la condición evaluada y una explicación mínima del nodo decisor. Los procesos y los comportamientos de entidad pueden usar ese resultado para guardar una variable, continuar un circuito, mostrar una decisión o rechazar una operación BEFORE.

La pila de reglas impide recursión directa o indirecta. La validación del compilador registra las referencias para que el diseñador pueda mostrar qué reglas usa una definición y qué definiciones dependen de ella.

## Árboles de procesos

Un proceso es un árbol o secuencia de pasos con handlers declarativos. Cada paso tiene un type, un código opcional, entradas expresadas como nodos y, cuando corresponde, hijos. Los pasos principales son:

- SET_VARIABLE y EXPRESSION para calcular y guardar valores;
- FUNCTION y EVALUATE_RULE para invocar lógica;
- QUERY para obtener información;
- CREATE_ENTITY, UPDATE_ENTITY y DELETE_ENTITY para modificar datos;
- CONDITION con then_steps y else_steps para bifurcar;
- LOOP para iterar una colección con una variable local;
- TRY con catch_steps para errores controlados;
- EMIT_EVENT para publicar eventos;
- INVOKE_CONNECTOR para comunicación externa;
- WAIT, RETURN y THROW para controlar el circuito.

El Process Engine ejecuta los pasos en orden y agrega una entrada de history con código, tipo, resultado, rama y duración. CONDITION y LOOP llaman recursivamente al mismo ejecutor, mientras que TRY deriva un contexto con el error antes de ejecutar el bloque de captura. Cada paso consume presupuesto; si se supera el límite, el proceso termina con error controlado.

Un proceso puede terminar retornando un valor o una colección de variables. Si no retorna explícitamente, su resultado es null y el historial conserva igualmente lo ocurrido. Los pasos de integración pueden devolver aceptación asincrónica y un message_id, que permite continuar el circuito en el worker.

## Eventos y ciclo de vida

El Data Engine invoca EntityLifecycleEngine alrededor de operaciones de datos. Los comportamientos pueden configurarse para BEFORE_CREATE, AFTER_CREATE, BEFORE_UPDATE, AFTER_UPDATE, BEFORE_DELETE, AFTER_DELETE u ON_CHANGE. Cada comportamiento puede tener una condición, argumentos construidos con expresiones y una regla o proceso destino.

Una regla BEFORE puede marcar reject_on_false y bloquear la persistencia con un mensaje de negocio. ON_CHANGE sólo se ejecuta si el atributo configurado aparece entre los cambios. Event Engine, por su parte, mantiene suscriptores técnicos y handlers de procesos declarativos, con protección contra ciclos de eventos.

Este mecanismo permite que los estados y circuitos sean atributos y configuraciones de la aplicación, no convenciones codificadas en el núcleo. El core ofrece los eventos y su seguridad; la definición decide qué ocurre en cada entidad.

## Ejecución, errores y trazabilidad

Una excepción de validación, presupuesto, contrato, autenticación o proceso se convierte en un resultado de error según el canal. Las llamadas externas reciben un error JSON, XML o SOAP; las operaciones administrativas reciben una respuesta uniforme; los workers registran el intento y deciden retry o dead-letter.

La combinación de ExecutionContext, history, auditoría, dependencias y mensajes permite reconstruir una operación: quién la inició, con qué versión, qué variables y reglas se evaluaron, qué datos cambiaron, qué conector se llamó y cuál fue la respuesta.

## Seguridad y gobierno

La autenticación de usuarios utiliza sesiones seguras y protección CSRF para operaciones administrativas. Las APIs externas aplican la autenticación declarada por endpoint. Los permisos pueden intervenir a nivel de definición, acción, componente o proceso.

Las definiciones poseen estados y versiones. El compilador valida tipos, referencias, formatos, contratos, dependencias y capacidades disponibles. Sólo las definiciones publicadas y compiladas deben ejecutarse en producción. La separación entre configuración y secretos permite versionar el comportamiento sin exponer credenciales.

## Calidad y verificabilidad

El runtime cuenta con pruebas de persistencia dinámica, validación, fórmulas, reglas, procesos, ciclo de vida, componentes de integración, autenticación, codecs, idempotencia, OAuth, colas, rate limiting, antireplay y publicación de especificaciones. La regresión actual reúne 26 verificaciones exitosas.

## Posicionamiento

RunDef puede entenderse como una plataforma de aplicaciones configurables y ejecutables, situada entre un framework tradicional y un sistema low-code. Conserva la expresividad de un modelo de programación —funciones, reglas, procesos y capacidades registradas— y agrega el gobierno de un metamodelo común: dependencias visibles, versiones, contratos, trazabilidad e integración uniforme.

Su objetivo no es reemplazar el criterio del equipo de negocio o de ingeniería, sino ofrecer un lenguaje común para que ambos puedan definir, revisar y ejecutar aplicaciones empresariales con menos duplicación y mayor consistencia.

## Evolución prevista

La base actual permite evolucionar hacia:

- importación y sincronización de contratos OpenAPI/WSDL;
- más capacidades de colas y programación distribuida;
- métricas operativas y alertas de vencimiento de certificados;
- materialización optimizada para entidades de gran volumen;
- marketplace de componentes, capacidades y paquetes de dominio;
- despliegues versionados entre ambientes;
- herramientas de pruebas declarativas y simulación de circuitos.

## Conclusión

RunDef propone una forma coherente de construir aplicaciones empresariales: el dominio se expresa como definiciones versionadas, los motores ejecutan esas definiciones y las integraciones se comportan como procesos gobernados por contratos y seguridad. Esta arquitectura permite comenzar con un caso concreto y crecer hacia múltiples escenarios sin convertir cada nueva aplicación en una colección independiente de código, pantallas y APIs.
