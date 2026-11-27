<?php

declare(strict_types=1);

defined('NX_LOADED') || die('Acesso direto não permitido.');

const MONDAY_API_URL = 'https://api.monday.com/v2';
const MONDAY_OAUTH_AUTH_URL = 'https://auth.monday.com/oauth2/authorize';
const MONDAY_OAUTH_TOKEN_URL = 'https://auth.monday.com/oauth2/token';
const MONDAY_API_VERSION = '2024-10';

/**
 * Returns daily API quota limits by Monday.com plan tier.
 *
 * @return array<string, int>
 */
function monday_plan_quotas(): array
{
    return [
        'free'       => 200,
        'standard'   => 1000,
        'pro'        => 10000,
        'enterprise' => 25000,
    ];
}

function monday_workspace_id(): int
{
    if (defined('NX_WS_ID')) {
        return max(1, (int) NX_WS_ID);
    }
    return function_exists('workspace_current_id') ? max(1, (int) workspace_current_id()) : 1;
}

function monday_require_auth(bool $adminOnly = false): void
{
    $isMasterOrNode = !empty($GLOBALS['api_master_auth']) || !empty($GLOBALS['api_node_auth']);
    if ($isMasterOrNode) {
        return;
    }
    if (!function_exists('is_logged_in') || !is_logged_in()) {
        throw new \RuntimeException(
            function_exists('nx_t') ? nx_t('errors.auth_required', 'Autenticação necessária.', 'monday') : 'Autenticação necessária.'
        );
    }
    if ($adminOnly) {
        if (!function_exists('auth_is_admin') || !auth_is_admin()) {
            throw new \RuntimeException(
                function_exists('nx_t') ? nx_t('errors.admin_required', 'Acesso restrito a administradores.', 'monday') : 'Acesso restrito a administradores.'
            );
        }
        return;
    }
    if (function_exists('auth_has_permission') && !(function_exists('auth_is_admin') && auth_is_admin()) && !auth_has_permission('access_plugins')) {
        throw new \RuntimeException(
            function_exists('nx_t') ? nx_t('errors.permission_denied', 'Permissão insuficiente para acessar este plugin.', 'monday') : 'Permissão insuficiente para acessar este plugin.'
        );
    }
}

function monday_encrypt_value(string $value): string
{
    if ($value === '') {
        return '';
    }
    return function_exists('nx_encrypt_secret') ? nx_encrypt_secret($value) : $value;
}

function monday_decrypt_value(string $value): string
{
    if ($value === '') {
        return '';
    }
    return function_exists('nx_decrypt_secret') ? nx_decrypt_secret($value) : $value;
}

function monday_mask_secret(string $value): string
{
    if ($value === '') {
        return '';
    }
    $len = strlen($value);
    if ($len <= 8) {
        return str_repeat('•', $len);
    }
    return substr($value, 0, 4) . '••••••••' . substr($value, -4);
}

/**
 * Dynamically resolves base URL from DB settings, SITE_URL, or validated HTTP_HOST (zero header injection).
 */
function monday_dynamic_base_url(): string
{
    if (function_exists('settings_get_all')) {
        $sys = settings_get_all();
        $siteUrl = trim((string) ($sys['general']['site_url'] ?? ''));
        if ($siteUrl !== '' && filter_var($siteUrl, FILTER_VALIDATE_URL)) {
            return rtrim($siteUrl, '/');
        }
    }
    if (defined('SITE_URL') && is_string(SITE_URL) && SITE_URL !== '' && filter_var(SITE_URL, FILTER_VALIDATE_URL)) {
        return rtrim(SITE_URL, '/');
    }
    $proto = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $rawHost = trim((string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    $safeHost = preg_match('/^[a-zA-Z0-9.-]+(:\d{1,5})?$/', $rawHost) ? $rawHost : 'localhost';
    return $proto . '://' . $safeHost;
}

function monday_config_key(?int $wsId = null): string
{
    return 'plugin.monday.ws_' . ($wsId ?? monday_workspace_id());
}

/**
 * @return array<string, mixed>
 */
function monday_get_raw_config(?int $wsId = null): array
{
    $defaults = [
        'plan'               => 'free',
        'auth_mode'          => 'token', // 'token' | 'oauth'
        'api_token'          => '',
        'oauth_client_id'    => '',
        'oauth_client_secret'=> '',
        'oauth_access_token' => '',
        'default_board_id'   => '',
        'default_project'    => 'Geral',
        'status_column_id'   => 'status',
        'priority_column_id' => '',
        'board_project_map'  => [],
        'mcp_registered'     => false,
        'read_only'          => false,
        'sync_direction'     => 'bidirectional', // 'bidirectional' | 'monday_to_nexus' | 'nexus_to_monday'
        'webhook_secret'     => '',
        'status_map'         => [
            'pending'     => 'Working on it',
            'in_progress' => 'Working on it',
            'done'        => 'Done',
            'cancelled'   => 'Stuck',
        ],
    ];
    $saved = class_exists('DB') ? DB::getConfig(monday_config_key($wsId), []) : [];
    if (!is_array($saved)) {
        $saved = [];
    }
    $merged = array_replace_recursive($defaults, $saved);
    $merged['api_token'] = monday_decrypt_value((string) ($merged['api_token'] ?? ''));
    $merged['oauth_client_secret'] = monday_decrypt_value((string) ($merged['oauth_client_secret'] ?? ''));
    $merged['oauth_access_token'] = monday_decrypt_value((string) ($merged['oauth_access_token'] ?? ''));
    $merged['webhook_secret'] = monday_decrypt_value((string) ($merged['webhook_secret'] ?? ''));
    return $merged;
}

/**
 * Returns active bearer/API token for GraphQL calls based on auth_mode.
 */
function monday_active_token(?array $cfg = null): string
{
    $cfg = $cfg ?? monday_get_raw_config();
    $mode = (string) ($cfg['auth_mode'] ?? 'token');
    if ($mode === 'oauth' && !empty($cfg['oauth_access_token'])) {
        return trim((string) $cfg['oauth_access_token']);
    }
    $tok = trim((string) ($cfg['api_token'] ?? ''));
    if ($tok === '' && !empty($cfg['oauth_access_token'])) {
        return trim((string) $cfg['oauth_access_token']);
    }
    return $tok;
}

function monday_quota_key(?int $wsId = null): string
{
    return 'plugin.monday.quota.ws_' . ($wsId ?? monday_workspace_id()) . '.' . date('Y-m-d');
}

/**
 * @return array{used:int,limit:int,plan:string,remaining:int}
 */
function monday_get_quota_status(?int $wsId = null): array
{
    $cfg = monday_get_raw_config($wsId);
    $plan = (string) ($cfg['plan'] ?? 'free');
    $quotas = monday_plan_quotas();
    $limit = $quotas[$plan] ?? $quotas['free'];
    $used = 0;
    if (class_exists('DB')) {
        $q = DB::getConfig(monday_quota_key($wsId), ['used' => 0]);
        $used = (int) ($q['used'] ?? 0);
    }
    return [
        'plan'      => $plan,
        'used'      => $used,
        'limit'     => $limit,
        'remaining' => max(0, $limit - $used),
    ];
}

function monday_increment_quota(?int $wsId = null): void
{
    if (!class_exists('DB')) {
        return;
    }
    $key = monday_quota_key($wsId);
    $q = DB::getConfig($key, ['used' => 0]);
    $used = (int) ($q['used'] ?? 0) + 1;
    DB::setConfig($key, ['used' => $used, 'updated_at' => date('c')]);
}

function monday_log_key(?int $wsId = null): string
{
    return 'plugin.monday.log.ws_' . ($wsId ?? monday_workspace_id());
}

function monday_append_log(string $event, string $detail, ?int $wsId = null): void
{
    if (!class_exists('DB')) {
        return;
    }
    $key = monday_log_key($wsId);
    $logs = DB::getConfig($key, []);
    if (!is_array($logs)) {
        $logs = [];
    }
    array_unshift($logs, [
        'at'     => date('c'),
        'event'  => $event,
        'detail' => $detail,
    ]);
    DB::setConfig($key, array_slice($logs, 0, 30));
}

/**
 * @return array<int, array<string, string>>
 */
function monday_get_logs(?int $wsId = null): array
{
    if (!class_exists('DB')) {
        return [];
    }
    $logs = DB::getConfig(monday_log_key($wsId), []);
    return is_array($logs) ? $logs : [];
}

/**
 * Executes a Monday.com GraphQL query/mutation with quota protection and read-only guard.
 *
 * @param array<string, mixed> $variables
 * @return array<string, mixed>
 */
function monday_graphql(string $query, array $variables = [], bool $isMutation = false, ?int $wsId = null): array
{
    $cfg = monday_get_raw_config($wsId);
    if ($isMutation && !empty($cfg['read_only'])) {
        return [
            'ok'        => false,
            'http_code' => 403,
            'error'     => function_exists('nx_t')
                ? nx_t('errors.read_only', 'Modo somente leitura está ativo nas configurações do Monday.com.', 'monday')
                : 'Modo somente leitura está ativo nas configurações do Monday.com.',
        ];
    }

    $token = monday_active_token($cfg);
    if ($token === '') {
        return [
            'ok'        => false,
            'http_code' => 401,
            'error'     => function_exists('nx_t')
                ? nx_t('errors.no_credentials', 'Token/OAuth do Monday.com não configurado. Acesse Configurações.', 'monday')
                : 'Token/OAuth do Monday.com não configurado. Acesse Configurações.',
        ];
    }

    $payload = ['query' => $query];
    if (!empty($variables)) {
        $payload['variables'] = $variables;
    }

    $headers = [
        'Authorization' => $token,
        'API-Version'   => MONDAY_API_VERSION,
        'Content-Type'  => 'application/json',
        'Accept'        => 'application/json',
    ];

    if (!class_exists('\Nexus\Http\Client')) {
        return [
            'ok'        => false,
            'http_code' => 500,
            'error'     => function_exists('nx_t')
                ? nx_t('errors.http_client_missing', 'Cliente HTTP seguro (\Nexus\Http\Client) indisponível.', 'monday')
                : 'Cliente HTTP seguro (\Nexus\Http\Client) indisponível.',
        ];
    }

    $resp = \Nexus\Http\Client::json('POST', MONDAY_API_URL, $payload, [
        'headers' => $headers,
        'timeout' => 20,
    ]);
    $httpCode = (int) ($resp['status'] ?? $resp['http_code'] ?? 0);
    $rawBody = (string) ($resp['body'] ?? '');
    $decoded = is_array($resp['json'] ?? null) ? $resp['json'] : json_decode($rawBody, true);

    if ($httpCode > 0) {
        monday_increment_quota($wsId);
    }

    if ($httpCode === 429) {
        return [
            'ok'        => false,
            'http_code' => 429,
            'error'     => function_exists('nx_t')
                ? nx_t('errors.rate_limited', 'Limite de requisições da API do Monday.com atingido. Aguarde antes de tentar novamente.', 'monday')
                : 'Limite de requisições da API do Monday.com atingido. Aguarde antes de tentar novamente.',
        ];
    }

    if (!is_array($decoded)) {
        return [
            'ok'        => false,
            'http_code' => $httpCode ?: 502,
            'error'     => function_exists('nx_t')
                ? nx_t('errors.invalid_response', 'Resposta inválida da API GraphQL do Monday.com.', 'monday')
                : 'Resposta inválida da API GraphQL do Monday.com.',
        ];
    }

    if (!empty($decoded['errors']) && is_array($decoded['errors'])) {
        $first = $decoded['errors'][0] ?? [];
        $msg = is_array($first) ? (string) ($first['message'] ?? 'GraphQL error') : (string) $first;
        return [
            'ok'        => false,
            'http_code' => $httpCode ?: 400,
            'error'     => $msg,
            'errors'    => $decoded['errors'],
        ];
    }

    if (!empty($decoded['error_message'])) {
        return [
            'ok'        => false,
            'http_code' => $httpCode ?: 400,
            'error'     => (string) $decoded['error_message'],
        ];
    }

    return [
        'ok'        => true,
        'http_code' => $httpCode ?: 200,
        'data'      => $decoded['data'] ?? [],
        'quota'     => monday_get_quota_status($wsId),
    ];
}

/**
 * Exchanges an OAuth 2.0 authorization code for an access token.
 *
 * @return array<string, mixed>
 */
function monday_oauth_exchange_code(string $code, string $redirectUri, ?int $wsId = null): array
{
    $cfg = monday_get_raw_config($wsId);
    $clientId = trim((string) ($cfg['oauth_client_id'] ?? ''));
    $clientSecret = trim((string) ($cfg['oauth_client_secret'] ?? ''));

    if ($clientId === '' || $clientSecret === '') {
        return [
            'ok'        => false,
            'http_code' => 400,
            'error'     => function_exists('nx_t')
                ? nx_t('errors.oauth_missing', 'Client ID e Client Secret OAuth não configurados.', 'monday')
                : 'Client ID e Client Secret OAuth não configurados.',
        ];
    }

    $body = [
        'client_id'     => $clientId,
        'client_secret' => $clientSecret,
        'code'          => $code,
        'redirect_uri'  => $redirectUri,
    ];

    if (!class_exists('\Nexus\Http\Client')) {
        return [
            'ok'        => false,
            'http_code' => 500,
            'error'     => function_exists('nx_t')
                ? nx_t('errors.http_client_missing', 'Cliente HTTP seguro (\Nexus\Http\Client) indisponível.', 'monday')
                : 'Cliente HTTP seguro (\Nexus\Http\Client) indisponível.',
        ];
    }

    $resp = \Nexus\Http\Client::json('POST', MONDAY_OAUTH_TOKEN_URL, $body, ['timeout' => 20]);
    $decoded = is_array($resp['json'] ?? null) ? $resp['json'] : json_decode((string) ($resp['body'] ?? ''), true);

    if (!is_array($decoded) || empty($decoded['access_token'])) {
        return [
            'ok'        => false,
            'http_code' => 400,
            'error'     => (string) ($decoded['error_description'] ?? $decoded['error'] ?? 'OAuth token exchange failed.'),
        ];
    }

    $saved = DB::getConfig(monday_config_key($wsId), []);
    if (!is_array($saved)) {
        $saved = [];
    }
    $saved['auth_mode'] = 'oauth';
    $saved['oauth_access_token'] = monday_encrypt_value((string) $decoded['access_token']);
    DB::setConfig(monday_config_key($wsId), $saved);

    return ['ok' => true, 'scope' => (string) ($decoded['scope'] ?? '')];
}
