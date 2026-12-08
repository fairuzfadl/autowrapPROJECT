{{--
  Public (pelanggan) page shell: skip link, header with the business name, main, optional footer.
  Props:
    title  string  required; page <title> becomes "{title} - 317 Autowrap"
    wide   bool    default false. Content is capped at 640px (one column on tablet). With wide=true the
                   cap lifts to 1024px from the lg breakpoint, for the two-column booking form (S2).
    noindex bool   default false. Adds <meta name="robots" content="noindex, nofollow"> for pages reached by a private
                   link (the invoice S20); the X-Robots-Tag header is sent by the controller as well.
  Slots:
    default  page content; put the page's one <h1> in it
    footer   optional footer content (address, jam buka, WhatsApp from Pengaturan)
--}}
@props(['title', 'wide' => false, 'noindex' => false])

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

    <header class="border-b border-line bg-surface-raised">
        <div @class(['mx-auto flex min-h-14 w-full max-w-screen-sm items-center px-4', 'lg:max-w-5xl' => $wide])>
            <a href="/" class="touch -ml-2 inline-flex items-center rounded-control px-2 text-lg font-bold text-ink hover:text-action">317 Autowrap</a>
        </div>
    </header>

    <main id="konten" tabindex="-1" class="flex-1">
        <div @class(['mx-auto w-full max-w-screen-sm px-4 py-6 sm:py-8', 'lg:max-w-5xl' => $wide])>
            {{ $slot }}
        </div>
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
