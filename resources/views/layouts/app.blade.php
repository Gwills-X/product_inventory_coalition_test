<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Inventory System')</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: Arial, sans-serif;
            background: #f4f6f8;
            color: #333;
            font-size: 14px;
        }

        /* NAV */
        nav {
            background: #2c3e50;
            padding: 12px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        nav .brand {
            color: #fff;
            font-size: 16px;
            font-weight: bold;
            text-decoration: none;
        }
        nav .nav-links { display: flex; gap: 10px; align-items: center; }
        nav .nav-links span { color: #aaa; font-size: 13px; }
        nav .nav-links form button {
            background: #e74c3c;
            color: #fff;
            border: none;
            padding: 6px 14px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 13px;
        }
        nav .nav-links form button:hover { background: #c0392b; }

        /* WRAPPER */
        .container {
            max-width: 900px;
            margin: 30px auto;
            padding: 0 16px;
        }

        /* CARD */
        .card {
            background: #fff;
            border-radius: 6px;
            border: 1px solid #ddd;
            padding: 20px;
            margin-bottom: 20px;
        }
        .card h2 {
            font-size: 16px;
            margin-bottom: 16px;
            color: #2c3e50;
            border-bottom: 1px solid #eee;
            padding-bottom: 8px;
        }

        /* ALERTS */
        .alert {
            padding: 10px 14px;
            border-radius: 4px;
            margin-bottom: 16px;
            font-size: 13px;
        }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger  { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .alert-info    { background: #d1ecf1; color: #0c5460; border: 1px solid #bee5eb; }

        /* FORM */
        .form-row {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            align-items: flex-end;
        }
        .form-group {
            display: flex;
            flex-direction: column;
            gap: 4px;
            flex: 1;
            min-width: 140px;
        }
        .form-group label { font-size: 12px; color: #555; font-weight: bold; }
        .form-group input {
            padding: 8px 10px;
            border: 1px solid #ccc;
            border-radius: 4px;
            font-size: 14px;
            outline: none;
        }
        .form-group input:focus { border-color: #2c3e50; }
        .form-group .error-msg { color: #e74c3c; font-size: 11px; }

        .btn {
            padding: 8px 18px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 13px;
            font-weight: bold;
        }
        .btn-primary   { background: #2c3e50; color: #fff; }
        .btn-primary:hover { background: #1a252f; }
        .btn-warning   { background: #f39c12; color: #fff; }
        .btn-warning:hover { background: #d68910; }
        .btn-danger    { background: #e74c3c; color: #fff; }
        .btn-danger:hover { background: #c0392b; }
        .btn-sm { padding: 5px 10px; font-size: 12px; }

        /* SEARCH */
        .search-row {
            display: flex;
            gap: 8px;
            margin-bottom: 14px;
        }
        .search-row input {
            flex: 1;
            padding: 8px 10px;
            border: 1px solid #ccc;
            border-radius: 4px;
            font-size: 13px;
            outline: none;
        }
        .search-row input:focus { border-color: #2c3e50; }

        /* TABLE */
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        thead { background: #2c3e50; color: #fff; }
        thead th { padding: 10px 12px; text-align: left; }
        tbody tr { border-bottom: 1px solid #eee; }
        tbody tr:last-child { border-bottom: none; }
        tbody td { padding: 9px 12px; vertical-align: middle; }
        tbody tr:hover { background: #f9f9f9; }

        .total-row td { font-weight: bold; background: #f0f0f0; }
        .grand-total-row td { font-weight: bold; background: #2c3e50; color: #fff; }

        /* PAGINATION */
        .pagination-wrap { margin-top: 14px; display: flex; justify-content: flex-end; }
        .pagination-wrap .page-link {
            display: inline-block;
            padding: 5px 10px;
            border: 1px solid #ccc;
            border-radius: 3px;
            margin: 0 2px;
            text-decoration: none;
            color: #333;
            font-size: 12px;
        }
        .pagination-wrap .page-link:hover { background: #2c3e50; color: #fff; }
        .pagination-wrap .page-link.active { background: #2c3e50; color: #fff; border-color: #2c3e50; }

        /* SPINNER */
        #spinner { display: none; color: #888; font-size: 12px; margin-top: 6px; }

        /* Toast */
        #toast {
            position: fixed;
            bottom: 24px;
            right: 24px;
            background: #27ae60;
            color: #fff;
            padding: 10px 20px;
            border-radius: 4px;
            display: none;
            font-size: 13px;
            z-index: 999;
        }
        #toast.error { background: #e74c3c; }
    </style>
</head>
<body>

<nav>
    <a class="brand" href="{{ route('items.index') }}">📦 Inventory</a>
    @auth
    <div class="nav-links">
        <span>{{ Auth::user()->name }}</span>
        <form action="{{ route('logout') }}" method="POST">
            @csrf
            <button type="submit">Logout</button>
        </form>
    </div>
    @endauth
</nav>

<div class="container">
    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('fail'))
        <div class="alert alert-danger">{{ session('fail') }}</div>
    @endif

    @yield('content')
</div>

<div id="toast"></div>

@yield('scripts')
</body>
</html>
