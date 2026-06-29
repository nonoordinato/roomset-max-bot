(function () {
    'use strict';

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

    function uploadHintForType(type) {
        if (type === 'image') {
            return 'Вставьте этот код в поле «Код фото» в форме ниже.';
        }
        if (type === 'video') {
            return 'Вставьте этот код в поле «Код видео» в форме ниже.';
        }
        return 'Вставьте этот код в поле «Код документа» в форме ниже.';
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

    document.querySelectorAll('.js-upload-form').forEach(function (form) {
        const resultId = form.getAttribute('data-result-id');
        const copyId = form.getAttribute('data-copy-id');
        const resultEl = resultId ? document.getElementById(resultId) : null;
        const copyBtn = copyId ? document.getElementById(copyId) : null;
        const typeEl = form.querySelector('.js-upload-type');
        const fileEl = form.querySelector('.js-upload-file');
        let lastToken = '';

        if (copyBtn) {
            copyBtn.addEventListener('click', async function () {
                if (!lastToken) {
                    return;
                }
                try {
                    await navigator.clipboard.writeText(lastToken);
                    copyBtn.textContent = 'Скопировано';
                    setTimeout(function () {
                        copyBtn.textContent = 'Скопировать код';
                    }, 2000);
                } catch (err) {
                    copyBtn.textContent = 'Не удалось скопировать';
                }
            });
        }

        form.addEventListener('submit', async function (e) {
            e.preventDefault();
            if (!resultEl || !fileEl || !fileEl.files || !fileEl.files[0]) {
                return;
            }
            lastToken = '';
            if (copyBtn) {
                copyBtn.hidden = true;
            }
            resultEl.className = 'upload-result js-upload-result';
            resultEl.textContent = 'Загрузка в MAX…';
            const type = typeEl ? typeEl.value : 'image';
            const fd = new FormData();
            fd.append('type', type);
            fd.append('file', fileEl.files[0]);
            try {
                const res = await fetch('upload.php', { method: 'POST', body: fd, credentials: 'same-origin' });
                const text = await res.text();
                let display = text;
                try {
                    const j = JSON.parse(text);
                    if (j.ok && j.token) {
                        lastToken = j.token;
                        display =
                            'Код вложения (скопируйте и вставьте в форму):\n\n' +
                            j.token +
                            '\n\n' +
                            uploadHintForType(type);
                        resultEl.className = 'upload-result js-upload-result upload-result--ok';
                        if (copyBtn) {
                            copyBtn.hidden = false;
                        }
                    } else if (j.error) {
                        const parts = [j.title || 'Не удалось загрузить'];
                        if (j.hint) {
                            parts.push(j.hint);
                        }
                        parts.push('', j.error);
                        display = parts.join('\n');
                        resultEl.className = 'upload-result js-upload-result upload-result--err';
                    }
                } catch (parseErr) {
                    resultEl.className = 'upload-result js-upload-result upload-result--err';
                }
                resultEl.textContent = display;
            } catch (err) {
                resultEl.className = 'upload-result js-upload-result upload-result--err';
                resultEl.textContent = 'Ошибка: ' + (err.message || String(err));
            }
        });
    });
})();
