/**
 * Crier: automatic saves of the post form.
 *
 * A form with `data-crier-autosave` (JSON: interval in seconds, warn, texts)
 * is sent in the background to its own address with the header
 * `X-Crier-Autosave` whenever it changed since the last time; the server
 * keeps it without saving the post. Also when the page is hidden (another
 * tab, closing). Leaving the page with changes asks first (`warn`).
 *
 * The block editor fills its fields on the event `crier:collect`.
 */
(function () {
    'use strict';

    function serialize(form) {
        form.dispatchEvent(new CustomEvent('crier:collect'));
        var parts = [];
        new FormData(form).forEach(function (value, key) {
            if (typeof value !== 'string' || key === '_csrfToken' || key.indexOf('_Token') === 0) {
                return;
            }
            parts.push(encodeURIComponent(key) + '=' + encodeURIComponent(value));
        });

        return parts.join('&');
    }

    function Autosave(form) {
        var options = {};
        try {
            options = JSON.parse(form.getAttribute('data-crier-autosave') || '{}');
        } catch (e) {
            options = {};
        }
        this.form = form;
        this.texts = options.texts || {};
        this.status = form.querySelector('[data-crier-autosave-status]');
        this.busy = false;
        this.submitting = false;
        this.initial = null;
        this.last = null;

        var self = this;
        // Once the page is loaded: the editor and the tag input (deferred
        // scripts, too) have set up their fields by then.
        var start = function () {
            window.setTimeout(function () {
                self.initial = self.last = serialize(form);
                self.timer = window.setInterval(function () {
                    self.save(false);
                }, Math.max(5, Number(options.interval) || 30) * 1000);
            }, 0);
        };
        if (document.readyState === 'complete') {
            start();
        } else {
            window.addEventListener('load', start);
        }
        form.addEventListener('submit', function () {
            self.submitting = true;
            window.clearInterval(self.timer);
        });
        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'hidden') {
                self.save(true);
            }
        });
        if (options.warn) {
            window.addEventListener('beforeunload', function (event) {
                if (!self.submitting && self.initial !== null && serialize(form) !== self.initial) {
                    event.preventDefault();
                    event.returnValue = '';
                }
            });
        }
    }

    Autosave.prototype.save = function (leaving) {
        if (this.busy || this.submitting || this.initial === null) {
            return;
        }
        var current = serialize(this.form);
        if (current === this.last) {
            return;
        }
        var self = this;
        this.busy = true;
        this.show(this.texts.saving, false);
        window.fetch(this.form.getAttribute('action') || window.location.href, {
            method: 'POST',
            body: new FormData(this.form),
            credentials: 'same-origin',
            keepalive: !!leaving,
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-Crier-Autosave': '1'
            }
        }).then(function (response) {
            return response.json().catch(function () {
                return {};
            }).then(function (data) {
                if (!response.ok || !data.saved) {
                    throw new Error(data.message || '');
                }
                return data;
            });
        }).then(function (data) {
            self.last = current;
            self.show(data.message || '', false);
        }).catch(function () {
            self.show(self.texts.failed, true);
        }).then(function () {
            self.busy = false;
        });
    };

    Autosave.prototype.show = function (text, failed) {
        if (!this.status) {
            return;
        }
        this.status.textContent = text || '';
        this.status.classList.toggle('text-danger', !!failed);
        this.status.classList.toggle('text-body-secondary', !failed);
    };

    function init() {
        document.querySelectorAll('form[data-crier-autosave]').forEach(function (form) {
            if (!form.crierAutosave) {
                form.crierAutosave = new Autosave(form);
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
    window.CrierAutosave = { init: init };
}());
