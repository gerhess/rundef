# Contribuir a RunDef
Gracias por contribuir a RunDef. El proyecto es mantenido por Gerardo Hess y se distribuye bajo la GNU Affero General Public License, versión 3 (AGPL-3.0-only).

## Autoría y licencia de las contribuciones

Al enviar un pull request o una contribución, confirmás que tenés derecho a enviar ese contenido, que es original o compatible con sus licencias, y aceptás que se distribuya bajo AGPL-3.0-only. Las contribuciones permanecen atribuidas a sus autores; no se requiere una cesión general de copyright.


1. Creá una rama desde `main`.
2. Mantené separadas las capacidades universales del runtime y las definiciones de cada aplicación.
3. No agregues lógica de negocio específica al core.
4. Agregá o actualizá pruebas cuando modifiques comportamiento.
5. Ejecutá `python3 scripts/test_isolated.py` y validaciones de sintaxis con PHP 8.2 antes de abrir un pull request. El ejecutor necesita Python 3 y acceso administrativo local mediante `sudo -n mysql` para crear y eliminar exclusivamente su base y usuario temporales. No ejecutes los scripts de `tests/` directamente contra una instalación con datos reales.
6. Documentá cambios de modelo, migraciones y compatibilidad.

Los cambios deben ser revisables, trazables y compatibles con instalaciones existentes.
## Aviso de copyright

El copyright del proyecto principal corresponde a:

```text
Copyright (C) 2026 Gerardo Hess
```

Los archivos incorporados desde terceros mantienen sus propios avisos y condiciones de licencia.
