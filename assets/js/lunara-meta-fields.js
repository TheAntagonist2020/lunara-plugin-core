/*
 * Native field boxes: Film Dossier, Talent Profile, Ledger Entry and the
 * Essay Builder. Private admin UI.
 *
 * Every box saves with no script: the inputs are plain form fields. This
 * script adds the comfort on top. It shows the add, move and remove buttons
 * for a row list, searches for a film or a person, and opens the Media
 * Library for an image field.
 */
(function () {
    'use strict';

    var config = window.LunaraMetaFields || {};
    var DELAY = 250;

    function text(value) {
        return value === null || typeof value === 'undefined' ? '' : String(value);
    }

    function string(key, fallback) {
        return (config.strings && config.strings[key]) || fallback;
    }

    function closest(event, selector) {
        var target = event.target;
        return target && typeof target.closest === 'function' ? target.closest(selector) : null;
    }

    function changed(node) {
        if (node) {
            node.dispatchEvent(new window.Event('change', { bubbles: true }));
        }
    }

    function markEdited(event) {
        var box = closest(event, '[data-lunara-copy]');
        if (!box) {
            return;
        }
        var node = event.target;
        var name = node.name || '';
        var rowChange = node.matches('[data-lunara-rows-body], [data-lunara-picker-list]');
        var field;
        var key;
        var marker;

        if ((!name && !rowChange) || node.closest('.lunara-form-copy')) {
            return;
        }
        field = node.closest('[data-name]');
        key = box.getAttribute('data-lunara-copy-list') || (field ? field.getAttribute('data-name') : name);
        if (!/^[a-z0-9_]+$/.test(key) || box.querySelector('[data-lunara-edited="' + key + '"]')) {
            return;
        }

        marker = document.createElement('input');
        marker.type = 'hidden';
        marker.name = box.getAttribute('data-lunara-copy') + '_edited[' + key + ']';
        marker.value = '1';
        marker.setAttribute('data-lunara-edited', key);
        box.appendChild(marker);
    }

    document.addEventListener('input', markEdited);
    document.addEventListener('change', markEdited);

    /* Rows: a where-to-watch table, a picker list, the essay modules. */

    function rowsOf(body) {
        return Array.prototype.filter.call(body.children, function (child) {
            return child.hasAttribute('data-lunara-row') || child.hasAttribute('data-lunara-picker-item');
        });
    }

    function rowName(row) {
        var label = row.querySelector('[data-lunara-picker-item-label], .lunara-essay-module-head strong');
        return label ? text(label.textContent).trim() : '';
    }

    function toolButton(kind, label, name) {
        var button = document.createElement('button');
        button.type = 'button';
        button.className = kind === 'remove' ? 'button-link lunara-meta-remove' : 'button-link lunara-meta-move';
        button.setAttribute('data-lunara-row-tool', kind);
        button.textContent = label;
        if (name) {
            button.setAttribute('aria-label', label + ': ' + name);
        }
        return button;
    }

    function dressRow(row) {
        var slot = row.querySelector('[data-lunara-row-tools]');
        var body = row.parentNode;
        var name;

        if (!slot || slot.getAttribute('data-ready') === '1') {
            return;
        }
        slot.setAttribute('data-ready', '1');
        name = rowName(row);

        if (body && body.hasAttribute('data-lunara-sortable')) {
            slot.appendChild(toolButton('up', string('moveUp', 'Up'), name));
            slot.appendChild(document.createTextNode(' '));
            slot.appendChild(toolButton('down', string('moveDown', 'Down'), name));
        }
        if (row.hasAttribute('data-lunara-row')) {
            slot.appendChild(document.createTextNode(' '));
            slot.appendChild(toolButton('remove', string('remove', 'Remove'), name));
        }
    }

    function rowsStatus(container, message) {
        var status = container ? container.querySelector('[data-lunara-rows-status]') : null;
        if (status) {
            status.textContent = text(message);
        }
    }

    function addRow(container) {
        var body = container.querySelector('[data-lunara-rows-body]');
        var kindSelect = container.querySelector('[data-lunara-rows-kind]');
        var kind = kindSelect ? text(kindSelect.value) : '';
        var max = Number(container.getAttribute('data-max') || 0);
        var next = Number(container.getAttribute('data-next-index') || 0);
        var template;
        var holder;
        var row;
        var first;

        if (!body) {
            return;
        }
        if (max && rowsOf(body).length >= max) {
            rowsStatus(container, string('rowLimit', 'The limit is reached. Remove one before adding another.'));
            return;
        }

        template = Array.prototype.filter.call(container.querySelectorAll('template[data-lunara-rows-template]'), function (item) {
            return item.getAttribute('data-lunara-rows-template') === kind;
        })[0];
        if (!template) {
            return;
        }

        // Each new row takes an index no stored row has. PHP reads the rows
        // in the order the browser sends them, so the number only has to be
        // unique.
        holder = document.createElement('template');
        holder.innerHTML = template.innerHTML.replace(/__INDEX__/g, 'n' + next);
        row = holder.content.firstElementChild;
        if (!row) {
            return;
        }

        container.setAttribute('data-next-index', String(next + 1));
        body.appendChild(row);
        dressRow(row);
        revealImageButtons(row);

        first = row.querySelector('input:not([type="hidden"]), textarea, select');
        if (first) {
            first.focus();
        }
        rowsStatus(container, string('rowAdded', 'Added. Update the post to save it.'));
        changed(body);
    }

    function useRowTool(button) {
        var kind = button.getAttribute('data-lunara-row-tool');
        var row = button.closest('[data-lunara-row], [data-lunara-picker-item]');
        var body = row ? row.parentNode : null;
        var container = row ? row.closest('[data-lunara-rows], [data-lunara-picker]') : null;
        var rows;
        var index;
        var add;

        if (!row || !body) {
            return;
        }

        if (kind === 'remove') {
            body.removeChild(row);
            rowsStatus(container, string('rowRemoved', 'Removed. Update the post to save the change.'));
            add = container ? container.querySelector('[data-lunara-rows-add]') : null;
            if (add) {
                add.focus();
            }
            changed(body);
            return;
        }

        rows = rowsOf(body);
        index = rows.indexOf(row);
        if (kind === 'up' && index > 0) {
            body.insertBefore(row, rows[index - 1]);
        } else if (kind === 'down' && index > -1 && index < rows.length - 1) {
            body.insertBefore(rows[index + 1], row);
        } else {
            return;
        }

        button.focus();
        rowsStatus(container, string('rowMoved', 'Moved. Update the post to save the order.'));
        changed(body);
    }

    /* Image fields. */

    function revealImageButtons(root) {
        Array.prototype.forEach.call(root.querySelectorAll('[data-lunara-image-choose], [data-lunara-image-clear]'), function (button) {
            button.hidden = false;
        });
    }

    function setImage(field, id, url) {
        var input = field.querySelector('[data-lunara-image-id]');
        var preview = field.querySelector('[data-lunara-image-preview]');
        var wrapper = field.closest('[data-name]');
        var fieldName = wrapper ? text(wrapper.getAttribute('data-name')) : '';
        var mediaMeta = field._lunaraMediaMeta || null;
        var image;

        if (input) {
            input.value = id ? String(id) : '';
            changed(input);
        }
        if (preview) {
            preview.textContent = '';
            if (id && url) {
                image = document.createElement('img');
                image.src = url;
                image.alt = '';
                preview.appendChild(image);
            }
        }
        if (fieldName === 'backdrop_image' && typeof window.CustomEvent === 'function') {
            document.dispatchEvent(new window.CustomEvent('lunara:image-source-changed', {
                detail: {
                    origin: 'entity_admin',
                    slot: 'hero_banner',
                    mode: id ? 'custom' : 'auto',
                    attachmentId: Number(id || 0),
                    url: id ? text((mediaMeta && mediaMeta.url) || url) : '',
                    width: id && mediaMeta ? Number(mediaMeta.width || 0) : 0,
                    height: id && mediaMeta ? Number(mediaMeta.height || 0) : 0
                }
            }));
        }
        field._lunaraMediaMeta = null;
    }

    function chooseImage(field) {
        var input = field.querySelector('[data-lunara-image-id]');
        var frame;

        // With no Media Library script the ID input is still there to type in.
        if (!window.wp || !window.wp.media) {
            if (input) {
                input.focus();
            }
            return;
        }

        frame = window.wp.media({
            title: string('chooseImage', 'Choose image'),
            button: { text: string('useImage', 'Use this image') },
            library: { type: 'image' },
            multiple: false
        });
        frame.on('select', function () {
            var picked = frame.state().get('selection').first();
            var data = picked ? picked.toJSON() : null;
            var sizes;

            if (!data || !Number(data.id)) {
                return;
            }
            sizes = data.sizes || {};
            field._lunaraMediaMeta = {
                url: text(data.url),
                width: Number(data.width || 0),
                height: Number(data.height || 0)
            };
            setImage(field, Number(data.id), text((sizes.medium && sizes.medium.url) || data.url));
        });
        frame.open();
    }

    /* Pickers. */

    function part(picker, name) {
        return picker ? picker.querySelector('[data-lunara-picker-' + name + ']') : null;
    }

    function pickerStatus(picker, message) {
        var status = part(picker, 'status');
        if (status) {
            status.textContent = text(message);
        }
    }

    function closeResults(picker) {
        var results = part(picker, 'results');
        if (results) {
            results.textContent = '';
            results.hidden = true;
        }
    }

    function nextGeneration(picker) {
        picker._lunaraGeneration = Number(picker._lunaraGeneration || 0) + 1;
        return picker._lunaraGeneration;
    }

    function request(picker, term) {
        var box = picker.closest('[data-lunara-meta-fields]');
        var body = new window.URLSearchParams();
        body.set('action', text(config.action));
        body.set('nonce', text(config.nonce));
        body.set('post_id', text(box ? box.getAttribute('data-post-id') : 0));
        body.set('post_type', text(picker.getAttribute('data-post-type')));
        body.set('term', term);

        return window.fetch(text(config.ajaxUrl), {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
            body: body.toString()
        }).then(function (response) {
            return response.json().then(function (payload) {
                if (!response.ok || !payload || payload.success !== true) {
                    throw new Error('search failed');
                }
                return payload.data && Array.isArray(payload.data.posts) ? payload.data.posts : [];
            });
        });
    }

    function renderResults(picker, posts) {
        var results = part(picker, 'results');
        if (!results) {
            return;
        }

        results.textContent = '';
        posts.forEach(function (post) {
            var id = Number(post && post.id || 0);
            var item;
            var button;

            if (!id) {
                return;
            }

            item = document.createElement('li');
            button = document.createElement('button');
            button.type = 'button';
            button.className = 'lunara-meta-result';
            button.setAttribute('data-lunara-picker-choice', String(id));
            button.setAttribute('data-label', text(post.label));
            button.textContent = text(post.label);
            item.appendChild(button);
            results.appendChild(item);
        });
        results.hidden = !results.children.length;
    }

    function search(picker) {
        var input = part(picker, 'search');
        var term = input ? text(input.value).trim() : '';
        var generation = nextGeneration(picker);

        if (term.length < 2) {
            closeResults(picker);
            pickerStatus(picker, term ? string('tooShort', 'Type at least two characters.') : '');
            return;
        }

        pickerStatus(picker, string('searching', 'Searching...'));
        request(picker, term).then(function (posts) {
            if (generation !== picker._lunaraGeneration) {
                return;
            }
            renderResults(picker, posts);
            pickerStatus(picker, posts.length
                ? string('found', 'Choose from the list.')
                : string('none', 'Nothing matches. Check the spelling.'));
        }).catch(function () {
            if (generation !== picker._lunaraGeneration) {
                return;
            }
            closeResults(picker);
            pickerStatus(picker, string('failed', 'The search could not be completed. Refresh the editor and try again.'));
        });
    }

    function chooseOne(picker, value, label) {
        var select = part(picker, 'select');
        var option;

        if (!select) {
            return null;
        }

        option = Array.prototype.filter.call(select.options, function (item) {
            return item.value === value;
        })[0];
        if (!option) {
            option = document.createElement('option');
            option.value = value;
            select.appendChild(option);
        }
        option.textContent = label;
        select.value = value;
        changed(select);
        return select;
    }

    function chooseMany(picker, value, label) {
        var list = part(picker, 'list');
        var existing;
        var item;
        var wrap;
        var box;
        var name;
        var tools;

        if (!list) {
            return null;
        }

        existing = Array.prototype.filter.call(list.querySelectorAll('input[type="checkbox"]'), function (input) {
            return input.value === value;
        })[0];
        if (existing) {
            existing.checked = true;
            changed(existing);
            pickerStatus(picker, string('already', 'That one is already in the list.'));
            return existing;
        }

        item = document.createElement('li');
        item.setAttribute('data-lunara-picker-item', '');
        wrap = document.createElement('label');
        box = document.createElement('input');
        box.type = 'checkbox';
        box.name = text(picker.getAttribute('data-input-name'));
        box.value = value;
        box.checked = true;
        name = document.createElement('span');
        name.setAttribute('data-lunara-picker-item-label', '');
        name.textContent = label;
        tools = document.createElement('span');
        tools.setAttribute('data-lunara-row-tools', '');

        wrap.appendChild(box);
        wrap.appendChild(document.createTextNode(' '));
        wrap.appendChild(name);
        item.appendChild(wrap);
        item.appendChild(document.createTextNode(' '));
        item.appendChild(tools);
        list.appendChild(item);
        dressRow(item);
        changed(box);
        pickerStatus(picker, string('added', 'Added. Update the post to save it.'));
        return box;
    }

    function choose(picker, id, label) {
        var input = part(picker, 'search');
        var value = String(id);
        var focus;

        if (!Number(id)) {
            return;
        }

        // An empty search box is not an unsaved edit of its own.
        if (input) {
            input.value = '';
        }
        nextGeneration(picker);
        closeResults(picker);

        if (picker.getAttribute('data-multiple') === '1') {
            focus = chooseMany(picker, value, text(label));
        } else {
            focus = chooseOne(picker, value, text(label));
            pickerStatus(picker, string('added', 'Added. Update the post to save it.'));
        }
        if (focus) {
            focus.focus();
        }
    }

    /* Wiring. */

    function ready() {
        Array.prototype.forEach.call(document.querySelectorAll('[data-lunara-row], [data-lunara-picker-item]'), dressRow);
        Array.prototype.forEach.call(document.querySelectorAll('[data-lunara-rows-add], [data-lunara-rows-controls]'), function (node) {
            node.hidden = false;
        });
        revealImageButtons(document);
    }

    document.addEventListener('click', function (event) {
        var add = closest(event, '[data-lunara-rows-add]');
        var tool = closest(event, '[data-lunara-row-tool]');
        var choice = closest(event, '[data-lunara-picker-choice]');
        var imageChoose = closest(event, '[data-lunara-image-choose]');
        var imageClear = closest(event, '[data-lunara-image-clear]');
        var picker;

        if (add) {
            event.preventDefault();
            addRow(add.closest('[data-lunara-rows]'));
        } else if (tool) {
            event.preventDefault();
            useRowTool(tool);
        } else if (choice) {
            picker = choice.closest('[data-lunara-picker]');
            if (picker) {
                event.preventDefault();
                choose(picker, choice.getAttribute('data-lunara-picker-choice'), choice.getAttribute('data-label'));
            }
        } else if (imageChoose) {
            event.preventDefault();
            chooseImage(imageChoose.closest('[data-lunara-image]'));
        } else if (imageClear) {
            event.preventDefault();
            setImage(imageClear.closest('[data-lunara-image]'), 0, '');
        }
    });

    document.addEventListener('input', function (event) {
        var input = closest(event, '[data-lunara-picker-search]');
        var picker = input ? input.closest('[data-lunara-picker]') : null;
        var imageId = closest(event, '[data-lunara-image-id]');
        var preview;

        // A typed attachment ID has no picture to show until it is saved.
        if (imageId) {
            preview = imageId.closest('[data-lunara-image]').querySelector('[data-lunara-image-preview]');
            if (preview) {
                preview.textContent = '';
            }
        }

        if (!picker) {
            return;
        }
        window.clearTimeout(picker._lunaraTimer);
        picker._lunaraTimer = window.setTimeout(function () {
            search(picker);
        }, DELAY);
    });

    document.addEventListener('keydown', function (event) {
        var input = closest(event, '[data-lunara-picker-search]');
        var picker = closest(event, '[data-lunara-picker]');
        var results = part(picker, 'results');
        if (!picker) {
            return;
        }

        if (event.key === 'Escape' && results && !results.hidden) {
            event.preventDefault();
            nextGeneration(picker);
            closeResults(picker);
            pickerStatus(picker, '');
            if (part(picker, 'search')) {
                part(picker, 'search').focus();
            }
            return;
        }

        // Enter searches now. It must never submit the post form.
        if (input && event.key === 'Enter' && !event.isComposing) {
            event.preventDefault();
            window.clearTimeout(picker._lunaraTimer);
            search(picker);
        }
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', ready);
    } else {
        ready();
    }
}());
