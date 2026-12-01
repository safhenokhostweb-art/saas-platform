@once
<script>
window.infraResourceCrud = function(config) {
    return {
        modalOpen: false,
        modalMode: 'create',
        saving: false,
        formError: '',
        fieldErrors: {},
        form: { ...config.defaults },
        csrfToken: document.querySelector('meta[name="csrf-token"]')?.content || '',

        openCreate() {
            this.modalMode = 'create';
            this.formError = '';
            this.fieldErrors = {};
            this.form = JSON.parse(JSON.stringify(config.defaults));
            this.modalOpen = true;
        },

        openEdit(row) {
            this.modalMode = 'edit';
            this.formError = '';
            this.fieldErrors = {};
            const next = JSON.parse(JSON.stringify(config.defaults));
            Object.keys(next).forEach((k) => {
                if (row[k] !== undefined && row[k] !== null) {
                    next[k] = row[k];
                }
            });
            next.id = row.id;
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

            const isEdit = this.modalMode === 'edit' && this.form.id;
            const url = isEdit
                ? config.updateUrlTemplate.replace('__ID__', String(this.form.id))
                : config.storeUrl;

            const fd = new FormData();
            fd.append('_token', this.csrfToken);
            if (isEdit) {
                fd.append('_method', 'PUT');
            }

            Object.entries(this.form).forEach(([key, val]) => {
                if (key === 'id') return;
                if (Array.isArray(val)) {
                    val.forEach((v) => fd.append(key + '[]', v));
                } else if (typeof val === 'boolean') {
                    if (val) fd.append(key, '1');
                } else if (val !== null && val !== undefined && val !== '') {
                    fd.append(key, String(val));
                }
            });

            try {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    body: fd,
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
</script>
@endonce
