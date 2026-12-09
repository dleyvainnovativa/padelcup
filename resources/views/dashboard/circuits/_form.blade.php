@csrf
<div class="row g-3">
    <div class="col-md-8">
        <label class="form-label">Nombre del circuito</label>
        <input type="text" name="name" class="form-control" required
               value="{{ old('name', $circuit->name ?? '') }}" placeholder="Circuito AVP">
        @error('name')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-4">
        <label class="form-label">Asociación (opcional)</label>
        <input type="text" name="owner_label" class="form-control"
               value="{{ old('owner_label', $circuit->owner_label ?? '') }}" placeholder="AVP">
    </div>

    <div class="col-md-8">
        <label class="form-label">Slug (URL pública)</label>
        <div class="input-group">
            <span class="input-group-text">/circuitos/</span>
            <input type="text" name="slug" class="form-control"
                   value="{{ old('slug', $circuit->slug ?? '') }}" placeholder="se genera del nombre si lo dejas vacío">
        </div>
        <div class="page-sub mt-1">Déjalo vacío para generarlo del nombre. Debe ser único.</div>
        @error('slug')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-4">
        <label class="form-label">Portada (opcional)</label>
        <input type="file" name="cover_image" class="form-control" accept="image/*">
        @if(!empty($circuit) && $circuit->coverImageUrl())
        <div class="page-sub mt-1">Hay una portada cargada; sube otra para reemplazarla.</div>
        @endif
        @error('cover_image')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
    </div>

    <div class="col-12">
        <div class="form-check form-switch">
            <input type="hidden" name="is_active" value="0">
            <input class="form-check-input" type="checkbox" name="is_active" value="1" id="is_active"
                   {{ old('is_active', $circuit->is_active ?? true) ? 'checked' : '' }}>
            <label class="form-check-label" for="is_active">Circuito activo (visible en la página pública)</label>
        </div>
    </div>
</div>
