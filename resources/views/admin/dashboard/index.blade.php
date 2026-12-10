{{-- FR-A10, AC-40, AC-71 --}}
@component('layouts.admin', ['title' => $title])
    <div class="space-y-7">
        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ([
                ['Jumlah Learner', $learnerCount],
                ['Jumlah Modul', $moduleCount],
                ['Tes Selesai', $completedTestCount],
            ] as [$label, $value])
                <article class="glass-card rounded-2xl p-6">
                    <p class="text-sm font-semibold text-slate-500">{{ $label }}</p>
                    <p class="mt-3 text-3xl font-extrabold text-maroon-800">{{ number_format($value) }}</p>
                </article>
            @endforeach
        </section>

        <section class="glass-card rounded-2xl p-6 sm:p-8">
            <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                <div>
                    <h1 class="text-xl font-bold text-slate-900">Rata-rata skor per modul</h1>
                    <p class="mt-1 text-sm text-slate-500">Learner dengan skor pre dan post selesai.</p>
                </div>
                <div class="flex flex-wrap gap-3">
                    <a href="{{ route('admin.modules.index') }}" class="rounded-xl bg-maroon-800 px-4 py-2.5 text-sm font-semibold text-white hover:bg-maroon-900">Kelola Modul</a>
                    <a href="/admin/questions" class="rounded-xl border border-maroon-200 bg-white px-4 py-2.5 text-sm font-semibold text-maroon-800 hover:bg-maroon-50">Kelola Soal</a>
                </div>
            </div>

            <div class="relative z-20 mt-6 rounded-xl bg-slate-50 p-4">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                    <form method="GET" action="{{ route('admin.dashboard') }}" class="flex min-w-0 flex-1 items-center gap-2">
                        <input type="hidden" name="owner" value="{{ $filters['owner'] }}">
                        <input type="hidden" name="popularity" value="{{ $filters['popularity'] }}">
                        <label for="module_search" class="sr-only">Cari nama modul</label>
                        <input id="module_search" name="search" type="search" value="{{ $filters['search'] }}" maxlength="150" class="h-11 min-w-0 flex-1 rounded-xl border border-slate-200 bg-white px-3 text-sm focus:border-maroon-600 focus:outline-none focus:ring-2 focus:ring-maroon-100" placeholder="Masukkan nama modul">
                        <button type="submit" class="relative inline-flex h-11 w-full shrink-0 items-center justify-center rounded-xl bg-maroon-800 px-4 text-sm font-semibold text-white hover:bg-maroon-900 sm:w-auto sm:min-w-[98px]">
                            <i data-lucide="search" class="absolute left-4 h-4 w-4"></i>
                            Cari
                        </button>
                    </form>

                    <details class="relative shrink-0 self-start sm:self-auto" @if ($errors->any()) open @endif>
                        <summary class="relative flex h-11 cursor-pointer list-none items-center justify-center rounded-xl bg-maroon-800 px-4 text-sm font-semibold text-white hover:bg-maroon-900">
                            <i data-lucide="sliders-horizontal" class="absolute left-4 h-4 w-4"></i>
                            Filter
                        </summary>
                        <div class="absolute right-0 z-40 mt-2 w-80 max-w-[calc(100vw-2rem)] rounded-2xl border border-slate-200 bg-white p-5 shadow-xl">
                            <form method="GET" action="{{ route('admin.dashboard') }}" class="space-y-4">
                                <input type="hidden" name="search" value="{{ $filters['search'] }}">
                                <div>
                                    <label for="module_owner" class="mb-1.5 block text-sm font-semibold text-slate-700">Kepemilikan</label>
                                    <select id="module_owner" name="owner" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm focus:border-maroon-600 focus:outline-none focus:ring-2 focus:ring-maroon-100">
                                        <option value="all" @selected($filters['owner'] === 'all')>Semua modul</option>
                                        <option value="mine" @selected($filters['owner'] === 'mine')>Modul saya</option>
                                        <option value="others" @selected($filters['owner'] === 'others')>Modul admin lain</option>
                                    </select>
                                </div>
                                <div>
                                    <label for="module_popularity" class="mb-1.5 block text-sm font-semibold text-slate-700">Popularitas (tes selesai)</label>
                                    <select id="module_popularity" name="popularity" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm focus:border-maroon-600 focus:outline-none focus:ring-2 focus:ring-maroon-100">
                                        <option value="all" @selected($filters['popularity'] === 'all')>Urutan nama</option>
                                        <option value="most" @selected($filters['popularity'] === 'most')>Paling populer</option>
                                        <option value="least" @selected($filters['popularity'] === 'least')>Paling sedikit tes</option>
                                    </select>
                                </div>
                                @foreach ($errors->all() as $error)
                                    <p class="text-sm text-rose-700">{{ $error }}</p>
                                @endforeach
                                <div class="flex gap-2">
                                    <button type="submit" class="rounded-xl bg-maroon-800 px-4 py-2.5 text-sm font-semibold text-white hover:bg-maroon-900">Terapkan</button>
                                    <a href="{{ $filters['search'] === '' ? route('admin.dashboard') : route('admin.dashboard', ['search' => $filters['search']]) }}" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Atur ulang</a>
                                </div>
                            </form>
                        </div>
                    </details>
                </div>
            </div>

            @if ($moduleAverages->isEmpty())
                <p class="mt-6 rounded-xl bg-slate-50 px-4 py-5 text-sm text-slate-500">Tidak ada modul yang sesuai dengan filter.</p>
            @else
                <div class="mt-6 space-y-5">
                    @foreach ($moduleAverages as $module)
                        @php
                            $pre = $module->average_pre === null ? null : (float) $module->average_pre;
                            $post = $module->average_post === null ? null : (float) $module->average_post;
                        @endphp
                        <article class="rounded-xl border border-slate-100 p-4">
                            <h2 class="font-semibold text-slate-900">{{ $module->title }}</h2>
                            <p class="mt-1 text-xs text-slate-500">Tes selesai: {{ number_format($module->completed_test_count) }}</p>
                            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                                @foreach ([['Pre', $pre], ['Post', $post]] as [$label, $score])
                                    <div>
                                        <div class="mb-1 flex justify-between text-xs font-semibold text-slate-600">
                                            <span>{{ $label }}</span>
                                            <span>{{ $score === null ? '-' : number_format($score, 2, '.', '') }}</span>
                                        </div>
                                        <div class="h-2.5 overflow-hidden rounded-full bg-slate-100">
                                            <div class="h-full rounded-full bg-maroon-800" style="width: {{ $score === null ? 0 : min(100, max(0, $score)) }}%"></div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>
    </div>
@endcomponent
