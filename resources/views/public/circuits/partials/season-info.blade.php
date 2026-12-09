@php
    /** @var \App\Models\RankingSystem $system */
    $rules = $system->rulesList();
    $partners = $system->partnersList();
    $calendar = $system->calendarList();
    $statusLabels = ['proximo' => 'Próximo', 'en_curso' => 'En curso', 'finalizado' => 'Finalizado'];
@endphp

@if($calendar)
<h2 class="pp-section-title"><i class="fa-solid fa-calendar-days"></i> Calendario</h2>
<div class="tc-card" style="margin-bottom:1.5rem;"><div class="tc-card__body" style="padding:0;">
    <table class="table mb-0 align-middle">
        <tbody>
            @foreach($calendar as $c)
            <tr>
                <td><strong>{{ $c['name'] ?? '' }}</strong></td>
                <td>{{ $c['date'] ?? '' }}</td>
                <td>@if(!empty($c['venue']))<i class="fa-solid fa-location-dot me-1"></i>{{ $c['venue'] }}@endif</td>
                <td>
                    @if(!empty($c['status']) && isset($statusLabels[$c['status']]))
                    <span class="pp-chip">{{ $statusLabels[$c['status']] }}</span>
                    @endif
                </td>
                <td class="text-end">
                    @if(!empty($c['url']))
                    <a href="{{ $c['url'] }}" target="_blank" rel="noopener" class="pp-btn pp-btn--ghost">Ver</a>
                    @endif
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div></div>
@endif

@if($rules)
<h2 class="pp-section-title"><i class="fa-solid fa-circle-info"></i> Reglas</h2>
<div class="tc-card" style="margin-bottom:1.5rem;"><div class="tc-card__body">
    @foreach($rules as $r)
    <div style="margin-bottom:1rem;">
        @if(!empty($r['title']))<h3 class="h6" style="margin-bottom:.25rem;">{{ $r['title'] }}</h3>@endif
        @if(!empty($r['body']))<div style="white-space:pre-line;color:var(--text-muted);">{{ $r['body'] }}</div>@endif
    </div>
    @endforeach
</div></div>
@endif

@if($partners)
<h2 class="pp-section-title"><i class="fa-solid fa-handshake-angle"></i> Partners</h2>
<div style="display:flex;flex-wrap:wrap;gap:1rem;margin-bottom:1.5rem;">
    @foreach($partners as $p)
    @php $logo = $system->logoUrl($p['logo_path'] ?? null); @endphp
    <div style="border:1px solid var(--border);border-radius:var(--radius);padding:.9rem 1.1rem;display:flex;gap:.75rem;align-items:center;min-width:180px;">
        @if($logo)
        <img src="{{ $logo }}" alt="{{ $p['name'] ?? '' }}" style="width:40px;height:40px;object-fit:contain;" loading="lazy">
        @endif
        <div>
            @if(!empty($p['url']))
            <a href="{{ $p['url'] }}" target="_blank" rel="noopener"><strong>{{ $p['name'] ?? '' }}</strong></a>
            @else
            <strong>{{ $p['name'] ?? '' }}</strong>
            @endif
            @if(!empty($p['tier']))<div style="font-size:.8rem;color:var(--text-faint);">{{ $p['tier'] }}</div>@endif
        </div>
    </div>
    @endforeach
</div>
@endif
