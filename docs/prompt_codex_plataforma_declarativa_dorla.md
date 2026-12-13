# Prompt para Codex — Plataforma Declarativa Basada en el Core de Dorla

## Contexto general

Quiero crear una **aplicación nueva e independiente** tomando como punto de partida el core/framework técnico actual de Dorla.

**NO se debe modificar Dorla.**

Dorla debe utilizarse únicamente como:

- fuente de infraestructura probada;
- referencia arquitectónica;
- origen de componentes genéricos reutilizables;
- base para copiar y refactorizar el framework actual.

La nueva aplicación debe evolucionar hacia una **plataforma genérica de construcción de sistemas empresariales mediante configuración**, donde la lógica funcional no se programe específicamente para cada solución.

La arquitectura conceptual debe responder a este principio:

> **El código amplía las capacidades universales del motor.  
> La configuración amplía las soluciones.**

La aplicación final debe funcionar como una **base de conocimiento ejecutable**.

---

# 1. Arquitectura actual de Dorla que debe analizarse

Dorla actualmente posee aproximadamente:

## Frontend

- JavaScript.
- WebComponents.
- Bootstrap.
- AjaxService genérico para comunicación con backend.
- Vistas HTML/PHP que en muchos casos funcionan solamente como esqueletos mínimos.
- WebComponents que obtienen información mediante AJAX/API y construyen dinámicamente la interfaz.
- Componentes reutilizables.
- Modales.
- Grillas.
- Formularios.
- Servicios y helpers frontend.

## Backend

- PHP.
- Arquitectura MVC.
- Controllers.
- Models.
- Servicios auxiliares.
- APIs JSON.
- Persistencia MySQL.
- Autenticación.
- Autorización.
- Helpers.
- Manejo de configuración.
- Logging.
- Manejo de errores.

Codex debe inspeccionar el proyecto real y validar esta descripción.

---

# 2. Regla fundamental: Dorla no debe modificarse

No implementar esta plataforma dentro del proyecto Dorla existente.

La estrategia debe ser:

```text
Dorla actual
    ↓
analizar core/framework reutilizable
    ↓
clasificar infraestructura y lógica funcional
    ↓
copiar/adaptar únicamente infraestructura genérica
    ↓
crear proyecto nuevo
    ↓
desarrollar allí la plataforma declarativa
```

Dorla debe permanecer funcional e independiente.

La nueva aplicación tampoco debe depender en runtime de Dorla.

Incorrecto:

```text
Nueva Plataforma
    ↓
requiere Dorla ejecutándose
```

Correcto:

```text
Dorla
    ↓
extracción/copia inicial del core
    ↓
Nuevo Core Independiente
    ↓
Nueva Plataforma
```

A partir de ese momento ambos proyectos evolucionan independientemente.

---

# 3. Clasificación inicial del código Dorla

Antes de copiar código, clasificar todo lo inspeccionado en:

1. **CORE REUTILIZABLE**
2. **CORE REUTILIZABLE CON REFACTOR**
3. **LÓGICA FUNCIONAL DE DORLA**
4. **LEGACY / DESCARTABLE**
5. **DEPENDENCIAS TÉCNICAS**

Ejemplos de elementos potencialmente reutilizables:

## Frontend

- infraestructura de WebComponents;
- clases base;
- lifecycle;
- AjaxService;
- manejo común de requests;
- manejo de responses;
- loading;
- ModalService;
- NotificationService;
- manejo de errores;
- componentes de grillas realmente genéricos;
- helpers;
- autenticación/sesión frontend;
- Bootstrap;
- layout general.

## Backend

- router;
- Controller base;
- Model base;
- conexión a base de datos;
- acceso a datos genérico;
- respuestas JSON;
- autenticación;
- autorización base;
- logging;
- configuración;
- exceptions;
- helpers;
- middleware si existe;
- utilidades.

No copiar como core:

- ventas;
- compras;
- artículos;
- proveedores;
- clientes;
- inventario;
- cajas;
- facturación;
- AFIP;
- cuenta corriente;
- reportes funcionales;
- lógica comercial específica;
- controllers funcionales;
- models funcionales.

Criterio:

> **¿Este código serviría para construir cualquier tipo de aplicación?**

Si la respuesta es NO, no debe considerarse parte del core nuevo.

---

# 4. Libertad de refactor

La aplicación nueva puede refactorizar profundamente el core copiado.

No conservar compatibilidad con lógica histórica de Dorla cuando eso comprometa el nuevo diseño.

Ejemplos:

Si `AjaxService` está acoplado a formatos particulares de Dorla:

- generalizarlo;
- crear `RuntimeAjaxService`;
- separar transporte de lógica funcional.

Si un WebComponent base depende de conceptos del ERP:

- extraer una clase base limpia.

Si `ControllerBase` contiene lógica funcional:

- separar infraestructura de negocio.

El objetivo NO es crear “Dorla 2”.

El objetivo es crear un **framework/runtime declarativo genérico**.

---

# 5. Objetivo conceptual

La nueva plataforma debe funcionar como una:

# EXECUTABLE BUSINESS KNOWLEDGE PLATFORM

o conceptualmente:

# DECLARATIVE APPLICATION RUNTIME

Toda solución construida sobre ella debe describirse mediante conocimiento estructurado.

La plataforma debe permitir definir por configuración:

- datos;
- entidades;
- atributos;
- relaciones;
- expresiones;
- funciones;
- resolvers;
- reglas;
- decisiones;
- consultas;
- procesos;
- workflows;
- eventos;
- acciones;
- pantallas;
- formularios;
- grillas;
- popups;
- botones;
- navegación;
- métricas;
- estadísticas;
- dashboards;
- gráficos;
- integraciones;
- transformaciones;
- seguridad;
- permisos;
- temas;
- skins;
- validaciones;
- comportamiento visual.

El runtime interpreta esas definiciones.

No generar código PHP o JavaScript específico por aplicación.

---

# 6. Principio arquitectónico principal

Ejemplo incorrecto:

```text
Necesidad:
Calcular riesgo de un cliente.

Solución:
Crear calcularRiesgoCliente.php
```

Ejemplo correcto:

```text
RiesgoCliente(cliente)
```

debe definirse usando:

- reglas;
- funciones;
- consultas;
- expresiones;
- procesos existentes.

Si una necesidad no puede expresarse con las capacidades actuales, analizar si falta una **capacidad universal**.

Ejemplo:

```text
GEO_DISTANCE(pointA, pointB)
```

Una vez creada, debe quedar disponible para:

- reglas;
- procesos;
- métricas;
- queries;
- pantallas;
- cualquier futura solución.

Nunca agregar lógica particular de una aplicación al core.

---

# 7. Regla de diseño obligatoria

Durante todo el desarrollo aplicar siempre esta pregunta:

> **¿Estoy escribiendo código porque estoy agregando una capacidad universal al motor o porque estoy resolviendo una necesidad particular de una solución?**

Si la respuesta es:

```text
Necesidad particular
```

NO implementar directamente.

Buscar primero la abstracción o primitiva universal faltante.

---

# 8. Arquitectura objetivo

La aplicación nueva debe tender aproximadamente a:

```text
NEW PLATFORM
│
├── Core
│   ├── HTTP / Routing
│   ├── MVC
│   ├── Persistence
│   ├── Authentication
│   ├── Logging
│   ├── Configuration
│   └── Exceptions
│
├── Knowledge
│   ├── Metamodel
│   ├── Dictionary
│   ├── Definitions
│   ├── Versions
│   ├── Dependency Graph
│   └── Packs
│
├── Runtime
│   ├── Data Engine
│   ├── Expression Engine
│   ├── Function Engine
│   ├── Rule Engine
│   ├── Query Engine
│   ├── Process Engine
│   ├── Event Engine
│   ├── Integration Engine
│   ├── Security Engine
│   ├── Analytics Engine
│   ├── Audit Engine
│   └── Capability Registry
│
├── Frontend Runtime
│   ├── WebComponents
│   ├── Component Registry
│   ├── Screen Renderer
│   ├── State Engine
│   ├── Binding Engine
│   ├── Action Engine
│   ├── Modal Service
│   ├── Notification Service
│   ├── Navigation Service
│   ├── Loading Service
│   └── Theme Engine
│
└── Designer
    ├── Interface Designer
    ├── Rule Designer
    ├── Function Designer
    ├── Process Designer
    ├── Query Designer
    ├── Metric Designer
    ├── Dashboard Designer
    ├── Theme Designer
    └── Knowledge Explorer
```

---

# 9. Metamodelo universal

Diseñar un metamodelo V1.

Debe permitir representar como mínimo:

```text
Definition

Entity
Attribute
Relation

Expression
ExpressionNode

Function
Rule

Query

Process
ProcessStep

Action
Event

View
Layout
Component
Binding
UIAction

Metric
Visualization
Dashboard

Connector
Transformation

Role
Permission

Theme
Skin

Capability
```

Todas las definiciones deben poseer identidad estable.

Ejemplo conceptual:

```text
Definition
----------
id UUID
code
type
namespace
name
description

application_id

version
status

base_definition_id

created_at
created_by
updated_at
updated_by
```

Los labels o nombres pueden cambiar.

Las referencias internas deben utilizar IDs estables.

---

# 10. Base de conocimiento

La plataforma debe considerarse una base de conocimiento ejecutable.

Debe almacenar:

```text
DATA
+
SEMANTICS
+
RULES
+
PROCESSES
+
UI
+
BEHAVIOR
```

Ejemplo:

No solamente:

```text
cliente.saldo = 500000
```

También debe conocer:

```text
qué es saldo;
cómo se calcula;
de qué depende;
qué reglas lo utilizan;
qué procesos dependen de él;
cómo mostrarlo;
qué permisos aplican;
qué métricas lo consumen.
```

La capacidad del sistema debe crecer agregando conocimiento, no código específico.

---

# 11. Diccionario de datos

Crear un diccionario central.

Ejemplo conceptual:

```text
Attribute

id
entity_id

code
name

data_type

required
unique
indexed
searchable

default_value

metadata
```

Tipos iniciales:

```text
String
Integer
Decimal
Money
Boolean
Date
DateTime
Enum
EntityReference
Collection<T>
Object
JSON
File
```

Debe existir tipado real.

No guardar indiscriminadamente todo como texto.

---

# 12. Persistencia dinámica

Analizar un modelo como:

```text
Object

id
entity_id
tenant_id
status

created_at
created_by
updated_at
updated_by
```

y:

```text
ObjectValue

object_id
attribute_id

value_string
value_integer
value_decimal
value_boolean
value_date
value_datetime
value_json
value_reference
```

Evaluar estrategia híbrida para evitar los problemas de rendimiento de un EAV puro.

El Data Engine debe abstraer la implementación física.

Las reglas, procesos, pantallas y queries NO deben conocer SQL ni tablas físicas.

---

# 13. Relaciones

Soportar declarativamente:

```text
1:1
1:N
N:N
composition
hierarchy
reference
```

Debe ser posible navegar semánticamente:

```text
Pedido.Cliente.CuentaCorriente.Movimientos
```

sin conocer joins físicos.

---

# 14. Expression Engine

Crear un único Expression Engine universal basado en AST.

Tipos de nodos iniciales:

```text
CONSTANT
REFERENCE
VARIABLE

LOGICAL
COMPARISON
ARITHMETIC

FUNCTION_CALL

CONDITIONAL

COLLECTION_OPERATION
```

Operadores lógicos:

```text
AND
OR
NOT
```

Con anidamiento ilimitado.

Comparadores:

```text
=
!=
>
>=
<
<=

IN
NOT_IN

BETWEEN

IS_NULL
IS_NOT_NULL

CONTAINS
STARTS_WITH
ENDS_WITH
```

Los operadores disponibles deben depender del tipo de dato.

Ejemplo:

```text
AND
├── cliente.activo = true
└── OR
    ├── pedido.total > 500000
    └── ClienteVIP(cliente) = true
```

Este mismo Expression Engine debe reutilizarse en:

- reglas;
- funciones;
- procesos;
- queries;
- UI;
- permisos;
- métricas;
- validaciones.

No crear motores de expresión distintos.

---

# 15. Functions / Resolvers

Debe poder definirse lógica reusable como función declarativa.

Ejemplo:

```text
CreditoDisponible(cliente)
```

Internamente:

```text
LimiteCredito(cliente)
-
DeudaActual(cliente)
-
PedidosPendientes(cliente)
```

Luego una regla puede declarar:

```text
CreditoDisponible(cliente) >= pedido.total
```

Contrato conceptual:

```text
Function

inputs:
    cliente : Cliente

output:
    Decimal

properties:
    pure
    deterministic
    async
    cacheable
    sideEffects
```

Una función puede llamar otras funciones.

Debe detectarse:

- recursión accidental;
- referencias circulares;
- incompatibilidades de tipos.

---

# 16. Diferenciar valor de efecto

Regla arquitectónica:

```text
Expression / Function
    → devuelve un valor

Action
    → produce un efecto
```

Evitar que una función aparentemente pura modifique estado.

Esto debe ayudar a:

- caching;
- testing;
- paralelismo;
- trazabilidad;
- análisis de impacto.

---

# 17. Rule Engine

Las reglas deben definirse mediante árboles de decisión configurables.

Ejemplo:

```text
Rule:
PuedeAprobarPedido

WHEN

AND

    ClienteHabilitado(cliente)

    CreditoDisponible(cliente) >= pedido.total

    TieneStock(pedido)

THEN

    aprobar

ELSE

    rechazar
```

Las reglas pueden:

- retornar Boolean;
- retornar Enum;
- retornar Number;
- retornar Object;
- ejecutar acciones;
- llamar reglas;
- llamar funciones;
- iniciar procesos.

Debe existir trazabilidad completa.

Ejemplo:

```text
PuedeAprobarPedido = FALSE

ClienteHabilitado = TRUE
TieneStock = TRUE
TieneCredito = FALSE

CreditoDisponible:
    Limite = 500000
    Deuda = 420000
    Pendiente = 50000
    Disponible = 30000
```

---

# 18. Diseñador visual de reglas

Debe existir un editor visual profesional.

Debe permitir:

- crear nodo raíz;
- AND;
- OR;
- NOT;
- grupos anidados;
- comparaciones;
- referencias a datos;
- constantes;
- variables;
- funciones;
- subreglas;
- THEN;
- ELSE;
- retorno de valores;
- acciones.

Debe permitir expandir una regla referenciada.

Ejemplo:

```text
PuedeAprobarPedido
│
├── ClienteHabilitado
│   ├── ClienteActivo
│   └── SinBloqueoComercial
│
├── TieneCredito
│   └── CreditoDisponible
│
└── TieneStock
```

El objetivo es ocultar complejidad sin perder profundidad.

---

# 19. Query Engine

Crear queries totalmente declarativas.

Ejemplo:

```text
Source:
Venta

Filters:
fecha >= fechaDesde
fecha <= fechaHasta
sucursal = sucursalActual

Group By:
vendedor

Measures:
SUM(total)

Order:
SUM(total) DESC
```

Soportar como mínimo:

```text
FILTER
GROUP
SORT
LIMIT
DISTINCT

SUM
COUNT
COUNT_DISTINCT
AVG
MIN
MAX

ANY
ALL

MAP
REDUCE

FIRST
```

Las queries pueden alimentar:

- grillas;
- reglas;
- funciones;
- procesos;
- métricas;
- reportes;
- APIs.

No exponer SQL libre a las soluciones.

---

# 20. Colecciones

Debe existir soporte fuerte para colecciones.

Operaciones mínimas:

```text
FILTER
MAP
REDUCE
SUM
COUNT
ANY
ALL
FIRST
LAST
DISTINCT
SORT
GROUP
```

Ejemplo:

```text
SUM(
    FILTER(
        pedido.items,
        item.activo = true
    ).importe
)
```

---

# 21. Process Engine

Crear un motor de procesos declarativo.

Tipos de pasos iniciales:

```text
CALL_FUNCTION

EVALUATE_RULE

QUERY

CREATE_ENTITY
UPDATE_ENTITY
DELETE_ENTITY

SET_VARIABLE

CONDITION

LOOP

TRANSFORM

EMIT_EVENT

CALL_CONNECTOR

WAIT

RETURN

TRY
CATCH

THROW
```

Ejemplo:

```text
ProcesarPedido

1 ObtenerPedido
2 ValidarPedido
3 EvaluarCredito
4 ReservarStock
5 CrearVenta
6 Emitir PedidoAprobado
7 Return
```

Los procesos pueden ser:

- sincrónicos;
- asincrónicos;
- persistentes;
- reanudables.

---

# 22. Contexto universal

Definir un `ExecutionContext` común a todos los engines.

Ejemplo:

```text
application
tenant
environment

user
roles
permissions

currentEntity
currentObject

parameters
variables

locale

transaction

trace
```

No permitir que cada motor invente su propio contexto.

---

# 23. Variables

Distinguir:

- parámetros;
- variables locales;
- datos persistentes;
- estado de proceso;
- estado de UI;
- valores derivados;
- resultados de funciones;
- resultados de queries.

Las variables deben tener tipo.

---

# 24. Eventos

Crear Event Engine.

Eventos estándar:

```text
beforeCreate
afterCreate

beforeUpdate
afterUpdate

beforeDelete
afterDelete

onChange

onSchedule

onRequest

onMessage
```

Y eventos funcionales configurables:

```text
PedidoAprobado
FacturaAutorizada
StockCritico
```

Los procesos y reglas pueden suscribirse declarativamente.

---

# 25. Transacciones

Diseñar soporte para:

```text
ATOMIC
BEST_EFFORT
SAGA / COMPENSABLE
EVENTUAL
```

No es obligatorio implementar todo inicialmente, pero el diseño no debe impedirlo.

Debe contemplarse:

- commit;
- rollback;
- operaciones externas;
- compensaciones;
- retries.

---

# 26. Concurrencia

Preparar soporte para:

- optimistic locking;
- versionado de objeto;
- conflicto de actualización;
- detección de modificaciones concurrentes.

---

# 27. Errores

Los procesos deben poder declarar:

```text
TRY
CATCH
FINALLY
```

o visualmente:

```text
Si falla:
    reintentar 3 veces

Si sigue fallando:
    registrar error

Luego:
    notificar administrador
```

Los errores deben ser objetos estructurados.

---

# 28. Asincronía

Soportar conceptualmente:

```text
execute now
enqueue
wait
schedule
retry
resume
```

Un proceso puede permanecer suspendido y continuar luego.

---

# 29. Estado persistente de procesos

Preparar estructuras como:

```text
process_instance
current_step
state
variables
started_at
updated_at
status
history
```

Un proceso puede durar minutos, horas o días.

---

# 30. UI Runtime

El frontend debe convertirse en un runtime de WebComponents genéricos.

NO crear páginas específicas por aplicación.

Ejemplo conceptual:

```html
<app-screen>
<app-form>
<app-field>
<app-grid>
<app-tabs>
<app-card>
<app-chart>
<app-modal>
<app-action>
```

Los nombres deben adecuarse a las convenciones actuales del proyecto.

---

# 31. Component Registry

Crear un registro extensible.

Ejemplo:

```text
text        → input text
number      → numeric input
money       → currency input
date        → date picker
datetime    → datetime picker
boolean     → switch
enum        → select
reference   → entity selector
collection  → grid
chart       → chart component
```

Si luego se incorpora:

```text
KANBAN
MAP
TIMELINE
SIGNATURE
```

se registra como nueva capacidad universal.

Evitar grandes `switch/case` centrales.

Preferir:

- registry;
- strategy;
- factory;
- handlers.

---

# 32. Diseñador visual de interfaces

Crear un diseñador web profesional, similar conceptualmente a un pequeño IDE.

Debe permitir:

- crear pantallas;
- drag & drop;
- mover componentes;
- reorganizar;
- resize;
- layout Bootstrap;
- rows;
- columns;
- cards;
- tabs;
- accordions;
- modals;
- toolbars;
- formularios;
- grids;
- filtros;
- botones;
- dropdowns;
- KPI;
- gráficos;
- componentes reutilizables.

El usuario NO debe editar HTML.

El diseño debe almacenarse como metadata.

Nunca como HTML generado editable.

---

# 33. Estructura del diseñador de UI

Debe poseer como mínimo:

```text
┌──────────────┬───────────────────────────┬─────────────────┐
│              │                           │                 │
│ COMPONENTS   │          CANVAS           │   PROPERTIES    │
│              │                           │                 │
│              │                           │                 │
├──────────────┴───────────────────────────┴─────────────────┤
│ DATA | ACTIONS | RULES | EVENTS | DEPENDENCIES | PREVIEW │
└────────────────────────────────────────────────────────────┘
```

Paleta inicial:

## Layout

- Container
- Row
- Column
- Card
- Tabs
- Accordion
- Divider

## Data Input

- Text
- Number
- Money
- Date
- DateTime
- Select
- Checkbox
- Switch
- Entity Selector
- File

## Data Display

- Label
- Value
- Grid
- Table
- KPI
- Chart

## Actions

- Button
- Dropdown
- Context Menu

## Advanced

- Repeater
- Collection
- Custom registered component

---

# 34. Data Binding

Un componente debe poder enlazarse visualmente a:

- atributo;
- entidad;
- variable;
- parámetro;
- función;
- query;
- contexto;
- expresión.

Ejemplo visual:

```text
cliente.nombre
```

Internamente preferir referencias estables:

```text
entity_id
attribute_id
```

Ejemplo:

```text
visible:
    ClienteEsEmpresa(cliente)

required:
    ClienteRequiereCUIT(cliente)

readonly:
    NOT PuedeEditarCliente(usuario, cliente)
```

---

# 35. Evaluación frontend y backend

El frontend puede evaluar ciertas expresiones para UX.

Ejemplos:

- mostrar/ocultar;
- habilitar/deshabilitar;
- cálculo inmediato;
- validación visual.

Pero toda regla relevante debe reevaluarse en backend.

Nunca confiar en:

```text
frontend dice que la regla dio TRUE
```

El backend siempre debe validar nuevamente.

---

# 36. Acciones de interfaz

Las acciones deben ser declarativas.

Ejemplos:

```text
EXECUTE_PROCESS
EXECUTE_RULE
OPEN_SCREEN
OPEN_MODAL
CLOSE_MODAL
NAVIGATE
SET_VALUE
REFRESH
REFRESH_COMPONENT
DOWNLOAD
UPLOAD
SHOW_MESSAGE
CONFIRM
PROMPT
EMIT_EVENT
```

No programar handlers JavaScript específicos por pantalla.

Ejemplo:

```text
Button:
    label = Guardar
    action = ExecuteProcess("GuardarCliente")
```

---

# 37. ModalService

Crear o adaptar un servicio universal.

Debe soportar:

```text
INFO
SUCCESS
WARNING
ERROR
CONFIRM
QUESTION
PROMPT
```

La solución declara intención.

El servicio define presentación.

Ejemplo:

```text
SHOW_ERROR
message = "No hay stock disponible"
```

Los popups complejos deben ser `View` configuradas con:

```text
presentation = MODAL
```

y pueden contener:

- formularios;
- tabs;
- grids;
- acciones;
- componentes dinámicos.

---

# 38. Notification Service

Servicio homogéneo para:

- toast;
- alert;
- modal;
- notification center.

Debe depender del Design System.

---

# 39. Navigation Service

La navegación también debe ser declarativa.

Soportar:

- abrir pantalla;
- cambiar ruta;
- back;
- breadcrumbs;
- tabs;
- parámetros;
- contexto.

Menús también deben ser metadata.

---

# 40. Loading Service

Centralizar:

- loaders;
- overlays;
- estados busy;
- progress;
- bloqueo temporal de acciones.

No implementar pantalla por pantalla.

---

# 41. Grillas

Las grillas deben ser completamente configurables.

Configurar:

- query origen;
- columnas;
- binding;
- labels;
- formato;
- sorting;
- filtering;
- pagination;
- grouping;
- totals;
- selección;
- acciones por fila;
- acciones masivas;
- exportación;
- reglas de visibilidad.

Ejemplo:

```text
Grid Pedidos

Source:
PedidosPendientes(cliente)

Columns:
fecha
numero
total
estado

Row Actions:
Ver
Editar
Cancelar
```

Visibilidad:

```text
PuedeCancelarPedido(pedido)
```

---

# 42. Design System

Crear un sistema visual central.

Debe existir un look & feel base homogéneo.

Configurable mediante:

```text
Theme
Skin
```

No permitir inicialmente CSS arbitrario.

Usar design tokens:

```text
color.primary
color.secondary
color.surface
color.danger

font.family
font.size

spacing

border.radius

density

shadow
```

Los WebComponents deben consumir estos tokens.

---

# 43. UX Policies

Definir políticas globales.

Ejemplos:

```text
si hay cambios sin guardar:
    confirmar salida

si una operación tarda:
    mostrar loading

si hay error de validación:
    enfocar primer campo inválido

si termina correctamente:
    mostrar feedback

si falla servidor:
    tratamiento homogéneo
```

No repetir estas reglas por pantalla.

---

# 44. Analytics Engine

Las métricas deben ser configurables.

Ejemplo:

```text
Metric:
VentasNetas

Source:
Venta

Filter:
estado = CONFIRMADA

Expression:
SUM(total)

Dimensions:
fecha
sucursal
vendedor
```

La métrica define:

```text
QUÉ CALCULAR
```

La visualización define:

```text
CÓMO MOSTRARLO
```

---

# 45. Visualizations

Definir objetos separados.

Ejemplos:

```text
KPI
LINE
BAR
PIE
TABLE
```

Una misma métrica puede utilizarse en múltiples visualizaciones.

---

# 46. Dashboard Designer

Reutilizar el diseñador visual.

Debe permitir drag & drop de:

- KPI;
- gráficos;
- tablas;
- filtros;
- indicadores;
- componentes.

Agregar una nueva estadística NO debe requerir programación.

---

# 47. Integration Engine

Crear conectores declarativos.

Inicialmente analizar:

```text
HTTP REST
SOAP
QUEUE
DATABASE
FILE
EMAIL
WEBHOOK
SFTP
```

Cada Connector debe definir:

```text
inputs
configuration
authentication
mapping
execution
output
error handling
```

---

# 48. Transformaciones

Debe existir mapping declarativo.

Ejemplo:

```text
cliente.documento
    →
customer.taxId
```

Las transformaciones pueden usar expresiones y funciones.

---

# 49. APIs dinámicas

Debe ser posible exponer procesos o datos mediante configuración.

Ejemplo conceptual:

```text
POST /api/pedido

Input:
PedidoRequest

Process:
ProcesarPedido

Output:
PedidoResponse
```

Sin crear un controller específico.

Debe existir un runtime/controller genérico para endpoints declarados.

---

# 50. Seguridad

Debe existir seguridad configurable en:

- application;
- module;
- entity;
- attribute;
- record;
- view;
- component;
- action;
- process;
- metric.

Ejemplo:

```text
PuedeEditarPedido =
    usuario.sucursal = pedido.sucursal
AND
    pedido.estado = "BORRADOR"
```

Los permisos pueden depender del Rule Engine.

---

# 51. Secrets y configuración por ambiente

Separar conocimiento funcional de infraestructura.

Configurable por:

```text
DEV
TEST
PROD
```

Ejemplos:

- URLs;
- tokens;
- credentials;
- timeouts;
- queues;
- endpoints.

No incrustar secretos en definiciones de negocio.

---

# 52. Versionado

Versionar todas las definiciones relevantes.

Estados:

```text
DRAFT
TEST
PUBLISHED
RETIRED
```

Flujo:

```text
EDIT
→ VALIDATE
→ COMPILE
→ TEST
→ PUBLISH
```

No editar producción directamente.

---

# 53. Compiler de metadata

Aunque el sistema sea interpretado, crear una etapa de compilación de metadata.

Flujo:

```text
Designer Model
    ↓
Validator
    ↓
Compiler
    ↓
Runtime IR
    ↓
Execution Engine
```

El Compiler debe:

- validar tipos;
- resolver referencias;
- detectar ciclos;
- comprobar dependencias;
- validar reglas;
- validar procesos;
- generar dependency graph;
- optimizar expresiones;
- preparar Runtime IR.

---

# 54. Runtime IR

Separar:

```text
Designer Model
```

de:

```text
Runtime Representation
```

El diseñador puede guardar metadata amigable para edición.

El runtime ejecuta una representación validada y optimizada.

Futuras fuentes de autoría:

```text
Visual Designer ─┐
                  │
AI ───────────────┼──→ Compiler → Runtime IR
                  │
DSL ──────────────┘
```

---

# 55. Dependency Graph

Registrar dependencias entre definiciones.

Ejemplo:

```text
CreditoDisponible
```

es utilizado por:

```text
PuedeAprobarPedido
RiesgoCliente
DashboardCredito
```

Al modificar una definición debe poder mostrarse impacto.

---

# 56. Auditoría y trazabilidad

Registrar:

```text
execution_id
trace_id
parent_execution_id

definition_id
definition_version

inputs
outputs

duration

result

errors

child_executions
```

Debe poder explicarse por qué una decisión produjo determinado resultado.

---

# 57. Explainability

Ejemplo:

```text
Pedido rechazado

PuedeAprobarPedido = FALSE

├── ClienteHabilitado = TRUE
├── TieneStock = TRUE
└── TieneCredito = FALSE
    ├── Limite = 500000
    ├── Deuda = 420000
    ├── Pendiente = 50000
    └── Disponible = 30000
```

Esta capacidad debe considerarse parte del diseño del engine, no un agregado posterior.

---

# 58. Testing declarativo

Los tests también deben ser metadata.

Ejemplo:

```text
GIVEN

cliente.limite = 500000
cliente.deuda = 200000
pedido.total = 100000

WHEN

PuedeAprobarPedido

THEN

true
```

Los árboles lógicos deberían permitir generar casos de prueba automáticamente.

---

# 59. Simulación

Preparar soporte para ejecutar reglas nuevas contra escenarios o datos históricos.

Ejemplo:

```text
Regla actual:
127 pedidos rechazados

Nueva regla:
184 pedidos habrían sido rechazados
```

---

# 60. Packs de conocimiento

Las aplicaciones nuevas no deben empezar necesariamente vacías.

Debe existir soporte para packs reutilizables.

Ejemplo:

```text
Core
 ↓
ERP Base
 ↓
Retail
 ↓
Supermercado
 ↓
Aplicación particular
```

También packs transversales:

```text
Auditoría
Workflow
WhatsApp
Notificaciones
Multimoneda
```

Los packs usan exactamente el mismo metamodelo.

No implementar lógica hardcodeada especial para packs.

---

# 61. Herencia y overrides

Preparar un mecanismo determinístico.

Ejemplo:

```text
Base
 ↓
Pack
 ↓
Vertical
 ↓
Application
 ↓
Customer Override
```

Debe poder saberse qué definición efectiva resulta.

---

# 62. Capability Registry

Crear un registro formal de capacidades universales.

Ejemplo:

```text
Capability:
HTTP_CALL

inputs
outputs

sync
async

deterministic
sideEffects
```

Otro ejemplo:

```text
GEO_DISTANCE
READ_SPREADSHEET
GENERATE_PDF
SEND_EMAIL
```

El código nuevo debe tender a incorporarse como capability universal.

---

# 63. Feature Discovery

La plataforma debe poder responder:

```text
¿Qué entidades existen?
¿Qué atributos existen?
¿Qué funciones existen?
¿Qué reglas existen?
¿Qué procesos existen?
¿Qué componentes UI existen?
¿Qué conectores existen?
¿Qué capabilities existen?
¿Qué dependencias existen?
```

Esto es fundamental para futuros diseñadores e IA.

---

# 64. Seguridad del runtime

NO permitir:

```text
eval PHP
eval JavaScript
scripts arbitrarios
SQL libre
```

Las definiciones deben utilizar:

- AST;
- funciones registradas;
- capabilities;
- contracts.

Agregar límites:

```text
max recursion
max execution time
max steps
max memory
max external calls
max collection size
```

---

# 65. Caching

Definir estrategias como:

```text
NO_CACHE
EXECUTION_CACHE
REQUEST_CACHE
SHARED_CACHE
```

Especialmente para funciones puras/determinísticas.

Ejemplo:

Si diez reglas llaman:

```text
DeudaActual(cliente)
```

dentro de una misma ejecución, debería poder reutilizarse el resultado.

---

# 66. Observabilidad

Incluir desde el core:

- logs;
- traces;
- métricas técnicas;
- duración de funciones;
- duración de procesos;
- errores;
- llamadas externas;
- queries;
- cache hits/misses.

Un sistema altamente configurable sin observabilidad sería muy difícil de mantener.

---

# 67. Multi-tenant / aplicación / ambiente

Aunque inicialmente no se explote completamente, contemplar:

```text
tenant
application
environment
```

desde la arquitectura base.

---

# 68. Internacionalización

Los textos funcionales deberían poder utilizar IDs/keys en vez de quedar hardcodeados.

Preparar:

```text
es_AR
en_US
pt_BR
```

---

# 69. Reportes y documentos

Preparar como capabilities declarativas:

- PDF;
- Excel;
- CSV;
- etiquetas;
- documentos;
- plantillas.

No implementar todos en el MVP, pero evitar una arquitectura que impida agregarlos.

---

# 70. IA futura

NO implementar IA como prioridad inicial.

Pero la arquitectura debe permitir posteriormente:

```text
Requerimiento humano
        ↓
IA
        ↓
Metamodel
        ↓
Validator
        ↓
Compiler
        ↓
Runtime IR
        ↓
Runtime
```

La IA NO debe generar PHP/JS de negocio.

Debe crear/modificar conocimiento estructurado.

Debe poder consultar primero el catálogo existente para reutilizar:

- funciones;
- reglas;
- procesos;
- entities;
- capabilities;
- components;
- connectors.

---

# 71. Editor textual opcional futuro

Puede existir un DSL amigable.

Ejemplo:

```text
PROCESS AprobarPedido(pedido)

LET credito =
    CreditoDisponible(pedido.cliente)

IF credito >= pedido.total
AND TieneStock(pedido)
THEN
    SET pedido.estado = "APROBADO"
    EMIT PedidoAprobado(pedido)
    RETURN true
ELSE
    RETURN false
```

Pero este texto NO debe ejecutarse directamente.

Debe parsearse a AST/metadata.

---

# 72. API frontend/backend

El backend debería poder devolver una pantalla completa como definición.

Ejemplo conceptual:

```json
{
  "screen": "cliente_edit",
  "definition": {},
  "data": {},
  "state": {},
  "actions": []
}
```

El frontend debe interpretar esa definición.

---

# 73. Runtime API

Pensar endpoints genéricos, por ejemplo:

```text
GET /runtime/view/{viewId}
GET /runtime/object/{entityId}/{objectId}

POST /runtime/action
POST /runtime/query
POST /runtime/process
POST /runtime/rule
```

La forma definitiva debe surgir del análisis.

No crear endpoints funcionales particulares cuando el runtime pueda resolverlos.

---

# 74. Effects

Las respuestas del backend pueden devolver efectos declarativos.

Ejemplo:

```json
{
  "success": true,
  "effects": [
    {
      "type": "message",
      "level": "success",
      "text": "Registro guardado"
    },
    {
      "type": "refresh"
    }
  ]
}
```

Tipos posibles:

```text
DataChange
Message
Navigation
Refresh
Download
OpenModal
CloseModal
EmitEvent
Wait
```

---

# 75. Aplicación demo para validar el paradigma

El primer vertical slice debe permitir construir SIN agregar código específico:

```text
Cliente
Producto
Pedido
```

Cliente:

```text
nombre
activo
limite_credito
```

Producto:

```text
descripcion
precio
stock
```

Pedido:

```text
cliente
items
total
estado
```

Debe permitir:

- CRUD;
- relaciones;
- formulario;
- grilla;
- popup;
- acciones;
- validaciones;
- función reusable;
- regla;
- query;
- proceso;
- métrica;
- gráfico.

---

# 76. Regla demo

Ejemplo:

```text
PuedeAprobarPedido

AND

ClienteActivo(cliente)

CreditoDisponible(cliente) >= TotalPedido(pedido)

TieneStock(pedido)
```

Todo debe configurarse.

NO crear:

```text
ClienteController
ProductoController
PedidoController
ClienteWebComponent
PedidoWebComponent
ProductoWebComponent
```

específicos.

Debe utilizarse el runtime genérico.

---

# 77. Función demo

```text
CreditoDisponible(cliente)
```

Debe ser declarativa.

Por ejemplo:

```text
LimiteCredito(cliente)
-
DeudaActual(cliente)
-
PedidosPendientes(cliente)
```

La lógica debe poder inspeccionarse visualmente.

---

# 78. UI demo

La pantalla Pedido debe diseñarse usando el diseñador visual.

Debe incluir por ejemplo:

- selector de cliente;
- grilla de items;
- total;
- estado;
- botones;
- popup;
- confirm;
- reglas de visibilidad;
- acciones.

Sin modificar JavaScript específico.

---

# 79. Métrica demo

Crear declarativamente:

```text
Ventas / Pedidos por día
```

o:

```text
Total pedidos por estado
```

y mostrarla en dashboard mediante un gráfico.

Crear otra métrica debe requerir solamente configuración.

---

# 80. Diseñador como IDE web

El diseñador debe concebirse desde el principio como un IDE de conocimiento, no solo un form builder.

A futuro debería permitir navegar:

```text
Pantalla
   ↓
Componente
   ↓
Binding
   ↓
Regla
   ↓
Función
   ↓
Query
```

y también el camino inverso.

Debe permitir inspeccionar dependencias.

---

# 81. Arquitectura extensible

Evitar implementaciones como:

```php
switch ($type) {
    case 'text':
    case 'grid':
    case 'chart':
}
```

si eso implica modificar continuamente el core.

Preferir:

```text
Registry
    ↓
resolve(type)
    ↓
Handler / Strategy
```

Aplicar esto en:

- componentes;
- actions;
- expression nodes;
- process steps;
- connectors;
- capabilities;
- visualizations.

---

# 82. SOLID y calidad

Priorizar:

- SOLID;
- separación de responsabilidades;
- bajo acoplamiento;
- alta cohesión;
- contratos claros;
- testabilidad;
- extensibilidad;
- tipado;
- seguridad;
- observabilidad;
- rendimiento;
- documentación.

No implementar un prototipo descartable si compromete la arquitectura base.

---

# 83. Performance

Tener presente que la plataforma puede manejar muchas definiciones y grandes volúmenes de datos.

Analizar:

- índices;
- caching;
- compiled metadata;
- dependency cache;
- query plans;
- loading lazy;
- paginación;
- ejecución incremental;
- materialización de métricas cuando corresponda.

No sacrificar el paradigma, pero tampoco diseñar algo que solo funcione con pocos registros.

---

# 84. Evolución del motor

El core debe mantenerse relativamente pequeño.

La complejidad funcional debería crecer principalmente en:

```text
Knowledge
Definitions
Packs
Capabilities
```

y no proporcionalmente en código.

---

# 85. Principio de self-description

Diseñar pensando que progresivamente el sistema pueda describir sus propias definiciones.

La metadata debe poder ser inspeccionada mediante el mismo framework.

No es obligatorio hacer el sistema completamente autoreferencial en V1.

Pero no bloquear esa evolución.

---

# 86. Estrategia de implementación

## FASE A — RELEVAMIENTO

Antes de modificar cualquier cosa:

1. analizar el repositorio Dorla;
2. mapear arquitectura;
3. identificar clases base;
4. analizar AjaxService;
5. analizar WebComponents;
6. analizar MVC;
7. analizar ModalService;
8. analizar grillas;
9. analizar permisos;
10. analizar acceso a datos;
11. analizar routing;
12. analizar manejo de errores;
13. analizar Bootstrap y layout;
14. detectar dependencias funcionales.

Entregar informe.

NO modificar Dorla.

---

## FASE B — EXTRACCIÓN DEL CORE

Clasificar:

```text
REUSE
REFACTOR
DO_NOT_COPY
LEGACY
```

Proponer estructura del nuevo repositorio.

Identificar los archivos que pueden copiarse.

Recién entonces crear el proyecto nuevo.

---

## FASE C — ARQUITECTURA

Antes de implementar engines importantes, documentar:

- arquitectura destino;
- módulos;
- contratos;
- dependencias;
- namespaces;
- esquema de base de datos;
- Metamodel V1;
- ExecutionContext;
- Runtime IR;
- API Runtime.

---

## FASE D — CORE MÍNIMO

Implementar:

- Definition;
- Entity;
- Attribute;
- Data Engine;
- Expression Engine mínimo;
- Query Engine mínimo;
- UI Runtime mínimo.

---

## FASE E — RULE/FUNCTION ENGINE

Implementar:

- funciones;
- árboles;
- AND/OR/NOT;
- comparaciones;
- subreglas;
- trazabilidad.

---

## FASE F — PROCESS ENGINE

Agregar procesos declarativos.

---

## FASE G — DESIGNER

Crear diseñador visual inicial.

No necesita tener toda la sofisticación final.

Debe permitir al menos:

- crear una pantalla;
- drag & drop;
- binding;
- propiedades;
- acciones;
- reglas;
- guardar metadata;
- preview.

---

## FASE H — DEMO

Construir la aplicación Cliente/Producto/Pedido exclusivamente mediante configuración.

---

# 87. Qué hacer cuando aparezca una limitación

Ejemplo:

```text
"Esto no puede hacerse con el runtime actual."
```

NO agregar inmediatamente código específico.

Documentar:

1. qué necesidad apareció;
2. por qué el metamodelo actual no puede expresarla;
3. qué primitiva universal faltaría;
4. qué otros casos resolvería esa primitiva;
5. impacto de incorporarla al lenguaje.

Solo entonces extender el engine.

---

# 88. Primera entrega requerida a Codex

ANTES DE IMPLEMENTAR CAMBIOS MASIVOS entregar un documento técnico con:

1. arquitectura actual detectada en Dorla;
2. diagrama conceptual;
3. componentes reutilizables;
4. componentes reutilizables con refactor;
5. componentes que NO deben copiarse;
6. acoplamientos actuales;
7. estructura propuesta del nuevo proyecto;
8. arquitectura destino;
9. Metamodel V1;
10. esquema de persistencia inicial;
11. Data Engine;
12. Expression Engine;
13. Function Engine;
14. Rule Engine;
15. Query Engine;
16. Process Engine;
17. Event Engine;
18. Integration Engine;
19. UI Runtime;
20. Component Registry;
21. Action Engine;
22. ModalService;
23. diseñador drag & drop;
24. Design System;
25. Analytics Engine;
26. Capability Registry;
27. Runtime API;
28. Runtime IR;
29. compiler de metadata;
30. versionado;
31. dependency graph;
32. auditoría;
33. seguridad;
34. testing;
35. estrategia de MVP;
36. riesgos técnicos;
37. orden recomendado de implementación.

No comenzar una reescritura masiva antes de completar ese análisis.

---

# 89. Restricción crítica final

La aplicación nueva debe demostrar el siguiente paradigma:

> **La aplicación concreta no está programada.  
> Está definida.**

El código debe contener:

```text
motor
runtime
intérpretes
capabilities
servicios genéricos
```

La base de conocimiento debe contener:

```text
datos
semántica
reglas
funciones
procesos
pantallas
acciones
métricas
integraciones
seguridad
```

La meta principal es:

> **Que la complejidad funcional crezca agregando conocimiento/configuración y no agregando código específico.**

---

# 90. Criterio de éxito del MVP

Considerar exitoso el MVP solamente si, una vez implementado el runtime mínimo, puede construirse la demo Cliente / Producto / Pedido sin escribir código funcional específico.

Si para incorporar una nueva regla, pantalla, acción, popup, métrica o proceso es necesario tocar PHP o JavaScript específico de la demo, analizar qué abstracción falta antes de continuar.

El objetivo no es construir rápidamente muchas funcionalidades.

El objetivo es demostrar que el paradigma es sólido, extensible y generalizable.
