[English](README.md) | [Português](README.pt-BR.md) | [Español](README.es.md)

# Plugin NEXUS Monday.com

Integración ligera en PHP con la API GraphQL de [Monday.com](https://monday.com) (`https://api.monday.com/v2`), con sincronización bidireccional entre tareas de NEXUS y elementos de Monday.com para todos los planes.

## Funcionalidades
- **Todos los Planes:** Free (200 req/día), Standard (1.000/día), Pro (10.000/día) y Enterprise (25.000/día), con monitoreo diario de cuota y sincronización incremental por lotes (`items(ids: [...])`).
- **Autenticación Segura:** Personal API Token u OAuth 2.0 (`Client ID` + `Client Secret`), cifrados en reposo mediante `nx_encrypt_secret()` (`AES-256-GCM`).
- **Sincronización Bidireccional y Comentarios:** importación Monday → NEXUS (con proyecto predeterminado, columna de prioridad y actualizaciones recientes), importación por lotes filtrados (`monday_import_batch`), envío de tareas y comentarios (`monday_push_comment`), cron programado (`cronjob.json` con límite de 60 min) y receptor webhook (`api.php?action=monday_webhook` con HMAC-SHA256 y `create_update`).
- **Filtros y Triaje IA:** filtros por Grupo y Estado, análisis IA (`monday_ai_analyze`) con modal Markdown (Preview/Raw, exportación `.md` y PDF seguro) y fallback local.
- **MCP Oficial (Opcional):** registro del endpoint `https://mcp.monday.com/mcp` mediante `monday_register_mcp`.
- **Modo Read-Only:** bloqueo opcional contra creación o edición en Monday.com.
