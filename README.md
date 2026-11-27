[English](README.md) | [Português](README.pt-BR.md) | [Español](README.es.md)

# NEXUS Monday.com Plugin

Lightweight PHP GraphQL integration with [Monday.com](https://monday.com) (`https://api.monday.com/v2`), supporting bidirectional sync between NEXUS tasks and Monday.com items across all plan tiers.

## Features
- **All Plans Supported:** Free (200 req/day), Standard (1,000/day), Pro (10,000/day), and Enterprise (25,000/day) with daily quota tracking and batched incremental sync (`items(ids: [...])`).
- **Flexible Authentication:** Personal API Token or OAuth 2.0 (`Client ID` + `Client Secret`), encrypted at rest with `nx_encrypt_secret()` (`AES-256-GCM`).
- **Bidirectional Sync & Comments:** Import Monday items as NEXUS tasks (with default project, priority column mapping, and recent updates), batch-import filtered items (`monday_import_batch`), push NEXUS tasks/comments (`monday_push_comment`), scheduled cron (`cronjob.json` with 60-min throttle), and receive real-time webhooks (`api.php?action=monday_webhook` with `challenge` verification, HMAC-SHA256, and `create_update` anti-loop).
- **Filters & AI Triage:** Group & Status filters in Boards & Items, AI triage/summary (`monday_ai_analyze`) with Markdown modal (Preview/Raw, `.md` & safe PDF export) and local deterministic fallback.
- **Official Monday MCP (Optional):** Register `https://mcp.monday.com/mcp` via `monday_register_mcp`.
- **Read-Only Guard:** Optional setting to block GraphQL mutations.
