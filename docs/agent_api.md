# API de agentes de RunDef

RunDef expone una API REST versionada y un servidor MCP local por stdio para conectar agentes. Ambos comparten autenticación, catálogo, validación y flujo de revisión. Los agentes pueden leer definiciones, comprobar una propuesta sin guardarla y enviar una propuesta a revisión; no pueden publicar, ejecutar procesos, ni cambiar registros operativos.

## Credenciales

1. Seleccioná la aplicación en RunDef y abrí **Integraciones → Identidades**.
2. Creá una identidad con tipo **BASIC**, un código y una credencial secreta nueva.
3. Asigná únicamente los scopes necesarios:
   - `agent.catalog.read`: catálogo y capacidades.
   - `agent.definitions.read`: definiciones completas.
   - `agent.proposals.write`: enviar propuestas validadas a revisión.
4. Guardá la credencial en el gestor seguro del agente. RunDef almacena un hash y no vuelve a mostrarla. La creación de identidades con scopes `agent.*` requiere perfil administrador.

La autenticación usa HTTP Basic: usuario = código de identidad, contraseña = credencial. Usá HTTPS para toda conexión externa. Las credenciales se limitan a la aplicación indicada en la URL y tienen límites de solicitudes por identidad.

## Lectura

Todas las rutas llevan el prefijo `/api/agent/v1/apps/{application}`. `{application}` es el código de aplicación.

- `GET /catalog` — definiciones resumidas, tipos admitidos, capacidades de runtime, pasos de proceso, nodos de expresión y componentes visuales registrados.
- `GET /definitions/{namespace.code}` — definición completa y digest para detectar cambios concurrentes.
- `POST /validate` — recibe la misma estructura que `/proposals`; devuelve errores, validación y diferencias sin guardar nada.

No se incluyen registros operativos, secretos ni credenciales. La lectura de datos de negocio requiere un permiso separado y no forma parte de esta primera versión.

## Proponer una definición

`POST /api/agent/v1/apps/{application}/proposals`

Para crear:

```json
{
  "operation": "CREATE_DEFINITION",
  "definition": {
    "namespace": "demo",
    "code": "validar_peso",
    "type": "PROCESS",
    "name": "Validar peso",
    "description": "Validación propuesta por un agente",
    "payload": {"steps": []}
  }
}
```

Para actualizar, enviá la definición completa, su referencia y el digest recibido al leerla:

```json
{
  "operation": "UPDATE_DEFINITION",
  "target": "demo.validar_peso",
  "base_digest": "digest-devuelto-por-la-lectura",
  "definition": {
    "namespace": "demo",
    "code": "validar_peso",
    "type": "PROCESS",
    "name": "Validar peso",
    "description": "Definición completa actualizada",
    "payload": {"steps": []}
  }
}
```

RunDef revisa las referencias, la compilación, los pasos del proceso y los componentes visuales registrados. Una propuesta inválida o con referencias inexistentes se rechaza. Las propuestas válidas quedan en estado `PENDING` y devuelven su identificador. La validación previa devuelve `VALID` y no crea una fila en la bandeja.

## Revisión humana

Una persona administradora abre **Configuración → Asistente IA → Propuestas de agentes** para revisar los campos modificados, consultar la definición completa y la validación, y aprobar o rechazar. La aprobación vuelve a comprobar el digest y valida otra vez, pero conserva la propuesta como borrador separado: todavía no cambia la definición que usa el runtime. El botón **Abrir borrador en diseñador** cambia a la aplicación de la propuesta si hace falta y abre el borrador en el editor correspondiente. El usuario lo puede seguir editando y debe presionar **Guardar** para incorporarlo a las definiciones de la aplicación. La publicación sigue siendo una acción separada.

El asistente embebido de RunDef usa el catálogo del mismo servicio y envía las propuestas de creación, actualización y agregado de atributos a esta bandeja. Cuando una persona confirma **Enviar a revisión**, todavía no se modifica la definición; una persona administradora realiza la aprobación final. La aprobación prepara el borrador, y guardarlo desde el diseñador es una confirmación separada que sí modifica la definición.

## Autenticación de revisión

- `GET /api/agent/v1/review/proposals` — sesión de administrador.
- `POST /api/agent/v1/review/proposals/{id}` con `{"decision":"APPROVE"}` o `{"decision":"REJECT"}` — sesión de administrador y token CSRF.
- `GET /api/agent/v1/review/proposals/{id}/draft` — devuelve la definición aprobada y su diff para abrirla en el diseñador. Solo funciona para propuestas aprobadas y no guarda la definición.

La revisión tiene dos pasos humanos: primero se aprueba la propuesta en la bandeja; después, en el diseñador, se revisa y se presiona **Guardar** para incorporar la definición como borrador de la aplicación. El endpoint de borrador comprueba que la definición base no haya cambiado mientras se revisaba.

## Servidor MCP

El servidor se ejecuta localmente como proceso stdio y usa la misma base, scopes y servicio de API que las rutas REST. No requiere dependencias de terceros. Configurá una identidad BASIC dedicada y limitada a una sola aplicación.

Herramientas MCP:

- `rundef_catalog` — descubre las definiciones y contratos reales de runtime.
- `rundef_get_definition` — lee una definición completa y su digest.
- `rundef_validate_definition` — valida y muestra diferencias sin persistir.
- `rundef_propose_definition` — crea una propuesta `PENDING` para revisión administrativa.

También expone el catálogo y las definiciones como recursos `rundef://`. Las herramientas de propuesta no aprueban ni aplican cambios.

Configuración de ejemplo para un cliente MCP que pueda lanzar procesos locales:

```json
{
  "mcpServers": {
    "rundef": {
      "command": "/usr/bin/php8.2",
      "args": ["/path/to/rundef/scripts/mcp-server.php"],
      "env": {
        "RUNDEF_MCP_APPLICATION": "workspace",
        "RUNDEF_MCP_IDENTITY": "codex_agent",
        "RUNDEF_MCP_SECRET": "SECRETO_DE_LA_IDENTIDAD"
      }
    }
  }
}
```

No guardes el secreto en un repositorio compartido. Configuralo en el gestor de secretos o en la configuración privada del cliente. El proceso escribe exclusivamente mensajes MCP por stdout; los errores de inicio van por stderr.

El servidor stdio acepta la versión MCP moderna `2026-07-28` mediante `server/discover` y los handshakes heredados `2025-11-25`, `2025-06-18` y `2024-11-05`. Para clientes remotos, usá la API REST con HTTPS; el servidor MCP de esta versión está pensado para clientes que lanzan un proceso local.

## Operaciones deliberadamente no expuestas

Esta primera interfaz no ofrece lectura de registros de negocio, escritura de registros, borrado de definiciones ni ejecución de reglas o procesos. Esas acciones necesitan contratos específicos de permisos, aislamiento y auditoría, y no deben inferirse a partir de `agent.proposals.write`.
