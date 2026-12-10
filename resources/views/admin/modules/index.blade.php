{{-- FR-A02, PS-30, AC-73 --}}
@component('layouts.admin', ['title' => 'Kelola Modul'])
    <section class="space-y-6">
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Kelola Modul</h1>
                <p class="mt-1 text-sm text-slate-600">Buat dan kelola modul milik Anda melalui alur review.</p>
            </div>
            <a href="{{ route('admin.modules.create') }}" class="inline-flex items-center justify-center rounded-xl bg-maroon-800 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-maroon-900">
                Tambah Modul
            </a>
        </div>

        <div class="glass-card relative z-20 rounded-2xl p-4 sm:p-5">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                <form method="GET" action="{{ route('admin.modules.index') }}" class="flex min-w-0 flex-1 items-center gap-2">
                    <input type="hidden" name="owner" value="{{ $filters['owner'] }}">
                    <input type="hidden" name="popularity" value="{{ $filters['popularity'] }}">
                    <input type="hidden" name="status" value="{{ $filters['status'] }}">
                    <input type="hidden" name="active_period" value="{{ $filters['active_period'] }}">
                    <label for="module_search" class="sr-only">Cari nama modul</label>
                    <input id="module_search" name="search" type="search" value="{{ $filters['search'] }}" maxlength="150" class="h-11 min-w-0 flex-1 rounded-xl border border-slate-200 bg-white px-3 text-sm focus:border-maroon-600 focus:outline-none focus:ring-2 focus:ring-maroon-100" placeholder="Cari nama modul">
                    <button type="submit" class="inline-flex h-11 w-full shrink-0 items-center justify-center gap-2 rounded-xl bg-maroon-800 px-4 text-sm font-semibold text-white transition hover:bg-maroon-900 sm:w-auto sm:min-w-[98px]">
                        <i data-lucide="search" class="h-4 w-4"></i>
                        <span>Cari</span>
                    </button>
                </form>

                <details class="relative shrink-0 self-start sm:self-auto" @if ($errors->any()) open @endif>
                    <summary class="inline-flex h-11 cursor-pointer list-none items-center justify-center gap-2 rounded-xl bg-maroon-800 px-4 text-sm font-semibold text-white transition hover:bg-maroon-900">
                        <i data-lucide="sliders-horizontal" class="h-4 w-4"></i>
                        <span>Filter</span>
                    </summary>
                    <div class="absolute right-0 z-40 mt-2 w-80 max-w-[calc(100vw-2rem)] rounded-2xl border border-slate-200 bg-white p-5 shadow-xl">
                        <form method="GET" action="{{ route('admin.modules.index') }}" class="space-y-4">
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
                            <div>
                                <label for="module_status" class="mb-1.5 block text-sm font-semibold text-slate-700">Status modul</label>
                                <select id="module_status" name="status" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm focus:border-maroon-600 focus:outline-none focus:ring-2 focus:ring-maroon-100">
                                    <option value="all" @selected($filters['status'] === 'all')>Semua status</option>
                                    <option value="draft" @selected($filters['status'] === 'draft')>Draft</option>
                                    <option value="submitted" @selected($filters['status'] === 'submitted')>Menunggu review</option>
                                    <option value="revision_required" @selected($filters['status'] === 'revision_required')>Perlu revisi</option>
                                    <option value="approved" @selected($filters['status'] === 'approved')>Disetujui (terjadwal)</option>
                                    <option value="published" @selected($filters['status'] === 'published')>Terbit</option>
                                    <option value="archived" @selected($filters['status'] === 'archived')>Diarsipkan</option>
                                </select>
                            </div>
                            <div>
                                <label for="module_active_period" class="mb-1.5 block text-sm font-semibold text-slate-700">Periode aktif</label>
                                <select id="module_active_period" name="active_period" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm focus:border-maroon-600 focus:outline-none focus:ring-2 focus:ring-maroon-100">
                                    <option value="all" @selected($filters['active_period'] === 'all')>Semua periode</option>
                                    <option value="active" @selected($filters['active_period'] === 'active')>Aktif</option>
                                    <option value="ended" @selected($filters['active_period'] === 'ended')>Berakhir</option>
                                </select>
                            </div>
                            @foreach ($errors->all() as $error)
                                <p class="text-sm text-rose-700">{{ $error }}</p>
                            @endforeach
                            <div class="flex gap-2">
                                <button type="submit" class="rounded-xl bg-maroon-800 px-4 py-2.5 text-sm font-semibold text-white hover:bg-maroon-900">Terapkan</button>
                                <a href="{{ $filters['search'] === '' ? route('admin.modules.index') : route('admin.modules.index', ['search' => $filters['search']]) }}" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Atur ulang</a>
                            </div>
                        </form>
                    </div>
                </details>
            </div>
        </div>

        @if (session('error'))
            <div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                {{ session('error') }}
            </div>
        @endif

        <div class="glass-card overflow-hidden rounded-2xl">
            @if ($modules->isEmpty())
                <div class="px-6 py-12 text-center">
                    @if ($filters['search'] !== '' || $filters['owner'] !== 'all' || $filters['popularity'] !== 'all' || $filters['status'] !== 'all' || $filters['active_period'] !== 'all')
                        <h2 class="text-base font-semibold text-slate-900">Modul tidak ditemukan</h2>
                        <p class="mt-1 text-sm text-slate-600">Coba ubah filter atau kata pencarian.</p>
                    @else
                        <h2 class="text-base font-semibold text-slate-900">Belum ada modul</h2>
                        <p class="mt-1 text-sm text-slate-600">Tambahkan modul pertama untuk mulai menyusun materi.</p>
                    @endif
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[860px] text-left text-xs">
                        <thead class="border-b border-maroon-100 bg-maroon-50/90 text-xs uppercase tracking-wide text-maroon-900">
                            <tr>
                                <th scope="col" class="whitespace-nowrap py-3.5 pl-5 pr-3.5 font-semibold">Modul</th>
                                <th scope="col" class="whitespace-nowrap px-3.5 py-3.5 font-semibold">Unit</th>
                                <th scope="col" class="whitespace-nowrap px-3.5 py-3.5 font-semibold">Status</th>
                                <th scope="col" class="whitespace-nowrap px-3.5 py-3.5 font-semibold">Periode aktif</th>
                                <th scope="col" class="whitespace-nowrap px-3.5 py-3.5 font-semibold">Pemilik</th>
                                <th scope="col" class="whitespace-nowrap py-3.5 pl-3.5 pr-5 text-right font-semibold">Tindakan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white/70">
                            @foreach ($modules as $module)
                                <tr class="align-middle transition-colors hover:bg-maroon-50/35">
                                    <td class="min-w-[240px] max-w-[320px] py-4 pl-5 pr-3.5">
                                        <div class="flex items-start gap-3">
                                            @if ($module->cover_image)
                                                <img src="{{ asset('storage/'.$module->cover_image) }}" alt="Sampul {{ $module->title }}" class="h-12 w-16 shrink-0 rounded-xl border border-slate-200/80 bg-slate-50 object-cover shadow-xs">
                                            @else
                                                <div class="flex h-12 w-16 shrink-0 items-center justify-center rounded-xl border border-maroon-100 bg-maroon-50 text-xs font-bold tracking-wide text-maroon-800">SINAU</div>
                                            @endif
                                            <div class="min-w-0 flex-1">
                                                <p class="text-sm font-semibold leading-snug text-slate-900">{{ $module->title }}</p>
                                                <p class="mt-1 line-clamp-2 text-xs leading-relaxed text-slate-500">{{ $module->description }}</p>
                                                <p class="mt-1.5 text-xs font-medium text-slate-500">Tes selesai: {{ number_format($module->completed_test_count) }}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="whitespace-nowrap px-3.5 py-4 font-medium tabular-nums text-slate-700">{{ $module->units_count }} unit</td>
                                    <td class="whitespace-nowrap px-3.5 py-4">
                                        <span @class([
                                            'inline-flex items-center whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ring-inset',
                                            'bg-emerald-50 text-emerald-700 ring-emerald-200/70' => $module->status === 'published',
                                            'bg-amber-50 text-amber-800 ring-amber-200/70' => in_array($module->status, ['draft', 'revision_required'], true),
                                            'bg-sky-50 text-sky-800 ring-sky-200/70' => in_array($module->status, ['submitted', 'approved'], true),
                                            'bg-slate-100 text-slate-700 ring-slate-200/80' => $module->status === 'archived',
                                        ])>{{ [
                                            'draft' => 'Draft',
                                            'submitted' => 'Menunggu review',
                                            'revision_required' => 'Perlu revisi',
                                            'approved' => 'Disetujui (terjadwal)',
                                            'published' => 'Terbit',
                                            'archived' => 'Diarsipkan',
                                        ][$module->status] ?? $module->status }}</span>
                                    </td>
                                    <td class="whitespace-nowrap px-3.5 py-4 text-slate-700">
                                        @if ($module->activePeriodLabel())
                                            <p class="font-medium tabular-nums text-slate-700">{{ $module->activePeriodLabel() }}</p>
                                            <span @class([
                                                'mt-1.5 inline-flex items-center whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset',
                                                'bg-sky-50 text-sky-800 ring-sky-200/70' => $module->activePeriodStatus() === 'Terjadwal',
                                                'bg-emerald-50 text-emerald-700 ring-emerald-200/70' => $module->activePeriodStatus() === 'Aktif',
                                                'bg-slate-100 text-slate-600 ring-slate-200/80' => $module->activePeriodStatus() === 'Berakhir',
                                            ])>{{ $module->activePeriodStatus() }}</span>
                                            @if ($module->created_by === auth()->id() && $module->pending_extension_count > 0)
                                                <p class="mt-1 text-xs font-medium text-amber-800">Perpanjangan diajukan</p>
                                            @endif
                                        @else
                                            <span class="text-slate-400">-</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-3.5 py-4 font-medium text-slate-700">{{ $module->creator?->display_name ?? 'Tidak diketahui' }}</td>
                                    <td class="whitespace-nowrap py-4 pl-3.5 pr-5 text-right">
                                        <div class="inline-flex flex-wrap items-center justify-end gap-2">
                                            @if ($module->created_by === auth()->id())
                                                <a href="{{ route('admin.modules.show', $module) }}" class="inline-flex items-center justify-center whitespace-nowrap rounded-lg border border-maroon-200 bg-white px-3 py-1.5 text-xs font-semibold text-maroon-800 shadow-xs transition hover:border-maroon-300 hover:bg-maroon-50">Quality Gate</a>
                                                @if (in_array($module->status, ['draft', 'revision_required'], true))
                                                    <form method="POST" action="{{ route('admin.modules.destroy', $module) }}" onsubmit="return confirm('Yakin ingin menghapus modul ini? Tindakan ini tidak dapat dibatalkan.')">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="inline-flex items-center justify-center whitespace-nowrap rounded-lg border border-rose-200 bg-white px-3 py-1.5 text-xs font-semibold text-rose-700 shadow-xs transition hover:border-rose-300 hover:bg-rose-50">Hapus draft</button>
                                                    </form>
                                                @endif
                                            @else
                                                <span class="inline-flex items-center whitespace-nowrap rounded-lg bg-slate-100/80 px-2.5 py-1 text-xs font-medium text-slate-500">Hanya-baca</span>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($modules->hasPages())
                    <div class="border-t border-slate-100 px-5 py-4">{{ $modules->links() }}</div>
                @endif
            @endif
        </div>
    </section>
@endcomponent
