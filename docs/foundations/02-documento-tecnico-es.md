# RunDef — Computación dirigida por definiciones

**Documento técnico fundacional · Gerardo Hess · Diciembre de 2026 · v0.3**

[PDF original](pdf/RunDef_Whitepaper_ES.pdf)

---

No programes aplicaciones.
Defínelas.
Una arquitectura extensible para aplicaciones ejecutables, introspectivas e inteligentes.

### Resumen

RunDef propone separar el comportamiento particular de una aplicación de las capacidades
genéricas que lo ejecutan. Las entidades, interfaces, reglas y procesos se expresan mediante
definiciones tipadas; el motor las interpreta. La misma representación permite que agentes
humanos y de inteligencia artificial consulten el sistema, analicen necesidades y propongan
modificaciones gobernadas. El modelo distingue la evolución de aplicaciones de la incorporación
de nuevas capacidades y plantea una vía hacia la optimización de decisiones. Este documento
presenta la arquitectura, sus antecedentes, un caso ilustrativo y las condiciones necesarias para
validar sus beneficios.

Gerardo Hess
Arquitectura de software · Diciembre de 2026
Documento de trabajo v0.3

Basado en una auditoría estática interna del 8 de diciembre de 2026. Los ejemplos de diseño no son resultados
de pruebas de producción. La estrategia abierta es una intención; no se afirma que exista ya una licencia pública
o una especificación interoperable.

## 01 / EL PROBLEMA

De programar soluciones a definir
aplicaciones
El conocimiento de un negocio se distribuye entre código fuente, documentación, estructuras de datos, configuraciones y personas. Un cambio aparentemente sencillo, como bloquear una venta a crédito ante deuda vencida,
puede requerir localizar una pantalla, entender un servicio, modificar condiciones, actualizar documentación y
preparar pruebas. Aun cuando la IA acelera la generación de código, necesita reconstruir parte de ese conocimiento
antes de intervenir.
RunDef propone desplazar una parte de la implementación específica hacia una representación común. La
definición de una pantalla incluye su composición y acciones; la definición de una regla expresa condiciones y
resultados; la definición de un proceso conecta operaciones. El motor proporciona la semántica y las capacidades
que hacen ejecutables esas estructuras. No se necesita un generador de código específico para cada pantalla o
regla compatible.

La hipótesis que queremos contrastar
Cuando la representación utilizada para ejecutar también está disponible para la introspección, es posible reducir
el trabajo de reconstrucción de conocimiento funcional. Esto podría mejorar el análisis de requerimientos, el
soporte, el diagnóstico y la evolución del software. Es una hipótesis medible, no una consecuencia garantizada de
usar modelos declarativos.

Enfoque convencional                       Enfoque RunDef

Unidad de cambio               Código, configuración y modelos            Definiciones dentro de capacidades existentes
Ejecución                      Implementación particular                  Interpretación de modelos por motores
comunes
Conocimiento                   Reconstrucción desde diversas fuentes      Consulta de definiciones y evidencias
autorizadas
Nuevas operaciones             Implementación según arquitectura          Extensión de una capacidad reutilizable
IA                             Asistencia a tareas de ingeniería          Introspección y propuestas sobre el modelo, además de ingeniería del motor

La comparación es conceptual: también existen sistemas convencionales con modelos, introspección y plugins.
La ventaja real deberá demostrarse frente a alternativas equivalentes.

La aspiración no es eliminar el código. Es separar el código que implementa capacidades de las
definiciones que componen aplicaciones.

## PERSPECTIVA / ABSTRACCIÓN

Más allá de generar código
Motivación del autor. Durante mi trayectoria como desarrollador, siempre pensé que construir software debía
depender más de comprender necesidades, definir reglas de negocio y diseñar una arquitectura que del lenguaje
empleado. Una pantalla podía ser información sobre su estructura y comportamiento, no necesariamente código
particular. También imaginaba sistemas capaces de tomar decisiones y trabajar sin intervención constante. La
escasez de tiempo limitó esa búsqueda; la IA hizo viable comenzar a materializarla.
Los frameworks abstraen mecanismos de implementación. RunDef explora una abstracción adicional: representar
la aplicación sobre un entorno de ejecución extensible. No es una división absoluta: hay frameworks declarativos
y motores de modelos que ya aplican ideas afines.

Desarrollo convencional
Requerimiento → código específico → pruebas y despliegue

Desarrollo asistido por IA
Requerimiento → IA y código → pruebas y despliegue

Requerimiento → definiciones → validación y activación
↓
Motor + capacidades reutilizables → aplicación en ejecución

Hipótesis económica: consumo de tokens
Un agente conectado por MCP puede descubrir el catálogo autorizado y consultar o modificar únicamente las
definiciones pertinentes. Frente a la generación iterativa de código, esto podría reducir el contexto procesado,
los tokens y las iteraciones. No es una propiedad garantizada de MCP: las respuestas extensas, las herramientas
y las validaciones también tienen costo. Se deben comparar tareas equivalentes, con el mismo modelo y criterios
de aceptación, contabilizando todos los tokens y las llamadas a herramientas. El costo de construir y mantener
el motor debe incluirse por separado.
Ejecución sin dependencia permanente de IA. Las operaciones ordinarias que solo requieren capacidades
deterministas no necesitan invocar modelos de lenguaje; los procesos que explícitamente los usan sí pueden
generar consumo de tokens.

## 02 / EL PARADIGMA

La definición como unidad semántica
Una definición es una estructura identificable, tipada y versionable que expresa una parte del comportamiento
o estructura de una aplicación. Puede incluir subestructuras y referencias a otras definiciones. Un campo, por
ejemplo, puede existir dentro de una vista y no como un registro independiente.

| Tipo de definición | Conocimiento que representa |
|---|---|
| Entidad | Atributos, tipos, relaciones y validaciones |
| Vista | Campos, grillas, distribución y acciones |
| Función y regla | Cálculos, condiciones, resultados y referencias |
| Proceso y evento | Pasos, transiciones y desencadenantes |
| Consulta y métrica | Selección, agrupación y presentación de información |
| Conector y contrato | Interacción con servicios, parámetros y transformaciones |
| Rol y permiso | Condiciones de acceso y operaciones autorizadas |
| Agente y herramienta | Configuración de interacción con IA o herramientas externas |

Modelo mínimo
Representamos la parte declarativa de una aplicación como A = (D, G), donde D es el conjunto de definiciones
activas y G sus dependencias. El estado de negocio s se mantiene separado. Una capacidad k del motor tiene
entradas, salidas, efectos permitidos, requisitos de autorización y límites.

⟨A, K, s, c, e⟩ −→ ⟨s′ , o, τ ⟩

El motor recibe una aplicación, capacidades K, estado, contexto c y evento e; devuelve un nuevo estado, un
resultado o error o y una traza τ . La relación puede ser no determinista si intervienen servicios externos, reloj o
concurrencia.

Una precisión importante
Todo es una definición es un principio para el modelado de aplicaciones dentro del dominio soportado. Los
registros de clientes, secretos, recursos externos y la implementación del motor no son necesariamente definiciones.
Los tipos tienen cobertura desigual y no toda definición aceptada se ejecuta correctamente.

## 03 / CAPACIDADES

Un motor que puede ampliar su
repertorio
Una definición no crea por sí sola una operación que el motor desconoce. Si el lenguaje permite expresar un
informe pero no existe una capacidad de generar PDF, la salida no puede obtenerse de manera nativa simplemente
declarando un nuevo tipo. Se necesita implementar o integrar esa capacidad y exponer su contrato.

Para una definición d, sea Req(d) el conjunto de capacidades requeridas, determinado dentro de un lenguaje y
un contexto concretos. La brecha respecto del repertorio es

M (d) = Req(d) \ K.

Si el conjunto es vacío, todavía deben comprobarse tipos, dependencias, permisos y condiciones operativas. Si
no lo es, la definición no puede ejecutarse mediante esas capacidades. La ausencia en un catálogo parcial no
prueba que la operación no exista en el host.

Dos niveles de crecimiento
Primer orden: editar definiciones con el repertorio existente. Agregar una pantalla, una condición crediticia o
un nuevo proceso puede ser una operación de autoría, no de desarrollo del motor.
Segundo orden: incorporar una operación genérica. Una capacidad de exportación podría servir a presupuestos,
facturas, certificados y reportes. Requiere implementación, registro, pruebas y despliegue. En RunDef no se
acredita un instalador declarativo general de capacidades.

Extensión compatible
Si K ⊆ K ′ y se conservan los contratos y las interpretaciones anteriores, el espacio de aplicaciones representables
no disminuye. Esta propiedad no implica crecimiento exponencial, compatibilidad automática ni mejora de
rendimiento. Un nuevo componente podría ser redundante.

Desarrollar una capacidad una vez permite reutilizarla en múltiples aplicaciones compatibles; ese es el
efecto multiplicador que se busca medir.

Contrato propuesto para una extensión
Cada capacidad debería publicar identidad, versión, parámetros, resultados, errores, efectos, permisos, dependencias y presupuesto de ejecución. Una especificación abierta deberá permitir comprobar la conformidad de
implementaciones independientes.

## 04 / EJECUCIÓN

De la definición al comportamiento
observable
RunDef dispone de motores especializados para expresiones, funciones, reglas, consultas, procesos, eventos y
comportamiento de entidades. Las vistas utilizan componentes web implementados en el host. La representación
persistida usa definiciones JSON tipadas y los motores interpretan sus estructuras; no se observó generación de
código PHP específico por aplicación.

Evento / solicitud
Identidad, contexto y ambiente

↓

Resolución de definiciones
Snapshot activo o modo de compatibilidad

↓

Motores y capacidades
Autorización, evaluación, composición y efectos

↓

Estado, resultado, error y traza

Límites operativos observados
La auditoría identifica presupuestos de ejecución y límites de iteraciones en procesos síncronos. Existen procesos
durables con checkpoints y efectos registrados. Las transacciones locales no garantizan atomicidad frente a
sistemas remotos; una llamada externa puede dejar un resultado incierto. Las consultas tienen límites de carga y
agregación. Estos aspectos deben incluirse en cualquier especificación de semántica y seguridad. La visión de
operación continua combina eventos y procesos durables con supervisión, reintentos limitados e intervención
humana para excepciones. No significa una única ejecución infinita ni garantiza disponibilidad permanente.

## 05 / INTELIGENCIA

Un sistema que puede ser consultado
El Model Context Protocol (MCP) facilita que un agente externo interactúe con RunDef mediante una
superficie estructurada. La representación declarativa ofrece información que puede consultarse sin inspeccionar
necesariamente todo el código del motor.

Dos direcciones de interacción
RunDef como servidor: catálogo, lectura de definiciones, validación y propuestas de modificación. El agente
recibe información acotada a su identidad y permisos. Las propuestas quedan pendientes de revisión; no se
publican automáticamente. La interfaz auditada no expone ejecución general de procesos ni CRUD operativo
general.
RunDef como cliente: descubrimiento de catálogos MCP externos e invocación de determinadas herramientas
en flujos gobernados. Se aplican aprobaciones, contratos y políticas de red. Enumerar recursos o prompts no
implica poder leerlos; esa recuperación no se observó implementada.

Caso ilustrativo: exportar ventas a PDF
1. El agente interpreta el requerimiento y consulta entidades, vistas, consultas y capacidades autorizadas.
2. Identifica qué datos están modelados y qué operación de salida necesita.
3. Si no encuentra un generador general, informa una brecha respecto del catálogo y solicita verificar si existe
otra integración admisible.
4. Si se confirma la carencia, propone desarrollar o integrar una capacidad de PDF, con contrato y pruebas.
5. Tras incorporar la capacidad, el informe puede definirse mediante composición de consultas, plantilla y
exportación, si el metamodelo lo permite.

El caso es una propuesta de flujo, no una prueba ejecutada. El informe interno identifica un servicio específico
para documentos de investigación, pero no demuestra un generador PDF/Excel universal.

La IA no debe inventar capacidades. Debe distinguir lo disponible, lo no expuesto, lo no autorizado y
lo que requiere desarrollo.

## 06 / EVOLUCIÓN

Reglas, decisiones y objetivos
Una empresa toma decisiones bajo restricciones. Una regla puede imponer una condición obligatoria o expresar
una estrategia que intenta mejorar un resultado. Confundir ambos conceptos puede convertir una política
modificable en una regla rígida.
Sea Dadm (s) el conjunto de acciones admisibles en un estado s. Una política π elige una acción permitida. Una
función J(π) mide su desempeño bajo un escenario de evaluación especificado. La investigación futura propone
buscar políticas que mejoren ese desempeño sin violar invariantes:

sup J(π),        π(s) ∈ Dadm (s).
π∈P

No se presupone que exista un óptimo alcanzable, que pueda calcularse eficientemente o que la mejora simulada
se mantenga en producción.

Ejemplo conceptual: priorización de solicitudes
Un sistema de atención de solicitudes aplica orden de llegada. Una estrategia alternativa pondera antigüedad,
urgencia y recursos disponibles. La IA podría proponer una nueva regla y un evaluador comparar ambas políticas
sobre escenarios históricos; los permisos y los límites de recursos deben permanecer obligatorios.

Política inicial                       Candidata

Decisión                              Orden de llegada                       Prioridad ponderada
Restricciones                         Permisos y recursos                    Las mismas restricciones
Evaluación                            Tiempo de respuesta, cumplimiento      Mismos indicadores y escenarios
Activación                            Versión actual                         Validación y aprobación

Qué existe y qué falta
El motor auditado tiene reglas condicionales, procesos y mecanismos acotados de propuestas, evaluación y
mejora. No se encontró un lenguaje universal de objetivos, un optimizador general ni un ciclo autónomo completo.
Incorporarlos es una línea de desarrollo e investigación, no una característica certificada. Formalizar un problema
de optimización no elimina su dificultad computacional.

## 07 / CICLO DE VIDA

La representación común como
herramienta de ingeniería
La misma definición puede servir para ejecutar y para responder preguntas acerca de la aplicación. Si el catálogo,
los contratos y las dependencias son suficientemente completos, un agente puede recorrer la relación entre
pantalla, acción, proceso, regla y entidad. Para diagnosticar una ejecución real también debe disponer de estado
y trazas autorizadas.

Actividad                      Uso propuesto de RunDef

Requerimientos                 Identificar definiciones existentes, detectar capacidades faltantes y proponer cambios.
Análisis funcional             Examinar reglas, restricciones y relaciones; detectar posibles conflictos.
Desarrollo                     Crear o modificar definiciones dentro del lenguaje soportado.
QA                             Validar estructura, referencias y contratos; orientar pruebas de regresión.
Soporte                        Explicar campos y operaciones; consultar evidencias autorizadas de un incidente.
Optimización                   Formular propuestas sobre reglas y comparar resultados bajo criterios definidos.

Caso de diagnóstico: venta sin stock
Una pantalla permite confirmar una venta. El agente sigue su acción hasta el proceso, consulta sus reglas de
validación y revisa si una condición de stock participa. Una regla faltante puede ser una hipótesis. También
podrían existir datos incorrectos, concurrencia o un error del motor. Para concluir la causa se necesitan versión
activa, entradas, permisos, trazas y estado operativo pertinentes.

Análisis de impacto
Si un arco x → y representa que x depende de y, las definiciones que alcanzan un elemento modificado forman
el conjunto de impacto estructural potencial. Un recorrido inverso cuesta O(|D| + |E|) con listas de adyacencia.
La cobertura del grafo es decisiva: recursos compartidos y referencias dinámicas pueden generar dependencias no
indexadas. Un conjunto de impacto no prueba por sí mismo ausencia de regresiones.

## 08 / GOBERNANZA

Cambiar sin confundir propuesta con
autorización
El motor debe conservar una frontera explícita entre la autoría y la ejecución. RunDef incluye borradores,
validación, snapshots con digest, activación por ambiente y rollback de vinculación. El modo de compatibilidad
que lee el repositorio mutable tiene garantías distintas al modo de release.

Propuesta → Validación → Revisión → Release → Activación

Una propuesta generada por IA debe estar sujeta a autorización y revisión. La validez de un esquema no
demuestra corrección funcional. Un snapshot permite fijar las definiciones de una ejecución si no hay acceso
alternativo al repositorio mutable; no congela datos, servicios remotos o código del host.

Controles necesarios
Identidad de aplicación, tenant, ambiente y versión activa; catálogo y permisos acotados por rol.
Validaciones de tipos, referencias, contratos, invariantes y pruebas de comportamiento según el riesgo del
cambio.
Evidencia de ejecución: trazas correlacionadas con versión, contexto y resultados, excluyendo secretos.
Política de migración de datos y tratamiento de efectos externos. Volver a una versión anterior no revierte
automáticamente las operaciones ya realizadas.
Gestión explícita de capacidades nuevas, límites y revisión de seguridad; no instalar código arbitrario mediante
una propuesta de definición.

Una evaluación realista de la autonomía
Los agentes pueden participar en autoría y análisis sin recibir permiso para desplegar. La aprobación humana es
un control de responsabilidad, no una prueba matemática. La independencia del proveedor de IA, la calidad del
catálogo y la reproducibilidad de la ejecución son objetivos a validar.

## 09 / EVIDENCIA

Qué existe en RunDef y cómo
demostrarlo
La auditoría del 8 de diciembre de 2026 examinó código y pruebas existentes, sin ejecutarlas ni inspeccionar
una base de producción. El árbol de trabajo contenía cambios locales, de modo que el commit indicado por la
auditoría no reproduce por sí solo ese estado.

Área                                   Evidencia y alcance

Metamodelo                             27 tipos reconocidos; cobertura de validación y runtime heterogénea.
Aplicaciones                           Entidades y datos operativos separados, vistas, reglas, funciones, procesos
y consultas.
Runtime                                Interpretación especializada, ejecución síncrona y durable.
MCP e IA                               Consulta, validación, propuestas; herramientas externas en rutas gobernadas.
Releases                               Snapshots y activación por ambiente; pruebas previstas, no ejecutadas.
Mejora                                 Pipeline acotado de evaluación y propuestas; no autoevolución general.

Demostración reproducible propuesta
El repositorio contiene un ejemplo de clientes, productos y pedidos: entidades, una función de crédito, reglas de
aprobación, un proceso, consultas, métricas y vistas. Para una demostración pública se propone fijar versión y
ambiente, importar el ejemplo y registrar un pedido; consultar su regla y proponer una modificación; validar,
publicar y comparar dos ejecuciones; solicitar una capacidad no disponible y comprobar el diagnóstico. Debe
incluirse un caso negativo: una propuesta inválida o no autorizada que no pueda activarse.

Evaluación comparativa
Medir tokens de entrada, salida y razonamiento cuando estén disponibles, llamadas a herramientas, tiempo de
análisis, precisión, esfuerzo de modificación, pruebas superadas, regresiones, costo y latencia. Incluir el esfuerzo de
desarrollo y mantenimiento de capacidades, amortizado explícitamente. Comparar con una aplicación equivalente
y agentes con acceso convencional al código; controlar experiencia, tamaño de tarea y presupuesto. Publicar
artefactos, versiones, resultados negativos y protocolo de repetición. No existe aún un benchmark que permita
afirmar superioridad.

## 10 / ECOSISTEMA

Una especificación que pueda trascender
al motor
RunDef aspira a ser una implementación de referencia de un modelo de computación dirigido por definiciones. Para
que terceros puedan desarrollar motores compatibles, se requiere una especificación independiente del lenguaje:
metamodelo, tipos y referencias, semántica operacional, efectos, permisos, errores, versionado, migraciones,
extensión de capacidades y suite de conformidad. Los payloads actuales no garantizan portabilidad.
El modelo de ecosistema propuesto contempla una base de uso abierto, contribuciones y membresías voluntarias,
financiación de nuevas capacidades y servicios de soporte o integración. El acceso comercial gratuito y las
condiciones de redistribución dependen de una licencia futura explícita. La adopción requerirá documentación,
ejemplos reproducibles y gobernanza transparente, no solamente liberar un repositorio.

Antecedentes y posición científica
La arquitectura dirigida por modelos, los modelos en tiempo de ejecución, EUREMA, la reflexión computacional,
DMN y la computación autonómica anticipan aspectos importantes de la propuesta. El valor diferencial que
merece investigación es la integración de representación ejecutable, capacidades explícitas, introspección para
agentes y evolución gobernada a lo largo del ciclo de vida de aplicaciones empresariales. No se reivindica prioridad
científica ni superioridad sin evaluación.

Líneas de trabajo
Formalizar un fragmento ejecutable, probar sus propiedades, completar el catálogo de capacidades, medir
cobertura de dependencias, evaluar controles de release, comprobar interoperabilidad MCP y publicar casos
comparativos. El artículo complementario desarrolla resultados condicionados del modelo abstracto; no verifica
automáticamente la implementación.

No queremos solo acelerar la escritura de software. Queremos que su conocimiento sea ejecutable,
consultable y modificable de manera responsable.

## APÉNDICE / BIBLIOGRAFÍA

Referencias y lecturas
Estas fuentes sitúan RunDef en el contexto de los modelos ejecutables, la adaptación de software, las decisiones y
la interacción con agentes. El artículo complementario desarrolla la formalización; esta bibliografía no constituye
una revisión sistemática exhaustiva.

OMG. Model Driven Architecture y Decision Model and Notation. https://www.omg.org/mda/; https://www.omg.org/spec/DMN/1.5/.
T. Vogel y H. Giese (2014). Model-Driven Engineering of Self-Adaptive Software with EUREMA. https://doi.org/10.1145/2555612

M. Szvetits y U. Zdun (2016). Systematic literature review of the objectives, techniques, kinds, and architectures
of models at runtime. https://doi.org/10.1007/s10270-013-0394-9.
J. O. Kephart y D. M. Chess (2003). The Vision of Autonomic Computing. https://doi.org/10.1109/MC.2003.1160055.

P. Maes (1987). Concepts and Experiments in Computational Reflection. https://doi.org/10.1145/38807.38821
Model Context Protocol. Especificación oficial.
https://modelcontextprotocol.io/specification/. Versión aplicable pendiente de fijar.

RunDef. Informe consolidado de investigación, 8 de diciembre de 2026. Auditoría interna estática, no publicada.
