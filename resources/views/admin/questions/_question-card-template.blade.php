<template data-question-template>
    <article data-question-card class="space-y-4 rounded-xl border border-slate-200 bg-white p-4 sm:p-5">
        <div class="flex items-center justify-between gap-3">
            <h3 class="font-semibold text-slate-900">Soal <span data-question-number></span></h3>
            <button type="button" data-remove-question class="rounded-lg border border-rose-200 px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-50">Hapus kartu</button>
        </div>
        <div>
            <p id="question-__INDEX__-text-label" class="mb-1.5 block text-sm font-semibold text-slate-800">Teks soal <span class="text-rose-600" aria-label="wajib diisi">*</span></p>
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
                <div data-question-rich-content class="question-rich-editor question-rich-text-content" role="textbox" aria-labelledby="question-__INDEX__-text-label" aria-multiline="true"></div>
                <textarea id="question-__INDEX__-text" name="questions[__INDEX__][question_text]" data-question-rich-input data-question-text class="hidden"></textarea>
                <p data-question-rich-error role="alert" class="hidden text-sm text-rose-700"></p>
            </div>
            <p data-error-for="questions.__INDEX__.question_text" class="mt-1 hidden text-sm text-rose-700"></p>
        </div>
        <div>
            <label for="question-__INDEX__-format" class="mb-1.5 block text-sm font-semibold text-slate-800">Format soal <span class="text-rose-600" aria-label="wajib diisi">*</span></label>
            <select id="question-__INDEX__-format" name="questions[__INDEX__][question_format]" required data-question-format class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm">
                <option value="multiple_choice">Pilihan ganda</option>
                <option value="checkbox">Checkbox (lebih dari satu jawaban)</option>
                <option value="true_false">Benar / Salah</option>
            </select>
            <p data-error-for="questions.__INDEX__.question_format" class="mt-1 hidden text-sm text-rose-700"></p>
            <p class="mt-1.5 text-xs text-slate-500">Pilihan A dan B wajib; pilihan C dan D dapat ditambahkan berurutan. Minimal 2 opsi.</p>
        </div>
        <div class="grid gap-3 sm:grid-cols-2">
            @foreach (['A', 'B', 'C', 'D'] as $key)
                <div data-question-option-wrap="{{ $key }}">
                    <label for="question-__INDEX__-option-{{ $key }}" class="mb-1.5 block text-sm font-semibold text-slate-800">Pilihan {{ $key }} @if (in_array($key, ['A', 'B'], true))<span class="text-rose-600" aria-label="wajib diisi">*</span>@else<span class="font-normal text-slate-500">(Opsional)</span>@endif</label>
                    <input id="question-__INDEX__-option-{{ $key }}" name="questions[__INDEX__][options][{{ $key }}]" maxlength="255" @required(in_array($key, ['A', 'B'], true)) data-question-option="{{ $key }}" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm">
                    <p data-error-for="questions.__INDEX__.options.{{ $key }}" class="mt-1 hidden text-sm text-rose-700"></p>
                </div>
            @endforeach
        </div>
        <p data-error-for="questions.__INDEX__.options" class="hidden text-sm text-rose-700"></p>
        <div class="grid gap-3 sm:grid-cols-2">
            <div>
                <fieldset>
                    <legend class="mb-1.5 block text-sm font-semibold text-slate-800">Kunci jawaban <span class="text-rose-600" aria-label="wajib diisi">*</span></legend>
                    @foreach (['A', 'B', 'C', 'D'] as $key)
                        <label data-question-correct-wrap="{{ $key }}" class="mb-2 mr-2 inline-flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm">
                            <input type="radio" name="questions[__INDEX__][correct_keys][]" value="{{ $key }}" data-question-correct-choice="{{ $key }}" class="border-slate-300 text-maroon-800 focus:ring-maroon-600">
                            <span>{{ $key }}</span>
                        </label>
                    @endforeach
                    <p data-error-for="questions.__INDEX__.correct_keys" class="mt-1 hidden text-sm text-rose-700"></p>
                </fieldset>
            </div>
            <div>
                <p id="question-__INDEX__-explanation-label" class="mb-1.5 block text-sm font-semibold text-slate-800">Pembahasan <span class="text-rose-600" aria-label="wajib diisi">*</span></p>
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
                    <div data-question-rich-content class="question-rich-editor question-rich-text-content" role="textbox" aria-labelledby="question-__INDEX__-explanation-label" aria-multiline="true"></div>
                    <textarea id="question-__INDEX__-explanation" name="questions[__INDEX__][explanation]" data-question-rich-input data-question-explanation class="hidden"></textarea>
                    <p data-question-rich-error role="alert" class="hidden text-sm text-rose-700"></p>
                </div>
                <p data-error-for="questions.__INDEX__.explanation" class="mt-1 hidden text-sm text-rose-700"></p>
            </div>
        </div>
    </article>
</template>
