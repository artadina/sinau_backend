{{-- FR-A06, AC-38 --}}
@component('layouts.admin', ['title' => $title])
    <section class="space-y-6">
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Daftar Learner</h1>
                <p class="mt-1 text-xs text-slate-600">Pantau peserta terdaftar beserta informasi usaha dan tanggal pendaftaran.</p>
            </div>
            <div class="inline-flex shrink-0 items-center gap-2 self-start rounded-xl border border-maroon-100 bg-maroon-50/80 px-3.5 py-2 text-xs font-semibold text-maroon-800 shadow-2xs sm:self-auto">
                <i data-lucide="users" class="h-4 w-4"></i>
                <span class="tabular-nums">{{ number_format($learners->total()) }} learner</span>
            </div>
        </div>

        <div class="glass-card rounded-2xl p-5 sm:p-6">
            <form method="GET" action="{{ route('admin.learners.index') }}" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-12 lg:items-end">
                <div class="sm:col-span-2 lg:col-span-6">
                    <label for="search" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-slate-600">Cari nama atau email</label>
                    <div class="relative">
                        <i data-lucide="search" class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i>
                        <input id="search" name="search" type="search" value="{{ $filters['search'] ?? '' }}" class="h-11 w-full rounded-xl border border-slate-200 bg-white pl-10 pr-3.5 text-sm focus:border-maroon-600 focus:outline-none focus:ring-2 focus:ring-maroon-100" placeholder="Masukkan nama atau email">
                    </div>
                </div>
                <div class="lg:col-span-3">
                    <label for="date_from" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-slate-600">Tanggal daftar mulai</label>
                    <input id="date_from" name="date_from" type="date" value="{{ $filters['date_from'] ?? '' }}" class="h-11 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm focus:border-maroon-600 focus:outline-none focus:ring-2 focus:ring-maroon-100">
                </div>
                <div class="lg:col-span-3">
                    <label for="date_to" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-slate-600">Tanggal daftar sampai</label>
                    <input id="date_to" name="date_to" type="date" value="{{ $filters['date_to'] ?? '' }}" class="h-11 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm focus:border-maroon-600 focus:outline-none focus:ring-2 focus:ring-maroon-100">
                </div>
                @foreach ($errors->all() as $error)
                    <p class="text-xs font-medium text-rose-700 sm:col-span-2 lg:col-span-12">{{ $error }}</p>
                @endforeach
                <div class="flex flex-wrap items-center gap-2 sm:col-span-2 lg:col-span-12">
                    <button type="submit" class="inline-flex h-10 items-center justify-center gap-2 rounded-xl bg-maroon-800 px-4 text-xs font-semibold text-white shadow-xs transition hover:bg-maroon-900">
                        <i data-lucide="sliders-horizontal" class="h-4 w-4"></i>
                        <span>Terapkan</span>
                    </button>
                    <a href="{{ route('admin.learners.index') }}" class="inline-flex h-10 items-center justify-center rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50">Atur ulang</a>
                </div>
            </form>
        </div>

        <div class="glass-card overflow-hidden rounded-2xl">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[720px] text-left text-xs">
                    <thead class="border-b border-maroon-100 bg-maroon-50/90 text-xs uppercase tracking-wide text-maroon-900">
                        <tr>
                            <th scope="col" class="whitespace-nowrap py-3.5 pl-6 pr-4 font-semibold">Nama</th>
                            <th scope="col" class="whitespace-nowrap px-4 py-3.5 font-semibold">Email</th>
                            <th scope="col" class="whitespace-nowrap px-4 py-3.5 font-semibold">Nama usaha</th>
                            <th scope="col" class="whitespace-nowrap py-3.5 pl-4 pr-6 text-right font-semibold">Tanggal daftar</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white/70">
                        @forelse ($learners as $learner)
                            @php
                                $initials = \Illuminate\Support\Str::of($learner->name)
                                    ->explode(' ')
                                    ->filter()
                                    ->take(2)
                                    ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
                                    ->implode('');
                            @endphp
                            <tr class="align-middle transition-colors hover:bg-maroon-50/35">
                                <td class="whitespace-nowrap py-3.5 pl-6 pr-4">
                                    <div class="flex items-center gap-3">
                                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-maroon-100 bg-maroon-50 text-xs font-bold text-maroon-800">
                                            {{ $initials ?: 'L' }}
                                        </span>
                                        <span class="text-sm font-semibold text-slate-900">{{ $learner->name }}</span>
                                    </div>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3.5 text-slate-600">{{ $learner->email }}</td>
                                <td class="whitespace-nowrap px-4 py-3.5">
                                    @if ($learner->business_name)
                                        <span class="inline-flex items-center rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-700">{{ $learner->business_name }}</span>
                                    @else
                                        <span class="text-slate-400">-</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap py-3.5 pl-4 pr-6 text-right font-medium tabular-nums text-slate-600">{{ $learner->created_at->format('d/m/Y') }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-6 py-12 text-center">
                                    <div class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-400">
                                        <i data-lucide="users" class="h-5 w-5"></i>
                                    </div>
                                    <p class="mt-3 text-sm font-semibold text-slate-700">Learner tidak ditemukan.</p>
                                    <p class="mt-1 text-xs text-slate-500">Coba ubah kata pencarian atau rentang tanggal pendaftaran.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($learners->hasPages())
                <div class="border-t border-slate-100 px-6 py-4">
                    {{ $learners->links() }}
                </div>
            @endif
        </div>
    </section>
@endcomponent
