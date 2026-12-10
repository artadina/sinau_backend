{{-- FR-A08, FR-A09, AC-39 --}}
@component('layouts.admin', ['title' => $title])
    <section class="space-y-6">
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Rekap Hasil</h1>
                <p class="mt-1 text-xs text-slate-600">Pantau skor pre-test, post-test, selisih nilai, dan progres unit setiap learner.</p>
            </div>
            <div class="inline-flex shrink-0 items-center gap-2 self-start rounded-xl border border-maroon-100 bg-maroon-50/80 px-3.5 py-2 text-xs font-semibold text-maroon-800 shadow-2xs sm:self-auto">
                <i data-lucide="bar-chart-3" class="h-4 w-4"></i>
                <span class="tabular-nums">{{ number_format($rows->total()) }} data hasil</span>
            </div>
        </div>

        <div class="glass-card rounded-2xl p-5 sm:p-6">
            <form method="GET" action="{{ route('admin.results.index') }}" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-12 lg:items-end">
                <div class="sm:col-span-2 lg:col-span-6">
                    <label for="module_id" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-slate-600">Modul</label>
                    <select id="module_id" name="module_id" class="h-11 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm focus:border-maroon-600 focus:outline-none focus:ring-2 focus:ring-maroon-100">
                        <option value="">Semua modul</option>
                        @foreach ($modules as $module)
                            <option value="{{ $module->id }}" @selected((string) ($filters['module_id'] ?? '') === (string) $module->id)>{{ $module->title }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="lg:col-span-3">
                    <label for="date_from" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-slate-600">Tes selesai mulai</label>
                    <input id="date_from" name="date_from" type="date" value="{{ $filters['date_from'] ?? '' }}" class="h-11 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm focus:border-maroon-600 focus:outline-none focus:ring-2 focus:ring-maroon-100">
                </div>
                <div class="lg:col-span-3">
                    <label for="date_to" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-slate-600">Tes selesai sampai</label>
                    <input id="date_to" name="date_to" type="date" value="{{ $filters['date_to'] ?? '' }}" class="h-11 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm focus:border-maroon-600 focus:outline-none focus:ring-2 focus:ring-maroon-100">
                </div>
                @foreach ($errors->all() as $error)
                    <p class="text-xs font-medium text-rose-700 sm:col-span-2 lg:col-span-12">{{ $error }}</p>
                @endforeach
                <div class="flex flex-wrap items-center justify-between gap-3 sm:col-span-2 lg:col-span-12">
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="submit" class="inline-flex h-10 items-center justify-center gap-2 rounded-xl bg-maroon-800 px-4 text-xs font-semibold text-white shadow-xs transition hover:bg-maroon-900">
                            <i data-lucide="sliders-horizontal" class="h-4 w-4"></i>
                            <span>Terapkan filter</span>
                        </button>
                        <a href="{{ route('admin.results.index') }}" class="inline-flex h-10 items-center justify-center rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50">Atur ulang</a>
                    </div>
                    <a href="{{ route('admin.results.export', request()->query()) }}" class="inline-flex h-10 items-center justify-center gap-2 rounded-xl border border-maroon-200 bg-white px-4 text-xs font-semibold text-maroon-800 shadow-xs transition hover:border-maroon-300 hover:bg-maroon-50">
                        <i data-lucide="download" class="h-4 w-4"></i>
                        <span>Ekspor CSV</span>
                    </a>
                </div>
            </form>
        </div>

        <div class="glass-card overflow-hidden rounded-2xl">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[860px] text-left text-xs">
                    <thead class="border-b border-maroon-100 bg-maroon-50/90 text-xs uppercase tracking-wide text-maroon-900">
                        <tr>
                            <th scope="col" class="whitespace-nowrap py-3.5 pl-6 pr-4 font-semibold">Pengguna</th>
                            <th scope="col" class="whitespace-nowrap px-4 py-3.5 font-semibold">Modul</th>
                            <th scope="col" class="whitespace-nowrap px-4 py-3.5 text-right font-semibold">Skor pre</th>
                            <th scope="col" class="whitespace-nowrap px-4 py-3.5 text-right font-semibold">Skor post</th>
                            <th scope="col" class="whitespace-nowrap px-4 py-3.5 text-right font-semibold">Selisih</th>
                            <th scope="col" class="whitespace-nowrap py-3.5 pl-4 pr-6 text-right font-semibold">Unit selesai</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white/70">
                        @forelse ($rows as $row)
                            @php
                                $diffValue = $row['difference'] === '-' ? null : (float) $row['difference'];
                                [$doneUnits, $totalUnits] = array_pad(array_map('intval', explode('/', $row['units'])), 2, 0);
                                $allUnitsDone = $totalUnits > 0 && $doneUnits >= $totalUnits;
                            @endphp
                            <tr class="align-middle transition-colors hover:bg-maroon-50/35">
                                <td class="py-3.5 pl-6 pr-4">
                                    <span class="font-semibold text-slate-900">{{ $row['learner'] }}</span>
                                </td>
                                <td class="min-w-[180px] px-4 py-3.5 font-medium text-slate-700">{{ $row['module'] }}</td>
                                <td @class([
                                    'whitespace-nowrap px-4 py-3.5 text-right font-medium tabular-nums',
                                    'text-slate-400' => $row['pre'] === '-',
                                    'text-slate-700' => $row['pre'] !== '-',
                                ])>{{ $row['pre'] }}</td>
                                <td @class([
                                    'whitespace-nowrap px-4 py-3.5 text-right font-semibold tabular-nums',
                                    'text-slate-400' => $row['post'] === '-',
                                    'text-slate-900' => $row['post'] !== '-',
                                ])>{{ $row['post'] }}</td>
                                <td class="whitespace-nowrap px-4 py-3.5 text-right">
                                    @if ($diffValue === null)
                                        <span class="font-medium text-slate-400">{{ $row['difference'] }}</span>
                                    @else
                                        <span @class([
                                            'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold tabular-nums ring-1 ring-inset',
                                            'bg-emerald-50 text-emerald-700 ring-emerald-200/70' => $diffValue > 0,
                                            'bg-rose-50 text-rose-700 ring-rose-200/70' => $diffValue < 0,
                                            'bg-slate-100 text-slate-600 ring-slate-200/80' => $diffValue == 0.0,
                                        ])>{{ $row['difference'] }}</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap py-3.5 pl-4 pr-6 text-right">
                                    <span @class([
                                        'inline-flex items-center rounded-lg px-2.5 py-1 text-xs font-semibold tabular-nums ring-1 ring-inset',
                                        'bg-emerald-50 text-emerald-700 ring-emerald-200/70' => $allUnitsDone,
                                        'bg-slate-100 text-slate-700 ring-slate-200/80' => ! $allUnitsDone,
                                    ])>{{ $row['units'] }}</span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-6 py-12 text-center">
                                    <div class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-400">
                                        <i data-lucide="bar-chart-3" class="h-5 w-5"></i>
                                    </div>
                                    <p class="mt-3 text-sm font-semibold text-slate-700">Belum ada tes selesai yang sesuai filter.</p>
                                    <p class="mt-1 text-xs text-slate-500">Coba pilih modul lain atau ubah rentang tanggal tes selesai.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($rows->hasPages())
                <div class="border-t border-slate-100 px-6 py-4">
                    {{ $rows->links() }}
                </div>
            @endif
        </div>
    </section>
@endcomponent
