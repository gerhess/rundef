# Fundamentos matemáticos preliminares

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
