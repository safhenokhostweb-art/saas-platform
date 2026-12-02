@once
<script>
(function () {
    if (window.__infraResourceCrudLoaded) {
        return;
    }
    window.__infraResourceCrudLoaded = true;
    const factory = function (config) {
        return {
            modalOpen: false,
            modalMode: 'create',
            saving: false,
            formError: '',
            fieldErrors: {},
            form: JSON.parse(JSON.stringify(config.defaults || {})),
            csrfToken: document.querySelector('meta[name="csrf-token"]')?.content || '',

            openCreate() {
                this.modalMode = 'create';
                this.formError = '';
                this.fieldErrors = {};
                this.form = JSON.parse(JSON.stringify(config.defaults || {}));
                this.modalOpen = true;
            },

            openEdit(row) {
                this.modalMode = 'edit';
                this.formError = '';
                this.fieldErrors = {};
                const next = JSON.parse(JSON.stringify(config.defaults || {}));
                Object.keys(next).forEach((k) => {
                    if (row && row[k] !== undefined && row[k] !== null) {
                        next[k] = row[k];
                    }
                });
                next.id = row?.id ?? null;
                this.form = next;
                this.modalOpen = true;
            },

            closeModal() {
                if (this.saving) return;
                this.modalOpen = false;
            },

            toggleArrayValue(field, val) {
                if (!Array.isArray(this.form[field])) this.form[field] = [];
                const idx = this.form[field].indexOf(val);
                if (idx >= 0) this.form[field].splice(idx, 1);
                else this.form[field].push(val);
            },

            async submitForm() {
                if (this.saving) return;
                this.saving = true;
                this.formError = '';
                this.fieldErrors = {};

                const token = document.querySelector('meta[name="csrf-token"]')?.content || this.csrfToken || '';
                const isEdit = this.modalMode === 'edit' && this.form.id;
                const url = isEdit
                    ? config.updateUrlTemplate.replace('__ID__', String(this.form.id))
                    : config.storeUrl;

                const payload = {};
                Object.entries(this.form).forEach(([key, val]) => {
                    if (key === 'id') return;
                    if (Array.isArray(val)) {
                        payload[key] = val;
                    } else if (typeof val === 'boolean') {
                        payload[key] = val;
                    } else if (val === '' || val === undefined) {
                        payload[key] = null;
                    } else {
                        payload[key] = val;
                    }
                });

                try {
                    const res = await fetch(url, {
                        method: isEdit ? 'PUT' : 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': token,
                        },
                        body: JSON.stringify(payload),
                        credentials: 'same-origin',
                    });

                    const data = await res.json().catch(() => ({}));

                    if (res.status === 422) {
                        this.fieldErrors = data.errors || {};
                        const first = Object.values(this.fieldErrors)[0]?.[0];
                        this.formError = first || data.message || 'لطفاً خطاهای فرم را بررسی کنید.';
                        return;
                    }

                    if (!res.ok || data.ok === false) {
                        this.formError = data.message || 'خطا در ذخیره اطلاعات.';
                        return;
                    }

                    this.modalOpen = false;
                    if (document.getElementById('infra-tabs-root')) {
                        window.dispatchEvent(new CustomEvent('infra:tab-refresh', {
                            detail: { message: data.message || 'تغییرات با موفقیت ذخیره شد.' }
                        }));
                    } else {
                        window.location.reload();
                    }
                } catch (err) {
                    this.formError = 'خطا در برقراری ارتباط با سرور.';
                } finally {
                    this.saving = false;
                }
            },
        };
    };

    window.infraResourceCrud = factory;

    const registerAlpineData = () => {
        if (window.Alpine && typeof window.Alpine.data === 'function') {
            window.Alpine.data('infraResourceCrud', factory);
        }
    };

    document.addEventListener('alpine:init', registerAlpineData);
    registerAlpineData();
})();
</script>
@endonce
