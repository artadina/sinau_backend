{{-- FR-SA02, FR-SA03, FR-SA04, AC-11, AB-16 --}}
@component('layouts.superadmin', ['title' => $title])
    <section class="space-y-6">
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Kelola Akun Admin</h1>
                <p class="mt-1 text-xs text-slate-600">Kelola akun pengajar. Konten yang mereka buat tetap tersedia jika akun dihapus.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                <div class="inline-flex items-center gap-2 rounded-xl border border-maroon-100 bg-maroon-50/80 px-3.5 py-2 text-xs font-semibold text-maroon-800 shadow-2xs">
                    <i data-lucide="shield-check" class="h-4 w-4"></i>
                    <span class="tabular-nums">{{ number_format($admins->total()) }} admin</span>
                </div>
                <a href="{{ route('superadmin.admins.create') }}" class="inline-flex items-center justify-center rounded-xl bg-maroon-800 px-4 py-2 text-xs font-semibold text-white shadow-xs transition hover:bg-maroon-900">
                    Tambah Admin
                </a>
            </div>
        </div>

        @error('role')
            <p role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-medium text-rose-800">{{ $message }}</p>
        @enderror
        @if ($temporaryPassword)
            <div role="alert" class="rounded-2xl border border-amber-300 bg-amber-50/90 p-5 text-amber-950 shadow-xs">
                <div class="flex items-start gap-3">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-amber-800">
                        <i data-lucide="key-round" class="h-4 w-4"></i>
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-bold">Password sementara — tampil satu kali</p>
                        <p class="mt-1 text-xs leading-relaxed text-amber-900">Sampaikan langsung kepada Admin. Password ini tidak dikirim lewat email dan tidak dapat dilihat lagi setelah halaman ini dibuka.</p>
                        <p class="mt-3 select-all rounded-xl border border-amber-200 bg-white px-4 py-2.5 font-mono text-base font-bold tracking-wide text-slate-900">{{ $temporaryPassword }}</p>
                    </div>
                </div>
            </div>
        @endif

        <div class="glass-card rounded-2xl p-4 sm:p-5">
            <form method="GET" action="{{ route('superadmin.admins.index') }}" class="flex flex-col gap-2.5 sm:flex-row sm:items-center">
                <label for="search" class="sr-only">Cari nama atau email Admin</label>
                <div class="relative min-w-0 flex-1">
                    <i data-lucide="search" class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i>
                    <input id="search" name="search" value="{{ $search }}" type="search" placeholder="Cari nama atau email" class="h-11 w-full rounded-xl border border-slate-200 bg-white pl-10 pr-4 text-sm focus:border-maroon-600 focus:outline-none focus:ring-2 focus:ring-maroon-100 @error('search') border-rose-500 @enderror">
                </div>
                <div class="flex shrink-0 items-center gap-2">
                    <button type="submit" class="inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-maroon-800 px-5 text-xs font-semibold text-white shadow-xs transition hover:bg-maroon-900">
                        <i data-lucide="search" class="h-4 w-4"></i>
                        <span>Cari</span>
                    </button>
                    @if ($search !== '')
                        <a href="{{ route('superadmin.admins.index') }}" class="inline-flex h-11 items-center justify-center rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50">Atur ulang</a>
                    @endif
                </div>
            </form>
            @error('search')<p class="mt-2 text-xs font-medium text-rose-700">{{ $message }}</p>@enderror
        </div>

        <div class="glass-card overflow-hidden rounded-2xl">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-left text-xs">
                    <thead class="border-b border-maroon-100 bg-maroon-50/90 text-xs uppercase tracking-wide text-maroon-900">
                        <tr>
                            <th scope="col" class="whitespace-nowrap py-3.5 pl-6 pr-4 font-semibold">Nama</th>
                            <th scope="col" class="whitespace-nowrap px-4 py-3.5 font-semibold">Email</th>
                            <th scope="col" class="whitespace-nowrap px-4 py-3.5 font-semibold">Status</th>
                            <th scope="col" class="whitespace-nowrap py-3.5 pl-4 pr-6 text-right font-semibold">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white/70">
                        @forelse ($admins as $admin)
                            @php
                                $initials = \Illuminate\Support\Str::of($admin->name)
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
                                            {{ $initials ?: 'A' }}
                                        </span>
                                        <span class="text-sm font-semibold text-slate-900">{{ $admin->name }}</span>
                                    </div>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3.5 text-slate-600">{{ $admin->email }}</td>
                                <td class="whitespace-nowrap px-4 py-3.5">
                                    <span @class([
                                        'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset',
                                        'bg-amber-50 text-amber-800 ring-amber-200/70' => $admin->is_temp_password,
                                        'bg-emerald-50 text-emerald-700 ring-emerald-200/70' => ! $admin->is_temp_password,
                                    ])>
                                        {{ $admin->is_temp_password ? 'Password sementara' : 'Aktif' }}
                                    </span>
                                </td>
                                <td class="whitespace-nowrap py-3.5 pl-4 pr-6">
                                    <div class="flex flex-wrap items-center justify-end gap-1.5">
                                        <a href="{{ route('superadmin.admins.show', $admin) }}" class="inline-flex items-center justify-center rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 shadow-2xs transition hover:bg-slate-50">Detail</a>
                                        <a href="{{ route('superadmin.admins.edit', $admin) }}" class="inline-flex items-center justify-center rounded-lg border border-maroon-200 bg-white px-3 py-1.5 text-xs font-semibold text-maroon-800 shadow-2xs transition hover:border-maroon-300 hover:bg-maroon-50">Ubah</a>
                                        <form method="POST" action="{{ route('superadmin.admins.role', $admin) }}">
                                            @csrf @method('PUT')
                                            <input type="hidden" name="role" value="learner">
                                            <button class="inline-flex items-center justify-center rounded-lg border border-amber-200 bg-amber-50/50 px-3 py-1.5 text-xs font-semibold text-amber-800 shadow-2xs transition hover:bg-amber-100/70">Jadikan Learner</button>
                                        </form>
                                        <form method="POST" action="{{ route('superadmin.admins.destroy', $admin) }}" onsubmit="return confirm('Hapus akun Admin ini? Konten yang dibuat tetap ada.');">
                                            @csrf @method('DELETE')
                                            <button class="inline-flex items-center justify-center rounded-lg border border-rose-200 bg-white px-3 py-1.5 text-xs font-semibold text-rose-700 shadow-2xs transition hover:border-rose-300 hover:bg-rose-50">Hapus</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-6 py-12 text-center">
                                    <div class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-400">
                                        <i data-lucide="shield-check" class="h-5 w-5"></i>
                                    </div>
                                    <p class="mt-3 text-sm font-semibold text-slate-700">Belum ada akun Admin.</p>
                                    <p class="mt-1 text-xs text-slate-500">Tambahkan akun pengajar baru atau sesuaikan kata pencarian.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($admins->hasPages())
                <div class="border-t border-slate-100 px-6 py-4">{{ $admins->links() }}</div>
            @endif
        </div>
    </section>
@endcomponent
