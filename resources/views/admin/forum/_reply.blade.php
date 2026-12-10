{{-- FR-A13, FR-A14, AC-33, AC-36: Blade escapes all user-authored forum content. --}}
<article class="glass-card rounded-2xl p-4 sm:p-5 @if($depth > 0) mt-3 border-l-4 border-l-maroon-200 @endif" style="margin-left: {{ min($depth, 4) * 1.25 }}rem">
    <div class="flex flex-wrap items-center gap-2 border-b border-slate-100 pb-2.5">
        <span class="text-sm font-semibold text-slate-900">{{ $reply->author->display_name }}</span>
        @if ($reply->author->role === \App\Enums\Role::Admin->value)
            <span class="inline-flex items-center rounded-full bg-maroon-100 px-2.5 py-0.5 text-xs font-bold text-maroon-900">Pengajar</span>
        @endif
        <time class="ml-auto text-xs font-medium tabular-nums text-slate-400" datetime="{{ $reply->created_at->toIso8601String() }}">{{ $reply->created_at->format('d/m/Y H:i') }}</time>
    </div>
    <p class="mt-3 whitespace-pre-line text-sm leading-relaxed text-slate-700">{{ $reply->content }}</p>

    <div class="mt-3.5 flex flex-wrap items-start justify-between gap-3 pt-2">
        <details class="min-w-0 flex-1">
            <summary class="inline-flex cursor-pointer list-none items-center rounded-lg border border-maroon-200 bg-white px-3 py-1.5 text-xs font-semibold text-maroon-800 shadow-xs transition hover:bg-maroon-50">
                Balas sebagai Pengajar
            </summary>
            <form method="POST" action="{{ route('admin.forum.replies.store', $reply) }}" class="mt-3 space-y-2 rounded-xl border border-slate-200/80 bg-slate-50/70 p-3">
                @csrf
                <label for="reply-{{ $reply->id }}" class="block text-xs font-semibold text-slate-600">Balas sebagai Pengajar</label>
                <textarea id="reply-{{ $reply->id }}" name="content" rows="2" maxlength="1000" required class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm focus:border-maroon-600 focus:outline-none focus:ring-2 focus:ring-maroon-100 @error('content') border-rose-500 @enderror">{{ old('content') }}</textarea>
                @error('content')<p class="text-xs text-rose-700">{{ $message }}</p>@enderror
                <button type="submit" class="inline-flex items-center justify-center rounded-lg bg-maroon-800 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-maroon-900">Kirim balasan</button>
            </form>
        </details>
        <form method="POST" action="{{ route('admin.forum.posts.destroy', $reply) }}" onsubmit="return confirm('Hapus balasan ini beserta balasan turunannya dan tutup laporan terkait?');">
            @csrf
            @method('DELETE')
            <button type="submit" class="inline-flex items-center justify-center rounded-lg border border-rose-200 bg-white px-3 py-1.5 text-xs font-semibold text-rose-700 shadow-xs transition hover:border-rose-300 hover:bg-rose-50">Hapus balasan</button>
        </form>
    </div>

    @foreach ($reply->replies as $nestedReply)
        @include('admin.forum._reply', ['reply' => $nestedReply, 'depth' => $depth + 1])
    @endforeach
</article>
