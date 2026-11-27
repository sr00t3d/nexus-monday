<?php

declare(strict_types=1);

defined('NX_LOADED') || die('Acesso direto não permitido.');

require_once __DIR__ . '/backend.php';

PluginManager::registerTab(
    'monday',
    function_exists('__') ? __('plugin.name', 'Monday.com', 'monday') : 'Monday.com',
    'layers',
    __DIR__ . '/tab.php',
    function_exists('__') ? __('plugin.category', 'Productivity', 'monday') : 'Productivity'
);

PluginManager::registerDoc(
    'monday',
    function_exists('__') ? __('plugin.doc_title', 'Monday.com', 'monday') : 'Monday.com',
    'layers',
    __DIR__ . '/doc.md'
);

PluginManager::registerApiAction('monday_get_config', static fn(array $d) => monday_api_get_config());
PluginManager::registerApiAction('monday_save_config', static fn(array $d) => monday_api_save_config($d));
PluginManager::registerApiAction('monday_test_connection', static fn(array $d) => monday_api_test_connection());
PluginManager::registerApiAction('monday_list_boards', static fn(array $d) => monday_api_list_boards($d));
PluginManager::registerApiAction('monday_list_items', static fn(array $d) => monday_api_list_items($d));
PluginManager::registerApiAction('monday_create_item', static fn(array $d) => monday_api_create_item($d));

PluginManager::registerApiAction('monday_oauth_exchange', static function (array $d): array {
    monday_require_auth(true);
    $code = trim((string) ($d['code'] ?? ''));
    $redirect = trim((string) ($d['redirect_uri'] ?? (monday_dynamic_base_url() . '/?plugin=monday&subtab=config')));
    if ($code === '') {
        return ['ok' => false, 'http_code' => 400, 'error' => nx_t('errors.oauth_code_missing', 'Código OAuth não informado.', 'monday')];
    }
    return monday_oauth_exchange_code($code, $redirect);
});

PluginManager::registerApiAction('monday_import_item', static function (array $d): array {
    monday_require_auth(false);
    $item = is_array($d['item'] ?? null) ? $d['item'] : $d;
    return monday_import_item_to_nexus($item);
});

PluginManager::registerApiAction('monday_push_task', static function (array $d): array {
    monday_require_auth(false);
    $taskId = trim((string) ($d['task_id'] ?? ''));
    $boardId = trim((string) ($d['board_id'] ?? ''));
    if ($taskId === '') {
        return ['ok' => false, 'http_code' => 400, 'error' => nx_t('errors.task_id_required', 'task_id é obrigatório.', 'monday')];
    }
    return monday_push_task_to_monday($taskId, $boardId);
});

PluginManager::registerApiAction('monday_sync_all', static function (array $d): array {
    monday_require_auth(false);
    return monday_run_bidirectional_sync();
});

PluginManager::registerApiAction('monday_list_links', static function (array $d): array {
    monday_require_auth(false);
    return ['ok' => true, 'links' => array_values(monday_get_links())];
});

PluginManager::registerApiAction('monday_unlink', static function (array $d): array {
    monday_require_auth(false);
    $itemId = trim((string) ($d['item_id'] ?? ''));
    $links = monday_get_links();
    unset($links[$itemId]);
    monday_save_links($links);
    return ['ok' => true];
});

PluginManager::registerApiAction('monday_webhook', static function (array $d): array {
    return monday_handle_incoming_webhook($d);
});

PluginManager::registerApiAction('monday_import_batch', static function (array $d): array {
    monday_require_auth(false);
    $items = is_array($d['items'] ?? null) ? $d['items'] : [];
    return monday_import_batch($items);
});

PluginManager::registerApiAction('monday_push_comment', static function (array $d): array {
    monday_require_auth(false);
    return monday_push_comment_to_monday(
        trim((string) ($d['task_id'] ?? '')),
        trim((string) ($d['text'] ?? ''))
    );
});

PluginManager::registerApiAction('monday_ai_analyze', static function (array $d): array {
    monday_require_auth(false);
    $scope = trim((string) ($d['scope'] ?? 'board'));
    $payload = is_array($d['payload'] ?? null) ? $d['payload'] : $d;
    return monday_ai_analyze($scope, $payload);
});

PluginManager::registerApiAction('monday_register_mcp', static fn(array $d) => monday_api_register_mcp($d));
PluginManager::registerApiAction('monday_update_item_status', static fn(array $d) => monday_api_update_item_status($d));
PluginManager::registerApiAction('monday_link_existing', static fn(array $d) => monday_api_link_existing($d));
PluginManager::registerApiAction('monday_get_logs', static fn(array $d) => monday_api_get_logs());

// Real-time NEXUS -> Monday hooks (guarded against incoming Monday sync loops)
PluginManager::registerFilter('task_updated', static function (mixed $task): mixed {
    if (!empty($GLOBALS['monday_syncing_from_monday']) || !is_array($task) || empty($task['id'])) {
        return $task;
    }
    $wsId = isset($task['workspace_id']) ? max(1, (int) $task['workspace_id']) : monday_workspace_id();
    $cfg = monday_get_raw_config($wsId);
    if (!empty($cfg['read_only']) || ($cfg['sync_direction'] ?? 'bidirectional') === 'monday_to_nexus') {
        return $task;
    }
    $links = monday_get_links($wsId);
    foreach ($links as $lnk) {
        if ((string) ($lnk['task_id'] ?? '') === (string) $task['id']) {
            if (($lnk['last_status'] ?? '') !== ($task['status'] ?? '')) {
                monday_push_task_to_monday((string) $task['id'], (string) ($lnk['board_id'] ?? ''), $wsId);
            }
            break;
        }
    }
    return $task;
});

PluginManager::registerFilter('comment_created', static function (mixed $comment): mixed {
    if (!empty($GLOBALS['monday_syncing_from_monday']) || !is_array($comment)) {
        return $comment;
    }
    $type = (string) ($comment['type'] ?? 'comment');
    $author = (string) ($comment['author'] ?? '');
    $text = trim((string) ($comment['text'] ?? ''));
    $taskId = trim((string) ($comment['task_id'] ?? ''));
    if ($taskId === '' || $text === '' || $type !== 'comment' || $author === 'Monday.com' || str_starts_with($text, '[Monday Update #')) {
        return $comment;
    }
    $wsId = monday_workspace_id();
    $cfg = monday_get_raw_config($wsId);
    if (!empty($cfg['read_only']) || ($cfg['sync_direction'] ?? 'bidirectional') === 'monday_to_nexus') {
        return $comment;
    }
    $links = monday_get_links($wsId);
    foreach ($links as $lnk) {
        if ((string) ($lnk['task_id'] ?? '') === $taskId) {
            monday_push_comment_to_monday($taskId, $text, $wsId);
            break;
        }
    }
    return $comment;
});
