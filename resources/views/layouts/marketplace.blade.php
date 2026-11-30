<!DOCTYPE html>
<html lang="hi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#153a2b">
    <title>@yield('title') | {{ config('app.name') }}</title>
    <style>
        :root { --ink:#193329; --muted:#64746b; --green:#1d5b3b; --lime:#d7ed9b; --cream:#f7f7ef; --line:#e3e8dc; }
        * { box-sizing:border-box; }
        body { margin:0; background:var(--cream); color:var(--ink); font-family:Inter,ui-sans-serif,system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif; }
        a { color:inherit; text-decoration:none; }
        button,input,select,textarea { font:inherit; }
        .shell { width:min(1080px,calc(100% - 36px)); margin:0 auto; }
        .topbar { min-height:74px; display:flex; align-items:center; justify-content:space-between; gap:20px; }
        .brand { display:flex; align-items:center; gap:10px; font-weight:800; letter-spacing:-.03em; }
        .brand-mark { width:38px; height:38px; display:grid; place-items:center; border-radius:12px; color:#173a2b; background:var(--lime); }
        .brand small { display:block; color:var(--muted); font-size:10px; font-weight:650; letter-spacing:.06em; }
        .nav { display:flex; align-items:center; flex-wrap:wrap; gap:17px; color:#4a5e52; font-size:13px; font-weight:700; }
        .nav a:hover { color:var(--green); }
        .nav form { margin:0; }
        .nav button { padding:0; border:0; background:none; color:inherit; font-weight:inherit; cursor:pointer; }
        .main { min-height:65vh; padding:24px 0 55px; }
        .page-head { display:flex; justify-content:space-between; align-items:end; gap:18px; margin:14px 0 24px; }
        h1 { margin:0; font-size:clamp(28px,4vw,40px); letter-spacing:-.05em; }
        h2 { margin:0 0 14px; font-size:21px; letter-spacing:-.03em; }
        h3 { margin:0 0 8px; font-size:17px; }
        p { color:var(--muted); line-height:1.55; }
        .muted { color:var(--muted); }
        .small { font-size:13px; }
        .card { padding:22px; border:1px solid var(--line); border-radius:18px; background:#fff; }
        .grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(245px,1fr)); gap:14px; }
        .stack { display:grid; gap:14px; }
        .button { display:inline-flex; min-height:42px; align-items:center; justify-content:center; padding:0 16px; border:0; border-radius:999px; background:var(--green); color:#fff; font-weight:750; cursor:pointer; }
        .button.secondary { background:#edf3e6; color:var(--green); }
        .button.danger { background:#f9e8e4; color:#9c3326; }
        .button:disabled { opacity:.6; cursor:not-allowed; }
        .form-card { width:min(100%,570px); margin:12px auto; }
        .field { display:grid; gap:6px; margin:15px 0; }
        .field label { font-size:13px; font-weight:750; }
        .field input,.field select,.field textarea,.filters input { width:100%; min-height:43px; padding:10px 12px; border:1px solid #d6dfd3; border-radius:10px; background:#fff; color:var(--ink); }
        .password-input { position:relative; }
        .password-input input { padding-right:78px; }
        .password-toggle { position:absolute; top:50%; right:7px; min-width:64px; min-height:34px; transform:translateY(-50%); border:0; border-radius:8px; background:#edf3e6; color:var(--green); font-size:12px; font-weight:750; cursor:pointer; }
        .password-toggle:focus-visible { outline:2px solid #bfdc9b; outline-offset:2px; }
        .field textarea { min-height:95px; resize:vertical; }
        .field input:focus,.field select:focus,.field textarea:focus,.filters input:focus { outline:2px solid #bfdc9b; border-color:var(--green); }
        .errors { margin:15px 0; padding:12px 16px; border-radius:12px; background:#fff0ed; color:#8d2b21; font-size:13px; }
        .notice { margin:0 0 18px; padding:13px 16px; border-radius:12px; background:#edf5e6; color:#29583a; font-size:14px; }
        .filters { display:flex; flex-wrap:wrap; gap:10px; align-items:end; }
        .filters .field { min-width:190px; flex:1; margin:0; }
        .listing-card { display:block; padding:20px; border:1px solid var(--line); border-radius:16px; background:white; transition:transform .15s,border-color .15s; }
        .listing-card:hover { transform:translateY(-2px); border-color:#a8c494; }
        .crop-photo { display:block; width:100%; aspect-ratio:4/3; margin:0 0 16px; border-radius:12px; object-fit:cover; background:#edf3e6; }
        .crop-photo-detail { max-height:460px; }
        .crop-photo-placeholder { display:grid; aspect-ratio:4/3; place-items:center; margin:0 0 16px; border-radius:12px; background:#edf3e6; color:var(--muted); font-size:13px; }
        .listing-location { margin:0; font-size:13px; color:var(--muted); }
        .listing-meta { display:flex; justify-content:space-between; gap:10px; margin-top:17px; padding-top:13px; border-top:1px solid #edf0e9; font-size:13px; }
        .price { color:var(--green); font-weight:800; }
        .status { display:inline-flex; padding:6px 10px; border-radius:999px; background:#eff4e9; color:#456b3a; font-size:11px; font-weight:800; text-transform:capitalize; }
        .empty { padding:26px; border:1px dashed #cbd6c7; border-radius:16px; color:var(--muted); text-align:center; }
        .offer-row { display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:14px; padding:15px 0; border-top:1px solid #edf0e9; }
        .actions { display:flex; flex-wrap:wrap; gap:8px; }
        .actions form { margin:0; }
        footer { padding:22px 0 30px; border-top:1px solid var(--line); color:var(--muted); font-size:12px; }
        .mobile-nav { display:none; }
        @media(max-width:800px) {
            .shell { width:calc(100% - 28px); max-width:680px; }
            .topbar { min-height:64px; }
            .nav { gap:12px; }
            .main { padding-top:18px; }
            .grid { grid-template-columns:repeat(auto-fit,minmax(240px,1fr)); }
        }
        @media(max-width:600px) {
            .shell { width:calc(100% - 26px); }
            .topbar { align-items:flex-start; flex-direction:column; gap:12px; padding:13px 0; }
            .brand { max-width:100%; align-items:flex-start; }
            .brand > span:last-child { min-width:0; }
            .brand small { line-height:1.35; }
            .nav { width:100%; gap:10px 14px; font-size:12px; }
            .main { padding-top:15px; padding-bottom:88px; }
            .page-head { align-items:flex-start; flex-direction:column; gap:10px; }
            .card { padding:17px; border-radius:15px; }
            .listing-meta { align-items:flex-start; flex-wrap:wrap; }
            .offer-row { align-items:flex-start; }
            .offer-row > :first-child { min-width:0; overflow-wrap:anywhere; }
            .actions { width:100%; }
            .actions form, .actions .button { flex:1; }
            .actions .button { width:100%; }
            .form-card { margin:8px auto; }
            .form-card h1 { font-size:28px; }
            .mobile-nav { position:fixed; z-index:20; right:0; bottom:0; left:0; display:flex; justify-content:space-around; padding:9px 5px calc(9px + env(safe-area-inset-bottom)); border-top:1px solid var(--line); background:#fff; box-shadow:0 -4px 18px rgba(20,50,35,.08); }
            .mobile-nav a { display:grid; justify-items:center; gap:3px; color:var(--green); font-size:11px; font-weight:700; }
            .mobile-nav span:first-child { font-size:19px; line-height:1; }
        }
        @media(max-width:380px) {
            .shell { width:calc(100% - 20px); }
            .nav { gap:9px 11px; }
            .button { padding:0 12px; font-size:14px; }
            .actions { flex-direction:column; }
            .mobile-nav a { font-size:10px; }
        }
    </style>
    @stack('styles')
</head>
<body>
    <header class="shell topbar">
        <a class="brand" href="{{ route('home') }}">
            <span class="brand-mark">B</span>
            <span>Bihar Local Live Mandi<small>डिजिटल मंडी • स्मार्ट बाज़ार • समृद्ध बिहार</small></span>
        </a>
        <nav class="nav" aria-label="Main navigation">
            <a href="{{ route('home') }}">होम</a>
            <a href="{{ route('market') }}">फसल बाज़ार</a>
            @auth
                @if (auth()->user()->role === 'admin')
                    <a href="{{ route('admin.dashboard') }}">Admin Panel</a>
                @else
                    <a href="{{ route('dashboard') }}">डैशबोर्ड</a>
                @endif
                <form method="post" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit">लॉगआउट</button>
                </form>
            @else
                <a href="{{ route('login') }}">लॉगिन</a>
                <a href="{{ route('register') }}">खाता बनाएँ</a>
            @endauth
        </nav>
    </header>

    <main class="shell main">
        @if (session('status'))
            <div class="notice" role="status">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="errors" role="alert">
                <strong>Please check the form:</strong>
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        @yield('content')
    </main>

    <footer class="shell">Bihar Local Live Mandi · किसानों और खरीदारों का स्थानीय बाज़ार</footer>
    @auth
        <nav class="mobile-nav" aria-label="मोबाइल नेविगेशन">
            <a href="{{ route('home') }}"><span>⌂</span><span>होम</span></a>
            <a href="{{ route('market') }}"><span>⌕</span><span>खोजें</span></a>
            @if (auth()->user()->role === 'admin')
                <a href="{{ route('admin.dashboard') }}"><span>⚙</span><span>Admin</span></a>
            @elseif (in_array(auth()->user()->role, ['farmer', 'agent'], true))
                <a href="{{ route('listings.create') }}"><span>＋</span><span>फसल बेचें</span></a>
                <a href="{{ route('dashboard') }}"><span>▣</span><span>मेरा सामान</span></a>
            @else
                <a href="{{ route('dashboard') }}"><span>☷</span><span>मेरे ऑफर</span></a>
            @endif
        </nav>
    @endauth
    <script>
        document.querySelectorAll('[data-password-toggle]').forEach((toggle) => {
            const input = document.getElementById(toggle.getAttribute('aria-controls'));
            if (!input) return;

            toggle.addEventListener('click', () => {
                const visible = input.type === 'password';
                input.type = visible ? 'text' : 'password';
                toggle.textContent = visible ? 'छिपाएँ' : 'दिखाएँ';
                toggle.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
                toggle.setAttribute('aria-pressed', String(visible));
            });
        });
    </script>
    @stack('scripts')
</body>
</html>
