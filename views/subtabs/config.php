<?php defined('NX_LOADED') || die('Acesso direto não permitido.'); ?>
<div x-show="activeTab === 'config'" class="space-y-6" x-cloak>
    <div class="bg-white rounded-[2.5rem] border border-slate-100 p-6 shadow-sm space-y-6">
        <div>
            <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider" x-text="t('config.title', 'Configurações do Monday.com')"></h3>
            <p class="text-xs text-slate-500 mt-1" x-text="t('config.subtitle', 'Autenticação por Token Pessoal ou OAuth 2.0, seleção de plano e mapeamento bidirecional.')"></p>
        </div>

        <!-- How to get API Key / OAuth -->
        <div class="p-5 rounded-2xl border border-blue-100 bg-blue-50/50">
            <p class="text-xs font-bold text-blue-800 uppercase tracking-wider mb-3" x-text="t('config.howto_title', 'Como obter seu Token API ou OAuth 2.0 no Monday.com')"></p>
            <ol class="list-decimal list-inside space-y-1.5 text-xs text-blue-700">
                <li>
                    <span x-text="t('config.howto_1', 'Acesse sua conta no Monday.com em')"></span>
                    <a href="https://monday.com" target="_blank" rel="noopener noreferrer" class="underline font-bold hover:text-blue-900 ml-1">monday.com</a>
                </li>
                <li x-text="t('config.howto_2', 'Para Token Pessoal: clique no seu avatar → Developers → My Access Tokens → Copy.')"></li>
                <li x-text="t('config.howto_3', 'Para OAuth 2.0: Developers → My Apps → Crie um app, copie Client ID / Client Secret e adicione a Redirect URI abaixo.')"></li>
                <li>
                    <span x-text="t('config.howto_4', 'Consulte os limites e referência oficial em')"></span>
                    <a href="https://developer.monday.com/api-reference/" target="_blank" rel="noopener noreferrer" class="underline font-bold hover:text-blue-900 ml-1">developer.monday.com/api-reference</a>
                </li>
            </ol>
            <p class="text-xs text-blue-600 mt-3 font-bold" x-text="t('config.plan_note', 'Compatível com Free (200 req/dia), Standard (1.000/dia), Pro (10.000/dia) e Enterprise (25.000/dia).')"></p>
        </div>

        <!-- Form Fields -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
            <div class="space-y-1.5">
                <label class="text-xs font-bold text-slate-500 uppercase tracking-wider" x-text="t('config.plan_label', 'Plano Monday.com')"></label>
                <select x-model="configForm.plan" class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-4 py-2.5 text-xs font-bold text-slate-700 outline-none focus:ring-2 focus:ring-blue-500/20">
                    <option value="free" x-text="t('config.plan_free', 'Free (200 req/dia)')"></option>
                    <option value="standard" x-text="t('config.plan_standard', 'Standard (1.000 req/dia)')"></option>
                    <option value="pro" x-text="t('config.plan_pro', 'Pro (10.000 req/dia)')"></option>
                    <option value="enterprise" x-text="t('config.plan_enterprise', 'Enterprise (25.000 req/dia)')"></option>
                </select>
            </div>

            <div class="space-y-1.5">
                <label class="text-xs font-bold text-slate-500 uppercase tracking-wider" x-text="t('config.auth_mode_label', 'Modo de Autenticação')"></label>
                <select x-model="configForm.auth_mode" class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-4 py-2.5 text-xs font-bold text-slate-700 outline-none focus:ring-2 focus:ring-blue-500/20">
                    <option value="token" x-text="t('config.auth_token', 'Personal API Token (Recomendado / Rápido)')"></option>
                    <option value="oauth" x-text="t('config.auth_oauth', 'OAuth 2.0 App (Client ID + Secret)')"></option>
                </select>
            </div>

            <!-- Personal API Token -->
            <div class="space-y-1.5 md:col-span-2" x-show="configForm.auth_mode === 'token'">
                <label class="text-xs font-bold text-slate-500 uppercase tracking-wider" x-text="t('config.api_token_label', 'Personal API Token (criptografado AES-256-GCM)')"></label>
                <input type="password" autocomplete="off" x-model="configForm.api_token"
                       :placeholder="configMeta.has_token ? (t('config.saved_placeholder', 'Salvo: ') + configMeta.masked_token) : t('config.token_ph', 'Cole seu API Token do Monday.com...')"
                       class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-4 py-2.5 text-xs font-mono text-slate-700 outline-none focus:ring-2 focus:ring-blue-500/20">
            </div>

            <!-- OAuth 2.0 Credentials -->
            <template x-if="configForm.auth_mode === 'oauth'">
                <div class="md:col-span-2 grid grid-cols-1 md:grid-cols-2 gap-4 p-4 rounded-2xl border border-slate-100 bg-slate-50/50">
                    <div class="space-y-1.5">
                        <label class="text-xs font-bold text-slate-500 uppercase tracking-wider" x-text="t('config.oauth_client_id_label', 'OAuth Client ID')"></label>
                        <input type="text" x-model="configForm.oauth_client_id" :placeholder="t('config.oauth_client_id_ph', 'Client ID...')"
                               class="w-full bg-white border border-slate-200 rounded-2xl px-4 py-2.5 text-xs font-mono text-slate-700 outline-none">
                    </div>
                    <div class="space-y-1.5">
                        <label class="text-xs font-bold text-slate-500 uppercase tracking-wider" x-text="t('config.oauth_client_secret_label', 'OAuth Client Secret')"></label>
                        <input type="password" autocomplete="off" x-model="configForm.oauth_client_secret"
                               :placeholder="configMeta.has_oauth_secret ? t('config.secret_saved_ph', '•••••••• (salvo)') : t('config.oauth_client_secret_ph', 'Client Secret...')"
                               class="w-full bg-white border border-slate-200 rounded-2xl px-4 py-2.5 text-xs font-mono text-slate-700 outline-none">
                    </div>
                    <div class="md:col-span-2 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500">
                        <span><span x-text="t('config.redirect_uri_label', 'Redirect URI:')"></span> <code class="font-mono text-slate-700" x-text="oauthRedirect"></code></span>
                        <a x-show="oauthAuthUrl" :href="oauthAuthUrl"
                           class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold transition-all"
                           x-text="t('config.oauth_connect', 'Autorizar com Monday OAuth')"></a>
                    </div>
                </div>
            </template>

            <div class="space-y-1.5">
                <label class="text-xs font-bold text-slate-500 uppercase tracking-wider" x-text="t('config.default_board_label', 'Board ID Padrão')"></label>
                <select x-model="configForm.default_board_id"
                        class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-4 py-2.5 text-xs font-semibold text-slate-700 outline-none">
                    <option value="" x-text="t('config.default_board_auto', 'Automático (primeiro board com itens)')"></option>
                    <template x-if="configForm.default_board_id && !boards.some(b => String(b.id) === String(configForm.default_board_id))">
                        <option :value="configForm.default_board_id" x-text="'#' + configForm.default_board_id"></option>
                    </template>
                    <template x-for="b in boards" :key="b.id">
                        <option :value="String(b.id)" x-text="b.name + ' (#' + b.id + ')' + (b.items_count != null ? ' · ' + b.items_count : '')"></option>
                    </template>
                </select>
            </div>

            <div class="space-y-1.5">
                <label class="text-xs font-bold text-slate-500 uppercase tracking-wider" x-text="t('config.default_project_label', 'Projeto Padrão no NEXUS')"></label>
                <select x-model="configForm.default_project"
                        class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-4 py-2.5 text-xs font-semibold text-slate-700 outline-none">
                    <option value="" x-text="t('config.select_project', 'Selecione um projeto...')"></option>
                    <template x-if="configForm.default_project && !nexusProjects.includes(configForm.default_project)">
                        <option :value="configForm.default_project" x-text="configForm.default_project"></option>
                    </template>
                    <template x-for="proj in nexusProjects" :key="proj">
                        <option :value="proj" x-text="proj"></option>
                    </template>
                </select>
            </div>

            <div class="space-y-1.5">
                <label class="text-xs font-bold text-slate-500 uppercase tracking-wider" x-text="t('config.priority_col_label', 'ID da Coluna de Prioridade (Monday)')"></label>
                <input type="text" x-model="configForm.priority_column_id" :placeholder="t('config.priority_col_ph', 'Ex: priority ou status4')"
                       class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-4 py-2.5 text-xs font-mono text-slate-700 outline-none">
            </div>

            <div class="space-y-1.5">
                <label class="text-xs font-bold text-slate-500 uppercase tracking-wider" x-text="t('config.webhook_secret_label', 'Webhook Signing Secret (HMAC-SHA256)')"></label>
                <input type="password" autocomplete="off" x-model="configForm.webhook_secret"
                       :placeholder="configMeta.has_webhook_secret ? t('config.secret_saved_ph', '•••••••• (salvo)') : t('config.webhook_secret_ph', 'Segredo HMAC para validar webhooks...')"
                       class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-4 py-2.5 text-xs font-mono text-slate-700 outline-none">
            </div>

            <div class="space-y-1.5 md:col-span-2">
                <label class="text-xs font-bold text-slate-500 uppercase tracking-wider" x-text="t('config.sync_dir_label', 'Direção da Sincronização')"></label>
                <select x-model="configForm.sync_direction" class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-4 py-2.5 text-xs font-bold text-slate-700 outline-none">
                    <option value="bidirectional" x-text="t('config.dir_bi', 'Bidirecional (NEXUS ↔ Monday)')"></option>
                    <option value="monday_to_nexus" x-text="t('config.dir_m2n', 'Somente Monday → NEXUS')"></option>
                    <option value="nexus_to_monday" x-text="t('config.dir_n2m', 'Somente NEXUS → Monday')"></option>
                </select>
            </div>
        </div>

        <!-- Visual Board -> Project Mapping & Status Map -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <div class="p-4 rounded-2xl border border-slate-100 bg-slate-50/50 space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-xs font-black text-slate-700 uppercase tracking-wider" x-text="t('config.board_proj_title', 'Mapeamento Board → Projeto')"></p>
                    <button type="button" @click="addBoardProjectRow()"
                            class="px-3 py-1 rounded-xl bg-white border border-slate-200 hover:bg-slate-100 text-[11px] font-bold text-slate-700 cursor-pointer"
                            x-text="t('config.add_mapping', '+ Adicionar')"></button>
                </div>
                <p class="text-[11px] text-slate-500" x-text="t('config.board_proj_desc', 'Sobrescreve o Projeto Padrão ao importar itens de um Board específico.')"></p>
                <div class="space-y-2">
                    <template x-for="(row, idx) in boardProjectRows" :key="idx">
                        <div class="flex items-center gap-2">
                            <input type="text" x-model="row.board_id" placeholder="Board ID"
                                   class="w-36 bg-white border border-slate-200 rounded-xl px-3 py-1.5 text-xs font-mono text-slate-700 outline-none">
                            <span class="text-slate-400 text-xs">→</span>
                            <select x-model="row.project"
                                    class="flex-1 bg-white border border-slate-200 rounded-xl px-3 py-1.5 text-xs font-semibold text-slate-700 outline-none">
                                <option value="" x-text="t('config.select_project', 'Selecione um projeto...')"></option>
                                <template x-if="row.project && !nexusProjects.includes(row.project)">
                                    <option :value="row.project" x-text="row.project"></option>
                                </template>
                                <template x-for="proj in nexusProjects" :key="proj">
                                    <option :value="proj" x-text="proj"></option>
                                </template>
                            </select>
                            <button type="button" @click="removeBoardProjectRow(idx)"
                                    class="p-1.5 rounded-lg text-rose-500 hover:bg-rose-50 cursor-pointer"
                                    :aria-label="t('common.remove', 'Remover')">
                                <svg class="w-3.5 h-3.5" aria-hidden="true"><use href="assets/icons/icons.svg#x"></use></svg>
                            </button>
                        </div>
                    </template>
                    <p x-show="boardProjectRows.length === 0" class="text-[11px] text-slate-400 italic" x-text="t('config.no_board_mappings', 'Nenhum mapeamento específico configurado.')"></p>
                </div>
            </div>

            <div class="p-4 rounded-2xl border border-slate-100 bg-slate-50/50 space-y-3">
                <p class="text-xs font-black text-slate-700 uppercase tracking-wider" x-text="t('config.status_map_title', 'Mapeamento de Status (NEXUS ↔ Monday)')"></p>
                <div class="grid grid-cols-2 gap-2.5">
                    <div>
                        <label class="text-[10px] font-bold text-slate-400 uppercase">pending</label>
                        <input type="text" x-model="configForm.status_map.pending"
                               class="w-full bg-white border border-slate-200 rounded-xl px-3 py-1.5 text-xs font-semibold text-slate-700 outline-none">
                    </div>
                    <div>
                        <label class="text-[10px] font-bold text-slate-400 uppercase">in_progress</label>
                        <input type="text" x-model="configForm.status_map.in_progress"
                               class="w-full bg-white border border-slate-200 rounded-xl px-3 py-1.5 text-xs font-semibold text-slate-700 outline-none">
                    </div>
                    <div>
                        <label class="text-[10px] font-bold text-slate-400 uppercase">done</label>
                        <input type="text" x-model="configForm.status_map.done"
                               class="w-full bg-white border border-slate-200 rounded-xl px-3 py-1.5 text-xs font-semibold text-slate-700 outline-none">
                    </div>
                    <div>
                        <label class="text-[10px] font-bold text-slate-400 uppercase">cancelled</label>
                        <input type="text" x-model="configForm.status_map.cancelled"
                               class="w-full bg-white border border-slate-200 rounded-xl px-3 py-1.5 text-xs font-semibold text-slate-700 outline-none">
                    </div>
                </div>
            </div>
        </div>

        <!-- Read-only checkbox block (DESIGN.md §6) -->
        <label class="p-4 rounded-2xl border border-slate-100 bg-slate-50/50 flex items-start gap-3 cursor-pointer">
            <input type="checkbox" x-model="configForm.read_only" class="mt-1 rounded border-slate-300 text-blue-600 focus:ring-blue-500">
            <div>
                <p class="text-xs font-bold text-slate-800" x-text="t('config.read_only_title', 'Modo Somente Leitura (Read-Only)')"></p>
                <p class="text-xs text-slate-500 mt-0.5" x-text="t('config.read_only_desc', 'Bloqueia criações e alterações no Monday.com; permite apenas leitura e importação para o NEXUS.')"></p>
            </div>
        </label>

        <!-- Actions + Inline Feedback -->
        <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-100">
            <div class="flex flex-wrap items-center gap-3">
                <button type="button" @click="saveConfig()" :disabled="configSaving"
                        class="px-6 py-2.5 rounded-2xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold uppercase tracking-wider transition-all shadow-sm disabled:opacity-50 flex items-center gap-2 cursor-pointer">
                    <span x-show="configSaving" class="inline-flex items-center justify-center" aria-hidden="true" x-html="renderUniversalLoader('xs', true)"></span>
                    <span x-text="t('config.save', 'Salvar Configurações')"></span>
                    <span x-show="configSaving" class="sr-only" role="status" aria-live="polite" x-text="t('config.save', 'Salvar Configurações')"></span>
                </button>
                <button type="button" @click="testConnection()" :disabled="testingConn"
                        class="px-5 py-2.5 rounded-2xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold uppercase tracking-wider transition-all disabled:opacity-50 flex items-center gap-2 cursor-pointer">
                    <span x-show="testingConn" class="inline-flex items-center justify-center" aria-hidden="true" x-html="renderUniversalLoader('xs')"></span>
                    <span x-text="t('config.test_conn', 'Testar Conexão')"></span>
                    <span x-show="testingConn" class="sr-only" role="status" aria-live="polite" x-text="t('config.test_conn', 'Testar Conexão')"></span>
                </button>
            </div>
            <span x-show="configSavedMessage" role="status" aria-live="polite" class="text-xs font-bold" :class="configSavedError ? 'text-rose-600' : 'text-emerald-600'" x-text="configSavedMessage"></span>
        </div>

        <!-- Optional Official Monday MCP Card -->
        <div class="p-5 rounded-3xl border border-indigo-100 bg-indigo-50/40 flex flex-wrap items-center justify-between gap-4">
            <div class="space-y-1 max-w-2xl">
                <div class="flex items-center gap-2">
                    <svg class="w-4 h-4 text-indigo-600 shrink-0" aria-hidden="true"><use href="assets/icons/icons.svg#link-2"></use></svg>
                    <p class="text-xs font-black text-slate-800 uppercase tracking-wider" x-text="t('config.mcp_title', 'MCP Oficial da Monday.com (Opcional)')"></p>
                    <span x-show="configMeta.mcp_registered" class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-black uppercase" x-text="t('config.mcp_active', 'Ativo')"></span>
                </div>
                <p class="text-xs text-slate-600" x-text="t('config.mcp_desc', 'Registra o servidor MCP remoto oficial (https://mcp.monday.com/mcp) nos provedores de IA do NEXUS para consultas diretas em linguagem natural.')"></p>
            </div>
            <button type="button" @click="registerMcp(!configMeta.mcp_registered)" :disabled="registeringMcp"
                    class="px-5 py-2.5 rounded-2xl text-xs font-bold uppercase tracking-wider transition-all disabled:opacity-50 flex items-center gap-2 cursor-pointer"
                    :class="configMeta.mcp_registered ? 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-50' : 'bg-indigo-600 hover:bg-indigo-700 text-white shadow-sm'">
                <span x-show="registeringMcp" class="inline-flex items-center justify-center" aria-hidden="true" x-html="renderUniversalLoader('xs', !configMeta.mcp_registered)"></span>
                <span x-text="configMeta.mcp_registered ? t('config.mcp_disable', 'Desativar MCP') : t('config.mcp_enable', 'Ativar MCP Oficial')"></span>
                <span x-show="registeringMcp" class="sr-only" role="status" aria-live="polite" x-text="t('config.mcp_title', 'MCP Oficial da Monday.com')"></span>
            </button>
        </div>
    </div>
</div>
