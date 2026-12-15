(function () {
    'use strict';

    var config = window.LunaraReviewDraftImport || {};
    var roleLabels = {
        theme_echo: 'Theme Echo',
        counter_program: 'Counter Program',
        career_context: 'Career Context'
    };

    function text(value) {
        return value === null || typeof value === 'undefined' ? '' : String(value);
    }

    function string(name, fallback) {
        return config.strings && config.strings[name] ? text(config.strings[name]) : fallback;
    }

    function select(root, selector) {
        return root ? root.querySelector(selector) : null;
    }

    function element(tagName, className, content) {
        var node = document.createElement(tagName);
        if (className) {
            node.className = className;
        }
        if (content !== null && typeof content !== 'undefined') {
            node.textContent = text(content);
        }
        return node;
    }

    function byteLength(value) {
        if (window.TextEncoder) {
            return new window.TextEncoder().encode(value).length;
        }
        return new window.Blob([value]).size;
    }

    function maxBytes() {
        var configured = Number(config.maxBytes || 0);
        return configured > 0 ? configured : 1048576;
    }

    function maxDocumentBytes() {
        var configured = Number(config.maxDocumentBytes || 0);
        return configured > 0 ? configured : 5242880;
    }

    function fieldValue(field) {
        if (field.type === 'checkbox' || field.type === 'radio') {
            return field.checked ? '1' : '0';
        }
        return text(field.value);
    }

    // A control the Review form does not own is never posted with the Review.
    // The Debrief Studio search box and the film importer's IMDb box are such
    // controls: text typed there is not an unsaved edit of the Review.
    function isDetachedControl(field, form) {
        return Boolean(field) && 'form' in field && field.form !== form;
    }

    function editorFields(root) {
        var form = document.getElementById('post');
        if (!form) {
            return [];
        }
        return Array.prototype.filter.call(
            form.querySelectorAll('input, textarea, select'),
            function (field) {
                var type = text(field.type).toLowerCase();
                return !root.contains(field)
                    && !field.disabled
                    && !isDetachedControl(field, form)
                    && ['button', 'submit', 'reset', 'file'].indexOf(type) === -1;
            }
        );
    }

    function editorFieldState(root) {
        return editorFields(root).map(function (field) {
            return { field: field, value: fieldValue(field) };
        });
    }

    function tinyMceState(root) {
        var form = document.getElementById('post');
        var editors = window.tinymce && Array.isArray(window.tinymce.editors) ? window.tinymce.editors : [];
        return editors.filter(function (editor) {
            var field = editor && typeof editor.getElement === 'function' && editor.getElement();
            return editor && editor.initialized && form && field && form.contains(field) && !root.contains(field);
        }).map(function (editor) {
            return {
                editor: editor,
                content: editor.getContent({ format: 'raw', no_events: true }),
                dirty: editor.isDirty()
            };
        });
    }

    function captureEditorState(root, afterSave) {
        root._lunaraEditorState = editorFieldState(root);
        if (afterSave) {
            root._lunaraSavedTinyMceState = tinyMceState(root);
        }
        root._lunaraFormDirty = false;
    }

    function saveStateUnchanged(root, fields, editors) {
        var currentFields = editorFieldState(root);
        var currentEditors = tinyMceState(root);
        return currentFields.length === fields.length && currentEditors.length === editors.length
            && fields.every(function (entry, index) {
                return currentFields[index].field === entry.field && currentFields[index].value === entry.value;
            }) && editors.every(function (entry, index) {
                return currentEditors[index].editor === entry.editor && currentEditors[index].content === entry.content;
            });
    }

    function tinyMceStateChanged(root, state) {
        var saved = (root._lunaraSavedTinyMceState || []).filter(function (entry) {
            return entry.editor === state.editor;
        })[0];
        var baseline = saved ? saved.content : state.editor.startContent;
        return typeof baseline !== 'string' || state.content !== baseline || (state.dirty && !(saved && saved.dirty));
    }

    function isClassicStartupFormatting(entry, editors) {
        var formatter = window.switchEditors;
        var editor = editors.filter(function (state) {
            return state.editor.id === 'content' && state.editor.getElement() === entry.field;
        })[0];
        if (entry.field.id !== 'content' || !editor || !formatter
            || typeof formatter.wpautop !== 'function' || typeof formatter.pre_wpautop !== 'function') {
            return false;
        }
        // Classic Editor runs this exact roundtrip on the textarea at startup.
        // Keep the saved baseline: arbitrary whitespace or HTML equivalence can
        // conceal real edits, and only the clean main editor gets this exception.
        return formatter.pre_wpautop(formatter.wpautop(entry.value)) === fieldValue(entry.field);
    }

    function bindTinyMceEditor(root, editor) {
        if (!editor || editor._lunaraReviewImportBound) {
            return;
        }
        editor._lunaraReviewImportBound = true;
        editor.on('input change undo redo paste', function () {
            root._lunaraFormDirty = true;
            root._lunaraFormGeneration = Number(root._lunaraFormGeneration || 0) + 1;
            scheduleLiveHarvest(root);
        });
    }

    function bindTinyMceEditors(root) {
        var editors = window.tinymce && Array.isArray(window.tinymce.editors)
            ? window.tinymce.editors
            : [];
        editors.forEach(function (editor) {
            bindTinyMceEditor(root, editor);
        });

        if (window.tinymce && typeof window.tinymce.on === 'function' && !root._lunaraTinyMceListener) {
            root._lunaraTinyMceListener = true;
            window.tinymce.on('AddEditor', function (event) {
                bindTinyMceEditor(root, event && event.editor);
            });
        }
    }

    function bindFormDirtyState(root) {
        var form = document.getElementById('post');
        var markDirty = function (event) {
            if (!root.contains(event.target) && !isDetachedControl(event.target, form)) {
                root._lunaraFormDirty = true;
                root._lunaraFormGeneration = Number(root._lunaraFormGeneration || 0) + 1;
            }
        };
        if (form) {
            form.addEventListener('input', markDirty, true);
            form.addEventListener('change', markDirty, true);
        }
        bindTinyMceEditors(root);
    }

    function bindSaveLifecycle(root) {
        var data = window.wp && window.wp.data;
        var editorStore = data && data.select('core/editor');
        var wasSaving = false;
        var wasAutosaving = false;
        var saveStartGeneration = 0;
        var saveFields = [];
        var saveEditors = [];

        if (!data || typeof data.subscribe !== 'function' || !editorStore) {
            return;
        }

        root._lunaraSaveUnsubscribe = data.subscribe(function () {
            var saving = typeof editorStore.isSavingPost === 'function' && editorStore.isSavingPost();
            var autosaving = typeof editorStore.isAutosavingPost === 'function' && editorStore.isAutosavingPost();
            var saveSucceeded = typeof editorStore.didPostSaveRequestSucceed === 'function'
                && editorStore.didPostSaveRequestSucceed();
            var dirty = typeof editorStore.isEditedPostDirty === 'function' && editorStore.isEditedPostDirty();
            var formGeneration = Number(root._lunaraFormGeneration || 0);

            if (!wasSaving && saving && !autosaving) {
                saveStartGeneration = formGeneration;
                saveFields = editorFieldState(root);
                saveEditors = tinyMceState(root);
            }

            if (
                wasSaving
                && !saving
                && !wasAutosaving
                && saveSucceeded
                && !dirty
                && formGeneration === saveStartGeneration
                && saveStateUnchanged(root, saveFields, saveEditors)
            ) {
                // A later save may replace the shared snapshots before this
                // callback runs. Only the completed save can become a baseline.
                var completedGeneration = saveStartGeneration;
                var completedFields = saveFields;
                var completedEditors = saveEditors;
                window.setTimeout(function () {
                    if (Number(root._lunaraFormGeneration || 0) !== completedGeneration
                        || editorStore.isSavingPost() || editorStore.isEditedPostDirty()
                        || !editorStore.didPostSaveRequestSucceed()
                        || !saveStateUnchanged(root, completedFields, completedEditors)) {
                        return;
                    }
                    captureEditorState(root, true);
                    bindTinyMceEditors(root);
                    clearPreview(root);
                    setAlert(root, '');
                    setStatus(root, 'Draft saved. Preview the import again against the current fields.');
                }, 0);
            }
            wasSaving = saving;
            wasAutosaving = autosaving;
        });
    }

    function hasUnsavedEditorChanges(root) {
        var editorStore;
        var changed;
        var editors;

        if (root._lunaraFormDirty) {
            return true;
        }

        try {
            editorStore = window.wp && window.wp.data && window.wp.data.select('core/editor');
            if (editorStore && typeof editorStore.isEditedPostDirty === 'function' && editorStore.isEditedPostDirty()) {
                return true;
            }
        } catch (error) {
            editorStore = null;
        }

        try {
            editors = tinyMceState(root);
            if (editors.some(function (state) { return tinyMceStateChanged(root, state); })) {
                return true;
            }
            changed = (root._lunaraEditorState || []).some(function (entry) {
                return entry.field.isConnected && fieldValue(entry.field) !== entry.value
                    && !isClassicStartupFormatting(entry, editors);
            });
        } catch (error) {
            // If editor state cannot be verified, never authorize an import.
            return true;
        }
        return changed;
    }

    function requireSavedEditor(root) {
        if (!hasUnsavedEditorChanges(root)) {
            return true;
        }
        clearPreview(root);
        setStatus(root, '');
        setAlert(root, string('saveFirst', 'Save the Review draft before importing so no unsaved editor changes can be lost.'));
        return false;
    }

    function errorMessage(error) {
        return error && error.message
            ? text(error.message)
            : string('failed', 'The import could not be completed. Review the warning and try again.');
    }

    function setStatus(root, message) {
        var status = select(root, '[data-lunara-review-import-status]');
        if (status) {
            status.textContent = text(message);
        }
    }

    function setAlert(root, message) {
        var alert = select(root, '[data-lunara-review-import-alert]');
        if (!alert) {
            return;
        }
        alert.textContent = text(message);
        alert.hidden = !message;
    }

    function setBusy(root, busy) {
        var spinner = select(root, '[data-lunara-review-import-spinner]');
        var previewButton = select(root, '[data-lunara-review-import-preview]');
        var applyButton = select(root, '[data-lunara-review-import-apply]');
        var fileInput = select(root, '[data-lunara-review-import-file]');
        var textarea = select(root, '[data-lunara-review-import-html]');

        root.setAttribute('aria-busy', busy ? 'true' : 'false');
        if (spinner) {
            spinner.classList.toggle('is-active', Boolean(busy));
        }
        [previewButton, fileInput, textarea].forEach(function (control) {
            if (control) {
                control.disabled = Boolean(busy);
            }
        });
        if (applyButton) {
            applyButton.disabled = Boolean(busy) || !canApply(root);
        }
    }

    function canApply(root) {
        var preview = root._lunaraPreview;
        return Boolean(
            preview
            && preview.valid === true
            && preview.existing
            && (preview.existing.content === false || preview.existing.recoverable === true)
            && root._lunaraSource
        );
    }

    function clearPreview(root) {
        var result = select(root, '[data-lunara-review-import-result]');
        var summary = select(root, '[data-lunara-review-import-summary]');
        var pairings = select(root, '[data-lunara-review-import-pairings]');
        var warnings = select(root, '[data-lunara-review-import-warnings]');
        var applyButton = select(root, '[data-lunara-review-import-apply]');

        root._lunaraGeneration = Number(root._lunaraGeneration || 0) + 1;
        root._lunaraPreview = null;
        root._lunaraSource = null;
        [summary, pairings, warnings].forEach(function (container) {
            if (container) {
                container.replaceChildren();
            }
        });
        if (result) {
            result.hidden = true;
        }
        if (applyButton) {
            applyButton.disabled = true;
        }
    }

    function beginRequest(root) {
        root._lunaraGeneration = Number(root._lunaraGeneration || 0) + 1;
        return root._lunaraGeneration;
    }

    function requestIsCurrent(root, generation) {
        return root._lunaraGeneration === generation;
    }

    function utf8SequenceLength(bytes, offset) {
        var first = bytes[offset];
        var length = first <= 0x7F ? 1
            : first >= 0xC2 && first <= 0xDF ? 2
                : first >= 0xE0 && first <= 0xEF ? 3
                    : first >= 0xF0 && first <= 0xF4 ? 4 : 0;
        var index;
        if (!length || offset + length > bytes.length) {
            return 0;
        }
        for (index = 1; index < length; index += 1) {
            if (bytes[offset + index] < 0x80 || bytes[offset + index] > 0xBF) {
                return 0;
            }
        }
        if ((first === 0xE0 && bytes[offset + 1] < 0xA0)
            || (first === 0xED && bytes[offset + 1] > 0x9F)
            || (first === 0xF0 && bytes[offset + 1] < 0x90)
            || (first === 0xF4 && bytes[offset + 1] > 0x8F)) {
            return 0;
        }
        return length;
    }

    function decodeWindowsDocument(bytes) {
        var utf8 = new window.TextDecoder('utf-8', { fatal: true, ignoreBOM: true });
        var legacy = new window.TextDecoder('windows-1252', { fatal: true });
        var output = '';
        var offset = 0;
        var start;
        var length;

        // Repair legacy bytes without reinterpreting intact UTF-8 runs in a
        // mixed export. This follows the server-side document normalization.
        while (offset < bytes.length) {
            start = offset;
            length = utf8SequenceLength(bytes, offset);
            if (length) {
                do {
                    offset += length;
                    length = utf8SequenceLength(bytes, offset);
                } while (length);
                output += utf8.decode(bytes.subarray(start, offset));
            } else {
                do {
                    offset += 1;
                } while (offset < bytes.length && !utf8SequenceLength(bytes, offset));
                output += legacy.decode(bytes.subarray(start, offset));
            }
        }
        return output;
    }

    function declaredDocumentCharset(head) {
        var fragment = document.createElement('template');
        var metas;
        var index;
        var charset;
        var content;

        // A detached template is inert. Its HTML parser distinguishes real
        // attributes from comments, raw text and quoted attribute values;
        // data-charset and a description mentioning charset are not declarations.
        fragment.innerHTML = head;
        metas = fragment.content.querySelectorAll('meta');
        for (index = 0; index < metas.length; index += 1) {
            charset = text(metas[index].getAttribute('charset')).trim();
            if (charset) {
                return charset;
            }
            if (text(metas[index].getAttribute('http-equiv')).trim().toLowerCase() === 'content-type') {
                content = /(?:^|;)\s*charset\s*=\s*(?:"([^"]+)"|'([^']+)'|([^;\s]+))/i.exec(text(metas[index].getAttribute('content')));
                if (content) {
                    return (content[1] || content[2] || content[3]).trim();
                }
            }
        }
        return '';
    }

    /**
     * Decode an uploaded text/HTML file in its real encoding. Word's "Save as Web
     * Page" writes Windows-1252, and readAsText() assumed UTF-8, turning every
     * curly quote and dash into "\uFFFD". A BOM is authoritative. Otherwise
     * preserve valid UTF-8 before consulting legacy metadata: an export may
     * retain a Windows charset declaration after its text was saved as UTF-8.
     */
    function decodeDocument(buffer) {
        var bytes = new Uint8Array(buffer);
        var head;
        var declared;
        var decoder;
        if (bytes.length >= 3 && bytes[0] === 0xEF && bytes[1] === 0xBB && bytes[2] === 0xBF) {
            return new window.TextDecoder('utf-8', { fatal: true, ignoreBOM: true }).decode(bytes.subarray(3));
        }
        if (bytes.length >= 2 && bytes[0] === 0xFF && bytes[1] === 0xFE) {
            return new window.TextDecoder('utf-16le', { fatal: true, ignoreBOM: true }).decode(bytes.subarray(2));
        }
        if (bytes.length >= 2 && bytes[0] === 0xFE && bytes[1] === 0xFF) {
            return new window.TextDecoder('utf-16be', { fatal: true, ignoreBOM: true }).decode(bytes.subarray(2));
        }
        try {
            return new window.TextDecoder('utf-8', { fatal: true }).decode(bytes);
        } catch (notUtf8) { /* Inspect legacy exports only when UTF-8 is invalid. */ }

        head = new window.TextDecoder('windows-1252').decode(bytes.subarray(0, 4096));
        declared = declaredDocumentCharset(head);
        if (declared) {
            try {
                decoder = new window.TextDecoder(declared.toLowerCase(), { fatal: true });
            } catch (unknownLabel) { /* An unknown label falls back to Windows-1252. */ }
            if (decoder && decoder.encoding !== 'utf-8' && decoder.encoding !== 'windows-1252') {
                return decoder.decode(bytes);
            }
        }
        return decodeWindowsDocument(bytes);
    }

    function readFile(file) {
        return new Promise(function (resolve, reject) {
            var reader = new window.FileReader();
            reader.addEventListener('load', function () {
                try {
                    resolve(text(decodeDocument(reader.result)));
                } catch (decodeError) {
                    reject(new Error('The selected document\'s text encoding could not be read. Save it as UTF-8 HTML and try again.'));
                }
            });
            reader.addEventListener('error', function () {
                reject(new Error('The selected document could not be read.'));
            });
            reader.addEventListener('abort', function () {
                reject(new Error('Reading the selected document was cancelled.'));
            });
            reader.readAsArrayBuffer(file);
        });
    }

    function readBinaryFile(file) {
        return new Promise(function (resolve, reject) {
            var reader = new window.FileReader();
            reader.addEventListener('load', function () {
                resolve(reader.result);
            });
            reader.addEventListener('error', function () {
                reject(new Error('The selected document could not be read.'));
            });
            reader.addEventListener('abort', function () {
                reject(new Error('Reading the selected document was cancelled.'));
            });
            reader.readAsArrayBuffer(file);
        });
    }

    function arrayBufferToBase64(buffer) {
        var bytes = new window.Uint8Array(buffer);
        var binary = '';
        var offset;
        var end;

        for (offset = 0; offset < bytes.length; offset += 0x8000) {
            end = Math.min(offset + 0x8000, bytes.length);
            binary += String.fromCharCode.apply(null, bytes.subarray(offset, end));
        }
        return window.btoa(binary);
    }

    function fileFormat(file) {
        var name = text(file && file.name).toLowerCase();
        if (/\.html?$/.test(name)) {
            return 'html';
        }
        if (/\.docx$/.test(name)) {
            return 'docx';
        }
        if (/\.zip$/.test(name)) {
            return 'zip';
        }
        return '';
    }

    function normalizeClipboardHtml(html) {
        var parser;
        var documentNode;

        if (!html || !window.DOMParser) {
            return html;
        }
        try {
            parser = new window.DOMParser();
            documentNode = parser.parseFromString(html, 'text/html');
            ['script', 'style', 'iframe', 'object', 'embed'].forEach(function (tagName) {
                documentNode.querySelectorAll(tagName).forEach(function (node) {
                    node.remove();
                });
            });
            return documentNode.body && documentNode.body.innerHTML
                ? documentNode.body.innerHTML
                : html;
        } catch (error) {
            return html;
        }
    }

    function setLiveHarvestStatus(root, state, message) {
        var container = select(root, '[data-lunara-review-live-harvest]');
        var target = select(root, '[data-lunara-review-live-harvest-message]');

        if (container) {
            container.setAttribute('data-state', state || 'watching');
        }
        if (target && typeof message !== 'undefined') {
            target.textContent = text(message);
        }
    }

    function currentEditorHtml() {
        var editor = window.tinymce && typeof window.tinymce.get === 'function'
            ? window.tinymce.get('content')
            : null;
        var textarea = document.getElementById('content');

        if (
            editor
            && typeof editor.getContent === 'function'
            && (typeof editor.isHidden !== 'function' || !editor.isHidden())
        ) {
            return text(editor.getContent({ format: 'raw' }));
        }
        return textarea ? text(textarea.value) : '';
    }

    function harvestedField(selector) {
        return document.querySelector(selector);
    }

    function fillHarvestedField(field, value) {
        var next = text(value).trim();
        var current;
        var previous;

        if (!field || !next) {
            return 'missing';
        }

        current = text(field.value).trim();
        previous = text(field.getAttribute('data-lunara-live-harvest-value')).trim();
        if (current && current !== previous) {
            return 'preserved';
        }
        if (current === next) {
            field.setAttribute('data-lunara-live-harvest-value', next);
            return 'matched';
        }

        field.value = next;
        field.setAttribute('data-lunara-live-harvest-value', next);
        field.dispatchEvent(new window.Event('input', { bubbles: true }));
        field.dispatchEvent(new window.Event('change', { bubbles: true }));
        return 'filled';
    }

    function renderLiveDebriefPreview(response) {
        // The native Debrief Studio preview slot.
        var container = document.querySelector('[data-key="field_lunara_review_debrief_preview"] [data-lunara-debrief-preview]');
        var richPreview = response && typeof response.debriefPreviewHtml === 'string'
            ? response.debriefPreviewHtml.trim()
            : '';

        if (!container || !richPreview) {
            return;
        }

        container.innerHTML = '<span class="lunara-debrief-eyebrow">Live Preview</span>'
            + richPreview
            + '<p class="description lunara-debrief-preview-caption">Detected from the unsaved Review text. Your normal Update or Publish action saves it.</p>';
    }

    function applyLiveHarvest(root, response) {
        var legacy = response.legacyFields || {};
        var reasons = response.reasonFields || {};
        var fields = {
            theme_echo: {
                legacy: '#lunara_theme_echo',
                reason: '[data-key="field_lunara_review_theme_echo_note"] textarea, [data-key="field_lunara_review_theme_echo_note"] input'
            },
            counter_program: {
                legacy: '#lunara_counter_program',
                reason: '[data-key="field_lunara_review_counter_program_note"] textarea, [data-key="field_lunara_review_counter_program_note"] input'
            },
            career_context: {
                legacy: '#lunara_career_context',
                reason: '[data-key="field_lunara_review_career_context_note"] textarea, [data-key="field_lunara_review_career_context_note"] input'
            }
        };
        var filled = 0;
        var preserved = 0;

        Object.keys(fields).forEach(function (role) {
            [
                fillHarvestedField(harvestedField(fields[role].legacy), legacy[role]),
                fillHarvestedField(harvestedField(fields[role].reason), reasons[role])
            ].forEach(function (result) {
                filled += result === 'filled' ? 1 : 0;
                preserved += result === 'preserved' ? 1 : 0;
            });
        });

        renderLiveDebriefPreview(response);
        setLiveHarvestStatus(
            root,
            preserved ? 'partial' : 'ready',
            string(
                preserved ? 'livePartial' : 'liveReady',
                preserved
                    ? 'Debrief detected. Empty Studio fields were filled; existing hand-edited choices were preserved.'
                    : 'Debrief detected. Your normal Update or Publish action will save these fields and remove the duplicate inline module.'
            ) + (filled ? ' ' + filled + ' field' + (filled === 1 ? '' : 's') + ' filled.' : '')
        );
    }

    function runLiveHarvest(root) {
        var html = currentEditorHtml();
        var generation;

        if (!/LUNARA\s+DEBRIEF/i.test(html)) {
            root._lunaraLiveSource = '';
            return;
        }
        if (byteLength(html) > maxBytes() || html === root._lunaraLiveSource) {
            return;
        }

        root._lunaraLiveSource = html;
        generation = Number(root._lunaraLiveGeneration || 0) + 1;
        root._lunaraLiveGeneration = generation;
        setLiveHarvestStatus(root, 'reading', string('liveReading', 'Reading the Debrief already inside the Review...'));

        post('harvest-preview', {
            review_id: Number(config.reviewId || root.getAttribute('data-review-id') || 0),
            html: html
        }).then(function (response) {
            if (generation !== root._lunaraLiveGeneration) {
                return;
            }
            if (!response || response.valid !== true) {
                setLiveHarvestStatus(root, 'invalid', string('liveInvalid', 'A LUNARA DEBRIEF section was found, but all three pairings could not be read yet.'));
                return;
            }
            applyLiveHarvest(root, response);
        }).catch(function () {
            if (generation === root._lunaraLiveGeneration) {
                setLiveHarvestStatus(root, 'invalid', string('liveInvalid', 'A LUNARA DEBRIEF section was found, but all three pairings could not be read yet.'));
            }
        });
    }

    function scheduleLiveHarvest(root) {
        window.clearTimeout(root._lunaraLiveTimer);
        root._lunaraLiveTimer = window.setTimeout(function () {
            runLiveHarvest(root);
        }, 450);
    }

    function bindLiveHarvest(root) {
        var textarea = document.getElementById('content');

        if (textarea && !textarea._lunaraLiveHarvestBound) {
            textarea._lunaraLiveHarvestBound = true;
            textarea.addEventListener('input', function () {
                scheduleLiveHarvest(root);
            });
            textarea.addEventListener('paste', function () {
                window.setTimeout(function () {
                    scheduleLiveHarvest(root);
                }, 0);
            });
        }
        scheduleLiveHarvest(root);
    }

    function sourceFor(root) {
        var textarea = select(root, '[data-lunara-review-import-html]');
        var fileInput = select(root, '[data-lunara-review-import-file]');
        var pasted = textarea ? text(textarea.value) : '';
        var file = fileInput && fileInput.files ? fileInput.files[0] : null;

        if (pasted.trim()) {
            if (byteLength(pasted) > maxBytes()) {
                return Promise.reject(new Error(string('tooLarge', 'That draft is larger than the one-megabyte import limit.')));
            }
            return Promise.resolve({
                label: 'pasted HTML',
                payload: {
                    html: pasted,
                    source_format: 'html',
                    source_name: 'pasted-html'
                }
            });
        }

        if (!file) {
            return Promise.reject(new Error(string('choose', 'Choose or paste an HTML draft, or choose a Word/Google export first.')));
        }
        var format = fileFormat(file);
        if (!format) {
            return Promise.reject(new Error(string('unsupportedFile', 'Choose an .html, .htm, .docx, or Google HTML export (.zip) file.')));
        }
        if (file.size > (format === 'html' ? maxBytes() : maxDocumentBytes())) {
            return Promise.reject(new Error(
                string(
                    format === 'html' ? 'tooLarge' : 'documentTooLarge',
                    format === 'html'
                        ? 'That HTML draft is larger than the one-megabyte import limit.'
                        : 'That Word/Google document is larger than the five-megabyte import limit.'
                )
            ));
        }

        setStatus(root, string('reading', 'Reading the draft...'));
        if (format === 'html') {
            return readFile(file).then(function (source) {
                if (byteLength(source) > maxBytes()) {
                    throw new Error(string('tooLarge', 'That HTML draft is larger than the one-megabyte import limit.'));
                }
                return {
                    label: text(file.name),
                    payload: {
                        html: source,
                        source_format: 'html',
                        source_name: text(file.name)
                    }
                };
            });
        }

        return readBinaryFile(file).then(function (buffer) {
            if (!buffer || buffer.byteLength > maxDocumentBytes()) {
                throw new Error(string('documentTooLarge', 'That Word/Google document is larger than the five-megabyte import limit.'));
            }
            return {
                label: text(file.name),
                payload: {
                    document: arrayBufferToBase64(buffer),
                    source_format: format,
                    source_name: text(file.name)
                }
            };
        });
    }

    function requestPayload(root, source) {
        var payload = {
            review_id: Number(config.reviewId || root.getAttribute('data-review-id') || 0)
        };
        var sourcePayload = source && source.payload ? source.payload : {};

        Object.keys(sourcePayload).forEach(function (key) {
            payload[key] = sourcePayload[key];
        });
        return payload;
    }

    function post(endpoint, payload) {
        var restBase = text(config.restBase).replace(/\/?$/, '/');
        return window.fetch(restBase + endpoint, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': text(config.nonce)
            },
            body: JSON.stringify(payload)
        }).then(function (response) {
            return response.json().catch(function () {
                return {};
            }).then(function (body) {
                if (!response.ok) {
                    var requestError = new Error(body && body.message ? body.message : string('failed', 'The import could not be completed.'));
                    requestError.details = body && body.data ? body.data : {};
                    throw requestError;
                }
                return body;
            });
        });
    }

    function appendFact(list, label, value, modifier) {
        var item = element('div', 'lunara-review-import-fact' + (modifier ? ' ' + modifier : ''));
        item.appendChild(element('dt', '', label));
        item.appendChild(element('dd', '', value || 'Not supplied'));
        list.appendChild(item);
    }

    function appendMappedFact(list, label, value, exists) {
        var display = value || 'Not supplied';
        if (exists) {
            display += ' (existing value preserved)';
        }
        appendFact(list, label, display, exists ? 'is-preserved' : '');
    }

    function metadataValue(metadata, names) {
        var value = '';
        names.some(function (name) {
            if (metadata[name]) {
                value = text(metadata[name]);
                return true;
            }
            return false;
        });
        return value;
    }

    function metadataLabel(name) {
        return text(name).replace(/_/g, ' ').replace(/\b\w/g, function (letter) {
            return letter.toUpperCase();
        });
    }

    function renderSummary(root, response) {
        var container = select(root, '[data-lunara-review-import-summary]');
        var summary = response.summary || {};
        var existing = response.existing || {};
        var existingFields = existing.fields || {};
        var metadata = summary.metadata || {};
        var mappedMetadata = ['director', 'director_writer', 'runtime', 'studio_distributor', 'studio'];
        var retainedMetadata;
        var facts;
        var existingNote;

        if (!container) {
            return;
        }
        container.replaceChildren();
        container.appendChild(element('h3', 'lunara-review-import-section-title', 'Import summary'));
        facts = element('dl', 'lunara-review-import-facts');
        appendFact(facts, 'Review', text(summary.title) + (summary.year ? ' (' + text(summary.year) + ')' : ''));
        appendMappedFact(facts, 'IMDb', summary.imdbId, existingFields.imdbId);
        appendFact(facts, 'Body', text(summary.paragraphCount) + ' native paragraph' + (Number(summary.paragraphCount) === 1 ? '' : 's'));
        appendMappedFact(facts, 'Standfirst', summary.standfirst, existingFields.standfirst);
        appendFact(facts, 'Excerpt', summary.excerpt);
        appendMappedFact(facts, 'Score', summary.score, existingFields.score);
        appendMappedFact(facts, 'Year', summary.year, existingFields.year);
        appendMappedFact(facts, 'Where to Watch', summary.whereToWatch, existingFields.whereToWatch);
        appendMappedFact(facts, 'Director', metadataValue(metadata, ['director', 'director_writer']), existingFields.director);
        appendMappedFact(facts, 'Runtime', metadata.runtime, existingFields.runtime);
        appendMappedFact(facts, 'Studio', metadataValue(metadata, ['studio_distributor', 'studio']), existingFields.studio);
        appendFact(
            facts,
            'Review draft',
            existing.alreadyImported
                ? 'This exact source is already imported'
                : (existing.recoverable
                    ? 'Imported body found - same-source recovery ready'
                    : (existing.content ? 'Contains body content - import blocked' : 'Body is empty - ready to import')),
            existing.content && !existing.recoverable && !existing.alreadyImported ? 'is-blocked' : 'is-ready'
        );
        container.appendChild(facts);

        if (existing.title || existing.excerpt) {
            existingNote = element(
                'p',
                'lunara-review-import-existing-note',
                'Existing ' + [existing.title ? 'title' : '', existing.excerpt ? 'excerpt' : ''].filter(Boolean).join(' and ') + ' will be preserved.'
            );
            container.appendChild(existingNote);
        }

        retainedMetadata = Object.keys(metadata).filter(function (name) {
            return mappedMetadata.indexOf(name) === -1;
        });
        if (retainedMetadata.length) {
            container.appendChild(element(
                'p',
                'lunara-review-import-existing-note',
                'Retained in the protected import record: ' + retainedMetadata.map(metadataLabel).join(', ') + '.'
            ));
        }
    }

    function resolutionText(resolution) {
        var status = text(resolution && resolution.status);
        if (status === 'published') {
            return 'Published local Movie found' + (resolution.movieId ? ' (ID ' + text(resolution.movieId) + ')' : '') + '.';
        }
        if (status === 'conflict') {
            return 'Multiple published Movies use this IMDb ID. Resolve the local conflict in Debrief Studio.';
        }
        return 'No published local Movie found. The pairing text and reason will remain editable.';
    }

    function renderPairings(root, response) {
        var container = select(root, '[data-lunara-review-import-pairings]');
        var pairings = response.pairings || {};
        var resolutions = response.resolutions || {};
        var richPreview = typeof response.debriefPreviewHtml === 'string'
            ? response.debriefPreviewHtml.trim()
            : '';
        var existingDebrief = response.existing && response.existing.debrief
            ? response.existing.debrief
            : {};
        var unresolved = false;
        var preservedRoles = [];

        if (!container) {
            return;
        }
        container.classList.remove('has-rich-preview');
        container.replaceChildren();

        Object.keys(roleLabels).forEach(function (role) {
            var preserved = existingDebrief[role] || {};
            if (preserved.movie || preserved.reason) {
                preservedRoles.push(roleLabels[role]);
            }
            if (text((resolutions[role] || {}).status) !== 'published') {
                unresolved = true;
            }
        });

        if (richPreview) {
            container.classList.add('has-rich-preview');
            container.innerHTML = richPreview;
            if (preservedRoles.length) {
                container.appendChild(element(
                    'p',
                    'lunara-review-import-preserved',
                    'Existing Debrief Studio choices will be preserved on apply: ' + preservedRoles.join(', ') + '.'
                ));
            }
            if (unresolved) {
                container.appendChild(element(
                    'p',
                    'lunara-review-import-resolution-note',
                    string('unresolved', 'Missing local Movie records remain editable in Debrief Studio.')
                ));
            }
            return;
        }

        container.appendChild(element('h3', 'lunara-review-import-section-title', 'Debrief pairings'));

        Object.keys(roleLabels).forEach(function (role) {
            var pairing = pairings[role] || {};
            var resolution = resolutions[role] || { status: 'missing' };
            var row = element('article', 'lunara-review-import-pairing');
            var heading = element('div', 'lunara-review-import-pairing-head');
            var title = text(pairing.title) + (pairing.year ? ' (' + text(pairing.year) + ')' : '');
            var state = element('span', 'lunara-review-import-resolution', resolutionText(resolution));
            var preserved = existingDebrief[role] || {};
            var preservedParts = [];

            state.setAttribute('data-status', text(resolution.status) || 'missing');
            heading.appendChild(element('span', 'lunara-review-import-role', roleLabels[role]));
            heading.appendChild(element('strong', 'lunara-review-import-film', title || 'Pairing not supplied'));
            row.appendChild(heading);
            row.appendChild(element('p', 'lunara-review-import-imdb', text(pairing.imdb_id || resolution.imdbId)));
            row.appendChild(element('p', 'lunara-review-import-reason', pairing.reason));
            row.appendChild(state);
            if (preserved.movie) {
                preservedParts.push('existing Movie');
            }
            if (preserved.reason) {
                preservedParts.push('existing reason');
            }
            if (preservedParts.length) {
                row.appendChild(element(
                    'p',
                    'lunara-review-import-preserved',
                    'Preserved on apply: ' + preservedParts.join(' and ') + '.'
                ));
            }
            container.appendChild(row);

        });

        if (unresolved) {
            container.appendChild(element(
                'p',
                'lunara-review-import-resolution-note',
                string('unresolved', 'Missing local Movie records remain editable in Debrief Studio.')
            ));
        }
    }

    function warningText(code) {
        var messages = {
            missing_metadata: 'No Lunara metadata section was found.',
            empty_metadata: 'The Lunara metadata section was empty.',
            unterminated_metadata_comment: 'The metadata comment was safely closed at the end of the file.',
            missing_excerpt: 'No card excerpt was found; the excerpt will remain empty.',
            unsupported_element_unwrapped: 'Unsupported wrapper markup was removed while preserving its readable text.',
            duplicate_pairing_theme_echo: 'A duplicate Theme Echo entry was ignored.',
            duplicate_pairing_counter_program: 'A duplicate Counter Program entry was ignored.',
            duplicate_pairing_career_context: 'A duplicate Career Context entry was ignored.',
            document_converted_locally: 'The document was converted locally before parsing; no remote service was used.'
        };
        var normalized = text(code);
        var fallback;

        if (messages[normalized]) {
            return messages[normalized];
        }
        fallback = normalized.replace(/_/g, ' ').trim();
        return fallback ? fallback.charAt(0).toUpperCase() + fallback.slice(1) + '.' : 'The parser reported an unspecified warning.';
    }

    function renderWarnings(root, response) {
        var container = select(root, '[data-lunara-review-import-warnings]');
        var warnings = Array.isArray(response.warnings) ? response.warnings : [];
        var list;

        if (!container) {
            return;
        }
        container.replaceChildren();
        container.appendChild(element('h3', 'lunara-review-import-section-title', 'Import notes'));
        if (!warnings.length) {
            container.appendChild(element('p', 'lunara-review-import-no-warnings', 'No structural warnings.'));
            return;
        }
        list = element('ul', 'lunara-review-import-warning-list');
        warnings.forEach(function (warning) {
            list.appendChild(element('li', '', warningText(warning)));
        });
        container.appendChild(list);
    }

    function showPreview(root, response, source) {
        var result = select(root, '[data-lunara-review-import-result]');
        var applyButton = select(root, '[data-lunara-review-import-apply]');
        var blocked = Boolean(
            response.existing
            && response.existing.content
            && !response.existing.recoverable
            && !response.existing.alreadyImported
        );

        root._lunaraPreview = response;
        root._lunaraSource = source;
        renderSummary(root, response);
        renderPairings(root, response);
        renderWarnings(root, response);
        if (result) {
            result.hidden = false;
        }
        if (applyButton) {
            applyButton.disabled = !canApply(root);
        }

        setStatus(
            root,
            response.existing && response.existing.alreadyImported
                ? string('already', 'This exact source file has already been imported into this Review.')
                : string('ready', 'Preview ready. Review the mappings, then apply them to this draft.')
        );
        setAlert(
            root,
            blocked
                ? 'This Review already has body content. Move the existing prose or start a fresh draft before importing.'
                : ''
        );
    }

    function issueList(error) {
        var details = error && error.details ? error.details : {};
        var issues = [];
        if (Array.isArray(details.errors)) {
            issues = issues.concat(details.errors);
        }
        if (Array.isArray(details.warnings)) {
            issues = issues.concat(details.warnings);
        }
        return issues.map(warningText);
    }

    function showRequestError(root, error) {
        var issues = issueList(error);
        var message = errorMessage(error);
        if (issues.length) {
            message += ' ' + issues.join(' ');
        }
        setStatus(root, '');
        setAlert(root, message);
    }

    function preview(root) {
        var generation;

        clearPreview(root);
        setAlert(root, '');
        if (!requireSavedEditor(root)) {
            return;
        }
        generation = beginRequest(root);
        setBusy(root, true);

        sourceFor(root).then(function (source) {
            if (!requestIsCurrent(root, generation)) {
                return null;
            }
            setStatus(root, string('previewing', 'Checking structure and field mappings...'));
            return post('preview', requestPayload(root, source)).then(function (response) {
                return { response: response, source: source };
            });
        }).then(function (result) {
            if (!result || !requestIsCurrent(root, generation)) {
                return;
            }
            setBusy(root, false);
            if (!result.response || result.response.valid !== true) {
                throw new Error(string('failed', 'The import could not be completed.'));
            }
            showPreview(root, result.response, result.source);
        }).catch(function (error) {
            if (!requestIsCurrent(root, generation)) {
                return;
            }
            setBusy(root, false);
            clearPreview(root);
            showRequestError(root, error);
        });
    }

    function apply(root) {
        var generation;
        var formGeneration;
        var source = root._lunaraSource;
        var applyButton = select(root, '[data-lunara-review-import-apply]');

        if (!canApply(root)) {
            return;
        }
        if (!requireSavedEditor(root)) {
            return;
        }
        setAlert(root, '');
        setStatus(root, string('applying', 'Creating native blocks and filling empty Lunara Film fields...'));
        generation = beginRequest(root);
        formGeneration = Number(root._lunaraFormGeneration || 0);
        setBusy(root, true);

        post('apply', requestPayload(root, source)).then(function (response) {
            if (!requestIsCurrent(root, generation)) {
                return;
            }
            setBusy(root, false);
            if (!response || response.valid !== true) {
                throw new Error(string('failed', 'The import could not be completed.'));
            }
            root._lunaraPreview = null;
            if (applyButton) {
                applyButton.disabled = true;
            }
            if (response && response.alreadyImported) {
                setStatus(root, string('already', 'This exact source file has already been imported into this Review.'));
                return;
            }
            setStatus(root, string('applied', 'Import complete. Reloading the Review editor...'));
            window.setTimeout(function () {
                if (!requestIsCurrent(root, generation)) {
                    return;
                }
                if (Number(root._lunaraFormGeneration || 0) !== formGeneration || hasUnsavedEditorChanges(root)) {
                    setStatus(root, 'Import complete. This editor has newer unsaved changes, so it was not reloaded. Keep a copy of those changes before reloading.');
                    return;
                }
                window.location.reload();
            }, 500);
        }).catch(function (error) {
            if (!requestIsCurrent(root, generation)) {
                return;
            }
            setBusy(root, false);
            showRequestError(root, error);
            if (applyButton) {
                applyButton.focus();
            }
        });
    }

    function initialize(root) {
        var fileInput = select(root, '[data-lunara-review-import-file]');
        var textarea = select(root, '[data-lunara-review-import-html]');
        var previewButton = select(root, '[data-lunara-review-import-preview]');
        var applyButton = select(root, '[data-lunara-review-import-apply]');

        captureEditorState(root);
        bindFormDirtyState(root);
        bindSaveLifecycle(root);
        bindLiveHarvest(root);

        if (!previewButton || !applyButton) {
            return;
        }

        if (fileInput) {
            fileInput.addEventListener('change', function () {
                if (fileInput.files && fileInput.files.length && textarea) {
                    textarea.value = '';
                }
                clearPreview(root);
                setStatus(root, '');
                setAlert(root, '');
            });
        }
        if (textarea) {
            textarea.addEventListener('paste', function (event) {
                var clipboard = event.clipboardData || window.clipboardData;
                var richHtml = clipboard && typeof clipboard.getData === 'function'
                    ? clipboard.getData('text/html')
                    : '';

                if (!richHtml || !richHtml.trim()) {
                    return;
                }
                event.preventDefault();
                textarea.value = normalizeClipboardHtml(richHtml);
                textarea.dispatchEvent(new window.Event('input', { bubbles: true }));
            });
            textarea.addEventListener('input', function () {
                if (textarea.value && fileInput) {
                    fileInput.value = '';
                }
                clearPreview(root);
                setStatus(root, '');
                setAlert(root, '');
            });
        }
        previewButton.addEventListener('click', function () {
            preview(root);
        });
        applyButton.addEventListener('click', function () {
            apply(root);
        });
    }

    function initializeAll() {
        document.querySelectorAll('[data-lunara-review-import]').forEach(initialize);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initializeAll);
    } else {
        initializeAll();
    }
}());
