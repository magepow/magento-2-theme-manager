define([
    'jquery',
    'require'
], function ($, require) {
    'use strict';

    return function (config, element) {
        var $root = $(element);
        if (!$root.length) {
            return;
        }

        config = $.extend({
            themeId: 0,
            themePath: '',
            readOnly: false,
            canSave: false,
            formKey: '',
            treeUrl: '',
            readUrl: '',
            saveUrl: '',
            clearCacheUrl: '',
            monacoWorkers: {}
        }, config || {});

        var $tree = $root.find('#mp-theme-tree'),
            $filter = $root.find('#mp-theme-file-filter'),
            $status = $root.find('#mp-theme-status'),
            $currentPath = $root.find('#mp-theme-current-path'),
            $language = $root.find('#mp-theme-language'),
            $cursor = $root.find('#mp-theme-cursor'),
            $panel = $root.find('#mp-theme-editor-panel'),
            $saveBtn = $root.find('#mp-theme-save'),
            $reloadBtn = $root.find('#mp-theme-reload'),
            $cacheBtn = $root.find('#mp-theme-clear-cache'),
            editorContainer = document.getElementById('mp-theme-editor'),
            writeAllowed = !config.readOnly && !!config.canSave,
            currentFile = null,
            dirty = false,
            suppressChange = false,
            saving = false,
            clearingCache = false,
            loadToken = 0,
            monaco = null,
            monacoPromise = null,
            editor = null;

        if (!editorContainer) {
            return;
        }

        if (!config.canSave || config.readOnly) {
            $saveBtn.hide();
            $cacheBtn.hide();
        }

        function requestJson(url, method, data) {
            return $.ajax({
                url: url,
                type: method,
                data: data,
                dataType: 'json',
                cache: false,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });
        }

        function getErrorMessage(xhr, fallback) {
            var message = fallback || 'The request could not be completed.';

            if (xhr && xhr.responseJSON && xhr.responseJSON.message) {
                return xhr.responseJSON.message;
            }

            if (xhr && xhr.responseText) {
                try {
                    var parsed = $.parseJSON(xhr.responseText);
                    if (parsed && parsed.message) {
                        return parsed.message;
                    }
                } catch (e) {
                    // Fall back to the HTTP status below.
                }
            }

            if (xhr && xhr.status) {
                return message + ' (HTTP ' + xhr.status + ')';
            }

            return message;
        }

        function setStatus(message, isError) {
            $status.text(message || '');
            $status.toggleClass('mp-is-error', !!isError);
        }

        function isFileReadOnly(file) {
            return !writeAllowed || !file || !file.writable;
        }

        function updateDirtyUi() {
            $root.toggleClass('mp-is-dirty', dirty && !!currentFile && !isFileReadOnly(currentFile));
        }

        function updateToolbar() {
            var hasFile = !!currentFile,
                readOnly = !hasFile || isFileReadOnly(currentFile);

            $saveBtn.prop('disabled', !hasFile || readOnly || !dirty || saving);
            $reloadBtn.prop('disabled', !hasFile || saving);
            $cacheBtn.prop('disabled', saving || clearingCache);
        }

        function getMonacoLanguage(language) {
            switch (language) {
                case 'php':
                case 'html':
                case 'xml':
                case 'css':
                case 'less':
                case 'scss':
                case 'javascript':
                case 'json':
                case 'markdown':
                    return language;
                default:
                    return 'plaintext';
            }
        }

        function getWorkerUrl(label) {
            var workers = config.monacoWorkers || {};

            switch (label) {
                case 'json':
                    return workers.json || workers.editor;
                case 'css':
                case 'less':
                case 'scss':
                    return workers.css || workers.editor;
                case 'html':
                    return workers.html || workers.editor;
                case 'javascript':
                case 'typescript':
                    return workers.typescript || workers.editor;
                default:
                    return workers.editor;
            }
        }

        function setupMonacoEnvironment() {
            window.MonacoEnvironment = {
                getWorker: function (moduleId, label) {
                    return new Worker(getWorkerUrl(label));
                }
            };
        }

        function loadMonaco() {
            if (monaco) {
                return $.Deferred().resolve(monaco).promise();
            }

            if (monacoPromise) {
                return monacoPromise.promise();
            }

            setupMonacoEnvironment();
            monacoPromise = $.Deferred();

            var deferred = monacoPromise;

            require(['Magepow_Theme/js/vendor/monaco/monaco.bundle.min'], function (loadedMonaco) {
                monaco = loadedMonaco || window.MagepowMonaco;

                if (!monaco || !monaco.editor) {
                    monaco = null;
                    monacoPromise = null;
                    deferred.reject(new Error('Monaco Editor did not initialize.'));
                    return;
                }

                deferred.resolve(monaco);
            }, function () {
                monacoPromise = null;
                deferred.reject(new Error('Monaco Editor could not be loaded.'));
            });

            return deferred.promise();
        }

        function ensureEditor() {
            if (editor) {
                return;
            }

            editor = monaco.editor.create(editorContainer, {
                value: '',
                language: 'plaintext',
                theme: 'vs',
                automaticLayout: true,
                fontSize: 13,
                fontFamily: 'SFMono-Regular, Consolas, "Liberation Mono", Menlo, monospace',
                lineHeight: 20,
                tabSize: 4,
                insertSpaces: true,
                quickSuggestions: true,
                suggestOnTriggerCharacters: true,
                acceptSuggestionOnEnter: 'on',
                tabCompletion: 'on',
                snippetSuggestions: 'top',
                minimap: { enabled: false },
                scrollBeyondLastLine: false,
                wordWrap: 'off',
                renderWhitespace: 'selection',
                readOnly: true,
                fixedOverflowWidgets: true,
                scrollbar: { alwaysConsumeMouseWheel: false }
            });

            editor.onDidChangeModelContent(function () {
                if (suppressChange || !currentFile || isFileReadOnly(currentFile)) {
                    return;
                }

                if (!dirty) {
                    dirty = true;
                    updateDirtyUi();
                    updateToolbar();
                }
            });

            editor.onDidChangeCursorPosition(function (event) {
                updateCursor(event.position);
            });

            editor.addCommand(
                monaco.KeyMod.CtrlCmd | monaco.KeyCode.KeyS,
                function () {
                    saveFile();
                }
            );
        }

        function updateCursor(position) {
            if (!currentFile || !position) {
                $cursor.text('');
                return;
            }

            $cursor.text('Ln ' + position.lineNumber + ', Col ' + position.column);
        }

        function confirmDiscard() {
            if (!dirty) {
                return true;
            }

            return window.confirm('You have unsaved changes. Discard them?');
        }

        function markSelected(path) {
            $tree.find('.mp-theme-tree__row--file')
                .removeClass('mp-is-active')
                .removeAttr('aria-current')
                .filter(function () {
                    return $(this).data('path') === path;
                })
                .addClass('mp-is-active')
                .attr('aria-current', 'true');
        }

        function filterList($list, term) {
            var hasMatch = false;

            $list.children('li.mp-theme-tree__item').each(function () {
                var $item = $(this),
                    $row = $item.children('.mp-theme-tree__row'),
                    name = $.trim($row.find('.mp-theme-tree__label').text()).toLowerCase(),
                    isDirectory = $item.hasClass('mp-theme-tree__item--dir'),
                    childMatch = isDirectory
                        ? filterList($item.children('.mp-theme-tree__children'), term)
                        : false,
                    selfMatch = !term || name.indexOf(term) !== -1,
                    visible = selfMatch || childMatch;

                $item.toggle(visible);
                if (visible) {
                    hasMatch = true;
                }
            });

            $list.children('li.mp-theme-tree__empty').toggle(
                !term && $list.children('li.mp-theme-tree__item').length === 0
            );

            return hasMatch;
        }

        function applyFilter() {
            var term = $.trim(String($filter.val() || '')).toLowerCase(),
                $rootList = $tree.children('.mp-theme-tree__list');

            $tree.toggleClass('mp-theme-tree--filtering', term !== '');

            if ($rootList.length) {
                filterList($rootList, term);
            }
        }

        function createDirectoryItem(entry) {
            var $item = $('<li>', {
                    'class': 'mp-theme-tree__item mp-theme-tree__item--dir',
                    role: 'treeitem',
                    'aria-expanded': 'false'
                }),
                $row = $('<button>', {
                    type: 'button',
                    'class': 'mp-theme-tree__row mp-theme-tree__row--dir'
                }),
                $caret = $('<span>', {
                    'class': 'mp-theme-tree__caret',
                    'aria-hidden': 'true'
                }).text('\u25B8'),
                $children = $('<ul>', {
                    'class': 'mp-theme-tree__children',
                    role: 'group'
                }).hide(),
                state = {
                    loaded: false,
                    loading: false
                };

            $row.append($caret);
            $row.append($('<span>', {
                'class': 'mp-theme-tree__label'
            }).text(entry.name));
            $row.attr('title', entry.name);

            $item.append($row).append($children);

            $row.on('click', function () {
                var expanded = $item.attr('aria-expanded') === 'true';

                if (expanded) {
                    $item.attr('aria-expanded', 'false');
                    $caret.text('\u25B8');
                    $children.stop(true, true).slideUp(120);
                    return;
                }

                $item.attr('aria-expanded', 'true');
                $caret.text('\u25BE');
                $children.stop(true, true).slideDown(120);

                if (state.loaded || state.loading) {
                    return;
                }

                state.loading = true;
                $children.empty();
                $row.addClass('mp-is-loading');

                requestJson(config.treeUrl, 'GET', {
                    theme_id: config.themeId,
                    path: entry.path
                }).done(function (response) {
                    state.loaded = true;
                    $children.empty();

                    if (!response || !response.success) {
                        $children.append($('<li>', {
                            'class': 'mp-theme-tree__empty mp-is-error'
                        }).text((response && response.message) || 'Unable to load this folder.'));
                    } else if (!response.entries || !response.entries.length) {
                        $children.append($('<li>', {
                            'class': 'mp-theme-tree__empty'
                        }).text('This folder is empty.'));
                    } else {
                        appendEntries($children, response.entries);
                    }

                    applyFilter();
                }).fail(function (xhr) {
                    $children.empty().append($('<li>', {
                        'class': 'mp-theme-tree__empty mp-is-error'
                    }).text(getErrorMessage(xhr, 'Unable to load this folder.')));
                }).always(function () {
                    state.loading = false;
                    $row.removeClass('mp-is-loading');
                });
            });

            return $item;
        }

        function createFileItem(entry) {
            var $item = $('<li>', {
                    'class': 'mp-theme-tree__item mp-theme-tree__item--file',
                    role: 'treeitem'
                }),
                $row = $('<button>', {
                    type: 'button',
                    'class': 'mp-theme-tree__row mp-theme-tree__row--file'
                });

            $row.append($('<span>', {
                'class': 'mp-theme-tree__icon',
                'aria-hidden': 'true'
            }));
            $row.append($('<span>', {
                'class': 'mp-theme-tree__label'
            }).text(entry.name));
            $row.data('path', entry.path);
            $row.attr('title', entry.editable ? entry.path : 'This file type is not editable.');

            if (!entry.editable) {
                $row.prop('disabled', true)
                    .addClass('mp-is-disabled')
                    .attr('aria-disabled', 'true');
            } else {
                $row.on('click', function () {
                    selectFile(entry);
                });
            }

            $item.append($row);

            return $item;
        }

        function appendEntries($container, entries) {
            $.each(entries, function (index, entry) {
                if (entry.type === 'dir') {
                    $container.append(createDirectoryItem(entry));
                } else if (entry.type === 'file') {
                    $container.append(createFileItem(entry));
                }
            });
        }

        function loadRoot() {
            $tree.empty().append($('<div>', {
                'class': 'mp-theme-tree__loading'
            }).text('Loading files...'));

            requestJson(config.treeUrl, 'GET', {
                theme_id: config.themeId,
                path: ''
            }).done(function (response) {
                $tree.empty();

                if (!response || !response.success) {
                    $tree.append($('<div>', {
                        'class': 'mp-theme-tree__error'
                    }).text((response && response.message) || 'Unable to load theme files.'));
                    setStatus((response && response.message) || 'Unable to load theme files.', true);
                    return;
                }

                var $list = $('<ul>', {
                    'class': 'mp-theme-tree__list',
                    role: 'group'
                }).appendTo($tree);

                if (!response.entries || !response.entries.length) {
                    $list.append($('<li>', {
                        'class': 'mp-theme-tree__empty'
                    }).text('No files found in this theme.'));
                } else {
                    appendEntries($list, response.entries);
                }

                applyFilter();
                setStatus('Select a file to edit.');
            }).fail(function (xhr) {
                var message = getErrorMessage(xhr, 'Unable to load theme files.');
                $tree.empty().append($('<div>', {
                    'class': 'mp-theme-tree__error'
                }).text(message));
                setStatus(message, true);
            });
        }

        function applyLoadedFile(file) {
            currentFile = file;
            $panel.addClass('mp-has-file');
            $currentPath.text(file.path).attr('title', file.path);
            $language.text(file.language_label || '');
            markSelected(file.path);

            ensureEditor();

            var model = monaco.editor.createModel(
                    file.content || '',
                    getMonacoLanguage(file.language)
                ),
                previousModel = editor.getModel();

            suppressChange = true;
            editor.setModel(model);
            editor.updateOptions({ readOnly: isFileReadOnly(file) });
            editor.setPosition({ lineNumber: 1, column: 1 });
            editor.revealLine(1);
            if (previousModel) {
                previousModel.dispose();
            }
            suppressChange = false;

            dirty = false;
            updateDirtyUi();
            updateToolbar();
            updateCursor(editor.getPosition());
            editor.layout();

            if (!writeAllowed) {
                setStatus('File opened in read-only mode.');
            } else if (!file.writable) {
                setStatus('File opened (read-only: file or directory is not writable).');
            } else {
                setStatus('File loaded.');
            }

            editor.focus();
        }

        function loadFileByPath(path, skipConfirm) {
            if (!skipConfirm && !confirmDiscard()) {
                return;
            }

            var token = ++loadToken;
            setStatus('Loading editor...');

            loadMonaco().done(function () {
                if (token !== loadToken) {
                    return;
                }

                setStatus('Loading ' + path + '...');

                requestJson(config.readUrl, 'GET', {
                    theme_id: config.themeId,
                    path: path
                }).done(function (response) {
                    if (token !== loadToken) {
                        return;
                    }

                    if (!response || !response.success || !response.file) {
                        setStatus((response && response.message) || 'Unable to load file.', true);
                        return;
                    }

                    applyLoadedFile(response.file);
                }).fail(function (xhr) {
                    if (token !== loadToken) {
                        return;
                    }

                    setStatus(getErrorMessage(xhr, 'Unable to load file.'), true);
                });
            }).fail(function (error) {
                if (token !== loadToken) {
                    return;
                }

                setStatus(
                    (error && error.message) || 'Unable to load the code editor.',
                    true
                );
            });
        }

        function selectFile(entry) {
            if (!entry.editable) {
                return;
            }

            if (currentFile && currentFile.path === entry.path) {
                markSelected(entry.path);
                if (editor) {
                    editor.focus();
                }
                return;
            }

            loadFileByPath(entry.path, false);
        }

        function saveFile() {
            if (!currentFile || saving || !writeAllowed || isFileReadOnly(currentFile) || !dirty) {
                return;
            }

            var filePath = currentFile.path,
                submittedContent = editor.getValue();

            saving = true;
            updateToolbar();
            setStatus('Saving ' + filePath + '...');

            requestJson(config.saveUrl, 'POST', {
                form_key: config.formKey,
                theme_id: config.themeId,
                path: filePath,
                content: submittedContent,
                hash: currentFile.hash
            }).done(function (response) {
                saving = false;

                if (!response || !response.success || !response.file) {
                    setStatus((response && response.message) || 'Unable to save file.', true);
                    updateToolbar();
                    return;
                }

                if (currentFile && currentFile.path === filePath) {
                    currentFile = response.file;
                    dirty = editor.getValue() !== submittedContent;
                    editor.updateOptions({ readOnly: isFileReadOnly(currentFile) });
                    updateDirtyUi();
                    updateCursor(editor.getPosition());
                    setStatus('Saved ' + filePath + '.');
                } else {
                    setStatus('Saved ' + filePath + '.');
                }

                updateToolbar();
            }).fail(function (xhr) {
                saving = false;
                var message = getErrorMessage(xhr, 'Unable to save file.');
                setStatus(message, true);
                updateToolbar();

                if (xhr.status === 409 && currentFile && currentFile.path === filePath) {
                    if (window.confirm(message + '\n\nReload the file from disk? Unsaved changes will be lost.')) {
                        dirty = false;
                        loadFileByPath(filePath, true);
                    }
                }
            });
        }

        function reloadFile() {
            if (!currentFile || saving) {
                return;
            }

            if (!confirmDiscard()) {
                return;
            }

            loadFileByPath(currentFile.path, true);
        }

        function clearCache() {
            if (!config.canSave || config.readOnly || clearingCache) {
                return;
            }

            clearingCache = true;
            updateToolbar();
            setStatus('Clearing relevant caches...');

            requestJson(config.clearCacheUrl, 'POST', {
                form_key: config.formKey,
                theme_id: config.themeId
            }).done(function (response) {
                clearingCache = false;

                if (!response || !response.success) {
                    setStatus((response && response.message) || 'Unable to clear caches.', true);
                    updateToolbar();
                    return;
                }

                var types = response.types && response.types.length
                    ? response.types.join(', ')
                    : 'none';

                setStatus('Caches cleared: ' + types + '.');
                updateToolbar();
            }).fail(function (xhr) {
                clearingCache = false;
                setStatus(getErrorMessage(xhr, 'Unable to clear caches.'), true);
                updateToolbar();
            });
        }

        $saveBtn.on('click', saveFile);
        $reloadBtn.on('click', reloadFile);
        $cacheBtn.on('click', clearCache);
        $filter.on('input', applyFilter);

        $(window).on('beforeunload', function () {
            if (dirty) {
                return 'You have unsaved changes.';
            }
        });

        $(document).on('keydown.mpThemeFiles', function (event) {
            var key = event.key ? String(event.key).toLowerCase() : '';

            if ((event.ctrlKey || event.metaKey) && key === 's') {
                event.preventDefault();
                saveFile();
            }
        });

        updateToolbar();
        updateDirtyUi();
        loadRoot();
    };
});
