{{-- FR-SA02, FR-SA03, AB-16 --}}
@component('layouts.superadmin', ['title' => $title])
    <section class="mx-auto max-w-3xl space-y-5">
        <div>
            <a href="{{ $admin ? route('superadmin.admins.show', $admin) : route('superadmin.admins.index') }}" class="inline-flex items-center rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 shadow-2xs transition hover:bg-slate-50 hover:text-maroon-800">← Kembali</a>
        </div>

        <div class="glass-card rounded-2xl p-6 sm:p-7">
            <div class="border-b border-slate-100 pb-4">
                <h1 class="text-xl font-bold text-slate-900">{{ $admin ? 'Ubah akun Admin' : 'Tambah Admin baru' }}</h1>
                @unless ($admin)
                    <p class="mt-1 text-xs text-slate-500">Sistem membuat password sementara secara otomatis setelah akun dibuat.</p>
                @else
                    <p class="mt-1 text-xs text-slate-500">Perbarui nama dan alamat email untuk akun pengajar ini.</p>
                @endunless
            </div>

            <form method="POST" action="{{ $admin ? route('superadmin.admins.update', $admin) : route('superadmin.admins.store') }}" class="mt-5 space-y-4">
                @csrf
                @if ($admin) @method('PUT') @endif
                <div>
                    <label for="name" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-slate-600">Nama</label>
                    <input id="name" name="name" value="{{ old('name', $admin?->name) }}" maxlength="100" required class="h-11 w-full rounded-xl border border-slate-200 bg-white px-3.5 text-sm focus:border-maroon-600 focus:outline-none focus:ring-2 focus:ring-maroon-100 @error('name') border-rose-500 @enderror">
                    @error('name')<p class="mt-1.5 text-xs font-medium text-rose-700">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="email" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-slate-600">Email</label>
                    <input id="email" name="email" type="email" value="{{ old('email', $admin?->email) }}" maxlength="255" required class="h-11 w-full rounded-xl border border-slate-200 bg-white px-3.5 text-sm focus:border-maroon-600 focus:outline-none focus:ring-2 focus:ring-maroon-100 @error('email') border-rose-500 @enderror">
                    @error('email')<p class="mt-1.5 text-xs font-medium text-rose-700">{{ $message }}</p>@enderror
                </div>
                @if ($admin)
                    <p class="rounded-xl border border-maroon-100 bg-maroon-50/70 px-4 py-3 text-xs font-medium text-maroon-900">Perubahan data tidak mengubah role atau kata sandi.</p>
                @endif
                <div class="flex justify-end gap-2.5 border-t border-slate-100 pt-5">
                    <a href="{{ $admin ? route('superadmin.admins.show', $admin) : route('superadmin.admins.index') }}" class="inline-flex h-10 items-center justify-center rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 shadow-2xs transition hover:bg-slate-50">Batal</a>
                    <button class="inline-flex h-10 items-center justify-center rounded-xl bg-maroon-800 px-5 text-xs font-semibold text-white shadow-xs transition hover:bg-maroon-900">{{ $admin ? 'Simpan perubahan' : 'Buat akun Admin' }}</button>
                </div>
            </form>
        </div>
    </section>
@endcomponent
