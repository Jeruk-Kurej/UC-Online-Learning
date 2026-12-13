// --- Import progress: upload, polling, floating card and detail modal ---
// Used by partials/import-progress on the admin user and business lists; the partial passes the endpoint URLs as
// data-check-url, data-progress-url (with __ID__ for the import id) and data-clear-url.

import { activeImport } from '../lib/active-import';
import { csrfToken, sendJson } from '../lib/json-request';
import { uploadWithProgress } from '../lib/upload-with-progress';

export default function sharedImportManager() {
    return {
        importId: '',
        status: 'idle',
        uploadPercent: 0,
        total: 0,
        current: 0,
        success: 0,
        skipped: 0,
        percent: 0,
        errors: [],
        format: '',
        visible: false,
        showDetailModal: false,
        polling: null,
        pollCount: 0,
        _lastCurrent: undefined,
        fileName: '',
        urls: {},

        init() {
            this.urls = { ...this.$el.dataset };

            // --- Restore from the browser first (survives a page refresh) ---
            const saved = activeImport.load();
            if (saved) {
                this.importId = saved.importId;
                this.fileName = saved.fileName || '';
                this.format = saved.format || 'Processing...';
                this.status = 'processing';
                this.visible = true;
                this.startPolling();
                return;
            }

            this.checkActiveImport().then(() => {
                if (this.importId) {
                    this.status = 'processing';
                    this.visible = true;
                    this.startPolling();
                }
            });
        },

        async checkActiveImport() {
            try {
                const res = await fetch(this.urls.checkUrl, {
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': csrfToken(),
                    },
                });
                const data = await res.json();
                if (data.importId) {
                    this.importId = data.importId;
                }
            } catch (e) {
                console.error('Check active import error:', e);
            }
        },

        // --- Upload ---

        uploadImportFile(formOrEvent) {
            const form = formOrEvent.target ? formOrEvent.target : formOrEvent;
            const fileInput = form.querySelector('input[type="file"]');
            if (!fileInput || !fileInput.files.length) {
                alert('Please select a file to import.');
                return;
            }

            this.fileName = fileInput.files[0].name;

            window.dispatchEvent(new CustomEvent('close-import-modal'));

            this.resetProgress();

            uploadWithProgress(form.action, new FormData(form), (percent) => (this.uploadPercent = percent)).then(
                (reply) => this.handleUploadReply(reply),
                () => this.failUpload('Network error during file upload.'),
            );
        },

        resetProgress() {
            this.visible = true;
            this.status = 'uploading';
            this.uploadPercent = 0;
            this.errors = [];
            this.total = 0;
            this.current = 0;
            this.success = 0;
            this.skipped = 0;
            this.percent = 0;
        },

        handleUploadReply({ status, text }) {
            if (status !== 200) {
                let message = 'File upload failed.';
                try {
                    message = JSON.parse(text).message || message;
                } catch (e) {}
                this.failUpload(message);
                return;
            }

            try {
                const data = JSON.parse(text);
                if (data.success && data.importId) {
                    this.startProcessing(data);
                } else {
                    this.failUpload(data.message || 'Server error occurred during queue registration.');
                }
            } catch (e) {
                this.failUpload('Failed to parse upload response.');
            }
        },

        startProcessing(data) {
            this.importId = data.importId;
            this.format = data.format || 'Excel Importer';
            this.status = 'processing';
            activeImport.save(this.importId, this.fileName, this.format);
            this.startPolling();
        },

        failUpload(message) {
            this.status = 'failed';
            this.errors.push(message);
            this.showDetailModal = true;
        },

        // --- Progress ---

        startPolling() {
            if (!this.importId) return;
            if (this.polling) clearInterval(this.polling);
            this.pollCount = 0;
            this.poll();
            this.polling = setInterval(() => this.poll(), 2000);
        },

        async poll() {
            if (!this.importId) return;
            try {
                const res = await fetch(this.urls.progressUrl.replace('__ID__', this.importId), {
                    headers: {
                        Accept: 'application/json',
                    },
                });
                const data = await res.json();

                this.status = data.status || 'processing';
                this.total = data.total || 0;
                this.current = data.current || 0;
                this.success = data.success || 0;
                this.skipped = data.skipped || 0;
                this.errors = data.errors || [];
                this.percent = this.total > 0 ? Math.min(100, Math.round((this.current / this.total) * 100)) : 0;

                // --- Live table refresh: every 3rd poll (~6 s) ---
                this.pollCount = (this.pollCount || 0) + 1;
                if (this.pollCount % 3 === 0 || this.current !== this._lastCurrent) {
                    this._lastCurrent = this.current;
                    this._refreshPageList();
                }

                if (this.status === 'completed' || this.status === 'failed') {
                    clearInterval(this.polling);
                    this.polling = null;
                    activeImport.clear();
                    this._refreshPageList();
                    this._clearActiveImport();
                }
            } catch (e) {
                console.error('Progress poll error:', e);
            }
        },

        _clearActiveImport() {
            sendJson(this.urls.clearUrl, 'POST');
        },

        _refreshPageList() {
            if (document.getElementById('users-list-container')) {
                window.dispatchEvent(new CustomEvent('ajax-update-list'));
                window.dispatchEvent(new CustomEvent('ajax-update-stats'));
            }
            if (document.getElementById('businesses-list-container')) {
                window.dispatchEvent(new CustomEvent('ajax-update-list'));
            }
        },

        minimize() {
            this.showDetailModal = false;
        },

        maximize() {
            if (this.status !== 'idle') {
                this.showDetailModal = true;
            }
        },

        dismiss() {
            const wasCompleted = this.status === 'completed' || this.percent === 100;

            this.visible = false;
            this.showDetailModal = false;
            this.importId = '';
            this.status = 'idle';

            if (this.polling) {
                clearInterval(this.polling);
                this.polling = null;
            }

            activeImport.clear();

            this._clearActiveImport();

            if (wasCompleted) {
                window.location.reload();
            }
        },
    };
}
