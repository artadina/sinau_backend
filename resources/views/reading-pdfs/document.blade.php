<!doctype html>
<!-- FR-L39, AC-69: render combined sanitized reading content with a cover and contents. -->
<html lang="id">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 42px 44px 58px; }
        body { color: #23332d; font-family: DejaVu Sans, sans-serif; font-size: 11px; line-height: 1.55; }
        h1, h2 { color: #245b4d; }
        h1 { font-size: 25px; line-height: 1.25; }
        h2 { font-size: 17px; margin: 0 0 18px; }
        .cover { min-height: 680px; text-align: center; padding-top: 210px; page-break-after: always; }
        .cover .brand { color: #527a6a; font-size: 13px; letter-spacing: 3px; text-transform: uppercase; }
        .cover h1 { font-size: 34px; margin: 28px 0 18px; }
        .cover .metadata { color: #46564f; margin-top: 38px; }
        .contents { page-break-after: always; }
        .contents li { margin: 8px 0; }
        .unit-page { page-break-after: always; }
        .unit-page:last-child { page-break-after: auto; }
        .module-title { color: #527a6a; font-size: 10px; text-transform: uppercase; }
        .reading-content img { max-width: 100%; }
        .reading-content p { margin: 0 0 11px; }
        .reading-content h2, .reading-content h3 { margin: 18px 0 9px; }
        .reading-content ul, .reading-content ol { padding-left: 24px; }
    </style>
</head>
<body>
    @if ($combined)
        <section class="cover">
            <div class="brand">Sinau · Materi Pembelajaran</div>
            <h1>{{ $module->title }}</h1>
            <p>Bacaan semua unit</p>
            <div class="metadata">
                Jumlah unit: {{ $units->count() }}<br>
                Tanggal unduh: {{ $downloadedAt->locale('id')->translatedFormat('j F Y') }}
            </div>
        </section>

        <section class="contents">
            <h1>Daftar Isi</h1>
            <ol>
                @foreach ($units as $unit)
                    <li>{{ $unit->title }}</li>
                @endforeach
            </ol>
        </section>
    @endif

    @foreach ($units as $unit)
        <section class="unit-page">
            @include('reading-pdfs.unit-content', [
                'module' => $module,
                'unit' => $unit,
                'readingContent' => $unitContents[$unit->id] ?? '',
            ])
        </section>
    @endforeach
</body>
</html>
