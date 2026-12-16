@extends('layouts.app')

@section('title', 'Nueva liga')

@section('content')
<x-breadcrumb :items="[
        ['label' => 'Ligas', 'url' => route('leagues.index')],
        ['label' => 'Nueva'],
    ]" />

<div class="page-head"><div><h1>Nueva liga</h1></div></div>

<div class="tc-card"><div class="tc-card__body">
    <form method="POST" action="{{ route('leagues.store') }}" enctype="multipart/form-data">
        @include('dashboard.leagues._form')
        <div class="mt-3 d-flex gap-2">
            <button class="btn btn-accent"><i class="fa-solid fa-check me-1"></i> Crear liga</button>
            <a href="{{ route('leagues.index') }}" class="btn btn-soft">Cancelar</a>
        </div>
    </form>
</div></div>
@endsection
