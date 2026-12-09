import { initializeQuestionTextEditors } from './question-text-editor';

const csvHeaders = [
    'question_text',
    'question_format',
    'option_a',
    'option_b',
    'option_c',
    'option_d',
    'correct_keys',
    'explanation',
];

function normalizeQuestionFormat(value) {
    const format = value.trim().toLowerCase().replace(/\s+/g, ' ');
    const formats = {
        multiple_choice: 'multiple_choice',
        'multiple choice': 'multiple_choice',
        'pilihan ganda': 'multiple_choice',
        checkbox: 'checkbox',
        true_false: 'true_false',
        'true/false': 'true_false',
        'true / false': 'true_false',
        'benar/salah': 'true_false',
        'benar / salah': 'true_false',
    };

    return formats[format] ?? null;
}
// FR-A05, FR-A11: report CSV row errors with their physical line numbers before import.
export function parseCsv(source, minimumOptions = 0) {
    const text = source.replace(/^\uFEFF/, '');
    const records = [];
    let record = [];
    let field = '';
    let quoted = false;
    let physicalLine = 1;
    let recordLine = 1;
    let quoteStartLine = 1;

    for (let index = 0; index < text.length; index += 1) {
        const character = text[index];

        if (quoted) {
            if (character === '"' && text[index + 1] === '"') {
                field += '"';
                index += 1;
            } else if (character === '"') {
                quoted = false;
            } else {
                field += character;
                if (character === '\n') physicalLine += 1;
                if (character === '\r') {
                    if (text[index + 1] === '\n') {
                        field += '\n';
                        index += 1;
                    }
                    physicalLine += 1;
                }
            }
            continue;
        }
        if (character === '"' && field === '') {
            quoted = true;
            quoteStartLine = physicalLine;
        } else if (character === ',') {
            record.push(field);
            field = '';
        } else if (character === '\n' || character === '\r') {
            record.push(field);
            if (record.some((value) => value.trim() !== '')) records.push({ values: record, line: recordLine });
            record = [];
            field = '';
            if (character === '\r' && text[index + 1] === '\n') index += 1;
            physicalLine += 1;
            recordLine = physicalLine;
        } else {
            field += character;
        }
    }

    if (quoted) {
        return {
            questions: [],
            lineNumbers: [],
            totalRows: records.slice(1).length + 1,
            errors: [{ line: quoteStartLine, message: 'Tanda kutip pada baris ini belum ditutup.' }],
        };
    }
    record.push(field);
    if (record.some((value) => value.trim() !== '')) records.push({ values: record, line: recordLine });

    if (records.length < 2) {
        return {
            questions: [],
            lineNumbers: [],
            totalRows: 0,
            errors: [{ line: 1, message: 'CSV belum memiliki baris soal untuk diimpor.' }],
        };
    }

    const headers = records[0].values.map((value) => value.trim().toLowerCase());
    const requiredHeaders = ['question_text', 'option_a', 'option_b', 'option_c', 'option_d', 'explanation'];
    const acceptedHeaders = [...requiredHeaders, 'question_format', 'correct_key', 'correct_keys'];
    const hasAnswerKey = headers.includes('correct_key') || headers.includes('correct_keys');
    if (requiredHeaders.some((header) => !headers.includes(header))
        || !hasAnswerKey
        || headers.some((header) => !acceptedHeaders.includes(header))) {
        return {
            questions: [],
            lineNumbers: [],
            totalRows: records.length - 1,
            errors: [{
                line: records[0].line,
                message: `Kolom CSV tidak sesuai. Gunakan header: ${csvHeaders.join(', ')}. Kunci checkbox dipisahkan dengan tanda |.`,
            }],
        };
    }

    const headerIndexes = Object.fromEntries(headers.map((header, index) => [header, index]));
    const questions = [];
    const lineNumbers = [];
    const errors = [];

    records.slice(1).forEach(({ values, line }) => {
        if (values.length !== headers.length) {
            errors.push({ line, message: 'Jumlah kolom pada baris ini tidak sesuai dengan template.' });
            return;
        }

        const value = (name) => (values[headerIndexes[name]] ?? '').trim();
        const formatValue = value('question_format');
        const format = formatValue ? normalizeQuestionFormat(formatValue) : 'multiple_choice';
        if (!format) {
            errors.push({ line, message: 'Format soal tidak dikenal. Gunakan Pilihan ganda, Checkbox, atau Benar/Salah.' });
            return;
        }

        const correctKeys = value('correct_keys')
            ? value('correct_keys').split('|').map((key) => key.trim().toUpperCase()).filter(Boolean)
            : [value('correct_key').toUpperCase()].filter(Boolean);
        const options = {
            A: value('option_a'),
            B: value('option_b'),
        };
        if (value('option_c')) options.C = value('option_c');
        if (value('option_d')) options.D = value('option_d');
        if (format === 'true_false') {
            options.A = 'Benar';
            options.B = 'Salah';
            delete options.C;
            delete options.D;
        }

        const question = {
            question_text: value('question_text'),
            question_format: format,
            options,
            correct_keys: correctKeys,
            explanation: value('explanation'),
        };
        const rowErrors = validateCsvQuestion(question, minimumOptions);
        if (rowErrors.length) {
            errors.push(...rowErrors.map((message) => ({ line, message })));
            return;
        }

        questions.push(question);
        lineNumbers.push(line);
    });

    return { questions, lineNumbers, totalRows: records.length - 1, errors };
}

// PS-16: mirror the configured answer-option and key shape for the CSV preview.
function validateCsvQuestion(question, minimumOptions) {
    const errors = [];
    const optionKeys = Object.keys(question.options);
    const answerKeys = question.correct_keys;

    if (!question.question_text.trim()) errors.push('Teks soal wajib diisi.');
    if (!question.explanation.trim()) errors.push('Pembahasan wajib diisi.');
    if ((question.question_text.match(/<img\b/gi) ?? []).length > 5
        || (question.explanation.match(/<img\b/gi) ?? []).length > 5) {
        errors.push('Teks soal atau pembahasan maksimal berisi 5 gambar.');
    }
    if (question.question_format !== 'true_false') {
        if (optionKeys.length < minimumOptions) {
            errors.push(`Pilihan jawaban harus memiliki minimal ${minimumOptions} opsi.`);
        }
        if (optionKeys.some((key, index) => key !== ['A', 'B', 'C', 'D'][index])
            || Object.values(question.options).some((option) => !option.trim())) {
            errors.push('Pilihan jawaban harus berurutan dari A dan tidak boleh ada yang kosong.');
        }
        if (Object.values(question.options).some((option) => option.length > 255)) {
            errors.push('Pilihan jawaban maksimal 255 karakter.');
        }
    }
    if (!answerKeys.length || answerKeys.some((key) => !optionKeys.includes(key))) {
        errors.push('Kunci jawaban harus sesuai dengan pilihan yang tersedia.');
    }
    if (answerKeys.length > 4) errors.push('Kunci jawaban maksimal 4 pilihan.');
    if (new Set(answerKeys).size !== answerKeys.length) errors.push('Kunci jawaban tidak boleh dipilih lebih dari sekali.');
    if (question.question_format !== 'checkbox' && answerKeys.length !== 1) {
        errors.push('Pilih tepat satu kunci jawaban untuk format ini.');
    }

    return errors;
}

function downloadCsvTemplate() {
    const blob = new Blob([`\uFEFF${csvHeaders.join(',')}\r\n`], { type: 'text/csv;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = 'template-bank-soal.csv';
    link.click();
    URL.revokeObjectURL(url);
}

function showMessage(element, text, isError = false) {
    element.textContent = text;
    element.classList.remove('hidden', 'bg-rose-50', 'text-rose-800', 'bg-emerald-50', 'text-emerald-800');
    element.classList.add(isError ? 'bg-rose-50' : 'bg-emerald-50');
    element.classList.add(isError ? 'text-rose-800' : 'text-emerald-800');
}

// FR-A05, FR-A11, PS-16: keep A/B required and require intermediate options only when D is used.
function syncQuestionFormat(question) {
    const format = question.querySelector('[data-question-format]')?.value ?? 'multiple_choice';
    const isTrueFalse = format === 'true_false';
    const options = question.querySelectorAll('[data-question-option]');

    options.forEach((input) => {
        const key = input.dataset.questionOption;
        const wrapper = question.querySelector(`[data-question-option-wrap="${key}"]`);
        const isFixedChoice = isTrueFalse && ['A', 'B'].includes(key);

        if (input.dataset.customValue === undefined) {
            input.dataset.customValue = input.value;
        }

        if (isTrueFalse) {
            input.value = isFixedChoice ? (key === 'A' ? 'Benar' : 'Salah') : '';
        } else {
            input.value = input.dataset.customValue;
        }

        input.readOnly = isFixedChoice;
        input.disabled = isTrueFalse && !isFixedChoice;
        const fourthOption = question.querySelector('[data-question-option="D"]');
        input.required = !isTrueFalse && (['A', 'B'].includes(key) || (key === 'C' && fourthOption?.value.trim()));
        wrapper?.classList.toggle('hidden', isTrueFalse && !isFixedChoice);
    });

    const answerInputs = [...question.querySelectorAll('[data-question-correct-choice]')];
    answerInputs.forEach((input) => {
        const key = input.dataset.questionCorrectChoice;
        const option = question.querySelector(`[data-question-option="${key}"]`);
        const wrapper = question.querySelector(`[data-question-correct-wrap="${key}"]`);
        const isAvailable = !isTrueFalse || ['A', 'B'].includes(key);

        input.type = format === 'checkbox' ? 'checkbox' : 'radio';
        input.disabled = !isAvailable || (!isTrueFalse && key === 'D' && !option?.value.trim());
        wrapper?.classList.toggle('hidden', !isAvailable);
    });

    const selected = answerInputs.filter((input) => input.checked && !input.disabled);
    if (format !== 'checkbox' && selected.length > 1) {
        selected.slice(1).forEach((input) => { input.checked = false; });
    }

}

function initializeQuestionEditor(root, questions, validationErrors, sourceLines = []) {
    const form = root.querySelector('[data-question-bulk-form]');
    const list = form.querySelector('[data-question-list]');
    const template = form.querySelector('[data-question-template]');
    const message = root.querySelector('[data-question-import-message]');
    let nextIndex = 0;

    function appendCard(question = {}, errors = {}, sourceIndex = nextIndex, sourceLine = null) {
        const index = nextIndex;
        nextIndex += 1;
        const wrapper = document.createElement('div');
        wrapper.innerHTML = template.innerHTML.replaceAll('__INDEX__', String(index));
        const card = wrapper.firstElementChild;
        const options = question.options ?? {};

        card.querySelector('[data-question-number]').textContent = String(list.children.length + 1);
        card.querySelector('[data-question-text]').value = question.question_text ?? '';
        card.querySelector('[data-question-format]').value = question.question_format ?? 'multiple_choice';
        card.querySelectorAll('[data-question-option]').forEach((input) => {
            input.value = options[input.dataset.questionOption] ?? '';
            input.dataset.customValue = input.value;
        });
        const correctKeys = question.correct_keys ?? (question.correct_key ? [question.correct_key] : ['A']);
        card.querySelector('[data-question-explanation]').value = question.explanation ?? '';
        card.querySelectorAll('[data-error-for]').forEach((element) => {
            const sourceKey = element.dataset.errorFor.replace(
                `questions.${index}.`,
                `questions.${sourceIndex}.`,
            );
            const error = errors[element.dataset.errorFor]
                ?? errors[sourceKey]
                ?? errors[`${sourceKey}.0`];
            if (!error) return;
            element.textContent = error;
            element.classList.remove('hidden');
        });
        card.dataset.questionIndex = String(index);
        if (sourceLine) {
            const lineInput = document.createElement('input');
            lineInput.type = 'hidden';
            lineInput.name = `csv_lines[${index}]`;
            lineInput.value = String(sourceLine);
            card.append(lineInput);
        }
        list.append(card);
        initializeQuestionTextEditors(card);
        syncQuestionFormat(card);

        // FR-A05, AC-48: set checkbox inputs before restoring multiple imported answer keys.
        card.querySelectorAll('[data-question-correct-choice]').forEach((input) => {
            input.checked = correctKeys.includes(input.value);
        });

        return card;
    }

    function syncNumbers() {
        list.querySelectorAll('[data-question-card]').forEach((card, index) => {
            card.querySelector('[data-question-number]').textContent = String(index + 1);
            const previousIndex = card.dataset.questionIndex;
            card.querySelectorAll('[name], [id], [for], [aria-labelledby], [data-error-for]').forEach((element) => {
                ['name', 'id', 'for', 'aria-labelledby', 'data-error-for'].forEach((attribute) => {
                    const value = element.getAttribute(attribute);
                    if (!value) return;
                    const updated = value
                        .replace(`questions[${previousIndex}]`, `questions[${index}]`)
                        .replace(`questions.${previousIndex}.`, `questions.${index}.`)
                        .replace(`csv_lines[${previousIndex}]`, `csv_lines[${index}]`)
                        .replace(`question-${previousIndex}-`, `question-${index}-`);
                    element.setAttribute(attribute, updated);
                });
            });
            card.dataset.questionIndex = String(index);
        });
        nextIndex = list.children.length;
    }

    root.querySelectorAll('[data-add-question]').forEach((button) => {
        button.addEventListener('click', () => {
            const card = appendCard();
            card.querySelector('[data-question-text]').focus();
        });
    });

    list.addEventListener('click', (event) => {
        const removeButton = event.target.closest('[data-remove-question]');
        if (!removeButton) return;
        removeButton.closest('[data-question-card]').remove();
        syncNumbers();
    });

    list.addEventListener('input', (event) => {
        const card = event.target.closest('[data-question-card]');
        if (event.target.matches('[data-question-option]') && card) {
            if (card.querySelector('[data-question-format]').value !== 'true_false') {
                event.target.dataset.customValue = event.target.value;
            }
            syncQuestionFormat(card);
        }
    });

    list.addEventListener('change', (event) => {
        const card = event.target.closest('[data-question-card]');
        if (event.target.matches('[data-question-format]') && card) {
            syncQuestionFormat(card);
        }
    });

    form.addEventListener('submit', (event) => {
        if (list.querySelectorAll('[data-question-card]').length === 0) {
            event.preventDefault();
            showMessage(message, 'Tambahkan minimal satu soal sebelum menyimpan.', true);
        }
    });

    questions.forEach((question, index) => {
        appendCard(question, validationErrors[index] ?? {}, index, sourceLines[index] ?? null);
    });

    return { appendCard, list };
}

// FR-A05, FR-A11, PS-30: selection controls are scoped to one question list.
function initializeBulkQuestionSelection() {
    document.querySelectorAll('[data-question-selection]').forEach((section) => {
        const form = section.querySelector('[data-bulk-delete-form]');
        if (!form) return;
        const checkboxes = [...section.querySelectorAll('[data-question-selection-item]')];
        const selectAll = form.querySelector('[data-select-all-questions]');
        const deleteButton = form.querySelector('[data-delete-selected]');

        const updateSelection = () => {
            const selectedCount = checkboxes.filter((checkbox) => checkbox.checked).length;
            deleteButton.disabled = selectedCount === 0;
            deleteButton.textContent = `Hapus terpilih (${selectedCount})`;
            selectAll.checked = checkboxes.length > 0 && selectedCount === checkboxes.length;
            selectAll.indeterminate = selectedCount > 0 && selectedCount < checkboxes.length;
        };

        selectAll.addEventListener('change', () => {
            checkboxes.forEach((checkbox) => { checkbox.checked = selectAll.checked; });
            updateSelection();
        });
        checkboxes.forEach((checkbox) => checkbox.addEventListener('change', updateSelection));
        form.addEventListener('submit', (event) => {
            const selectedCount = checkboxes.filter((checkbox) => checkbox.checked).length;
            if (!selectedCount || !window.confirm(`Hapus ${selectedCount} soal?`)) event.preventDefault();
        });
        updateSelection();
    });
}

function validationErrorsByQuestion(errors) {
    const indexedErrors = {};
    Object.entries(errors).forEach(([key, messages]) => {
        const match = key.match(/^questions\.(\d+)\.(.+)$/);
        if (!match) return;
        const index = Number(match[1]);
        indexedErrors[index] ??= {};
        const field = match[2].replace(/\.correct_keys\.\d+$/, '.correct_keys');
        indexedErrors[index][`questions.${index}.${field}`] = messages[0];
    });
    return indexedErrors;
}

function readJson(root, selector) {
    return JSON.parse(root.querySelector(selector)?.textContent || '{}');
}

function asQuestionList(value) {
    if (Array.isArray(value)) return value;
    return Object.keys(value).sort((left, right) => Number(left) - Number(right)).map((key) => value[key]);
}

// FR-A05, AC-42: batch entry opens on demand; CSV review stays on its own page.
export function initializeQuestionBank() {
    document.querySelectorAll('[data-question-bank]').forEach((bank) => {
        const storageKey = bank.dataset.storageKey;
        const modal = bank.querySelector('[data-question-modal]');
        const editor = modal.querySelector('[data-question-editor]');
        const initialQuestions = asQuestionList(readJson(editor, '[data-question-initial-input]'));
        const validationErrors = validationErrorsByQuestion(readJson(editor, '[data-question-validation-errors]'));
        const questionEditor = initializeQuestionEditor(editor, initialQuestions, validationErrors);
        const message = bank.querySelector('[data-question-import-message]');
        initializeBulkQuestionSelection();

        if (bank.dataset.clearImport === 'true') {
            try {
                sessionStorage.removeItem(storageKey);
            } catch {
                showMessage(message, 'Impor selesai, tetapi data sementara tidak dapat dibersihkan dari browser.', true);
            }
        }

        bank.querySelector('[data-open-question-modal]').addEventListener('click', () => {
            if (questionEditor.list.children.length === 0) questionEditor.appendCard();
            modal.showModal();
        });

        modal.querySelectorAll('[data-close-question-modal]').forEach((button) => {
            button.addEventListener('click', () => modal.close());
        });

        if (initialQuestions.length || Object.keys(validationErrors).length) {
            modal.showModal();
        }

        const csvInput = bank.querySelector('[data-question-csv]');
        bank.querySelector('[data-download-csv-template]').addEventListener('click', downloadCsvTemplate);
        const modeDialog = bank.querySelector('[data-csv-mode-dialog]');
        bank.querySelector('[data-open-csv-mode]')?.addEventListener('click', () => modeDialog.showModal());
        modeDialog?.querySelectorAll('[data-close-csv-mode]').forEach((button) => {
            button.addEventListener('click', () => modeDialog.close());
        });
        modeDialog?.querySelector('[data-choose-csv]')?.addEventListener('click', () => {
            csvInput.dataset.selectedMode = modeDialog.querySelector('[name="csv_import_mode"]:checked').value;
            modeDialog.close();
            csvInput.click();
        });
        csvInput.addEventListener('change', async () => {
            const file = csvInput.files?.[0];
            csvInput.value = '';
            if (!file) return;
            if (!file.name.toLowerCase().endsWith('.csv')) {
                showMessage(message, 'Pilih file dengan format CSV.', true);
                return;
            }

            let parsed;
            try {
                parsed = parseCsv(await file.text(), Number(bank.dataset.minimumQuestionOptions));
            } catch (error) {
                showMessage(message, error.message, true);
                return;
            }

            try {
                sessionStorage.setItem(storageKey, JSON.stringify({
                    fileName: file.name,
                    ...parsed,
                    mode: csvInput.dataset.selectedMode ?? 'append',
                }));
                const url = new URL(csvInput.dataset.importUrl, window.location.origin);
                url.searchParams.set('mode', csvInput.dataset.selectedMode ?? 'append');
                window.location.assign(url);
            } catch {
                showMessage(message, 'Data CSV tidak dapat disimpan sementara di browser. Periksa ruang penyimpanan lalu coba lagi.', true);
            }
        });
    });
}

// FR-A05: render only CSV rows on the dedicated review page, separate from manual cards.
export function initializeQuestionImportPage() {
    document.querySelectorAll('[data-question-import-page]').forEach((page) => {
        const storageKey = page.dataset.storageKey;
        const editor = page.querySelector('[data-question-editor]');
        const initialQuestions = asQuestionList(readJson(editor, '[data-question-initial-input]'));
        const rawValidationErrors = readJson(editor, '[data-question-validation-errors]');
        const validationErrors = validationErrorsByQuestion(rawValidationErrors);
        const oldSourceLines = asQuestionList(readJson(editor, '[data-question-source-lines]'));
        let importedBatch = null;
        let storageError = false;

        try {
            importedBatch = JSON.parse(sessionStorage.getItem(storageKey) || 'null');
        } catch {
            storageError = true;
        }

        const questions = initialQuestions.length ? initialQuestions : importedBatch?.questions ?? [];
        const sourceLines = initialQuestions.length ? oldSourceLines : importedBatch?.lineNumbers ?? [];
        const { list } = initializeQuestionEditor(editor, questions, validationErrors, sourceLines);
        const message = page.querySelector('[data-question-import-message]');
        const submitButton = page.querySelector('[data-save-imported-questions]');
        const fileCount = page.querySelector('[data-preview-file-count]');
        const errorCount = page.querySelector('[data-preview-error-count]');
        const result = page.querySelector('[data-preview-result]');
        const errorsList = page.querySelector('[data-preview-errors]');
        const warning = page.querySelector('[data-preview-warning]');
        const importMode = page.dataset.importMode ?? importedBatch?.mode ?? 'append';
        const existingCount = Number(page.dataset.currentCount ?? 0);
        const parserErrors = importedBatch?.errors ?? [];
        const serverErrors = [];

        Object.entries(rawValidationErrors).forEach(([key, messages]) => {
            const match = key.match(/^questions\.(\d+)\./);
            if (!match) return;
            const index = Number(match[1]);
            const line = sourceLines[index] ?? index + 2;
            messages.forEach((text) => serverErrors.push({ line, message: text }));
        });

        if (importedBatch?.fileName) {
            page.querySelector('[data-import-file-name]').textContent =
                `${importedBatch.fileName} · mode ${importMode === 'replace' ? 'Ganti semua' : 'Tambahkan ke soal yang ada'}`;
        }

        if (!importedBatch && questions.length === 0) {
            showMessage(message, 'Data CSV tidak ditemukan. Kembali ke bank soal lalu pilih file CSV lagi.', true);
            submitButton.disabled = true;
            submitButton.classList.add('cursor-not-allowed', 'opacity-50');
        }

        page.querySelectorAll('[data-cancel-question-import]').forEach((link) => {
            link.addEventListener('click', () => {
                try {
                    sessionStorage.removeItem(storageKey);
                } catch {
                    showMessage(message, 'Data CSV sementara tidak dapat dibersihkan dari browser.', true);
                }
            });
        });

        if (storageError) {
            showMessage(message, 'Penyimpanan sementara browser tidak tersedia. Kembali lalu pilih ulang file CSV.', true);
        }

        const normalizeQuestionText = (text) => {
            const parsed = new DOMParser().parseFromString(text, 'text/html');
            return (parsed.body.textContent ?? '').replace(/\s+/g, ' ').trim().toLowerCase();
        };
        const existingQuestions = readJson(page, '[data-existing-question-texts]');
        const duplicateCount = importMode === 'append'
            ? (importedBatch?.questions ?? [])
                .filter((question) => {
                    const text = normalizeQuestionText(question.question_text);
                    return text && existingQuestions.some((existing) => normalizeQuestionText(existing) === text);
                }).length
            : 0;

        const updateSummary = () => {
            const currentQuestions = list.querySelectorAll('[data-question-card]').length;
            const totalRows = importedBatch?.totalRows ?? currentQuestions;
            const rowErrors = [...parserErrors, ...serverErrors];
            const distinctErrorRows = new Set(rowErrors.map((error) => error.line));
            const finalCount = importMode === 'replace' ? currentQuestions : existingCount + currentQuestions;
            const isUnitQuiz = page.dataset.questionKind === 'quiz';
            const unitCountInvalid = isUnitQuiz && (finalCount < 3 || finalCount > 5);

            fileCount.textContent = String(totalRows);
            errorCount.textContent = String(distinctErrorRows.size);
            if (unitCountInvalid) {
                result.textContent = `Hasil ${finalCount} soal; kuis unit harus 3–5 soal.`;
                result.classList.add('text-rose-800');
                result.classList.remove('text-slate-900');
            } else {
                result.textContent = importMode === 'replace'
                    ? `${existingCount} soal lama akan dihapus dan diganti ${currentQuestions} soal baru`
                    : `Total menjadi ${finalCount} soal`;
                result.classList.remove('text-rose-800');
                result.classList.add('text-slate-900');
            }

            errorsList.replaceChildren();
            rowErrors.forEach((error) => {
                const item = document.createElement('li');
                item.textContent = `Baris ${error.line}: ${error.message}`;
                errorsList.append(item);
            });
            errorsList.classList.toggle('hidden', rowErrors.length === 0);

            const warnings = [];
            if (duplicateCount > 0) {
                warnings.push(`${duplicateCount} soal tampak sama dengan soal yang sudah ada, tetap tambahkan?`);
            }
            if (page.dataset.questionKind === 'test' && (finalCount < 10 || finalCount > 20)) {
                warnings.push(`Rekomendasi bank soal 10–20 soal; hasil akhir ${finalCount} soal. Ini hanya peringatan.`);
            }
            warning.textContent = warnings.join(' ');
            warning.classList.toggle('hidden', warnings.length === 0);

            const cannotImport = !importedBatch || currentQuestions === 0
                || parserErrors.length > 0 || unitCountInvalid;
            submitButton.disabled = cannotImport;
            submitButton.classList.toggle('cursor-not-allowed', cannotImport);
            submitButton.classList.toggle('opacity-50', cannotImport);
        };

        page.addEventListener('input', updateSummary);
        page.addEventListener('change', updateSummary);
        page.addEventListener('click', (event) => {
            if (event.target.closest('[data-add-question], [data-remove-question]')) {
                window.setTimeout(updateSummary, 0);
            }
        });
        editor.querySelector('[data-question-bulk-form]').addEventListener('submit', (event) => {
            const currentQuestions = list.querySelectorAll('[data-question-card]').length;
            const finalCount = importMode === 'replace' ? currentQuestions : existingCount + currentQuestions;
            if (parserErrors.length > 0 || currentQuestions === 0
                || (page.dataset.questionKind === 'quiz' && (finalCount < 3 || finalCount > 5))) {
                event.preventDefault();
                return;
            }
            if (importMode === 'replace'
                && !window.confirm(`${existingCount} soal lama akan dihapus dan diganti ${currentQuestions} soal baru. Lanjutkan?`)) {
                event.preventDefault();
                return;
            }
            if (duplicateCount > 0
                && !window.confirm(`${duplicateCount} soal tampak sama dengan soal yang sudah ada, tetap tambahkan?`)) {
                event.preventDefault();
            }
        });
        updateSummary();

        if (initialQuestions.length && list.children.length) {
            list.querySelector('[data-question-text]')?.focus({ preventScroll: true });
        }
    });
}

// FR-A05, FR-A11: keep option and answer controls aligned with each saved format.
export function initializeQuestionFormatForms() {
    document.querySelectorAll('[data-question-format-form]').forEach((form) => {
        syncQuestionFormat(form);
        form.addEventListener('change', (event) => {
            if (event.target.matches('[data-question-format]')) syncQuestionFormat(form);
        });
        form.addEventListener('input', (event) => {
            if (!event.target.matches('[data-question-option]')) return;
            if (form.querySelector('[data-question-format]').value !== 'true_false') {
                event.target.dataset.customValue = event.target.value;
            }
            syncQuestionFormat(form);
        });
    });
}

