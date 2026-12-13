# Computación dirigida por definiciones — Modelo formal

**Artículo científico de trabajo · Gerardo Hess · Diciembre de 2026 · versión 0.4**

[PDF original](pdf/RunDef_Formal_Model_ES.pdf)

---

Un marco formal para sistemas ejecutables, introspectivos y evolutivos

Gerardo Hess

Diciembre de 2026

No programes aplicaciones. Defínelas.

### Resumen

Se propone un modelo de sistemas informáticos en el cual la estructura y el comportamiento de una aplicación se representan mediante definiciones tipadas y versionadas,
interpretadas por capacidades ejecutables. La representación sirve también como superficie
de introspección para agentes humanos y artificiales. Se distinguen la evolución de las
definiciones y la extensión del conjunto de capacidades, y se formalizan condiciones para
la composición, el análisis de impacto y la evolución gobernada. Se presentan resultados
elementales sobre aislamiento de versiones, extensión compatible y preservación de invariantes, así como un límite de identificación de capacidades a partir de catálogos parciales.
RunDef proporciona un caso de referencia arquitectónico; el análisis disponible es estático
y no constituye una verificación de conformidad. La originalidad y las ventajas empíricas
del marco permanecen abiertas a evaluación comparativa.

Palabras clave: modelos ejecutables, semántica operacional, introspección, capacidades,
evolución gobernada, inteligencia artificial.

1.    Planteamiento
Una aplicación empresarial reúne estructuras de datos, interfaces, reglas, procesos, permisos,
integraciones y mecanismos de decisión. En un sistema convencional, parte del conocimiento
de estos elementos se encuentra disperso en código, esquemas, configuración y documentación.
El objetivo de este trabajo no es eliminar el código, sino desplazar la especificación particular
de cada aplicación hacia una representación interpretable, consultable y modificable por
mecanismos comunes.
La hipótesis de investigación es que una representación compartida entre ejecución e
introspección puede reducir la distancia entre el conocimiento funcional y el comportamiento
efectivo, y facilitar la modificación gobernada del software. Esta hipótesis requiere mediciones
y no se deriva únicamente de la existencia de un metamodelo.
La formulación distingue tres componentes: el marco abstracto, su especificación concreta
futura y RunDef como implementación de referencia candidata. No se supone que cualquier
programa sea representable ni que toda definición sintácticamente válida sea correcta.

2.    Modelo computacional
Definición 1 (Capacidad). Una capacidad k es una operación disponible en el entorno de
ejecución. Su contrato abstracto se expresa como

$$
\sigma(k) = (X_k, Y_k, E_k, P_k, B_k),
$$

donde $X_k$ es el dominio de entradas, $Y_k$ el de resultados (incluidos errores), $E_k$ los efectos
admitidos, $P_k$ las condiciones de autorización y $B_k$ los límites de ejecución. El contrato describe
la capacidad; no sustituye su implementación.
Definición 2 (Definición ejecutable). Sea T un conjunto de tipos de definición. Una definición
es una tupla
$$d = (i, t, v, p), \quad t \in T$$
con identidad i, tipo t, versión v y contenido estructurado p. Cada tipo posee un dominio de
contenidos admisibles y una interpretación parcial. Las referencias a otras definiciones y las
operaciones requeridas se derivan de p según la semántica del tipo.
Los tipos pueden representar entidades, campos, vistas, funciones, reglas, procesos, eventos
o agentes. Un campo de una pantalla puede ser una subestructura de una definición de vista y
no necesariamente una definición persistida independiente. Esta distinción evita confundir una
unidad semántica con su almacenamiento.
Definición 3 (Configuración). Una configuración de ejecución se representa mediante

$$C = (K, \Sigma, D, G, \rho, \Pi, H)$$

donde K es el conjunto de capacidades, Σ sus contratos, D el repositorio de definiciones
versionadas, G el grafo etiquetado de dependencias, ρ la selección de versiones activas por
ambiente, Π las políticas de autorización y H el entorno de implementación y efectos. El estado
operativo $s \in S$ se mantiene separado de las definiciones.
Sea $D_\rho$ la colección activa y $c$ el contexto de ejecución (identidad, argumentos, ambiente y
presupuesto). La ejecución de un evento e se modela mediante la relación

$$\langle C, s, c, e \rangle \longrightarrow \langle s', c', o, \tau \rangle$$

donde o es un resultado o error y τ una traza. La relación puede admitir múltiples resultados
cuando intervienen concurrencia, reloj, servicios externos o modelos de IA. Las garantías de
determinismo requieren fijar dichos factores.

3.    Expresividad y extensión
Sea $L(K)$ el conjunto de definiciones bien formadas y cerradas respecto de las capacidades
y referencias requeridas por el lenguaje asociado a K. La pertenencia a L(K) no implica
ausencia de errores durante la ejecución. Se define A(K) como el conjunto de aplicaciones
admisibles bajo ese lenguaje, los contratos y las políticas fijadas.
Proposición 1 (Extensión conservativa). Si $K \subseteq K'$ y la extensión conserva los tipos,
contratos, interpretaciones y criterios de admisibilidad de todas las definiciones anteriores,
entonces

$$A(K) \subseteq A(K').$$

Demostración. Sea $A \in A(K)$. Cada operación requerida por $A$ pertenece a $K$ y, por inclusión,
a $K'$. Las referencias, tipos y criterios de admisibilidad se conservan por hipótesis. Por tanto
$A \in A(K')$.

La inclusión puede ser estricta, pero no lo es necesariamente: una nueva capacidad podría
ser redundante o expresable por composición de las anteriores. Para garantizar equivalencia
observable se requiere además conservar la semántica de las ejecuciones antiguas bajo un
entorno comparable.

Este principio explica la extensión mediante capacidades genéricas: un generador de PDF
puede reutilizarse en facturas, informes y certificados sin implementar por separado cada caso.
Su incorporación no es una mera edición de metadatos si el motor carece de la operación
ejecutable.

4.    Introspección y conocimiento accesible
Sea $V_a(C)$ la vista de la configuración que un agente $a$ puede consultar de acuerdo con sus
permisos. Incluye definiciones, firmas y relaciones expuestas, pero puede omitir datos, código,
efectos y capacidades internas. Una consulta q recibe como evidencia esa vista y, cuando
corresponda, trazas o estado autorizado.
Proposición 2 (Límite de identificación). Supóngase que existen configuraciones $C_1$ y $C_2$
con $V_a(C_1) = V_a(C_2)$, tales que una capacidad $k$ está presente en una y ausente en la otra.
Ningún procedimiento que observe exclusivamente $V_a$ puede decidir correctamente en ambas
configuraciones si k existe.
Demostración. Las entradas observables son idénticas. Un procedimiento determinista entrega
la misma respuesta en ambos casos, aunque las respuestas correctas difieren. Un procedimiento
aleatorizado induce la misma distribución de respuestas y tampoco puede garantizar corrección
en ambos casos.

En consecuencia, la falta de una capacidad en el catálogo no demuestra su inexistencia
global. Para una solicitud q que ya se tradujo a requisitos formales Q(q), la brecha observable
se define por
$$M_a(q) = Q(q) \setminus K_a,$$
donde $K_a$ representa capacidades declaradas disponibles para el agente. La interpretación debe
distinguir capacidad ausente, no expuesta, no autorizada o incompatible. La traducción de
lenguaje natural a Q(q) puede ser incierta y requiere validación.

5.    Dependencias y análisis de impacto
Sea $G = (D_\rho, E)$ un grafo dirigido con arco x → y cuando x depende de y. Para un conjunto
de definiciones modificadas U , definimos el impacto estructural potencial como

$$I_G(U) = \{x \in D_\rho : \exists u \in U, \ x \leadsto u\}$$

incluyendo caminos de longitud cero.
Proposición 3 (Localidad del impacto estructural). Si todas las dependencias relevantes
están representadas en G, las definiciones fuera de $I_G(U)$ no poseen dependencia transitiva
respecto de U .
Demostración. La existencia de tal dependencia produciría un camino hacia un elemento de
U , contradiciendo la definición de $I_G(U)$.

El conjunto puede calcularse mediante recorrido del grafo inverso en tiempo $O(|D_\rho| + |E|)$,
dada la representación por listas de adyacencia. El resultado es un conjunto de candidatos a
revisión, no una prueba de equivalencia conductual. Para garantizar no interferencia deben
incluirse también dependencias por estado compartido, permisos, efectos, referencias dinámicas
y recursos externos.
Esta estructura permite conectar requerimientos, definiciones y pruebas, y orientar el
diagnóstico de incidentes. Un error de stock, por ejemplo, puede requerir examinar una vista,

su acción, el proceso de venta, una regla, el estado persistido y los permisos. La inspección
declarativa identifica posibles causas; una traza concreta permite contrastarlas.
Teorema 1 (No interferencia bajo clausura de dependencias). Sean A y A′ dos aplicaciones
con las mismas capacidades y contratos, el mismo estado inicial y el mismo contexto. Sean
U las identidades de definiciones que difieren entre ambas y G un grafo que contiene toda
dependencia potencial en cualquiera de las dos aplicaciones, incluidas referencias dinámicas.
Supóngase que la semántica de un fragmento puro es determinista, que cada paso consulta
únicamente definiciones alcanzables desde la raíz r de la operación y que ambas ejecuciones
son finitas. Si $r \notin I_G(U)$, las dos ejecuciones de r producen el mismo resultado.
Demostración. Sea L el conjunto de vértices alcanzables desde r en G. Por hipótesis $L \cap U = \varnothing$;
por tanto las definiciones consultables coinciden. Ambas ejecuciones comienzan con igual
contexto y estado. Supóngase que las configuraciones locales de evaluación coinciden tras j
pasos. El paso siguiente solo puede consultar definiciones de L y capacidades que no cambiaron.
La pureza y el determinismo implican que el paso y su resultado local coinciden. Por inducción
las configuraciones coinciden hasta la finalización, incluido el resultado o error terminal.
La clausura se exige sobre ambos modelos para cubrir cambios de dependencias. Este
resultado no cubre cambios de políticas, estado compartido, efectos externos o capacidades, ni
prueba que el grafo extraído del código sea completo. En particular, no se debe aplicar a una
operación que lea datos afectados por una migración ajena a sus referencias sintácticas.

6.    Evolución gobernada
Distinguimos dos operadores de evolución: $\Delta_D$ modifica definiciones con capacidades
existentes; $\Delta_K$ modifica o amplía las capacidades del entorno. Un tercer nivel, que modifica los
propios intérpretes y validadores, se considera investigación futura. La IA genera propuestas;
no se identifica con la autoridad de publicación.
Sea $V$ un predicado de validación y $P$ un predicado de autorización de cambios. Una
propuesta δ produce una configuración candidata C ′ ; su activación exige $V(C') \land P(C, \delta)$, más
las condiciones operativas pertinentes (migraciones, efectos y transición de versión).
Teorema 2 (Preservación inductiva de invariantes). Sea $F(C, s)$ un invariante sobre configuración y estado. Supóngase que se cumple inicialmente y que toda transición de ejecución y
toda activación autorizada preservan $F$, incluidas las migraciones de estado. Entonces $F$ se
cumple en todo estado alcanzable por una secuencia finita de esas transiciones.
Demostración. Por inducción sobre la longitud de la secuencia. El caso base es la configuración
inicial. Si $F$ vale antes de una transición, la hipótesis de preservación correspondiente implica
que vale después. La conclusión se sigue para toda longitud finita.
El teorema no prueba que los validadores actuales preserven invariantes. Establece la
obligación formal de cada operación y de cada mecanismo de evolución. La aprobación humana
por sí sola tampoco constituye prueba de corrección.
Proposición 4 (Aislamiento de autoría). Si un lector resuelve todas sus definiciones exclusivamente sobre un snapshot inmutable $D_\rho$ , sin fallback al repositorio mutable, entonces los
cambios posteriores de autoría no alteran las definiciones devueltas por ese lector, mientras se
mantenga la misma vinculación.
Demostración. El resultado de cada consulta depende del mismo snapshot y de la misma clave,
y no depende del estado de autoría modificado.
La fijación del snapshot no garantiza por sí sola la reproducción de efectos externos ni el
rollback de datos o de operaciones ya ejecutadas.

7.    Decisiones y optimización
Las reglas de negocio pueden especificar restricciones, políticas o estrategias. En una
extensión del modelo, sea $D_{\mathrm{adm}}(s)$ el conjunto de acciones permitidas en un estado $s$. Una
política $\pi$ asigna una acción admisible a cada estado relevante. Dada una función de desempeño
$J$ y un conjunto de políticas candidatas $\mathcal{P}$, se plantea

$$\sup_{\pi \in \mathcal{P}} J(\pi), \qquad \pi(s) \in D_{\mathrm{adm}}(s).$$

La existencia de un máximo, su cálculo eficiente y la posibilidad de estimar J deben estudiarse
caso por caso. La descripción declarativa de un problema de optimización no elimina su
complejidad computacional.
Un agente de IA puede sugerir políticas alternativas y un evaluador puede compararlas
con escenarios o datos históricos. Si solo se aceptan cambios con $J(\pi_{t+1}) \ge J(\pi_t)$ bajo un
evaluador fijo, la sucesión evaluada es no decreciente. Ello no garantiza mejora en producción,
convergencia de las políticas ni optimalidad global. En RunDef, el cálculo general de objetivos
y la optimización de políticas son propuestas futuras, no prestaciones demostradas por el
informe.

8.    RunDef como caso de referencia
El informe de auditoría del 8 de diciembre de 2026 describe un repositorio PHP con
persistencia SQL, definiciones JSON y motores especializados. El compilador reconoce 27
tipos, con cobertura de validación y ejecución desigual. Los datos operativos se almacenan
separadamente. El ejemplo de pedidos utiliza entidades, una función de crédito, reglas, procesos,
consultas y vistas. Se observan mecanismos de snapshots, publicación por ambiente, permisos
y propuestas de cambios con revisión humana [1].
El MCP entrante ofrece catálogo, consulta, validación y propuesta de definiciones; no
concede ejecución general de procesos, CRUD operativo ni instalación de código. Se informa
una lista de 19 tipos admitidos para propuestas. El MCP saliente permite descubrir herramientas
externas y, mediante flujos gobernados, efectuar determinadas llamadas. El sistema incluye
mecanismos acotados de construcción y evaluación de propuestas, pero no se ha acreditado
autoevolución general.
El principio Todo es una definición designa una aspiración de diseño para los elementos
configurables de aplicación, no una afirmación literal acerca de los datos operativos, los secretos
o el núcleo ejecutable. Del mismo modo, no generar código específico de aplicación no significa
carecer de código ni de lenguajes ejecutables.

9.    Relación con trabajos previos
La arquitectura dirigida por modelos de OMG separa modelos de negocio y plataforma [2].
La investigación sobre modelos en tiempo de ejecución estudia representaciones vinculadas a
sistemas vivos [3]. EUREMA proporciona un antecedente especialmente próximo: un lenguaje de
megamodelos ejecutables para construir y adaptar motores de adaptación [4]. La computación
autonómica aborda ciclos de monitorización, análisis, planificación y ejecución [5]. DMN
formaliza decisiones y reglas de negocio [6]. La reflexión computacional aporta mecanismos de
introspección y modificación de estructuras [7].
Estos antecedentes excluyen una reivindicación amplia de haber inventado modelos ejecutables o software adaptativo. La pregunta comparativa es si un metamodelo integrado de
aplicaciones, capacidades explícitas, introspección para agentes y activación gobernada ofrece

garantías o ventajas mensurables que no se obtienen de igual manera mediante soluciones
existentes. MCP es una interfaz de interacción, no una garantía de comprensión semántica [8].

10.    Programa de validación y problemas abiertos
Para convertir este marco en una contribución científica contrastable se propone:

1. Fijar un commit limpio y un entorno reproducible; ejecutar suites aisladas y registrar
fallos, versiones y cobertura.

2. Especificar un fragmento de expresiones, reglas y procesos con tipos, efectos, errores
y presupuestos. Demostrar determinismo y terminación del fragmento bajo hipótesis
explícitas; verificar lemas seleccionados en Lean 4.

3. Construir una matriz de conformidad por tipo: esquema, intérprete, validación, capacidades, permisos, efectos, exposición y pruebas. Medir la completitud del grafo de
dependencias.

4. Evaluar tareas de requerimientos, diagnóstico de bugs y cambios de reglas frente a una
aplicación convencional de funcionalidad comparable. Medir tiempo, corrección, falsos
diagnósticos, regresiones y costo de validación; repetir con distintos agentes.

5. Investigar contratos de extensión, migración y portabilidad, y comparar sistemáticamente
RunDef con antecedentes. Publicar una especificación y una suite de conformidad
independientes de PHP.

No se establecen aquí completitud de Turing, equivalencia general de aplicaciones, seguridad
formal, optimización autónoma ni superioridad de rendimiento. Los resultados matemáticos
anteriores son deducciones del modelo abstracto, no pruebas del código. La auditoría se basó en
inspección estática de HEAD 9fe1b65 con cambios locales; no ejecutó tests ni inspeccionó una
base activa. La presente versión no ha sido revisada por pares ni verificada mecánicamente. La
reducción de tokens mediante introspección estructurada y la operación continua supervisada
son hipótesis de investigación, no resultados demostrados por las proposiciones de este trabajo.

11.    Conclusión
La propuesta sitúa las definiciones ejecutables y las capacidades como dos niveles complementarios del software. La introspección permite consultar la representación disponible; la
evolución gobernada permite proponer cambios sin identificar la generación de propuestas con
la corrección o autorización de su ejecución. RunDef aporta una arquitectura concreta sobre
la cual investigar estas propiedades. La contribución científica deberá establecerse mediante
especificación formal, pruebas de conformidad y comparación reproducible.

Referencias
[1] Informe consolidado de investigación RunDef, 8 de diciembre de 2026. Auditoría estática
interna del árbol de trabajo. Documento proporcionado por el autor; no publicado.

[2] Object Management Group. Model Driven Architecture. https://www.omg.org/mda/.

[3] M. Szvetits y U. Zdun. Systematic literature review of the objectives, techniques, kinds,
and architectures of models at runtime. Software & Systems Modeling 15, 31–69 (2016).
https://doi.org/10.1007/s10270-013-0394-9.

[4] T. Vogel y H. Giese. Model-Driven Engineering of Self-Adaptive Software with EUREMA.
ACM Transactions on Autonomous and Adaptive Systems (2014). https://doi.org/10.1145/2555612

[5] J. O. Kephart y D. M. Chess. The Vision of Autonomic Computing. Computer (2003).
https://doi.org/10.1109/MC.2003.1160055.

[6] Object Management Group. Decision Model and Notation. https://www.omg.org/dmn/.

[7] P. Maes. Concepts and Experiments in Computational Reflection (1987). https://doi.org/10.1145/38807.38821.

[8] Model     Context   Protocol. Specification repository. https://github.com/modelcontextprotocol/modelcontextprotocol. Versión de protocolo aplicable
pendiente de fijar.
