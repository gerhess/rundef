# RunDef

**Don't write applications. Define them.**<br>
**DEFINE · UNDERSTAND · RUN · DECIDE · EVOLVE**

[English](README.md) · [Documentos fundacionales](docs/foundations/README.md) · [Licencia](LICENSE) · [Contribuir](CONTRIBUTING.md)

RunDef es un entorno de desarrollo de aplicaciones basado en definiciones ejecutables y capacidades reutilizables del runtime. Su línea de diseño es **Definition-Driven Computing (DDC)**: representar mediante definiciones la estructura y el comportamiento que el sistema admite, y hacer que un runtime compartido los valide, consulte y ejecute.

El proyecto comenzó el **18 de septiembre de 2026**. Esta edición de la documentación pública está fechada el **12 de diciembre de 2026**.

DDC es un modelo conceptual propuesto, no un estándar publicado ni una afirmación de que cualquier parte de una aplicación pueda definirse sin código. El runtime y sus capacidades siguen siendo software implementado. Si un requerimiento excede esas capacidades, es necesario ampliar el runtime.

## Organización

- **Definiciones** describen elementos admitidos de la aplicación, como entidades, atributos, relaciones, vistas, reglas, funciones, consultas, eventos, procesos e integraciones.
- **Capacidades** implementan operaciones que las definiciones pueden utilizar. Una definición no crea una operación que el runtime no ofrece.
- **Runtime** valida e interpreta definiciones, administra estado y efectos de la aplicación, y registra evidencia de ejecución.
- **RunDef Studio** ofrece herramientas para configurar aplicaciones y sus definiciones.
- **Integración MCP** permite descubrir y consultar definiciones con autorización, validar cambios propuestos y enviarlos a revisión. Una propuesta no se aplica automáticamente; el flujo actual contempla revisión humana autorizada.

RunDef pone el foco en describir el comportamiento de una aplicación mediante un modelo que el runtime puede consultar y ejecutar. En el desarrollo convencional, ese comportamiento suele distribuirse entre código, configuración, esquemas y documentación. En el desarrollo asistido por IA, RunDef expone partes de su modelo para inspección estructurada y propuestas gobernadas. Son diferencias de arquitectura, no afirmaciones de superioridad en costo, velocidad, corrección o consumo de tokens; esas ventajas requieren evidencia comparativa.

## Implementación actual

El repositorio contiene un runtime PHP y RunDef Studio, definiciones de aplicaciones basadas en JSON y motores para datos, ciclo de vida de entidades, expresiones, funciones, reglas, consultas, eventos y procesos. También incluye controles de acceso, auditoría y trazas de ejecución, versiones publicables de definiciones de aplicaciones, un marco para integraciones configuradas y servicios MCP.

La interfaz MCP para agentes permite consultar el catálogo y las definiciones, validar propuestas y enviarlas a revisión. También se pueden descubrir y llamar herramientas MCP externas mediante conexiones configuradas y revisadas. Consultá la [guía de API para agentes](docs/agent_api.md) para conocer la interfaz y sus límites actuales.

Estas afirmaciones describen capacidades presentes en el árbol de código actual. No certifican cada despliegue ni implican que todas las funciones se hayan validado de forma independiente en producción. La versión inicial de software etiquetada es [v0.1.0](https://github.com/gerhess/rundef/tree/v0.1.0), fechada el 12 de diciembre de 2026. Las versiones indicadas en los documentos fundacionales son versiones documentales, no versiones del software.

## Primeros pasos

### Requisitos

- PHP 8.2 con `pdo_mysql` y `json` habilitados.
- MySQL 8 o MariaDB 10.6 o posterior.
- Una base y una cuenta para RunDef. El instalador puede crear la base si la cuenta tiene permiso; si no, debe crearla un administrador y otorgar acceso.

### Instalación

Desde la raíz del repositorio, ejecutá el instalador interactivo:

```bash
php8.2 scripts/install.php
```

El instalador crea la configuración local de base de datos, aplica las migraciones incluidas en el repositorio y prepara RunDef Studio. Elegí una contraseña inicial de administrador de al menos 12 caracteres.

Para una instalación no interactiva, definí las credenciales de base de datos y la contraseña de administrador en el entorno y ejecutá:

```bash
RUNDEF_DB_HOST=localhost \
RUNDEF_DB_PORT=3306 \
RUNDEF_DB_NAME=rundef \
RUNDEF_DB_USER=rundef \
RUNDEF_DB_PASSWORD='cambiar' \
RUNDEF_ADMIN_PASSWORD='una-clave-de-al-menos-12-caracteres' \
RUNDEF_NON_INTERACTIVE=1 \
php8.2 scripts/install.php --no-interaction
```

Mantené `config/local.php` y las credenciales reales fuera del control de versiones. Iniciá el servidor de desarrollo con:

```bash
php8.2 -S 127.0.0.1:8000
```

Abrí <http://127.0.0.1:8000> e iniciá sesión como `admin`. Para conocer los detalles de instalación, las integraciones y los requisitos de pruebas, consultá el [índice de documentación](docs/README.md) y la [guía de API para agentes](docs/agent_api.md).

## Investigación y próximos pasos

Los documentos fundacionales plantean preguntas sobre modelos ejecutables, introspección, evolución gobernada y soporte a decisiones. Son líneas de investigación, no garantías establecidas. El [roadmap](ROADMAP.md) separa la implementación actual del trabajo propuesto.

## Contribuir

Las contribuciones son bienvenidas. Consultá [CONTRIBUTING](CONTRIBUTING.md) para conocer las convenciones del proyecto, las pruebas y el proceso de revisión. Separá claramente el comportamiento implementado de las propuestas e incluí evidencia para las afirmaciones sobre el sistema.

## Cita

Consultá [CITATION.cff](CITATION.cff). No se informa una versión de software ni una fecha de lanzamiento porque el repositorio todavía no tiene una versión etiquetada.
