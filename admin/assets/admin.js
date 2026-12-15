(function () {
    'use strict';

    function initFormValidation() {
        document.querySelectorAll('body.admin form').forEach(function (form) {
            if (form.classList.contains('js-upload-form')) {
                return;
            }
            form.setAttribute('novalidate', 'novalidate');
            form.addEventListener('submit', function (ev) {
                form.classList.add('form--validated');
                if (!validateForm(form)) {
                    ev.preventDefault();
                    ev.stopPropagation();
                }
            });
            form.querySelectorAll('input, textarea, select').forEach(function (el) {
                const clear = function () {
                    clearFieldError(el);
                };
                el.addEventListener('input', clear);
                el.addEventListener('change', clear);
                el.addEventListener('blur', function () {
                    if (!form.classList.contains('form--validated')) {
                        return;
                    }
                    if (el.hasAttribute('required') || el.getAttribute('aria-invalid') === 'true') {
                        validateField(el);
                    }
                });
            });
        });
    }

    function ensureFieldErrorEl(el) {
        let err = fieldErrorEl(el);
        if (err) {
            return err;
        }
        if (!el.id) {
            el.id = 'fld-' + Math.random().toString(36).slice(2, 10);
        }
        err = document.createElement('p');
        err.className = 'field-error';
        err.id = el.id + '-error';
        err.hidden = true;
        const fileWrap = el.closest('.field--file');
        if (fileWrap) {
            fileWrap.appendChild(err);
        } else {
            el.insertAdjacentElement('afterend', err);
        }
        return err;
    }

    function labelHintForField(el) {
        if (el.labels && el.labels.length > 0) {
            const t = el.labels[0].textContent.replace(/\s+/g, ' ').trim();
            if (t !== '') {
                return t.charAt(0).toLowerCase() + t.slice(1);
            }
        }
        return '';
    }

    function messageForField(el) {
        if (el.validity.valueMissing) {
            const custom = el.getAttribute('data-msg-required');
            if (custom) {
                return custom;
            }
            const hint = labelHintForField(el);
            if (el.tagName === 'SELECT') {
                return hint !== '' ? 'Выберите: ' + hint : 'Выберите значение в списке.';
            }
            if (el.type === 'url') {
                return hint !== '' ? 'Укажите адрес: ' + hint : 'Укажите адрес.';
            }
            if (el.type === 'password') {
                return hint !== '' ? 'Введите: ' + hint : 'Введите пароль.';
            }
            return hint !== '' ? 'Заполните поле «' + hint + '».' : 'Заполните это поле.';
        }
        if (el.validity.typeMismatch && el.type === 'url') {
            return el.getAttribute('data-msg-url') || 'Укажите корректный URL (https://…).';
        }
        if (el.validity.patternMismatch) {
            return el.getAttribute('data-msg-pattern') || 'Значение не соответствует формату.';
        }
        if (el.validity.tooShort) {
            return el.getAttribute('data-msg-minlength') || 'Слишком короткое значение.';
        }
        if (el.validity.tooLong) {
            return el.getAttribute('data-msg-tooLong') || 'Слишком длинное значение.';
        }
        return el.getAttribute('data-msg-invalid') || 'Проверьте значение поля.';
    }

    function fieldErrorEl(el) {
        const id = el.id;
        if (!id) {
            return null;
        }
        return document.getElementById(id + '-error');
    }

    function fileControlWrap(el) {
        return el && el.closest ? el.closest('.js-file-control') : null;
    }

    function setFieldError(el, message) {
        el.classList.add('input--invalid');
        el.setAttribute('aria-invalid', 'true');
        const wrap = fileControlWrap(el);
        if (wrap) {
            wrap.classList.add('file-control--invalid');
        }
        const err = ensureFieldErrorEl(el);
        err.textContent = message;
        err.hidden = false;
    }

    function clearFieldError(el) {
        el.classList.remove('input--invalid');
        el.removeAttribute('aria-invalid');
        const wrap = fileControlWrap(el);
        if (wrap) {
            wrap.classList.remove('file-control--invalid');
        }
        const err = fieldErrorEl(el);
        if (err) {
            err.textContent = '';
            err.hidden = true;
        }
        if (el.tagName === 'SELECT') {
            el.classList.toggle('input--invalid', false);
        }
    }

    function validateField(el) {
        if (typeof el.checkValidity !== 'function') {
            return true;
        }
        if (el.checkValidity()) {
            clearFieldError(el);
            return true;
        }
        setFieldError(el, messageForField(el));
        return false;
    }

    function validateForm(form) {
        let firstInvalid = null;
        let ok = true;
        form.querySelectorAll('input, textarea, select').forEach(function (el) {
            if (el.disabled || el.type === 'hidden' || el.type === 'submit' || el.type === 'button') {
                return;
            }
            if (!el.willValidate && !el.hasAttribute('required')) {
                return;
            }
            if (!validateField(el)) {
                ok = false;
                if (!firstInvalid) {
                    firstInvalid = el;
                }
            }
        });
        if (firstInvalid) {
            firstInvalid.focus();
        }
        return ok;
    }

    initFormValidation();

    function initPhoneMasks() {
        function extractDigits(raw) {
            let digits = String(raw).replace(/\D/g, '');
            if (digits.startsWith('8')) {
                digits = '7' + digits.slice(1);
            }
            if (digits.length > 0 && !digits.startsWith('7')) {
                digits = '7' + digits;
            }
            return digits.slice(0, 11);
        }

        function formatFromDigits(digits) {
            if (digits.length === 0) {
                return '';
            }
            if (digits.length === 1) {
                return '+7';
            }
            const local = digits.slice(1);
            let out = '+7 ' + local.slice(0, 3);
            if (local.length > 3) {
                out += ' ' + local.slice(3, 6);
            }
            if (local.length > 6) {
                out += '-' + local.slice(6, 8);
            }
            if (local.length > 8) {
                out += '-' + local.slice(8, 10);
            }
            return out;
        }

        document.querySelectorAll('.js-phone-mask').forEach(function (input) {
            function applyDigits(digits, cursorAt) {
                const formatted = formatFromDigits(digits);
                input.value = formatted;
                if (cursorAt == null) {
                    cursorAt = formatted.length;
                }
                const pos = Math.max(0, Math.min(formatted.length, cursorAt));
                input.setSelectionRange(pos, pos);
            }

            input.addEventListener('keydown', function (e) {
                if (e.key !== 'Backspace' && e.key !== 'Delete') {
                    return;
                }
                const start = input.selectionStart;
                const end = input.selectionEnd;
                if (start === null || end === null || start !== end) {
                    return;
                }
                const digits = extractDigits(input.value);
                const val = input.value;

                if (e.key === 'Backspace') {
                    if (start === 0) {
                        e.preventDefault();
                        return;
                    }
                    if (digits.length <= 1) {
                        e.preventDefault();
                        input.value = '';
                        return;
                    }
                    const charBefore = val.charAt(start - 1);
                    if (charBefore && /\D/.test(charBefore)) {
                        e.preventDefault();
                        const trimmed = digits.slice(0, -1);
                        applyDigits(trimmed, formatFromDigits(trimmed).length);
                    }
                    return;
                }

                if (start < val.length) {
                    const charAt = val.charAt(start);
                    if (charAt && /\D/.test(charAt) && digits.length > 1) {
                        e.preventDefault();
                        const trimmed = digits.slice(0, -1);
                        applyDigits(trimmed, start);
                    }
                }
            });

            input.addEventListener('input', function () {
                const start = input.selectionStart;
                const prevLen = parseInt(input.getAttribute('data-phone-len') || '0', 10);
                const digits = extractDigits(input.value);
                const formatted = formatFromDigits(digits);
                input.value = formatted;
                input.setAttribute('data-phone-len', String(formatted.length));
                if (start != null && document.activeElement === input) {
                    const atEnd = start >= prevLen;
                    const caret = atEnd ? formatted.length : Math.min(formatted.length, start);
                    input.setSelectionRange(caret, caret);
                }
            });

            input.addEventListener('blur', function () {
                const digits = extractDigits(input.value);
                if (digits.length <= 1) {
                    input.value = '';
                }
            });

            const initial = extractDigits(input.value);
            if (initial.length > 0) {
                applyDigits(initial, formatFromDigits(initial).length);
            }
        });
    }

    initPhoneMasks();

    function initFileControls() {
        document.querySelectorAll('.js-file-control').forEach(function (wrap) {
            const input = wrap.querySelector('input[type="file"]');
            const nameEl = wrap.querySelector('.file-control-name');
            if (!input || !nameEl) {
                return;
            }
            const empty = wrap.getAttribute('data-empty') || 'Файл не выбран';
            input.addEventListener('change', function () {
                const file = input.files && input.files[0];
                if (file) {
                    nameEl.textContent = file.name;
                    wrap.classList.add('file-control--has-file');
                    clearFieldError(input);
                } else {
                    nameEl.textContent = empty;
                    wrap.classList.remove('file-control--has-file');
                }
            });
        });
    }

    initFileControls();

    function initSidebar() {
        const toggle = document.getElementById('menuToggle');
        const backdrop = document.getElementById('sidebarBackdrop');
        if (!toggle) {
            return;
        }
        function setOpen(open) {
            document.body.classList.toggle('sidebar-open', open);
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (backdrop) {
                backdrop.hidden = !open;
            }
        }
        toggle.addEventListener('click', function () {
            setOpen(!document.body.classList.contains('sidebar-open'));
        });
        if (backdrop) {
            backdrop.addEventListener('click', function () {
                setOpen(false);
            });
        }
        document.querySelectorAll('.side-nav-link').forEach(function (link) {
            link.addEventListener('click', function () {
                setOpen(false);
            });
        });
    }

    initSidebar();

    function escapeHtml(s) {
        return String(s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function formatCaDiagnostics(data) {
        if (!data.api_ca_bundle && !data.api_ca_bundle_resolved) {
            return '<p class="field-hint">api_ca_bundle в config.php на сервере не задан.</p>';
        }
        const lines = [];
        if (data.api_ca_bundle) {
            lines.push('Путь в config: ' + data.api_ca_bundle);
        }
        if (data.api_ca_bundle_resolved && data.api_ca_bundle_resolved !== data.api_ca_bundle) {
            lines.push('Разрешённый путь: ' + data.api_ca_bundle_resolved);
        } else if (data.api_ca_bundle_resolved) {
            lines.push('Файл: ' + data.api_ca_bundle_resolved);
        }
        if (data.api_ca_bundle_size != null) {
            lines.push('Размер: ' + data.api_ca_bundle_size + ' байт');
        }
        if (data.api_ca_bundle_cert_count != null) {
            lines.push('Сертификатов в файле: ' + data.api_ca_bundle_cert_count);
        }
        if (data.curl_version) {
            lines.push('cURL: ' + data.curl_version + (data.ssl_version ? ' / ' + data.ssl_version : ''));
        }
        if (data.api_ssl_verify != null) {
            lines.push('api_ssl_verify: ' + (data.api_ssl_verify ? 'true' : 'false'));
        }
        lines.push(
            data.api_ca_bundle_readable
                ? 'PHP видит файл: да'
                : 'PHP видит файл: нет — bundle не применяется, отсюда ошибка SSL'
        );
        return '<p class="alert-tech">' + escapeHtml(lines.join('\n')) + '</p>';
    }

    const apiBtn = document.getElementById('apiCheckBtn');
    const apiResult = document.getElementById('apiCheckResult');
    if (apiBtn && apiResult) {
        apiBtn.addEventListener('click', async function () {
            apiResult.hidden = false;
            apiResult.className = 'api-check-result';
            apiResult.innerHTML = '<p class="field-hint">Проверка связи с MAX…</p>';
            apiBtn.disabled = true;
            try {
                const res = await fetch('api-check.php', { credentials: 'same-origin' });
                const data = await res.json();
                if (data.ok) {
                    const name = data.bot && data.bot.name ? data.bot.name : '—';
                    const user = data.bot && data.bot.username ? '@' + data.bot.username : '';
                    let caNote = '';
                    if (data.api_ca_bundle || data.api_ca_bundle_resolved) {
                        caNote = formatCaDiagnostics(data);
                    }
                    apiResult.className = 'api-check-result alert alert--ok';
                    apiResult.innerHTML =
                        '<strong class="alert-title">Связь с MAX в порядке</strong>' +
                        '<p class="alert-body">Бот: <strong>' + escapeHtml(name) + '</strong> ' + escapeHtml(user) + '</p>' +
                        '<p class="alert-body">Это проверка токена API. Статус в шапке зависит ещё и от вебхука — см. блок выше.</p>' +
                        caNote;
                } else {
                    apiResult.className = 'api-check-result alert alert--err';
                    let html =
                        '<strong class="alert-title">Не удалось связаться с MAX</strong>' +
                        '<p class="alert-body">' + escapeHtml(data.error || 'Неизвестная ошибка') + '</p>';
                    if (data.hint) {
                        html += '<p class="alert-body">' + escapeHtml(data.hint) + '</p>';
                    }
                    html += formatCaDiagnostics(data);
                    apiResult.innerHTML = html;
                }
            } catch (err) {
                apiResult.className = 'api-check-result alert alert--err';
                apiResult.innerHTML =
                    '<strong class="alert-title">Ошибка запроса</strong>' +
                    '<p class="alert-body">' + escapeHtml(err.message || String(err)) + '</p>';
            } finally {
                apiBtn.disabled = false;
            }
        });
    }

    function readTokensFromStore(el) {
        if (!el) {
            return [];
        }
        if (el.tagName === 'TEXTAREA') {
            return el.value
                .split(/\r?\n/)
                .map(function (t) {
                    return t.trim();
                })
                .filter(Boolean);
        }
        const v = (el.value || '').trim();
        return v ? [v] : [];
    }

    function writeTokensToStore(el, tokens) {
        if (!el) {
            return;
        }
        if (el.tagName === 'TEXTAREA') {
            el.value = tokens.join('\n');
        } else {
            el.value = tokens[0] || '';
        }
        el.dispatchEvent(new Event('input', { bubbles: true }));
    }

    function formatTokenPreview(token) {
        if (!token) {
            return '';
        }
        if (token.length <= 28) {
            return token;
        }
        return token.slice(0, 14) + '…' + token.slice(-10);
    }

    function renderMediaTokenField(fieldRoot) {
        if (!fieldRoot) {
            return;
        }
        const targetId = fieldRoot.getAttribute('data-target-id') || '';
        const store = targetId ? document.getElementById(targetId) : null;
        const list = fieldRoot.querySelector('.js-media-token-list');
        if (!store || !list) {
            return;
        }
        const tokens = readTokensFromStore(store);
        list.textContent = '';
        tokens.forEach(function (token, index) {
            const li = document.createElement('li');
            li.className = 'media-token-list__item';
            const code = document.createElement('code');
            code.className = 'media-token-list__code';
            code.title = token;
            code.textContent = formatTokenPreview(token);
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className =
                'btn btn--sm btn--table btn--icon-only btn--action-delete media-token-list__remove js-media-token-remove';
            btn.setAttribute('data-target-id', targetId);
            btn.setAttribute('data-token-index', String(index));
            btn.setAttribute('aria-label', 'Удалить код');
            btn.setAttribute('title', 'Удалить');
            const iconHtml = mediaTokenRemoveIconHtml();
            if (iconHtml) {
                btn.innerHTML = iconHtml;
            } else {
                btn.textContent = '×';
            }
            li.appendChild(code);
            li.appendChild(btn);
            list.appendChild(li);
        });
    }

    function renderMediaTokenFieldForStore(storeEl) {
        if (!storeEl || !storeEl.id) {
            return;
        }
        const field = document.querySelector('.js-media-token-field[data-target-id="' + storeEl.id + '"]');
        renderMediaTokenField(field);
    }

    function initMediaTokenFields() {
        document.querySelectorAll('.js-media-token-field').forEach(function (field) {
            renderMediaTokenField(field);
        });
        document.body.addEventListener('click', function (e) {
            const btn = e.target.closest('.js-media-token-remove');
            if (!btn) {
                return;
            }
            const targetId = btn.getAttribute('data-target-id') || '';
            const index = parseInt(btn.getAttribute('data-token-index') || '', 10);
            const store = targetId ? document.getElementById(targetId) : null;
            if (!store || Number.isNaN(index)) {
                return;
            }
            const tokens = readTokensFromStore(store);
            if (index < 0 || index >= tokens.length) {
                return;
            }
            tokens.splice(index, 1);
            writeTokensToStore(store, tokens);
            renderMediaTokenFieldForStore(store);
        });
    }

    function insertTokenIntoField(el, token) {
        if (!el || !token) {
            return;
        }
        if (el.tagName === 'TEXTAREA') {
            const tokens = readTokensFromStore(el);
            tokens.push(token);
            writeTokensToStore(el, tokens);
        } else {
            writeTokensToStore(el, [token]);
        }
        renderMediaTokenFieldForStore(el);
    }

    function uploadAcceptForType(type) {
        if (type === 'image') {
            return 'image/*';
        }
        if (type === 'video') {
            return 'video/*';
        }
        return '*/*';
    }

    function formatUploadApiError(j, fallback) {
        if (!j || typeof j !== 'object') {
            return fallback;
        }
        const parts = [];
        if (j.title) {
            parts.push(String(j.title));
        }
        if (j.hint) {
            parts.push(String(j.hint));
        }
        if (j.error && parts.length === 0) {
            parts.push(String(j.error));
        } else if (j.error) {
            parts.push(String(j.error));
        }
        return parts.length > 0 ? parts.join(' — ') : fallback;
    }

    function mediaTokenRemoveIconHtml() {
        const tpl = document.getElementById('tpl-media-token-remove-icon');
        return tpl && tpl.innerHTML ? tpl.innerHTML.trim() : '';
    }

    function setInlineUploadStatus(targetId, message, state) {
        const el = document.getElementById(targetId + '-upload-status');
        if (!el) {
            return;
        }
        if (!message) {
            el.hidden = true;
            el.textContent = '';
            el.classList.remove('inline-media-upload-status--err', 'inline-media-upload-status--ok', 'inline-media-upload-status--busy');
            return;
        }
        el.hidden = false;
        el.classList.remove('inline-media-upload-status--err', 'inline-media-upload-status--ok', 'inline-media-upload-status--busy');
        if (state === 'busy') {
            el.classList.add('inline-media-upload-status--busy');
            el.innerHTML =
                '<span class="inline-media-upload-status__row">' +
                '<span class="ui-spinner" aria-hidden="true"></span>' +
                '<span>' + escapeHtml(message) + '</span></span>';
        } else {
            el.textContent = message;
            if (state === 'err') {
                el.classList.add('inline-media-upload-status--err');
            } else if (state === 'ok') {
                el.classList.add('inline-media-upload-status--ok');
            }
        }
    }

    function pickFileForUpload(type) {
        return new Promise(function (resolve, reject) {
            const input = document.createElement('input');
            input.type = 'file';
            input.accept = uploadAcceptForType(type);
            input.style.cssText = 'position:fixed;left:-9999px;opacity:0';
            let settled = false;

            function settle(file) {
                if (settled) {
                    return;
                }
                settled = true;
                window.removeEventListener('focus', onWindowFocus);
                if (input.parentNode) {
                    input.remove();
                }
                if (file) {
                    resolve(file);
                } else {
                    reject(new Error('cancel'));
                }
            }

            function onWindowFocus() {
                window.setTimeout(function () {
                    if (settled) {
                        return;
                    }
                    const hasFile = input.files && input.files.length > 0 && input.files[0];
                    if (!hasFile) {
                        settle(null);
                    }
                }, 320);
            }

            input.addEventListener('change', function () {
                const file = input.files && input.files[0] ? input.files[0] : null;
                settle(file);
            });
            input.addEventListener('cancel', function () {
                settle(null);
            });
            document.body.appendChild(input);
            window.addEventListener('focus', onWindowFocus);
            input.click();
        });
    }

    function initInlineMediaUpload() {
        document.body.addEventListener('click', function (e) {
            const btn = e.target.closest('.js-inline-media-upload');
            if (!btn || btn.disabled) {
                return;
            }
            const type = btn.getAttribute('data-upload-type') || 'image';
            const targetId = btn.getAttribute('data-target-id') || '';
            const target = targetId ? document.getElementById(targetId) : null;
            if (!target) {
                return;
            }

            pickFileForUpload(type)
                .then(function (file) {
                    btn.disabled = true;
                    setInlineUploadStatus(targetId, 'Загрузка в MAX…', 'busy');
                    const fd = new FormData();
                    fd.append('type', type);
                    fd.append('file', file);
                    return fetch('upload.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (res) {
                        return res.text().then(function (text) {
                            return { ok: res.ok, text: text };
                        });
                    });
                })
                .then(function (payload) {
                    let j;
                    try {
                        j = JSON.parse(payload.text);
                    } catch (parseErr) {
                        throw new Error('Сервер вернул неожиданный ответ. Попробуйте ещё раз или обновите страницу.');
                    }
                    if (j.ok && j.token) {
                        insertTokenIntoField(target, j.token);
                        setInlineUploadStatus(targetId, 'Файл загружен, код добавлен в список.', 'ok');
                        window.setTimeout(function () {
                            setInlineUploadStatus(targetId, '', null);
                        }, 2800);
                        return;
                    }
                    setInlineUploadStatus(
                        targetId,
                        formatUploadApiError(j, 'Не удалось загрузить файл в MAX'),
                        'err'
                    );
                })
                .catch(function (err) {
                    if (err && err.message === 'cancel') {
                        setInlineUploadStatus(targetId, '', null);
                        return;
                    }
                    setInlineUploadStatus(targetId, err && err.message ? err.message : 'Ошибка загрузки', 'err');
                })
                .finally(function () {
                    btn.disabled = false;
                });
        });
    }

    function syncMenuButtonFields(block) {
        if (!block) {
            return;
        }
        const kind = block.querySelector('.js-menu-btn-kind');
        const replyMode = block.querySelector('.js-menu-btn-reply-mode');
        const linkBox = block.querySelector('.js-menu-btn-link');
        const replyBox = block.querySelector('.js-menu-btn-reply');
        const replyText = block.querySelector('.js-menu-reply-text');
        const replyUrl = block.querySelector('.js-menu-reply-url');
        const replyFile = block.querySelector('.js-menu-reply-file');
        const isLink = kind && kind.value === 'link';
        if (linkBox) {
            linkBox.hidden = !isLink;
        }
        if (replyBox) {
            replyBox.hidden = isLink;
        }
        if (!isLink && replyMode) {
            const mode = replyMode.value;
            if (replyText) {
                replyText.hidden = mode !== 'text';
            }
            if (replyUrl) {
                replyUrl.hidden = mode !== 'url';
            }
            if (replyFile) {
                replyFile.hidden = mode !== 'file';
            }
        }
    }

    function initMenuButtonFields() {
        document.querySelectorAll('.js-menu-btn-block').forEach(function (block) {
            const kindEl = block.querySelector('.js-menu-btn-kind');
            const modeEl = block.querySelector('.js-menu-btn-reply-mode');
            if (kindEl) {
                kindEl.addEventListener('change', function () {
                    syncMenuButtonFields(block);
                });
            }
            if (modeEl) {
                modeEl.addEventListener('change', function () {
                    syncMenuButtonFields(block);
                });
            }
            syncMenuButtonFields(block);
        });
    }

    function syncCatalogModeFields() {
        const modeEl = document.getElementById('catalog_mode');
        if (!modeEl) {
            return;
        }
        const mode = modeEl.value;
        document.querySelectorAll('.js-catalog-fields').forEach(function (block) {
            const blockMode = block.getAttribute('data-catalog-mode');
            block.hidden = blockMode !== mode;
        });
    }

    function syncStepEnabledUi(input) {
        const card = input.closest('.step-card');
        if (!card) {
            return;
        }
        const on = input.checked;
        const status = card.querySelector('.js-step-status');
        if (status) {
            status.textContent = on ? 'включён' : 'отключён';
            status.classList.toggle('step-status--on', on);
            status.classList.toggle('step-status--off', !on);
        }
        const body = card.querySelector('.step-body');
        if (body) {
            body.classList.toggle('step-body--disabled', !on);
        }
    }

    function initStepEnabledSwitches() {
        document.querySelectorAll('.js-step-enabled').forEach(function (input) {
            input.addEventListener('change', function () {
                syncStepEnabledUi(input);
            });
        });
    }

    const catalogModeEl = document.getElementById('catalog_mode');
    if (catalogModeEl) {
        catalogModeEl.addEventListener('change', syncCatalogModeFields);
        syncCatalogModeFields();
    }

    initMenuButtonFields();

    initStepEnabledSwitches();

    initInlineMediaUpload();

    initMediaTokenFields();

    function initUsersClientScopeFilter() {
        const scope = document.getElementById('users_client_scope');
        const picker = document.querySelector('.js-users-dealer-picker');
        if (!scope || !picker) {
            return;
        }
        const dealerSelect = picker.querySelector('select');
        function sync() {
            const on = scope.value !== 'owner';
            picker.hidden = !on;
            if (dealerSelect) {
                dealerSelect.disabled = !on;
            }
        }
        scope.addEventListener('change', sync);
        sync();
    }

    initUsersClientScopeFilter();

    function initAdminToast() {
        const dataEl = document.getElementById('adminFlashData');
        const host = document.getElementById('adminToastHost');
        if (!dataEl || !host) {
            return;
        }
        let data;
        try {
            data = JSON.parse(dataEl.textContent || '');
        } catch (err) {
            return;
        }
        if (!data || !data.message) {
            return;
        }
        const type = data.type === 'error' ? 'error' : 'ok';
        const toast = document.createElement('div');
        toast.className = 'toast toast--' + type;
        toast.setAttribute('role', type === 'error' ? 'alert' : 'status');
        toast.textContent = data.message;
        host.appendChild(toast);
        requestAnimationFrame(function () {
            toast.classList.add('toast--visible');
        });
        window.setTimeout(function () {
            toast.classList.remove('toast--visible');
            window.setTimeout(function () {
                toast.remove();
            }, 320);
        }, 4200);
    }

    initAdminToast();

    function initDealerAccountTools() {
        const form = document.getElementById('dealerCardForm');
        if (!form) {
            return;
        }
        const nameEl = document.getElementById('name');
        const loginEl = form.querySelector('.js-dealer-admin-login');
        const passEl = form.querySelector('.js-dealer-admin-password');
        const genLoginBtn = form.querySelector('.js-dealer-gen-login');
        const genPassBtn = form.querySelector('.js-dealer-gen-password');
        const accountId = parseInt(form.getAttribute('data-admin-account-id') || '0', 10);

        function randomPassword(len) {
            const chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';
            const bytes = new Uint8Array(len);
            if (window.crypto && window.crypto.getRandomValues) {
                window.crypto.getRandomValues(bytes);
            } else {
                for (let i = 0; i < len; i++) {
                    bytes[i] = Math.floor(Math.random() * 256);
                }
            }
            let out = '';
            for (let i = 0; i < len; i++) {
                out += chars[bytes[i] % chars.length];
            }
            return out;
        }

        if (genPassBtn && passEl) {
            genPassBtn.addEventListener('click', function () {
                passEl.value = randomPassword(16);
                passEl.focus();
                passEl.select();
            });
        }

        if (!genLoginBtn || !loginEl) {
            return;
        }

        genLoginBtn.addEventListener('click', function () {
            const name = nameEl ? nameEl.value.trim() : '';
            if (name === '') {
                window.alert('Сначала укажите название дилера.');
                if (nameEl) {
                    nameEl.focus();
                }
                return;
            }
            genLoginBtn.disabled = true;
            const q = new URLSearchParams({
                tab: 'dealers',
                action: 'suggest_dealer_login',
                name: name,
                account_id: String(accountId),
            });
            fetch('index.php?' + q.toString(), {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            })
                .then(function (res) {
                    return res.json();
                })
                .then(function (data) {
                    if (data && data.login) {
                        loginEl.value = data.login;
                        loginEl.focus();
                        loginEl.select();
                    }
                })
                .catch(function () {
                    window.alert('Не удалось сгенерировать логин. Повторите позже.');
                })
                .finally(function () {
                    genLoginBtn.disabled = false;
                });
        });
    }

    initDealerAccountTools();

    function initDeeplinkTagInput() {
        document.querySelectorAll('.js-deeplink-tag').forEach(function (input) {
            input.addEventListener('input', function () {
                let v = input.value.toLowerCase().replace(/[^a-z0-9._\-]/g, '');
                const max = parseInt(input.getAttribute('maxlength') || '10', 10);
                if (v.length > max) {
                    v = v.slice(0, max);
                }
                if (v !== input.value) {
                    input.value = v;
                }
            });
        });
    }

    initDeeplinkTagInput();

    function initBitrixWebhookCheck() {
        document.querySelectorAll('.js-bitrix-check-root').forEach(function (root) {
            const input = root.querySelector('.js-bitrix-webhook-url');
            const btn = root.querySelector('.js-bitrix-webhook-check');
            let status = root.nextElementSibling;
            if (!status || !status.classList.contains('js-bitrix-webhook-status')) {
                status = root.parentElement
                    ? root.parentElement.querySelector('.js-bitrix-webhook-status')
                    : null;
            }
            if (!input || !btn || !status) {
                return;
            }
            const textEl = status.querySelector('.integration-status__text');
            function setState(state, message) {
                status.setAttribute('data-state', state);
                if (textEl) {
                    textEl.textContent = message;
                }
            }
            input.addEventListener('input', function () {
                if (status.getAttribute('data-state') !== 'idle') {
                    setState('idle', 'URL изменён — нажмите «Проверить» снова');
                }
            });
            btn.addEventListener('click', async function () {
                const url = input.value.trim();
                if (url === '') {
                    setState('err', 'Сначала вставьте URL вебхука Битрикс24.');
                    input.focus();
                    return;
                }
                setState('loading', 'Проверяем связь с Битрикс24…');
                btn.disabled = true;
                try {
                    const q = new URLSearchParams({ webhook: url });
                    const res = await fetch('bitrix-check.php?' + q.toString(), {
                        credentials: 'same-origin',
                        headers: { Accept: 'application/json' },
                    });
                    const data = await res.json();
                    if (data && data.ok) {
                        const who = data.portal ? String(data.portal) : 'портал отвечает';
                        setState('ok', 'Связь есть: ' + who);
                    } else {
                        setState('err', data && data.error ? String(data.error) : 'Не удалось проверить вебхук');
                    }
                } catch (err) {
                    setState('err', err.message || 'Ошибка запроса');
                } finally {
                    btn.disabled = false;
                }
            });
        });
    }

    initBitrixWebhookCheck();

    function initMaxChatsPickers() {
        document.querySelectorAll('.js-max-chats-picker').forEach(function (root) {
            const loadBtn = root.querySelector('.js-max-chats-load');
            const listEl = root.querySelector('.max-chats-picker__list');
            const panelEl = root.querySelector('.max-chats-picker__panel');
            const countEl = root.querySelector('.js-max-chats-count');
            const statusEl = root.querySelector('.js-max-chats-status');
            const targetId = root.getAttribute('data-target-input') || '';
            const targetInput = targetId !== '' ? document.getElementById(targetId) : null;
            if (!loadBtn || !listEl) {
                return;
            }
            function setStatus(text, mode) {
                if (!statusEl) {
                    return;
                }
                if (!text) {
                    statusEl.hidden = true;
                    statusEl.textContent = '';
                    return;
                }
                statusEl.hidden = false;
                statusEl.textContent = text;
                const extra = mode === 'err' ? ' max-chats-picker__status--err'
                    : mode === 'ok' ? ' max-chats-picker__status--ok' : '';
                statusEl.className = 'field-hint js-max-chats-status' + extra;
            }
            function setCount(n) {
                if (!countEl) {
                    return;
                }
                if (n <= 0) {
                    countEl.hidden = true;
                    countEl.textContent = '';
                    return;
                }
                countEl.hidden = false;
                const word = n === 1 ? 'чат' : n < 5 ? 'чата' : 'чатов';
                countEl.textContent = n + ' ' + word;
            }
            loadBtn.addEventListener('click', async function () {
                loadBtn.disabled = true;
                setStatus('Загружаем список чатов…', '');
                if (panelEl) {
                    panelEl.hidden = true;
                }
                setCount(0);
                listEl.innerHTML = '';
                try {
                    let fetchUrl = 'max-chats.php';
                    if (targetInput) {
                        const probeRaw = String(targetInput.value || '').trim();
                        const probeNum = parseInt(probeRaw, 10);
                        if (probeRaw !== '' && !Number.isNaN(probeNum) && probeNum !== 0) {
                            fetchUrl += '?probe=' + encodeURIComponent(probeRaw);
                        }
                    }
                    const res = await fetch(fetchUrl, {
                        credentials: 'same-origin',
                        headers: { Accept: 'application/json' },
                    });
                    const data = await res.json();
                    if (!data || !data.ok) {
                        setStatus(data && data.error ? data.error : 'Не удалось получить список', 'err');
                        return;
                    }
                    if (data.warning) {
                        setStatus(data.warning, 'err');
                    } else if (data.hint) {
                        setStatus(data.hint, 'ok');
                    } else {
                        setStatus('');
                    }
                    const chats = Array.isArray(data.chats) ? data.chats : [];
                    if (chats.length === 0) {
                        setStatus('Чатов нет. Добавьте бота в группу MAX и обновите список.', 'ok');
                        return;
                    }
                    const head = document.createElement('li');
                    head.className = 'ui-list__head';
                    head.setAttribute('aria-hidden', 'true');
                    head.innerHTML = '<span>Группа</span><span>chat_id</span><span>Действие</span>';
                    listEl.appendChild(head);
                    chats.forEach(function (chat) {
                        const id = String(chat.chat_id);
                        const title = chat.title ? String(chat.title) : 'Без названия';
                        const li = document.createElement('li');
                        li.className = 'ui-list__row';
                        const name = document.createElement('span');
                        name.className = 'ui-list__title';
                        name.textContent = title;
                        const code = document.createElement('code');
                        code.className = 'ui-code';
                        code.textContent = id;
                        const actionWrap = document.createElement('span');
                        actionWrap.className = 'ui-list__action';
                        const action = document.createElement('button');
                        action.type = 'button';
                        action.className = 'btn btn--sm btn--ghost';
                        action.textContent = targetInput ? 'Вставить' : 'Копировать';
                        action.addEventListener('click', function () {
                            if (targetInput) {
                                targetInput.value = id;
                                targetInput.dispatchEvent(new Event('input', { bubbles: true }));
                                targetInput.focus();
                                action.textContent = 'Готово';
                                window.setTimeout(function () {
                                    action.textContent = 'Вставить';
                                }, 1200);
                            } else if (navigator.clipboard && navigator.clipboard.writeText) {
                                navigator.clipboard.writeText(id);
                                action.textContent = 'Скопировано';
                                window.setTimeout(function () {
                                    action.textContent = 'Копировать';
                                }, 1500);
                            }
                        });
                        actionWrap.appendChild(action);
                        li.appendChild(name);
                        li.appendChild(code);
                        li.appendChild(actionWrap);
                        listEl.appendChild(li);
                    });
                    setCount(chats.length);
                    if (panelEl) {
                        panelEl.hidden = false;
                    }
                } catch (err) {
                    setStatus(err.message || 'Ошибка запроса', 'err');
                } finally {
                    loadBtn.disabled = false;
                }
            });
        });
    }

    initMaxChatsPickers();

    document.querySelectorAll('.js-bot-webhook-secret-gen').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const input = document.querySelector('.js-bot-webhook-secret');
            if (!input) {
                return;
            }
            const chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789_-';
            let s = '';
            for (let i = 0; i < 32; i++) {
                s += chars[Math.floor(Math.random() * chars.length)];
            }
            input.value = s;
            input.type = 'text';
            window.setTimeout(function () {
                input.type = 'password';
            }, 3000);
        });
    });

    function randomPassword(len) {
        const chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';
        const bytes = new Uint8Array(len);
        if (window.crypto && window.crypto.getRandomValues) {
            window.crypto.getRandomValues(bytes);
        } else {
            for (let i = 0; i < len; i++) {
                bytes[i] = Math.floor(Math.random() * 256);
            }
        }
        let out = '';
        for (let i = 0; i < len; i++) {
            out += chars[bytes[i] % chars.length];
        }
        return out;
    }

    function initSettingsAccountTools() {
        const form = document.getElementById('settingsAccountForm');
        if (!form) {
            return;
        }
        const passEl = form.querySelector('.js-settings-new-password');
        const confirmEl = form.querySelector('.js-settings-new-password-confirm');
        const genBtn = form.querySelector('.js-settings-gen-password');
        if (!genBtn || !passEl) {
            return;
        }
        genBtn.addEventListener('click', function () {
            const value = randomPassword(16);
            passEl.value = value;
            if (confirmEl) {
                confirmEl.value = value;
            }
            passEl.focus();
            passEl.select();
        });
    }

    initSettingsAccountTools();

    function copyTextToClipboard(text) {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            return navigator.clipboard.writeText(text);
        }
        return new Promise(function (resolve, reject) {
            const ta = document.createElement('textarea');
            ta.value = text;
            ta.setAttribute('readonly', '');
            ta.style.position = 'fixed';
            ta.style.left = '-9999px';
            document.body.appendChild(ta);
            ta.select();
            try {
                if (document.execCommand('copy')) {
                    resolve();
                } else {
                    reject(new Error('copy failed'));
                }
            } catch (err) {
                reject(err);
            } finally {
                document.body.removeChild(ta);
            }
        });
    }

    function initCopyTextButtons() {
        document.querySelectorAll('.js-copy-text').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const text = btn.getAttribute('data-copy') || '';
                if (text === '') {
                    return;
                }
                const label = btn.getAttribute('aria-label') || '';
                copyTextToClipboard(text)
                    .then(function () {
                        btn.setAttribute('aria-label', 'Скопировано');
                        btn.title = 'Скопировано';
                        btn.classList.add('is-copied');
                        window.setTimeout(function () {
                            btn.setAttribute('aria-label', label || 'Скопировать');
                            btn.title = label || 'Скопировать';
                            btn.classList.remove('is-copied');
                        }, 1500);
                    })
                    .catch(function () {
                        window.alert('Не удалось скопировать. Выделите ссылку вручную.');
                    });
            });
        });
    }

    initCopyTextButtons();
})();
