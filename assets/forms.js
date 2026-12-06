/**
 * Juslintek Forms — front-end submission handler.
 * Progressively enhances [juslintek_form] / [juslintek-form] forms with AJAX
 * submission, cache-safe nonce refresh, inline validation feedback and
 * optional reCAPTCHA v3 token injection.
 */
(function () {
    'use strict';

    var cfg = window.JuslintekForms || {};

    function feedback(form, message, isError) {
        var box = form.querySelector('.juslintek-form-feedback');
        if (!box) {
            return;
        }
        box.textContent = message || '';
        box.classList.toggle('is-error', !!isError);
        box.classList.toggle('is-success', !isError && !!message);
    }

    function clearErrors(form) {
        form.querySelectorAll('.juslintek-form-field.has-error').forEach(function (el) {
            el.classList.remove('has-error');
        });
    }

    function showFieldErrors(form, errors) {
        Object.keys(errors || {}).forEach(function (key) {
            var input = form.querySelector('[name="' + key + '"], [name="' + key + '[]"]');
            if (input) {
                var field = input.closest('.juslintek-form-field');
                if (field) {
                    field.classList.add('has-error');
                }
            }
        });
    }

    function setSubmitting(form, busy) {
        var button = form.querySelector('.juslintek-form-submit');
        if (!button) {
            return;
        }
        if (busy) {
            if (!button.dataset.label) {
                button.dataset.label = button.textContent;
            }
            button.disabled = true;
            button.textContent = (cfg.i18n && cfg.i18n.sending) || 'Sending…';
        } else {
            button.disabled = false;
            button.textContent = button.dataset.label || 'Submit';
        }
    }

    function fetchFreshNonce() {
        if (!cfg.nonceUrl || !window.fetch) {
            return Promise.resolve(null);
        }
        return fetch(cfg.nonceUrl, {
            method: 'GET',
            credentials: 'same-origin',
            cache: 'no-store'
        })
            .then(function (r) {
                return r.ok ? r.json() : null;
            })
            .then(function (res) {
                return res && typeof res.nonce === 'string' && res.nonce ? res.nonce : null;
            })
            .catch(function () {
                return null;
            });
    }

    function applyNonce(form, nonce) {
        if (!nonce) {
            return;
        }
        var fieldName = cfg.nonceField || '_juslintek_form_nonce';
        var input = form.querySelector('[name="' + fieldName + '"]');
        if (input) {
            input.value = nonce;
            input.defaultValue = nonce;
        }
    }

    function executeRecaptcha(form) {
        var needsCaptcha = form.getAttribute('data-recaptcha') === '1' && cfg.recaptchaSiteKey && window.grecaptcha;
        if (!needsCaptcha) {
            return Promise.resolve();
        }
        return new Promise(function (resolve) {
            window.grecaptcha.ready(function () {
                Promise.resolve(window.grecaptcha.execute(cfg.recaptchaSiteKey, { action: 'submit' }))
                    .then(function (token) {
                        var input = form.querySelector('[name="juslintek_form_recaptcha_token"]');
                        if (input && typeof token === 'string') {
                            input.value = token;
                        }
                        resolve();
                    })
                    .catch(function () {
                        resolve();
                    });
            });
        });
    }

    function postSubmission(form, allowRetry) {
        var data = new FormData(form);
        data.append('action', cfg.action || 'juslintek_form_submit');
        data.append('form_id', form.getAttribute('data-form-id'));

        return fetch(cfg.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' })
            .then(function (r) {
                return r.json()
                    .catch(function () { return null; })
                    .then(function (res) {
                        return { status: r.status, res: res };
                    });
            })
            .then(function (payload) {
                if (payload.status === 403 && allowRetry && cfg.nonceUrl) {
                    return fetchFreshNonce().then(function (nonce) {
                        if (!nonce) {
                            return payload;
                        }
                        applyNonce(form, nonce);
                        return postSubmission(form, false);
                    });
                }
                return payload;
            });
    }

    function handleSubmit(e) {
        var form = e.target;
        if (!form.classList || !form.classList.contains('juslintek-form')) {
            return;
        }
        e.preventDefault();
        clearErrors(form);
        setSubmitting(form, true);

        fetchFreshNonce()
            .then(function (nonce) {
                applyNonce(form, nonce);
                return executeRecaptcha(form);
            })
            .then(function () {
                return postSubmission(form, true);
            })
            .then(function (payload) {
                var res = payload && payload.res;
                clearErrors(form);
                if (res && res.success) {
                    form.reset();
                    evaluateConditional(form);
                    feedback(form, res.data && res.data.message, false);
                } else {
                    var d = (res && res.data) || {};
                    feedback(form, d.message || (cfg.i18n && cfg.i18n.error), true);
                    showFieldErrors(form, d.errors);
                }
            })
            .catch(function () {
                feedback(form, (cfg.i18n && cfg.i18n.error) || 'Error', true);
            })
            .finally(function () {
                setSubmitting(form, false);
            });
    }

    document.addEventListener('submit', handleSubmit, false);

    // --- Conditional fields -------------------------------------------------
    // Evaluates data-juslintek-cond-* rules rendered by Renderer::render_field
    // and shows/hides each field accordingly. Hidden fields are disabled so
    // their inputs are excluded from the submission (mirroring the server's
    // required-validation skip).

    function condWrappers(form) {
        return Array.prototype.slice.call(form.querySelectorAll('[data-juslintek-cond-field]'));
    }

    function wrapperValues(wrapper) {
        var out = [];
        if (!wrapper) {
            return out;
        }
        Array.prototype.forEach.call(wrapper.querySelectorAll('input, select, textarea'), function (inp) {
            var type = (inp.type || '').toLowerCase();
            if (type === 'checkbox' || type === 'radio') {
                if (inp.checked) {
                    out.push(inp.value);
                }
            } else if (inp.tagName === 'SELECT' && inp.multiple) {
                Array.prototype.forEach.call(inp.options, function (opt) {
                    if (opt.selected) {
                        out.push(opt.value);
                    }
                });
            } else {
                out.push(inp.value);
            }
        });
        return out.map(function (s) { return (s == null ? '' : String(s)).trim(); });
    }

    function ruleMatches(op, values, needle) {
        needle = (needle == null ? '' : String(needle)).trim();
        if (op === 'is') {
            return values.indexOf(needle) !== -1;
        }
        if (op === 'is_not') {
            return values.indexOf(needle) === -1;
        }
        if (op === 'contains') {
            if (needle === '') {
                return false;
            }
            for (var i = 0; i < values.length; i++) {
                if (values[i].indexOf(needle) !== -1) {
                    return true;
                }
            }
            return false;
        }
        return true;
    }

    function setFieldVisible(wrapper, show) {
        wrapper.hidden = !show;
        wrapper.style.display = show ? '' : 'none';
        if (show) {
            wrapper.removeAttribute('aria-hidden');
        } else {
            wrapper.setAttribute('aria-hidden', 'true');
        }
        Array.prototype.forEach.call(wrapper.querySelectorAll('input, select, textarea'), function (inp) {
            inp.disabled = !show;
        });
    }

    function evaluateConditional(form) {
        var wrappers = condWrappers(form);
        if (!wrappers.length) {
            return;
        }

        // Settle iteratively so chained rules resolve; bounded by field count
        // so a circular rule set just settles instead of looping forever.
        var vis = {};
        var max = wrappers.length + 1;
        var pass, i;
        for (pass = 0; pass < max; pass++) {
            var changed = false;
            for (i = 0; i < wrappers.length; i++) {
                var w = wrappers[i];
                var ctrlKey = w.getAttribute('data-juslintek-cond-field');
                var ctrl = ctrlKey ? form.querySelector('[data-juslintek-key="' + ctrlKey + '"]') : null;
                var values;
                if (!ctrl) {
                    values = [];
                } else {
                    var ctrlOwnKey = ctrl.getAttribute('data-juslintek-key');
                    // A controlling field that is itself hidden counts as empty.
                    values = (ctrlOwnKey && vis[ctrlOwnKey] === false) ? [] : wrapperValues(ctrl);
                }
                var matched = ruleMatches(w.getAttribute('data-juslintek-cond-op'), values, w.getAttribute('data-juslintek-cond-value'));
                var show = (w.getAttribute('data-juslintek-cond-action') === 'hide') ? !matched : matched;
                var ownKey = w.getAttribute('data-juslintek-key');
                if (vis[ownKey] !== show) {
                    vis[ownKey] = show;
                    changed = true;
                }
            }
            if (!changed) {
                break;
            }
        }

        for (i = 0; i < wrappers.length; i++) {
            setFieldVisible(wrappers[i], vis[wrappers[i].getAttribute('data-juslintek-key')] !== false);
        }
    }

    function initConditional(form) {
        if (!condWrappers(form).length) {
            return;
        }
        evaluateConditional(form);
        form.addEventListener('input', function () { evaluateConditional(form); });
        form.addEventListener('change', function () { evaluateConditional(form); });
    }

    function initAllConditional() {
        Array.prototype.forEach.call(document.querySelectorAll('.juslintek-form'), initConditional);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAllConditional);
    } else {
        initAllConditional();
    }
})();
