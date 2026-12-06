import { Editor, Mark } from '@tiptap/core';
import Image from '@tiptap/extension-image';
import StarterKit from '@tiptap/starter-kit';
import {
    Bold,
    ImagePlus,
    Italic,
    List,
    ListOrdered,
    Underline as UnderlineIcon,
    createIcons,
} from 'lucide';

const allowedTags = new Set(['P', 'BR', 'STRONG', 'B', 'EM', 'I', 'U', 'UL', 'OL', 'LI', 'IMG']);
const maximumImageBytes = 10 * 1024 * 1024;
const maximumImages = 5;

const Underline = Mark.create({
    name: 'underline',

    parseHTML() {
        return [{ tag: 'u' }];
    },

    renderHTML() {
        return ['u', 0];
    },

    addCommands() {
        return {
            toggleUnderline: () => ({ commands }) => commands.toggleMark(this.name),
        };
    },
});

function escapeHtml(value) {
    const element = document.createElement('span');
    element.textContent = value;
    return element.innerHTML;
}

// FR-A05, FR-A11, AC-60, AC-62: retain safe formatting and images from the current module only.
function sanitizeEditorHtml(html, imagePrefix) {
    const documentFragment = new DOMParser().parseFromString(html, 'text/html');

    documentFragment.body.querySelectorAll('*').forEach((element) => {
        if (!allowedTags.has(element.tagName)) {
            if (['SCRIPT', 'STYLE', 'IFRAME', 'OBJECT', 'SVG', 'MATH'].includes(element.tagName)) {
                element.remove();
            } else {
                element.replaceWith(...element.childNodes);
            }
            return;
        }

        if (element.tagName === 'IMG') {
            const source = element.getAttribute('src') ?? '';
            if (!source.startsWith(imagePrefix)
                || !/^[a-f0-9-]{36}\.(?:jpg|png)$/i.test(source.slice(imagePrefix.length))) {
                element.remove();
                return;
            }

            [...element.attributes].forEach((attribute) => {
                if (!['src', 'alt'].includes(attribute.name)) element.removeAttribute(attribute.name);
            });
            return;
        }

        [...element.attributes].forEach((attribute) => element.removeAttribute(attribute.name));
    });

    return documentFragment.body.innerHTML;
}

function countImages(editor) {
    let count = 0;
    editor.state.doc.descendants((node) => {
        if (node.type.name === 'image') count += 1;
    });
    return count;
}

function updateToolbar(container, editor) {
    container.querySelectorAll('[data-question-rich-command]').forEach((button) => {
        const command = button.dataset.questionRichCommand;
        const active = command === 'bold' ? editor.isActive('bold')
            : command === 'italic' ? editor.isActive('italic')
                : command === 'underline' ? editor.isActive('underline')
                    : command === 'bulletList' ? editor.isActive('bulletList')
                        : editor.isActive('orderedList');

        button.setAttribute('aria-pressed', String(active));
    });
}

// FR-A05, FR-A11, AC-60: bind formatting controls and synchronize validated editor content.
export function initializeQuestionTextEditors(root = document) {
    createIcons({
        icons: {
            Bold,
            ImagePlus,
            Italic,
            List,
            ListOrdered,
            Underline: UnderlineIcon,
        },
    });

    const containers = root.matches?.('[data-question-rich-editor]')
        ? [root]
        : [...root.querySelectorAll('[data-question-rich-editor]')];

    containers.forEach((container) => {
        if (container.dataset.editorInitialized === 'true') return;
        container.dataset.editorInitialized = 'true';

        const input = container.querySelector('[data-question-rich-input]');
        const content = container.querySelector('[data-question-rich-content]');
        const toolbar = container.querySelector('[data-question-rich-toolbar]');
        const error = container.querySelector('[data-question-rich-error]');
        const imageError = container.querySelector('[data-question-image-error]');
        const imageButton = container.querySelector('[data-question-add-image]');
        const imageInput = container.querySelector('[data-question-image-input]');
        const form = container.closest('form');
        const imagePrefix = container.dataset.questionImagePrefix;
        const initialValue = input.value.trim();
        const initialContent = initialValue.includes('<')
            ? sanitizeEditorHtml(initialValue, imagePrefix)
            : initialValue
                ? `<p>${escapeHtml(initialValue).replace(/\r?\n/g, '<br>')}</p>`
                : '';

        const editor = new Editor({
            element: content,
            extensions: [
                StarterKit.configure({
                    blockquote: false,
                    code: false,
                    codeBlock: false,
                    heading: false,
                    horizontalRule: false,
                    link: false,
                    strike: false,
                }),
                Underline,
                Image.configure({ allowBase64: false }),
            ],
            content: initialContent,
            editorProps: {
                attributes: {
                    class: 'min-h-24 focus:outline-none',
                    role: 'textbox',
                    'aria-multiline': 'true',
                },
            },
            onUpdate: ({ editor: currentEditor }) => {
                input.value = currentEditor.getHTML();
                error.textContent = '';
                error.classList.add('hidden');
            },
        });

        container.querySelectorAll('[data-question-rich-command]').forEach((button) => {
            button.addEventListener('mousedown', (event) => event.preventDefault());
            button.addEventListener('click', () => {
                const chain = editor.chain().focus();
                const command = button.dataset.questionRichCommand;

                if (command === 'bold') chain.toggleBold().run();
                if (command === 'italic') chain.toggleItalic().run();
                if (command === 'underline') chain.toggleUnderline().run();
                if (command === 'bulletList') chain.toggleBulletList().run();
                if (command === 'orderedList') chain.toggleOrderedList().run();
            });
        });

        editor.on('selectionUpdate', () => updateToolbar(container, editor));
        editor.on('transaction', () => updateToolbar(container, editor));
        updateToolbar(container, editor);

        let uploadInProgress = false;
        imageButton.addEventListener('mousedown', (event) => event.preventDefault());
        imageButton.addEventListener('click', () => imageInput.click());
        imageInput.addEventListener('change', async () => {
            const file = imageInput.files?.[0];
            imageInput.value = '';
            if (!file) return;

            if (countImages(editor) >= maximumImages) {
                imageError.textContent = 'Setiap teks soal atau pembahasan maksimal berisi 5 gambar.';
                imageError.classList.remove('hidden');
                return;
            }
            if (file.size > maximumImageBytes) {
                imageError.textContent = 'Ukuran gambar maksimal 10 MB.';
                imageError.classList.remove('hidden');
                return;
            }

            const formData = new FormData();
            formData.append('image', file);
            uploadInProgress = true;
            imageButton.disabled = true;
            imageError.textContent = '';
            imageError.classList.add('hidden');

            try {
                const response = await fetch(container.dataset.questionImageUploadUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': form.querySelector('input[name="_token"]').value,
                    },
                    body: formData,
                });
                const result = await response.json();

                if (!response.ok) {
                    throw new Error(result.message ?? 'Gambar belum dapat diunggah. Silakan coba kembali.');
                }
                if (!result.url?.startsWith(imagePrefix)) {
                    throw new Error('Alamat gambar tidak valid. Silakan coba kembali.');
                }

                editor.chain().focus().setImage({ src: result.url, alt: result.alt ?? '' }).run();
            } catch (uploadError) {
                imageError.textContent = uploadError.name === 'Error'
                    ? uploadError.message
                    : 'Gambar belum dapat diunggah. Periksa koneksi lalu coba kembali.';
                imageError.classList.remove('hidden');
            } finally {
                uploadInProgress = false;
                imageButton.disabled = false;
            }
        });

        form?.addEventListener('submit', (event) => {
            const text = editor.getText().trim();
            input.value = editor.getHTML();

            if (uploadInProgress) {
                event.preventDefault();
                imageError.textContent = 'Tunggu sampai gambar selesai diunggah.';
                imageError.classList.remove('hidden');
                return;
            }

            if (!text) {
                event.preventDefault();
                error.textContent = 'Bagian ini wajib diisi.';
                error.classList.remove('hidden');
                content.focus();
            }
        });

        editor.commands.setContent(initialContent);
    });
}
