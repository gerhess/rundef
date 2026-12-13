# Voz local del asistente

RunDef puede leer las respuestas con Piper, un sintetizador neuronal ejecutado localmente. El navegador recibe un WAV autenticado por sesión; el texto y el audio temporal no se guardan en la aplicación. Si Piper no está disponible, el chat usa la síntesis del navegador como alternativa.

## Instalación en Linux

La instalación de referencia para este proyecto usa `storage/piper` (está excluido de Git):

```sh
python3 -m venv storage/piper/venv
storage/piper/venv/bin/python -m pip install 'piper-tts[http]'
mkdir -p storage/piper/voices
storage/piper/venv/bin/python -m piper.download_voices es_AR-daniela-high --data-dir storage/piper/voices
touch storage/piper/speech.lock
sudo chown www-data:www-data storage/piper/speech.lock
sudo chmod 660 storage/piper/speech.lock
```

El usuario Linux de Apache/PHP necesita permiso de lectura y ejecución sobre el entorno virtual, permiso de lectura sobre los archivos de voz y escritura sobre `speech.lock`, usado para limitar la síntesis a una solicitud por vez. En esta unidad el usuario es `www-data`; ajustá propietario/grupo si tu PHP usa otra cuenta. No necesita permiso de escritura en el entorno virtual ni en los modelos. El servicio PHP elimina los WAV temporales después de usarlos.

Para mantener el modelo cargado en memoria, instalá e iniciá el servicio local incluido:

```sh
sudo install -m 644 config/rundef-piper.service /etc/systemd/system/rundef-piper.service
sudo systemctl daemon-reload
sudo systemctl enable --now rundef-piper
```

El servicio escucha únicamente en `127.0.0.1:5055`; la aplicación PHP autentica la sesión antes de solicitar audio. Si el servicio persistente se detiene, RunDef conserva una alternativa que invoca Piper en modo CLI.

Valores predeterminados:

- `RUNDEF_PIPER_PYTHON=<ruta-del-proyecto>/storage/piper/venv/bin/python3`
- `RUNDEF_PIPER_DATA_DIR=<ruta-del-proyecto>/storage/piper/voices`
- `RUNDEF_PIPER_VOICE=es_AR-daniela-high`
- `RUNDEF_PIPER_HTTP_URL=http://127.0.0.1:5055/synthesize`

Se pueden definir en el entorno de PHP-FPM/Apache para cambiar rutas o voz. Reiniciá el servicio PHP/Apache luego de cambiar el entorno.

La ruta de síntesis requiere una sesión autenticada y token CSRF, limita cada texto a 3000 caracteres y procesa una solicitud simultánea por instancia.

## Atribución de la voz

El modelo `es_AR-daniela-high` declara español argentino, calidad alta y datos de entrenamiento de OpenSLR 61 bajo CC BY-SA 4.0. Si se distribuye el modelo o material derivado, conservar la atribución y cumplir la licencia indicada en su tarjeta de modelo. Revisá la tarjeta de modelo antes de cambiar de voz.
