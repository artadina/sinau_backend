{{-- FR-SA07, PS-22, PS-27–PS-29 --}}
@component('layouts.superadmin', ['title' => 'Kelola Modul'])
    <section class="space-y-6">
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Kelola modul</h1>
                <p class="mt-1 text-xs text-slate-600">Antrean review, daftar modul, dan pengajuan perpanjangan.</p>
            </div>
            <nav class="inline-flex self-start rounded-xl border border-slate-200/80 bg-white/80 p-1 shadow-xs sm:self-auto" aria-label="Antrean modul">
                <a href="{{ route('superadmin.modules.index', ['tab' => 'review']) }}"
                    @class([
                        'inline-flex items-center gap-2 rounded-lg px-4 py-2 text-xs font-semibold transition',
                        'bg-maroon-800 text-white shadow-xs' => $activeTab === 'review',
                        'text-slate-600 hover:bg-maroon-50 hover:text-maroon-800' => $activeTab !== 'review',
                    ])>
                    <span>Review modul</span>
                    <span @class([
                        'rounded-full px-2 py-0.5 text-[11px] font-bold tabular-nums',
                        'bg-white/20 text-white' => $activeTab === 'review',
                        'bg-slate-100 text-slate-700' => $activeTab !== 'review',
                    ])>{{ $submissions->total() }}</span>
                </a>
                <a href="{{ route('superadmin.modules.index', ['tab' => 'extensions']) }}"
                    @class([
                        'inline-flex items-center gap-2 rounded-lg px-4 py-2 text-xs font-semibold transition',
                        'bg-maroon-800 text-white shadow-xs' => $activeTab === 'extensions',
                        'text-slate-600 hover:bg-maroon-50 hover:text-maroon-800' => $activeTab !== 'extensions',
                    ])>
                    <span>Perpanjangan</span>
                    <span @class([
                        'rounded-full px-2 py-0.5 text-[11px] font-bold tabular-nums',
                        'bg-white/20 text-white' => $activeTab === 'extensions',
                        'bg-slate-100 text-slate-700' => $activeTab !== 'extensions',
                    ])>{{ $extensions->total() }}</span>
                </a>
            </nav>
        </div>

        @if ($activeTab === 'review')
            <div class="glass-card overflow-hidden rounded-2xl">
                <div class="flex flex-col gap-4 border-b border-slate-100 bg-maroon-50/40 px-5 py-4 sm:px-6 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <h2 class="font-bold text-slate-900">Antrean review</h2>
                        <p class="mt-0.5 text-xs text-slate-500">Urutan berdasarkan urgensi tanggal tayang. Penanda SLA review 3 hari kerja dihitung terpisah.</p>
                    </div>
                    <nav class="inline-flex shrink-0 self-start rounded-xl border border-slate-200/80 bg-white/90 p-1 lg:self-auto" aria-label="Filter review">
                        @foreach (['all' => 'Semua', 'late' => 'Terlambat', 'today' => 'Hari ini'] as $filterKey => $filterLabel)
                            <a href="{{ route('superadmin.modules.index', ['tab' => 'review', 'filter' => $filterKey]) }}"
                                @class([
                                    'rounded-lg px-3.5 py-1.5 text-xs font-semibold transition',
                                    'bg-maroon-800 text-white shadow-xs' => $filter === $filterKey,
                                    'text-slate-600 hover:bg-slate-100 hover:text-slate-900' => $filter !== $filterKey,
                                ])>{{ $filterLabel }}</a>
                        @endforeach
                    </nav>
                </div>

                <div class="divide-y divide-slate-100 bg-white/70">
                    @forelse ($submissions as $module)
                        <div class="flex flex-col gap-4 px-5 py-4 transition-colors hover:bg-maroon-50/35 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="text-sm font-bold text-slate-900">{{ $module->title }}</p>
                                    @if ($module->revision_of_id)
                                        <span class="inline-flex items-center rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-800 ring-1 ring-inset ring-sky-200/70">Pengajuan ulang</span>
                                    @endif
                                </div>
                                <p class="mt-1 text-xs text-slate-500">
                                    Admin: <span class="font-medium text-slate-700">{{ $module->creator?->display_name ?? 'Tidak diketahui' }}</span>
                                    <span aria-hidden="true"> · </span>
                                    Diajukan <span class="tabular-nums">{{ $module->submitted_at?->format('d M Y H:i') }}</span>
                                </p>
                                <div class="mt-2.5 flex flex-wrap items-center gap-2">
                                    <span class="inline-flex items-center rounded-full {{ $module->publication_urgency_class }} px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset ring-black/5">
                                        {{ $module->publication_urgency_label }}
                                    </span>
                                    @if ($module->near_sla)
                                        <span class="inline-flex items-center rounded-full {{ $module->past_sla ? 'bg-rose-100 text-rose-800 ring-rose-200/80' : 'bg-amber-100 text-amber-900 ring-amber-200/80' }} px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset">
                                            {{ $module->past_sla ? 'SLA 3 hari kerja terlewati' : 'Mendekati batas SLA' }}
                                        </span>
                                    @endif
                                </div>
                            </div>
                            <a href="{{ route('superadmin.modules.show', $module) }}" class="inline-flex shrink-0 items-center justify-center whitespace-nowrap rounded-xl bg-maroon-800 px-4 py-2 text-xs font-semibold text-white shadow-xs transition hover:bg-maroon-900">Pratinjau dan review</a>
                        </div>
                    @empty
                        <div class="px-6 py-10 text-center">
                            <p class="text-sm font-medium text-slate-600">Belum ada pengajuan review.</p>
                            <p class="mt-1 text-xs text-slate-500">Pengajuan modul baru dari admin akan muncul di antrean ini.</p>
                        </div>
                    @endforelse
                </div>

                @if ($submissions->hasPages())
                    <div class="border-t border-slate-100 px-6 py-4">{{ $submissions->links() }}</div>
                @endif
            </div>

            <div class="glass-card overflow-hidden rounded-2xl">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4 sm:px-6">
                    <div>
                        <h2 class="font-bold text-slate-900">Daftar modul (hanya-baca)</h2>
                        <p class="mt-0.5 text-xs text-slate-500">Seluruh modul yang tersimpan beserta status dan jumlah unitnya.</p>
                    </div>
                    <span class="inline-flex items-center rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold tabular-nums text-slate-700">{{ number_format($allModules->total()) }} modul</span>
                </div>

                @if ($allModules->isEmpty())
                    <p class="px-6 py-10 text-center text-sm text-slate-600">Belum ada modul.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[720px] text-left text-xs">
                            <thead class="border-b border-maroon-100 bg-maroon-50/90 text-xs uppercase tracking-wide text-maroon-900">
                                <tr>
                                    <th scope="col" class="whitespace-nowrap py-3.5 pl-6 pr-4 font-semibold">Modul</th>
                                    <th scope="col" class="whitespace-nowrap px-4 py-3.5 font-semibold">Pemilik</th>
                                    <th scope="col" class="whitespace-nowrap px-4 py-3.5 font-semibold">Unit</th>
                                    <th scope="col" class="whitespace-nowrap px-4 py-3.5 font-semibold">Status</th>
                                    <th scope="col" class="whitespace-nowrap py-3.5 pl-4 pr-6 text-right font-semibold">Tindakan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white/70">
                                @foreach ($allModules as $module)
                                    <tr class="align-middle transition-colors hover:bg-maroon-50/35">
                                        <td class="py-3.5 pl-6 pr-4">
                                            <p class="text-sm font-semibold text-slate-900">{{ $module->title }}</p>
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3.5 font-medium text-slate-700">{{ $module->creator?->display_name ?? 'Tidak diketahui' }}</td>
                                        <td class="whitespace-nowrap px-4 py-3.5 font-medium tabular-nums text-slate-700">{{ $module->units_count }} unit</td>
                                        <td class="whitespace-nowrap px-4 py-3.5">
                                            <span @class([
                                                'inline-flex items-center whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset',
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
                                            ][$module->status] ?? str_replace('_', ' ', ucfirst($module->status)) }}</span>
                                        </td>
                                        <td class="whitespace-nowrap py-3.5 pl-4 pr-6 text-right">
                                            <a href="{{ route('superadmin.modules.show', $module) }}" class="inline-flex items-center justify-center rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 shadow-2xs transition hover:border-maroon-200 hover:bg-maroon-50 hover:text-maroon-800">Lihat detail</a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                @if ($allModules->hasPages())
                    <div class="border-t border-slate-100 px-6 py-4">{{ $allModules->links() }}</div>
                @endif
            </div>
        @else
            <div class="glass-card overflow-hidden rounded-2xl">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 bg-maroon-50/40 px-5 py-4 sm:px-6">
                    <div>
                        <h2 class="font-bold text-slate-900">Pengajuan perpanjangan</h2>
                        <p class="mt-0.5 text-xs text-slate-500">Tinjau alasan perpanjangan periode aktif modul dari admin.</p>
                    </div>
                    <span class="inline-flex items-center rounded-full bg-white px-3 py-1 text-xs font-semibold tabular-nums text-slate-700 ring-1 ring-slate-200/80">{{ number_format($extensions->total()) }} pengajuan</span>
                </div>

                <div class="divide-y divide-slate-100 bg-white/70">
                    @forelse ($extensions as $extension)
                        <div class="px-5 py-5 transition-colors hover:bg-slate-50/60 sm:px-6">
                            <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="text-sm font-bold text-slate-900">{{ $extension->module->title }}</p>
                                        @if ($extension->days_until_expiry !== null)
                                            <span class="inline-flex items-center rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-900 ring-1 ring-inset ring-amber-200/80">
                                                @if ($extension->days_until_expiry < 0)
                                                    Berakhir {{ abs($extension->days_until_expiry) }} hari lalu
                                                @else
                                                    Berakhir dalam {{ $extension->days_until_expiry }} hari
                                                @endif
                                            </span>
                                        @endif
                                    </div>
                                    <p class="mt-1 text-xs text-slate-500">
                                        Admin: <span class="font-medium text-slate-700">{{ $extension->requester?->display_name ?? 'Tidak diketahui' }}</span>
                                    </p>
                                </div>
                                <div class="inline-flex shrink-0 items-center gap-1.5 self-start rounded-xl border border-slate-200/80 bg-slate-50 px-3 py-1.5 text-xs font-semibold tabular-nums text-slate-700">
                                    <span>{{ $extension->previous_active_until->format('d M Y') }}</span>
                                    <span class="text-maroon-700" aria-hidden="true">→</span>
                                    <span class="text-maroon-800">{{ $extension->requested_active_until->format('d M Y') }}</span>
                                </div>
                            </div>

                            <div class="mt-3 rounded-xl border border-slate-200/70 bg-slate-50/70 px-4 py-3">
                                <p class="text-[11px] font-bold uppercase tracking-wide text-slate-400">Alasan pengajuan</p>
                                <p class="mt-1 text-xs leading-relaxed text-slate-700">{{ $extension->reason }}</p>
                            </div>

                            <form method="POST" action="{{ route('superadmin.extensions.decision', $extension) }}" class="mt-4 flex flex-col gap-2.5 sm:flex-row sm:items-center">
                                @csrf
                                <div class="min-w-0 flex-1">
                                    <label for="notes-{{ $extension->id }}" class="sr-only">Catatan keputusan</label>
                                    <input id="notes-{{ $extension->id }}" name="notes" maxlength="2000" placeholder="Catatan keputusan (wajib diisi jika ditolak)" class="h-10 w-full rounded-xl border border-slate-200 bg-white px-3.5 text-xs focus:border-maroon-600 focus:outline-none focus:ring-2 focus:ring-maroon-100">
                                </div>
                                <div class="flex shrink-0 items-center gap-2">
                                    <button name="decision" value="approve" class="inline-flex h-10 items-center justify-center rounded-xl bg-emerald-700 px-4 text-xs font-semibold text-white shadow-xs transition hover:bg-emerald-800">Setujui</button>
                                    <button name="decision" value="reject" class="inline-flex h-10 items-center justify-center rounded-xl border border-rose-200 bg-white px-4 text-xs font-semibold text-rose-700 shadow-xs transition hover:border-rose-300 hover:bg-rose-50">Tolak</button>
                                </div>
                            </form>
                        </div>
                    @empty
                        <div class="px-6 py-10 text-center">
                            <p class="text-sm font-medium text-slate-600">Belum ada pengajuan perpanjangan.</p>
                            <p class="mt-1 text-xs text-slate-500">Permintaan perpanjangan periode aktif modul akan tampil di sini.</p>
                        </div>
                    @endforelse
                </div>

                @if ($extensions->hasPages())
                    <div class="border-t border-slate-100 px-6 py-4">{{ $extensions->links() }}</div>
                @endif
            </div>
        @endif
    </section>
@endcomponent
