@extends('superadmin.layout')

@section('title', $organization->name)

@section('content')
<header class="sa-page-head">
    <div>
        <p class="sa-kicker">Tenant</p>
        <h1>{{ $organization->name }}</h1>
        <p class="sa-muted"><code>{{ $organization->slug }}</code> · <span class="sa-badge sa-badge-{{ $organization->status }}">{{ $organization->status }}</span> · <span class="sa-badge sa-badge-plan-{{ $organization->plan ?: 'free' }}">{{ $organization->planLabel() }}</span></p>
    </div>
    <div class="sa-actions">
        @if ($organization->status === 'active')
            <form method="post" action="{{ route('superadmin.tenants.suspend', $organization) }}" onsubmit="return confirm('¿Suspender este tenant?')">
                @csrf
                <button class="sa-btn sa-btn-danger" type="submit">Suspender</button>
            </form>
        @else
            <form method="post" action="{{ route('superadmin.tenants.activate', $organization) }}">
                @csrf
                <button class="sa-btn sa-btn-primary" type="submit">Reactivar</button>
            </form>
        @endif
    </div>
</header>

<form class="sa-card sa-form" method="post" action="{{ route('superadmin.tenants.plan', $organization) }}">
    @csrf
    <div class="sa-card-head"><h2>Plan</h2></div>
    <p class="sa-muted">Free guarda expedientes y documentos (3 cuentas, 1 GB). Pro y Enterprise añaden OCR, búsqueda, asistente y auditoría.</p>
    <label>
        Plan del tenant
        <select name="plan" required>
            <option value="free" @selected(old('plan', $organization->plan ?: 'free') === 'free')>Free</option>
            <option value="pro" @selected(old('plan', $organization->plan) === 'pro')>Pro</option>
            <option value="enterprise" @selected(old('plan', $organization->plan) === 'enterprise')>Enterprise</option>
        </select>
    </label>
    <button class="sa-btn sa-btn-primary" type="submit">Guardar plan</button>
</form>

<section class="sa-stats">
    <article><span>Usuarios</span><strong>{{ $organization->users_count }}</strong></article>
    <article><span>Expedientes</span><strong>{{ $organization->cases_count }}</strong></article>
    <article><span>Documentos</span><strong>{{ $organization->documents_count }}</strong></article>
</section>

<section class="sa-grid-2">
    <div class="sa-card">
        <div class="sa-card-head"><h2>Usuarios del tenant</h2></div>
        <div class="sa-table-wrap">
            <table class="sa-table">
                <thead>
                    <tr>
                        <th>Nombre</th>
                        <th>Correo</th>
                        <th>Rol</th>
                        <th>Estado</th>
                    </tr>
                </thead>
                <tbody>
                @foreach ($users as $user)
                    <tr>
                        <td>{{ $user->name }}</td>
                        <td>{{ $user->email }}</td>
                        <td>{{ $user->role }}</td>
                        <td>{{ $user->status }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <form class="sa-card sa-form" method="post" action="{{ route('superadmin.tenants.admins.store', $organization) }}">
        @csrf
        <div class="sa-card-head"><h2>Añadir administrador</h2></div>
        @if ($errors->any())
            <div class="sa-error">{{ $errors->first() }}</div>
        @endif
        <label>
            Nombre
            <input type="text" name="name" value="{{ old('name') }}" required>
        </label>
        <label>
            Correo
            <input type="email" name="email" value="{{ old('email') }}" required>
        </label>
        <label>
            Contraseña
            <input type="password" name="password" required minlength="12">
        </label>
        <label>
            Confirmar contraseña
            <input type="password" name="password_confirmation" required minlength="12">
        </label>
        <button class="sa-btn sa-btn-primary" type="submit">Crear administrador</button>
    </form>
</section>
@endsection
