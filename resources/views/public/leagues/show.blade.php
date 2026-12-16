@extends('layouts.public')

@section('title', $league->name)

@section('content')
<div class="pp">
    <div class="pp-head">
        <div class="pp-head__inner">
            @if($league->coverImageUrl())
            <div class="pp-circuit__cover"><img src="{{ $league->coverImageUrl() }}" alt="{{ $league->name }}"></div>
            @endif
            @if($league->region)<div class="pp-circuit__eyebrow">{{ $league->region }}</div>@endif
            <h1>{{ $league->name }}</h1>
            @if($league->description)<p>{{ $league->description }}</p>@endif
        </div>
    </div>
    <div class="pp-body">
        <div class="pp-empty">
            El calendario, los equipos y la tabla de posiciones aparecerán aquí conforme avance la liga.
        </div>
    </div>
</div>
@endsection
