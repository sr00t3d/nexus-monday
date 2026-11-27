<?php

declare(strict_types=1);

defined('NX_LOADED') || die('Acesso direto não permitido.');

function monday_links_key(?int $wsId = null): string
{
    return 'plugin.monday.links.ws_' . ($wsId ?? monday_workspace_id());
}

/**
 * @return array<string, array<string, mixed>>
 */
function monday_get_links(?int $wsId = null): array
{
    if (!class_exists('DB')) {
        return [];
    }
    $links = DB::getConfig(monday_links_key($wsId), []);
    return is_array($links) ? $links : [];
}

/**
 * @param array<string, array<string, mixed>> $links
 */
function monday_save_links(array $links, ?int $wsId = null): void
{
    if (class_exists('DB')) {
        DB::setConfig(monday_links_key($wsId), $links);
    }
}

function monday_map_status_to_nexus(string $mondayLabel, array $cfg): string
{
    $norm = strtolower(trim($mondayLabel));
    $map = is_array($cfg['status_map'] ?? null) ? $cfg['status_map'] : [];
    foreach ($map as $nxStatus => $mLabel) {
        if (strtolower(trim((string) $mLabel)) === $norm && $norm !== '') {
            return (string) $nxStatus;
        }
    }
    return match ($norm) {
        'done', 'completed', 'concluído', 'concluido' => 'done',
        'stuck', 'cancelled', 'canceled', 'parado', 'cancelado' => 'cancelled',
        'working on it', 'in progress', 'em andamento' => 'in_progress',
        default => 'pending',
    };
}

function monday_map_status_to_monday(string $nexusStatus, array $cfg): string
{
    $map = is_array($cfg['status_map'] ?? null) ? $cfg['status_map'] : [];
    if (!empty($map[$nexusStatus])) {
        return (string) $map[$nexusStatus];
    }
    return match ($nexusStatus) {
        'done'        => 'Done',
        'cancelled'   => 'Stuck',
        'in_progress' => 'Working on it',
        default       => 'Working on it',
    };
}

/**
 * Fetches rich item details (columns with titles, subitems, creator, URL, and updates) in 1 GraphQL call.
 *
 * @return array<string, mixed>|null
 */
function monday_fetch_rich_item(string $itemId, ?int $wsId = null): ?array
{
    if ($itemId === '') {
        return null;
    }
    $query = 'query ($ids: [ID!]!) {
        items(ids: $ids) {
            id
            name
            state
            url
            created_at
            updated_at
            board { id name }
            group { id title }
            creator { id name email }
            column_values {
                id
                type
                text
                column { title }
            }
            subitems {
                id
                name
                state
                column_values { id type text column { title } }
            }
            updates(limit: 10) {
                id
                text_body
                created_at
                creator { name }
            }
        }
    }';
    $res = monday_graphql($query, ['ids' => [$itemId]], false, $wsId);
    if (!empty($res['ok']) && !empty($res['data']['items'][0]) && is_array($res['data']['items'][0])) {
        return $res['data']['items'][0];
    }
    return null;
}

/**
 * Formats rich Monday.com item telemetry into structured Markdown for the NEXUS task description.
 *
 * @param array<string, mixed> $item
 */
function monday_format_item_markdown(array $item, string $boardId, string $mondayStatusLabel): string
{
    $itemId = (string) ($item['id'] ?? '');
    $boardName = trim((string) ($item['board']['name'] ?? ''));
    $groupName = trim((string) ($item['group']['title'] ?? ''));
    $state = trim((string) ($item['state'] ?? ''));
    $url = trim((string) ($item['url'] ?? ''));
    $creator = trim((string) ($item['creator']['name'] ?? ''));
    $createdAt = trim((string) ($item['created_at'] ?? ''));
    $updatedAt = trim((string) ($item['updated_at'] ?? ''));

    $fmtDate = static function (string $iso): string {
        if ($iso === '') {
            return '';
        }
        $ts = strtotime($iso);
        return $ts ? date('d/m/Y H:i', $ts) : $iso;
    };

    $lines = [];
    $lines[] = '### 📋 Resumo (Monday.com)';
    $lines[] = '';
    if ($url !== '') {
        $lines[] = "- **Link:** [Abrir no Monday.com]({$url}) (`#{$itemId}`)";
    } else {
        $lines[] = "- **Item ID:** `{$itemId}`";
    }
    if ($boardId !== '' || $boardName !== '') {
        $lines[] = '- **Board:** ' . ($boardName !== '' ? "{$boardName} (`#{$boardId}`)" : "`#{$boardId}`");
    }
    if ($groupName !== '') {
        $lines[] = "- **Grupo:** {$groupName}";
    }
    if ($mondayStatusLabel !== '') {
        $lines[] = "- **Status:** `{$mondayStatusLabel}`" . ($state !== '' ? " ({$state})" : '');
    } elseif ($state !== '') {
        $lines[] = "- **Estado:** `{$state}`";
    }
    // Extract due date & assignee from rich columns for summary visibility
    $dueDate = '';
    $assignee = '';
    foreach (($item['column_values'] ?? []) as $cv) {
        if (!is_array($cv)) continue;
        $cType = strtolower((string) ($cv['type'] ?? ''));
        $cVal = trim((string) ($cv['text'] ?? ''));
        if ($cVal === '') continue;
        if ($dueDate === '' && ($cType === 'date' || str_contains(strtolower((string) ($cv['id'] ?? '')), 'date'))) {
            $dueDate = $cVal;
        }
        if ($assignee === '' && ($cType === 'people' || $cType === 'person')) {
            $assignee = $cVal;
        }
    }

    if ($creator !== '') {
        $lines[] = "- **Criado por:** {$creator}";
    }
    if ($assignee !== '') {
        $lines[] = "- **Responsável:** {$assignee}";
    }
    if ($dueDate !== '') {
        $lines[] = "- **Prazo:** `{$dueDate}`";
    }
    if ($createdAt !== '') {
        $lines[] = '- **Criado em:** `' . $fmtDate($createdAt) . '`';
    }
    if ($updatedAt !== '') {
        $lines[] = '- **Atualizado em:** `' . $fmtDate($updatedAt) . '`';
    }

    // Columns as clean bullet list (fits narrow Objetivo Principal sidebar without wrapping/breaking)
    $colItems = [];
    foreach (($item['column_values'] ?? []) as $cv) {
        if (!is_array($cv)) {
            continue;
        }
        $val = trim((string) ($cv['text'] ?? ''));
        if ($val === '') {
            continue;
        }
        $colTitle = trim((string) ($cv['column']['title'] ?? $cv['id'] ?? 'Coluna'));
        $safeVal = str_replace(["\n", "\r"], [' ', ''], $val);
        $colItems[] = "- **{$colTitle}:** {$safeVal}";
    }
    if (!empty($colItems)) {
        $lines[] = '';
        $lines[] = '### 🧩 Colunas Preenchidas';
        $lines[] = '';
        array_push($lines, ...$colItems);
    }

    // Subitems as checklist
    $subitems = is_array($item['subitems'] ?? null) ? $item['subitems'] : [];
    if (!empty($subitems)) {
        $lines[] = '';
        $lines[] = '### 🪜 Subitens (' . count($subitems) . ')';
        $lines[] = '';
        foreach ($subitems as $sub) {
            if (!is_array($sub)) {
                continue;
            }
            $sName = trim((string) ($sub['name'] ?? 'Subitem'));
            $sId = trim((string) ($sub['id'] ?? ''));
            $sDone = false;
            $sParts = [];
            foreach (($sub['column_values'] ?? []) as $scv) {
                $sv = trim((string) ($scv['text'] ?? ''));
                if ($sv !== '') {
                    $st = trim((string) ($scv['column']['title'] ?? $scv['id'] ?? ''));
                    $sParts[] = ($st !== '' ? "{$st}: " : '') . "`{$sv}`";
                    if (strtolower((string) ($scv['type'] ?? '')) === 'status' && in_array(strtolower($sv), ['done', 'completed', 'concluído', 'concluido'], true)) {
                        $sDone = true;
                    }
                }
            }
            $chk = $sDone ? '[x]' : '[ ]';
            $lines[] = "- {$chk} **{$sName}** (`#{$sId}`)" . (!empty($sParts) ? ' — ' . implode(' · ', $sParts) : '');
        }
    }

    // Updates / Comments
    $updates = is_array($item['updates'] ?? null) ? $item['updates'] : [];
    if (!empty($updates)) {
        $lines[] = '';
        $lines[] = '### 💬 Atualizações Recentes (Monday.com)';
        $lines[] = '';
        foreach ($updates as $upd) {
            if (!is_array($upd)) {
                continue;
            }
            $uAuthor = trim((string) ($upd['creator']['name'] ?? 'Usuário'));
            $uDate = trim((string) ($upd['created_at'] ?? ''));
            $uBody = trim((string) ($upd['text_body'] ?? ''));
            if ($uBody === '') {
                continue;
            }
            $lines[] = "> **{$uAuthor}**" . ($uDate !== '' ? " ({$uDate})" : '') . ":\n> " . str_replace("\n", "\n> ", $uBody);
            $lines[] = '';
        }
    }

    return implode("\n", $lines);
}

/**
 * Creates or updates a linked NEXUS task from a Monday.com item.
 *
 * @param array<string, mixed> $item
 * @return array<string, mixed>
 */
function monday_import_item_to_nexus(array $item, ?int $wsId = null): array
{
    $wsId = $wsId ?? monday_workspace_id();
    $cfg = monday_get_raw_config($wsId);
    $itemId = trim((string) ($item['id'] ?? ''));
    $name = trim((string) ($item['name'] ?? ''));
    if ($itemId === '' || $name === '') {
        return ['ok' => false, 'error' => nx_t('errors.invalid_item', 'Item Monday inválido.', 'monday')];
    }

    // Fetch complete columns, subitems, creator, URL and updates from Monday.com
    $rich = monday_fetch_rich_item($itemId, $wsId);
    if ($rich) {
        $item = array_merge($item, $rich);
        $name = trim((string) ($item['name'] ?? $name));
    }

    $boardId = trim((string) ($item['board_id'] ?? $item['board']['id'] ?? $cfg['default_board_id'] ?? ''));
    $explicitProject = trim((string) ($item['target_project'] ?? ''));
    $targetProject = $explicitProject !== ''
        ? $explicitProject
        : (string) (($cfg['board_project_map'][$boardId] ?? '') ?: ($cfg['default_project'] ?? 'Geral'));
    $statusColId = (string) ($cfg['status_column_id'] ?? 'status');
    $mondayStatusLabel = '';
    if (!empty($item['column_values']) && is_array($item['column_values'])) {
        foreach ($item['column_values'] as $cv) {
            if (($cv['id'] ?? '') === $statusColId || ($cv['type'] ?? '') === 'status') {
                $mondayStatusLabel = (string) ($cv['text'] ?? '');
                break;
            }
        }
    }
    $nxStatus = monday_map_status_to_nexus($mondayStatusLabel, $cfg);
    $desc = monday_format_item_markdown($item, $boardId, $mondayStatusLabel);

    $links = monday_get_links($wsId);
    $existingLink = $links[$itemId] ?? null;

    if ($existingLink && !empty($existingLink['task_id']) && function_exists('task_get_by_id')) {
        $task = task_get_by_id((string) $existingLink['task_id']);
        if ($task) {
            if (function_exists('task_update')) {
                $upd = ['description' => $desc];
                if ($explicitProject !== '') {
                    $upd['project'] = $explicitProject;
                }
                if (($task['status'] ?? '') !== $nxStatus) {
                    $upd['status'] = $nxStatus;
                }
                $GLOBALS['monday_syncing_from_monday'] = true;
                try {
                    task_update((string) $task['id'], $upd);
                } finally {
                    $GLOBALS['monday_syncing_from_monday'] = false;
                }
            }
            $links[$itemId]['item_name'] = $name;
            $links[$itemId]['last_status'] = $nxStatus;
            $links[$itemId]['last_synced_at'] = date('c');
            $links[$itemId]['last_source'] = 'monday';
            monday_save_links($links, $wsId);
            monday_append_log('import_update', "Item #{$itemId} → Task #{$task['id']} ({$targetProject})", $wsId);
            return ['ok' => true, 'task_id' => $task['id'], 'status' => $nxStatus, 'action' => 'updated'];
        }
    }

    if (!function_exists('task_create')) {
        return ['ok' => false, 'error' => nx_t('errors.task_create_unavailable', 'Core task_create indisponível.', 'monday')];
    }

    $newTask = task_create([
        'title'       => "[Monday #{$itemId}] {$name}",
        'description' => $desc,
        'project'     => $targetProject,
        'status'      => $nxStatus,
        'priority'    => monday_extract_priority($item, $cfg),
        'source'      => 'monday',
    ]);

    if (empty($newTask['id'])) {
        return ['ok' => false, 'error' => nx_t('errors.task_create_failed', 'Falha ao criar tarefa no NEXUS.', 'monday')];
    }

    $syncedUpdateIds = [];
    if (function_exists('comment_add') && !empty($item['updates']) && is_array($item['updates'])) {
        foreach (array_reverse($item['updates']) as $upd) {
            $uid = (string) ($upd['id'] ?? '');
            $uBody = trim((string) ($upd['text_body'] ?? ''));
            $uAuthor = trim((string) ($upd['creator']['name'] ?? 'Monday.com'));
            if ($uid !== '' && $uBody !== '') {
                comment_add((string) $newTask['id'], $uAuthor, "[Monday Update #{$uid}]\n" . $uBody);
                $syncedUpdateIds[] = $uid;
            }
        }
    }

    $links[$itemId] = [
        'item_id'           => $itemId,
        'item_name'         => $name,
        'board_id'          => $boardId,
        'task_id'           => (string) $newTask['id'],
        'last_status'       => $nxStatus,
        'last_synced_at'    => date('c'),
        'last_source'       => 'monday',
        'synced_update_ids' => $syncedUpdateIds,
    ];
    monday_save_links($links, $wsId);
    monday_append_log('import_create', "Item #{$itemId} → Task #{$newTask['id']} ({$targetProject})", $wsId);

    return ['ok' => true, 'task_id' => $newTask['id'], 'status' => $nxStatus, 'action' => 'created'];
}

/**
 * Maps Monday priority column text to NEXUS priority (1-4).
 *
 * @param array<string, mixed> $item
 * @param array<string, mixed> $cfg
 */
function monday_extract_priority(array $item, array $cfg): int
{
    $prioCol = trim((string) ($cfg['priority_column_id'] ?? ''));
    foreach (($item['column_values'] ?? []) as $cv) {
        if (!is_array($cv)) {
            continue;
        }
        $cid = (string) ($cv['id'] ?? '');
        if (($prioCol !== '' && $cid === $prioCol) || str_contains(strtolower($cid), 'prior')) {
            $txt = strtolower(trim((string) ($cv['text'] ?? '')));
            if (in_array($txt, ['critical', 'urgent', 'crítico', 'urgente'], true)) return 4;
            if (in_array($txt, ['high', 'alta', 'alto'], true)) return 3;
            if (in_array($txt, ['medium', 'média', 'médio'], true)) return 2;
            if (in_array($txt, ['low', 'baixa', 'baixo'], true)) return 1;
        }
    }
    return 2;
}

/**
 * Batch-imports multiple Monday.com items in 1 GraphQL query (preserves Free-tier quota).
 *
 * @param array<int, array<string, mixed>> $items
 * @return array<string, mixed>
 */
function monday_import_batch(array $items, ?int $wsId = null): array
{
    $wsId = $wsId ?? monday_workspace_id();
    $ids = [];
    $byId = [];
    foreach ($items as $it) {
        $id = trim((string) ($it['id'] ?? ''));
        if ($id !== '') {
            $ids[] = $id;
            $byId[$id] = $it;
        }
    }
    if (empty($ids)) {
        return ['ok' => false, 'http_code' => 400, 'error' => nx_t('errors.invalid_item', 'Item Monday inválido.', 'monday')];
    }

    $ids = array_slice(array_values(array_unique($ids)), 0, 25);
    $query = 'query ($ids: [ID!]!) {
        items(ids: $ids) {
            id name state url created_at updated_at
            board { id name }
            group { id title }
            creator { id name email }
            column_values { id type text column { title } }
            subitems { id name state column_values { id type text column { title } } }
            updates(limit: 5) { id text_body created_at creator { name } }
        }
    }';
    $res = monday_graphql($query, ['ids' => $ids], false, $wsId);
    $richMap = [];
    if (!empty($res['ok'])) {
        foreach (($res['data']['items'] ?? []) as $rit) {
            if (!empty($rit['id'])) {
                $richMap[(string) $rit['id']] = $rit;
            }
        }
    }

    $imported = 0;
    $results = [];
    foreach ($ids as $id) {
        $merged = array_merge($byId[$id] ?? [], $richMap[$id] ?? []);
        // Call core create/update directly without re-fetching single item
        $cfg = monday_get_raw_config($wsId);
        $name = trim((string) ($merged['name'] ?? ''));
        if ($name === '') continue;
        $boardId = trim((string) ($merged['board_id'] ?? $merged['board']['id'] ?? $cfg['default_board_id'] ?? ''));
        $statusColId = (string) ($cfg['status_column_id'] ?? 'status');
        $mondayStatusLabel = '';
        foreach (($merged['column_values'] ?? []) as $cv) {
            if (($cv['id'] ?? '') === $statusColId || ($cv['type'] ?? '') === 'status') {
                $mondayStatusLabel = (string) ($cv['text'] ?? '');
                break;
            }
        }
        $nxStatus = monday_map_status_to_nexus($mondayStatusLabel, $cfg);
        $desc = monday_format_item_markdown($merged, $boardId, $mondayStatusLabel);
        $links = monday_get_links($wsId);
        if (!empty($links[$id]['task_id']) && function_exists('task_get_by_id')) {
            $task = task_get_by_id((string) $links[$id]['task_id']);
            if ($task && function_exists('task_update')) {
                task_update((string) $task['id'], ['description' => $desc, 'status' => $nxStatus]);
                $links[$id]['last_status'] = $nxStatus;
                $links[$id]['last_synced_at'] = date('c');
                monday_save_links($links, $wsId);
                $results[] = ['item_id' => $id, 'task_id' => $task['id'], 'action' => 'updated'];
                $imported++;
                continue;
            }
        }
        if (function_exists('task_create')) {
            $newTask = task_create([
                'title'       => "[Monday #{$id}] {$name}",
                'description' => $desc,
                'project'     => (string) (($cfg['board_project_map'][$boardId] ?? '') ?: ($cfg['default_project'] ?? 'Geral')),
                'status'      => $nxStatus,
                'priority'    => monday_extract_priority($merged, $cfg),
                'source'      => 'monday',
            ]);
            if (!empty($newTask['id'])) {
                $links[$id] = [
                    'item_id'        => $id,
                    'item_name'      => $name,
                    'board_id'       => $boardId,
                    'task_id'        => (string) $newTask['id'],
                    'last_status'    => $nxStatus,
                    'last_synced_at' => date('c'),
                    'last_source'    => 'monday',
                ];
                monday_save_links($links, $wsId);
                $results[] = ['item_id' => $id, 'task_id' => $newTask['id'], 'action' => 'created'];
                $imported++;
            }
        }
    }

    return ['ok' => true, 'imported' => $imported, 'results' => $results, 'quota' => $res['quota'] ?? monday_get_quota_status($wsId)];
}

/**
 * Pushes a comment from NEXUS to the linked Monday.com item as an Update.
 *
 * @return array<string, mixed>
 */
function monday_push_comment_to_monday(string $taskId, string $text, ?int $wsId = null): array
{
    $wsId = $wsId ?? monday_workspace_id();
    $text = trim($text);
    if ($taskId === '' || $text === '') {
        return ['ok' => false, 'http_code' => 400, 'error' => nx_t('errors.task_id_required', 'task_id é obrigatório.', 'monday')];
    }

    $links = monday_get_links($wsId);
    $itemId = '';
    foreach ($links as $iid => $lnk) {
        if ((string) ($lnk['task_id'] ?? '') === $taskId) {
            $itemId = (string) $iid;
            break;
        }
    }
    if ($itemId === '') {
        return ['ok' => false, 'http_code' => 404, 'error' => nx_t('errors.link_not_found', 'Vínculo Monday não encontrado para esta tarefa.', 'monday')];
    }

    $mutation = 'mutation ($itemId: ID!, $body: String!) {
        create_update(item_id: $itemId, body: $body) { id }
    }';
    $res = monday_graphql($mutation, ['itemId' => $itemId, 'body' => "[NEXUS] {$text}"], true, $wsId);
    if (!empty($res['ok'])) {
        $uid = (string) ($res['data']['create_update']['id'] ?? '');
        if ($uid !== '') {
            $links[$itemId]['synced_update_ids'] = array_values(array_unique(array_merge($links[$itemId]['synced_update_ids'] ?? [], [$uid])));
            monday_save_links($links, $wsId);
        }
        return ['ok' => true, 'update_id' => $uid, 'item_id' => $itemId, 'quota' => $res['quota'] ?? null];
    }
    return $res;
}

/**
 * Cron tick for automatic incremental sync (throttled to 60 minutes to protect Free-tier quota).
 *
 * @return array<string, mixed>
 */
function monday_cron_tick(): array
{
    $wsId = monday_workspace_id();
    $key = 'plugin.monday.last_cron.ws_' . $wsId;
    $last = (int) (class_exists('DB') ? DB::getConfig($key, 0) : 0);
    if ((time() - $last) < 3600) {
        return ['ok' => true, 'skipped' => 'throttled'];
    }
    $links = monday_get_links($wsId);
    if (empty($links)) {
        return ['ok' => true, 'skipped' => 'no_links'];
    }
    if (class_exists('DB')) {
        DB::setConfig($key, time());
    }
    return monday_run_bidirectional_sync($wsId);
}

/**
 * Pushes a NEXUS task update or new item to Monday.com.
 *
 * @return array<string, mixed>
 */
function monday_push_task_to_monday(string $taskId, string $boardId = '', ?int $wsId = null): array
{
    $wsId = $wsId ?? monday_workspace_id();
    $cfg = monday_get_raw_config($wsId);
    if (!empty($cfg['read_only'])) {
        return [
            'ok'        => false,
            'http_code' => 403,
            'error'     => function_exists('nx_t')
                ? nx_t('errors.read_only', 'Modo somente leitura está ativo nas configurações do Monday.com.', 'monday')
                : 'Modo somente leitura está ativo nas configurações do Monday.com.',
        ];
    }

    if (!function_exists('task_get_by_id')) {
        return ['ok' => false, 'error' => nx_t('errors.task_get_unavailable', 'Core task_get_by_id indisponível.', 'monday')];
    }
    $task = task_get_by_id($taskId);
    if (!$task) {
        return ['ok' => false, 'http_code' => 404, 'error' => nx_t('errors.task_not_found', 'Tarefa NEXUS não encontrada.', 'monday')];
    }

    $links = monday_get_links($wsId);
    $matchedLink = null;
    foreach ($links as $itemId => $link) {
        if ((string) ($link['task_id'] ?? '') === $taskId) {
            $matchedLink = $link;
            break;
        }
    }

    $targetBoard = $boardId !== '' ? $boardId : (string) ($matchedLink['board_id'] ?? $cfg['default_board_id'] ?? '');
    if ($targetBoard === '') {
        return ['ok' => false, 'http_code' => 400, 'error' => nx_t('errors.board_required', 'Board ID padrão não informado.', 'monday')];
    }

    $statusColId = (string) ($cfg['status_column_id'] ?? 'status');
    $mondayLabel = monday_map_status_to_monday((string) ($task['status'] ?? 'pending'), $cfg);

    if ($matchedLink && !empty($matchedLink['item_id'])) {
        $colValues = json_encode([$statusColId => ['label' => $mondayLabel]]);
        $mutation = 'mutation ($boardId: ID!, $itemId: ID!, $colVals: JSON!) {
            change_multiple_column_values(board_id: $boardId, item_id: $itemId, column_values: $colVals) { id name }
        }';
        $res = monday_graphql($mutation, [
            'boardId' => $targetBoard,
            'itemId'  => (string) $matchedLink['item_id'],
            'colVals' => $colValues,
        ], true, $wsId);

        if (!empty($res['ok'])) {
            $itemId = (string) $matchedLink['item_id'];
            $links[$itemId]['last_status'] = (string) ($task['status'] ?? 'pending');
            $links[$itemId]['last_synced_at'] = date('c');
            $links[$itemId]['last_source'] = 'nexus';
            monday_save_links($links, $wsId);
            return ['ok' => true, 'item_id' => $itemId, 'action' => 'updated', 'quota' => $res['quota'] ?? null];
        }
        return $res;
    }

    $itemName = trim((string) ($task['title'] ?? 'NEXUS Task'));
    $colValues = json_encode([$statusColId => ['label' => $mondayLabel]]);
    $mutation = 'mutation ($boardId: ID!, $itemName: String!, $colVals: JSON!) {
        create_item(board_id: $boardId, item_name: $itemName, column_values: $colVals) { id name }
    }';
    $res = monday_graphql($mutation, [
        'boardId'  => $targetBoard,
        'itemName' => $itemName,
        'colVals'  => $colValues,
    ], true, $wsId);

    if (!empty($res['ok'])) {
        $created = $res['data']['create_item'] ?? [];
        $itemId = (string) ($created['id'] ?? '');
        if ($itemId !== '') {
            $links[$itemId] = [
                'item_id'        => $itemId,
                'item_name'      => (string) ($created['name'] ?? $itemName),
                'board_id'       => $targetBoard,
                'task_id'        => $taskId,
                'last_status'    => (string) ($task['status'] ?? 'pending'),
                'last_synced_at' => date('c'),
                'last_source'    => 'nexus',
            ];
            monday_save_links($links, $wsId);
        }
        return ['ok' => true, 'item_id' => $itemId, 'action' => 'created', 'quota' => $res['quota'] ?? null];
    }
    return $res;
}

/**
 * Incremental bidirectional sync for all linked items in a single GraphQL batch query.
 *
 * @return array<string, mixed>
 */
function monday_run_bidirectional_sync(?int $wsId = null): array
{
    $wsId = $wsId ?? monday_workspace_id();
    $cfg = monday_get_raw_config($wsId);
    $direction = (string) ($cfg['sync_direction'] ?? 'bidirectional');
    $links = monday_get_links($wsId);

    if (empty($links)) {
        return ['ok' => true, 'synced' => 0, 'message' => nx_t('sync.no_links', 'Nenhum vínculo ativo para sincronizar.', 'monday')];
    }

    $itemIds = array_values(array_map('strval', array_keys($links)));
    $query = 'query ($ids: [ID!]!) {
        items(ids: $ids) {
            id
            name
            updated_at
            board { id name }
            column_values { id type text }
        }
    }';
    $res = monday_graphql($query, ['ids' => $itemIds], false, $wsId);
    if (empty($res['ok'])) {
        return $res;
    }

    $itemsById = [];
    foreach (($res['data']['items'] ?? []) as $it) {
        if (!empty($it['id'])) {
            $itemsById[(string) $it['id']] = $it;
        }
    }

    $statusColId = (string) ($cfg['status_column_id'] ?? 'status');
    $synced = 0;

    foreach ($links as $itemId => $link) {
        $taskId = (string) ($link['task_id'] ?? '');
        if ($taskId === '' || !function_exists('task_get_by_id')) {
            continue;
        }
        $task = task_get_by_id($taskId);
        $item = $itemsById[(string) $itemId] ?? null;
        if (!$task || !$item) {
            continue;
        }

        $mondayLabel = '';
        foreach (($item['column_values'] ?? []) as $cv) {
            if (($cv['id'] ?? '') === $statusColId || ($cv['type'] ?? '') === 'status') {
                $mondayLabel = (string) ($cv['text'] ?? '');
                break;
            }
        }
        $mondayNxStatus = monday_map_status_to_nexus($mondayLabel, $cfg);
        $currentNxStatus = (string) ($task['status'] ?? 'pending');
        $lastStatus = (string) ($link['last_status'] ?? '');

        if ($currentNxStatus !== $mondayNxStatus) {
            if ($direction !== 'nexus_to_monday' && $mondayNxStatus !== $lastStatus && function_exists('task_update')) {
                task_update($taskId, ['status' => $mondayNxStatus]);
                $links[$itemId]['last_status'] = $mondayNxStatus;
                $links[$itemId]['last_source'] = 'monday';
                $links[$itemId]['last_synced_at'] = date('c');
                $synced++;
            } elseif ($direction !== 'monday_to_nexus' && empty($cfg['read_only']) && $currentNxStatus !== $lastStatus) {
                $push = monday_push_task_to_monday($taskId, (string) ($link['board_id'] ?? ''), $wsId);
                if (!empty($push['ok'])) {
                    $links[$itemId]['last_status'] = $currentNxStatus;
                    $links[$itemId]['last_source'] = 'nexus';
                    $links[$itemId]['last_synced_at'] = date('c');
                    $synced++;
                }
            }
        }
    }

    monday_save_links($links, $wsId);
    return ['ok' => true, 'synced' => $synced, 'total_links' => count($links), 'quota' => $res['quota'] ?? null];
}

/**
 * Verifies Monday.com webhook HMAC/signature against the configured webhook_secret (fail-closed).
 */
function monday_verify_webhook_signature(string $rawBody, string $secret): bool
{
    if ($secret === '') {
        return false;
    }
    $sigHeader = trim((string) (
        $_SERVER['HTTP_X_MONDAY_SIGNATURE']
        ?? $_SERVER['HTTP_X_HUB_SIGNATURE_256']
        ?? $_SERVER['HTTP_AUTHORIZATION']
        ?? ''
    ));
    if ($sigHeader === '') {
        return false;
    }
    $cleanSig = preg_replace('/^(Bearer|sha256=)\s*/i', '', $sigHeader);
    $hmacHex = hash_hmac('sha256', $rawBody, $secret);
    $hmacB64 = base64_encode(hash_hmac('sha256', $rawBody, $secret, true));

    return hash_equals($hmacHex, $cleanSig)
        || hash_equals($hmacB64, $cleanSig)
        || hash_equals($secret, $cleanSig);
}

/**
 * Handles incoming Monday.com webhook (HMAC-verified challenge handshake + item/status sync).
 *
 * @param array<string, mixed> $payload
 * @return array<string, mixed>
 */
function monday_handle_incoming_webhook(array $payload, ?string $rawBody = null): array
{
    $wsId = monday_workspace_id();
    $cfg = monday_get_raw_config($wsId);
    $secret = trim((string) ($cfg['webhook_secret'] ?? ''));
    $raw = $rawBody ?? (string) @file_get_contents('php://input');
    if ($raw === '' && !empty($payload)) {
        $raw = (string) json_encode($payload);
    }

    if (!monday_verify_webhook_signature($raw, $secret)) {
        return [
            'ok'        => false,
            'http_code' => 401,
            'error'     => nx_t('errors.webhook_unauthorized', 'Assinatura de webhook inválida ou webhook_secret não configurado.', 'monday'),
        ];
    }

    if (isset($payload['challenge'])) {
        return ['challenge' => $payload['challenge']];
    }

    $event = is_array($payload['event'] ?? null) ? $payload['event'] : [];
    $itemId = trim((string) ($event['pulseId'] ?? $event['itemId'] ?? ''));
    if ($itemId === '') {
        return ['ok' => true, 'ignored' => true];
    }

    if (($cfg['sync_direction'] ?? 'bidirectional') === 'nexus_to_monday') {
        return ['ok' => true, 'ignored' => 'direction_nexus_to_monday'];
    }

    $links = monday_get_links($wsId);
    $label = (string) ($event['value']['label']['text'] ?? '');
    if (isset($links[$itemId]) && $label !== '' && function_exists('task_update')) {
        $nxStatus = monday_map_status_to_nexus($label, $cfg);
        $taskId = (string) ($links[$itemId]['task_id'] ?? '');
        if ($taskId !== '') {
            $GLOBALS['monday_syncing_from_monday'] = true;
            try {
                task_update($taskId, ['status' => $nxStatus]);
            } finally {
                $GLOBALS['monday_syncing_from_monday'] = false;
            }
            $links[$itemId]['last_status'] = $nxStatus;
            $links[$itemId]['last_synced_at'] = date('c');
            $links[$itemId]['last_source'] = 'monday_webhook';
            monday_save_links($links, $wsId);
            return ['ok' => true, 'task_id' => $taskId, 'status' => $nxStatus];
        }
    }

    // Handle create_update / comment event from Monday -> NEXUS comment (anti-loop dedup)
    $updateText = trim((string) ($event['textBody'] ?? $event['body'] ?? ''));
    $updateId = trim((string) ($event['updateId'] ?? $event['id'] ?? ''));
    if (isset($links[$itemId]) && $updateText !== '' && function_exists('comment_add')) {
        $seen = is_array($links[$itemId]['synced_update_ids'] ?? null) ? $links[$itemId]['synced_update_ids'] : [];
        if ($updateId === '' || !in_array($updateId, $seen, true)) {
            $taskId = (string) ($links[$itemId]['task_id'] ?? '');
            if ($taskId !== '' && !str_starts_with($updateText, '[NEXUS]')) {
                $GLOBALS['monday_syncing_from_monday'] = true;
                try {
                    comment_add($taskId, 'Monday.com', $updateText);
                } finally {
                    $GLOBALS['monday_syncing_from_monday'] = false;
                }
                if ($updateId !== '') {
                    $seen[] = $updateId;
                    $links[$itemId]['synced_update_ids'] = $seen;
                }
                $links[$itemId]['last_synced_at'] = date('c');
                monday_save_links($links, $wsId);
                return ['ok' => true, 'task_id' => $taskId, 'comment_synced' => true];
            }
        }
    }

    return ['ok' => true, 'item_id' => $itemId];
}
