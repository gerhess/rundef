# Casos de ejecución y composición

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
