/**
 * Crier tag input: turns a text field with comma-separated tag names
 * (`data-crier-tags`) into chips with suggestions from the existing tags.
 * The original field stays in the form (hidden) and keeps the value
 * "a, b, c", so the server sees what it saw without script.
 *
 * window.CrierTags.init(element) enhances the fields inside an element
 * that was put into the page later.
 */
(function () {
    'use strict';

    var counter = 0;

    function fold(text) {
        return String(text).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
    }

    function split(value) {
        return String(value).split(',').map(function (part) {
            return part.trim();
        }).filter(Boolean);
    }

    function format(text, value) {
        return String(text).replace('{0}', value);
    }

    function init(input) {
        if (input.dataset.crierTagsReady) {
            return;
        }
        input.dataset.crierTagsReady = '1';

        var config = {};
        try {
            config = JSON.parse(input.dataset.crierTags || '{}') || {};
        } catch (e) {
            config = {};
        }
        var known = Array.isArray(config.tags) ? config.tags.map(String) : [];
        var texts = Object.assign({
            remove: 'Remove the tag {0}',
            create: 'New tag: {0}',
            suggestions: 'Suggested tags',
            placeholder: ''
        }, config.texts || {});
        var number = ++counter;
        var baseId = input.id || 'crier-tags-' + number;
        var tags = [];
        var options = [];
        var active = -1;

        var field = document.createElement('div');
        field.className = 'crier-tags-field';
        var box = document.createElement('div');
        box.className = 'crier-tags-input form-control';
        if (input.classList.contains('is-invalid')) {
            box.classList.add('is-invalid');
        }
        var chips = document.createElement('ul');
        chips.className = 'crier-tags-chips';
        var entryItem = document.createElement('li');
        entryItem.className = 'crier-tags-entry-item';
        var entry = document.createElement('input');
        entry.type = 'text';
        entry.id = baseId + '-entry';
        entry.className = 'crier-tags-entry';
        entry.autocomplete = 'off';
        entry.placeholder = texts.placeholder;
        entry.setAttribute('role', 'combobox');
        entry.setAttribute('aria-autocomplete', 'list');
        entry.setAttribute('aria-expanded', 'false');
        entry.setAttribute('aria-controls', baseId + '-menu');
        ['aria-describedby', 'aria-invalid', 'aria-required'].forEach(function (name) {
            if (input.hasAttribute(name)) {
                entry.setAttribute(name, input.getAttribute(name));
            }
        });
        var menu = document.createElement('ul');
        menu.className = 'crier-tags-menu';
        menu.id = baseId + '-menu';
        menu.hidden = true;
        menu.setAttribute('role', 'listbox');
        menu.setAttribute('aria-label', texts.suggestions);

        entryItem.appendChild(entry);
        chips.appendChild(entryItem);
        box.appendChild(chips);
        field.appendChild(box);
        field.appendChild(menu);
        input.insertAdjacentElement('afterend', field);
        input.hidden = true;
        input.tabIndex = -1;
        if (input.id) {
            document.querySelectorAll('label[for="' + CSS.escape(input.id) + '"]').forEach(function (label) {
                label.htmlFor = entry.id;
            });
        }

        function has(name) {
            var key = fold(name);
            return tags.some(function (tag) {
                return fold(tag) === key;
            });
        }

        function sync() {
            input.value = tags.join(', ');
            input.dispatchEvent(new Event('change', {bubbles: true}));
        }

        function render() {
            chips.querySelectorAll('.crier-tags-chip').forEach(function (chip) {
                chip.remove();
            });
            tags.forEach(function (tag, index) {
                var chip = document.createElement('li');
                chip.className = 'crier-tags-chip';
                var text = document.createElement('span');
                text.textContent = tag;
                var button = document.createElement('button');
                button.type = 'button';
                button.className = 'crier-tags-remove';
                button.setAttribute('aria-label', format(texts.remove, tag));
                button.textContent = '×';
                button.addEventListener('click', function () {
                    removeAt(index);
                    entry.focus();
                });
                chip.appendChild(text);
                chip.appendChild(button);
                chips.insertBefore(chip, entryItem);
            });
        }

        function add(name) {
            name = String(name).replace(/,/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 100);
            if (name === '' || has(name)) {
                return false;
            }
            var key = fold(name);
            var existing = known.find(function (tag) {
                return fold(tag) === key;
            });
            tags.push(existing || name);
            render();
            sync();

            return true;
        }

        function removeAt(index) {
            tags.splice(index, 1);
            render();
            sync();
        }

        function close() {
            options = [];
            active = -1;
            menu.hidden = true;
            menu.textContent = '';
            entry.setAttribute('aria-expanded', 'false');
            entry.removeAttribute('aria-activedescendant');
        }

        function highlight(index) {
            active = index;
            Array.prototype.forEach.call(menu.children, function (item, i) {
                var on = i === index;
                item.classList.toggle('active', on);
                item.setAttribute('aria-selected', on ? 'true' : 'false');
                if (on) {
                    entry.setAttribute('aria-activedescendant', item.id);
                    if (item.scrollIntoView) {
                        item.scrollIntoView({block: 'nearest'});
                    }
                }
            });
        }

        function update() {
            var typed = entry.value.trim();
            var query = fold(typed);
            if (query === '') {
                close();
                return;
            }
            var matches = known.filter(function (tag) {
                return !has(tag) && fold(tag).indexOf(query) !== -1;
            });
            matches.sort(function (a, b) {
                return (fold(b).indexOf(query) === 0) - (fold(a).indexOf(query) === 0);
            });
            options = matches.slice(0, 8).map(function (tag) {
                return {name: tag, create: false};
            });
            var exists = known.some(function (tag) {
                return fold(tag) === query;
            });
            if (!exists && !has(typed)) {
                options.push({name: typed, create: true});
            }
            menu.textContent = '';
            options.forEach(function (option, index) {
                var item = document.createElement('li');
                item.id = baseId + '-option-' + index;
                item.className = 'crier-tags-option' + (option.create ? ' crier-tags-create' : '');
                item.setAttribute('role', 'option');
                item.textContent = option.create ? format(texts.create, option.name) : option.name;
                item.addEventListener('mousedown', function (event) {
                    event.preventDefault();
                });
                item.addEventListener('click', function () {
                    choose(index);
                    entry.focus();
                });
                menu.appendChild(item);
            });
            menu.hidden = options.length === 0;
            entry.setAttribute('aria-expanded', menu.hidden ? 'false' : 'true');
            highlight(options.length ? 0 : -1);
        }

        function choose(index) {
            var option = options[index];
            if (option) {
                add(option.name);
            }
            entry.value = '';
            close();
        }

        function commit() {
            if (entry.value.trim() !== '') {
                add(entry.value);
                entry.value = '';
            }
            close();
        }

        entry.addEventListener('keydown', function (event) {
            var open = !menu.hidden && options.length > 0;
            if (event.key === 'ArrowDown' && open) {
                event.preventDefault();
                highlight((active + 1) % options.length);
            } else if (event.key === 'ArrowUp' && open) {
                event.preventDefault();
                highlight((active - 1 + options.length) % options.length);
            } else if (event.key === 'Enter') {
                if (open && active >= 0) {
                    event.preventDefault();
                    choose(active);
                } else if (entry.value.trim() !== '') {
                    event.preventDefault();
                    commit();
                }
            } else if (event.key === ',') {
                event.preventDefault();
                commit();
            } else if (event.key === 'Escape' && open) {
                event.preventDefault();
                close();
            } else if (event.key === 'Backspace' && entry.value === '' && tags.length) {
                removeAt(tags.length - 1);
            }
        });
        entry.addEventListener('input', function () {
            if (entry.value.indexOf(',') !== -1) {
                var parts = entry.value.split(',');
                entry.value = parts.pop();
                parts.forEach(add);
            }
            update();
        });
        entry.addEventListener('blur', function () {
            commit();
        });
        box.addEventListener('click', function (event) {
            if (event.target === box || event.target === chips) {
                entry.focus();
            }
        });
        if (input.form) {
            input.form.addEventListener('submit', commit, true);
        }

        split(input.value).forEach(function (name) {
            if (!has(name)) {
                tags.push(name);
            }
        });
        render();
    }

    function initAll(root) {
        (root || document).querySelectorAll('input[data-crier-tags]').forEach(init);
    }

    window.CrierTags = {init: initAll};
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            initAll();
        });
    } else {
        initAll();
    }
})();
