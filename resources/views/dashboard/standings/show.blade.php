@extends('layouts.app')

@section('title', 'Posiciones · ' . $league->name)

@section('content')
<x-breadcrumb :items="[
        ['label' => 'Ligas', 'url' => route('leagues.index')],
        ['label' => $league->name, 'url' => route('leagues.show', $league)],
        ['label' => 'Posiciones'],
    ]" />

<div class="page-head"><div>
    <h1>Posiciones</h1>
    <div class="page-sub">{{ $league->name }} · 3 pts victoria, 1 empate, 0 derrota · desempate por duelos, sets y games.</div>
</div></div>

@if(collect($table)->every(fn($r) => $r['P'] === 0))
<div class="tc-card"><div class="tc-card__body" style="color:var(--text-muted);">
    Aún no hay resultados cargados. Captura resultados en los enfrentamientos de cada jornada.
</div></div>
@else
<div class="tc-card"><div class="tc-card__body" style="padding:0;">
    <table class="table mb-0 align-middle">
        <thead><tr>
            <th>#</th><th>Equipo</th>
            <th class="text-center" title="Jugados">PJ</th>
            <th class="text-center" title="Ganados">G</th>
            <th class="text-center" title="Empatados">E</th>
            <th class="text-center" title="Perdidos">P</th>
            <th class="text-center" title="Duelos ganados-perdidos">Duelos</th>
            <th class="text-center" title="Diferencia de sets">+/- Sets</th>
            <th class="text-center">Pts</th>
        </tr></thead>
        <tbody>
            @foreach($table as $r)
            <tr>
                <td>{{ $r['rank'] }}</td>
                <td><strong>{{ $r['name'] }}</strong>@if($r['region'])<span class="page-sub"> · {{ $r['region'] }}</span>@endif</td>
                <td class="text-center">{{ $r['P'] }}</td>
                <td class="text-center">{{ $r['W'] }}</td>
                <td class="text-center">{{ $r['D'] }}</td>
                <td class="text-center">{{ $r['L'] }}</td>
                <td class="text-center">{{ $r['dw'] }}-{{ $r['dl'] }}</td>
                <td class="text-center">{{ ($r['sf'] - $r['sa']) >= 0 ? '+' : '' }}{{ $r['sf'] - $r['sa'] }}</td>
                <td class="text-center"><strong>{{ $r['pts'] }}</strong></td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div></div>
@endif
@endsection
