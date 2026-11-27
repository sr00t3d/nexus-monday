[English](README.md) | [Português](README.pt-BR.md) | [Español](README.es.md)

# Plugin NEXUS Monday.com

Integração leve em PHP com a API GraphQL do [Monday.com](https://monday.com) (`https://api.monday.com/v2`), com sincronização bidirecional entre tarefas do NEXUS e itens do Monday.com para todos os planos.

## Funcionalidades
- **Todos os Planos:** Free (200 req/dia), Standard (1.000/dia), Pro (10.000/dia) e Enterprise (25.000/dia), com monitoramento diário de cota e sync incremental em lote.
- **Autenticação Segura:** Personal API Token ou OAuth 2.0 (`Client ID` + `Client Secret`), criptografados em repouso via `nx_encrypt_secret()` (`AES-256-GCM`).
- **Sincronização Bidirecional & Comentários:** importação Monday → NEXUS (com projeto padrão, coluna de prioridade e updates recentes), importação em lote filtrado (`monday_import_batch`), envio de tasks e comentários (`monday_push_comment`), cron agendado (`cronjob.json` com throttle de 60 min) e receptor de webhook (`api.php?action=monday_webhook` com HMAC-SHA256 e `create_update`).
- **Filtros & Triagem IA:** filtros por Grupo e Status, análise IA (`monday_ai_analyze`) com modal Markdown (Preview/Raw, exportação `.md` e PDF seguro) e fallback local.
- **MCP Oficial (Opcional):** registro do endpoint `https://mcp.monday.com/mcp` via `monday_register_mcp`.
- **Modo Read-Only:** trava opcional contra criação/edição no Monday.com.
