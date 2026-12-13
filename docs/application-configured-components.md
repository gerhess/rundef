# Componentes configurados por aplicación

Los componentes `operation-form` y `query-action-list` son primitivas genéricas de presentación. Cada definición de vista aporta las entidades, consultas, reglas, procesos, campos, bindings y etiquetas. El runtime no contiene estados ni reglas de una aplicación concreta.

## Contratos

- `operation-form`: requiere `entity`, `work_item_query`, `process`, `search_fields`, `fields` y `process_inputs`. Admite bindings para la consulta, presentación mediante `display_fields` y reglas opcionales `eligibility_rule` y `submit_rule`.
- `query-action-list`: requiere `query`; admite `row_process`, `columns`, `search_fields`, `form_fields` y `process_inputs`. La interpretación del resultado del proceso puede declararse mediante `result_success_path`, `result_success_value` y `result_message_path`.
- Los bindings pueden leer `record`, `workItem`, `row` y `fields`, o usar el dato de plataforma `runtime.now`.
- El compilador valida que las referencias existan y apunten al tipo de definición adecuado.

La navegación se configura también en la definición `VIEW`, bajo `payload.menu`: `visible`, `label`, `group`, `order`, `icon` y `group_icon`. Sin grupo, la pantalla aparece como elemento directo; con grupo, el runtime la organiza bajo el encabezado indicado. No hace falta crear una entidad de menú ni codificar sus campos en el motor.

Las definiciones concretas pertenecen al espacio de definiciones de cada aplicación. Los archivos JavaScript y PHP implementan el comportamiento genérico de presentación, bindings, validación HTML y despacho a las definiciones configuradas.
