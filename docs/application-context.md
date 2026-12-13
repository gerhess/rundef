# Application-owned context

`APP_CONTEXT` is the RunDef mechanism for application-specific session selectors and assistant guidance. RunDef owns the interpreter and validation; each application owns the entities, labels, selection rules, and business `SKILL` definitions.

An application may have one `APP_CONTEXT` definition. Its payload has this shape:

```json
{
  "session_contexts": [
    {
      "key": "site",
      "entity": "operations.site",
      "label": "Site",
      "title": "Select a site",
      "description": "The selected site is used for this session.",
      "option_label": "name",
      "option_detail": "code",
      "active_filter": { "field": "enabled", "equals": true },
      "show_in_header": true
    }
  ],
  "assistant_skills": ["operations.site-policy"]
}
```

Each selector reads records from its declared entity, applies the optional equality filter, stores the selected record ID in browser session storage under the declared key, and passes that key/value map to the screen runtime. The application can use the value in its own view, query, rule, or process definitions. `assistant_skills` references application-owned `SKILL` definitions whose instructions are included in the assistant context for that application.

The compiler checks the selector shape, entity and attribute references, field names, filter values, skill references, and singleton constraint. The web client escapes displayed labels and only persists the selected record ID.

The browser session map is client-controlled. It is presentation/runtime context, not an authorization boundary. Any operation that depends on a selected site, account, facility, or other resource must validate the selection and permissions on the server side.

Applications with no `APP_CONTEXT` continue without a session selector. A context definition with selectors requires readable records in the configured entity. The context definition must be part of the active application runtime to affect users.

## Separation boundary

Business policies belong in application-owned `SKILL`, `RULE`, `PROCESS`, `QUERY`, and `ENTITY` definitions. `APP_CONTEXT` associates application guidance and session inputs with the app. It does not create a new runtime capability or grant permissions.

Custom JavaScript view handlers still require an installed runtime component. They are not converted into declarative application definitions by this mechanism. Application-specific handlers therefore remain a separate packaging problem and must not be misrepresented as portable metadata.
