<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 32px; }
        body { border: 5px double #245b4d; color: #23332d; font-family: DejaVu Sans, sans-serif; padding: 48px; text-align: center; }
        .eyebrow { color: #527a6a; font-size: 13px; letter-spacing: 3px; text-transform: uppercase; }
        h1 { color: #245b4d; font-size: 32px; margin: 24px 0; }
        .name { font-size: 26px; font-weight: bold; margin: 24px 0; }
        .title { font-size: 20px; margin: 16px 0 30px; }
        .metadata { color: #46564f; font-size: 12px; line-height: 1.8; margin-top: 40px; }
    </style>
</head>
<body>
    <div class="eyebrow">Sinau · Sertifikat Penyelesaian</div>
    <h1>Sertifikat</h1>
    <p>Dengan ini menyatakan bahwa</p>
    <p class="name">{{ $certificate->learner_name }}</p>
    <p>telah menyelesaikan</p>
    <p class="title">{{ $certificate->module_title }}</p>
    <div class="metadata">
        Tanggal terbit: {{ $certificate->issued_at->locale('id')->translatedFormat('j F Y') }}<br>
        Nomor sertifikat: {{ $certificate->certificate_number }}<br>
        Kode verifikasi: {{ $certificate->verification_code }}
    </div>
</body>
</html>
