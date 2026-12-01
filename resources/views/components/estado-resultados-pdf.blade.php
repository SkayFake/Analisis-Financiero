@props(['id', 'livewire' => false])

<div class="form-group">
    <label class="form-label" for="{{ $id }}">Estado de resultados (PDF) <span class="required">*</span></label>
    <input id="{{ $id }}" class="form-input" type="file" accept=".pdf,application/pdf" required
        @if($livewire)
            wire:model="estado_resultados_pdf"
        @else
            name="estado_resultados_pdf" x-ref="estadoResultadosPdf"
        @endif
        aria-describedby="{{ $id }}-ayuda">
    <p class="form-hint" id="{{ $id }}-ayuda">Hasta {{ config('expedientes.max_kb') }} KB. El archivo quedará pendiente de revisión antes de aprobar el crédito.</p>
    @if($livewire)
        <p class="form-hint" wire:loading wire:target="estado_resultados_pdf">Cargando PDF…</p>
    @endif
    @error('estado_resultados_pdf') <span class="form-error">{{ $message }}</span> @enderror
</div>
