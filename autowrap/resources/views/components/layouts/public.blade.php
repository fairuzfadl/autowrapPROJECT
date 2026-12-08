{{--
  Public (pelanggan) page shell: skip link, header with the business name, main, optional footer.
  Props:
    title  string  required; page <title> becomes "{title} - 317 Autowrap"
    wide   bool    default false. Content is capped at 640px (one column on tablet). With wide=true the
                   cap lifts to 1024px from the lg breakpoint, for the two-column booking form (S2).
    bare    bool   default false. The page draws its own full-width bands and containers (S1 Beranda); main gets no
                   container, and the header and footer use the 1024px width.
    current string|null  'beranda' | 'booking' | 'status': marks the active link in the default header nav
                   (Beranda, Booking, Cek Status, mockup SDD 5.2-5.4) with aria-current. Ignored when a nav slot is given.
    header  bool   default true. false drops the header and skip link target stays main (S5 login draws its own panel).
    noindex bool   default false. Adds <meta name="robots" content="noindex, nofollow"> for pages reached by a private
                   link (the invoice S20); the X-Robots-Tag header is sent by the controller as well.
  Slots:
    default  page content; put the page's one <h1> in it
    footer   optional footer content (address, jam buka, WhatsApp from Pengaturan)
    nav      optional header links and action, placed at the right of the business name (S1 only)
--}}
@props(['title', 'wide' => false, 'bare' => false, 'noindex' => false, 'current' => null, 'header' => true])

@php($wide = $wide || $bare)

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if ($noindex)
        <meta name="robots" content="noindex, nofollow">
    @endif
    <title>{{ $title }} - 317 Autowrap</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body x-data class="flex min-h-dvh flex-col bg-surface-page text-ink antialiased">
    <a href="#konten" class="sr-only z-50 rounded-control bg-action px-4 py-3 font-semibold text-action-on focus:not-sr-only focus:fixed focus:left-4 focus:top-4">Lewati ke konten utama</a>

    @if ($header)
    <header class="border-b border-line bg-surface-raised">
        <div @class(['mx-auto flex min-h-14 w-full max-w-screen-sm items-center gap-4 px-4', 'lg:max-w-5xl' => $wide])>
            <a href="/" class="touch -ml-2 inline-flex shrink-0 items-center gap-2 rounded-control px-2 text-lg font-bold text-ink hover:text-action">
                <span aria-hidden="true" class="brand-mark"></span>
                <span>317 Autowrap</span>
            </a>
            @isset($nav)
                <div class="ml-auto flex min-w-0 items-center gap-1">{{ $nav }}</div>
            @else
                <nav aria-label="Utama" class="ml-auto hidden items-center gap-1 sm:flex">
                    @foreach (['beranda' => ['Beranda', '/'], 'booking' => ['Booking', '/booking'], 'status' => ['Cek Status', '/#cek-status']] as $key => [$label, $href])
                        <a href="{{ $href }}" @if ($current === $key) aria-current="page" @endif
                           @class([
                               'touch inline-flex items-center rounded-control px-3 text-sm font-semibold hover:bg-primary-50',
                               'text-ink underline decoration-accent decoration-[3px] underline-offset-[6px]' => $current === $key,
                               'text-ink-2 hover:text-ink' => $current !== $key,
                           ])>{{ $label }}</a>
                    @endforeach
                </nav>
            @endisset
        </div>
    </header>
    @endif

    <main id="konten" tabindex="-1" class="flex-1">
        @if ($bare)
            {{ $slot }}
        @else
            <div @class(['mx-auto w-full max-w-screen-sm px-4 py-6 sm:py-8', 'lg:max-w-5xl' => $wide])>
                {{ $slot }}
            </div>
        @endif
    </main>

    @isset($footer)
        <footer class="border-t border-line bg-surface-raised">
            <div @class(['mx-auto w-full max-w-screen-sm px-4 py-6 text-sm text-ink-2', 'lg:max-w-5xl' => $wide])>
                {{ $footer }}
            </div>
        </footer>
    @endisset
</body>
</html>
