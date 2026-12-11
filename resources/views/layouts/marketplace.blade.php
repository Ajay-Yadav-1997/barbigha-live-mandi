<!DOCTYPE html>
<html lang="hi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#153a2b">
    <title>@yield('title') | {{ config('app.name') }}</title>
    <style>
        :root { --ink:#17392f; --muted:#6b7b72; --green:#246447; --green-dark:#163f31; --lime:#e6efc8; --gold:#d8aa4d; --cream:#f5f6ef; --line:#e3e9df; --surface:#fff; --shadow:0 12px 34px rgba(24,56,42,.075); }
        * { box-sizing:border-box; }
        body { margin:0; background:radial-gradient(ellipse at 10% 0%,rgba(226,237,204,.42),transparent 34%),var(--cream); color:var(--ink); font-family:Inter,ui-sans-serif,system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif; -webkit-font-smoothing:antialiased; }
        a { color:inherit; text-decoration:none; }
        button,input,select,textarea { font:inherit; }
        .shell { width:min(1180px,calc(100% - 40px)); margin:0 auto; }
        .topbar { position:sticky; top:10px; z-index:40; min-height:72px; display:flex; align-items:center; justify-content:space-between; gap:20px; margin:12px auto 0; padding:10px 18px; border:1px solid rgba(220,229,216,.9); border-radius:20px; background:rgba(255,255,255,.92); box-shadow:0 8px 26px rgba(24,56,42,.08); backdrop-filter:blur(16px); }
        .brand { display:flex; align-items:center; gap:11px; font-weight:850; letter-spacing:-.035em; }
        .brand-mark { width:42px; height:42px; display:grid; place-items:center; border:1px solid #d5e4bd; border-radius:14px; color:var(--green-dark); background:linear-gradient(145deg,#eff5dc,var(--lime)); box-shadow:inset 0 1px 0 #fff; }
        .brand small { display:block; margin-top:3px; color:var(--muted); font-size:10px; font-weight:650; letter-spacing:.06em; }
        .nav { display:flex; align-items:center; flex-wrap:wrap; gap:5px; color:#4a5e52; font-size:13px; font-weight:700; }
        .nav a { padding:9px 11px; border-radius:10px; transition:background .18s,color .18s; }
        .nav a:hover,.nav a:focus-visible { color:var(--green); background:#eef4e6; }
        .nav form { margin:0; }
        .nav button { padding:8px 10px; border:0; border-radius:10px; background:none; color:inherit; font-weight:inherit; cursor:pointer; }
        .nav button:hover,.nav button:focus-visible { color:var(--green); background:#eef4e6; }
        .main { min-height:68vh; padding:32px 0 64px; }
        .page-head { display:flex; justify-content:space-between; align-items:end; gap:18px; margin:14px 0 25px; }
        h1 { margin:0; color:var(--green-dark); font-size:clamp(30px,4.2vw,44px); font-weight:850; letter-spacing:-.055em; line-height:1.08; }
        h2 { margin:0 0 14px; color:var(--green-dark); font-size:22px; letter-spacing:-.035em; }
        h3 { margin:0 0 8px; color:var(--green-dark); font-size:18px; letter-spacing:-.02em; }
        p { color:var(--muted); line-height:1.65; }
        .muted { color:var(--muted); }
        .small { font-size:13px; }
        .card { padding:24px; border:1px solid var(--line); border-radius:20px; background:var(--surface); box-shadow:var(--shadow); }
        .grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(245px,1fr)); gap:17px; }
        .stack { display:grid; gap:16px; }
        .button { display:inline-flex; min-height:44px; align-items:center; justify-content:center; padding:0 18px; border:1px solid transparent; border-radius:12px; background:linear-gradient(135deg,#2c7952,var(--green)); color:#fff; font-weight:750; cursor:pointer; box-shadow:0 5px 13px rgba(29,91,59,.16); transition:transform .18s,box-shadow .18s,background .18s; }
        .button:hover { transform:translateY(-1px); box-shadow:0 8px 18px rgba(29,91,59,.2); }
        .button.secondary { border-color:#dbe7d5; background:#eff4e8; color:var(--green-dark); box-shadow:none; }
        .button.secondary:hover { background:#e5eed9; }
        .button.danger { border-color:#f0d7d1; background:#fff0ec; color:#9c3326; box-shadow:none; }
        .button:focus-visible { outline:3px solid rgba(216,170,77,.55); outline-offset:3px; }
        .button:disabled { opacity:.6; cursor:not-allowed; transform:none; }
        .form-card { width:min(100%,620px); margin:18px auto; padding:clamp(24px,5vw,40px); border-radius:24px; }
        .field { display:grid; gap:7px; margin:17px 0; }
        .field label { color:#40584b; font-size:13px; font-weight:750; }
        .field input,.field select,.field textarea,.filters input { width:100%; min-height:45px; padding:11px 13px; border:1px solid #d6dfd3; border-radius:11px; background:#fff; color:var(--ink); transition:border-color .18s,box-shadow .18s; }
        .password-input { position:relative; }
        .password-input input { padding-right:78px; }
        .password-toggle { position:absolute; top:50%; right:7px; min-width:64px; min-height:34px; transform:translateY(-50%); border:0; border-radius:8px; background:#edf3e6; color:var(--green); font-size:12px; font-weight:750; cursor:pointer; }
        .password-toggle:focus-visible { outline:2px solid #bfdc9b; outline-offset:2px; }
        .field textarea { min-height:95px; resize:vertical; }
        .field input:focus,.field select:focus,.field textarea:focus,.filters input:focus { outline:none; border-color:#6b9b73; box-shadow:0 0 0 4px rgba(107,155,115,.15); }
        .errors { margin:15px 0; padding:14px 17px; border:1px solid #f0d7d1; border-radius:14px; background:#fff0ed; color:#8d2b21; font-size:13px; }
        .notice { margin:0 0 18px; padding:14px 17px; border:1px solid #dce8d1; border-radius:14px; background:#eef5e5; color:#29583a; font-size:14px; }
        .filters { display:flex; flex-wrap:wrap; gap:10px; align-items:end; }
        .filters .field { min-width:190px; flex:1; margin:0; }
        .listing-card { display:block; padding:18px; border:1px solid var(--line); border-radius:20px; background:linear-gradient(180deg,#fff,#fcfdf9); box-shadow:0 7px 22px rgba(24,56,42,.045); transition:transform .2s,border-color .2s,box-shadow .2s; }
        .listing-card:hover { transform:translateY(-4px); border-color:#aac49a; box-shadow:0 15px 30px rgba(24,56,42,.11); }
        .crop-photo { display:block; width:100%; aspect-ratio:4/3; margin:0 0 16px; border-radius:15px; object-fit:cover; background:#edf3e6; }
        .crop-photo-detail { max-height:460px; }
        .crop-photo-placeholder { display:grid; aspect-ratio:4/3; place-items:center; margin:0 0 16px; border-radius:15px; background:linear-gradient(145deg,#eff4e6,#e2ead7); color:var(--muted); font-size:13px; }
        .listing-location { margin:0; font-size:13px; color:var(--muted); }
        .listing-meta { display:flex; justify-content:space-between; gap:10px; margin-top:17px; padding-top:13px; border-top:1px solid #edf0e9; font-size:13px; }
        .price { color:var(--green); font-weight:800; }
        .status { display:inline-flex; align-items:center; padding:7px 11px; border:1px solid #e0e9d8; border-radius:999px; background:#eff4e9; color:#456b3a; font-size:11px; font-weight:800; text-transform:capitalize; }
        .empty { padding:30px; border:1px dashed #cbd6c7; border-radius:18px; color:var(--muted); background:rgba(255,255,255,.6); text-align:center; }
        .offer-row { display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:14px; padding:15px 0; border-top:1px solid #edf0e9; }
        .actions { display:flex; flex-wrap:wrap; gap:8px; }
        .actions form { margin:0; }
        footer { padding:24px 0 32px; border-top:1px solid var(--line); color:var(--muted); font-size:12px; }
        :focus-visible { outline:3px solid rgba(216,170,77,.65); outline-offset:3px; }
        @media(prefers-reduced-motion:reduce) { *,*::before,*::after { scroll-behavior:auto !important; transition-duration:.01ms !important; animation-duration:.01ms !important; } }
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
            .topbar { position:relative; top:auto; align-items:flex-start; flex-direction:column; gap:12px; padding:13px 15px; border-radius:16px; }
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
