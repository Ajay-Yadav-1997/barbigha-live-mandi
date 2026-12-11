<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#102f29">
    <title>@yield('title', 'Admin') | {{ config('app.name') }}</title>
    <style>
        :root { --ink:#17392f; --muted:#718078; --green:#246447; --green-dark:#153b2d; --lime:#e6efc8; --gold:#d8aa4d; --paper:#f5f6ef; --line:#e1e8df; --white:#fff; --red:#b34136; --shadow:0 12px 32px rgba(24,56,42,.065); }
        * { box-sizing:border-box; }
        body { margin:0; color:var(--ink); background:radial-gradient(ellipse at 70% 0%,rgba(226,237,204,.36),transparent 30%),var(--paper); font-family:Inter,ui-sans-serif,system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif; -webkit-font-smoothing:antialiased; }
        a { color:inherit; text-decoration:none; }
        button,input,select,textarea { font:inherit; }
        .admin-shell { min-height:100vh; display:grid; grid-template-columns:258px minmax(0,1fr); }
        .sidebar { position:sticky; top:0; height:100vh; display:flex; flex-direction:column; overflow-y:auto; padding:24px 16px; color:#e7f2eb; background:radial-gradient(circle at 15% 0%,#2b7453 0,transparent 39%),linear-gradient(180deg,#153b2d,#102d24); box-shadow:8px 0 30px rgba(16,45,36,.08); }
        .admin-brand { display:flex; align-items:center; gap:11px; margin:0 6px 30px; font-size:15px; font-weight:850; letter-spacing:-.03em; }
        .brand-mark { width:42px; height:42px; display:grid; place-items:center; border:1px solid rgba(255,255,255,.28); border-radius:14px; color:var(--green-dark); background:linear-gradient(145deg,#eff5dc,var(--lime)); box-shadow:0 6px 16px rgba(0,0,0,.12); font-size:20px; }
        .admin-brand small { display:block; margin-top:3px; color:#a9c5b5; font-size:10px; font-weight:650; letter-spacing:.08em; }
        .nav-label { margin:0 10px 9px; color:#89a899; font-size:10px; font-weight:800; letter-spacing:.14em; text-transform:uppercase; }
        .admin-nav { display:grid; gap:5px; }
        .admin-nav a { display:flex; align-items:center; gap:11px; min-height:44px; padding:0 12px; border:1px solid transparent; border-radius:12px; color:#c0d3c8; font-size:13px; font-weight:680; transition:background .18s,color .18s,transform .18s; }
        .admin-nav a:hover,.admin-nav a.active { color:#fff; background:rgba(255,255,255,.11); border-color:rgba(255,255,255,.09); }
        .admin-nav a.active { box-shadow:inset 3px 0 0 var(--gold); }
        .nav-icon { width:20px; text-align:center; font-size:16px; }
        .sidebar-bottom { margin-top:auto; padding:15px 8px 0; border-top:1px solid rgba(255,255,255,.12); }
        .admin-user { overflow:hidden; color:#fff; font-size:13px; font-weight:750; text-overflow:ellipsis; white-space:nowrap; }
        .admin-user small { display:block; margin-top:3px; color:#9bb7a7; font-size:11px; font-weight:500; }
        .sidebar-bottom form { margin-top:13px; }
        .logout-button { width:100%; min-height:38px; border:1px solid rgba(255,255,255,.16); border-radius:10px; color:#d5e5dc; background:transparent; text-align:left; padding:0 11px; cursor:pointer; }
        .logout-button:hover { background:rgba(255,255,255,.08); }
        .admin-main { min-width:0; padding:34px clamp(18px,4vw,52px) 50px; }
        .topbar { display:flex; align-items:center; justify-content:space-between; gap:18px; margin-bottom:28px; padding-bottom:21px; border-bottom:1px solid rgba(216,225,216,.9); }
        .eyebrow { color:var(--green); font-size:10px; font-weight:850; letter-spacing:.15em; text-transform:uppercase; }
        .topbar h1 { margin:6px 0 0; color:var(--green-dark); font-size:clamp(27px,3.2vw,38px); letter-spacing:-.055em; }
        .topbar-link { padding:10px 14px; border:1px solid #dce7d7; border-radius:11px; color:var(--green); background:#fff; font-size:12px; font-weight:750; white-space:nowrap; box-shadow:0 4px 12px rgba(24,56,42,.04); transition:transform .18s,box-shadow .18s; }
        .topbar-link:hover { transform:translateY(-1px); box-shadow:0 8px 18px rgba(24,56,42,.09); }
        .page-description { margin:-14px 0 23px; color:var(--muted); font-size:14px; line-height:1.65; }
        .notice { margin:0 0 18px; padding:14px 16px; border:1px solid #d5e8d8; border-radius:14px; color:#245d3c; background:#edf7ef; font-size:13px; }
        .errors { margin:0 0 18px; padding:14px 17px; border:1px solid #f0d7d2; border-radius:14px; color:#8d3028; background:#fff1ee; font-size:13px; }
        .errors ul { margin:7px 0 0; padding-left:19px; }
        .stat-grid { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:14px; margin-bottom:23px; }
        .stat-card { min-height:132px; padding:19px; border:1px solid var(--line); border-radius:19px; background:linear-gradient(155deg,#fff,#fbfcf8); box-shadow:0 7px 22px rgba(20,54,39,.045); transition:transform .2s,border-color .2s,box-shadow .2s; }
        a.stat-card:hover { transform:translateY(-3px); border-color:#c8d9bf; box-shadow:0 14px 28px rgba(20,54,39,.095); }
        .stat-top { display:flex; align-items:center; justify-content:space-between; gap:9px; color:var(--muted); font-size:12px; font-weight:680; }
        .stat-icon { width:35px; height:35px; display:grid; place-items:center; border-radius:11px; color:var(--green); background:#eaf4eb; font-size:16px; }
        .stat-value { display:block; margin-top:12px; font-size:29px; font-weight:850; letter-spacing:-.06em; }
        .stat-foot { margin-top:3px; color:var(--muted); font-size:11px; }
        .panel-card { min-width:0; padding:21px; border:1px solid var(--line); border-radius:19px; background:rgba(255,255,255,.96); box-shadow:var(--shadow); }
        .panel-head { display:flex; align-items:flex-start; justify-content:space-between; gap:14px; margin-bottom:15px; }
        .panel-head h2 { margin:0; font-size:17px; letter-spacing:-.035em; }
        .panel-head p { margin:5px 0 0; color:var(--muted); font-size:12px; }
        .panel-link { color:var(--green); font-size:12px; font-weight:800; white-space:nowrap; }
        .content-grid { display:grid; grid-template-columns:minmax(0,1.5fr) minmax(270px,.8fr); gap:15px; }
        .table-wrap { width:100%; overflow-x:auto; }
        .data-table { width:100%; border-collapse:collapse; text-align:left; font-size:12px; }
        .data-table th { padding:11px; color:#6f7f76; background:#f2f6ef; font-size:10px; font-weight:850; letter-spacing:.08em; text-transform:uppercase; white-space:nowrap; }
        .data-table td { padding:13px 11px; border-top:1px solid #edf1ee; vertical-align:middle; }
        .data-table tbody tr:nth-child(even) td { background:#fcfdfb; }
        .data-table tbody tr:hover td { background:#f2f7ed; }
        .primary-cell { display:block; color:var(--ink); font-weight:750; }
        .secondary-cell { display:block; margin-top:3px; color:var(--muted); font-size:11px; }
        .pill { display:inline-flex; align-items:center; padding:5px 9px; border-radius:999px; color:#42654c; background:#edf5ed; font-size:10px; font-weight:800; white-space:nowrap; }
        .pill.warn { color:#865d20; background:#fff5df; }
        .pill.danger { color:#983a32; background:#fff0ed; }
        .pill.neutral { color:#53645c; background:#eef1ef; }
        .small-note { color:var(--muted); font-size:12px; line-height:1.55; }
        .activity-list { display:grid; }
        .activity-item { display:flex; gap:11px; padding:12px 0; border-top:1px solid #edf1ee; }
        .activity-dot { width:9px; height:9px; flex:none; margin-top:5px; border-radius:50%; background:#7ab88a; box-shadow:0 0 0 4px #eff7f0; }
        .activity-copy { min-width:0; color:var(--ink); font-size:12px; font-weight:730; }
        .activity-copy small { display:block; margin-top:4px; color:var(--muted); font-size:11px; font-weight:500; }
        .filters { display:flex; flex-wrap:wrap; align-items:end; gap:11px; margin-bottom:17px; padding:17px; border:1px solid var(--line); border-radius:16px; background:#fff; box-shadow:0 6px 20px rgba(20,54,39,.035); }
        .field { display:grid; flex:1 1 155px; gap:5px; min-width:130px; }
        .field label { color:#53635b; font-size:11px; font-weight:800; }
        .field input,.field select { width:100%; height:40px; padding:0 11px; border:1px solid #dce5df; border-radius:9px; color:var(--ink); background:#fff; font-size:12px; }
        .field input:focus,.field select:focus { outline:2px solid #cfe7d2; border-color:#70a87e; }
        .button { display:inline-flex; min-height:39px; align-items:center; justify-content:center; padding:0 14px; border:1px solid transparent; border-radius:10px; color:#fff; background:linear-gradient(135deg,#2c7952,var(--green)); font-size:11px; font-weight:800; cursor:pointer; box-shadow:0 5px 13px rgba(29,91,59,.14); transition:transform .18s,box-shadow .18s; }
        .button:hover { transform:translateY(-1px); box-shadow:0 8px 17px rgba(29,91,59,.2); }
        .button.secondary { border-color:#dbe7d5; color:var(--green); background:#eef4e8; box-shadow:none; }
        .button.danger { border-color:#f0d7d1; color:#973c34; background:#fff0ed; box-shadow:none; }
        .button.small { min-height:32px; padding:0 10px; }
        .action-form { display:inline-flex; align-items:center; gap:7px; margin:0; }
        .action-note { width:145px; min-height:34px; padding:6px 8px; border:1px solid #dce5df; border-radius:8px; font-size:11px; }
        .empty-state { padding:28px 15px; color:var(--muted); text-align:center; font-size:13px; }
        .pagination { display:flex; justify-content:center; margin-top:16px; }
        .money { color:var(--green); font-weight:800; white-space:nowrap; }
        .footnote { margin:12px 0 0; color:var(--muted); font-size:11px; line-height:1.5; }
        input:focus,select:focus,textarea:focus { outline:none; border-color:#6b9b73; box-shadow:0 0 0 4px rgba(107,155,115,.14); }
        :focus-visible { outline:3px solid rgba(216,170,77,.65); outline-offset:3px; }
        @media(prefers-reduced-motion:reduce) { *,*::before,*::after { scroll-behavior:auto !important; transition-duration:.01ms !important; animation-duration:.01ms !important; } }
        @media(max-width:1050px) { .stat-grid { grid-template-columns:repeat(2,minmax(0,1fr)); } .content-grid { grid-template-columns:1fr; } }
        @media(max-width:760px) {
            .admin-shell { grid-template-columns:1fr; }
            .sidebar { position:relative; height:auto; padding:14px; }
            .admin-brand { margin:0 4px 13px; }
            .nav-label { display:none; }
            .admin-nav { display:flex; overflow-x:auto; gap:6px; padding-bottom:2px; }
            .admin-nav a { flex:none; min-height:38px; padding:0 10px; font-size:11px; }
            .nav-icon { width:auto; }
            .sidebar-bottom { display:flex; align-items:center; justify-content:space-between; gap:10px; margin-top:11px; padding:10px 4px 0; }
            .sidebar-bottom form { margin:0; }
            .logout-button { width:auto; min-width:95px; }
            .admin-main { padding:22px 15px 38px; }
            .topbar { align-items:flex-start; }
            .topbar-link { margin-top:4px; }
        }
        @media(max-width:480px) {
            .stat-grid { gap:9px; }
            .stat-card { min-height:116px; padding:13px; }
            .stat-value { font-size:25px; }
            .stat-top { font-size:10px; }
            .admin-main { padding-right:11px; padding-left:11px; }
            .panel-card { padding:14px; }
            .filters .button { flex:1; }
            .action-form { flex-wrap:wrap; }
            .action-note { width:100%; }
        }
    </style>
</head>
<body>
    <div class="admin-shell">
        <aside class="sidebar">
            <a class="admin-brand" href="{{ route('admin.dashboard') }}">
                <span class="brand-mark">B</span>
                <span>Bihar Local Live Mandi<small>ADMIN CONTROL CENTER</small></span>
            </a>
            <p class="nav-label">Workspace</p>
            <nav class="admin-nav" aria-label="Admin navigation">
                <a class="{{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}"><span class="nav-icon">⌂</span>Overview</a>
                <a class="{{ request()->routeIs('admin.users.*') ? 'active' : '' }}" href="{{ route('admin.users.index') }}"><span class="nav-icon">♙</span>Users</a>
                <a class="{{ request()->routeIs('admin.delivery-partners.*') ? 'active' : '' }}" href="{{ route('admin.delivery-partners.index') }}"><span class="nav-icon">↗</span>Drivers</a>
                <a class="{{ request()->routeIs('admin.listings.*') ? 'active' : '' }}" href="{{ route('admin.listings.index') }}"><span class="nav-icon">▤</span>Listings</a>
                <a class="{{ request()->routeIs('admin.offers.*') ? 'active' : '' }}" href="{{ route('admin.offers.index') }}"><span class="nav-icon">⇄</span>Offers</a>
                <a class="{{ request()->routeIs('admin.transactions.*') ? 'active' : '' }}" href="{{ route('admin.transactions.index') }}"><span class="nav-icon">▣</span>Transactions</a>
                <a class="{{ request()->routeIs('admin.reports.*') ? 'active' : '' }}" href="{{ route('admin.reports.revenue') }}"><span class="nav-icon">▥</span>Revenue reports</a>
                <a class="{{ request()->routeIs('admin.commissions.*') ? 'active' : '' }}" href="{{ route('admin.commissions.index') }}"><span class="nav-icon">₹</span>Commissions</a>
                <a class="{{ request()->routeIs('admin.subscriptions.*') ? 'active' : '' }}" href="{{ route('admin.subscriptions.index') }}"><span class="nav-icon">★</span>Subscriptions</a>
                <a class="{{ request()->routeIs('admin.payments.*') ? 'active' : '' }}" href="{{ route('admin.payments.index') }}"><span class="nav-icon">↗</span>Payments</a>
                <a class="{{ request()->routeIs('admin.refunds.*') ? 'active' : '' }}" href="{{ route('admin.refunds.index') }}"><span class="nav-icon">↩</span>Refunds</a>
                <a class="{{ request()->routeIs('admin.activity.*') ? 'active' : '' }}" href="{{ route('admin.activity.index') }}"><span class="nav-icon">◷</span>Admin activity</a>
            </nav>
            <div class="sidebar-bottom">
                <div class="admin-user">{{ auth()->user()->name }}<small>Administrator</small></div>
                <form method="post" action="{{ route('logout') }}">
                    @csrf
                    <button class="logout-button" type="submit">Sign out</button>
                </form>
            </div>
        </aside>
        <div class="admin-main">
            <header class="topbar">
                <div>
                    <span class="eyebrow">Bihar Local Live Mandi · Operations</span>
                    <h1>@yield('heading', 'Admin overview')</h1>
                </div>
                <a class="topbar-link" href="{{ route('home') }}">View marketplace ↗</a>
            </header>
            @if (session('status'))
                <div class="notice" role="status">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
                <div class="errors" role="alert">
                    <strong>Please check the form:</strong>
                    <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif
            @yield('content')
        </div>
    </div>
</body>
</html>
