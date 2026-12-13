# Evidencia, limitaciones y agenda de auditoría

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
