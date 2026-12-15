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

    /**
     * Cards directly in a list (not those inside their columns).
     */
    function cardsOf(list) {
        return Array.prototype.filter.call(list.children, function (child) {
            return child.hasAttribute('data-crier-card');
        });
    }

    function siblingCard(card, forward) {
        var node = forward ? card.nextElementSibling : card.previousElementSibling;
        while (node && !node.hasAttribute('data-crier-card')) {
            node = forward ? node.nextElementSibling : node.previousElementSibling;
        }
        return node;
    }

    /**
     * Name prefix of a card's controls: `blocks[3]` or, in a column,
     * `blocks[3][data][columns][0][blocks][1]`.
     */
    function prefixOf(card) {
        var type = card.querySelector(':scope > input[name$="[type]"]');
        return type ? type.name.slice(0, -'[type]'.length) : null;
    }

    function rename(card, prefix) {
        var from = prefixOf(card);
        if (from === null || from === prefix) {
            return;
        }
        card.querySelectorAll('[name]').forEach(function (control) {
            if (control.name === from || control.name.indexOf(from + '[') === 0) {
                control.name = prefix + control.name.slice(from.length);
            }
        });
    }

    /**
     * The columns of a container card, and the controls that belong to the
     * card itself (not to the cards in its columns).
     */
    function slotsOf(card) {
        var body = card.querySelector(':scope > .crier-card-body');
        var slots = body ? body.querySelector(':scope > [data-crier-slots]') : null;
        return slots ? Array.prototype.slice.call(slots.querySelectorAll(':scope > [data-crier-slot]')) : [];
    }

    function ownFields(card) {
        return Array.prototype.filter.call(card.querySelectorAll('[data-crier-field]'), function (field) {
            return field.closest('[data-crier-card]') === card;
        });
    }

    var editors = 0;

    function Editor(root) {
        this.root = root;
        this.name = root.getAttribute('data-crier-name') || 'blocks';
        this.list = root.querySelector('[data-crier-list]');
        this.empty = root.querySelector('[data-crier-empty]');
        this.home = root.querySelector('[data-crier-home]');
        this.pickerWrap = root.querySelector('[data-crier-picker-wrap]');
        this.picker = root.querySelector('[data-crier-picker]');
        this.toggle = root.querySelector('[data-crier-picker-toggle]');
        this.placeholder = root.getAttribute('data-crier-placeholder');
        this.next = parseInt(root.getAttribute('data-crier-next'), 10) || 0;
        this.group = 'crier-' + (++editors);
        this.target = null;

        root.querySelectorAll('[data-crier-list] textarea[data-crier-richtext]').forEach(mountRichtext);
        this.bind();
        this.sortable(this.list);
        var self = this;
        root.querySelectorAll('[data-crier-list] [data-crier-slot-list]').forEach(function (list) {
            self.sortable(list);
        });
        var form = root.closest('form');
        if (form) {
            var collect = function () {
                syncAll(root);
                self.names();
            };
            form.addEventListener('submit', collect);
            // Automatic saves read the form without sending it.
            form.addEventListener('crier:collect', collect);
        }
    }

    /**
     * Drag and drop in a list; containers stay out of columns.
     */
    Editor.prototype.sortable = function (list) {
        if (!window.Sortable || list.crierSortable) {
            return;
        }
        var main = this.list;
        list.crierSortable = window.Sortable.create(list, {
            group: this.group,
            handle: '[data-crier-handle]',
            draggable: '[data-crier-card]',
            animation: 150,
            onMove: function (event, original) {
                if (event.dragged.hasAttribute('data-crier-container') && event.to !== main) {
                    return false;
                }
                // Over the columns of a container the columns decide, not
                // the list around them (which would drop the block beside).
                var related = event.related;
                if (event.to === main && related && related.hasAttribute('data-crier-container') && original
                    && typeof original.clientX === 'number') {
                    var at = document.elementFromPoint(original.clientX, original.clientY);
                    var slots = related.querySelector('[data-crier-slots]');
                    if (at && slots && slots.contains(at)) {
                        return false;
                    }
                }
                return true;
            }
        });
    };

    /**
     * Names the controls after where the cards are now: cards in a column
     * under the column's path, cards on top under the field. The form then
     * posts the blocks in screen order, nested as shown.
     */
    Editor.prototype.names = function () {
        var self = this;
        var top = new RegExp('^' + this.name.replace(/[[\]\\^$.|?*+(){}]/g, '\\$&') + '\\[[^\\]]+\\]$');
        cardsOf(this.list).forEach(function (card) {
            var prefix = prefixOf(card);
            if (prefix !== null && !top.test(prefix)) {
                rename(card, self.name + '[' + (self.next++) + ']');
            }
            slotsOf(card).forEach(function (slot) {
                var name = slot.getAttribute('data-crier-slot-name');
                cardsOf(slot.querySelector('[data-crier-slot-list]')).forEach(function (child, index) {
                    rename(child, name + '[' + index + ']');
                });
            });
        });
    };

    Editor.prototype.bind = function () {
        var self = this;
        this.root.addEventListener('click', function (event) {
            var add = event.target.closest('[data-crier-add]');
            if (add && self.root.contains(add)) {
                self.add(add.getAttribute('data-crier-add'));
                return;
            }
            if (event.target.closest('[data-crier-picker-toggle]')) {
                self.openPicker(self.list, null, null);
                return;
            }
            var tool = event.target.closest('[data-crier-action]');
            if (tool && self.root.contains(tool)) {
                self.action(tool.getAttribute('data-crier-action'), tool.closest('[data-crier-card]'), tool);
            }
        });
        this.root.addEventListener('change', function (event) {
            var select = event.target;
            var field = select.closest('[data-crier-field="layout"]');
            var card = field ? field.closest('[data-crier-card]') : null;
            if (card && card.hasAttribute('data-crier-container')) {
                self.layout(card);
            }
        });
        document.addEventListener('click', function (event) {
            if (!self.picker.hidden && !self.pickerWrap.contains(event.target)
                && !event.target.closest('[data-crier-action="insert"], [data-crier-action="add-in-slot"]')) {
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
     * Shows as many columns as the layout has; blocks of columns that go
     * away move into the last one.
     */
    Editor.prototype.layout = function (card) {
        var select = ownFields(card).map(function (field) {
            return field.querySelector('select');
        }).filter(Boolean)[0];
        var slots = slotsOf(card);
        if (!select || slots.length === 0) {
            return;
        }
        var count = Math.max(1, Math.min(slots.length, select.value.split('-').length));
        var last = slots[count - 1].querySelector('[data-crier-slot-list]');
        slots.forEach(function (slot, index) {
            if (index >= count) {
                cardsOf(slot.querySelector('[data-crier-slot-list]')).forEach(function (child) {
                    last.appendChild(child);
                });
            }
            slot.hidden = index >= count;
        });
        var box = slots[0].parentNode;
        box.className = box.className.replace(/\bcrier-columns-[0-9-]+/, '').trim() + ' crier-columns-' + select.value;
    };

    /**
     * Opens the type picker in a list (the editor's or a column's): below a
     * card, or at the end. Columns offer no containers.
     */
    Editor.prototype.openPicker = function (container, afterCard, opener) {
        if (!this.picker.hidden && this.target && this.target.container === container && this.target.after === afterCard) {
            this.closePicker(true);
            return;
        }
        this.target = { container: container, after: afterCard, opener: opener };
        var nested = container !== this.list;
        this.picker.querySelectorAll('[data-crier-add]').forEach(function (item) {
            item.hidden = nested && item.hasAttribute('data-crier-container');
        });
        if (afterCard) {
            afterCard.insertAdjacentElement('afterend', this.pickerWrap);
            this.pickerWrap.classList.add('crier-picker-inline');
        } else if (nested) {
            container.insertAdjacentElement('afterend', this.pickerWrap);
            this.pickerWrap.classList.add('crier-picker-inline');
        } else {
            this.home.insertAdjacentElement('afterbegin', this.pickerWrap);
            this.pickerWrap.classList.remove('crier-picker-inline');
        }
        this.picker.hidden = false;
        this.toggle.setAttribute('aria-expanded', 'true');
        var first = this.picker.querySelector('[data-crier-add]:not([hidden])');
        if (first) {
            first.focus();
        }
    };

    Editor.prototype.closePicker = function (focusBack) {
        this.picker.hidden = true;
        this.toggle.setAttribute('aria-expanded', 'false');
        var target = this.target;
        this.home.insertAdjacentElement('afterbegin', this.pickerWrap);
        this.pickerWrap.classList.remove('crier-picker-inline');
        this.picker.querySelectorAll('[data-crier-add]').forEach(function (item) {
            item.hidden = false;
        });
        this.target = null;
        if (focusBack) {
            (target && target.opener ? target.opener : this.toggle).focus();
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
        var target = this.target || { container: this.list, after: null };
        var card = this.create(type);
        if (!card || (target.container !== this.list && card.hasAttribute('data-crier-container'))) {
            return;
        }
        this.closePicker();
        if (target.after && target.after.parentNode === target.container) {
            target.after.insertAdjacentElement('afterend', card);
        } else {
            target.container.appendChild(card);
        }
        this.ready(card);
    };

    /**
     * Mounts editors and sorting, updates the empty note and focuses the
     * first field.
     */
    Editor.prototype.ready = function (card) {
        var self = this;
        card.querySelectorAll('textarea[data-crier-richtext]').forEach(mountRichtext);
        card.querySelectorAll('[data-crier-slot-list]').forEach(function (list) {
            self.sortable(list);
        });
        Media.refresh(card);
        this.update();
        card.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        var rich = card.querySelector('textarea[data-crier-mounted]');
        var first = card.querySelector('.crier-card-body input:not([type=hidden]):not([hidden]), .crier-card-body select, .crier-card-body textarea:not([hidden])');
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
        var list = card.parentNode;
        if (action === 'up' && siblingCard(card, false)) {
            list.insertBefore(card, siblingCard(card, false));
            button.focus();
        } else if (action === 'down' && siblingCard(card, true)) {
            list.insertBefore(siblingCard(card, true), card);
            button.focus();
        } else if (action === 'insert') {
            this.openPicker(list, card, button);
        } else if (action === 'add-in-slot') {
            var slot = button.closest('[data-crier-slot]');
            this.openPicker(slot.querySelector('[data-crier-slot-list]'), null, button);
        } else if (action === 'duplicate') {
            this.duplicate(card);
        } else if (action === 'collapse') {
            this.collapse(card, button);
        } else if (action === 'remove') {
            if (hasContent(card) && !window.confirm(this.root.getAttribute('data-crier-confirm'))) {
                return;
            }
            var next = siblingCard(card, true) || siblingCard(card, false);
            card.remove();
            this.update();
            (next ? next.querySelector('[data-crier-action="remove"]') : this.toggle).focus();
        }
    };

    /**
     * A copy of a card with the same values and new ids; a container with
     * copies of its blocks.
     */
    Editor.prototype.copy = function (card) {
        var self = this;
        var copy = this.create(card.getAttribute('data-crier-type'));
        if (!copy) {
            return null;
        }
        var targets = ownFields(copy);
        ownFields(card).forEach(function (field) {
            var name = field.getAttribute('data-crier-field');
            var target = targets.filter(function (candidate) {
                return candidate.getAttribute('data-crier-field') === name;
            })[0];
            if (!target) {
                return;
            }
            var controls = 'input:not([type=hidden]):not([type=file]), input[data-crier-media-id], select, textarea';
            var from = field.querySelectorAll(controls);
            var to = target.querySelectorAll(controls);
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
        var slots = slotsOf(card);
        if (slots.length > 0) {
            this.layout(copy);
            var copySlots = slotsOf(copy);
            slots.forEach(function (slot, index) {
                var into = copySlots[index] ? copySlots[index].querySelector('[data-crier-slot-list]') : null;
                cardsOf(slot.querySelector('[data-crier-slot-list]')).forEach(function (child) {
                    var childCopy = self.copy(child);
                    if (into && childCopy) {
                        into.appendChild(childCopy);
                    }
                });
            });
        }
        return copy;
    };

    Editor.prototype.duplicate = function (card) {
        syncAll(card);
        var copy = this.copy(card);
        if (!copy) {
            return;
        }
        card.insertAdjacentElement('afterend', copy);
        this.ready(copy);
    };

    Editor.prototype.collapse = function (card, button) {
        syncAll(card);
        var collapsed = card.classList.toggle('crier-card-collapsed');
        card.querySelector('[data-crier-summary]').textContent = collapsed ? summary(card) : '';
        button.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
    };

    /**
     * Media library: the pickers (upload, choose, remove) and one dialog
     * per page. Pickers in a block card fill the card's url and alt
     * fields; others fill the text field named by data-crier-media-target.
     */
    var Media = {
        dialog: null,
        picker: null,
        page: 1,
        loaded: false,
        timer: null,

        init: function () {
            this.dialog = document.querySelector('[data-crier-media-dialog]');
            if (!this.dialog || !window.fetch || !window.FormData) {
                return;
            }
            var self = this;
            document.querySelectorAll('[data-crier-media]').forEach(function (picker) {
                if (!picker.closest('template')) {
                    self.setup(picker);
                }
            });
            document.addEventListener('click', function (event) {
                var picker = event.target.closest('[data-crier-media]');
                if (picker) {
                    if (event.target.closest('[data-crier-media-choose]')) {
                        self.open(picker);
                    } else if (event.target.closest('[data-crier-media-upload]')) {
                        picker.querySelector('[data-crier-media-file]').click();
                    } else if (event.target.closest('[data-crier-media-clear]')) {
                        self.apply(picker, null);
                    }
                    return;
                }
                var item = event.target.closest('[data-crier-media-item]');
                if (item && self.dialog.contains(item) && self.picker) {
                    self.apply(self.picker, item.crierItem);
                    self.dialog.close();
                } else if (event.target.closest('[data-crier-media-close]')) {
                    self.dialog.close();
                } else if (event.target.closest('[data-crier-media-more]')) {
                    self.load(self.page + 1);
                }
            });
            document.addEventListener('change', function (event) {
                var input = event.target;
                if (input.matches('[data-crier-media-file]')) {
                    self.uploadFor(input.closest('[data-crier-media]'), input);
                } else if (input.matches('[data-crier-media-dialog-file]')) {
                    self.uploadAll(input);
                }
            });
            // Typing an address of its own unlinks the library image.
            document.addEventListener('input', function (event) {
                if (!event.isTrusted) {
                    return;
                }
                var picker = self.pickerOf(event.target);
                if (picker) {
                    var id = picker.querySelector('[data-crier-media-id]');
                    if (id) {
                        id.value = '';
                    }
                    self.preview(picker, event.target.value.trim());
                }
            });
            var search = this.dialog.querySelector('[data-crier-media-search]');
            search.addEventListener('input', function () {
                window.clearTimeout(self.timer);
                self.timer = window.setTimeout(function () {
                    self.load(1);
                }, 300);
            });
            search.addEventListener('keydown', function (event) {
                // The dialog sits in the post form: Enter must not send it.
                if (event.key === 'Enter') {
                    event.preventDefault();
                    window.clearTimeout(self.timer);
                    self.load(1);
                }
            });
        },

        /**
         * Shows a picker and its current image.
         */
        setup: function (picker) {
            picker.hidden = false;
            var url = this.urlInput(picker);
            this.preview(picker, url ? url.value.trim() : '');
        },

        refresh: function (root) {
            if (!this.dialog) {
                return;
            }
            var self = this;
            root.querySelectorAll('[data-crier-media]').forEach(function (picker) {
                self.setup(picker);
            });
        },

        urlInput: function (picker) {
            var target = picker.getAttribute('data-crier-media-target');
            if (target) {
                return document.getElementById(target);
            }
            var card = picker.closest('[data-crier-card]');
            return card ? card.querySelector('[data-crier-field="url"] input') : null;
        },

        /**
         * The picker that fills this field, if any.
         */
        pickerOf: function (input) {
            if (!input.matches || !input.matches('input[type=text]')) {
                return null;
            }
            if (input.id) {
                var linked = document.querySelector('[data-crier-media-target="' + input.id + '"]');
                if (linked) {
                    return linked;
                }
            }
            var field = input.closest('[data-crier-field="url"]');
            var card = field ? field.closest('[data-crier-card]') : null;
            return card ? card.querySelector('[data-crier-media]') : null;
        },

        preview: function (picker, url) {
            var img = picker.querySelector('[data-crier-media-preview]');
            img.hidden = url === '';
            if (url === '') {
                img.removeAttribute('src');
            } else if (img.getAttribute('src') !== url) {
                img.setAttribute('src', url);
            }
            picker.querySelector('[data-crier-media-clear]').hidden = url === '';
        },

        /**
         * Puts an image (or none) into the picker's fields.
         */
        apply: function (picker, item) {
            var id = picker.querySelector('[data-crier-media-id]');
            if (id) {
                id.value = item ? item.id : '';
            }
            var url = this.urlInput(picker);
            if (url) {
                url.value = item ? item.url : '';
            }
            var card = picker.closest('[data-crier-card]');
            var alt = card ? card.querySelector('[data-crier-field="alt"] input') : null;
            if (item && alt && alt.value.trim() === '' && item.alt) {
                alt.value = item.alt;
            }
            this.preview(picker, item ? item.url : '');
            this.status(picker, '');
        },

        status: function (picker, text, error) {
            var box = picker.querySelector('[data-crier-media-status]');
            box.textContent = text;
            box.classList.toggle('crier-media-error', !!error);
        },

        text: function (key, value) {
            return (this.dialog.getAttribute('data-text-' + key) || '').replace('{0}', value || '');
        },

        open: function (picker) {
            this.picker = picker;
            if (!this.loaded) {
                this.load(1);
            }
            this.dialog.showModal();
            this.dialog.querySelector('[data-crier-media-search]').focus();
        },

        load: function (page) {
            var self = this;
            var grid = this.dialog.querySelector('[data-crier-media-grid]');
            var more = this.dialog.querySelector('[data-crier-media-more]');
            var query = this.dialog.querySelector('[data-crier-media-search]').value.trim();
            var url = this.dialog.getAttribute('data-browse');
            url += (url.indexOf('?') === -1 ? '?' : '&') + 'page=' + page + (query ? '&q=' + encodeURIComponent(query) : '');
            this.dialogStatus(this.text('loading'));
            more.hidden = true;
            this.request(url, { method: 'GET' }).then(function (data) {
                if (page === 1) {
                    grid.textContent = '';
                }
                (data.items || []).forEach(function (item) {
                    grid.appendChild(self.tile(item));
                });
                self.page = page;
                self.loaded = true;
                more.hidden = !data.more;
                var none = grid.children.length === 0;
                self.dialogStatus(none ? self.text(query ? 'nothing' : 'empty') : '');
            }).catch(function (error) {
                self.dialogStatus(error.message || self.text('failed'), true);
            });
        },

        tile: function (item) {
            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'crier-media-item';
            button.setAttribute('data-crier-media-item', '');
            button.title = item.name;
            button.crierItem = item;
            var img = document.createElement('img');
            img.src = item.thumb;
            img.alt = '';
            img.loading = 'lazy';
            var name = document.createElement('span');
            name.textContent = item.name;
            button.appendChild(img);
            button.appendChild(name);
            return button;
        },

        dialogStatus: function (text, error) {
            var box = this.dialog.querySelector('[data-crier-media-dialog-status]');
            box.textContent = text;
            box.classList.toggle('crier-media-error', !!error);
        },

        /**
         * Upload from a picker: the image is chosen right away.
         */
        uploadFor: function (picker, input) {
            var self = this;
            var file = input.files[0];
            if (!file) {
                return;
            }
            this.status(picker, this.text('uploading', file.name));
            this.send(file).then(function (item) {
                self.apply(picker, item);
                self.loaded = false;
            }).catch(function (error) {
                self.status(picker, error.message || self.text('failed'), true);
            }).then(function () {
                input.value = '';
            });
        },

        /**
         * Uploads in the dialog, one after the other, shown first in the grid.
         */
        uploadAll: function (input) {
            var self = this;
            var files = Array.prototype.slice.call(input.files);
            var grid = this.dialog.querySelector('[data-crier-media-grid]');
            var chain = Promise.resolve();
            files.forEach(function (file) {
                chain = chain.then(function () {
                    self.dialogStatus(self.text('uploading', file.name));
                    return self.send(file).then(function (item) {
                        grid.insertBefore(self.tile(item), grid.firstChild);
                        self.dialogStatus(self.text('uploaded', file.name));
                    }).catch(function (error) {
                        self.dialogStatus(file.name + ': ' + (error.message || self.text('failed')), true);
                        throw error;
                    });
                });
            });
            chain.catch(function () {}).then(function () {
                input.value = '';
            });
        },

        send: function (file) {
            var body = new FormData();
            body.append('file', file);
            return this.request(this.dialog.getAttribute('data-upload'), { method: 'POST', body: body })
                .then(function (data) {
                    return data.item;
                });
        },

        request: function (url, options) {
            var self = this;
            options.credentials = 'same-origin';
            options.headers = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
            var token = this.dialog.getAttribute('data-csrf');
            if (token) {
                options.headers['X-CSRF-Token'] = token;
            }
            return window.fetch(url, options).then(function (response) {
                return response.json().catch(function () {
                    return {};
                }).then(function (data) {
                    if (!response.ok) {
                        throw new Error(data.message || self.text('failed'));
                    }
                    return data;
                });
            });
        }
    };

    function init() {
        if (!Media.started) {
            Media.started = true;
            Media.init();
        }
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
