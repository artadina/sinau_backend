{{-- FR-A13, FR-A14, AC-33, AC-36 --}}
@component('layouts.admin', ['title' => $title])
    <section class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <a href="{{ route('admin.forum.index', ['module_id' => $topic->module_id]) }}" class="inline-flex items-center rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50 hover:text-maroon-800">← Kembali ke forum</a>
            <a href="{{ route('admin.forum-reports.index') }}" class="inline-flex items-center rounded-xl border border-maroon-200 bg-white px-3.5 py-2 text-xs font-semibold text-maroon-800 shadow-xs transition hover:bg-maroon-50">Lihat laporan</a>
        </div>

        <article class="glass-card rounded-2xl p-5 sm:p-6">
            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 pb-4">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-base font-bold text-slate-900">Topik diskusi</h2>
                        @if ($topic->unit)
                            <span class="inline-flex items-center rounded-md bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600">Unit terkait: {{ $topic->unit->title }}</span>
                        @endif
                    </div>
                    <p class="mt-1.5 text-xs font-semibold text-slate-700">{{ $topic->author->display_name }}</p>
                </div>
                <time class="text-xs font-medium tabular-nums text-slate-400" datetime="{{ $topic->created_at->toIso8601String() }}">{{ $topic->created_at->format('d/m/Y H:i') }}</time>
            </div>
            <p class="mt-4 whitespace-pre-line text-sm leading-relaxed text-slate-800">{{ $topic->content }}</p>
            <div class="mt-5 flex justify-end border-t border-slate-100 pt-4">
                <form method="POST" action="{{ route('admin.forum.posts.destroy', $topic) }}" onsubmit="return confirm('Hapus topik beserta seluruh balasan dan tutup laporan terkait?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="inline-flex items-center justify-center rounded-xl border border-rose-200 bg-white px-3.5 py-2 text-xs font-semibold text-rose-700 shadow-xs transition hover:border-rose-300 hover:bg-rose-50">Hapus topik</button>
                </form>
            </div>
        </article>

        <div class="space-y-3">
            <div class="flex items-center gap-2">
                <h2 class="text-base font-bold text-slate-900">Balasan</h2>
                <span class="inline-flex items-center rounded-full bg-slate-200/80 px-2.5 py-0.5 text-xs font-semibold text-slate-700">{{ $topic->replies->count() }}</span>
            </div>
            @forelse ($topic->replies as $reply)
                @include('admin.forum._reply', ['reply' => $reply, 'depth' => 0])
            @empty
                <p class="glass-card rounded-2xl p-6 text-center text-sm text-slate-500">Belum ada balasan.</p>
            @endforelse
        </div>

        <div class="glass-card rounded-2xl p-5 sm:p-6">
            <h2 class="text-base font-bold text-slate-900">Balas topik sebagai Pengajar</h2>
            <form method="POST" action="{{ route('admin.forum.replies.store', $topic) }}" class="mt-4 space-y-3">
                @csrf
                <label for="topic-reply" class="block text-xs font-semibold uppercase tracking-wide text-slate-600">Balasan</label>
                <textarea id="topic-reply" name="content" rows="4" maxlength="1000" required class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm focus:border-maroon-600 focus:outline-none focus:ring-2 focus:ring-maroon-100 @error('content') border-rose-500 @enderror">{{ old('content') }}</textarea>
                @error('content')<p class="text-xs text-rose-700">{{ $message }}</p>@enderror
                <button type="submit" class="inline-flex items-center justify-center rounded-xl bg-maroon-800 px-4 py-2.5 text-sm font-semibold text-white shadow-xs transition hover:bg-maroon-900">Kirim balasan</button>
            </form>
        </div>
    </section>
@endcomponent
