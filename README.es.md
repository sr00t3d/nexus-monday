<div align="center">
  <img width="900" alt="Portada de NEXUS Monday.com" src="https://github.com/user-attachments/assets/ac8859a6-a7ed-43f7-82b2-06945733ce26" />
</div>

[![NEXUS Platform](https://img.shields.io/badge/NEXUS-Platform-0052cc.svg)](https://github.com/sr00t3d/nexus)
[![Plugin Version](https://img.shields.io/badge/version-1.0.0-emerald.svg)](plugin.json)
[![License](https://img.shields.io/badge/license-Apache%202.0-blue.svg)](LICENSE)

**Languages / Idiomas:** [🇬🇧 English](README.md) | [🇧🇷 Português](README.pt-BR.md) | **🇪🇸 Español**

## Descripción general

NEXUS Monday.com conecta tareas de NEXUS con tableros de Monday.com mediante la API GraphQL. Sincroniza elementos y comentarios en ambos sentidos, controla la cuota diaria de cada plan y ofrece triaje con IA para los elementos importados.

- **Autenticación.** Personal API Token o app OAuth 2.0 con Client ID y Client Secret. Las credenciales se cifran con `nx_encrypt_secret()` (AES-256-GCM) y se muestran enmascaradas.
- **Todos los planes.** Free (200 solicitudes/día), Standard (1.000), Pro (10.000) y Enterprise (25.000). Un contador diario controla la sincronización y los lotes usan `items(ids: [...])`.
- **Sincronización bidireccional.** Importa elementos de Monday como tareas de NEXUS, envía tareas y comentarios de vuelta, vincula registros existentes y recibe webhooks con handshake `challenge` y validación HMAC-SHA256.
- **Triaje con IA.** `monday_ai_analyze` genera un informe Markdown con Preview y Markdown sin formato, copia y exportación a `.md` y PDF. Un fallback determinista local actúa cuando el modelo no está disponible.

---

## Capturas

<details>
<summary>Tableros y elementos</summary>

<img width="900" alt="Tableros y elementos de Monday.com" src="https://github.com/user-attachments/assets/4a93b0af-e37b-4544-87bd-cc55cf642ce0" />

</details>

<details>
<summary>Sincronización y vínculos</summary>

<img width="900" alt="Sincronización bidireccional de Monday.com" src="https://github.com/user-attachments/assets/3ff60655-e000-4e67-97d4-56ddd722e552" />

</details>

<details>
<summary>Tarea vinculada en NEXUS</summary>

<img width="900" alt="Tarea de NEXUS vinculada a Monday.com" src="https://github.com/user-attachments/assets/78605b0b-d724-4e8e-aeca-fde993b52bed" />

</details>

<details>
<summary>Configuración y mapeo de estados</summary>

<img width="900" alt="Configuración de Monday.com" src="https://github.com/user-attachments/assets/1d10739e-8db8-4f85-a506-976432254fb0" />

</details>

<details>
<summary>Análisis de IA</summary>

<img width="900" alt="Análisis con IA de Monday.com" src="https://github.com/user-attachments/assets/85e1c5e5-3ceb-44ae-9103-2a1823a1b7fd" />

</details>

---

# NEXUS Monday.com

## Arquitectura

```
plugin.php          pestaña, doc, actions y hooks en tiempo real
backend.php         carga los cuatro includes
includes/client.php cliente GraphQL, auth, cifrado, cuota y logs
includes/sync.php   importación, push, vínculos, webhook y cron
includes/ai.php     triaje con IA y fallback local
includes/api.php    handlers REST y registro MCP
views/              pestaña Alpine.js y modales
```

`plugin.php` registra los filtros en tiempo real `task_updated` y `comment_created`. Envían cambios a Monday.com solo para tareas vinculadas, ignoran los eventos procedentes de Monday mediante `$GLOBALS['monday_syncing_from_monday']` y respetan el modo de solo lectura y la sincronización unidireccional. Es un plugin adicional (`is_core: false`).

### Core frente a Plugin

| Capa | Responsabilidad |
|---|---|
| Core NEXUS | Autenticación, registro del plugin, configuración, tareas y comentarios. |
| Backend del plugin | Llamadas GraphQL, control de cuota, sincronización, webhook y análisis con IA. |
| Interfaz | Tres subpestañas: Boards & Items, Sincronización Bidireccional y Configuración. |

---

## Instalación

- NEXUS con PHP 8 y una cuenta de Monday.com en cualquier plan.
- Instale el plugin desde el Plugin Hub y actívelo como administrador.
- En **Developers → My Access Tokens** de Monday.com, copie un Personal API Token. Para OAuth 2.0, cree una app en **Developers → My Apps** y use la URI de redirección mostrada en la subpestaña Configuración.
- No requiere migración de base de datos. La configuración, los vínculos, la cuota y los registros usan claves `DB::getConfig`/`DB::setConfig` por workspace.

---

## Panel

| Subpestaña | Contenido |
|---|---|
| Boards & Items | Selector de tablero, filtros de grupo y estado, búsqueda y tabla de elementos. Importa elementos filtrados o uno solo, envía tareas de NEXUS y activa el triaje con IA. |
| Sincronización Bidireccional | Envía una tarea de NEXUS a Monday.com, copia la URL del webhook, lista vínculos activos, desvincula y asocia un elemento a una tarea existente. |
| Configuración | Token o credenciales OAuth, secreto HMAC del webhook, columna de prioridad, dirección de sincronización, mapeo tablero a proyecto, mapeo de estados, modo de solo lectura, MCP y prueba de conexión. |

URL del webhook: `https://domain.com/api.php?action=monday_webhook`.

El cron job `monday_sync` llama a `monday_cron_tick()` con un intervalo mínimo de 60 minutos. Los hooks en tiempo real gestionan los cambios individuales entre ejecuciones.

---

## Eventos instrumentados (MVP)

El plugin no emite telemetría de producto. Registra su propio log de operación con `monday_append_log()`, conservando las últimas 30 entradas por workspace.

```php
monday_push_task_to_monday($taskId, $boardId, $wsId);
monday_import_batch($items, $wsId);
monday_handle_incoming_webhook($payload, $rawBody);
```

### Cómo instrumentar en el core

Los filtros `task_updated` y `comment_created` llaman a los helpers de sincronización para las tareas vinculadas. El webhook recibido define `$GLOBALS['monday_syncing_from_monday']` para impedir que los filtros devuelvan el cambio a Monday.com.

---

## Feature flags

Este plugin no define feature flags. La dirección de sincronización y el modo de solo lectura son ajustes de configuración.

---

## API

| Action | Acceso | Descripción |
|---|---|---|
| `monday_get_config` | Autenticado | Lee la configuración enmascarada. |
| `monday_save_config` | Admin | Guarda credenciales y ajustes. |
| `monday_test_connection` | Admin | Prueba la conexión GraphQL. |
| `monday_list_boards` | Autenticado | Lista tableros. |
| `monday_list_items` | Autenticado | Lista elementos con filtros. |
| `monday_create_item` | Autenticado | Crea un elemento en Monday. |
| `monday_oauth_exchange` | Admin | Intercambia el código OAuth por tokens. |
| `monday_import_item` | Autenticado | Importa un elemento como tarea de NEXUS. |
| `monday_import_batch` | Autenticado | Importa elementos filtrados en lote. |
| `monday_push_task` | Autenticado | Envía una tarea de NEXUS a Monday.com. |
| `monday_push_comment` | Autenticado | Envía un comentario como update de Monday. |
| `monday_update_item_status` | Autenticado | Actualiza la columna de estado de un elemento. |
| `monday_sync_all` | Autenticado | Ejecuta la sincronización bidireccional incremental. |
| `monday_list_links` | Autenticado | Lista los vínculos NEXUS a Monday. |
| `monday_link_existing` | Autenticado | Asocia un elemento a una tarea existente. |
| `monday_unlink` | Autenticado | Elimina un vínculo. |
| `monday_get_logs` | Autenticado | Devuelve las últimas 30 entradas del log. |
| `monday_ai_analyze` | Autenticado | Genera un informe de triaje con IA. |
| `monday_register_mcp` | Admin | Registra o elimina `https://mcp.monday.com/mcp`. |
| `monday_webhook` | Público | Gestiona el handshake `challenge` y los eventos `create_update`. |

Comandos slash: `/monday-boards` y `/monday-sync`.

### Ejemplo

```bash
curl --resolve domain.com:443:127.0.0.1 -sk \
  -H "Authorization: Bearer <API_KEY>" \
  'https://domain.com/api.php?action=monday_list_boards'
```

---

## Seguridad

- Las credenciales se cifran en reposo y se muestran enmascaradas en las respuestas. El secreto del webhook valida las firmas HMAC-SHA256.
- El modo de solo lectura bloquea las mutations GraphQL: `create_item`, `change_multiple_column_values` y `create_update`.
- Los updates etiquetados con `[NEXUS]` no generan nuevos eventos de sincronización, lo que evita bucles.
- Los modos unidireccionales impiden que los hooks en tiempo real envíen cambios en la dirección desactivada.
- El contador de cuota diaria evita superar el límite del plan.

---

## Estructura de archivos

```
plugins/monday/
├── includes/          cliente, sincronización, IA y handlers REST
├── views/             pestaña y modales
├── plugin.json        metadatos
├── plugin.php         registro y actions
├── backend.php        cargador de includes
├── tab.php            panel
├── doc.md             documentación interna
├── cronjob.json       sincronización programada
├── fastr.json         comandos slash
├── lang.json          diccionario i18n
├── icon.svg           icono vectorial
└── README.md          esta documentación
```

---

## Vídeo de demostración

- [NEXUS Monday.com en acción](https://youtu.be/9fx7qYB-F3Q)

## Referencias

- Repositorio: https://github.com/sr00t3d/nexus-monday
- Sitio: https://perciocastelo.com.br/projetos/en/nexus-monday.html

---

## Acerca de

NEXUS Monday.com vincula tareas de NEXUS y elementos de Monday.com en ambos sentidos. Admite Personal Token y OAuth 2.0, respeta la cuota diaria de cada plan y valida webhooks con HMAC-SHA256. El triaje con IA convierte un elemento en un informe Markdown con opciones de exportación. El plugin conserva vínculos, registros y configuración dentro de NEXUS.

## Temas

`monday-com` `graphql` `integration` `bidirectional-sync` `task-management` `ai-triage`
