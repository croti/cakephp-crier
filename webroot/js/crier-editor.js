/*!
 * Crier block editor: add, sort, duplicate and remove block cards; Quill
 * for text fields. The cards are normal form controls rendered by the
 * server (BlockEditorHelper), so the form posts them in screen order.
 */
(function () {
    'use strict';

    var TOOLBARS = {
        rich: [['bold', 'italic', 'underline', 'strike'], ['link', 'code'], [{ list: 'ordered' }, { list: 'bullet' }], ['clean']],
        inline: [['bold', 'italic', 'link', 'code'], ['clean']]
    };
    var FORMATS = {
        rich: ['bold', 'italic', 'underline', 'strike', 'link', 'code', 'list'],
        inline: ['bold', 'italic', 'link', 'code']
    };

    /**
     * Quill on a text field; the hidden textarea keeps the HTML for the post.
     */
    function mountRichtext(textarea) {
        if (!window.Quill || textarea.hasAttribute('data-crier-mounted')) {
            return;
        }
        var mode = textarea.getAttribute('data-crier-richtext') === 'inline' ? 'inline' : 'rich';
        textarea.setAttribute('data-crier-mounted', '');
        var holder = document.createElement('div');
        holder.className = 'crier-richtext crier-richtext-' + mode;
        var area = document.createElement('div');
        holder.appendChild(area);
        textarea.insertAdjacentElement('afterend', holder);
        textarea.hidden = true;

        var quill = new window.Quill(area, {
            theme: 'snow',
            modules: { toolbar: TOOLBARS[mode] },
            formats: FORMATS[mode]
        });
        if (textarea.value.trim() !== '') {
            quill.setContents(quill.clipboard.convert({ html: textarea.value }), 'silent');
        }
        var label = textarea.id ? document.querySelector('label[for="' + textarea.id + '"]') : null;
        if (label) {
            quill.root.setAttribute('aria-label', label.textContent.trim());
            label.addEventListener('click', function (event) {
                event.preventDefault();
                quill.focus();
            });
        }
        var sync = function () {
            // Quill gives links target="_blank"; the editor has no choice for
            // that, so links open as usual.
            textarea.value = quill.getText().trim() === '' ? '' : quill.getSemanticHTML()
                .replace(/&nbsp;/g, ' ')
                .replace(/ (target="_blank"|rel="noopener noreferrer")/g, '');
        };
        quill.on('text-change', sync);
        textarea.crierQuill = quill;
        textarea.crierSync = sync;
    }

    function syncAll(root) {
        root.querySelectorAll('textarea[data-crier-mounted]').forEach(function (textarea) {
            if (textarea.crierSync) {
                textarea.crierSync();
            }
        });
    }

    /**
     * Text of a card for its collapsed header: the first filled field.
     */
    function summary(card) {
        var controls = card.querySelectorAll('.crier-card-body input[type=text], .crier-card-body textarea');
        for (var i = 0; i < controls.length; i++) {
            var div = document.createElement('div');
            div.innerHTML = controls[i].value.replace(/<br\s*\/?>|<\/(p|li|h[1-6])>/gi, ' $&');
            var text = (div.textContent || '').replace(/\s+/g, ' ').trim();
            if (text !== '') {
                return text.length > 80 ? text.slice(0, 79) + '…' : text;
            }
        }
        return '';
    }

    function hasContent(card) {
        syncAll(card);
        return summary(card) !== '';
    }

    function Editor(root) {
        this.root = root;
        this.list = root.querySelector('[data-crier-list]');
        this.empty = root.querySelector('[data-crier-empty]');
        this.home = root.querySelector('[data-crier-home]');
        this.pickerWrap = root.querySelector('[data-crier-picker-wrap]');
        this.picker = root.querySelector('[data-crier-picker]');
        this.toggle = root.querySelector('[data-crier-picker-toggle]');
        this.placeholder = root.getAttribute('data-crier-placeholder');
        this.next = parseInt(root.getAttribute('data-crier-next'), 10) || 0;
        this.insertAfter = null;

        root.querySelectorAll('[data-crier-list] textarea[data-crier-richtext]').forEach(mountRichtext);
        this.bind();
        if (window.Sortable) {
            window.Sortable.create(this.list, {
                handle: '[data-crier-handle]',
                draggable: '[data-crier-card]',
                animation: 150
            });
        }
        var form = root.closest('form');
        if (form) {
            form.addEventListener('submit', function () {
                syncAll(root);
            });
        }
    }

    Editor.prototype.bind = function () {
        var self = this;
        this.root.addEventListener('click', function (event) {
            var add = event.target.closest('[data-crier-add]');
            if (add && self.root.contains(add)) {
                self.add(add.getAttribute('data-crier-add'));
                return;
            }
            if (event.target.closest('[data-crier-picker-toggle]')) {
                self.openPicker(null);
                return;
            }
            var tool = event.target.closest('[data-crier-action]');
            if (tool && self.root.contains(tool)) {
                self.action(tool.getAttribute('data-crier-action'), tool.closest('[data-crier-card]'), tool);
            }
        });
        document.addEventListener('click', function (event) {
            if (!self.picker.hidden && !self.pickerWrap.contains(event.target)
                && !event.target.closest('[data-crier-action="insert"]')) {
                self.closePicker();
            }
        });
        this.root.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !self.picker.hidden) {
                self.closePicker(true);
            }
        });
    };

    /**
     * Opens the type picker: at the end, or below a card.
     */
    Editor.prototype.openPicker = function (afterCard) {
        if (!this.picker.hidden && this.insertAfter === afterCard) {
            this.closePicker(true);
            return;
        }
        this.insertAfter = afterCard;
        if (afterCard) {
            afterCard.insertAdjacentElement('afterend', this.pickerWrap);
            this.pickerWrap.classList.add('crier-picker-inline');
        } else {
            this.home.insertAdjacentElement('afterbegin', this.pickerWrap);
            this.pickerWrap.classList.remove('crier-picker-inline');
        }
        this.picker.hidden = false;
        this.toggle.setAttribute('aria-expanded', 'true');
        var first = this.picker.querySelector('[data-crier-add]');
        if (first) {
            first.focus();
        }
    };

    Editor.prototype.closePicker = function (focusBack) {
        this.picker.hidden = true;
        this.toggle.setAttribute('aria-expanded', 'false');
        var after = this.insertAfter;
        this.home.insertAdjacentElement('afterbegin', this.pickerWrap);
        this.pickerWrap.classList.remove('crier-picker-inline');
        this.insertAfter = null;
        if (focusBack) {
            (after ? after.querySelector('[data-crier-action="insert"]') : this.toggle).focus();
        }
    };

    /**
     * A new card from the type's template, with a free index.
     */
    Editor.prototype.create = function (type) {
        var template = this.root.querySelector('template[data-crier-template="' + type + '"]');
        if (!template) {
            return null;
        }
        var index = String(this.next++);
        var html = template.innerHTML.split(this.placeholder).join(index);
        var wrap = document.createElement('div');
        wrap.innerHTML = html.trim();
        return wrap.firstElementChild;
    };

    Editor.prototype.add = function (type) {
        var card = this.create(type);
        if (!card) {
            return;
        }
        var after = this.insertAfter;
        this.closePicker();
        if (after && after.parentNode === this.list) {
            after.insertAdjacentElement('afterend', card);
        } else {
            this.list.appendChild(card);
        }
        this.ready(card);
    };

    /**
     * Mounts editors, updates the empty note and focuses the first field.
     */
    Editor.prototype.ready = function (card) {
        card.querySelectorAll('textarea[data-crier-richtext]').forEach(mountRichtext);
        this.update();
        card.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        var rich = card.querySelector('textarea[data-crier-mounted]');
        var first = card.querySelector('.crier-card-body input:not([type=hidden]), .crier-card-body select, .crier-card-body textarea:not([hidden])');
        if (rich && rich.crierQuill && (!first || rich.compareDocumentPosition(first) & Node.DOCUMENT_POSITION_FOLLOWING)) {
            rich.crierQuill.focus();
        } else if (first) {
            first.focus();
        } else {
            card.querySelector('[data-crier-action="remove"]').focus();
        }
    };

    Editor.prototype.update = function () {
        this.empty.hidden = this.list.querySelector('[data-crier-card]') !== null;
    };

    Editor.prototype.action = function (action, card, button) {
        if (!card) {
            return;
        }
        if (action === 'up' && card.previousElementSibling) {
            this.list.insertBefore(card, card.previousElementSibling);
            button.focus();
        } else if (action === 'down' && card.nextElementSibling) {
            this.list.insertBefore(card.nextElementSibling, card);
            button.focus();
        } else if (action === 'insert') {
            this.openPicker(card);
        } else if (action === 'duplicate') {
            this.duplicate(card);
        } else if (action === 'collapse') {
            this.collapse(card, button);
        } else if (action === 'remove') {
            if (hasContent(card) && !window.confirm(this.root.getAttribute('data-crier-confirm'))) {
                return;
            }
            var next = card.nextElementSibling || card.previousElementSibling;
            card.remove();
            this.update();
            (next ? next.querySelector('[data-crier-action="remove"]') : this.toggle).focus();
        }
    };

    /**
     * A new card of the same type with the same values (and a new id).
     */
    Editor.prototype.duplicate = function (card) {
        syncAll(card);
        var copy = this.create(card.getAttribute('data-crier-type'));
        if (!copy) {
            return;
        }
        card.querySelectorAll('[data-crier-field]').forEach(function (field) {
            var name = field.getAttribute('data-crier-field');
            var target = copy.querySelector('[data-crier-field="' + name + '"]');
            if (!target) {
                return;
            }
            var from = field.querySelectorAll('input:not([type=hidden]), select, textarea');
            var to = target.querySelectorAll('input:not([type=hidden]), select, textarea');
            from.forEach(function (control, i) {
                if (!to[i]) {
                    return;
                }
                if (control.type === 'checkbox') {
                    to[i].checked = control.checked;
                } else {
                    to[i].value = control.value;
                }
            });
        });
        card.insertAdjacentElement('afterend', copy);
        this.ready(copy);
    };

    Editor.prototype.collapse = function (card, button) {
        syncAll(card);
        var collapsed = card.classList.toggle('crier-card-collapsed');
        card.querySelector('[data-crier-summary]').textContent = collapsed ? summary(card) : '';
        button.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
    };

    function init() {
        document.querySelectorAll('[data-crier-editor]').forEach(function (root) {
            if (!root.crierEditor) {
                root.crierEditor = new Editor(root);
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
    window.CrierEditor = { init: init };
}());
