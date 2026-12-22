{{-- Team round-robin standings — card rows (design "C"). $rows = array from
     TeamLeaderboardService; $showRegion (bool, default true). --}}
@php $showRegion = $showRegion ?? true; @endphp
@once
<style>
.trr-std{--sp:#1a7f55;--sn:#b4453f;display:flex;flex-direction:column;gap:10px}
[data-theme="dark"] .trr-std{--sp:#7fd1a3;--sn:#e5888a}
.trr-std__card{display:flex;align-items:center;gap:14px;background:var(--surface);border:1px solid var(--border);border-radius:14px;padding:13px 16px}
.trr-std__card--lead{border-color:var(--accent)}
.trr-std__rk{width:30px;height:30px;flex:none;border-radius:50%;display:grid;place-items:center;font-weight:800;font-size:14px;background:var(--bg-subtle);color:var(--text-muted)}
.trr-std__card--lead .trr-std__rk{background:var(--accent);color:var(--on-accent,#fff)}
.trr-std__nm{flex:1;min-width:0}
.trr-std__nm b{font-size:16px}
.trr-std__reg{color:var(--text-muted);font-size:12px}
.trr-std__stats{display:flex;gap:16px;color:var(--text-muted);font-size:12px;text-align:center}
.trr-std__stats b{display:block;color:var(--text);font-size:14px;font-weight:600}
.trr-std__pos{color:var(--sp)!important}.trr-std__neg{color:var(--sn)!important}
.trr-std__pt{flex:none;text-align:right;min-width:50px}
.trr-std__pt b{font-size:24px;font-weight:800;color:var(--accent);line-height:1}
.trr-std__pt span{display:block;font-size:11px;color:var(--text-muted);text-transform:uppercase;letter-spacing:.04em}
@media(max-width:600px){.trr-std__stats{gap:11px}.trr-std__stats .trr-hide-sm{display:none}}
</style>
@endonce
@if(empty($rows))
<div style="color:var(--text-muted);font-size:14px;">Aún no hay resultados confirmados.</div>
@else
<div class="trr-std">
    @foreach($rows as $i => $row)
    @php $ds = $row['sets_diff']; $dj = $row['games_diff']; @endphp
    <div class="trr-std__card {{ $i === 0 ? 'trr-std__card--lead' : '' }}">
        <div class="trr-std__rk">{{ $i + 1 }}</div>
        <div class="trr-std__nm">
            <b>{{ $row['team']->name }}</b>
            @if($showRegion && $row['team']->region)<div class="trr-std__reg">{{ $row['team']->region }}</div>@endif
        </div>
        <div class="trr-std__stats">
            <div>PJ<b>{{ $row['played'] }}</b></div>
            <div>PG<b>{{ $row['wins'] }}</b></div>
            <div class="trr-hide-sm">Sets<b>{{ $row['sets_for'] }}-{{ $row['sets_against'] }}</b></div>
            <div>Dif S<b class="{{ $ds > 0 ? 'trr-std__pos' : ($ds < 0 ? 'trr-std__neg' : '') }}">{{ ($ds > 0 ? '+' : '') . $ds }}</b></div>
            <div class="trr-hide-sm">Juegos<b>{{ $row['games_for'] }}-{{ $row['games_against'] }}</b></div>
            <div>Dif J<b class="{{ $dj > 0 ? 'trr-std__pos' : ($dj < 0 ? 'trr-std__neg' : '') }}">{{ ($dj > 0 ? '+' : '') . $dj }}</b></div>
        </div>
        <div class="trr-std__pt"><b>{{ $row['points'] }}</b><span>Pts</span></div>
    </div>
    @endforeach
</div>
@endif
