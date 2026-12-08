<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=340, initial-scale=1">
    <title>{{ $kind === 'student' ? 'Student' : 'Staff' }} Digital ID Card</title>
    @vite('resources/css/digital-id-print.css')
</head>
<body>
    <main class="digital-id-print-shell">
        <div class="digital-id-print-toolbar" aria-label="Print controls">
            <button type="button" onclick="document.getElementById('digital-id-pdf').contentWindow.print()">Print card</button>
            <a href="data:application/pdf;base64,{{ $pdfBase64 }}" download="{{ $kind }}-digital-id.pdf">Download PDF</a>
        </div>
        <iframe
            id="digital-id-pdf"
            class="digital-id-print-frame"
            title="{{ $kind === 'student' ? 'Student' : 'Staff' }} digital ID card"
            src="data:application/pdf;base64,{{ $pdfBase64 }}#toolbar=0&amp;navpanes=0&amp;scrollbar=0"
        ></iframe>
    </main>
</body>
</html>
