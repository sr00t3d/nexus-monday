<?php defined('NX_LOADED') || die('Acesso direto não permitido.'); ?>
<script nonce="<?= htmlspecialchars($csp_nonce ?? ($GLOBALS['csp_nonce'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
function mondayApp() {
    return {
        langRev: 0,
        loadingStyleRev: 0,
        activeTab: 'boards',
        hasAuth: false,
        boards: [],
        items: [],
        links: [],
        nexusProjects: [],
        syncLogs: [],
        selectedBoardId: '',
        targetProject: '',
        nextCursor: '',
        searchQuery: '',
        groupFilter: '',
        statusFilter: '',
        newItemName: '',
        pushTaskId: '',
        linkItemId: '',
        linkTaskId: '',
        webhookUrl: '',
        oauthRedirect: '',
        oauthAuthUrl: '',
        quota: { plan: 'free', used: 0, limit: 200, remaining: 200 },

        loadingBoards: false,
        loadingItems: false,
        loadingMore: false,
        creatingItem: false,
        importingBatch: false,
        linkingExisting: false,
        syncing: false,
        pushing: false,
        configSaving: false,
        testingConn: false,
        registeringMcp: false,
        configSavedMessage: '',
        configSavedError: false,

        aiModal: false,
        aiLoading: false,
        aiText: '',
        aiViewMode: 'preview',
        aiCopied: false,
        aiIsFallback: false,
        aiConsentDisabled: false,
        aiMeta: null,
        aiScope: 'board',
        aiTargetItem: null,

        configMeta: { has_token: false, masked_token: '', has_oauth_secret: false, has_oauth_token: false, has_webhook_secret: false, mcp_registered: false },
        boardProjectRows: [],
        configForm: {
            plan: 'free',
            auth_mode: 'token',
            api_token: '',
            oauth_client_id: '',
            oauth_client_secret: '',
            webhook_secret: '',
            default_board_id: '',
            default_project: '',
            status_column_id: 'status',
            priority_column_id: 'priority',
            sync_direction: 'bidirectional',
            read_only: false,
            status_map: {
                pending: 'Working on it',
                in_progress: 'Working on it',
                done: 'Done',
                cancelled: 'Stuck'
            }
        },
        toast: { show: false, message: '', type: 'success', timer: null },

        t(key, fallback, params) {
            void this.langRev;
            return window.t ? window.t(key, fallback, params || {}, 'monday') : (fallback || key);
        },

        renderUniversalLoader(size = 'md', onDark = false) {
            void this.loadingStyleRev;
            if (typeof window.nexusLoaderHtml === 'function') {
                const style = typeof window.getNexusLoadingStyle === 'function' ? window.getNexusLoadingStyle() : 'nexus';
                const isNexus = style === 'nexus';
                const sizeMap = {
                    xs: isNexus ? 'w-7 h-3.5' : 'w-4 h-4',
                    sm: isNexus ? 'w-9 h-5' : 'w-5 h-5',
                    md: isNexus ? 'w-32 h-14' : 'w-12 h-12'
                };
                const curCol = typeof window.getNexusLoadingColor === 'function' ? window.getNexusLoadingColor() : 'auto';
                const colorOverride = (onDark && curCol === 'auto') ? '#ffffff' : null;
                return window.nexusLoaderHtml(null, sizeMap[size] || sizeMap.md, colorOverride);
            }
            return '';
        },

        showToast(message, type = 'success') {
            if (this.toast.timer) clearTimeout(this.toast.timer);
            this.toast.message = message;
            this.toast.type = type;
            this.toast.show = true;
            this.toast.timer = setTimeout(() => { this.toast.show = false; }, 4000);
        },

        async callApi(action, body = {}) {
            if (typeof window.apiCall === 'function') {
                return await window.apiCall(action, body || {});
            }
            if (typeof apiCall === 'function') {
                return await apiCall(action, body || {});
            }
            throw new Error(this.t('errors.api_unavailable', 'Helper apiCall indisponível.'));
        },

        async init() {
            const urlParams = new URLSearchParams(window.location.search);
            const oauthCode = urlParams.get('code');
            if (oauthCode) {
                await this.handleOAuthCallback(oauthCode);
            }
            await Promise.all([this.loadConfig(), this.loadProjects(), this.loadLogs()]);
            if (this.hasAuth) {
                await this.loadBoards();
                if (this.selectedBoardId) {
                    await this.loadItems();
                }
            }
        },

        async loadProjects() {
            try {
                const r = await fetch('api.php?action=projects', { credentials: 'same-origin' });
                const d = await r.json();
                const list = Array.isArray(d?.data) ? d.data : (d?.data?.projects || d?.projects || []);
                this.nexusProjects = list.map(p => String(p.name || p)).filter(Boolean);
            } catch (e) {
                this.nexusProjects = [];
            }
        },

        async loadLogs() {
            try {
                const res = await this.callApi('monday_get_logs', {});
                const p = res.data || res;
                if (res.ok && Array.isArray(p.logs)) {
                    this.syncLogs = p.logs;
                }
            } catch (e) {
                // non-fatal
            }
        },

        async linkExisting() {
            if (!this.linkItemId.trim() || !this.linkTaskId.trim() || this.linkingExisting) return;
            this.linkingExisting = true;
            try {
                const res = await this.callApi('monday_link_existing', {
                    item_id: this.linkItemId.trim(),
                    task_id: this.linkTaskId.trim(),
                    board_id: this.selectedBoardId || ''
                });
                const p = res.data || res;
                if (res.ok && p.ok !== false) {
                    this.linkItemId = '';
                    this.linkTaskId = '';
                    this.showToast(this.t('sync.linked_ok', 'Vínculo associado com sucesso!'));
                    await Promise.all([this.loadLinks(), this.loadLogs()]);
                } else {
                    this.showToast(res.error || p.error || this.t('errors.import_failed', 'Erro ao vincular.'), 'error');
                }
            } catch (e) {
                this.showToast(e?.message || this.t('errors.import_failed', 'Erro ao vincular.'), 'error');
            } finally {
                this.linkingExisting = false;
            }
        },

        async handleOAuthCallback(code) {
            try {
                const res = await this.callApi('monday_oauth_exchange', { code });
                if (res.ok) {
                    this.showToast(this.t('config.oauth_ok', 'OAuth 2.0 conectado com sucesso!'));
                    const u = new URL(window.location.href);
                    u.searchParams.delete('code');
                    window.history.replaceState({}, '', u.toString());
                } else {
                    this.showToast(res.error || this.t('errors.oauth_error', 'Erro no OAuth.'), 'error');
                }
            } catch (e) {
                this.showToast(e?.message || this.t('errors.oauth_error', 'Erro no OAuth.'), 'error');
            }
        },

        async loadConfig() {
            try {
                const res = await this.callApi('monday_get_config', {});
                const p = res.data || res;
                if (p.config) {
                    const c = p.config;
                    this.configForm.plan = c.plan || 'free';
                    this.configForm.auth_mode = c.auth_mode || 'token';
                    this.configForm.oauth_client_id = c.oauth_client_id || '';
                    this.configForm.default_board_id = c.default_board_id || '';
                    this.configForm.default_project = c.default_project || '';
                    this.configForm.status_column_id = c.status_column_id || 'status';
                    this.configForm.priority_column_id = c.priority_column_id || 'priority';
                    this.configForm.sync_direction = c.sync_direction || 'bidirectional';
                    this.configForm.read_only = Boolean(c.read_only);
                    const sm = (c.status_map && typeof c.status_map === 'object') ? c.status_map : {};
                    this.configForm.status_map = {
                        pending: sm.pending || 'Working on it',
                        in_progress: sm.in_progress || 'Working on it',
                        done: sm.done || 'Done',
                        cancelled: sm.cancelled || 'Stuck'
                    };
                    const bpm = (c.board_project_map && typeof c.board_project_map === 'object') ? c.board_project_map : {};
                    this.boardProjectRows = Object.entries(bpm).map(([board_id, project]) => ({ board_id: String(board_id), project: String(project) }));
                    this.configMeta = {
                        has_token: Boolean(c.has_token),
                        masked_token: c.masked_token || '',
                        has_oauth_secret: Boolean(c.has_oauth_secret),
                        has_oauth_token: Boolean(c.has_oauth_token),
                        has_webhook_secret: Boolean(c.has_webhook_secret),
                        mcp_registered: Boolean(c.mcp_registered)
                    };
                    this.hasAuth = Boolean(c.has_token || c.has_oauth_token);
                    if (!this.selectedBoardId && c.default_board_id) {
                        this.selectedBoardId = c.default_board_id;
                    }
                }
                if (p.quota) this.quota = p.quota;
                this.webhookUrl = p.webhook_url || '';
                this.oauthRedirect = p.oauth_redirect || '';
                this.oauthAuthUrl = p.oauth_auth_url || '';
            } catch (e) {
                this.showToast(e?.message || this.t('errors.load_config_failed', 'Falha ao carregar configurações.'), 'error');
            }
        },

        addBoardProjectRow() {
            this.boardProjectRows.push({ board_id: this.selectedBoardId || '', project: '' });
        },

        removeBoardProjectRow(idx) {
            this.boardProjectRows.splice(idx, 1);
        },

        async saveConfig() {
            this.configSaving = true;
            this.configSavedMessage = '';
            try {
                const boardMap = {};
                for (const r of this.boardProjectRows) {
                    const bid = String(r.board_id || '').trim();
                    const proj = String(r.project || '').trim();
                    if (bid && proj) boardMap[bid] = proj;
                }
                const payload = { ...this.configForm, board_project_map: boardMap };
                const res = await this.callApi('monday_save_config', payload);
                if (res.ok) {
                    this.configSavedError = false;
                    this.configSavedMessage = res.message || this.t('config.saved', 'Salvo com sucesso!');
                    this.configForm.api_token = '';
                    this.configForm.oauth_client_secret = '';
                    this.configForm.webhook_secret = '';
                    await this.loadConfig();
                    this.showToast(this.configSavedMessage);
                } else {
                    this.configSavedError = true;
                    this.configSavedMessage = res.error || this.t('errors.save_failed', 'Erro ao salvar.');
                }
            } catch (e) {
                this.configSavedError = true;
                this.configSavedMessage = String(e?.message || e);
            } finally {
                this.configSaving = false;
            }
        },

        async testConnection() {
            this.testingConn = true;
            try {
                const res = await this.callApi('monday_test_connection', {});
                const p = res.data || res;
                if (res.ok && p.me) {
                    if (p.quota) this.quota = p.quota;
                    this.showToast(this.t('config.conn_ok', 'Conectado como :name', { ':name': p.me.name || p.me.email || 'Monday' }));
                } else {
                    this.showToast(res.error || p.error || this.t('errors.connect_failed', 'Falha ao conectar.'), 'error');
                }
            } catch (e) {
                this.showToast(e?.message || this.t('errors.connect_failed', 'Falha ao conectar.'), 'error');
            } finally {
                this.testingConn = false;
            }
        },

        async loadBoards() {
            this.loadingBoards = true;
            try {
                const res = await this.callApi('monday_list_boards', {});
                const p = res.data || res;
                if (res.ok) {
                    this.boards = p.boards || [];
                    if (p.quota) this.quota = p.quota;
                    if (!this.selectedBoardId && this.boards.length > 0) {
                        const saved = localStorage.getItem('monday_last_board_id') || '';
                        const hasSaved = saved && this.boards.some(b => String(b.id) === String(saved));
                        const nonEmpty = this.boards.find(b => Number(b.items_count || 0) > 0);
                        const chosen = hasSaved ? saved : (nonEmpty ? nonEmpty.id : this.boards[0].id);
                        this.selectedBoardId = String(chosen);
                        await this.loadItems();
                    }
                } else {
                    this.showToast(res.error || p.error || this.t('errors.load_boards_failed', 'Falha ao carregar boards.'), 'error');
                }
            } catch (e) {
                this.showToast(e?.message || this.t('errors.load_boards_failed', 'Falha ao carregar boards.'), 'error');
            } finally {
                this.loadingBoards = false;
            }
        },

        onBoardChange() {
            this.groupFilter = '';
            this.statusFilter = '';
            if (this.selectedBoardId) {
                try { localStorage.setItem('monday_last_board_id', String(this.selectedBoardId)); } catch (e) {}
            }
            this.loadItems();
        },

        async loadItems(append = false) {
            if (!this.selectedBoardId) return;
            if (append) {
                if (!this.nextCursor || this.loadingMore) return;
                this.loadingMore = true;
            } else {
                this.loadingItems = true;
                this.nextCursor = '';
            }
            try {
                const res = await this.callApi('monday_list_items', {
                    board_id: this.selectedBoardId,
                    cursor: append ? this.nextCursor : ''
                });
                const p = res.data || res;
                if (res.ok) {
                    const mapped = (p.items || []).map(it => ({ ...it, _importing: false, _updatingStatus: false }));
                    this.items = append ? [...this.items, ...mapped] : mapped;
                    this.nextCursor = p.next_cursor || '';
                    if (p.quota) this.quota = p.quota;
                } else {
                    this.showToast(res.error || p.error || this.t('errors.load_items_failed', 'Falha ao carregar itens.'), 'error');
                }
            } catch (e) {
                this.showToast(e?.message || this.t('errors.load_items_failed', 'Falha ao carregar itens.'), 'error');
            } finally {
                this.loadingItems = false;
                this.loadingMore = false;
            }
        },

        uniqueGroups() {
            const set = new Set();
            for (const it of this.items) {
                const title = String(it.group?.title || '').trim();
                if (title) set.add(title);
            }
            return Array.from(set);
        },

        uniqueStatuses() {
            const set = new Set();
            for (const it of this.items) {
                const st = String(this.itemStatusText(it) || '').trim();
                if (st) set.add(st);
            }
            return Array.from(set);
        },

        filteredItems() {
            const q = (this.searchQuery || '').trim().toLowerCase();
            const grp = (this.groupFilter || '').trim();
            const st = (this.statusFilter || '').trim();
            return this.items.filter(it => {
                if (grp && String(it.group?.title || '').trim() !== grp) return false;
                if (st && String(this.itemStatusText(it) || '').trim() !== st) return false;
                if (q) {
                    const matchName = String(it.name || '').toLowerCase().includes(q);
                    const matchId = String(it.id || '').includes(q);
                    if (!matchName && !matchId) return false;
                }
                return true;
            });
        },

        selectedBoardName() {
            const b = this.boards.find(x => String(x.id) === String(this.selectedBoardId));
            return b ? b.name : '';
        },

        async importFiltered() {
            const list = this.filteredItems();
            if (!list.length || this.importingBatch) return;
            this.importingBatch = true;
            try {
                const payload = list.map(it => ({
                    ...it,
                    board_id: this.selectedBoardId,
                    target_project: this.targetProject || ''
                }));
                const res = await this.callApi('monday_import_batch', { items: payload });
                const p = res.data || res;
                if (res.ok && p.ok !== false) {
                    if (p.quota) this.quota = p.quota;
                    this.showToast(this.t('boards.batch_imported_ok', ':count item(ns) importado(s)/atualizado(s)!', { ':count': String(p.imported || 0) }));
                    await Promise.all([this.loadItems(), this.loadLinks()]);
                } else {
                    this.showToast(res.error || p.error || this.t('errors.import_failed', 'Erro ao importar.'), 'error');
                }
            } catch (e) {
                this.showToast(e?.message || this.t('errors.import_failed', 'Erro ao importar.'), 'error');
            } finally {
                this.importingBatch = false;
            }
        },

        openAiModal(scope, item = null) {
            this.aiScope = scope || 'board';
            this.aiTargetItem = item || null;
            this.aiViewMode = 'preview';
            this.aiCopied = false;
            this.aiModal = true;
            this.runAiAnalysis();
        },

        async runAiAnalysis() {
            this.aiLoading = true;
            this.aiText = '';
            this.aiIsFallback = false;
            this.aiConsentDisabled = false;
            this.aiMeta = null;
            try {
                const items = this.aiScope === 'item' && this.aiTargetItem
                    ? [this.aiTargetItem]
                    : this.filteredItems().slice(0, 30);
                const res = await this.callApi('monday_ai_analyze', {
                    scope: this.aiScope,
                    payload: {
                        board_name: this.selectedBoardName(),
                        items: items.map(it => ({
                            id: it.id,
                            name: it.name,
                            group: it.group?.title || '',
                            status: this.itemStatusText(it) || '',
                            nx_linked: Boolean(it.nx_link?.task_id),
                            column_values: it.column_values || []
                        }))
                    }
                });
                const p = res.data || res;
                if (res.ok && p.analysis) {
                    this.aiText = String(p.analysis);
                    this.aiIsFallback = Boolean(p.is_fallback);
                    this.aiConsentDisabled = Boolean(p.consent_disabled);
                    this.aiMeta = p.ai_meta || null;
                } else {
                    this.aiText = '### ' + this.t('ai.error_title', 'Erro na análise') + '\n\n' + (res.error || p.error || this.t('errors.ai_failed', 'Falha ao executar análise de IA.'));
                    this.aiIsFallback = true;
                }
            } catch (e) {
                this.aiText = '### ' + this.t('ai.error_title', 'Erro na análise') + '\n\n' + String(e?.message || e);
                this.aiIsFallback = true;
            } finally {
                this.aiLoading = false;
            }
        },

        aiMetaLabel() {
            if (this.aiConsentDisabled) return this.t('ai.badge_consent_off', 'Consentimento Desativado');
            if (this.aiIsFallback) return this.t('ai.badge_fallback', 'Fallback Local');
            if (this.aiMeta?.provider) {
                return String(this.aiMeta.provider).toUpperCase() + (this.aiMeta.model ? ' · ' + this.aiMeta.model : '');
            }
            return '';
        },

        renderAiMarkdown() {
            if (!this.aiText) return '';
            if (window.marked && typeof window.marked.parse === 'function') {
                const raw = window.marked.parse(this.aiText);
                return window.DOMPurify ? window.DOMPurify.sanitize(raw) : raw;
            }
            const div = document.createElement('div');
            div.textContent = this.aiText;
            return '<pre class="whitespace-pre-wrap text-xs">' + div.innerHTML + '</pre>';
        },

        copyAiInsights() {
            if (!this.aiText) return;
            navigator.clipboard.writeText(this.aiText).then(() => {
                this.aiCopied = true;
                setTimeout(() => { this.aiCopied = false; }, 1800);
            });
        },

        exportAiInsightsMd() {
            if (!this.aiText) return;
            const blob = new Blob([this.aiText], { type: 'text/markdown;charset=utf-8' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = 'monday-ai-' + (this.aiScope === 'item' && this.aiTargetItem ? this.aiTargetItem.id : (this.selectedBoardId || 'board')) + '.md';
            document.body.appendChild(a);
            a.click();
            a.remove();
            URL.revokeObjectURL(url);
        },

        exportAiInsightsPdf() {
            if (!this.aiText) return;
            const w = window.open('', '_blank', 'noopener,noreferrer');
            if (!w) {
                this.showToast(this.t('errors.popup_blocked', 'Permita pop-ups para exportar o PDF.'), 'error');
                return;
            }
            const doc = w.document;
            doc.title = this.t('ai.modal_title', 'Triagem e Análise IA — Monday.com');
            const style = doc.createElement('style');
            style.textContent = 'body{font-family:system-ui,-apple-system,sans-serif;max-width:820px;margin:32px auto;padding:0 24px;color:#0f172a;line-height:1.6}h1,h2,h3{color:#1e293b;margin-top:1.4em}table{width:100%;border-collapse:collapse;margin:16px 0}th,td{border:1px solid #cbd5e1;padding:8px 10px;text-align:left;font-size:13px}th{background:#f8fafc}code{background:#f1f5f9;padding:2px 5px;border-radius:4px}';
            doc.head.appendChild(style);
            const container = doc.createElement('div');
            container.innerHTML = this.renderAiMarkdown();
            doc.body.appendChild(container);
            w.focus();
            setTimeout(() => w.print(), 250);
        },

        async registerMcp(enable) {
            this.registeringMcp = true;
            try {
                const res = await this.callApi('monday_register_mcp', { enable: Boolean(enable) });
                const p = res.data || res;
                if (res.ok) {
                    this.configMeta.mcp_registered = Boolean(p.mcp_registered);
                    this.showToast(p.message || this.t('config.mcp_updated', 'Configuração MCP atualizada!'));
                } else {
                    this.showToast(res.error || p.error || this.t('errors.save_failed', 'Erro ao salvar.'), 'error');
                }
            } catch (e) {
                this.showToast(e?.message || this.t('errors.save_failed', 'Erro ao salvar.'), 'error');
            } finally {
                this.registeringMcp = false;
            }
        },

        itemStatusText(item) {
            const colId = this.configForm.status_column_id || 'status';
            const cvs = Array.isArray(item.column_values) ? item.column_values : [];
            const match = cvs.find(c => c.id === colId) || cvs.find(c => c.type === 'status');
            return match ? (match.text || '') : '';
        },

        async updateItemStatus(item, newStatus) {
            if (!item || !newStatus || item._updatingStatus) return;
            item._updatingStatus = true;
            try {
                const res = await this.callApi('monday_update_item_status', {
                    board_id: this.selectedBoardId,
                    item_id: String(item.id),
                    status: newStatus
                });
                const p = res.data || res;
                if (res.ok && p.ok !== false) {
                    if (p.quota) this.quota = p.quota;
                    const colId = this.configForm.status_column_id || 'status';
                    const cvs = Array.isArray(item.column_values) ? item.column_values : [];
                    const match = cvs.find(c => c.id === colId) || cvs.find(c => c.type === 'status');
                    if (match) match.text = newStatus;
                    this.showToast(this.t('boards.status_updated', 'Status atualizado para :status!', { ':status': newStatus }));
                } else {
                    this.showToast(res.error || p.error || this.t('errors.sync_failed', 'Erro ao sincronizar.'), 'error');
                }
            } catch (e) {
                this.showToast(e?.message || this.t('errors.sync_failed', 'Erro ao sincronizar.'), 'error');
            } finally {
                item._updatingStatus = false;
            }
        },

        async createItem() {
            if (!this.newItemName.trim() || !this.selectedBoardId) return;
            this.creatingItem = true;
            try {
                const res = await this.callApi('monday_create_item', {
                    board_id: this.selectedBoardId,
                    item_name: this.newItemName.trim()
                });
                const p = res.data || res;
                if (res.ok) {
                    this.newItemName = '';
                    if (p.quota) this.quota = p.quota;
                    this.showToast(this.t('boards.item_created', 'Item criado no Monday.com!'));
                    await this.loadItems();
                } else {
                    this.showToast(res.error || p.error || this.t('errors.create_item_failed', 'Erro ao criar item.'), 'error');
                }
            } catch (e) {
                this.showToast(e?.message || this.t('errors.create_item_failed', 'Erro ao criar item.'), 'error');
            } finally {
                this.creatingItem = false;
            }
        },

        async importItem(item) {
            if (!item || item._importing) return;
            item._importing = true;
            try {
                const cleanItem = {
                    id: String(item.id || ''),
                    name: String(item.name || ''),
                    board_id: String(item.board_id || this.selectedBoardId || ''),
                    target_project: this.targetProject || '',
                    column_values: Array.isArray(item.column_values) ? JSON.parse(JSON.stringify(item.column_values)) : []
                };
                const res = await this.callApi('monday_import_item', { item: cleanItem });
                const p = res.data || res;
                if (res.ok && p.ok !== false && p.task_id) {
                    item.nx_link = { task_id: p.task_id, last_status: p.status };
                    this.items = this.items.map(it => String(it.id) === String(item.id) ? { ...it, nx_link: item.nx_link, _importing: false } : it);
                    this.showToast(this.t('boards.imported_ok', 'Task #:id sincronizada!', { ':id': p.task_id }));
                } else {
                    this.showToast(res.error || p.error || this.t('errors.import_failed', 'Erro ao importar.'), 'error');
                }
            } catch (e) {
                this.showToast(e?.message || this.t('errors.import_failed', 'Erro ao importar.'), 'error');
            } finally {
                item._importing = false;
            }
        },

        async pushTask() {
            if (!this.pushTaskId.trim()) return;
            this.pushing = true;
            try {
                const res = await this.callApi('monday_push_task', {
                    task_id: this.pushTaskId.trim(),
                    board_id: this.selectedBoardId || this.configForm.default_board_id
                });
                const p = res.data || res;
                if (res.ok) {
                    if (p.quota) this.quota = p.quota;
                    this.pushTaskId = '';
                    this.showToast(this.t('sync.pushed_ok', 'Item #:id sincronizado no Monday!', { ':id': p.item_id }));
                    await this.loadLinks();
                } else {
                    this.showToast(res.error || p.error || this.t('errors.push_failed', 'Erro ao enviar task.'), 'error');
                }
            } catch (e) {
                this.showToast(e?.message || this.t('errors.push_failed', 'Erro ao enviar task.'), 'error');
            } finally {
                this.pushing = false;
            }
        },

        async syncAll() {
            this.syncing = true;
            try {
                const res = await this.callApi('monday_sync_all', {});
                const p = res.data || res;
                if (res.ok) {
                    if (p.quota) this.quota = p.quota;
                    this.showToast(this.t('sync.sync_done', ':count item(ns) atualizado(s).', { ':count': String(p.synced || 0) }));
                    await this.loadLinks();
                    if (this.selectedBoardId) await this.loadItems();
                } else {
                    this.showToast(res.error || p.error || this.t('errors.sync_failed', 'Erro ao sincronizar.'), 'error');
                }
            } catch (e) {
                this.showToast(e?.message || this.t('errors.sync_failed', 'Erro ao sincronizar.'), 'error');
            } finally {
                this.syncing = false;
            }
        },

        async loadLinks() {
            try {
                const res = await this.callApi('monday_list_links', {});
                const p = res.data || res;
                if (res.ok) this.links = (p.links || []).map(l => ({ ...l, _syncing: false }));
            } catch (e) {
                this.showToast(e?.message || this.t('errors.load_links_failed', 'Falha ao carregar vínculos.'), 'error');
            }
        },

        async syncLink(lnk) {
            if (!lnk || lnk._syncing) return;
            lnk._syncing = true;
            try {
                const res = await this.callApi('monday_import_item', {
                    item: {
                        id: String(lnk.item_id || ''),
                        name: String(lnk.item_name || ('Item #' + lnk.item_id)),
                        board_id: String(lnk.board_id || this.configForm.default_board_id || '')
                    }
                });
                const p = res.data || res;
                if (res.ok && p.ok !== false && p.task_id) {
                    this.showToast(this.t('boards.imported_ok', 'Task #:id sincronizada!', { ':id': p.task_id }));
                    await this.loadLinks();
                } else {
                    this.showToast(res.error || p.error || this.t('errors.sync_failed', 'Erro ao sincronizar.'), 'error');
                }
            } catch (e) {
                this.showToast(e?.message || this.t('errors.sync_failed', 'Erro ao sincronizar.'), 'error');
            } finally {
                lnk._syncing = false;
            }
        },

        async unlinkItem(itemId) {
            try {
                const res = await this.callApi('monday_unlink', { item_id: itemId });
                if (res.ok) {
                    this.links = this.links.filter(l => String(l.item_id) !== String(itemId));
                    this.showToast(this.t('sync.unlinked', 'Vínculo removido.'));
                } else {
                    this.showToast(res.error || this.t('errors.unlink_failed', 'Falha ao desvincular.'), 'error');
                }
            } catch (e) {
                this.showToast(e?.message || this.t('errors.unlink_failed', 'Falha ao desvincular.'), 'error');
            }
        },

        copyText(text) {
            if (!text) return;
            navigator.clipboard.writeText(text).then(() => {
                this.showToast(this.t('common.copied', 'Copiado!'));
            });
        }
    };
}
</script>
