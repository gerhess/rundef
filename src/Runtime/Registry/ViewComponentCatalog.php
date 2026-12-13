<?php
declare(strict_types=1);

namespace RunDef\Runtime\Registry;

/** Backend contract catalog for handlers loaded by the browser runtime. */
final class ViewComponentCatalog
{
    public const TYPES = ['grid','kpi','chart','card','button','view-header','text','divider','container','select','row','column','tabs','tab','accordion','field','entity-suggest','entity-selector','operation-form','query-action-list','image','menu','region','block'];
    public static function types(): array { return self::TYPES; }

    public static function contracts():array
    {
        return [
            'grid'=>[
                'purpose'=>'Listado de registros y formularios CRUD del runtime.',
                'properties'=>['entity'=>'referencia ENTITY; habilita dyn-grid y sus formularios Nuevo/Editar por defecto','columns'=>'lista opcional de códigos de atributos','column_labels'=>'mapa opcional de etiquetas','query'=>'alternativa a entity: listado QUERY sin formularios CRUD automáticos'],
                'behavior'=>'Con entity, Nuevo abre un formulario generado desde attributes. BOOLEAN produce checkbox; MONEY/DECIMAL/INTEGER un campo numérico; ENTITYREFERENCE un select de registros de attribute.entity. Guardar invoca DataEngine y sus behaviors, sin necesitar un PROCESS adicional.',
                'limitations'=>['Los permisos del usuario se comprueban en cada operación.','El formulario CRUD no ejecuta automáticamente un proceso de negocio separado; las reglas comunes deben estar en behaviors de la entidad.'],
            ],
            'entity-suggest'=>[
                'purpose'=>'Selector de registros existentes con búsqueda por texto.',
                'properties'=>['entity'=>'referencia ENTITY','search_fields'=>'lista de códigos de atributos que se buscan','title_field'=>'atributo mostrado como título','detail_fields'=>'lista de atributos mostrados como detalle','selection_bindings'=>'mapa atributo_del_registro => binding_destino para completar otros campos'],
                'behavior'=>'Al seleccionar guarda el ID en screen.<id> y publica los atributos configurados en selection_bindings en el contexto de pantalla. Al limpiar la selección vacía esos bindings.',
                'limitations'=>['No crea registros cuando no hay coincidencias.'],
            ],
            'entity-selector'=>['alias_of'=>'entity-suggest'],
            'operation-form'=>[
                'purpose'=>'Formulario de búsqueda y ejecución de una operación definida por una aplicación.',
                'properties'=>['entity'=>'ENTITY fuente de búsqueda','search_fields'=>'atributos buscables','work_item_query'=>'QUERY que devuelve el registro de trabajo','work_item_query_inputs'=>'bindings para la QUERY','eligibility_rule'=>'RULE opcional','eligibility_rule_inputs'=>'bindings para la RULE','display_fields'=>'datos configurables del registro','fields'=>'campos del formulario','process'=>'PROCESS que ejecuta la operación','process_inputs'=>'mapa declarativo de entradas del proceso','submit_rule'=>'RULE opcional previa al proceso','submit_rule_inputs'=>'bindings para la RULE'],
                'behavior'=>'El componente presenta campos configurados, consulta la RULE y envía los valores al PROCESS indicado. No contiene estados, categorías ni reglas de dominio.',
                'limitations'=>['La validación y autorización de negocio deben repetirse en el proceso de aplicación.','La vista debe proveer todas las referencias y etiquetas de la aplicación.'],
            ],
            'query-action-list'=>[
                'purpose'=>'Listado configurable de registros y formulario para ejecutar un proceso de aplicación.',
                'properties'=>['query'=>'QUERY fuente de filas','columns'=>'columnas y etiquetas','search_fields'=>'atributos buscables','row_process'=>'PROCESS asociado a la acción','form_fields'=>'campos solicitados','process_inputs'=>'mapa declarativo de entradas del proceso','result_success_path'=>'ruta opcional al indicador de éxito devuelto por el proceso','result_success_value'=>'valor que representa éxito','result_message_path'=>'ruta opcional al mensaje devuelto por el proceso'],
                'behavior'=>'El componente renderiza filas y campos declarados por la vista y envía los valores al PROCESS configurado. No codifica estados, entidades ni criterios de resolución.',
                'limitations'=>['La QUERY y el PROCESS de la aplicación definen qué registros aparecen y qué acciones son válidas.'],
            ],
        ];
    }

}
