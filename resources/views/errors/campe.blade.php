@php
    $code = $exception->getStatusCode();
    $serverError = $code >= 500;
    [$title, $description, $action] = match ($code) {
        401 => ['Bạn cần đăng nhập', 'Đăng nhập vào Campe để tiếp tục.', 'login'],
        403 => ['Bạn chưa có quyền truy cập', 'Tài khoản hiện tại không có quyền mở trang này. Bạn có thể quay về trang chủ hoặc mở khu vực tài khoản.', 'home'],
        404 => ['Không tìm thấy trang', 'Đường dẫn có thể đã thay đổi. Bạn có thể quay về trang chủ hoặc tìm một điểm đến của Campe.', 'home'],
        419 => ['Phiên làm việc đã hết hạn', 'Hãy mở lại khu vực tài khoản và thực hiện lại thao tác vừa rồi.', 'account'],
        429 => ['Bạn đã gửi quá nhiều yêu cầu', 'Vui lòng đợi một lát trước khi thử lại.', 'home'],
        503 => ['Campe đang tạm bảo trì', 'Một số tính năng sẽ sớm hoạt động trở lại. Vui lòng quay lại sau ít phút.', 'home'],
        default => $serverError
            ? ['Campe đang gặp sự cố', 'Trang này tạm thời chưa thể tải. Vui lòng thử lại sau ít phút.', 'home']
            : ['Yêu cầu chưa thể thực hiện', 'Hãy kiểm tra đường dẫn hoặc về trang chủ để tiếp tục.', 'home'],
    };
    $brand = config('campe.brand.name', 'Campe');
    $links = ['home' => [url('/'), 'Về trang chủ'], 'login' => [url('/login'), 'Đăng nhập'], 'account' => [url('/account'), 'Mở tài khoản']];
@endphp
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="rgb(22 41 31)">
    <title>{{ $code }} · {{ $title }} · {{ $brand }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    {{-- Error rendering stays independent of database-backed content and the asset manifest. --}}
    <style>
        :root { color-scheme: light; font-family: "Be Vietnam Pro", system-ui, sans-serif; color: rgb(22 41 31); background: rgb(250 248 243); }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; grid-template-rows: auto 1fr auto; }
        a { color: inherit; }
        a:focus-visible { outline: 3px solid rgb(207 133 78); outline-offset: 4px; }
        header { background: rgb(22 41 31); color: rgb(250 248 243); }
        .bar { max-width: 72rem; margin: auto; padding: 1rem clamp(1rem, 4vw, 3rem); display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap; }
        .brand { display: inline-flex; align-items: center; gap: .75rem; font-weight: 750; text-decoration: none; }
        .brand img { width: 2rem; height: 2rem; }
        header nav a { text-underline-offset: .25rem; }
        main { display: grid; align-items: center; padding: clamp(2rem, 7vw, 6rem) 1rem; }
        .panel { width: min(100%, 54rem); margin: auto; border: 1px solid rgb(225 230 220); border-radius: 1.25rem; background: #fff; box-shadow: 0 1rem 2.75rem rgb(22 41 31 / 8%); overflow: hidden; display: grid; grid-template-columns: 1fr; }
        .code { background: rgb(234 240 232); padding: 1.25rem clamp(1.4rem, 5vw, 3rem); display: grid; align-content: center; justify-items: start; }
        .code strong { color: rgb(47 93 70); font-size: clamp(2.25rem, 8vw, 5rem); line-height: 1; font-variant-numeric: tabular-nums; }
        .message { padding: clamp(1.4rem, 5vw, 3rem); }
        h1 { font-size: clamp(1.55rem, 4vw, 2.3rem); line-height: 1.24; margin: 0; }
        p { margin: .85rem 0 1.4rem; color: rgb(70 87 77); line-height: 1.6; }
        .actions { display: flex; flex-wrap: wrap; gap: .65rem; }
        .button { display: inline-flex; align-items: center; min-height: 2.75rem; padding: .6rem 1rem; border: 1px solid rgb(205 218 207); border-radius: .65rem; font-weight: 650; text-decoration: none; }
        .button-primary { background: rgb(31 61 47); border-color: rgb(31 61 47); color: white; }
        .button:hover { box-shadow: 0 0 0 2px rgb(47 93 70 / 19%); }
        footer { padding: 1.25rem; color: rgb(70 87 77); text-align: center; font-size: .875rem; }
        @media (min-width: 42rem) { .panel { grid-template-columns: 12rem 1fr; } .code { justify-items: center; } }
    </style>
</head>
<body>
    <header>
        <div class="bar">
            <a class="brand" href="{{ $links['home'][0] }}"><img src="{{ asset('favicon.svg') }}" alt="" width="32" height="32">{{ $brand }}</a>
            <nav aria-label="Điều hướng chính"><a href="{{ url('/diem-den') }}">{{ __('Điểm đến') }}</a></nav>
        </div>
    </header>
    <main>
        <section class="panel" aria-labelledby="error-title">
            <div class="code"><strong>{{ $code }}</strong></div>
            <div class="message">
                <h1 id="error-title">{{ __($title) }}</h1>
                <p>{{ __($description) }}</p>
                <div class="actions">
                    <a class="button button-primary" href="{{ $links[$action][0] }}">{{ __($links[$action][1]) }}</a>
                    @if ($action === 'home')
                        <a class="button" href="{{ url('/diem-den') }}">{{ __('Khám phá điểm đến') }}</a>
                    @else
                        <a class="button" href="{{ $links['home'][0] }}">{{ __($links['home'][1]) }}</a>
                    @endif
                </div>
            </div>
        </section>
    </main>
    <footer>{{ $brand }} · {{ __('Cắm trại & Cà phê') }}</footer>
</body>
</html>
