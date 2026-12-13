# Metamodelo de definiciones de RunDef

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
