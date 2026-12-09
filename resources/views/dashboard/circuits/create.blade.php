@extends('layouts.app')

@section('title', 'Nuevo circuito')

@section('content')
<x-breadcrumb :items="[
        ['label' => 'Circuitos', 'url' => route('circuits.index')],
        ['label' => 'Nuevo'],
    ]" />

<div class="page-head"><div><h1>Nuevo circuito</h1></div></div>

<div class="tc-card"><div class="tc-card__body">
    <form method="POST" action="{{ route('circuits.store') }}" enctype="multipart/form-data">
        @include('dashboard.circuits._form')
        <div class="mt-3 d-flex gap-2">
            <button class="btn btn-accent"><i class="fa-solid fa-check me-1"></i> Crear circuito</button>
            <a href="{{ route('circuits.index') }}" class="btn btn-soft">Cancelar</a>
        </div>
    </form>
</div></div>
@endsection
