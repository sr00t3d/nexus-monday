<?php

declare(strict_types=1);

defined('NX_LOADED') || die('Acesso direto não permitido.');

$mondayNonce = htmlspecialchars($csp_nonce ?? ($GLOBALS['csp_nonce'] ?? ''), ENT_QUOTES, 'UTF-8');
$mondayDict = function_exists('nx_load_dictionary') ? nx_load_dictionary('monday') : [];
?>
<script nonce="<?= $mondayNonce ?>">
if (window.nexusRegisterPluginI18n) {
    window.nexusRegisterPluginI18n('monday', <?= json_encode($mondayDict) ?>);
}
</script>
<div x-data="mondayApp()" x-init="init()"
     @nx:lang-change.window="langRev++"
     @nexus:loading-style-change.window="loadingStyleRev++"
     class="animate-fade-in space-y-8 pb-20">

    <!-- Plugin Header -->
    <div class="bg-white rounded-[2.5rem] border border-slate-100 p-6 shadow-sm flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-4">
            <div class="w-12 h-12 rounded-2xl bg-slate-50 border border-slate-100 flex items-center justify-center shrink-0 p-2">
                <img src="plugins/monday/icon.svg?v=2" alt="Monday.com" class="w-8 h-8 object-contain">
            </div>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-xl font-bold text-slate-800 tracking-tight" x-text="t('header.title', 'Monday.com')">Monday.com</h2>
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold uppercase tracking-wider border"
                          :class="hasAuth ? 'bg-emerald-50 text-emerald-700 border-emerald-100' : 'bg-amber-50 text-amber-700 border-amber-200'"
                          x-text="hasAuth ? (t('header.connected', 'Conectado') + ' · ' + (configForm.plan || 'free').toUpperCase()) : t('header.not_configured', 'Não configurado')"></span>
                    <template x-if="!hasAuth">
                        <button type="button" @click="activeTab = 'config'" class="text-xs font-bold text-blue-600 hover:underline" x-text="t('header.configure', 'Configurar')"></button>
                    </template>
                </div>
                <p class="text-xs text-slate-500 mt-0.5" x-text="t('header.subtitle', 'Boards, Itens e Sincronização Bidirecional GraphQL · Free, Standard, Pro & Enterprise')"></p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <div class="px-3.5 py-2 rounded-2xl bg-slate-50 border border-slate-100 text-xs font-mono text-slate-600">
                <span x-text="t('header.quota', 'Cota diária:')"></span>
                <strong class="text-slate-800" x-text="(quota.used || 0) + ' / ' + (quota.limit || 200)"></strong>
            </div>
            <button type="button" @click="syncAll()" :disabled="syncing || !hasAuth"
                    class="px-5 py-2.5 rounded-2xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold uppercase tracking-wider transition-all shadow-sm disabled:opacity-50 flex items-center gap-2 cursor-pointer">
                <span x-show="syncing" class="inline-flex items-center justify-center" aria-hidden="true" x-html="renderUniversalLoader('xs', true)"></span>
                <svg x-show="!syncing" class="w-4 h-4" aria-hidden="true"><use href="assets/icons/icons.svg#refresh-cw"></use></svg>
                <span role="status" aria-live="polite" x-text="syncing ? t('sync.syncing', 'Sincronizando...') : t('sync.sync_now', 'Sincronizar Agora')"></span>
            </button>
        </div>
    </div>

    <!-- Navigation Toolbar -->
    <div class="bg-white/90 backdrop-blur-xl border border-white rounded-[2.5rem] p-3 flex flex-wrap items-center gap-2 shadow-sm">
        <button type="button" @click="activeTab = 'boards'"
                :class="activeTab === 'boards' ? 'bg-blue-600 text-white shadow-md' : 'text-slate-500 hover:bg-slate-50'"
                class="px-5 py-2.5 rounded-2xl text-xs font-bold uppercase tracking-wider transition-all flex items-center gap-2 cursor-pointer">
            <svg class="w-4 h-4"><use href="assets/icons/icons.svg#layout-grid"></use></svg>
            <span x-text="t('nav.boards', 'Boards & Itens')"></span>
        </button>
        <button type="button" @click="activeTab = 'sync'; loadLinks()"
                :class="activeTab === 'sync' ? 'bg-blue-600 text-white shadow-md' : 'text-slate-500 hover:bg-slate-50'"
                class="px-5 py-2.5 rounded-2xl text-xs font-bold uppercase tracking-wider transition-all flex items-center gap-2 cursor-pointer">
            <svg class="w-4 h-4"><use href="assets/icons/icons.svg#git-pull-request"></use></svg>
            <span x-text="t('nav.sync', 'Sincronização Bidirecional')"></span>
        </button>
        <button type="button" @click="activeTab = 'config'"
                :class="activeTab === 'config' ? 'bg-blue-600 text-white shadow-md' : 'text-slate-500 hover:bg-slate-50'"
                class="px-5 py-2.5 rounded-2xl text-xs font-bold uppercase tracking-wider transition-all flex items-center gap-2 cursor-pointer">
            <svg class="w-4 h-4"><use href="assets/icons/icons.svg#settings"></use></svg>
            <span x-text="t('nav.config', 'Configurações')"></span>
        </button>
    </div>

    <?php include __DIR__ . '/views/subtabs/boards.php'; ?>
    <?php include __DIR__ . '/views/subtabs/sync.php'; ?>
    <?php include __DIR__ . '/views/subtabs/config.php'; ?>
    <?php include __DIR__ . '/views/modals/ai_modal.php'; ?>

    <!-- Floating Toast Notification (DESIGN.md v4.4) -->
    <div x-show="toast.show" x-cloak
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0 translate-y-2"
         x-transition:enter-end="opacity-100 translate-y-0"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100 translate-y-0"
         x-transition:leave-end="opacity-0 translate-y-2"
         class="fixed bottom-6 right-6 z-[140] w-[380px] max-w-[calc(100vw-3rem)] p-4 rounded-2xl shadow-2xl border text-xs font-bold flex items-center gap-3.5 backdrop-blur-xl"
         :class="toast.type === 'error'
           ? 'bg-rose-600/95 border-rose-500 text-white shadow-rose-600/20'
           : 'bg-slate-900/95 border-slate-700 text-white shadow-slate-900/20'">
        <div class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0 border"
             :class="toast.type === 'error'
               ? 'bg-rose-500/25 border-rose-400/40 text-white'
               : 'bg-emerald-500/20 border-emerald-400/30 text-emerald-400'">
            <svg class="w-5 h-5">
                <use :href="toast.type === 'error' ? 'assets/icons/icons.svg#alert-circle' : 'assets/icons/icons.svg#check-circle'"></use>
            </svg>
        </div>
        <span class="flex-1 leading-snug" x-text="toast.message"></span>
    </div>
</div>

<?php include __DIR__ . '/views/script.php'; ?>
