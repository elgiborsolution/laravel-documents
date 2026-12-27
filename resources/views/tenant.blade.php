{{-- Wrapper of a tenant (sandboxed) template: page size and base font only; $body is already sanitized. --}}
<!DOCTYPE html>
<html lang="{{ $v->locale }}">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: {{ $v->paper->thermal() ? '0' : '14mm 15mm 16mm 15mm' }}; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: {{ $v->paper->thermal() ? '7.5pt' : '9.5pt' }}; color: #1F2933; line-height: 1.35; margin: {{ $v->paper->thermal() ? '3mm' : '0' }}; }
        table { border-collapse: collapse; width: 100%; }
        td, th { vertical-align: top; }
    </style>
</head>
<body>{!! $body !!}</body>
</html>
