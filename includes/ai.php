<?php

declare(strict_types=1);

defined('NX_LOADED') || die('Acesso direto não permitido.');

/**
 * Monday.com AI Assistant — Grounded strictly in real Monday.com board/item telemetry.
 *
 * @param array<string, mixed> $payload
 * @return array<string, mixed>
 */
function monday_ai_analyze(string $scope, array $payload, ?int $wsId = null): array
{
    $wsId = $wsId ?? monday_workspace_id();
    $lang = function_exists('nx_current_lang') ? nx_current_lang() : 'pt_BR';
    $isEn = str_starts_with($lang, 'en');
    $isEs = str_starts_with($lang, 'es');

    $langInstruction = $isEn
        ? 'IMPORTANT: Generate the complete technical report in English.'
        : ($isEs ? 'IMPORTANTE: Genera el informe técnico completo en Español.' : 'IMPORTANTE: Gere o relatório técnico completo em Português.');

    $hasConsent = function_exists('nx_ai_consent_check') && nx_ai_consent_check('monday', $wsId);

    $systemPrompt = <<<PROMPT
You are a Senior Project Delivery & Operations Analyst in the NEXUS platform.
Analyze ONLY the real Monday.com board/item telemetry provided below. Never invent items, statuses, or dates.

Format your response in GitHub-Flavored Markdown with:
### 🎯 Executive Summary
### 📊 Status & Bottleneck Breakdown
### ✅ Recommended Next Actions
PROMPT;

    $rawContext = json_encode([
        'scope'   => $scope,
        'payload' => $payload,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    if ($hasConsent) {
        $redacted = function_exists('nx_ai_redact_secrets') ? nx_ai_redact_secrets((string) $rawContext) : (string) $rawContext;
        $safeContext = function_exists('nx_ai_format_untrusted_data')
            ? nx_ai_format_untrusted_data($redacted, 'monday', 'MONDAY TELEMETRY')
            : $redacted;

        if (function_exists('nx_ai_query')) {
            try {
                $res = nx_ai_query($safeContext, $systemPrompt . "\n" . $langInstruction, [
                    'plugin'       => 'monday',
                    'workspace_id' => $wsId,
                ]);
                if (is_string($res) && trim($res) !== '') {
                    return [
                        'ok'               => true,
                        'analysis'         => trim($res),
                        'is_fallback'      => false,
                        'consent_disabled' => false,
                        'ai_meta'          => function_exists('nx_ai_last_meta')
                            ? nx_ai_last_meta()
                            : ['provider' => 'nexus', 'model' => 'ai'],
                    ];
                }
            } catch (\Throwable $e) {
                if (class_exists('NxLog')) {
                    NxLog::error('monday AI nx_ai_query error', ['error' => $e->getMessage()]);
                }
            }
        }

        if (function_exists('run_local_opencode')) {
            try {
                $res = run_local_opencode($systemPrompt . "\n" . $langInstruction . "\n\n" . $safeContext);
                if (is_string($res) && trim($res) !== '') {
                    return [
                        'ok'               => true,
                        'analysis'         => trim($res),
                        'is_fallback'      => false,
                        'consent_disabled' => false,
                        'ai_meta'          => ['provider' => 'opencode', 'model' => 'local'],
                    ];
                }
            } catch (\Throwable $e) {
                if (class_exists('NxLog')) {
                    NxLog::error('monday AI run_local_opencode error', ['error' => $e->getMessage()]);
                }
            }
        }
    }

    // Deterministic factual fallback grounded in real telemetry
    $items = is_array($payload['items'] ?? null) ? $payload['items'] : (isset($payload['item']) ? [$payload['item']] : []);
    $total = count($items);
    $linked = 0;
    $statusCounts = [];
    foreach ($items as $it) {
        if (!empty($it['nx_link']['task_id'])) {
            $linked++;
        }
        $st = trim((string) ($it['status_label'] ?? '—'));
        if ($st === '' && !empty($it['column_values']) && is_array($it['column_values'])) {
            foreach ($it['column_values'] as $cv) {
                if (($cv['type'] ?? '') === 'status' && !empty($cv['text'])) {
                    $st = (string) $cv['text'];
                    break;
                }
            }
        }
        $statusCounts[$st !== '' ? $st : '—'] = ($statusCounts[$st !== '' ? $st : '—'] ?? 0) + 1;
    }

    $statusLines = [];
    foreach ($statusCounts as $st => $cnt) {
        $statusLines[] = "- **{$st}:** {$cnt}";
    }
    $statusBlock = !empty($statusLines) ? implode("\n", $statusLines) : '- —';
    $boardName = trim((string) ($payload['board_name'] ?? 'Monday.com'));

    if ($isEn) {
        $md = "### 🎯 Executive Summary\n\n"
            . "- **Board / Scope:** `{$boardName}` ({$scope})\n"
            . "- **Items Analyzed:** {$total}\n"
            . "- **Linked to NEXUS:** {$linked} / {$total}\n\n"
            . "### 📊 Status Breakdown\n\n{$statusBlock}\n\n"
            . "### ✅ Recommended Next Actions\n\n"
            . "1. Import unlinked critical/in-progress items into NEXUS.\n"
            . "2. Review items without status or stalled updates.";
    } elseif ($isEs) {
        $md = "### 🎯 Resumen Ejecutivo\n\n"
            . "- **Tablero / Alcance:** `{$boardName}` ({$scope})\n"
            . "- **Elementos Analizados:** {$total}\n"
            . "- **Vinculados a NEXUS:** {$linked} / {$total}\n\n"
            . "### 📊 Distribución por Estado\n\n{$statusBlock}\n\n"
            . "### ✅ Próximas Acciones Recomendadas\n\n"
            . "1. Importar a NEXUS los elementos aún no vinculados.\n"
            . "2. Revisar elementos sin estado definido.";
    } else {
        $md = "### 🎯 Resumo Executivo\n\n"
            . "- **Board / Escopo:** `{$boardName}` ({$scope})\n"
            . "- **Itens Analisados:** {$total}\n"
            . "- **Vinculados ao NEXUS:** {$linked} / {$total}\n\n"
            . "### 📊 Distribuição por Status\n\n{$statusBlock}\n\n"
            . "### ✅ Próximas Ações Recomendadas\n\n"
            . "1. Importar para o NEXUS os itens ainda não vinculados.\n"
            . "2. Revisar itens sem status definido ou com bloqueios.";
    }

    return [
        'ok'               => true,
        'analysis'         => $md,
        'is_fallback'      => true,
        'consent_disabled' => !$hasConsent,
        'ai_meta'          => null,
    ];
}
