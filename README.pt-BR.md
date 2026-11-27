<div align="center">
  <img width="900" alt="Capa do NEXUS Monday.com" src="https://github.com/user-attachments/assets/ac8859a6-a7ed-43f7-82b2-06945733ce26" />
</div>

[![NEXUS Platform](https://img.shields.io/badge/NEXUS-Platform-0052cc.svg)](https://github.com/sr00t3d/nexus)
[![Plugin Version](https://img.shields.io/badge/version-1.0.0-emerald.svg)](plugin.json)
[![License](https://img.shields.io/badge/license-Apache%202.0-blue.svg)](LICENSE)

**Languages / Idiomas:** [🇬🇧 English](README.md) | **🇧🇷 Português** | [🇪🇸 Español](README.es.md)

## Visão geral

O NEXUS Monday.com conecta tarefas do NEXUS a quadros do Monday.com pela API GraphQL. Sincroniza itens e comentários nos dois sentidos, acompanha a cota diária de cada plano e oferece triagem de IA para itens importados.

- **Autenticação.** Personal API Token ou app OAuth 2.0 com Client ID e Client Secret. As credenciais são criptografadas com `nx_encrypt_secret()` (AES-256-GCM) e mascaradas na interface.
- **Todos os planos.** Free (200 requisições/dia), Standard (1.000), Pro (10.000) e Enterprise (25.000). Um contador diário controla a sincronização, e os lotes usam `items(ids: [...])`.
- **Sincronização bidirecional.** Importa itens do Monday como tarefas do NEXUS, envia tarefas e comentários de volta, vincula registros existentes e recebe webhooks com handshake `challenge` e validação HMAC-SHA256.
- **Triagem com IA.** `monday_ai_analyze` gera um relatório em Markdown com Preview e Markdown bruto, cópia, exportação `.md` e PDF. Um fallback determinístico local atua quando o modelo está indisponível.

---

## Capturas

<details>
<summary>Quadros e itens</summary>

<img width="900" alt="Quadros e itens do Monday.com" src="https://github.com/user-attachments/assets/4a93b0af-e37b-4544-87bd-cc55cf642ce0" />

</details>

<details>
<summary>Sincronização e vínculos</summary>

<img width="900" alt="Sincronização bidirecional do Monday.com" src="https://github.com/user-attachments/assets/3ff60655-e000-4e67-97d4-56ddd722e552" />

</details>

<details>
<summary>Tarefa vinculada no NEXUS</summary>

<img width="900" alt="Tarefa do NEXUS vinculada ao Monday.com" src="https://github.com/user-attachments/assets/78605b0b-d724-4e8e-aeca-fde993b52bed" />

</details>

<details>
<summary>Configurações e mapeamento de status</summary>

<img width="900" alt="Configurações do Monday.com" src="https://github.com/user-attachments/assets/1d10739e-8db8-4f85-a506-976432254fb0" />

</details>

<details>
<summary>Análise de IA</summary>

<img width="900" alt="Análise de IA do Monday.com" src="https://github.com/user-attachments/assets/85e1c5e5-3ceb-44ae-9103-2a1823a1b7fd" />

</details>

---

# NEXUS Monday.com

## Arquitetura

```
plugin.php          aba, doc, actions e hooks em tempo real
backend.php         carrega os quatro includes
includes/client.php cliente GraphQL, auth, criptografia, cota e logs
includes/sync.php   importação, push, vínculos, webhook e cron
includes/ai.php     triagem IA e fallback local
includes/api.php    handlers REST e registro MCP
views/              aba Alpine.js e modais
```

O `plugin.php` registra os filtros em tempo real `task_updated` e `comment_created`. Eles enviam alterações ao Monday.com apenas para tarefas vinculadas, ignoram eventos vindos do Monday por `$GLOBALS['monday_syncing_from_monday']` e respeitam o modo somente leitura e a sincronização unidirecional. Este é um plugin adicional (`is_core: false`).

### Core x Plugin

| Camada | Responsabilidade |
|---|---|
| Core NEXUS | Autenticação, registro do plugin, configurações, tarefas e comentários. |
| Backend do plugin | Chamadas GraphQL, contagem de cota, sincronização, webhook e análise de IA. |
| Interface | Três subabas: Boards & Itens, Sincronização Bidirecional e Configurações. |

---

## Instalação

- NEXUS com PHP 8 e uma conta Monday.com em qualquer plano.
- Instale o plugin pelo Plugin Hub e ative-o no Admin.
- Em **Developers → My Access Tokens** no Monday.com, copie um Personal API Token. Para OAuth 2.0, crie um app em **Developers → My Apps** e use a redirect URI exibida na subaba Configurações.
- Não exige migração de banco. Configurações, vínculos, cota e logs usam chaves `DB::getConfig`/`DB::setConfig` por workspace.

---

## Painel

| Subaba | Conteúdo |
|---|---|
| Boards & Itens | Seletor de board, filtros de grupo e status, busca e tabela de itens. Importa itens filtrados ou um item, envia tarefas do NEXUS e aciona a triagem IA. |
| Sincronização Bidirecional | Envia uma tarefa do NEXUS ao Monday, copia a URL do webhook, lista vínculos ativos, desvincula e associa um item a uma tarefa existente. |
| Configurações | Token ou credenciais OAuth, segredo HMAC do webhook, coluna de prioridade, direção da sincronização, mapeamento board → projeto, mapeamento de status, modo somente leitura, MCP e teste de conexão. |

URL do webhook: `https://domain.com/api.php?action=monday_webhook`.

O cron job `monday_sync` chama `monday_cron_tick()` com intervalo mínimo de 60 minutos. Os hooks em tempo real cuidam das alterações individuais entre execuções.

---

## Eventos instrumentados (MVP)

O plugin não emite telemetria de produto. Registra seu próprio log de operação com `monday_append_log()`, mantendo as últimas 30 entradas por workspace.

```php
monday_push_task_to_monday($taskId, $boardId, $wsId);
monday_import_batch($items, $wsId);
monday_handle_incoming_webhook($payload, $rawBody);
```

### Como instrumentar no core

Os filtros `task_updated` e `comment_created` chamam os helpers de sincronização para tarefas vinculadas. O webhook recebido define `$GLOBALS['monday_syncing_from_monday']` para impedir que os filtros devolvam a alteração ao Monday.

---

## Feature flags

Este plugin não define feature flags. Direção da sincronização e modo somente leitura são configurações, não flags.

---

## API

| Action | Acesso | Descrição |
|---|---|---|
| `monday_get_config` | Autenticado | Lê configurações mascaradas. |
| `monday_save_config` | Admin | Salva credenciais e configurações. |
| `monday_test_connection` | Admin | Testa a conexão GraphQL. |
| `monday_list_boards` | Autenticado | Lista boards. |
| `monday_list_items` | Autenticado | Lista itens com filtros. |
| `monday_create_item` | Autenticado | Cria um item no Monday. |
| `monday_oauth_exchange` | Admin | Troca o código OAuth por tokens. |
| `monday_import_item` | Autenticado | Importa um item como tarefa do NEXUS. |
| `monday_import_batch` | Autenticado | Importa itens filtrados em lote. |
| `monday_push_task` | Autenticado | Envia uma tarefa do NEXUS ao Monday. |
| `monday_push_comment` | Autenticado | Envia um comentário como update do Monday. |
| `monday_update_item_status` | Autenticado | Atualiza a coluna de status de um item. |
| `monday_sync_all` | Autenticado | Executa sincronização bidirecional incremental. |
| `monday_list_links` | Autenticado | Lista vínculos NEXUS → Monday. |
| `monday_link_existing` | Autenticado | Associa um item a uma tarefa existente. |
| `monday_unlink` | Autenticado | Remove um vínculo. |
| `monday_get_logs` | Autenticado | Retorna as últimas 30 entradas do log. |
| `monday_ai_analyze` | Autenticado | Gera um relatório de triagem com IA. |
| `monday_register_mcp` | Admin | Registra ou remove `https://mcp.monday.com/mcp`. |
| `monday_webhook` | Público | Trata o handshake `challenge` e eventos `create_update`. |

Comandos slash: `/monday-boards` e `/monday-sync`.

### Exemplo

```bash
curl --resolve domain.com:443:127.0.0.1 -sk \
  -H "Authorization: Bearer <API_KEY>" \
  'https://domain.com/api.php?action=monday_list_boards'
```

---

## Segurança

- Credenciais são criptografadas em repouso e mascaradas nas respostas. O segredo do webhook valida assinaturas HMAC-SHA256.
- O modo somente leitura bloqueia mutations GraphQL: `create_item`, `change_multiple_column_values` e `create_update`.
- Updates marcados com `[NEXUS]` não geram novos eventos de sincronização, evitando loops.
- Modos unidirecionais impedem que os hooks em tempo real enviem alterações na direção desativada.
- O contador de cota diária evita ultrapassar o limite do plano.

---

## Estrutura de arquivos

```
plugins/monday/
├── includes/          cliente, sincronização, IA e handlers REST
├── views/             aba e modais
├── plugin.json        metadados
├── plugin.php         registro e actions
├── backend.php        carregador dos includes
├── tab.php            painel
├── doc.md             documentação interna
├── cronjob.json       sincronização agendada
├── fastr.json         comandos slash
├── lang.json          dicionário i18n
├── icon.svg           ícone vetorial
└── README.md          esta documentação
```

---

## Vídeo de demonstração

- [NEXUS Monday.com em ação](https://youtu.be/9fx7qYB-F3Q)

## Referências

- Repositório: https://github.com/sr00t3d/nexus-monday
- Site: https://perciocastelo.com.br/projetos/en/nexus-monday.html

---

## Sobre

O NEXUS Monday.com liga tarefas do NEXUS e itens do Monday.com nos dois sentidos. Suporta Personal Token e OAuth 2.0, respeita a cota diária de cada plano e valida webhooks com HMAC-SHA256. A triagem IA transforma um item em um relatório Markdown com opções de exportação. O plugin mantém vínculos, logs e configurações dentro do NEXUS.

## Tópicos

`monday-com` `graphql` `integration` `bidirectional-sync` `task-management` `ai-triage`
