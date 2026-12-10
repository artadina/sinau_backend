{{-- FR-A13, FR-A15, AC-33, AC-34 --}}
@component('layouts.admin', ['title' => $title])
    <section class="space-y-6">
        <div class="inline-flex rounded-xl border border-slate-200/80 bg-white/80 p-1 shadow-xs">
            <a href="{{ route('admin.forum.index', ['module_id' => $selectedModuleId]) }}" class="rounded-lg bg-maroon-800 px-4 py-2 text-sm font-semibold text-white shadow-xs">Forum</a>
            <a href="{{ route('admin.forum-reports.index') }}" class="rounded-lg px-4 py-2 text-sm font-semibold text-slate-600 transition hover:bg-maroon-50 hover:text-maroon-800">Laporan</a>
        </div>

        <div class="glass-card rounded-2xl p-5 sm:p-6">
            <form method="GET" action="{{ route('admin.forum.index') }}" class="flex flex-col gap-3 sm:flex-row sm:items-end">
                <div class="min-w-0 flex-1">
                    <label for="module_id" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-slate-600">Pilih modul</label>
                    <select id="module_id" name="module_id" class="h-11 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm focus:border-maroon-600 focus:outline-none focus:ring-2 focus:ring-maroon-100">
                        @foreach ($modules as $module)
                            <option value="{{ $module->id }}" @selected((string) $selectedModuleId === (string) $module->id)>{{ $module->title }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="inline-flex h-11 shrink-0 items-center justify-center rounded-xl bg-maroon-800 px-5 text-sm font-semibold text-white shadow-xs transition hover:bg-maroon-900">Tampilkan</button>
            </form>
        </div>

        <div class="glass-card overflow-hidden rounded-2xl">
            <div class="border-b border-slate-100 bg-maroon-50/40 px-5 py-4 sm:px-6">
                <h2 class="text-base font-bold text-slate-900">Topik diskusi</h2>
                <p class="mt-0.5 text-xs text-slate-500">Admin dapat membaca dan membalas diskusi, tetapi tidak membuat topik baru.</p>
            </div>
            <div class="divide-y divide-slate-100 bg-white/70">
                @forelse ($topics as $topic)
                    <a href="{{ route('admin.forum.show', $topic) }}" class="group block px-5 py-4 transition hover:bg-maroon-50/35 sm:px-6 sm:py-5">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-slate-500">
                                    <span class="font-semibold text-slate-700">{{ $topic->author->display_name }}</span>
                                    <span aria-hidden="true">·</span>
                                    <time class="tabular-nums text-slate-400" datetime="{{ $topic->created_at->toIso8601String() }}">{{ $topic->created_at->format('d/m/Y H:i') }}</time>
                                    @if ($topic->unit)
                                        <span class="inline-flex items-center rounded-md bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600">Unit terkait: {{ $topic->unit->title }}</span>
                                    @endif
                                </div>
                                <h3 class="mt-2 text-sm font-semibold leading-snug text-slate-900 transition-colors group-hover:text-maroon-800">{{ \Illuminate\Support\Str::limit($topic->content, 120) }}</h3>
                            </div>
                            <div class="flex shrink-0 items-center gap-2.5 self-start sm:self-center">
                                <span class="inline-flex items-center whitespace-nowrap rounded-full bg-maroon-50 px-3 py-1 text-xs font-semibold text-maroon-800 ring-1 ring-inset ring-maroon-200/70">{{ $topic->replies_count }} balasan</span>
                                <span class="hidden text-xs font-semibold text-slate-400 transition group-hover:translate-x-0.5 group-hover:text-maroon-700 sm:inline" aria-hidden="true">→</span>
                            </div>
                        </div>
                    </a>
                @empty
                    <p class="px-5 py-10 text-center text-sm text-slate-500">
                        @if ($modules->isEmpty())
                            Belum ada modul untuk ditampilkan.
                        @else
                            Belum ada topik pada modul ini.
                        @endif
                    </p>
                @endforelse
            </div>
            @if ($topics->hasPages())
                <div class="border-t border-slate-100 px-5 py-4">{{ $topics->links() }}</div>
            @endif
        </div>
    </section>
@endcomponent
