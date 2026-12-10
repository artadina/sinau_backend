{{-- FR-A14, FR-A15, AC-34, AC-36, AC-37 --}}
@component('layouts.admin', ['title' => $title])
    <section class="space-y-6">
        <div class="inline-flex rounded-xl border border-slate-200/80 bg-white/80 p-1 shadow-xs">
            <a href="{{ route('admin.forum.index') }}" class="rounded-lg px-4 py-2 text-sm font-semibold text-slate-600 transition hover:bg-maroon-50 hover:text-maroon-800">Forum</a>
            <a href="{{ route('admin.forum-reports.index') }}" class="rounded-lg bg-maroon-800 px-4 py-2 text-sm font-semibold text-white shadow-xs">Laporan</a>
        </div>

        <div class="glass-card rounded-2xl p-5 sm:p-6">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Laporan konten forum</h2>
                    <p class="mt-1 text-xs text-slate-500">Postingan tetap tampil sampai Admin menghapusnya. Laporan yang selesai tetap tersimpan sebagai riwayat.</p>
                </div>
                <nav class="inline-flex shrink-0 self-start rounded-xl border border-slate-200/80 bg-slate-100/80 p-1" aria-label="Filter status laporan">
                    @foreach (['pending' => 'Pending', 'resolved' => 'Resolved', 'all' => 'Semua'] as $value => $label)
                        <a href="{{ route('admin.forum-reports.index', ['status' => $value]) }}" @class([
                            'rounded-lg px-3.5 py-1.5 text-xs font-semibold transition',
                            'bg-maroon-800 text-white shadow-xs' => $status === $value,
                            'text-slate-600 hover:bg-white hover:text-slate-900' => $status !== $value,
                        ])>{{ $label }}</a>
                    @endforeach
                </nav>
            </div>
        </div>

        <div class="space-y-4">
            @forelse ($reports as $report)
                <article @class([
                    'glass-card overflow-hidden rounded-2xl border-l-4 p-5 sm:p-6',
                    'border-l-rose-500' => $report->status === 'pending',
                    'border-l-emerald-500' => $report->status === 'resolved',
                ])>
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3.5">
                        <div class="flex flex-wrap items-center gap-2">
                            <span @class([
                                'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset',
                                'bg-rose-50 text-rose-700 ring-rose-200/80' => $report->status === 'pending',
                                'bg-emerald-50 text-emerald-700 ring-emerald-200/80' => $report->status === 'resolved',
                            ])>{{ $report->status === 'pending' ? 'Pending' : 'Resolved' }}</span>

                            @if ($report->post)
                                <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-700">
                                    {{ $report->post->parent_id === null ? 'Topik' : 'Balasan' }}
                                </span>
                                @if ($report->post->module)
                                    <span class="text-xs font-medium text-slate-500">
                                        Modul: <span class="text-slate-700">{{ $report->post->module->title }}</span>
                                        @if ($report->post->unit)
                                            · Unit: <span class="text-slate-700">{{ $report->post->unit->title }}</span>
                                        @endif
                                    </span>
                                @endif
                            @else
                                <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-500">
                                    Konten dihapus
                                </span>
                            @endif
                        </div>

                        <time class="text-xs font-medium tabular-nums text-slate-400" datetime="{{ $report->created_at->toIso8601String() }}">{{ $report->created_at->format('d/m/Y H:i') }}</time>
                    </div>

                    <div class="mt-4 grid gap-4 lg:grid-cols-12">
                        <div @class([
                            'flex flex-col justify-between rounded-xl border p-4 lg:col-span-5',
                            'border-rose-200/70 bg-rose-50/40' => $report->status === 'pending',
                            'border-slate-200/80 bg-slate-50/60' => $report->status !== 'pending',
                        ])>
                            <div>
                                <h3 class="text-xs font-bold uppercase tracking-wide text-slate-500">Alasan pelaporan</h3>
                                <p class="mt-2 whitespace-pre-line text-xs leading-relaxed text-slate-800">{{ $report->reason }}</p>
                            </div>
                            <p class="mt-3 border-t border-slate-200/60 pt-2.5 text-xs text-slate-500">
                                Pelapor: <span class="font-semibold text-slate-700">{{ $report->reporter->display_name }}</span>
                            </p>
                        </div>

                        <div class="flex flex-col justify-between rounded-xl border border-slate-200/80 bg-slate-50/70 p-4 lg:col-span-7">
                            <div>
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <h3 class="text-xs font-bold uppercase tracking-wide text-slate-500">Postingan yang dilaporkan</h3>
                                    <span class="text-xs text-slate-500">
                                        Penulis: <span class="font-semibold text-slate-800">{{ $report->post?->author?->display_name ?? 'Tidak tersedia' }}</span>
                                    </span>
                                </div>
                                <p class="mt-2.5 whitespace-pre-line text-xs leading-relaxed text-slate-700">{{ $report->post?->content ?? 'Konten sudah dihapus' }}</p>
                            </div>
                        </div>
                    </div>

                    <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4">
                        <div class="flex flex-wrap items-center gap-3">
                            @if ($report->post && $report->post->parent_id === null)
                                <a href="{{ route('admin.forum.show', $report->post) }}" class="inline-flex items-center justify-center rounded-xl border border-maroon-200 bg-white px-3.5 py-2 text-xs font-semibold text-maroon-800 shadow-xs transition hover:border-maroon-300 hover:bg-maroon-50">Buka topik</a>
                            @elseif ($report->post)
                                <a href="{{ route('admin.forum.show', $report->post->parent_id) }}" class="inline-flex items-center justify-center rounded-xl border border-maroon-200 bg-white px-3.5 py-2 text-xs font-semibold text-maroon-800 shadow-xs transition hover:border-maroon-300 hover:bg-maroon-50">Buka diskusi</a>
                            @endif

                            @if ($report->status !== 'pending' && $report->handler)
                                <p class="text-xs text-slate-500">Ditangani oleh <span class="font-medium text-slate-700">{{ $report->handler->display_name }}</span> pada {{ $report->handled_at?->format('d/m/Y H:i') }}</p>
                            @endif
                        </div>

                        @if ($report->status === 'pending')
                            <div class="flex flex-wrap items-center gap-2">
                                <form method="POST" action="{{ route('admin.forum-reports.resolve', $report) }}">
                                    @csrf
                                    @method('PUT')
                                    <button type="submit" class="inline-flex items-center justify-center rounded-xl bg-emerald-700 px-3.5 py-2 text-xs font-semibold text-white shadow-xs transition hover:bg-emerald-800">Tandai Resolved</button>
                                </form>
                                @if ($report->post)
                                    <form method="POST" action="{{ route('admin.forum.posts.destroy', $report->post) }}" onsubmit="return confirm('Hapus posting ini dan tutup seluruh laporan terkait?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="inline-flex items-center justify-center rounded-xl border border-rose-200 bg-white px-3.5 py-2 text-xs font-semibold text-rose-700 shadow-xs transition hover:border-rose-300 hover:bg-rose-50">Hapus posting</button>
                                    </form>
                                @endif
                            </div>
                        @endif
                    </div>
                </article>
            @empty
                <div class="glass-card rounded-2xl p-10 text-center">
                    <p class="text-sm font-medium text-slate-600">Tidak ada laporan untuk filter ini.</p>
                </div>
            @endforelse
            @if ($reports->hasPages())
                <div class="glass-card rounded-2xl px-5 py-4">{{ $reports->links() }}</div>
            @endif
        </div>
    </section>
@endcomponent
