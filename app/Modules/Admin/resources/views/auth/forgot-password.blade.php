@extends('admin::auth.layout')

@section('title', 'Mot de passe oublié')

@section('content')
    <p>Saisissez l'adresse de votre compte : vous recevrez un lien pour choisir un nouveau mot de passe.</p>
    <form method="POST" action="{{ route('admin.password.email') }}">
        @csrf
        <label for="email">Email</label>
        <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus>
        @error('email')<div class="error">{{ $message }}</div>@enderror
        <button type="submit">Envoyer le lien</button>
    </form>
    <p class="link"><a href="{{ route('admin.login') }}">Retour à la connexion</a></p>
@endsection
