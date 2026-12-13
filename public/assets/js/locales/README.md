# Language packs

[Guía en español](README.es.md)

RunDef's language selector reads the available languages from `manifest.json`. Spanish is the source language and is always available. English translations currently live in `../i18n.js`.

To add another language:

1. Add its BCP 47 code and display name to the `languages` array in `manifest.json` (for example, `fr` and `Français`).
2. Add `<code>.json` beside the manifest. It must be a JSON object whose keys are the original Spanish interface strings and whose values are their translations. For example:

   ```json
   {
     "Idioma": "Langue",
     "Aplicaciones": "Applications",
     "Guardar": "Enregistrer"
   }
   ```

3. Commit the manifest entry and translation file. The selector discovers the language automatically; no application logic changes are needed.

Application-specific labels and messages can use the same source-string keys in each language pack. Keep source strings stable so packs continue to match them. If a string has no translation, RunDef displays its original text.
