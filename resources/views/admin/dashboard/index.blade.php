{{-- FR-A10, AC-40, AC-71 --}}
@component('layouts.admin', ['title' => $title])
    <div class="space-y-6">
        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ([
                ['Jumlah Learner', $learnerCount, 'users', 'Peserta terdaftar'],
                ['Jumlah Modul', $moduleCount, 'book-open', 'Total modul pembelajaran'],
                ['Tes Selesai', $completedTestCount, 'clipboard-check', 'Pengerjaan pre & post test'],
            ] as [$label, $value, $icon, $caption])
                <article class="glass-card relative overflow-hidden rounded-2xl p-5 sm:p-6">
                    <div class="flex items-start justify-between gap-4">
                        <div class="min-w-0">
                            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $label }}</p>
                            <p class="mt-2 text-3xl font-extrabold tracking-tight tabular-nums text-maroon-800">{{ number_format($value) }}</p>
                            <p class="mt-1.5 text-xs text-slate-500">{{ $caption }}</p>
                        </div>
                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-maroon-100 bg-maroon-50 text-maroon-800">
                            <i data-lucide="{{ $icon }}" class="h-5 w-5"></i>
                        </span>
                    </div>
                </article>
            @endforeach
        </section>

        <section class="glass-card rounded-2xl p-5 sm:p-7">
            <div class="flex flex-col justify-between gap-4 border-b border-slate-100 pb-5 sm:flex-row sm:items-center">
                <div>
                    <h1 class="text-xl font-bold text-slate-900">Rata-rata skor per modul</h1>
                    <p class="mt-1 text-xs text-slate-500">Learner dengan skor pre dan post selesai.</p>
                </div>
                <div class="flex flex-wrap gap-2.5">
                    <a href="{{ route('admin.modules.index') }}" class="inline-flex items-center justify-center rounded-xl bg-maroon-800 px-4 py-2.5 text-xs font-semibold text-white shadow-xs transition hover:bg-maroon-900">Kelola Modul</a>
                    <a href="/admin/questions" class="inline-flex items-center justify-center rounded-xl border border-maroon-200 bg-white px-4 py-2.5 text-xs font-semibold text-maroon-800 shadow-xs transition hover:border-maroon-300 hover:bg-maroon-50">Kelola Soal</a>
                </div>
            </div>

            <div class="relative z-20 mt-5 rounded-xl border border-slate-200/70 bg-slate-50/80 p-3.5">
                <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center">
                    <form method="GET" action="{{ route('admin.dashboard') }}" class="flex min-w-0 flex-1 items-center gap-2">
                        <input type="hidden" name="owner" value="{{ $filters['owner'] }}">
                        <input type="hidden" name="popularity" value="{{ $filters['popularity'] }}">
                        <label for="module_search" class="sr-only">Cari nama modul</label>
                        <input id="module_search" name="search" type="search" value="{{ $filters['search'] }}" maxlength="150" class="h-10 min-w-0 flex-1 rounded-xl border border-slate-200 bg-white px-3.5 text-sm focus:border-maroon-600 focus:outline-none focus:ring-2 focus:ring-maroon-100" placeholder="Masukkan nama modul">
                        <button type="submit" class="inline-flex h-10 shrink-0 items-center justify-center gap-2 rounded-xl bg-maroon-800 px-4 text-xs font-semibold text-white shadow-xs transition hover:bg-maroon-900">
                            <i data-lucide="search" class="h-4 w-4"></i>
                            <span>Cari</span>
                        </button>
                    </form>

                    <details class="relative shrink-0 self-start sm:self-auto" @if ($errors->any()) open @endif>
                        <summary class="inline-flex h-10 cursor-pointer list-none items-center justify-center gap-2 rounded-xl bg-maroon-800 px-4 text-xs font-semibold text-white shadow-xs transition hover:bg-maroon-900">
                            <i data-lucide="sliders-horizontal" class="h-4 w-4"></i>
                            <span>Filter</span>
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
                <div class="mt-5 rounded-xl border border-slate-200/80 bg-slate-50/70 px-5 py-8 text-center">
                    <p class="text-sm font-medium text-slate-600">Tidak ada modul yang sesuai dengan filter.</p>
                </div>
            @else
                <div class="mt-5 grid gap-4 md:grid-cols-2">
                    @foreach ($moduleAverages as $module)
                        @php
                            $pre = $module->average_pre === null ? null : (float) $module->average_pre;
                            $post = $module->average_post === null ? null : (float) $module->average_post;
                            $delta = ($pre !== null && $post !== null) ? $post - $pre : null;
                        @endphp
                        <article class="flex flex-col justify-between rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs transition hover:border-maroon-200 hover:shadow-sm">
                            <div class="flex items-start justify-between gap-3">
                                <h2 class="text-sm font-bold leading-snug text-slate-900">{{ $module->title }}</h2>
                                <span class="inline-flex shrink-0 items-center whitespace-nowrap rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold tabular-nums text-slate-600">
                                    Tes selesai: {{ number_format($module->completed_test_count) }}
                                </span>
                            </div>

                            <div class="mt-4 space-y-3">
                                @foreach ([['Pre', $pre, 'bg-maroon-300'], ['Post', $post, 'bg-maroon-800']] as [$label, $score, $barColor])
                                    <div>
                                        <div class="mb-1.5 flex items-center justify-between text-xs">
                                            <span class="font-semibold text-slate-600">{{ $label }}</span>
                                            <span @class([
                                                'font-bold tabular-nums',
                                                'text-slate-900' => $score !== null,
                                                'text-slate-400' => $score === null,
                                            ])>{{ $score === null ? '-' : number_format($score, 2, '.', '') }}</span>
                                        </div>
                                        <div class="h-2.5 overflow-hidden rounded-full bg-slate-100">
                                            <div class="h-full rounded-full {{ $barColor }} transition-all duration-300" style="width: {{ $score === null ? 0 : min(100, max(0, $score)) }}%"></div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            @if ($delta !== null)
                                <div class="mt-4 flex items-center justify-between border-t border-slate-100 pt-3 text-xs">
                                    <span class="font-medium text-slate-500">Perubahan rata-rata</span>
                                    <span @class([
                                        'inline-flex items-center rounded-full px-2 py-0.5 font-semibold tabular-nums',
                                        'bg-emerald-50 text-emerald-700' => $delta > 0,
                                        'bg-rose-50 text-rose-700' => $delta < 0,
                                        'bg-slate-100 text-slate-600' => $delta == 0.0,
                                    ])>
                                        {{ $delta > 0 ? '+' : '' }}{{ number_format($delta, 2, '.', '') }}
                                    </span>
                                </div>
                            @endif
                        </article>
                    @endforeach
                </div>
            @endif
        </section>
    </div>
@endcomponent
