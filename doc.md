# Monday.com Integration

Integração leve em PHP puro com a API GraphQL do **Monday.com** (`https://api.monday.com/v2`), suportando sincronização bidirecional entre tarefas do NEXUS e itens do Monday.com.

## Recursos
- **Planos suportados:** Free (200 req/dia), Standard (1.000/dia), Pro (10.000/dia) e Enterprise (25.000/dia), com contador diário de cota e sincronização incremental em lote (`items(ids: [...])`).
- **Autenticação:** Personal API Token ou OAuth 2.0 App (`Client ID` + `Client Secret`), armazenados criptografados via `nx_encrypt_secret()` (`AES-256-GCM`) e mascarados na interface.
- **Modo Somente Leitura (Read-Only):** bloqueia mutations (`create_item`, `change_multiple_column_values`, `create_update`).
- **Sincronização Bidirecional & Comentários:** importação Monday → NEXUS (com projeto padrão, prioridade configurável e updates recentes), envio NEXUS → Monday, push de comentários (`monday_push_comment`), reconciliação em lote (`monday_sync_all`), importação em lote filtrado (`monday_import_batch`), cron automático (`cronjob.json` com throttle de 60 min) e webhook (`api.php?action=monday_webhook`) com handshake `challenge`, HMAC-SHA256 e eventos `create_update` (com proteção anti-loop `[NEXUS]`).
- **Filtros & Triagem IA:** filtros por Grupo e Status na aba Boards & Itens, análise/triagem via IA (`monday_ai_analyze`) com modal Markdown (`Preview`/`Markdown`, cópia, exportação `.md` e PDF seguro) e fallback determinístico local.
- **MCP Oficial (Opcional):** registro/remoção do servidor MCP remoto oficial (`https://mcp.monday.com/mcp`) via `monday_register_mcp`.

## Como obter a API Key / OAuth
1. Acesse `https://monday.com` e clique no seu avatar → **Developers** → **My Access Tokens** para copiar seu Personal API Token.
2. Para OAuth 2.0, acesse **Developers → My Apps**, crie o app, copie **Client ID** e **Client Secret** e configure a Redirect URI exibida na aba **Configurações**.

## Endpoints REST
- `monday_get_config` (GET)
- `monday_save_config` (POST)
- `monday_oauth_exchange` (POST)
- `monday_test_connection` (GET)
- `monday_list_boards` (GET)
- `monday_list_items` (GET)
- `monday_create_item` (POST)
- `monday_import_item` (POST)
- `monday_import_batch` (POST)
- `monday_push_task` (POST)
- `monday_push_comment` (POST)
- `monday_update_item_status` (POST)
- `monday_sync_all` (POST)
- `monday_list_links` (GET)
- `monday_link_existing` (POST)
- `monday_get_logs` (GET)
- `monday_unlink` (POST)
- `monday_ai_analyze` (POST)
- `monday_register_mcp` (POST)
- `monday_webhook` (POST)
