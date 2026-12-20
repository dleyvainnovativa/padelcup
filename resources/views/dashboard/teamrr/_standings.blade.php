{{-- Team round-robin standings table. $rows = array from TeamLeaderboardService;
     $showRegion (bool, default true). --}}
@php $showRegion = $showRegion ?? true; @endphp
@if(empty($rows))
<div style="color:var(--text-muted);font-size:14px;">Aún no hay resultados confirmados.</div>
@else
<div class="table-responsive">
    <table class="table align-middle mb-0" style="font-size:14px;">
        <thead>
            <tr>
                <th>#</th>
                <th>Equipo</th>
                <th class="text-center" title="Partidos jugados">PJ</th>
                <th class="text-center" title="Partidos ganados">PG</th>
                <!-- <th class="text-center" title="Sets ganados-perdidos">Sets</th>
        <th class="text-center" title="Diferencia de sets">Dif S</th>
        <th class="text-center" title="Juegos ganados-perdidos">Juegos</th>
        <th class="text-center" title="Diferencia de juegos">Dif J</th> -->
                <th class="text-end">Pts</th>
            </tr>
        </thead>
        <tbody>
            @foreach($rows as $i => $row)
            @php $ds = $row['sets_diff']; $dj = $row['games_diff']; @endphp
            <tr>
                <td style="color:var(--text-faint);">{{ $i + 1 }}</td>
                <td>
                    <strong>{{ $row['team']->name }}</strong>
                    @if($showRegion && $row['team']->region)<span class="page-sub">· {{ $row['team']->region }}</span>@endif
                </td>
                <td class="text-center">{{ $row['played'] }}</td>
                <td class="text-center">{{ $row['wins'] }}</td>
                <!-- <td class="text-center">{{ $row['sets_for'] }}-{{ $row['sets_against'] }}</td>
                <td class="text-center">{{ ($ds > 0 ? '+' : '') . $ds }}</td>
                <td class="text-center">{{ $row['games_for'] }}-{{ $row['games_against'] }}</td>
                <td class="text-center">{{ ($dj > 0 ? '+' : '') . $dj }}</td> -->
                <td class="text-end"><strong>{{ $row['points'] }}</strong></td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endif