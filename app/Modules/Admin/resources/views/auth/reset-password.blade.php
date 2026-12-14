@extends('admin::auth.layout')

@section('title', 'Nouveau mot de passe')

@section('content')
    <form method="POST" action="{{ route('admin.password.update') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <label for="email">Email</label>
        <input id="email" type="email" name="email" value="{{ old('email', $email) }}" required autocomplete="username">
        @error('email')<div class="error">{{ $message }}</div>@enderror

        <label for="password">Nouveau mot de passe (12 caractères au moins)</label>
        <input id="password" type="password" name="password" required minlength="12" autocomplete="new-password" autofocus>
        @error('password')<div class="error">{{ $message }}</div>@enderror

        <label for="password_confirmation">Confirmez le mot de passe</label>
        <input id="password_confirmation" type="password" name="password_confirmation" required minlength="12" autocomplete="new-password">

        <button type="submit">Changer le mot de passe</button>
    </form>
    <p class="link"><a href="{{ route('admin.password.request') }}">Demander un nouveau lien</a></p>
@endsection
