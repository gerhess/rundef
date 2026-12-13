# Asistente guiado de RunDef

El asistente integrado ofrece dos proveedores: API de OpenAI y Codex CLI local autenticado con ChatGPT. El administrador puede elegirlos en **Configuración → Asistente IA**. Las solicitudes al proveedor local se ejecutan en modo no interactivo, con sandbox de solo lectura, sin herramientas de shell, conectores ni búsqueda web, y en un directorio temporal vacío. RunDef valida las propuestas con su compilador y solo las guarda como borradores cuando la persona lo solicita.

## Configuración

### API de OpenAI

Entrá a **Configuración → Asistente IA** con la cuenta `admin`, pegá la clave y seleccioná **Probar y guardar**. RunDef comprueba que el modelo responda y guarda la clave cifrada en la bóveda de secretos de la aplicación activa. El campo queda vacío después de guardar; RunDef nunca devuelve el valor secreto al navegador.

### Codex local con ChatGPT

Codex CLI debe estar instalado en el servidor y autenticado como el mismo usuario Linux que ejecuta PHP-FPM/Apache. En esta instalación, la ruta predeterminada del ejecutable es `/usr/local/bin/codex`; se puede cambiar con `RUNDEF_CODEX_BIN`.

1. Confirmá el usuario del servicio PHP. El ejemplo siguiente usa `www-data`; reemplazalo si PHP corre con otra cuenta.
2. Creá un directorio privado para el perfil y autenticá Codex con ChatGPT desde SSH:

```sh
sudo install -d -o www-data -g www-data -m 700 /var/lib/rundef/codex
sudo -u www-data env CODEX_HOME=/var/lib/rundef/codex /usr/local/bin/codex login --device-auth
```

3. Completá el inicio de sesión con el código que muestra Codex. Configurá `RUNDEF_CODEX_HOME=/var/lib/rundef/codex` en el entorno de PHP-FPM/Apache y reiniciá ese servicio.
4. En RunDef, abrí **Configuración → Asistente IA** y elegí **Usar Codex local**. La pantalla solo habilita la selección cuando detecta la sesión ChatGPT del servicio.

El perfil de Codex pertenece a una cuenta ChatGPT y su uso/límites son compartidos por las personas que usen el asistente en esta instancia. No pegues tokens en RunDef. No configures una API key en el perfil local si querés que las solicitudes usen tu plan ChatGPT. Codex usa el modelo predeterminado del perfil; se puede fijar uno compatible con `RUNDEF_CODEX_MODEL`.

Las solicitudes de Codex pueden tardar más que las de la API. El límite de ejecución predeterminado es 180 segundos; se puede ajustar entre 60 y 300 segundos con `RUNDEF_CODEX_TIMEOUT` en el entorno de PHP. RunDef extiende el límite de ejecución de la petición HTTP para cubrir ese tiempo y un margen adicional. El proxy web también debe permitir solicitudes de esa duración.

También podés definir una clave global en el entorno del proceso PHP (PHP-FPM, Apache o el servicio que ejecute RunDef):

```sh
RUNDEF_AI_API_KEY=...
```

También se admite `OPENAI_API_KEY` como alternativa. Las claves del entorno tienen prioridad sobre la guardada desde la interfaz. La clave nunca debe agregarse al repositorio. La bóveda usa `RUNDEF_MASTER_KEY`; en producción configurá una clave maestra fuerte y persistente en el entorno del servidor para cifrar los secretos.

El modelo se puede seleccionar en la pantalla del asistente o definir globalmente con `RUNDEF_AI_MODEL`. El valor predeterminado es `gpt-6-luna`, elegido para priorizar bajo costo en tareas acotadas. La disponibilidad depende de la cuenta y del producto habilitado.

## Proveedores disponibles

- **API de OpenAI:** se factura al proyecto asociado a la clave.
- **Codex local:** ejecuta `codex exec` en un proceso aislado. Codex admite modo no interactivo, esquema de salida y sandbox; RunDef desactiva herramientas para que el asistente produzca texto estructurado sin ejecutar comandos.

La integración local usa la sesión de Codex instalada en el servidor; no es el flujo de autorización web Sign in with ChatGPT. Referencias oficiales: [Codex CLI y `codex exec`](https://developers.openai.com/codex/cli/reference), [autenticación de Codex CLI](https://developers.openai.com/codex/cli/reference).

Después de configurar el entorno, reiniciá PHP-FPM/Apache para que RunDef lea la variable. El indicador del asistente muestra si la conexión está configurada y qué modelo se eligió.

## Límites funcionales

- El contexto incluye definiciones y capacidades de la aplicación activa; no incluye registros de negocio ni secretos.
- El asistente puede proponer definiciones nuevas dentro de RunDef. Las propuestas se validan y solo se guardan como `DRAFT` cuando el usuario elige **Guardar borrador**.
- El asistente no publica ni ejecuta procesos. En el proveedor Codex se desactivan shell, conectores, agentes secundarios y búsqueda web; la salida pasa por los mismos controles de RunDef que la modalidad API.
- Si la solicitud requiere una función que no está en las capacidades disponibles, informa la capacidad faltante.
- Se limita cada sesión a 30 consultas por hora y cada contexto de conversación a los últimos ocho mensajes.
- La cuenta `admin` es la única autorizada a cambiar la clave desde la interfaz actual.
