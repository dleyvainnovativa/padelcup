@extends('layouts.public')

@section('title', 'Enlace no válido')

@section('content')
<div class="pp">
    <div class="pp-body">
        <div class="pp-empty">
            <h2 class="h5">Enlace no válido o expirado</h2>
            <p style="color:var(--text-muted);">
                El enlace de acceso del líder no es válido, fue regenerado, o el equipo/liga ya no está activo.
                Pide a la organización de la liga un enlace nuevo.
            </p>
        </div>
    </div>
</div>
@endsection
