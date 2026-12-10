{{-- FR-SA05, FR-SA06, AB-09: account details only; no test or score data is queried. --}}
@component('layouts.superadmin', ['title' => $title])
    @php
        $initials = \Illuminate\Support\Str::of($learner->name)
            ->explode(' ')
            ->filter()
            ->take(2)
            ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('');
    @endphp
    <section class="mx-auto max-w-3xl space-y-5">
        <div>
            <a href="{{ route('superadmin.learners.index') }}" class="inline-flex items-center rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 shadow-2xs transition hover:bg-slate-50 hover:text-maroon-800">← Kembali ke daftar Learner</a>
        </div>

        <div class="glass-card overflow-hidden rounded-2xl p-6 sm:p-7">
            <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-100 pb-5">
                <div class="flex items-center gap-4">
                    <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl border border-maroon-100 bg-maroon-50 text-base font-extrabold text-maroon-800">
                        {{ $initials ?: 'L' }}
                    </span>
                    <div>
                        <h1 class="text-xl font-bold text-slate-900">{{ $learner->name }}</h1>
                        <p class="mt-0.5 text-xs text-slate-500">{{ $learner->email }}</p>
                    </div>
                </div>
                <span class="inline-flex items-center rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-200/70">Learner</span>
            </div>

            <dl class="mt-5 grid gap-4 sm:grid-cols-2">
                <div class="rounded-xl border border-slate-200/70 bg-slate-50/70 p-4">
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Nama usaha</dt>
                    <dd class="mt-1.5 text-sm font-semibold text-slate-800">{{ $learner->business_name ?: '—' }}</dd>
                </div>
                <div class="rounded-xl border border-slate-200/70 bg-slate-50/70 p-4">
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Tanggal dibuat</dt>
                    <dd class="mt-1.5 text-sm font-semibold tabular-nums text-slate-800">{{ $learner->created_at->format('d/m/Y') }}</dd>
                </div>
            </dl>

            @error('role')
                <p role="alert" class="mt-5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-medium text-rose-800">{{ $message }}</p>
            @enderror

            <div class="mt-6 flex flex-wrap items-center gap-2.5 border-t border-slate-100 pt-5">
                <a href="{{ route('superadmin.learners.edit', $learner) }}" class="inline-flex h-10 items-center justify-center rounded-xl bg-maroon-800 px-4 text-xs font-semibold text-white shadow-xs transition hover:bg-maroon-900">Ubah data</a>
                <form method="POST" action="{{ route('superadmin.learners.role', $learner) }}">
                    @csrf @method('PUT')<input type="hidden" name="role" value="admin">
                    <button class="inline-flex h-10 items-center justify-center rounded-xl border border-amber-200 bg-amber-50/50 px-4 text-xs font-semibold text-amber-800 shadow-2xs transition hover:bg-amber-100/70">Ubah role ke Admin</button>
                </form>
            </div>
        </div>
    </section>
@endcomponent
