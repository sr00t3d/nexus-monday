<?php defined('NX_LOADED') || die('Acesso direto não permitido.'); ?>
<div x-show="activeTab === 'boards'" class="space-y-6" x-cloak>
    <!-- Controls & Create Item -->
    <div class="bg-white rounded-[2.5rem] border border-slate-100 p-6 shadow-sm space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="flex flex-wrap items-center gap-3">
                <select x-model="selectedBoardId" @change="onBoardChange()"
                        class="bg-slate-50 border border-slate-200 rounded-2xl px-4 py-2.5 text-xs font-bold text-slate-700 outline-none focus:ring-2 focus:ring-blue-500/20 min-w-[220px]">
                    <option value="" x-text="t('boards.select_board', 'Selecione um Board...')"></option>
                    <template x-for="b in boards" :key="b.id">
                        <option :value="b.id" x-text="b.name + ' (#' + b.id + ')' + (b.items_count != null ? ' · ' + b.items_count : '')"></option>
                    </template>
                </select>

                <button type="button" @click="loadBoards()" :disabled="loadingBoards || !hasAuth"
                        class="px-4 py-2.5 rounded-2xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold uppercase tracking-wider transition-all flex items-center gap-2 disabled:opacity-50 cursor-pointer">
                    <span x-show="loadingBoards" class="inline-flex items-center justify-center" aria-hidden="true" x-html="renderUniversalLoader('xs')"></span>
                    <svg x-show="!loadingBoards" class="w-4 h-4" aria-hidden="true"><use href="assets/icons/icons.svg#refresh-cw"></use></svg>
                    <span x-text="t('boards.refresh_boards', 'Carregar Boards')"></span>
                    <span x-show="loadingBoards" class="sr-only" role="status" aria-live="polite" x-text="t('boards.refresh_boards', 'Carregar Boards')"></span>
                </button>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                <select x-model="groupFilter"
                        class="bg-slate-50 border border-slate-200 rounded-2xl px-3.5 py-2.5 text-xs font-bold text-slate-700 outline-none focus:ring-2 focus:ring-blue-500/20">
                    <option value="" x-text="t('boards.all_groups', 'Todos os grupos')"></option>
                    <template x-for="grp in uniqueGroups()" :key="grp">
                        <option :value="grp" x-text="grp"></option>
                    </template>
                </select>

                <select x-model="statusFilter"
                        class="bg-slate-50 border border-slate-200 rounded-2xl px-3.5 py-2.5 text-xs font-bold text-slate-700 outline-none focus:ring-2 focus:ring-blue-500/20">
                    <option value="" x-text="t('boards.all_statuses', 'Todos os status')"></option>
                    <template x-for="st in uniqueStatuses()" :key="st">
                        <option :value="st" x-text="st"></option>
                    </template>
                </select>

                <div class="relative">
                    <svg class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true"><use href="assets/icons/icons.svg#search"></use></svg>
                    <input type="text" x-model="searchQuery" :placeholder="t('boards.search_ph', 'Filtrar itens...')"
                           class="bg-slate-50 border border-slate-200 rounded-2xl pl-10 pr-4 py-2.5 text-xs font-semibold text-slate-700 outline-none focus:ring-2 focus:ring-blue-500/20 w-56">
                </div>

                <select x-model="targetProject"
                        class="bg-blue-50 border border-blue-200 rounded-2xl px-3.5 py-2.5 text-xs font-bold text-blue-700 outline-none focus:ring-2 focus:ring-blue-500/20"
                        :title="t('boards.target_project_title', 'Projeto de destino no NEXUS ao importar')">
                    <option value="" x-text="t('boards.target_project_auto', 'Projeto: Automático (Config)')"></option>
                    <template x-for="proj in nexusProjects" :key="proj">
                        <option :value="proj" x-text="proj"></option>
                    </template>
                </select>

                <button type="button" @click="importFiltered()" :disabled="importingBatch || !selectedBoardId || filteredItems().length === 0"
                        class="inline-flex items-center gap-2 px-4 py-2.5 rounded-2xl bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold uppercase tracking-wider transition-all disabled:opacity-50 cursor-pointer">
                    <span x-show="importingBatch" class="inline-flex items-center justify-center" aria-hidden="true" x-html="renderUniversalLoader('xs', true)"></span>
                    <svg x-show="!importingBatch" class="w-3.5 h-3.5" aria-hidden="true"><use href="assets/icons/icons.svg#layers"></use></svg>
                    <span x-text="t('boards.import_filtered_btn', 'Importar Filtrados')"></span>
                    <span x-show="importingBatch" class="sr-only" role="status" aria-live="polite" x-text="t('boards.import_filtered_btn', 'Importar Filtrados')"></span>
                </button>

                <button type="button" @click="openAiModal('board')" :disabled="!selectedBoardId || filteredItems().length === 0"
                        class="inline-flex items-center gap-2 px-4 py-2.5 rounded-2xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold uppercase tracking-wider transition-all disabled:opacity-50 cursor-pointer">
                    <svg class="w-3.5 h-3.5" aria-hidden="true"><use href="assets/icons/icons.svg#sparkles"></use></svg>
                    <span x-text="t('boards.ai_board_btn', 'Analisar IA')"></span>
                </button>
            </div>
        </div>

        <!-- Quick Create Item -->
        <div x-show="selectedBoardId && !configForm.read_only" class="pt-4 border-t border-slate-100 flex flex-wrap items-center gap-3">
            <input type="text" x-model="newItemName" @keydown.enter="createItem()"
                   :placeholder="t('boards.new_item_ph', 'Nome do novo item no Monday.com...')"
                   class="flex-1 min-w-[220px] bg-slate-50 border border-slate-200 rounded-2xl px-4 py-2.5 text-xs font-semibold text-slate-700 outline-none focus:ring-2 focus:ring-blue-500/20">
            <button type="button" @click="createItem()" :disabled="creatingItem || !newItemName.trim()"
                    class="px-5 py-2.5 rounded-2xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold uppercase tracking-wider transition-all disabled:opacity-50 flex items-center gap-2 cursor-pointer">
                <span x-show="creatingItem" class="inline-flex items-center justify-center" aria-hidden="true" x-html="renderUniversalLoader('xs', true)"></span>
                <svg x-show="!creatingItem" class="w-4 h-4" aria-hidden="true"><use href="assets/icons/icons.svg#plus-circle"></use></svg>
                <span x-text="t('boards.create_item', 'Criar Item')"></span>
                <span x-show="creatingItem" class="sr-only" role="status" aria-live="polite" x-text="t('boards.create_item', 'Criar Item')"></span>
            </button>
        </div>
    </div>

    <!-- Items Table -->
    <div class="bg-white rounded-[2.5rem] border border-slate-100 shadow-sm overflow-hidden">
        <div x-show="loadingItems" role="status" aria-live="polite" class="py-16 flex flex-col items-center justify-center gap-3 text-slate-500">
            <div class="flex items-center justify-center" aria-hidden="true" x-html="renderUniversalLoader('md')"></div>
            <p class="text-xs font-bold uppercase tracking-wider" x-text="t('boards.loading_items', 'Consultando itens no Monday.com...')"></p>
        </div>

        <div x-show="!loadingItems && !hasAuth" class="py-16 text-center space-y-3 px-6">
            <svg class="w-12 h-12 text-slate-300 mx-auto"><use href="assets/icons/icons.svg#key"></use></svg>
            <p class="text-sm font-bold text-slate-700" x-text="t('boards.need_config_title', 'Configure seu Token ou OAuth do Monday.com')"></p>
            <p class="text-xs text-slate-500" x-text="t('boards.need_config_desc', 'Suporta planos Free, Standard, Pro e Enterprise.')"></p>
            <button type="button" @click="activeTab = 'config'"
                    class="px-5 py-2.5 rounded-2xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold uppercase tracking-wider transition-all cursor-pointer"
                    x-text="t('header.configure', 'Configurar')"></button>
        </div>

        <div x-show="!loadingItems && hasAuth && filteredItems().length === 0" class="py-16 text-center space-y-2 px-6">
            <svg class="w-12 h-12 text-slate-300 mx-auto"><use href="assets/icons/icons.svg#inbox"></use></svg>
            <p class="text-sm font-bold text-slate-700" x-text="t('boards.empty_title', 'Nenhum item encontrado')"></p>
            <p class="text-xs text-slate-500" x-text="t('boards.empty_desc', 'Selecione um board acima ou ajuste o filtro de busca.')"></p>
        </div>

        <div x-show="!loadingItems && hasAuth && filteredItems().length > 0" class="overflow-x-auto">
            <table class="w-full min-w-[780px] table-auto">
                <thead class="bg-slate-50/70 border-b border-slate-100">
                    <tr>
                        <th class="px-5 py-4 text-left text-xs font-bold text-slate-400 uppercase tracking-wider" x-text="t('boards.col_item', 'Item / Grupo')"></th>
                        <th class="px-4 py-4 text-center text-xs font-bold text-slate-400 uppercase tracking-wider" x-text="t('boards.col_status', 'Status Monday')"></th>
                        <th class="px-4 py-4 text-center text-xs font-bold text-slate-400 uppercase tracking-wider" x-text="t('boards.col_nexus', 'Vínculo NEXUS')"></th>
                        <th class="px-5 py-4 text-right text-xs font-bold text-slate-400 uppercase tracking-wider" x-text="t('boards.col_action', 'Ação')"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <template x-for="item in filteredItems()" :key="item.id">
                        <tr class="hover:bg-slate-50/50 transition-all">
                            <td class="px-5 py-4">
                                <p class="text-xs font-bold text-slate-800" x-text="item.name"></p>
                                <p class="text-[11px] font-mono text-slate-400 mt-0.5" x-text="'#' + item.id + (item.group?.title ? ' · ' + item.group.title : '')"></p>
                            </td>
                            <td class="px-4 py-4 text-center">
                                <template x-if="!configForm.read_only">
                                    <select :value="itemStatusText(item)"
                                            @change="updateItemStatus(item, $event.target.value)"
                                            :disabled="item._updatingStatus"
                                            class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200/70 text-slate-700 text-xs font-bold outline-none cursor-pointer disabled:opacity-50">
                                        <option value="" x-show="!itemStatusText(item)">—</option>
                                        <template x-if="itemStatusText(item) && !['Working on it','Done','Stuck'].includes(itemStatusText(item))">
                                            <option :value="itemStatusText(item)" x-text="itemStatusText(item)"></option>
                                        </template>
                                        <option value="Working on it">Working on it</option>
                                        <option value="Done">Done</option>
                                        <option value="Stuck">Stuck</option>
                                    </select>
                                </template>
                                <template x-if="configForm.read_only">
                                    <span class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 text-xs font-bold" x-text="itemStatusText(item) || '—'"></span>
                                </template>
                            </td>
                            <td class="px-4 py-4 text-center">
                                <template x-if="item.nx_link?.task_id">
                                    <a :href="'?view=' + encodeURIComponent(item.nx_link.task_id)"
                                       @click.prevent="window.openTaskModal && window.openTaskModal(item.nx_link.task_id)"
                                       class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg bg-blue-50 text-blue-700 border border-blue-100 hover:bg-blue-100 text-xs font-bold uppercase tracking-wider transition-colors cursor-pointer">
                                        <svg class="w-3.5 h-3.5"><use href="assets/icons/icons.svg#eye"></use></svg>
                                        <span x-text="'#' + item.nx_link.task_id"></span>
                                    </a>
                                </template>
                                <template x-if="!item.nx_link?.task_id">
                                    <span class="text-xs font-bold text-slate-300 uppercase" x-text="t('boards.not_linked', 'Não vinculado')"></span>
                                </template>
                            </td>
                            <td class="px-5 py-4 text-right">
                                <div class="inline-flex items-center justify-end gap-2">
                                    <button type="button" @click="openAiModal('item', item)"
                                            class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-100 text-xs font-bold uppercase tracking-wider transition-all cursor-pointer"
                                            :title="t('boards.ai_item_btn', 'Analisar IA')">
                                        <svg class="w-3.5 h-3.5" aria-hidden="true"><use href="assets/icons/icons.svg#sparkles"></use></svg>
                                        <span x-text="t('boards.ai_short', 'IA')"></span>
                                    </button>
                                    <button type="button" @click="importItem(item)" :disabled="item._importing"
                                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold uppercase tracking-wider transition-all disabled:opacity-50 cursor-pointer">
                                        <span x-show="item._importing" class="inline-flex items-center justify-center" aria-hidden="true" x-html="renderUniversalLoader('xs', true)"></span>
                                        <svg x-show="!item._importing" class="w-3.5 h-3.5" aria-hidden="true"><use href="assets/icons/icons.svg#plus-circle"></use></svg>
                                        <span x-text="item.nx_link?.task_id ? t('boards.resync_btn', 'Atualizar Task') : t('boards.import_btn', 'Importar para NEXUS')"></span>
                                        <span x-show="item._importing" class="sr-only" role="status" aria-live="polite" x-text="t('boards.import_btn', 'Importar para NEXUS')"></span>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <div x-show="!loadingItems && hasAuth && nextCursor" class="p-4 border-t border-slate-100 bg-slate-50/50 flex justify-center">
            <button type="button" @click="loadItems(true)" :disabled="loadingMore"
                    class="inline-flex items-center gap-2 px-5 py-2.5 rounded-2xl bg-white border border-slate-200 hover:bg-slate-100 text-xs font-bold text-slate-700 uppercase tracking-wider transition-all disabled:opacity-50 cursor-pointer">
                <span x-show="loadingMore" class="inline-flex items-center justify-center" aria-hidden="true" x-html="renderUniversalLoader('xs')"></span>
                <span x-text="t('boards.load_more', 'Carregar mais itens')"></span>
                <span x-show="loadingMore" class="sr-only" role="status" aria-live="polite" x-text="t('boards.load_more', 'Carregar mais itens')"></span>
            </button>
        </div>
    </div>
</div>
