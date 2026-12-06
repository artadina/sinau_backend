{{-- FR-A05, AC-42 --}}
@component('layouts.admin', ['title' => 'Kelola Bank Soal'])
    <section class="mx-auto max-w-3xl space-y-6">
        <div>
            <a href="{{ route('admin.modules.questions.index', [$module, $type]) }}" class="text-sm font-semibold text-maroon-800 hover:text-maroon-900">&larr; Kembali ke bank soal</a>
            <h1 class="mt-3 text-2xl font-bold text-slate-900">{{ $question->exists ? 'Ubah Soal' : 'Tambah Soal' }} {{ $type === 'pre' ? 'Pre-test' : 'Post-test' }}</h1>
            <p class="mt-1 text-sm text-slate-600">Modul: {{ $module->title }}. Pilih format soal dan kunci jawaban.</p>
        </div>

        <form method="POST" data-question-format-form action="{{ $question->exists ? route('admin.modules.questions.update', [$module, $type, $question]) : route('admin.modules.questions.store', [$module, $type]) }}" class="glass-card space-y-5 rounded-2xl p-6 sm:p-8">
            @csrf
            @if ($question->exists)
                @method('PUT')
            @endif
            <input type="hidden" name="type" value="{{ $type }}">

            <div>
                <p id="question_text_label" class="mb-1.5 block text-sm font-semibold text-slate-800">Teks soal <span class="text-rose-600" aria-label="wajib diisi">*</span></p>
                <div data-question-rich-editor
                    data-question-image-upload-url="{{ route('admin.modules.question-images.store', $module) }}"
                    data-question-image-prefix="/modules/{{ $module->id }}/question-images/"
                    class="space-y-2">
                    <div data-question-rich-toolbar class="question-rich-toolbar" role="toolbar" aria-label="Format teks soal">
                        @foreach (['bold' => ['Bold', 'Tebal'], 'italic' => ['Italic', 'Miring'], 'underline' => ['Underline', 'Garis bawah'], 'bulletList' => ['List', 'Daftar bullet'], 'orderedList' => ['ListOrdered', 'Daftar bernomor']] as $command => [$icon, $label])
                            <button type="button" data-question-rich-command="{{ $command }}" aria-label="{{ $label }}" aria-pressed="false" class="question-toolbar-button"><i data-lucide="{{ $icon }}" class="h-4 w-4"></i></button>
                        @endforeach
                        <button type="button" data-question-add-image aria-label="Tambah gambar pada teks soal" title="JPG/PNG, maksimal 10 MB; 5 gambar per teks" class="question-toolbar-button"><i data-lucide="ImagePlus" class="h-4 w-4"></i></button>
                    </div>
                    <input type="file" data-question-image-input accept="image/jpeg,image/png" class="hidden">
                    <p data-question-image-error role="alert" class="hidden text-sm text-rose-700"></p>
                    <div data-question-rich-content class="question-rich-editor question-rich-text-content" role="textbox" aria-labelledby="question_text_label" aria-multiline="true"></div>
                    <textarea id="question_text" name="question_text" data-question-rich-input class="hidden">{{ old('question_text', $question->question_text) }}</textarea>
                    <p data-question-rich-error role="alert" class="hidden text-sm text-rose-700"></p>
                </div>
                @error('question_text')<p class="mt-1.5 text-sm text-rose-700">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="question_format" class="mb-1.5 block text-sm font-semibold text-slate-800">Format soal <span class="text-rose-600" aria-label="wajib diisi">*</span></label>
                <select id="question_format" name="question_format" data-question-format required class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm">
                    @foreach (['multiple_choice' => 'Pilihan ganda', 'checkbox' => 'Checkbox (lebih dari satu jawaban)', 'true_false' => 'Benar / Salah'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('question_format', $question->question_format ?? 'multiple_choice') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('question_format')<p class="mt-1.5 text-sm text-rose-700">{{ $message }}</p>@enderror
                <p class="mt-1.5 text-xs text-slate-500">Pilihan A dan B wajib; pilihan C dan D dapat ditambahkan berurutan. Minimal 2 opsi.</p>
            </div>

            @php($options = old('options', $question->options ?? ['A' => '', 'B' => '']))
            @php($correctKeys = old('correct_keys', $question->answer_keys))
            @foreach (['A', 'B', 'C', 'D'] as $key)
                <div data-question-option-wrap="{{ $key }}">
                    <label for="option_{{ $key }}" class="mb-1.5 block text-sm font-semibold text-slate-800">Pilihan {{ $key }} @if (in_array($key, ['A', 'B'], true))<span class="text-rose-600" aria-label="wajib diisi">*</span>@else<span class="font-normal text-slate-500">(Opsional)</span>@endif</label>
                    <input id="option_{{ $key }}" name="options[{{ $key }}]" value="{{ $options[$key] ?? '' }}" @required(in_array($key, ['A', 'B'], true)) maxlength="255" data-question-option="{{ $key }}" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm">
                    @error('options.'.$key)<p class="mt-1.5 text-sm text-rose-700">{{ $message }}</p>@enderror
                </div>
            @endforeach
            @error('options')<p class="text-sm text-rose-700">{{ $message }}</p>@enderror

            <div>
                <fieldset>
                    <legend class="mb-1.5 block text-sm font-semibold text-slate-800">Kunci jawaban <span class="text-rose-600" aria-label="wajib diisi">*</span></legend>
                    @foreach (['A', 'B', 'C', 'D'] as $key)
                        <label data-question-correct-wrap="{{ $key }}" class="mr-3 inline-flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm">
                            <input type="radio" name="correct_keys[]" value="{{ $key }}" data-question-correct-choice="{{ $key }}" @checked(in_array($key, $correctKeys, true)) class="border-slate-300 text-maroon-800 focus:ring-maroon-600">
                            <span>{{ $key }}</span>
                        </label>
                    @endforeach
                    @error('correct_keys')<p class="mt-1.5 text-sm text-rose-700">{{ $message }}</p>@enderror
                    @error('correct_keys.*')<p class="mt-1.5 text-sm text-rose-700">{{ $message }}</p>@enderror
                </fieldset>
            </div>

            <div>
                <p id="explanation_label" class="mb-1.5 block text-sm font-semibold text-slate-800">Pembahasan <span class="text-rose-600" aria-label="wajib diisi">*</span></p>
                <div data-question-rich-editor
                    data-question-image-upload-url="{{ route('admin.modules.question-images.store', $module) }}"
                    data-question-image-prefix="/modules/{{ $module->id }}/question-images/"
                    class="space-y-2">
                    <div data-question-rich-toolbar class="question-rich-toolbar" role="toolbar" aria-label="Format pembahasan">
                        @foreach (['bold' => ['Bold', 'Tebal'], 'italic' => ['Italic', 'Miring'], 'underline' => ['Underline', 'Garis bawah'], 'bulletList' => ['List', 'Daftar bullet'], 'orderedList' => ['ListOrdered', 'Daftar bernomor']] as $command => [$icon, $label])
                            <button type="button" data-question-rich-command="{{ $command }}" aria-label="{{ $label }}" aria-pressed="false" class="question-toolbar-button"><i data-lucide="{{ $icon }}" class="h-4 w-4"></i></button>
                        @endforeach
                        <button type="button" data-question-add-image aria-label="Tambah gambar pada pembahasan" title="JPG/PNG, maksimal 10 MB; 5 gambar per teks" class="question-toolbar-button"><i data-lucide="ImagePlus" class="h-4 w-4"></i></button>
                    </div>
                    <input type="file" data-question-image-input accept="image/jpeg,image/png" class="hidden">
                    <p data-question-image-error role="alert" class="hidden text-sm text-rose-700"></p>
                    <div data-question-rich-content class="question-rich-editor question-rich-text-content" role="textbox" aria-labelledby="explanation_label" aria-multiline="true"></div>
                    <textarea id="explanation" name="explanation" data-question-rich-input class="hidden">{{ old('explanation', $question->explanation) }}</textarea>
                    <p data-question-rich-error role="alert" class="hidden text-sm text-rose-700"></p>
                </div>
                @error('explanation')<p class="mt-1.5 text-sm text-rose-700">{{ $message }}</p>@enderror
            </div>

            <div class="flex flex-col-reverse gap-3 border-t border-slate-100 pt-5 sm:flex-row sm:justify-end">
                <a href="{{ route('admin.modules.questions.index', [$module, $type]) }}" class="inline-flex min-h-10 items-center justify-center rounded-xl border border-slate-300 px-4 py-2.5 text-center text-sm font-semibold text-slate-700 hover:bg-slate-50">Batal</a>
                <button type="submit" class="inline-flex min-h-10 items-center justify-center rounded-xl bg-maroon-800 px-5 py-2.5 text-sm font-semibold text-white hover:bg-maroon-900">Simpan Soal</button>
            </div>
        </form>
    </section>
@endcomponent
