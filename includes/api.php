<?php

declare(strict_types=1);

defined('NX_LOADED') || die('Acesso direto não permitido.');

function monday_api_get_config(): array
{
    monday_require_auth(false);
    $cfg = monday_get_raw_config();
    $quota = monday_get_quota_status();
    $webhookUrl = monday_dynamic_base_url() . '/api.php?action=monday_webhook';
    $oauthRedirect = monday_dynamic_base_url() . '/?plugin=monday&subtab=config';

    return [
        'ok' => true,
        'config' => [
            'plan'               => $cfg['plan'],
            'auth_mode'          => $cfg['auth_mode'],
            'has_token'          => $cfg['api_token'] !== '',
            'masked_token'       => monday_mask_secret((string) $cfg['api_token']),
            'oauth_client_id'    => (string) $cfg['oauth_client_id'],
            'has_oauth_secret'   => $cfg['oauth_client_secret'] !== '',
            'has_oauth_token'    => $cfg['oauth_access_token'] !== '',
            'default_board_id'   => (string) $cfg['default_board_id'],
            'default_project'    => (string) ($cfg['default_project'] ?? 'Geral'),
            'status_column_id'   => (string) $cfg['status_column_id'],
            'priority_column_id' => (string) ($cfg['priority_column_id'] ?? ''),
            'board_project_map'  => is_array($cfg['board_project_map'] ?? null) ? $cfg['board_project_map'] : [],
            'mcp_registered'     => !empty($cfg['mcp_registered']),
            'read_only'          => !empty($cfg['read_only']),
            'sync_direction'     => (string) $cfg['sync_direction'],
            'has_webhook_secret' => $cfg['webhook_secret'] !== '',
            'status_map'         => $cfg['status_map'],
        ],
        'quota'          => $quota,
        'webhook_url'    => $webhookUrl,
        'oauth_redirect' => $oauthRedirect,
        'oauth_auth_url' => !empty($cfg['oauth_client_id'])
            ? MONDAY_OAUTH_AUTH_URL . '?client_id=' . urlencode((string) $cfg['oauth_client_id']) . '&redirect_uri=' . urlencode($oauthRedirect)
            : '',
    ];
}

function monday_api_save_config(array $d): array
{
    monday_require_auth(true);
    $existing = DB::getConfig(monday_config_key(), []);
    if (!is_array($existing)) {
        $existing = [];
    }

    $plan = strtolower(trim((string) ($d['plan'] ?? $existing['plan'] ?? 'free')));
    if (!array_key_exists($plan, monday_plan_quotas())) {
        $plan = 'free';
    }

    $authMode = in_array(($d['auth_mode'] ?? 'token'), ['token', 'oauth'], true) ? (string) $d['auth_mode'] : 'token';
    $syncDir = in_array(($d['sync_direction'] ?? 'bidirectional'), ['bidirectional', 'monday_to_nexus', 'nexus_to_monday'], true)
        ? (string) $d['sync_direction']
        : 'bidirectional';

    $newCfg = [
        'plan'                => $plan,
        'auth_mode'           => $authMode,
        'api_token'           => !empty($d['api_token']) ? monday_encrypt_value(trim((string) $d['api_token'])) : ($existing['api_token'] ?? ''),
        'oauth_client_id'     => trim((string) ($d['oauth_client_id'] ?? $existing['oauth_client_id'] ?? '')),
        'oauth_client_secret' => !empty($d['oauth_client_secret']) ? monday_encrypt_value(trim((string) $d['oauth_client_secret'])) : ($existing['oauth_client_secret'] ?? ''),
        'oauth_access_token'  => $existing['oauth_access_token'] ?? '',
        'default_board_id'    => trim((string) ($d['default_board_id'] ?? $existing['default_board_id'] ?? '')),
        'default_project'     => trim((string) ($d['default_project'] ?? $existing['default_project'] ?? 'Geral')) ?: 'Geral',
        'status_column_id'    => trim((string) ($d['status_column_id'] ?? $existing['status_column_id'] ?? 'status')) ?: 'status',
        'priority_column_id'  => trim((string) ($d['priority_column_id'] ?? $existing['priority_column_id'] ?? '')),
        'board_project_map'   => is_array($d['board_project_map'] ?? null) ? $d['board_project_map'] : ($existing['board_project_map'] ?? []),
        'mcp_registered'      => !empty($existing['mcp_registered']),
        'read_only'           => !empty($d['read_only']),
        'sync_direction'      => $syncDir,
        'webhook_secret'      => !empty($d['webhook_secret']) ? monday_encrypt_value(trim((string) $d['webhook_secret'])) : ($existing['webhook_secret'] ?? ''),
        'status_map'          => is_array($d['status_map'] ?? null) ? $d['status_map'] : ($existing['status_map'] ?? []),
    ];

    DB::setConfig(monday_config_key(), $newCfg);
    return [
        'ok'      => true,
        'message' => function_exists('nx_t') ? nx_t('config.saved', 'Configurações salvas com sucesso!', 'monday') : 'Configurações salvas com sucesso!',
    ];
}

function monday_api_test_connection(): array
{
    monday_require_auth(false);
    $res = monday_graphql('query { me { id name email account { name plan { tier } } } }');
    if (empty($res['ok'])) {
        return $res;
    }
    return [
        'ok'      => true,
        'me'      => $res['data']['me'] ?? null,
        'quota'   => $res['quota'] ?? monday_get_quota_status(),
    ];
}

function monday_api_list_boards(array $d): array
{
    monday_require_auth(false);
    $limit = max(1, min(100, (int) ($d['limit'] ?? 25)));
    $query = 'query ($limit: Int!) {
        boards(limit: $limit) {
            id
            name
            state
            board_kind
            items_count
            columns { id title type }
        }
    }';
    $res = monday_graphql($query, ['limit' => $limit]);
    if (empty($res['ok'])) {
        return $res;
    }
    return [
        'ok'     => true,
        'boards' => $res['data']['boards'] ?? [],
        'quota'  => $res['quota'] ?? monday_get_quota_status(),
    ];
}

function monday_api_list_items(array $d): array
{
    monday_require_auth(false);
    $cfg = monday_get_raw_config();
    $boardId = trim((string) ($d['board_id'] ?? $cfg['default_board_id'] ?? ''));
    if ($boardId === '') {
        return ['ok' => false, 'http_code' => 400, 'error' => nx_t('errors.select_board_items', 'Selecione um Board para listar os itens.', 'monday')];
    }
    $limit = max(1, min(100, (int) ($d['limit'] ?? 50)));
    $cursor = trim((string) ($d['cursor'] ?? ''));
    if ($cursor !== '') {
        $query = 'query ($limit: Int!, $cursor: String!) {
            next_items_page(limit: $limit, cursor: $cursor) {
                cursor
                items {
                    id
                    name
                    state
                    updated_at
                    group { id title }
                    column_values { id type text }
                }
            }
        }';
        $res = monday_graphql($query, ['limit' => $limit, 'cursor' => $cursor]);
        if (empty($res['ok'])) {
            return $res;
        }
        $page = $res['data']['next_items_page'] ?? [];
        $items = $page['items'] ?? [];
        $nextCursor = (string) ($page['cursor'] ?? '');
        $board = ['id' => $boardId, 'name' => ''];
    } else {
        $query = 'query ($boardId: [ID!]!, $limit: Int!) {
            boards(ids: $boardId) {
                id
                name
                items_page(limit: $limit) {
                    cursor
                    items {
                        id
                        name
                        state
                        updated_at
                        group { id title }
                        column_values { id type text }
                    }
                }
            }
        }';
        $res = monday_graphql($query, ['boardId' => [$boardId], 'limit' => $limit]);
        if (empty($res['ok'])) {
            return $res;
        }
        $board = $res['data']['boards'][0] ?? null;
        $items = $board['items_page']['items'] ?? [];
        $nextCursor = (string) ($board['items_page']['cursor'] ?? '');
    }
    $links = monday_get_links();

    foreach ($items as &$it) {
        $id = (string) ($it['id'] ?? '');
        $it['board_id'] = $boardId;
        $it['nx_link'] = $links[$id] ?? null;
    }
    unset($it);

    return [
        'ok'          => true,
        'board'       => ['id' => $board['id'] ?? $boardId, 'name' => $board['name'] ?? ''],
        'items'       => $items,
        'next_cursor' => $nextCursor,
        'quota'       => $res['quota'] ?? monday_get_quota_status(),
    ];
}

function monday_api_create_item(array $d): array
{
    monday_require_auth(false);
    $cfg = monday_get_raw_config();
    $boardId = trim((string) ($d['board_id'] ?? $cfg['default_board_id'] ?? ''));
    $name = trim((string) ($d['item_name'] ?? $d['name'] ?? ''));
    if ($boardId === '' || $name === '') {
        return ['ok' => false, 'http_code' => 400, 'error' => nx_t('errors.board_item_required', 'Board e nome do item são obrigatórios.', 'monday')];
    }

    $mutation = 'mutation ($boardId: ID!, $itemName: String!) {
        create_item(board_id: $boardId, item_name: $itemName) { id name }
    }';
    $res = monday_graphql($mutation, ['boardId' => $boardId, 'itemName' => $name], true);
    if (empty($res['ok'])) {
        return $res;
    }
    return [
        'ok'    => true,
        'item'  => $res['data']['create_item'] ?? null,
        'quota' => $res['quota'] ?? monday_get_quota_status(),
    ];
}

function monday_api_register_mcp(array $d): array
{
    monday_require_auth(true);
    $enable = !isset($d['enable']) || !empty($d['enable']);
    $wsId = monday_workspace_id();

    $servers = class_exists('DB') ? DB::getConfig('external_mcp_servers', []) : [];
    if (!is_array($servers)) {
        $servers = [];
    }

    if ($enable) {
        $servers['monday'] = [
            'name'      => 'Monday.com Official MCP',
            'url'       => 'https://mcp.monday.com/mcp',
            'transport' => 'streamable-http',
            'enabled'   => true,
            'auth_type' => 'bearer_from_plugin:monday',
        ];
    } else {
        unset($servers['monday']);
    }

    if (class_exists('DB')) {
        DB::setConfig('external_mcp_servers', $servers);
        $cfg = DB::getConfig(monday_config_key($wsId), []);
        if (!is_array($cfg)) $cfg = [];
        $cfg['mcp_registered'] = $enable;
        DB::setConfig(monday_config_key($wsId), $cfg);
    }

    return [
        'ok'             => true,
        'mcp_registered' => $enable,
        'url'            => 'https://mcp.monday.com/mcp',
        'message'        => $enable
            ? nx_t('config.mcp_enabled_msg', 'MCP Oficial da Monday (https://mcp.monday.com/mcp) registrado no NEXUS!', 'monday')
            : nx_t('config.mcp_disabled_msg', 'MCP Oficial da Monday removido do registro externo.', 'monday'),
    ];
}

function monday_api_update_item_status(array $d): array
{
    monday_require_auth(false);
    $cfg = monday_get_raw_config();
    if (!empty($cfg['read_only'])) {
        return ['ok' => false, 'http_code' => 403, 'error' => nx_t('errors.read_only', 'Modo somente leitura está ativo nas configurações do Monday.com.', 'monday')];
    }
    $boardId = trim((string) ($d['board_id'] ?? $cfg['default_board_id'] ?? ''));
    $itemId = trim((string) ($d['item_id'] ?? ''));
    $statusLabel = trim((string) ($d['status'] ?? ''));
    $colId = trim((string) ($d['column_id'] ?? $cfg['status_column_id'] ?? 'status')) ?: 'status';
    if ($boardId === '' || $itemId === '' || $statusLabel === '') {
        return ['ok' => false, 'http_code' => 400, 'error' => nx_t('errors.board_item_required', 'Board, item e status são obrigatórios.', 'monday')];
    }

    $colVals = json_encode([$colId => ['label' => $statusLabel]], JSON_UNESCAPED_UNICODE);
    $query = 'mutation ($boardId: ID!, $itemId: ID!, $colVals: JSON!) {
        change_multiple_column_values(board_id: $boardId, item_id: $itemId, column_values: $colVals) {
            id
            name
        }
    }';
    $res = monday_graphql($query, [
        'boardId' => $boardId,
        'itemId'  => $itemId,
        'colVals' => $colVals,
    ], true);
    if (empty($res['ok'])) {
        return $res;
    }

    return [
        'ok'     => true,
        'item'   => $res['data']['change_multiple_column_values'] ?? null,
        'status' => $statusLabel,
        'quota'  => $res['quota'] ?? monday_get_quota_status(),
    ];
}

function monday_api_link_existing(array $d): array
{
    monday_require_auth(false);
    $itemId = trim((string) ($d['item_id'] ?? ''));
    $taskId = trim((string) ($d['task_id'] ?? ''));
    $boardId = trim((string) ($d['board_id'] ?? ''));
    $itemName = trim((string) ($d['item_name'] ?? ''));
    if ($itemId === '' || $taskId === '') {
        return ['ok' => false, 'http_code' => 400, 'error' => nx_t('errors.link_params_required', 'Item ID e Task ID são obrigatórios.', 'monday')];
    }
    if (!function_exists('task_get_by_id')) {
        return ['ok' => false, 'http_code' => 500, 'error' => nx_t('errors.task_get_unavailable', 'Core task_get indisponível.', 'monday')];
    }
    $task = task_get_by_id($taskId);
    if (!$task) {
        return ['ok' => false, 'http_code' => 404, 'error' => nx_t('errors.task_not_found', 'Tarefa NEXUS não encontrada.', 'monday')];
    }
    $wsId = monday_workspace_id();
    $links = monday_get_links($wsId);
    $links[$itemId] = [
        'item_id'        => $itemId,
        'item_name'      => $itemName !== '' ? $itemName : (string) ($task['title'] ?? "Item #{$itemId}"),
        'board_id'       => $boardId,
        'task_id'        => $taskId,
        'last_status'    => (string) ($task['status'] ?? 'pending'),
        'last_synced_at' => date('c'),
        'last_source'    => 'manual_link',
    ];
    monday_save_links($links, $wsId);
    monday_append_log('manual_link', "Item #{$itemId} ↔ Task #{$taskId}", $wsId);
    return ['ok' => true, 'link' => $links[$itemId]];
}

function monday_api_get_logs(): array
{
    monday_require_auth(false);
    return ['ok' => true, 'logs' => monday_get_logs()];
}
