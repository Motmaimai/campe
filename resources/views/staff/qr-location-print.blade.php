<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Mã gọi món · {{ $location->code }}</title>
    @vite(['resources/css/app.css'])
    <style>@media print { .print-action { display: none; } }</style>
</head>
<body class="grid min-h-screen place-items-center bg-ivory-50 p-6">
    <main class="w-full max-w-sm rounded-2xl border border-forest-900/20 bg-white p-8 text-center">
        <x-site.logo />
        <h1 class="mt-5 text-xl">{{ $location->branch->name }}</h1>
        <p class="mt-2 font-semibold">{{ $location->label() }}</p>
        <p class="text-sm">{{ $location->code }}</p>
        <div class="mx-auto my-4 w-56 [&_svg]:h-auto [&_svg]:w-full">{!! $svg !!}</div>
        <p class="font-semibold">Quét mã để gọi đồ uống</p>
        <a href="{{ $url }}" class="mt-2 inline-block text-sm underline">Mở thực đơn</a>
        <button type="button" onclick="window.print()" class="btn btn-primary print-action mx-auto mt-5 block">In mã QR</button>
    </main>
</body>
</html>
