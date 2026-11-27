<?php defined('NX_LOADED') || die('Acesso direto não permitido.'); ?>
<div x-show="activeTab === 'sync'" class="space-y-6" x-cloak>
    <!-- Push NEXUS Task to Monday -->
    <div class="bg-white rounded-[2.5rem] border border-slate-100 p-6 shadow-sm space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-100 pb-4">
            <div>
                <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider" x-text="t('sync.push_title', 'Enviar Tarefa do NEXUS para Monday.com')"></h3>
                <p class="text-xs text-slate-500 mt-0.5" x-text="t('sync.push_desc', 'Cria ou atualiza um item no Monday.com a partir de um Task ID do NEXUS.')"></p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <input type="text" x-model="pushTaskId" :placeholder="t('sync.task_id_ph', 'Ex: task_6b08...')"
                   class="flex-1 min-w-[220px] bg-slate-50 border border-slate-200 rounded-2xl px-4 py-2.5 text-xs font-mono text-slate-700 outline-none focus:ring-2 focus:ring-blue-500/20">
            <button type="button" @click="pushTask()" :disabled="pushing || !pushTaskId.trim() || configForm.read_only"
                    class="px-5 py-2.5 rounded-2xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold uppercase tracking-wider transition-all disabled:opacity-50 flex items-center gap-2 cursor-pointer">
                <span x-show="pushing" class="inline-flex items-center justify-center" aria-hidden="true" x-html="renderUniversalLoader('xs', true)"></span>
                <svg x-show="!pushing" class="w-4 h-4" aria-hidden="true"><use href="assets/icons/icons.svg#send"></use></svg>
                <span x-text="t('sync.push_btn', 'Enviar para Monday')"></span>
                <span x-show="pushing" class="sr-only" role="status" aria-live="polite" x-text="t('sync.push_btn', 'Enviar para Monday')"></span>
            </button>
        </div>

        <!-- Webhook URL Box -->
        <div class="p-4 rounded-2xl bg-slate-50 border border-slate-100 flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0 flex-1">
                <p class="text-xs font-bold text-slate-700 uppercase tracking-wider" x-text="t('sync.webhook_label', 'URL do Webhook Bidirecional (Monday → NEXUS)')"></p>
                <p class="text-xs font-mono text-slate-500 truncate mt-1" x-text="webhookUrl"></p>
            </div>
            <button type="button" @click="copyText(webhookUrl)"
                    class="px-4 py-2 rounded-xl bg-white border border-slate-200 hover:bg-slate-100 text-xs font-bold text-slate-700 transition-all cursor-pointer"
                    x-text="t('common.copy', 'Copiar')"></button>
        </div>
    </div>

    <!-- Active Links Table -->
    <div class="bg-white rounded-[2.5rem] border border-slate-100 shadow-sm overflow-hidden">
        <div class="p-6 border-b border-slate-100 bg-slate-50/50 flex items-center justify-between">
            <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider" x-text="t('sync.links_title', 'Vínculos Ativos (NEXUS ↔ Monday)')"></h3>
            <span class="text-xs font-mono font-bold text-slate-500" x-text="links.length + ' ' + t('sync.links_count', 'vínculo(s)')"></span>
        </div>

        <div x-show="links.length === 0" class="py-12 text-center space-y-2">
            <svg class="w-10 h-10 text-slate-300 mx-auto"><use href="assets/icons/icons.svg#link-2"></use></svg>
            <p class="text-xs font-bold text-slate-500" x-text="t('sync.links_empty', 'Nenhum item sincronizado ainda.')"></p>
        </div>

        <div x-show="links.length > 0" class="overflow-x-auto">
            <table class="w-full min-w-[700px] table-auto">
                <thead class="bg-slate-50/70 border-b border-slate-100">
                    <tr>
                        <th class="px-5 py-3.5 text-left text-xs font-bold text-slate-400 uppercase tracking-wider" x-text="t('sync.col_item', 'Item Monday')"></th>
                        <th class="px-4 py-3.5 text-center text-xs font-bold text-slate-400 uppercase tracking-wider" x-text="t('sync.col_task', 'Task NEXUS')"></th>
                        <th class="px-4 py-3.5 text-center text-xs font-bold text-slate-400 uppercase tracking-wider" x-text="t('sync.col_status', 'Último Status')"></th>
                        <th class="px-4 py-3.5 text-center text-xs font-bold text-slate-400 uppercase tracking-wider" x-text="t('sync.col_source', 'Origem')"></th>
                        <th class="px-5 py-3.5 text-right text-xs font-bold text-slate-400 uppercase tracking-wider" x-text="t('boards.col_action', 'Ação')"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <template x-for="lnk in links" :key="lnk.item_id">
                        <tr class="hover:bg-slate-50/50 transition-all">
                            <td class="px-5 py-3.5">
                                <p class="text-xs font-bold text-slate-800" x-text="lnk.item_name || ('#' + lnk.item_id)"></p>
                                <p class="text-[11px] font-mono text-slate-400" x-text="'Item #' + lnk.item_id + (lnk.board_id ? ' · Board #' + lnk.board_id : '')"></p>
                            </td>
                            <td class="px-4 py-3.5 text-center">
                                <a :href="'?view=' + encodeURIComponent(lnk.task_id)"
                                   @click.prevent="window.openTaskModal && window.openTaskModal(lnk.task_id)"
                                   class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg bg-blue-50 text-blue-700 border border-blue-100 hover:bg-blue-100 text-xs font-bold uppercase cursor-pointer">
                                    <svg class="w-3.5 h-3.5"><use href="assets/icons/icons.svg#eye"></use></svg>
                                    <span x-text="'#' + lnk.task_id"></span>
                                </a>
                            </td>
                            <td class="px-4 py-3.5 text-center">
                                <span class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 text-xs font-bold uppercase" x-text="lnk.last_status || 'pending'"></span>
                            </td>
                            <td class="px-4 py-3.5 text-center text-xs font-mono text-slate-500" x-text="lnk.last_source || '—'"></td>
                            <td class="px-5 py-3.5 text-right">
                                <div class="inline-flex items-center justify-end gap-2">
                                    <button type="button" @click="syncLink(lnk)" :disabled="lnk._syncing"
                                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-blue-50 hover:bg-blue-100 text-blue-700 text-xs font-bold transition-all disabled:opacity-50 cursor-pointer">
                                        <span x-show="lnk._syncing" class="inline-flex items-center justify-center" aria-hidden="true" x-html="renderUniversalLoader('xs')"></span>
                                        <svg x-show="!lnk._syncing" class="w-3.5 h-3.5" aria-hidden="true"><use href="assets/icons/icons.svg#refresh-cw"></use></svg>
                                        <span x-text="t('boards.resync_btn', 'Atualizar Task')"></span>
                                        <span x-show="lnk._syncing" class="sr-only" role="status" aria-live="polite" x-text="t('boards.resync_btn', 'Atualizar Task')"></span>
                                    </button>
                                    <button type="button" @click="unlinkItem(lnk.item_id)"
                                            class="px-3 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-600 text-xs font-bold transition-all cursor-pointer"
                                            x-text="t('sync.unlink', 'Desvincular')"></button>
                                </div>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Link Existing Item <-> Task -->
    <div class="bg-white rounded-[2.5rem] border border-slate-100 p-6 shadow-sm space-y-4">
        <div>
            <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider" x-text="t('sync.link_existing_title', 'Vincular Item Monday a Task Existente')"></h3>
            <p class="text-xs text-slate-500 mt-0.5" x-text="t('sync.link_existing_desc', 'Associa manualmente um Item ID do Monday.com a uma tarefa já existente no NEXUS sem duplicar.')"></p>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <input type="text" x-model="linkItemId" :placeholder="t('sync.item_id_ph', 'Monday Item ID (Ex: 13630438910)')"
                   class="w-56 bg-slate-50 border border-slate-200 rounded-2xl px-4 py-2.5 text-xs font-mono text-slate-700 outline-none focus:ring-2 focus:ring-blue-500/20">
            <input type="text" x-model="linkTaskId" :placeholder="t('sync.task_id_ph', 'Ex: task_6b08...')"
                   class="flex-1 min-w-[200px] bg-slate-50 border border-slate-200 rounded-2xl px-4 py-2.5 text-xs font-mono text-slate-700 outline-none focus:ring-2 focus:ring-blue-500/20">
            <button type="button" @click="linkExisting()" :disabled="linkingExisting || !linkItemId.trim() || !linkTaskId.trim()"
                    class="px-5 py-2.5 rounded-2xl bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold uppercase tracking-wider transition-all disabled:opacity-50 flex items-center gap-2 cursor-pointer">
                <span x-show="linkingExisting" class="inline-flex items-center justify-center" aria-hidden="true" x-html="renderUniversalLoader('xs', true)"></span>
                <span x-text="t('sync.link_btn', 'Vincular')"></span>
                <span x-show="linkingExisting" class="sr-only" role="status" aria-live="polite" x-text="t('sync.link_btn', 'Vincular')"></span>
            </button>
        </div>
    </div>

    <!-- Sync & Webhook Logs -->
    <div class="bg-white rounded-[2.5rem] border border-slate-100 shadow-sm overflow-hidden">
        <div class="p-6 border-b border-slate-100 bg-slate-50/50 flex items-center justify-between">
            <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider" x-text="t('sync.logs_title', 'Log Recente de Sync & Webhooks')"></h3>
            <button type="button" @click="loadLogs()"
                    class="px-3.5 py-1.5 rounded-xl bg-white border border-slate-200 hover:bg-slate-100 text-xs font-bold text-slate-700 cursor-pointer"
                    x-text="t('sync.refresh_logs', 'Atualizar Logs')"></button>
        </div>
        <div x-show="syncLogs.length === 0" class="py-10 text-center text-xs text-slate-400" x-text="t('sync.logs_empty', 'Nenhum evento registrado ainda.')"></div>
        <div x-show="syncLogs.length > 0" class="divide-y divide-slate-100 max-h-72 overflow-y-auto">
            <template x-for="(lg, idx) in syncLogs" :key="idx">
                <div class="px-6 py-3 flex flex-wrap items-center justify-between gap-2 text-xs">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 font-mono text-[11px] font-bold" x-text="lg.event"></span>
                        <span class="text-slate-700 font-medium truncate" x-text="lg.detail"></span>
                    </div>
                    <span class="text-[11px] font-mono text-slate-400 shrink-0" x-text="lg.at"></span>
                </div>
            </template>
        </div>
    </div>
</div>
