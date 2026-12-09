@extends('layouts.app')

@section('title', 'Información pública · ' . $system->name)

@section('content')
<x-breadcrumb :items="[
        ['label' => 'Sistemas de ranking', 'url' => route('ranking-systems.index')],
        ['label' => $system->name, 'url' => route('ranking-systems.show', $system)],
        ['label' => 'Información pública'],
    ]" />

<div class="page-head">
    <div>
        <h1>Información pública</h1>
        <div class="page-sub">
            {{ $system->name }}@if($system->season_label) · Temporada {{ $system->season_label }}@endif
        </div>
    </div>
</div>

@include('dashboard.partials.flash')
@if($errors->any())
<div class="alert py-2 px-3 mb-3" style="font-size:13px;border-radius:var(--radius);background:var(--danger-soft);color:var(--danger-text);">
    @foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach
</div>
@endif

{{-- Rules + Calendar (one save) --}}
<form method="POST" action="{{ route('ranking-systems.info.update', $system) }}">
    @csrf
    @method('PUT')

    {{-- RULES --}}
    <div class="tc-card mb-3" x-data="{ items: @js($system->rulesList() ?: []) }">
        <div class="tc-card__body">
            <h2 class="h5 mb-1">Reglas</h2>
            <div class="page-sub mb-3">Secciones con título y contenido. Se muestran en la página pública de la temporada.</div>

            <template x-for="(it, i) in items" :key="i">
                <div class="mb-3" style="border:1px solid var(--border);border-radius:var(--radius);padding:.75rem;">
                    <div class="d-flex gap-2 align-items-start">
                        <div class="flex-grow-1">
                            <input type="text" class="form-control mb-2" placeholder="Título (ej. Elegibilidad)"
                                   :name="`rules[${i}][title]`" x-model="it.title">
                            <textarea class="form-control" rows="3" placeholder="Contenido"
                                      :name="`rules[${i}][body]`" x-model="it.body"></textarea>
                        </div>
                        <button type="button" class="btn btn-soft btn-sm text-danger" @click="items.splice(i,1)">
                            <i class="fa-solid fa-trash"></i>
                        </button>
                    </div>
                </div>
            </template>

            <button type="button" class="btn btn-soft btn-sm" @click="items.push({title:'',body:''})">
                <i class="fa-solid fa-plus me-1"></i> Agregar regla
            </button>
        </div>
    </div>

    {{-- CALENDAR --}}
    <div class="tc-card mb-3" x-data="{ items: @js($system->calendarList() ?: []) }">
        <div class="tc-card__body">
            <h2 class="h5 mb-1">Calendario</h2>
            <div class="page-sub mb-3">Lista manual de fechas. No requiere crear los torneos en el sistema.</div>

            <template x-for="(it, i) in items" :key="i">
                <div class="mb-3" style="border:1px solid var(--border);border-radius:var(--radius);padding:.75rem;">
                    <div class="row g-2">
                        <div class="col-md-4">
                            <input type="text" class="form-control" placeholder="Nombre (ej. Etapa 1)"
                                   :name="`calendar[${i}][name]`" x-model="it.name">
                        </div>
                        <div class="col-md-3">
                            <input type="text" class="form-control" placeholder="Fecha(s) (ej. 12–14 mar)"
                                   :name="`calendar[${i}][date]`" x-model="it.date">
                        </div>
                        <div class="col-md-3">
                            <input type="text" class="form-control" placeholder="Sede"
                                   :name="`calendar[${i}][venue]`" x-model="it.venue">
                        </div>
                        <div class="col-md-2">
                            <select class="form-select" :name="`calendar[${i}][status]`" x-model="it.status">
                                <option value="">—</option>
                                <option value="proximo">Próximo</option>
                                <option value="en_curso">En curso</option>
                                <option value="finalizado">Finalizado</option>
                            </select>
                        </div>
                        <div class="col-md-11">
                            <input type="text" class="form-control" placeholder="Enlace (opcional)"
                                   :name="`calendar[${i}][url]`" x-model="it.url">
                        </div>
                        <div class="col-md-1 d-flex align-items-start">
                            <button type="button" class="btn btn-soft btn-sm text-danger" @click="items.splice(i,1)">
                                <i class="fa-solid fa-trash"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </template>

            <button type="button" class="btn btn-soft btn-sm" @click="items.push({name:'',date:'',venue:'',status:'',url:''})">
                <i class="fa-solid fa-plus me-1"></i> Agregar fecha
            </button>
        </div>
    </div>

    <div class="mb-3 d-flex gap-2">
        <button class="btn btn-accent"><i class="fa-solid fa-floppy-disk me-1"></i> Guardar reglas y calendario</button>
        <a href="{{ route('ranking-systems.edit', $system) }}" class="btn btn-soft">Volver</a>
    </div>
</form>

{{-- PARTNERS (logos → added/removed one at a time) --}}
<div class="tc-card mb-3"><div class="tc-card__body">
    <h2 class="h5 mb-1">Partners</h2>
    <div class="page-sub mb-3">Patrocinadores y aliados de la temporada, con logo opcional.</div>

    @php $partners = $system->partnersList(); @endphp
    @if($partners)
    <div class="row g-2 mb-3">
        @foreach($partners as $i => $p)
        <div class="col-md-4">
            <div style="border:1px solid var(--border);border-radius:var(--radius);padding:.75rem;display:flex;gap:.75rem;align-items:center;">
                @if(!empty($p['logo_path']) && $system->logoUrl($p['logo_path']))
                <img src="{{ $system->logoUrl($p['logo_path']) }}" alt="{{ $p['name'] }}" style="width:48px;height:48px;object-fit:contain;">
                @else
                <span style="width:48px;height:48px;display:inline-flex;align-items:center;justify-content:center;color:var(--text-faint);"><i class="fa-solid fa-handshake-angle"></i></span>
                @endif
                <div class="flex-grow-1">
                    <strong>{{ $p['name'] }}</strong>
                    @if(!empty($p['tier']))<div class="page-sub">{{ $p['tier'] }}</div>@endif
                    @if(!empty($p['url']))<div class="page-sub" style="word-break:break-all;">{{ $p['url'] }}</div>@endif
                </div>
                <form method="POST" action="{{ route('ranking-systems.info.partners.delete', [$system, $i]) }}"
                      onsubmit="return confirm('¿Eliminar este partner?');">
                    @csrf @method('DELETE')
                    <button class="btn btn-soft btn-sm text-danger"><i class="fa-solid fa-trash"></i></button>
                </form>
            </div>
        </div>
        @endforeach
    </div>
    @endif

    <form method="POST" action="{{ route('ranking-systems.info.partners.add', $system) }}" enctype="multipart/form-data">
        @csrf
        <div class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label">Nombre</label>
                <input type="text" name="name" class="form-control" required placeholder="Padel Pro MX">
            </div>
            <div class="col-md-3">
                <label class="form-label">Nivel (opcional)</label>
                <input type="text" name="tier" class="form-control" placeholder="Patrocinador oficial">
            </div>
            <div class="col-md-3">
                <label class="form-label">Enlace (opcional)</label>
                <input type="text" name="url" class="form-control" placeholder="https://…">
            </div>
            <div class="col-md-2">
                <label class="form-label">Logo (opcional)</label>
                <input type="file" name="logo" class="form-control" accept="image/*">
            </div>
            <div class="col-md-1">
                <button class="btn btn-accent w-100"><i class="fa-solid fa-plus"></i></button>
            </div>
        </div>
    </form>
</div></div>
@endsection
