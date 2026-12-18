@extends('layouts.public')

@section('title', 'Posiciones por equipos · ' . $tournament->name)

@section('content')
<div class="pp">
    <div class="pp-head"><div class="pp-head__inner">
        <div class="pp-circuit__eyebrow">{{ $tournament->name }}</div>
        <h1>Posiciones por equipos</h1>
        <p>Puntos por partido ganado según la ventana horaria.</p>
    </div></div>

    <div class="pp-body">
        <div class="tc-card" style="margin-bottom:1rem;"><div class="tc-card__body">
            <h2 class="h5 mb-3">General</h2>
            @if(empty($overall))
            <div style="color:var(--text-muted);">Aún no hay resultados confirmados.</div>
            @else
            <table class="table align-middle mb-0">
                <thead><tr><th>#</th><th>Equipo</th><th class="text-center">PJ</th><th class="text-center">PG</th><th class="text-end">Puntos</th></tr></thead>
                <tbody>
                    @foreach($overall as $i => $row)
                    <tr>
                        <td style="color:var(--text-faint);">{{ $i + 1 }}</td>
                        <td><strong>{{ $row['team']->name }}</strong></td>
                        <td class="text-center">{{ $row['played'] }}</td>
                        <td class="text-center">{{ $row['wins'] }}</td>
                        <td class="text-end"><strong>{{ $row['points'] }}</strong></td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
            @endif
        </div></div>

        @foreach($categories as $entry)
        @if(!empty($entry['rows']))
        <div class="tc-card" style="margin-bottom:1rem;"><div class="tc-card__body">
            <h2 class="h6 mb-3">{{ $entry['category']->name }}</h2>
            <table class="table align-middle mb-0">
                <thead><tr><th>#</th><th>Equipo</th><th class="text-center">PJ</th><th class="text-center">PG</th><th class="text-end">Puntos</th></tr></thead>
                <tbody>
                    @foreach($entry['rows'] as $i => $row)
                    <tr>
                        <td style="color:var(--text-faint);">{{ $i + 1 }}</td>
                        <td>{{ $row['team']->name }}</td>
                        <td class="text-center">{{ $row['played'] }}</td>
                        <td class="text-center">{{ $row['wins'] }}</td>
                        <td class="text-end"><strong>{{ $row['points'] }}</strong></td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div></div>
        @endif
        @endforeach
    </div>
</div>
@endsection
