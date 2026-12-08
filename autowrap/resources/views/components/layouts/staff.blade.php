{{--
  Staff shell (kasir, teknisi, pemilik). From 1024px: sidebar with every destination. Below 1024px:
  top bar (business name + account menu) and, for kasir and pemilik, a bottom bar with up to 3 destinations
  plus a "Lainnya" menu. Teknisi has no bar at all: only the page and the account menu.
  Navigation follows docs/04-UIUX-FLOW.md section 3 "Navigasi staf". Pemilik also gets Pelanggan (S13) in "Lainnya":
  the owner is the only role that may delete a customer's personal data, and that action lives on the customer profile.
  Scripting off: "Lainnya" and the account menu are Alpine menus and are hidden ([data-js-only]); nav.nojs-menu lists the
  "Lainnya" destinations and Keluar under the top bar instead (below 1024px; the sidebar already lists everything above).
  Props:
    title   string  required; page <title> becomes "{title} - 317 Autowrap"
    role    string  required; kasir | teknisi | pemilik
    active  string  key of the current destination (gets aria-current="page"):
                      kasir:   antrean | kalender | pelanggan | garansi | pengingat | stok
                      pemilik: laporan | kalender | stok | pelanggan | layanan | pengguna | pengaturan
                      teknisi: tugas
    badge   int|null  count of bahan below minimum; shown on the stock item. null = counted here (StaffNav::lowStockCount,
                      one COUNT query, kasir and pemilik only); a number overrides it
  Badges: an item with 'badge' => 'stok' shows the low-stock count (red: needs attention); 'badge' => 'pengingat' shows the number of
  reminders ready to send today (action color: a to-do count, not an alarm), computed here for kasir only
  (StaffNav::reminderCount). "Lainnya" shows the sum of its items' badges, red when any of them is red.
  Slots:
    default  page content; put the page's one <h1> in it
    user     the signed-in user's name (plain text)
  Logout is a POST form to /logout with @csrf.
--}}
@props(['title', 'role', 'active' => null, 'badge' => null])

@php
    $nav = [
        'kasir' => [
            'label' => 'Kasir',
            'main' => [
                ['key' => 'antrean', 'label' => 'Antrean', 'href' => '/kasir/antrean', 'icon' => 'list'],
                ['key' => 'kalender', 'label' => 'Kalender', 'href' => '/kalender', 'icon' => 'calendar'],
                ['key' => 'pelanggan', 'label' => 'Pelanggan', 'href' => '/pelanggan', 'icon' => 'contact'],
            ],
            'more' => [
                ['key' => 'garansi', 'label' => 'Garansi', 'href' => '/garansi', 'icon' => 'shield'],
                ['key' => 'pengingat', 'label' => 'Pengingat', 'href' => '/pengingat', 'icon' => 'bell', 'badge' => 'pengingat'],
                ['key' => 'stok', 'label' => 'Stok menipis', 'href' => '/peringatan-stok', 'icon' => 'package', 'badge' => 'stok'],
            ],
        ],
        'teknisi' => [
            'label' => 'Teknisi',
            'main' => [
                ['key' => 'tugas', 'label' => 'Tugas saya', 'href' => '/teknisi/tugas', 'icon' => 'clipboard'],
            ],
            'more' => [],
        ],
        'pemilik' => [
            'label' => 'Pemilik',
            'main' => [
                ['key' => 'laporan', 'label' => 'Laporan', 'href' => '/pemilik/laporan', 'icon' => 'chart'],
                ['key' => 'kalender', 'label' => 'Kalender', 'href' => '/kalender', 'icon' => 'calendar'],
                ['key' => 'stok', 'label' => 'Stok', 'href' => '/pemilik/stok', 'icon' => 'package', 'badge' => 'stok'],
            ],
            'more' => [
                ['key' => 'pelanggan', 'label' => 'Pelanggan', 'href' => '/pelanggan', 'icon' => 'contact'],
                ['key' => 'layanan', 'label' => 'Layanan', 'href' => '/pemilik/layanan', 'icon' => 'tag'],
                ['key' => 'pengguna', 'label' => 'Pengguna', 'href' => '/pemilik/pengguna', 'icon' => 'users'],
                ['key' => 'pengaturan', 'label' => 'Pengaturan', 'href' => '/pemilik/pengaturan', 'icon' => 'sliders'],
            ],
        ],
    ];
    $config = $nav[$role] ?? $nav['kasir'];
    $main = $config['main'];
    $more = $config['more'];
    $hasBar = count($more) > 0;
    $moreActive = collect($more)->contains('key', $active);
    $hasUser = isset($user) && trim((string) $user) !== '';

    $badgeKinds = [
        'stok' => ['count' => $badge !== null ? (int) $badge : \App\Http\Presenters\StaffNav::lowStockCount($role), 'tone' => 'bg-danger', 'sr' => ' bahan menipis'],
        'pengingat' => ['count' => \App\Http\Presenters\StaffNav::reminderCount($role), 'tone' => 'bg-action', 'sr' => ' pengingat siap kirim'],
    ];
    // The badge to draw on a nav item, or null when it has none or its count is zero.
    $badgeOf = fn (array $item): ?array => isset($item['badge']) && ($badgeKinds[$item['badge']]['count'] ?? 0) > 0
        ? $badgeKinds[$item['badge']]
        : null;
    $moreBadges = collect($more)->map($badgeOf)->filter();
    $moreBadge = $moreBadges->isEmpty() ? null : [
        'count' => $moreBadges->sum('count'),
        'tone' => $moreBadges->contains('tone', 'bg-danger') ? 'bg-danger' : 'bg-action',
        'sr' => ' butuh perhatian',
    ];
@endphp

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex">
    <title>{{ $title }} - 317 Autowrap</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body x-data class="bg-surface-page text-ink antialiased">
    <a href="#konten" class="sr-only z-50 rounded-control bg-action px-4 py-3 font-semibold text-action-on focus:not-sr-only focus:fixed focus:left-4 focus:top-4">Lewati ke konten utama</a>

    <div class="min-h-dvh lg:flex">
        {{-- Sidebar, from 1024px --}}
        <aside class="hidden w-64 shrink-0 flex-col border-r border-line bg-surface-raised lg:sticky lg:top-0 lg:flex lg:h-dvh">
            <div class="border-b border-line px-5 py-4">
                <p class="text-lg font-bold">317 Autowrap</p>
                <p class="text-sm text-ink-2">{{ $config['label'] }}</p>
            </div>
            <nav aria-label="Menu utama" class="flex-1 overflow-y-auto p-3">
                <ul class="space-y-1">
                    @foreach (array_merge($main, $more) as $item)
                        @php
                            $isActive = $item['key'] === $active;
                            $itemBadge = $badgeOf($item);
                        @endphp
                        <li>
                            <a href="{{ $item['href'] }}"
                                @if ($isActive) aria-current="page" @endif
                                @class([
                                    'touch flex items-center gap-3 rounded-control border-l-4 px-3 py-2 text-base transition-colors duration-fast',
                                    'border-action bg-primary-50 font-bold text-action-hover' => $isActive,
                                    'border-transparent font-semibold text-ink hover:bg-surface-sunken' => ! $isActive,
                                ])>
                                <x-icon :name="$item['icon']" />
                                <span>{{ $item['label'] }}</span>
                                @if ($itemBadge)
                                    <span class="ml-auto min-w-6 rounded-control {{ $itemBadge['tone'] }} px-1.5 text-center text-sm font-bold text-white">{{ $itemBadge['count'] }}<span class="sr-only">{{ $itemBadge['sr'] }}</span></span>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>
            <div class="border-t border-line p-3">
                @if ($hasUser)
                    <p class="truncate px-3 pb-2 text-sm text-ink-2">Masuk sebagai <span class="font-semibold text-ink">{{ $user }}</span></p>
                @endif
                <form method="POST" action="/logout">
                    @csrf
                    <button type="submit" class="touch flex w-full items-center gap-3 rounded-control px-3 py-2 text-base font-semibold text-ink hover:bg-surface-sunken">
                        <x-icon name="logout" />
                        Keluar
                    </button>
                </form>
            </div>
        </aside>

        <div class="flex min-w-0 flex-1 flex-col">
            {{-- Top bar, below 1024px --}}
            <header class="sticky top-0 z-30 flex min-h-14 items-center justify-between gap-3 border-b border-line bg-surface-raised px-4 lg:hidden"
                x-data="{ open: false }"
                x-on:keydown.escape.window="if (open) { open = false; $refs.account.focus() }"
                x-on:click.outside="open = false">
                <p class="text-lg font-bold">317 Autowrap</p>
                <div class="relative" data-js-only>
                    <button type="button" x-ref="account"
                        class="touch inline-flex items-center gap-2 rounded-control px-3 text-base font-semibold text-ink hover:bg-surface-sunken"
                        aria-haspopup="true" aria-controls="menu-akun" aria-expanded="false" x-bind:aria-expanded="open.toString()"
                        x-on:click="open = ! open">
                        <x-icon name="user" />
                        <span class="max-w-[10rem] truncate">{{ $hasUser ? $user : 'Akun' }}</span>
                        <x-icon name="chevron-down" class="size-4 shrink-0" />
                    </button>
                    <div id="menu-akun" x-show="open" x-cloak
                        class="absolute right-0 top-full mt-1 w-56 rounded-card border border-line bg-surface-raised p-2">
                        <p class="px-3 py-2 text-sm text-ink-2">{{ $config['label'] }}@if ($hasUser): <span class="font-semibold text-ink">{{ $user }}</span>@endif</p>
                        <form method="POST" action="/logout">
                            @csrf
                            <button type="submit" class="touch flex w-full items-center gap-3 rounded-control px-3 py-2 text-base font-semibold text-ink hover:bg-surface-sunken">
                                <x-icon name="logout" />
                                Keluar
                            </button>
                        </form>
                    </div>
                </div>
            </header>

            {{-- Without scripting "Lainnya" and the account menu cannot open, so their destinations are listed here in the page flow
                 (below 1024px only; app.css shows it when scripting is off and keeps it hidden otherwise). --}}
            <nav aria-label="Menu lainnya" class="nojs-menu border-b border-line bg-surface-raised px-4 py-2">
                @if ($hasUser)
                    <p class="px-3 pb-1 text-sm text-ink-2">Masuk sebagai <span class="font-semibold text-ink">{{ $user }}</span></p>
                @endif
                <ul class="flex flex-wrap items-center gap-1">
                    @foreach ($more as $item)
                        @php
                            $isActive = $item['key'] === $active;
                            $itemBadge = $badgeOf($item);
                        @endphp
                        <li>
                            <a href="{{ $item['href'] }}"
                                @if ($isActive) aria-current="page" @endif
                                @class([
                                    'touch inline-flex items-center gap-2 rounded-control px-3 py-2 text-base',
                                    'bg-primary-50 font-bold text-action-hover' => $isActive,
                                    'font-semibold text-ink hover:bg-surface-sunken' => ! $isActive,
                                ])>
                                <x-icon :name="$item['icon']" />
                                <span>{{ $item['label'] }}</span>
                                @if ($itemBadge)
                                    <span class="min-w-6 rounded-control {{ $itemBadge['tone'] }} px-1.5 text-center text-sm font-bold text-white">{{ $itemBadge['count'] }}<span class="sr-only">{{ $itemBadge['sr'] }}</span></span>
                                @endif
                            </a>
                        </li>
                    @endforeach
                    <li class="ml-auto">
                        <form method="POST" action="/logout">
                            @csrf
                            <button type="submit" class="touch inline-flex items-center gap-2 rounded-control px-3 py-2 text-base font-semibold text-ink hover:bg-surface-sunken">
                                <x-icon name="logout" />
                                Keluar
                            </button>
                        </form>
                    </li>
                </ul>
            </nav>

            <main id="konten" tabindex="-1"
                @class([
                    'min-w-0 flex-1 p-4 sm:p-6 lg:p-8',
                    'pb-[calc(6rem+env(safe-area-inset-bottom))] lg:pb-8' => $hasBar,
                ])>
                {{ $slot }}
            </main>
        </div>
    </div>

    {{-- Bottom bar, below 1024px (kasir and pemilik only) --}}
    @if ($hasBar)
        <nav aria-label="Menu utama" class="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-surface-raised pb-[env(safe-area-inset-bottom)] lg:hidden">
            <ul class="flex"
                x-data="{ open: false }"
                x-on:keydown.escape.window="if (open) { open = false; $refs.more.focus() }"
                x-on:click.outside="open = false">
                @foreach ($main as $item)
                    @php
                        $isActive = $item['key'] === $active;
                        $itemBadge = $badgeOf($item);
                    @endphp
                    <li class="min-w-0 flex-1">
                        <a href="{{ $item['href'] }}"
                            @if ($isActive) aria-current="page" @endif
                            @class([
                                'relative flex min-h-16 flex-col items-center justify-center gap-0.5 px-1 text-xs',
                                'bg-primary-50 font-bold text-action-hover' => $isActive,
                                'font-semibold text-ink-2' => ! $isActive,
                            ])>
                            @if ($isActive)<span class="absolute inset-x-3 top-0 h-1 bg-action" aria-hidden="true"></span>@endif
                            <span class="relative">
                                <x-icon :name="$item['icon']" class="size-6 shrink-0" />
                                @if ($itemBadge)
                                    <span class="absolute -right-3 -top-1.5 min-w-5 rounded-control {{ $itemBadge['tone'] }} px-1 text-center text-xs font-bold leading-5 text-white">{{ $itemBadge['count'] }}<span class="sr-only">{{ $itemBadge['sr'] }}</span></span>
                                @endif
                            </span>
                            <span class="truncate">{{ $item['label'] }}</span>
                        </a>
                    </li>
                @endforeach
                <li class="min-w-0 flex-1" data-js-only>
                    <button type="button" x-ref="more"
                        aria-haspopup="true" aria-controls="menu-lainnya" aria-expanded="false" x-bind:aria-expanded="open.toString()"
                        x-on:click="open = ! open; if (open) $nextTick(() => $refs.panel.querySelector('a').focus())"
                        @class([
                            'relative flex min-h-16 w-full flex-col items-center justify-center gap-0.5 px-1 text-xs',
                            'bg-primary-50 font-bold text-action-hover' => $moreActive,
                            'font-semibold text-ink-2' => ! $moreActive,
                        ])>
                        @if ($moreActive)<span class="absolute inset-x-3 top-0 h-1 bg-action" aria-hidden="true"></span>@endif
                        <span class="relative">
                            <x-icon name="more" class="size-6 shrink-0" />
                            @if ($moreBadge)
                                <span class="absolute -right-3 -top-1.5 min-w-5 rounded-control {{ $moreBadge['tone'] }} px-1 text-center text-xs font-bold leading-5 text-white">{{ $moreBadge['count'] }}<span class="sr-only">{{ $moreBadge['sr'] }}</span></span>
                            @endif
                        </span>
                        <span>Lainnya</span>
                    </button>
                    <div id="menu-lainnya" x-ref="panel" x-show="open" x-cloak
                        class="fixed inset-x-0 bottom-[calc(4rem+env(safe-area-inset-bottom))] z-40 border-t-2 border-action bg-surface-raised p-2">
                        <ul>
                            @foreach ($more as $item)
                                @php
                                    $isActive = $item['key'] === $active;
                                    $itemBadge = $badgeOf($item);
                                @endphp
                                <li>
                                    <a href="{{ $item['href'] }}"
                                        @if ($isActive) aria-current="page" @endif
                                        @class([
                                            'touch flex items-center gap-3 rounded-control px-3 py-2 text-base',
                                            'bg-primary-50 font-bold text-action-hover' => $isActive,
                                            'font-semibold text-ink hover:bg-surface-sunken' => ! $isActive,
                                        ])>
                                        <x-icon :name="$item['icon']" />
                                        <span>{{ $item['label'] }}</span>
                                        @if ($itemBadge)
                                            <span class="ml-auto min-w-6 rounded-control {{ $itemBadge['tone'] }} px-1.5 text-center text-sm font-bold text-white">{{ $itemBadge['count'] }}<span class="sr-only">{{ $itemBadge['sr'] }}</span></span>
                                        @endif
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </li>
            </ul>
        </nav>
    @endif
</body>
</html>
