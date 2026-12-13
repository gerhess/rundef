# Integraciones empresariales

RunDef modela la integración como conocimiento ejecutable. La pantalla **Integraciones** permite definir endpoints entrantes, conectores salientes, autenticación, contratos y transformaciones, y operar secretos, identidades y colas sin incorporar credenciales en las definiciones.

## Flujo entrante

1. Crear una identidad consumidora y los secretos necesarios.
2. Crear un `AUTH_PROFILE` y un `CONTRACT` JSON Schema o XSD.
3. Crear una `TRANSFORMATION` si el contrato externo difiere del modelo interno.
4. Crear un `API_ENDPOINT`, indicar ruta, método, formatos, perfil, contrato y despacho a `PROCESS` o `EVENT`.
5. Publicar la definición. La URL queda bajo `/api/external/{ruta}`.

El gateway aplica formato, autenticación, antireplay HMAC, rate-limit, contrato, transformación, idempotencia y correlación antes de ejecutar el destino. Los endpoints `ASYNC` escriben en la cola y responden HTTP 202.

## Flujo saliente

Un `CONNECTOR` define protocolo, destino, perfil y operaciones. Un proceso utiliza el paso `INVOKE_CONNECTOR`. Se admiten REST/HTTP, JSON, XML, SOAP, FORM, FTP/FTPS y SFTP/SCP, tanto sincronizados como encolados.

Los perfiles soportan API Key, Bearer, Basic, Digest, OAuth2 Client Credentials, JWT HS256/RS256, HMAC, mTLS, WS-Security UsernameToken/X509, usuario y contraseña planos sobre TLS y claves SSH.

## Operación

El centro de operación muestra estados `PENDING`, `PROCESSING`, `COMPLETED`, `RETRY` y `DEAD`, intentos, correlación y reproceso. El worker se ejecuta con:

```bash
php8.2 scripts/integration_worker.php
php8.2 scripts/integration_worker.php --once --limit=50
```

Para seleccionar una aplicación por su código, agregá `--application=demo` (reemplazá `demo` por el código correspondiente). Cuando una aplicación usa releases, cada mensaje conserva el release que lo recibió aunque se active otra versión antes de procesarlo.

Para producción debe ejecutarse continuamente mediante systemd, Supervisor o el orquestador utilizado por la instalación.

## Especificaciones

- `GET /api/integrations/openapi` genera OpenAPI 3.0 desde endpoints publicados.
- `GET /api/integrations/wsdl/{namespace.codigo}` genera WSDL para un endpoint SOAP publicado.

Ambas rutas de administración requieren sesión. Las llamadas de negocio externas no utilizan sesión ni CSRF y aplican la autenticación configurada en cada endpoint.

## Configuración de seguridad

Definir `RUNDEF_MASTER_KEY` con una clave estable y exclusiva antes de usar producción. Los secretos y tokens OAuth se cifran en reposo. Certificados, claves privadas y contraseñas deben guardarse en la bóveda y referenciarse como `secret:codigo`.
