{{-- PS-29: show the authenticated recipient's latest notifications and read actions. --}}
@php
    $notificationPrefix = auth()->user()->role === \App\Enums\Role::Superadmin->value ? 'superadmin' : 'admin';
    $latestNotifications = auth()->user()->notifications()->latest()->limit(5)->get();
    $unreadNotificationCount = auth()->user()->unreadNotifications()->count();
@endphp

<details class="relative">
    <summary class="relative flex h-10 w-10 cursor-pointer list-none items-center justify-center rounded-full border border-slate-200 bg-white text-slate-700 hover:bg-maroon-50 hover:text-maroon-800" aria-label="Buka notifikasi">
        <i data-lucide="bell" class="h-5 w-5"></i>
        @if ($unreadNotificationCount > 0)
            <span class="absolute -right-1 -top-1 min-w-5 rounded-full bg-rose-600 px-1.5 py-0.5 text-center text-[10px] font-bold leading-4 text-white" aria-label="{{ $unreadNotificationCount }} notifikasi belum dibaca">
                {{ $unreadNotificationCount }}
            </span>
        @endif
    </summary>
    <div class="absolute right-0 z-50 mt-2 w-[min(22rem,calc(100vw-2rem))] overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl">
        <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3">
            <h2 class="text-sm font-bold text-slate-900">Notifikasi</h2>
            <form method="POST" action="{{ route($notificationPrefix.'.notifications.read-all') }}">
                @csrf
                <button type="submit" @disabled($unreadNotificationCount === 0) class="text-xs font-semibold text-maroon-800 hover:text-maroon-900 disabled:cursor-not-allowed disabled:text-slate-400">
                    Tandai semua terbaca
                </button>
            </form>
        </div>
        <div class="max-h-80 overflow-y-auto divide-y divide-slate-100">
            @forelse ($latestNotifications as $notification)
                <form method="POST" action="{{ route($notificationPrefix.'.notifications.read', $notification->id) }}">
                    @csrf
                    <button type="submit" class="block w-full px-4 py-3 text-left hover:bg-maroon-50 {{ $notification->read_at ? 'bg-white' : 'bg-maroon-50/50' }}">
                        <span class="block text-sm {{ $notification->read_at ? 'text-slate-700' : 'font-semibold text-slate-900' }}">
                            {{ $notification->data['message'] ?? 'Ada pembaruan modul.' }}
                        </span>
                        <span class="mt-1 block text-xs text-slate-500">{{ $notification->created_at->format('d M Y H:i') }}</span>
                    </button>
                </form>
            @empty
                <p class="px-4 py-6 text-center text-sm text-slate-500">Belum ada notifikasi.</p>
            @endforelse
        </div>
        <a href="{{ route($notificationPrefix.'.notifications.index') }}" class="block border-t border-slate-100 px-4 py-3 text-center text-xs font-semibold text-maroon-800 hover:bg-maroon-50">
            Lihat semua notifikasi
        </a>
    </div>
</details>
