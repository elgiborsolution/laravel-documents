<!DOCTYPE html>
<html lang="{{ $v->locale }}">
<head>
    <meta charset="utf-8">
    <title>{{ $v->t($v->template) }} {{ $v->doc->number }}</title>
    @include('documents::partials.styles')
</head>
<body>
    @include('documents::partials.footer')
    @yield('content')
</body>
</html>
