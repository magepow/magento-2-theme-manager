import { basicSetup } from 'codemirror';
import { Compartment, EditorState } from '@codemirror/state';
import { EditorView } from '@codemirror/view';
import { indentUnit } from '@codemirror/language';
import { css } from '@codemirror/lang-css';
import { html } from '@codemirror/lang-html';
import { javascript } from '@codemirror/lang-javascript';
import { json } from '@codemirror/lang-json';
import { less } from '@codemirror/lang-less';
import { markdown } from '@codemirror/lang-markdown';
import { php } from '@codemirror/lang-php';
import { sass } from '@codemirror/lang-sass';
import { xml } from '@codemirror/lang-xml';

const readOnlyCompartment = new Compartment();

const editorTheme = EditorView.theme({
    '&': {
        backgroundColor: '#ffffff',
        color: '#333333',
        fontSize: '13px',
        height: '100%'
    },
    '&.cm-focused': {
        outline: 'none'
    },
    '.cm-scroller': {
        fontFamily: 'SFMono-Regular, Consolas, "Liberation Mono", Menlo, monospace',
        lineHeight: '1.5'
    },
    '.cm-content': {
        caretColor: '#333333'
    },
    '.cm-gutters': {
        backgroundColor: '#f8f8f8',
        borderRight: '1px solid #e3e3e3',
        color: '#777777'
    },
    '.cm-activeLine': {
        backgroundColor: '#f4f8fc'
    },
    '.cm-activeLineGutter': {
        backgroundColor: '#eef3ff'
    },
    '&.cm-focused .cm-selectionBackground, .cm-selectionBackground, .cm-content ::selection': {
        backgroundColor: '#cfe3fa'
    }
}, { dark: false });

function languageExtension(language) {
    switch (language) {
        case 'php':
        case 'application/x-httpd-php':
            return php();
        case 'html':
        case 'htmlmixed':
            return html();
        case 'xml':
            return xml();
        case 'css':
            return css();
        case 'less':
        case 'text/x-less':
            return less();
        case 'scss':
        case 'text/x-scss':
            return sass({ indented: false });
        case 'javascript':
            return javascript();
        case 'json':
        case 'application/json':
            return json();
        case 'markdown':
            return markdown();
        default:
            return [];
    }
}

function readOnlyExtensions(readOnly) {
    if (!readOnly) {
        return [];
    }

    return [
        EditorState.readOnly.of(true),
        EditorView.editable.of(false)
    ];
}

function createEditorState(options) {
    const extensions = [
        basicSetup,
        editorTheme,
        indentUnit.of('    '),
        EditorState.tabSize.of(4),
        languageExtension(options.language),
        readOnlyCompartment.of(readOnlyExtensions(!!options.readOnly))
    ];

    if (typeof options.onUpdate === 'function') {
        extensions.push(EditorView.updateListener.of(options.onUpdate));
    }

    return EditorState.create({
        doc: options.doc || '',
        extensions: extensions
    });
}

function setReadOnly(view, readOnly) {
    view.dispatch({
        effects: readOnlyCompartment.reconfigure(readOnlyExtensions(!!readOnly))
    });
}

window.MagepowCodeMirror = {
    EditorView: EditorView,
    createEditorState: createEditorState,
    setReadOnly: setReadOnly
};
