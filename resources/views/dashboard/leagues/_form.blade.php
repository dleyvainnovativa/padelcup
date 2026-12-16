@csrf
<div class="row g-3">
    <div class="col-md-8">
        <label class="form-label">Nombre de la liga</label>
        <input type="text" name="name" class="form-control" required
               value="{{ old('name', $league->name ?? '') }}" placeholder="Liga Regional de Pádel">
        @error('name')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-4">
        <label class="form-label">Región / alcance (opcional)</label>
        <input type="text" name="region" class="form-control"
               value="{{ old('region', $league->region ?? '') }}" placeholder="Golfo / Centro">
    </div>

    <div class="col-md-8">
        <label class="form-label">Slug (URL pública)</label>
        <div class="input-group">
            <span class="input-group-text">liga.voleo.mx/</span>
            <input type="text" name="slug" class="form-control"
                   value="{{ old('slug', $league->slug ?? '') }}" placeholder="se genera del nombre si lo dejas vacío">
        </div>
        <div class="page-sub mt-1">Déjalo vacío para generarlo del nombre. Debe ser único.</div>
        @error('slug')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-4">
        <label class="form-label">Portada (opcional)</label>
        <input type="file" name="cover_image" class="form-control" accept="image/*">
        @if(!empty($league) && $league->coverImageUrl())
        <div class="page-sub mt-1">Hay una portada cargada; sube otra para reemplazarla.</div>
        @endif
        @error('cover_image')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
    </div>

    <div class="col-12">
        <label class="form-label">Descripción (opcional)</label>
        <textarea name="description" class="form-control" rows="3"
                  placeholder="Formato, regiones participantes, etc.">{{ old('description', $league->description ?? '') }}</textarea>
    </div>

    <div class="col-12">
        <div class="form-check form-switch">
            <input type="hidden" name="is_active" value="0">
            <input class="form-check-input" type="checkbox" name="is_active" value="1" id="is_active"
                   {{ old('is_active', $league->is_active ?? true) ? 'checked' : '' }}>
            <label class="form-check-label" for="is_active">Liga activa (visible en el sitio público)</label>
        </div>
    </div>
</div>
