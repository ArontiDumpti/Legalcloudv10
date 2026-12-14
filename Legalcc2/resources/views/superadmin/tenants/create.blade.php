@extends('superadmin.layout')

@section('title', 'Nuevo tenant')

@section('content')
<header class="sa-page-head">
    <div>
        <p class="sa-kicker">Gestión</p>
        <h1>Nuevo tenant</h1>
        <p class="sa-muted">Crea la organización y su administrador inicial en un solo paso.</p>
    </div>
</header>

<form class="sa-card sa-form" method="post" action="{{ route('superadmin.tenants.store') }}">
    @csrf

    @if ($errors->any())
        <div class="sa-error">{{ $errors->first() }}</div>
    @endif

    <fieldset>
        <legend>Organización</legend>
        <label>
            Nombre del tenant
            <input type="text" name="organization" value="{{ old('organization') }}" required maxlength="180">
        </label>
        <label>
            Estado inicial
            <select name="status">
                <option value="active" @selected(old('status', 'active') === 'active')>Activo</option>
                <option value="suspended" @selected(old('status') === 'suspended')>Suspendido</option>
            </select>
        </label>
        <label>
            Plan
            <select name="plan" required>
                <option value="free" @selected(old('plan', 'free') === 'free')>Free (3 cuentas, 1 GB, sin OCR ni IA)</option>
                <option value="pro" @selected(old('plan') === 'pro')>Pro (hasta 10 cuentas · 100 GB)</option>
                <option value="enterprise" @selected(old('plan') === 'enterprise')>Enterprise (cuentas e almacenamiento ilimitados · personalización regional)</option>
            </select>
        </label>
    </fieldset>

    <fieldset>
        <legend>Administrador inicial</legend>
        <label>
            Nombre
            <input type="text" name="admin_name" value="{{ old('admin_name') }}" required maxlength="160">
        </label>
        <label>
            Correo
            <input type="email" name="admin_email" value="{{ old('admin_email') }}" required>
        </label>
        <label>
            Contraseña
            <input type="password" name="admin_password" required minlength="12">
        </label>
        <label>
            Confirmar contraseña
            <input type="password" name="admin_password_confirmation" required minlength="12">
        </label>
    </fieldset>

    <div class="sa-form-actions">
        <a class="sa-btn sa-btn-quiet" href="{{ route('superadmin.tenants.index') }}">Cancelar</a>
        <button class="sa-btn sa-btn-primary" type="submit">Crear tenant</button>
    </div>
</form>
@endsection
