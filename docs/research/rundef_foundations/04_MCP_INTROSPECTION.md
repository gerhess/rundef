# MCP e introspección semántica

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
