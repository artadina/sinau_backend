{{-- FR-A11, AC-59, EC-08, AB-12 --}}
@component('layouts.admin', ['title' => 'Kelola Kuis Unit'])
    @php($editable = in_array($module->status, ['draft', 'revision_required'], true))
    <section class="space-y-6" data-question-bank data-current-count="{{ $quizzes->count() }}" data-minimum-question-options="{{ config('content.minimum_question_options') }}" data-question-kind="quiz" data-storage-key="sinau-unit-quiz-import-{{ $unit->id }}" data-clear-import="{{ $clearImportedQuestions ? 'true' : 'false' }}">
        <div>
            <a href="{{ route('admin.modules.units.index', $module) }}" class="text-sm font-semibold text-maroon-800 hover:text-maroon-900">&larr; Kembali ke unit</a>
            <h1 class="mt-3 text-2xl font-bold text-slate-900">Kuis Unit: {{ $unit->title }}</h1>
            <p class="mt-1 text-sm text-slate-600">Unit perlu memiliki 3 sampai 5 soal kuis saat modul diterbitkan.</p>
        </div>

        @if (session('status'))
            <div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif
        @if (session('error'))
            <div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ session('error') }}</div>
        @endif

        <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-end">
            <div>
                <h2 class="text-lg font-bold text-slate-900">Daftar soal kuis</h2>
                <p class="mt-1 text-sm text-slate-600">{{ $quizzes->count() }} soal saat ini.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" data-open-question-modal class="rounded-xl bg-maroon-800 px-4 py-2.5 text-sm font-semibold text-white hover:bg-maroon-900">Tambah kartu soal</button>
                @if ($editable)
                    <button type="button" data-open-csv-mode class="rounded-xl border border-maroon-200 bg-white px-4 py-2.5 text-sm font-semibold text-maroon-800 hover:bg-maroon-50">Pilih file CSV</button>
                @endif
                <input id="question_csv" data-question-csv data-import-url="{{ route('admin.units.quizzes.import', $unit) }}" data-storage-key="sinau-unit-quiz-import-{{ $unit->id }}" type="file" accept=".csv,text/csv" class="sr-only">
                <button type="button" data-download-csv-template class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Template CSV</button>
                <a href="{{ route('admin.units.quizzes.create', $unit) }}" class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Tambah satu soal</a>
            </div>
        </div>
        <p data-question-import-message role="status" aria-live="polite" class="hidden rounded-lg px-3 py-2 text-sm"></p>
        <script type="application/json" data-existing-question-texts>{!! json_encode($quizzes->pluck('question_text')->values(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>

        @if ($editable)
            <dialog data-csv-mode-dialog aria-labelledby="csv-mode-heading" class="m-auto w-[min(32rem,calc(100%-2rem))] rounded-2xl p-0 shadow-2xl backdrop:bg-slate-950/50">
                <section class="space-y-4 p-5 sm:p-6">
                    <h2 id="csv-mode-heading" class="text-lg font-bold text-slate-900">Pilih mode impor CSV</h2>
                    <label class="flex items-start gap-3 rounded-xl border border-slate-200 p-3 text-sm">
                        <input type="radio" name="csv_import_mode" value="append" checked class="mt-0.5">
                        <span><strong>Tambahkan ke soal yang ada</strong><span class="mt-1 block text-xs text-slate-600">Soal lama tetap dipertahankan.</span></span>
                    </label>
                    <label class="flex items-start gap-3 rounded-xl border border-slate-200 p-3 text-sm">
                        <input type="radio" name="csv_import_mode" value="replace" class="mt-0.5">
                        <span><strong>Ganti semua soal</strong><span class="mt-1 block text-xs text-slate-600">Semua soal kuis pada unit ini akan diganti setelah konfirmasi.</span></span>
                    </label>
                    <div class="flex justify-end gap-2">
                        <button type="button" data-close-csv-mode class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700">Batal</button>
                        <button type="button" data-choose-csv class="rounded-xl bg-maroon-800 px-4 py-2 text-sm font-semibold text-white">Pilih file CSV</button>
                    </div>
                </section>
            </dialog>
        @endif

        @if ($errors->has('questions') || collect($errors->keys())->contains(fn ($key) => str_starts_with($key, 'questions.')))
            <div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">Ada soal yang belum valid. Periksa kembali kartu soal sebelum menyimpan.</div>
        @endif

        <dialog data-question-modal aria-labelledby="unit-bulk-question-heading" class="question-entry-modal m-auto w-[min(56rem,calc(100%-2rem))] max-h-[90vh] overflow-y-auto rounded-2xl p-0 shadow-2xl backdrop:bg-slate-950/50">
            <section class="space-y-5 p-5 sm:p-7" data-question-editor data-mode="manual" data-storage-key="sinau-unit-quiz-import-{{ $unit->id }}">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 id="unit-bulk-question-heading" class="text-xl font-bold text-slate-900">Tambah beberapa soal</h2>
                        <p class="mt-1 text-sm text-slate-600">Semua kartu disimpan sekaligus ke kuis unit ini.</p>
                    </div>
                    <button type="button" data-close-question-modal aria-label="Tutup" class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-50">&times;</button>
                </div>
                <form method="POST" action="{{ route('admin.units.quizzes.bulk', $unit) }}" data-question-bulk-form class="space-y-4">
                    @csrf
                    <input type="hidden" name="source" value="manual">
                    <div data-question-list class="space-y-4"></div>
                    @include('admin.questions._question-card-template')
                    <script type="application/json" data-question-initial-input>{!! json_encode(old('questions', []), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>
                    <script type="application/json" data-question-validation-errors>{!! json_encode($errors->getMessages(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>
                    <div class="flex flex-col-reverse justify-between gap-3 border-t border-slate-100 pt-4 sm:flex-row">
                        <button type="button" data-add-question class="rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Tambah kartu lain</button>
                        <div class="flex justify-end gap-2">
                            <button type="button" data-close-question-modal class="inline-flex min-h-10 items-center justify-center rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Batal</button>
                            <button type="submit" class="inline-flex min-h-10 items-center justify-center rounded-xl bg-maroon-800 px-5 py-2.5 text-sm font-semibold text-white hover:bg-maroon-900">Simpan Semua Soal</button>
                        </div>
                    </div>
                </form>
            </section>
        </dialog>

        <div class="glass-card overflow-hidden rounded-2xl">
            @if ($quizzes->isEmpty())
                <div class="px-6 py-10 text-center">
                    <h2 class="font-semibold text-slate-900">Belum ada soal kuis</h2>
                    <p class="mt-1 text-sm text-slate-600">Tambahkan 3 sampai 5 soal agar modul dapat diterbitkan.</p>
                </div>
            @else
                <div data-question-selection>
                    @if ($editable)
                        <form id="unit-quiz-bulk-delete" method="POST" action="{{ route('admin.units.quizzes.bulk-destroy', $unit) }}" data-bulk-delete-form>
                            @csrf
                            @method('DELETE')
                            <div class="flex items-center justify-between gap-3 border-b border-slate-100 bg-slate-50 px-5 py-3">
                                <label class="flex items-center gap-2 text-sm font-semibold text-slate-700">
                                    <input type="checkbox" data-select-all-questions class="rounded border-slate-300">
                                    Pilih semua soal
                                </label>
                                <button type="submit" data-delete-selected class="rounded-lg border border-rose-300 px-3 py-2 text-xs font-semibold text-rose-700 disabled:cursor-not-allowed disabled:opacity-40" disabled>Hapus terpilih (0)</button>
                            </div>
                        </form>
                    @endif
                    <div class="divide-y divide-slate-100">
                    @foreach ($quizzes as $quiz)
                        <article class="flex flex-col justify-between gap-3 p-5 sm:flex-row">
                            <div class="min-w-0 space-y-2">
                                <div class="flex items-start gap-2 font-semibold text-slate-900">
                                    @if ($editable)
                                        <input type="checkbox" name="question_ids[]" value="{{ $quiz->id }}" form="unit-quiz-bulk-delete" data-question-selection-item aria-label="Pilih soal {{ $loop->iteration }}" class="mt-1 rounded border-slate-300">
                                    @endif
                                    <span>{{ $loop->iteration }}.</span>
                                    <div class="question-rich-text-content min-w-0">{!! $quiz->question_text_html !!}</div>
                                </div>
                                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">
                                    {{ ['multiple_choice' => 'Pilihan ganda', 'checkbox' => 'Checkbox', 'true_false' => 'Benar / Salah'][$quiz->question_format ?? 'multiple_choice'] ?? 'Pilihan ganda' }}
                                </p>
                                <ul class="grid gap-1 text-sm text-slate-600">
                                    @foreach ($quiz->options as $key => $option)
                                        <li><span class="font-semibold">{{ $key }}.</span> {{ $option }}</li>
                                    @endforeach
                                </ul>
                                <p class="text-xs text-emerald-800">Kunci: {{ implode(', ', $quiz->answer_keys) }}</p>
                                <div class="rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-600">
                                    <span class="font-semibold">Pembahasan:</span>
                                    <div class="question-rich-text-content">{!! $quiz->explanation_html !!}</div>
                                </div>
                            </div>
                            <div class="flex shrink-0 gap-2">
                                <a href="{{ route('admin.units.quizzes.edit', [$unit, $quiz]) }}" class="h-fit rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Ubah</a>
                                <form method="POST" action="{{ route('admin.units.quizzes.destroy', [$unit, $quiz]) }}" onsubmit="return confirm('Yakin ingin menghapus soal kuis ini?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="rounded-lg border border-rose-200 px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-50">Hapus</button>
                                </form>
                            </div>
                        </article>
                    @endforeach
                    </div>
                </div>
            @endif
        </div>
    </section>
@endcomponent
