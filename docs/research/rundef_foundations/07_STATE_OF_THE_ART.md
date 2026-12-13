# Estado del arte y antecedentes

La descripción “aplicaciones a partir de definiciones ejecutables” tiene antecedentes en ingeniería dirigida por modelos. Una contribución científica requiere especificar qué propiedades son distintas de las conocidas y compararlas con alcance equivalente.

| Línea | Antecedente y referencia | Relación/precaución |
|---|---|---|
| Model-Driven Architecture | OMG, [MDA](https://www.omg.org/mda/) | Modelos especifican funcionalidad separada de plataforma y transformaciones. Antecedente amplio a “define, don't write”. |
| Models at Runtime | Schmidt (ed.) y literatura relacionada; Vogel, Seibel, Giese, [The Role of Models and Megamodels at Runtime](https://arxiv.org/abs/1805.07396); revisión [DOI 10.1007/s10270-013-0394-9](https://doi.org/10.1007/s10270-013-0394-9) | Mantener modelos conectados con sistema vivo, para observar/razonar/adaptar. Sincronización modelo-runtime es cuestión central. |
| EUREMA | Thomas Vogel, Holger Giese, [Model-Driven Engineering of Self-Adaptive Software with EUREMA](https://doi.org/10.1145/2555612), [arXiv](https://arxiv.org/abs/1805.07353) | Modelos ejecutables y runtime interpreter para lógica de adaptación. Cercano a reglas/procesos y evolución, pero distinto alcance empresarial. |
| Reflexión / MOP | Pattie Maes, *Computational Reflection in Class-Based Object-Oriented Languages*, [DOI 10.1145/74877.74910](https://doi.org/10.1145/74877.74910) | Inspección/modificación meta-nivel. No implica aplicación universal definida por modelos ni gobierno de releases. |
| Decisiones | OMG [DMN](https://www.omg.org/dmn/), [DMN 1.5](https://www.omg.org/spec/DMN/1.5/) | Especificación precisa de decisiones/reglas; diseñada para complementar BPMN/CMMN. Regla `when/then/else` de RunDef no debe presentarse como novedad por sí misma. |
| Autoadaptación | Kephart y Chess, “The Vision of Autonomic Computing”, [DOI 10.1109/MC.2003.1160055](https://doi.org/10.1109/MC.2003.1160055) | MAPE-K: monitor-analyze-plan-execute sobre conocimiento. RunDef incluye piezas gobernadas, no necesariamente ciclo autónomo. |
| Low-code | Revisión sobre modelado low-code, [DOI 10.1007/s10270-021-00964-0](https://doi.org/10.1007/s10270-021-00964-0) | Campo diverso; “low-code” no tiene semántica única ni garantiza introspección/portabilidad. |
| MCP | [Especificación oficial](https://github.com/modelcontextprotocol/modelcontextprotocol/tree/main/docs/specification) | Protocolo de contexto/herramientas; no constituye metamodelo total. La versión exacta aplicable debe fijarse al validar interoperabilidad. |
| LLM en software engineering | Survey [arXiv:2312.15223](https://arxiv.org/abs/2312.15223), revisión [DOI 10.1145/3695988](https://doi.org/10.1145/3695988) | Asistencia de IA es área amplia; proponer modelo no equivale a cambio seguro, correcto y desplegado. |

## Posición prudente

El material inspeccionado respalda una implementación que integra varias familias de definiciones y motores con procesos de release, permisos y propuestas. No demuestra que esa combinación sea inédita; se necesita revisión sistemática de sistemas low-code/MDE, runtimes empresariales, rule engines y modelos de aplicación vivos.

La comparación futura debería evaluar al menos: metamodelo, ejecución interpretada/generada, live model, modificación runtime, cobertura semántica, introspección, versionado, governance, efectos, portabilidad, AI access, garantías formales.

Las referencias directas anteriores fueron consultadas online el 2026-12-08. Fecha/versiones pueden cambiar, especialmente especificación MCP; anclar versión y snapshot al paper.
