<template x-teleport="body">
    <div x-show="aiModal" x-cloak
         class="fixed inset-0 z-[210] flex items-center justify-center p-4 sm:p-6 bg-slate-900/50 backdrop-blur-sm"
         @keydown.escape.window="if (aiModal) aiModal = false">
        <div class="fixed inset-0" @click="aiModal = false"></div>

        <div class="relative z-10 w-full max-w-4xl max-h-[88vh] flex flex-col bg-white rounded-[2.5rem] border border-slate-100 shadow-2xl overflow-hidden"
             @click.stop>
            <!-- Header -->
            <div class="px-6 sm:px-8 py-5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-4 bg-white">
                <div class="flex items-center gap-3.5 min-w-0">
                    <div class="w-11 h-11 rounded-2xl bg-indigo-50 border border-indigo-100 flex items-center justify-center text-indigo-600 shrink-0">
                        <svg class="w-5 h-5" aria-hidden="true"><use href="assets/icons/icons.svg#sparkles"></use></svg>
                    </div>
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="text-base font-black text-slate-800 tracking-tight truncate" x-text="t('ai.modal_title', 'Triagem e Análise IA — Monday.com')"></h3>
                            <span x-show="aiMetaLabel()"
                                  class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider"
                                  :class="(aiIsFallback || aiConsentDisabled) ? 'bg-amber-50 text-amber-700 border border-amber-200' : 'bg-indigo-50 text-indigo-700 border border-indigo-200'"
                                  x-text="aiMetaLabel()"></span>
                        </div>
                        <p class="text-xs font-semibold text-slate-400 truncate"
                           x-text="aiScope === 'item' && aiTargetItem ? (aiTargetItem.name || ('#' + aiTargetItem.id)) : (selectedBoardName() || t('ai.board_scope', 'Board selecionado'))"></p>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <!-- Preview / Raw Toggle -->
                    <div class="inline-flex items-center bg-slate-100 p-1 rounded-2xl">
                        <button type="button" @click="aiViewMode = 'preview'"
                                :class="aiViewMode === 'preview' ? 'bg-white text-slate-800 shadow-sm' : 'text-slate-500 hover:text-slate-700'"
                                class="px-3 py-1.5 rounded-xl text-[11px] font-extrabold uppercase tracking-wider transition-all"
                                x-text="t('ai.view_preview', 'Preview')"></button>
                        <button type="button" @click="aiViewMode = 'raw'"
                                :class="aiViewMode === 'raw' ? 'bg-white text-slate-800 shadow-sm' : 'text-slate-500 hover:text-slate-700'"
                                class="px-3 py-1.5 rounded-xl text-[11px] font-extrabold uppercase tracking-wider transition-all"
                                x-text="t('ai.view_raw', 'Markdown')"></button>
                    </div>

                    <button type="button" @click="aiModal = false"
                            class="w-10 h-10 rounded-2xl bg-slate-50 hover:bg-slate-100 text-slate-500 hover:text-slate-800 flex items-center justify-center transition-colors"
                            :aria-label="t('common.close', 'Fechar')">
                        <svg class="w-4 h-4" aria-hidden="true"><use href="assets/icons/icons.svg#x"></use></svg>
                    </button>
                </div>
            </div>

            <!-- Fallback / Consent Banner -->
            <div x-show="!aiLoading && (aiIsFallback || aiConsentDisabled)"
                 class="px-6 sm:px-8 py-3 bg-amber-50 border-b border-amber-100 flex items-center gap-2.5 text-xs font-bold text-amber-800">
                <svg class="w-4 h-4 text-amber-600 shrink-0" aria-hidden="true"><use href="assets/icons/icons.svg#alert-triangle"></use></svg>
                <span x-text="aiConsentDisabled ? t('ai.consent_banner', 'Consentimento de IA desativado para este plugin. Exibindo triagem determinística local.') : t('ai.fallback_banner', 'Motor de IA indisponível no momento. Exibindo resumo determinístico local.')"></span>
            </div>

            <!-- Body -->
            <div class="flex-1 overflow-y-auto px-6 sm:px-8 py-6 bg-white">
                <!-- Loading State -->
                <div x-show="aiLoading" class="py-16 flex flex-col items-center justify-center gap-4 text-center">
                    <span class="inline-flex items-center justify-center text-indigo-600" aria-hidden="true" x-html="renderUniversalLoader('md')"></span>
                    <p role="status" aria-live="polite" class="text-xs font-bold text-slate-500 uppercase tracking-wider"
                       x-text="t('ai.analyzing', 'Analisando itens e gargalos do board...')"></p>
                </div>

                <!-- Preview Mode -->
                <div x-show="!aiLoading && aiViewMode === 'preview'"
                     class="md-body max-w-none text-sm text-slate-700 leading-relaxed"
                     x-html="renderAiMarkdown()"></div>

                <!-- Raw Markdown Mode -->
                <pre x-show="!aiLoading && aiViewMode === 'raw'"
                     class="bg-slate-50 border border-slate-200 rounded-2xl p-5 text-xs font-mono text-slate-700 whitespace-pre-wrap break-words leading-relaxed"
                     x-text="aiText"></pre>
            </div>

            <!-- Footer Actions -->
            <div class="px-6 sm:px-8 py-4 border-t border-slate-100 bg-slate-50/70 flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" @click="copyAiInsights()" :disabled="aiLoading || !aiText"
                            class="inline-flex items-center gap-2 px-4 py-2.5 rounded-2xl bg-white border border-slate-200 hover:bg-slate-50 text-xs font-extrabold text-slate-700 transition-all disabled:opacity-50">
                        <svg class="w-3.5 h-3.5" aria-hidden="true"><use href="assets/icons/icons.svg#copy"></use></svg>
                        <span x-text="aiCopied ? t('common.copied', 'Copiado!') : t('ai.copy_md', 'Copiar MD')"></span>
                    </button>

                    <button type="button" @click="exportAiInsightsMd()" :disabled="aiLoading || !aiText"
                            class="inline-flex items-center gap-2 px-4 py-2.5 rounded-2xl bg-white border border-slate-200 hover:bg-slate-50 text-xs font-extrabold text-slate-700 transition-all disabled:opacity-50">
                        <svg class="w-3.5 h-3.5" aria-hidden="true"><use href="assets/icons/icons.svg#download"></use></svg>
                        <span x-text="t('ai.export_md', 'Exportar .MD')"></span>
                    </button>

                    <button type="button" @click="exportAiInsightsPdf()" :disabled="aiLoading || !aiText"
                            class="inline-flex items-center gap-2 px-4 py-2.5 rounded-2xl bg-white border border-slate-200 hover:bg-slate-50 text-xs font-extrabold text-slate-700 transition-all disabled:opacity-50">
                        <svg class="w-3.5 h-3.5" aria-hidden="true"><use href="assets/icons/icons.svg#file-text"></use></svg>
                        <span x-text="t('ai.export_pdf', 'Exportar PDF')"></span>
                    </button>
                </div>

                <div class="flex items-center gap-2">
                    <button type="button" @click="runAiAnalysis()" :disabled="aiLoading"
                            class="inline-flex items-center gap-2 px-4 py-2.5 rounded-2xl bg-indigo-600 hover:bg-indigo-700 text-xs font-extrabold text-white shadow-sm transition-all disabled:opacity-50">
                        <svg class="w-3.5 h-3.5" aria-hidden="true"><use href="assets/icons/icons.svg#refresh-cw"></use></svg>
                        <span x-text="t('ai.regenerate', 'Regerar Análise')"></span>
                    </button>

                    <button type="button" @click="aiModal = false"
                            class="px-4 py-2.5 rounded-2xl bg-slate-200/80 hover:bg-slate-200 text-xs font-extrabold text-slate-700 transition-all"
                            x-text="t('common.close', 'Fechar')"></button>
                </div>
            </div>
        </div>
    </div>
</template>
