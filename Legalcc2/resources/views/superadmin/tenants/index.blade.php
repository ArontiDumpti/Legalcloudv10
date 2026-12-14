@extends('superadmin.layout')

@section('title', 'Tenants')

@section('content')
<header class="sa-page-head">
    <div>
        <p class="sa-kicker">Gestión</p>
        <h1>Tenants</h1>
        <p class="sa-muted">Organizaciones e instituciones aisladas por organization_id.</p>
    </div>
    <a class="sa-btn sa-btn-primary" href="{{ route('superadmin.tenants.create') }}">Nuevo tenant</a>
</header>

<section class="sa-card">
    <div class="sa-table-wrap">
        <table class="sa-table">
            <thead>
                <tr>
                    <th>Nombre</th>
                    <th>Slug</th>
                    <th>Usuarios</th>
                    <th>Estado</th>
                    <th>Plan</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            @forelse ($tenants as $tenant)
                <tr>
                    <td>{{ $tenant->name }}</td>
                    <td><code>{{ $tenant->slug }}</code></td>
                    <td>{{ $tenant->users_count }}</td>
                    <td><span class="sa-badge sa-badge-{{ $tenant->status }}">{{ $tenant->status }}</span></td>
                    <td><span class="sa-badge sa-badge-plan-{{ $tenant->plan ?: 'free' }}">{{ $tenant->planLabel() }}</span></td>
                    <td><a class="sa-btn sa-btn-quiet" href="{{ route('superadmin.tenants.show', $tenant) }}">Abrir</a></td>
                </tr>
            @empty
                <tr><td colspan="6">No hay tenants todavía.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($tenants->hasPages())
        <div class="sa-pagination sa-actions">
            @if ($tenants->onFirstPage())
                <span class="sa-btn sa-btn-quiet" aria-disabled="true">Anterior</span>
            @else
                <a class="sa-btn sa-btn-quiet" href="{{ $tenants->previousPageUrl() }}">Anterior</a>
            @endif
            @if ($tenants->hasMorePages())
                <a class="sa-btn sa-btn-quiet" href="{{ $tenants->nextPageUrl() }}">Siguiente</a>
            @else
                <span class="sa-btn sa-btn-quiet" aria-disabled="true">Siguiente</span>
            @endif
        </div>
    @endif
</section>
@endsection
