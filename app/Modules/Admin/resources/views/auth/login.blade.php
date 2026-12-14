@extends('admin::auth.layout')

@section('title', 'Connexion admin')

@section('content')
    <form method="POST" action="{{ route('admin.login.submit') }}">
        @csrf
        <label for="email">Email</label>
        <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus>
        @error('email')<div class="error">{{ $message }}</div>@enderror

        <label for="password">Mot de passe</label>
        <input id="password" type="password" name="password" required>
        @error('password')<div class="error">{{ $message }}</div>@enderror

        <label><input type="checkbox" name="remember"> Se souvenir de moi</label>
        <button type="submit">Se connecter</button>
    </form>
    <p class="link"><a href="{{ route('admin.password.request') }}">Mot de passe oublié ?</a></p>
@endsection
