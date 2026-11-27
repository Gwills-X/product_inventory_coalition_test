@extends('layouts.app')
@section('title', 'Login')

@section('content')

<div class="card" style="max-width: 380px; margin: 40px auto;">
    <h2>Login</h2>

    @if($errors->any())
        <div class="alert alert-danger">
            @foreach($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <form action="/login" method="POST">
        @csrf

        <div class="form-group" style="margin-bottom:12px;">
            <label for="email">Email</label>
            <input type="email" id="email" name="email" value="{{ old('email') }}" required>
        </div>

        <div class="form-group" style="margin-bottom:16px;">
            <label for="password">Password</label>
            <input type="password" id="password" name="password" required>
        </div>

        <button type="submit" class="btn btn-primary" style="width:100%;">Login</button>
    </form>

    <p style="margin-top:14px; font-size:13px; text-align:center;">
        Don't have an account? <a href="{{ route('register') }}">Register</a>
    </p>
</div>

@endsection
