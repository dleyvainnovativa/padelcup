@extends('layouts.public')

@section('title', ($exited ?? false) ? 'Sesión cerrada' : 'Enlace no válido')

@section('content')
<div class="pp">
    <div class="pp-body">
        <div class="pp-empty">
            @if($exited ?? false)
            <h2 class="h5">Saliste del portal</h2>
            <p style="color:var(--text-muted);">Para volver a entrar, abre de nuevo tu enlace de acceso.</p>
            @else
            <h2 class="h5">Enlace no válido o expirado</h2>
            <p style="color:var(--text-muted);">
                El enlace de acceso del líder no es válido, fue regenerado, o el torneo ya no está en modo por equipos.
                Pide a la organización un enlace nuevo.
            </p>
            @endif
        </div>
    </div>
</div>
@endsection
