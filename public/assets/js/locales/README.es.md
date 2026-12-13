# Paquetes de idioma

[English guide](README.md)

El selector de RunDef obtiene los idiomas disponibles desde `manifest.json`. El español es el idioma fuente y siempre está disponible. Las traducciones actuales al inglés están en `../i18n.js`.

Para agregar otro idioma:

1. Agregá su código BCP 47 y el nombre visible en el arreglo `languages` de `manifest.json` (por ejemplo, `fr` y `Français`).
2. Creá `<código>.json` junto al manifiesto. Debe ser un objeto JSON cuyas claves sean los textos originales de la interfaz en español y cuyos valores sean las traducciones. Por ejemplo:

   ```json
   {
     "Idioma": "Langue",
     "Aplicaciones": "Applications",
     "Guardar": "Enregistrer"
   }
   ```

3. Incluí en el repositorio la entrada del manifiesto y el archivo de traducciones. El selector detectará automáticamente el idioma, sin cambios en la lógica de la aplicación.

Las etiquetas y mensajes propios de una aplicación pueden agregarse a los mismos paquetes de idioma usando el texto original como clave. Conviene mantener estables los textos fuente para que las traducciones sigan coincidiendo. Si falta una traducción, RunDef muestra el texto original.
