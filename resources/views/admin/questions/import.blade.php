{{-- FR-A05, AC-42: review CSV rows separately from manually entered questions. --}}
@component('layouts.admin', ['title' => 'Pratinjau Impor CSV'])
    <section class="mx-auto max-w-5xl space-y-6" data-question-import-page data-mode="csv" data-import-mode="{{ $importMode }}" data-current-count="{{ $existingCount }}" data-question-kind="test" data-storage-key="sinau-question-import-{{ $module->id }}-{{ $type }}">
        <div>
            <a href="{{ route('admin.modules.questions.index', [$module, $type]) }}" data-cancel-question-import class="text-sm font-semibold text-maroon-800 hover:text-maroon-900">&larr; Kembali ke bank soal</a>
            <h1 class="mt-3 text-2xl font-bold text-slate-900">Pratinjau Impor CSV</h1>
            <p class="mt-1 text-sm text-slate-600">Bank {{ $type === 'pre' ? 'Pre-test' : 'Post-test' }} · {{ $module->title }}</p>
        </div>

        <div role="note" class="rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">
            Periksa dan edit soal di bawah sebelum konfirmasi. Mode {{ $importMode === 'replace' ? 'Ganti semua akan menghapus soal lama di tab ini setelah validasi berhasil' : 'Tambahkan ke soal yang ada mempertahankan soal lama' }}.
            Isi <code>question_format</code> dengan Pilihan ganda, Checkbox, atau Benar/Salah.
            Untuk checkbox, pisahkan kunci dengan tanda <code>|</code> (contoh: <code>A|C</code>).
            Untuk benar/salah, isi kunci <code>A</code> untuk Benar atau <code>B</code> untuk Salah.
        </div>
        @if ($errors->any())
            <div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">Ada soal yang belum valid. Periksa field yang ditandai sebelum menyimpan.</div>
        @endif
        <p data-question-import-message role="status" aria-live="polite" class="hidden rounded-lg px-3 py-2 text-sm"></p>
        <script type="application/json" data-existing-question-texts>{!! json_encode($existingQuestionTexts->values(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>

        <section data-question-editor data-mode="csv" class="glass-card space-y-5 rounded-2xl p-5 sm:p-7">
            <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                <div>
                    <h2 class="text-lg font-bold text-slate-900">{{ $importMode === 'replace' ? 'Soal pengganti' : 'Soal untuk ditambahkan' }}</h2>
                    <p data-import-file-name class="mt-1 text-sm text-slate-600"></p>
                </div>
                <button type="button" data-add-question class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Tambah kartu lain</button>
            </div>
            <dl class="grid gap-3 rounded-xl bg-slate-50 p-4 text-sm sm:grid-cols-3">
                <div><dt class="text-xs text-slate-500">Soal di file</dt><dd data-preview-file-count class="font-semibold text-slate-900">0</dd></div>
                <div><dt class="text-xs text-slate-500">Baris error</dt><dd data-preview-error-count class="font-semibold text-slate-900">0</dd></div>
                <div><dt class="text-xs text-slate-500">Hasil akhir</dt><dd data-preview-result class="font-semibold text-slate-900">Menunggu file CSV</dd></div>
            </dl>
            <ul data-preview-errors class="hidden list-inside list-disc rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800"></ul>
            <p data-preview-warning role="status" class="hidden rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900"></p>

            <form method="POST" action="{{ route('admin.modules.questions.bulk', [$module, $type]) }}" data-question-bulk-form class="space-y-4">
                @csrf
                <input type="hidden" name="source" value="csv">
                <input type="hidden" name="import_mode" value="{{ $importMode }}">
                <div data-question-list class="space-y-4"></div>
                @include('admin.questions._question-card-template')
                <script type="application/json" data-question-initial-input>{!! json_encode(old('questions', []), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>
                <script type="application/json" data-question-validation-errors>{!! json_encode($errors->getMessages(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>
                <script type="application/json" data-question-source-lines>{!! json_encode(old('csv_lines', []), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>
                <div class="flex flex-col-reverse justify-end gap-3 border-t border-slate-100 pt-4 sm:flex-row">
                    <a href="{{ route('admin.modules.questions.index', [$module, $type]) }}" data-cancel-question-import class="inline-flex min-h-10 items-center justify-center rounded-xl border border-slate-300 px-4 py-2.5 text-center text-sm font-semibold text-slate-700 hover:bg-slate-50">Batal</a>
                    <button type="submit" data-save-imported-questions class="inline-flex min-h-10 items-center justify-center rounded-xl bg-maroon-800 px-5 py-2.5 text-sm font-semibold text-white hover:bg-maroon-900">Konfirmasi impor</button>
                </div>
            </form>
        </section>
    </section>
@endcomponent
