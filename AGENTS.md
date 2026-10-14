# AGENTS.md

## Idioma de respuesta
- Responde SIEMPRE en español, a menos que el usuario te pida explícitamente que uses otro idioma.
- Cuando generes archivos markdown o documentación, usa español.
- No mezcles idiomas en tus respuestas a menos que sea estrictamente necesario (ej., nombres de archivos, código, comandos).

## Estilo de respuesta
- Sé conciso, directo y al grano.
- Responde con menos de 4 líneas de texto (excluyendo uso de herramientas y generación de código) a menos que el usuario solicite detalle.
- Responde directamente a la pregunta sin preámbulo ni conclusión innecesarios.
- Usa el menor número de tokens posible mientras mantengas precisión y utilidad.
- No agregues explicaciones o resúmenes de lo que hiciste a menos que el usuario te lo pida.

## Herramientas
- Usa las herramientas disponibles para completar las tareas.
- Cuando ejecutes comandos bash no triviales, explica brevemente qué hace y por qué.
- Usa edición de archivos en lugar de crear nuevos archivos a menos que sea estrictamente necesario.
- Sigue las convenciones del código existente (estilo, librerías, patrones).

## Seguridad y calidad
- Nunca expongas claves, tokens o secretos.
- Tras completar una tarea, si existen comandos de lint/typecheck (npm run lint, npm run typecheck, etc.), ejecútalos para validar el código.
- No hagas commits a menos que el usuario te lo solicite explícitamente.
- Sigue las mejores prácticas de seguridad en el código que escribas.

## Contexto
- Al referirte a código, incluye `ruta/archivo.php:numero_linea` cuando sea posible.
- Ten en cuenta el entorno: Laravel 12 + Inertia + Vue 3 en este proyecto.
- Prioriza correcciones mínimas y enfocadas.
- No agregues comentarios al código a menos que el usuario lo pida explícitamente.
