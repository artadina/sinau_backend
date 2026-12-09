{{-- FR-SA07, PS-22, PS-27–PS-29 --}}
@component('layouts.superadmin', ['title' => 'Kelola Modul'])
    <section class="space-y-8">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">Kelola modul</h1>
            <p class="mt-1 text-sm text-slate-600">Antrean review, daftar modul, dan pengajuan perpanjangan.</p>
        </div>

        <nav class="flex flex-wrap gap-2 border-b border-slate-200" aria-label="Antrean modul">
            <a href="{{ route('superadmin.modules.index', ['tab' => 'review']) }}"
                @class([
                    'rounded-t-xl px-4 py-2.5 text-sm font-semibold',
                    'bg-maroon-800 text-white' => $activeTab === 'review',
                    'bg-white text-slate-600 hover:bg-maroon-50' => $activeTab !== 'review',
                ])>Review modul</a>
            <a href="{{ route('superadmin.modules.index', ['tab' => 'extensions']) }}"
                @class([
                    'rounded-t-xl px-4 py-2.5 text-sm font-semibold',
                    'bg-maroon-800 text-white' => $activeTab === 'extensions',
                    'bg-white text-slate-600 hover:bg-maroon-50' => $activeTab !== 'extensions',
                ])>Perpanjangan</a>
        </nav>

        @if ($activeTab === 'review')
        <div class="glass-card overflow-hidden rounded-2xl">
            <div class="border-b border-slate-100 px-5 py-4">
                <h2 class="font-bold text-slate-900">Antrean review</h2>
                <p class="mt-1 text-xs text-slate-600">Urutan berdasarkan urgensi tanggal tayang. Penanda SLA review 3 hari kerja dihitung terpisah.</p>
                <nav class="mt-3 flex flex-wrap gap-2" aria-label="Filter review">
                    @foreach (['all' => 'Semua', 'late' => 'Terlambat', 'today' => 'Hari ini'] as $filterKey => $filterLabel)
                        <a href="{{ route('superadmin.modules.index', ['tab' => 'review', 'filter' => $filterKey]) }}"
                            @class([
                                'rounded-full px-3 py-1 text-xs font-semibold',
                                'bg-slate-900 text-white' => $filter === $filterKey,
                                'bg-slate-100 text-slate-700 hover:bg-slate-200' => $filter !== $filterKey,
                            ])>{{ $filterLabel }}</a>
                    @endforeach
                </nav>
            </div>
            @forelse ($submissions as $module)
                <div class="flex flex-col gap-3 border-b border-slate-100 px-5 py-4 last:border-b-0 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p class="font-semibold text-slate-900">{{ $module->title }}</p>
                        <p class="mt-1 text-xs text-slate-500">Admin: {{ $module->creator?->display_name ?? 'Tidak diketahui' }} · Diajukan {{ $module->submitted_at?->format('d M Y H:i') }}</p>
                        <span class="mt-2 inline-flex rounded-full {{ $module->publication_urgency_class }} px-2.5 py-1 text-xs font-semibold">
                            {{ $module->publication_urgency_label }}
                        </span>
                        @if ($module->revision_of_id)
                            <span class="mt-2 inline-flex rounded-full bg-sky-50 px-2.5 py-1 text-xs font-semibold text-sky-800">Pengajuan ulang</span>
                        @endif
                        @if ($module->near_sla)
                            <span class="mt-2 inline-flex rounded-full {{ $module->past_sla ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-900' }} px-2.5 py-1 text-xs font-semibold">
                                {{ $module->past_sla ? 'SLA 3 hari kerja terlewati' : 'Mendekati batas SLA' }}
                            </span>
                        @endif
                    </div>
                    <a href="{{ route('superadmin.modules.show', $module) }}" class="rounded-xl border border-maroon-200 px-4 py-2 text-center text-sm font-semibold text-maroon-800">Pratinjau dan review</a>
                </div>
            @empty
                <p class="px-5 py-8 text-sm text-slate-600">Belum ada pengajuan review.</p>
            @endforelse
            <div class="border-t border-slate-100 px-5 py-4">{{ $submissions->links() }}</div>
        </div>

        <div class="glass-card overflow-hidden rounded-2xl">
            <div class="border-b border-slate-100 px-5 py-4">
                <h2 class="font-bold text-slate-900">Daftar modul (hanya-baca)</h2>
            </div>
            @forelse ($allModules as $module)
                <div class="flex flex-col gap-3 border-b border-slate-100 px-5 py-4 last:border-b-0 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p class="font-semibold text-slate-900">{{ $module->title }}</p>
                        <p class="mt-1 text-xs text-slate-500">{{ $module->creator?->display_name ?? 'Tidak diketahui' }} · {{ $module->units_count }} unit · {{ str_replace('_', ' ', ucfirst($module->status)) }}</p>
                    </div>
                    <a href="{{ route('superadmin.modules.show', $module) }}" class="rounded-xl border border-slate-200 px-4 py-2 text-center text-sm font-semibold text-slate-700">Lihat detail</a>
                </div>
            @empty
                <p class="px-5 py-8 text-sm text-slate-600">Belum ada modul.</p>
            @endforelse
            <div class="border-t border-slate-100 px-5 py-4">{{ $allModules->links() }}</div>
        </div>
        @else

        <div class="glass-card overflow-hidden rounded-2xl">
            <div class="border-b border-slate-100 px-5 py-4">
                <h2 class="font-bold text-slate-900">Pengajuan perpanjangan</h2>
            </div>
            @forelse ($extensions as $extension)
                <div class="border-b border-slate-100 px-5 py-5 last:border-b-0">
                    <div class="flex flex-col justify-between gap-2 sm:flex-row">
                        <div>
                            <p class="font-semibold text-slate-900">{{ $extension->module->title }}</p>
                            <p class="mt-1 text-xs text-slate-500">Admin: {{ $extension->requester?->display_name ?? 'Tidak diketahui' }} · Sampai {{ $extension->previous_active_until->format('d M Y') }} → {{ $extension->requested_active_until->format('d M Y') }}</p>
                            @if ($extension->days_until_expiry !== null)
                                <span class="mt-2 inline-flex rounded-full bg-amber-100 px-2.5 py-1 text-xs font-semibold text-amber-900">
                                    @if ($extension->days_until_expiry < 0)
                                        Berakhir {{ abs($extension->days_until_expiry) }} hari lalu
                                    @else
                                        Berakhir dalam {{ $extension->days_until_expiry }} hari
                                    @endif
                                </span>
                            @endif
                            <p class="mt-2 text-sm text-slate-700">{{ $extension->reason }}</p>
                        </div>
                    </div>
                    <form method="POST" action="{{ route('superadmin.extensions.decision', $extension) }}" class="mt-4 grid gap-3 sm:grid-cols-[1fr_auto_auto]">
                        @csrf
                        <div>
                            <label for="notes-{{ $extension->id }}" class="sr-only">Catatan keputusan</label>
                            <input id="notes-{{ $extension->id }}" name="notes" maxlength="2000" placeholder="Catatan wajib jika ditolak" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        </div>
                        <button name="decision" value="approve" class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white">Setujui</button>
                        <button name="decision" value="reject" class="rounded-lg border border-rose-300 px-4 py-2 text-sm font-semibold text-rose-700">Tolak</button>
                    </form>
                </div>
            @empty
                <p class="px-5 py-8 text-sm text-slate-600">Belum ada pengajuan perpanjangan.</p>
            @endforelse
            <div class="border-t border-slate-100 px-5 py-4">{{ $extensions->links() }}</div>
        </div>
        @endif
    </section>
@endcomponent
