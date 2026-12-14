@extends('superadmin.layout')

@section('title', 'Iniciar sesión')
@section('body_class', 'sa-login-body')
@section('shell')
<div class="sa-login">
    <form class="sa-card sa-login-card" method="post" action="{{ route('superadmin.login.submit') }}">
        @csrf
        <div class="sa-login-brand">
            <span class="sa-brand-mark">lc</span>
            <div>
                <strong>LegalCloud</strong>
                <p>Acceso de plataforma</p>
            </div>
        </div>
        <h1>Super Admin</h1>
        <p class="sa-muted">Gestiona tenants e instituciones sin usar la consola.</p>

        @if ($errors->any())
            <div class="sa-error">{{ $errors->first() }}</div>
        @endif

        <label>
            Correo
            <input type="email" name="email" value="{{ old('email') }}" required autofocus>
        </label>
        <label>
            Contraseña
            <input type="password" name="password" required minlength="12">
        </label>
        <label class="sa-check">
            <input type="checkbox" name="remember" value="1">
            Recordarme en este navegador
        </label>
        <button class="sa-btn sa-btn-primary" type="submit">Entrar</button>
    </form>
</div>
@endsection
