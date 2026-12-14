@extends('superadmin.layout')

@section('title', 'Dashboard')

@section('content')
<header class="sa-page-head">
    <div>
        <p class="sa-kicker">Plataforma</p>
        <h1>Dashboard</h1>
        <p class="sa-muted">Resumen de tenants e instituciones en LegalCloud.</p>
    </div>
    <a class="sa-btn sa-btn-primary" href="{{ route('superadmin.tenants.create') }}">Nuevo tenant</a>
</header>

<section class="sa-stats">
    <article><span>Tenants</span><strong>{{ $stats['tenants'] }}</strong></article>
    <article><span>Activos</span><strong>{{ $stats['active'] }}</strong></article>
    <article><span>Suspendidos</span><strong>{{ $stats['suspended'] }}</strong></article>
    <article><span>Usuarios</span><strong>{{ $stats['users'] }}</strong></article>
</section>

<section class="sa-card">
    <div class="sa-card-head">
        <h2>Tenants recientes</h2>
        <a href="{{ route('superadmin.tenants.index') }}">Ver todos</a>
    </div>
    <div class="sa-table-wrap">
        <table class="sa-table">
            <thead>
                <tr>
                    <th>Nombre</th>
                    <th>Slug</th>
                    <th>Estado</th>
                    <th>Plan</th>
                    <th>Creado</th>
                </tr>
            </thead>
            <tbody>
            @forelse ($recentTenants as $tenant)
                <tr>
                    <td><a href="{{ route('superadmin.tenants.show', $tenant) }}">{{ $tenant->name }}</a></td>
                    <td><code>{{ $tenant->slug }}</code></td>
                    <td><span class="sa-badge sa-badge-{{ $tenant->status }}">{{ $tenant->status }}</span></td>
                    <td><span class="sa-badge sa-badge-plan-{{ $tenant->plan ?: 'free' }}">{{ $tenant->planLabel() }}</span></td>
                    <td>{{ $tenant->created_at?->format('d/m/Y H:i') }}</td>
                </tr>
            @empty
                <tr><td colspan="5">Aún no hay tenants. Crea el primero.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
