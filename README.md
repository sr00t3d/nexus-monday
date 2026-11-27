<div align="center">
  <img width="900" alt="NEXUS Monday.com cover" src="https://github.com/user-attachments/assets/ac8859a6-a7ed-43f7-82b2-06945733ce26" />
</div>

[![NEXUS Platform](https://img.shields.io/badge/NEXUS-Platform-0052cc.svg)](https://github.com/sr00t3d/nexus)
[![Plugin Version](https://img.shields.io/badge/version-1.0.0-emerald.svg)](plugin.json)
[![License](https://img.shields.io/badge/license-Apache%202.0-blue.svg)](LICENSE)

**Languages / Idiomas:** **🇬🇧 English** | [🇧🇷 Português](README.pt-BR.md) | [🇪🇸 Español](README.es.md)

## Overview

NEXUS Monday.com connects NEXUS tasks to Monday.com boards through the GraphQL API. It syncs items and comments in both directions, tracks the daily quota of each plan and adds AI triage for imported items.

- **Authentication.** Personal API Token or OAuth 2.0 app with Client ID and Client Secret. Credentials are encrypted with `nx_encrypt_secret()` (AES-256-GCM) and masked in the interface.
- **All plan tiers.** Free (200 requests/day), Standard (1,000), Pro (10,000) and Enterprise (25,000). A daily counter controls sync calls, and batches use `items(ids: [...])`.
- **Bidirectional sync.** Import Monday items as NEXUS tasks, push NEXUS tasks and comments back, link existing records, and receive webhooks with `challenge` handshake and HMAC-SHA256 validation.
- **AI triage.** `monday_ai_analyze` produces a Markdown report with Preview and Raw views, copy, `.md` export and PDF export. A deterministic local fallback runs when the model is unavailable.

---

## Screenshots

<details>
<summary>Boards and items</summary>

<img width="900" alt="Monday.com boards and items" src="https://github.com/user-attachments/assets/4a93b0af-e37b-4544-87bd-cc55cf642ce0" />

</details>

<details>
<summary>Bidirectional sync and links</summary>

<img width="900" alt="Monday.com bidirectional sync" src="https://github.com/user-attachments/assets/3ff60655-e000-4e67-97d4-56ddd722e552" />

</details>

<details>
<summary>Linked task in NEXUS</summary>

<img width="900" alt="Monday.com linked NEXUS task" src="https://github.com/user-attachments/assets/78605b0b-d724-4e8e-aeca-fde993b52bed" />

</details>

<details>
<summary>Settings and status mapping</summary>

<img width="900" alt="Monday.com settings" src="https://github.com/user-attachments/assets/1d10739e-8db8-4f85-a506-976432254fb0" />

</details>

<details>
<summary>AI analysis</summary>

<img width="900" alt="Monday.com AI analysis" src="https://github.com/user-attachments/assets/85e1c5e5-3ceb-44ae-9103-2a1823a1b7fd" />

</details>

---

# NEXUS Monday.com

## Architecture

```
plugin.php          tab, doc, API actions, real-time NEXUS hooks
backend.php         loads the four includes
includes/client.php GraphQL client, auth, encryption, quota and logs
includes/sync.php   import, push, links, webhook and cron
includes/ai.php     AI triage and local fallback
includes/api.php    REST handlers and MCP registration
views/              Alpine.js tab and modals
```

`plugin.php` registers real-time filters `task_updated` and `comment_created`. They push changes to Monday.com only for linked tasks, skip incoming sync events through `$GLOBALS['monday_syncing_from_monday']`, and respect read-only mode and one-way sync. This is an additional plugin (`is_core: false`).

### Core vs Plugin

| Layer | Responsibility |
|---|---|
| NEXUS core | Authentication, plugin registration, config storage, task and comment records. |
| Plugin backend | GraphQL calls, quota accounting, sync logic, webhook validation and AI analysis. |
| Plugin UI | Three sub-tabs: Boards & Items, Bidirectional Sync and Settings. |

---

## Installation

- NEXUS with PHP 8 and a Monday.com account on any plan.
- Install the plugin from the Plugin Hub and enable it in Admin.
- In **Developers → My Access Tokens** on Monday.com, copy a Personal API Token. For OAuth 2.0, create an app in **Developers → My Apps** and use the redirect URI shown in the Settings sub-tab.
- No database migration is required. Configuration, links, quota and logs use `DB::getConfig`/`DB::setConfig` keys scoped by workspace.

---

## Dashboard

| Sub-tab | Content |
|---|---|
| Boards & Items | Board selector, group and status filters, item search and item table. Import filtered items or one item, push NEXUS tasks and run AI triage. |
| Bidirectional Sync | Send a NEXUS task to Monday.com, copy the webhook URL, list active links, unlink records and bind a Monday item to an existing task. |
| Settings | Token or OAuth credentials, webhook HMAC secret, priority column, sync direction, board-to-project mapping, status mapping, read-only mode, MCP toggle and connection test. |

Webhook URL: `https://domain.com/api.php?action=monday_webhook`.

The cron job `monday_sync` calls `monday_cron_tick()` with a minimum 60-minute interval. Real-time hooks handle individual task and comment changes between runs.

---

## Instrumented events (MVP)

No product telemetry events are emitted. The plugin records its own operation log through `monday_append_log()`, keeping the last 30 entries per workspace.

```php
monday_push_task_to_monday($taskId, $boardId, $wsId);
monday_import_batch($items, $wsId);
monday_handle_incoming_webhook($payload, $rawBody);
```

### How to instrument in the core

The `task_updated` and `comment_created` filters call the sync helpers for linked tasks. The incoming webhook sets `$GLOBALS['monday_syncing_from_monday']` to stop those filters from echoing the change back to Monday.com.

---

## Feature flags

This plugin defines no feature flags. Sync direction and read-only mode are configuration settings, not flags.

---

## API

| Action | Access | Description |
|---|---|---|
| `monday_get_config` | Auth | Reads masked settings. |
| `monday_save_config` | Admin | Saves credentials and settings. |
| `monday_test_connection` | Admin | Tests the GraphQL connection. |
| `monday_list_boards` | Auth | Lists boards. |
| `monday_list_items` | Auth | Lists items with filters. |
| `monday_create_item` | Auth | Creates a Monday item. |
| `monday_oauth_exchange` | Admin | Exchanges the OAuth code for tokens. |
| `monday_import_item` | Auth | Imports one item as a NEXUS task. |
| `monday_import_batch` | Auth | Imports filtered items in a batch. |
| `monday_push_task` | Auth | Pushes a NEXUS task to Monday.com. |
| `monday_push_comment` | Auth | Pushes a comment as a Monday update. |
| `monday_update_item_status` | Auth | Updates an item status column. |
| `monday_sync_all` | Auth | Runs incremental bidirectional sync. |
| `monday_list_links` | Auth | Lists active NEXUS to Monday links. |
| `monday_link_existing` | Auth | Binds a Monday item to an existing task. |
| `monday_unlink` | Auth | Removes a link. |
| `monday_get_logs` | Auth | Returns the last 30 operation log entries. |
| `monday_ai_analyze` | Auth | Produces an AI triage report. |
| `monday_register_mcp` | Admin | Registers or removes `https://mcp.monday.com/mcp`. |
| `monday_webhook` | Public | Handles `challenge` handshake and `create_update` events. |

Slash commands: `/monday-boards` and `/monday-sync`.

### Example

```bash
curl --resolve domain.com:443:127.0.0.1 -sk \
  -H "Authorization: Bearer <API_KEY>" \
  'https://domain.com/api.php?action=monday_list_boards'
```

---

## Security

- Credentials are encrypted at rest and masked in responses. The webhook secret validates HMAC-SHA256 signatures.
- Read-only mode blocks GraphQL mutations: `create_item`, `change_multiple_column_values` and `create_update`.
- Incoming updates tagged with `[NEXUS]` do not create new sync events, which prevents loops.
- One-way modes stop real-time hooks from pushing changes in the disabled direction.
- The daily quota counter avoids exceeding the plan limit.

---

## File structure

```
plugins/monday/
├── includes/          client, sync, AI and REST handlers
├── views/             tab and modals
├── plugin.json        metadata
├── plugin.php         registration and actions
├── backend.php        include loader
├── tab.php            dashboard
├── doc.md             internal documentation
├── cronjob.json       scheduled sync
├── fastr.json         slash commands
├── lang.json          i18n dictionary
├── icon.svg           vector icon
└── README.md          this documentation
```

---

## Demo video

- [NEXUS Monday.com em ação](https://youtu.be/9fx7qYB-F3Q)

## References

- Repository: https://github.com/sr00t3d/nexus-monday
- Site: https://perciocastelo.com.br/projetos/en/nexus-monday.html

---

## About

NEXUS Monday.com links NEXUS tasks and Monday.com items in both directions. It supports Personal Token and OAuth 2.0, respects the daily quota of each plan, and validates webhooks with HMAC-SHA256. AI triage turns an item into a Markdown report with export options. The plugin keeps links, logs and settings inside NEXUS.

## Topics

`monday-com` `graphql` `integration` `bidirectional-sync` `task-management` `ai-triage`
