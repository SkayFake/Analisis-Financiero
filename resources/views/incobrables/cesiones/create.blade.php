<x-app-layout>
    <x-slot name="title">Registrar operación de cartera</x-slot>
    <div class="page-header">
        <div>
            <h1 class="page-title">Registrar operación de cartera</h1>
            <p class="page-subtitle">Selecciona los créditos completos que figuran en el contrato o encargo.</p>
        </div>
        <div class="page-actions"><a class="btn btn-secondary" href="{{ route('incobrables.index') }}">Volver a cartera</a></div>
    </div>

    @include('components.errores-validacion')

    <form method="GET" action="{{ route('incobrables.cesiones.create') }}" class="card" style="margin-bottom: 1rem;">
        <div class="card-body" style="display:flex; gap: .75rem; align-items: end; flex-wrap: wrap;">
            <div class="form-group" style="flex: 1 1 15rem; margin-bottom: 0;">
                <label class="form-label" for="buscar">Filtrar cuentas disponibles</label>
                <input class="form-input" id="buscar" name="buscar" value="{{ request('buscar') }}" maxlength="150" placeholder="Nombre, DUI o número de crédito">
            </div>
            <button class="btn btn-secondary" type="submit">Buscar</button>
            @if(request('buscar'))
                <a class="btn btn-ghost" href="{{ route('incobrables.cesiones.create') }}">Limpiar</a>
            @endif
        </div>
    </form>

    @if($cuentas->isEmpty())
        <div class="card"><p class="card-body">No hay cuentas abiertas disponibles para esta búsqueda.</p></div>
    @else
        <form method="POST" action="{{ route('incobrables.cesiones.store', request()->only('buscar', 'page')) }}"
              x-data="{ tipo: @js(old('tipo', 'gestion')) }">
            @csrf
            <section class="card" style="margin-bottom: 1rem;">
                <div class="card-header"><h2 class="card-title">Operación y contraparte</h2></div>
                <div class="card-body">
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 15rem), 1fr)); gap: 1rem;">
                        <div class="form-group">
                            <label class="form-label" for="tipo">Tipo de operación</label>
                            <select class="form-select" id="tipo" name="tipo" x-model="tipo" required>
                                <option value="gestion" @selected(old('tipo', 'gestion') === 'gestion')>Encargo de gestión o cobranza</option>
                                <option value="venta" @selected(old('tipo') === 'venta')>Venta o cesión definitiva</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="fecha_operacion">Fecha de operación</label>
                            <input class="form-input" id="fecha_operacion" type="date" name="fecha_operacion" value="{{ old('fecha_operacion', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required>
                        </div>
                        @foreach(['contraparte' => 'Nombre o razón social', 'nit' => 'NIT', 'nrc' => 'NRC (si aplica)', 'dui' => 'DUI'] as $campo => $etiqueta)
                            <div class="form-group">
                                <label class="form-label" for="{{ $campo }}">{{ $etiqueta }}</label>
                                <input class="form-input" id="{{ $campo }}" name="{{ $campo }}" value="{{ old($campo) }}"
                                       maxlength="{{ ['contraparte' => 180, 'dui' => 10][$campo] ?? 20 }}" @required($campo === 'contraparte')>
                            </div>
                        @endforeach
                    </div>
                    <p class="page-subtitle" style="margin-bottom: 1rem;">Identifica a la contraparte con NIT o DUI e incluye el NRC cuando corresponda.</p>
                    <div class="form-group">
                        <label class="form-label" for="referencia_documental">Referencia del contrato o documento de cesión</label>
                        <input class="form-input" id="referencia_documental" name="referencia_documental" value="{{ old('referencia_documental') }}" maxlength="180" required>
                    </div>
                    <fieldset x-cloak x-show="tipo === 'venta'" :disabled="tipo !== 'venta'" style="border: 0; padding: 0;">
                        <div class="form-group">
                            <label class="form-label" for="contraprestacion">Estado del cobro al comprador</label>
                            <select class="form-select" id="contraprestacion" name="contraprestacion" :required="tipo === 'venta'">
                                <option value="">Seleccionar</option>
                                <option value="cobrada" @selected(old('contraprestacion') === 'cobrada')>Cobrado en su totalidad</option>
                                <option value="por_cobrar" @selected(old('contraprestacion') === 'por_cobrar')>Pendiente en su totalidad</option>
                            </select>
                        </div>
                        @foreach(['referencia_contable' => 'Referencia del soporte contable', 'referencia_fiscal' => 'Referencia de deducciones fiscales previas, si las hay'] as $campo => $etiqueta)
                            <div class="form-group">
                                <label class="form-label" for="{{ $campo }}">{{ $etiqueta }}</label>
                                <input class="form-input" id="{{ $campo }}" name="{{ $campo }}" value="{{ old($campo) }}" maxlength="180"
                                       @if($campo === 'referencia_contable') :required="tipo === 'venta'" @endif>
                            </div>
                        @endforeach
                        <div class="form-group">
                            <label>
                                <input type="checkbox" name="confirmar_venta" value="1" @checked(old('confirmar_venta')) :required="tipo === 'venta'">
                                Confirmo que el contrato de venta está formalizado y respalda la baja de los créditos seleccionados.
                            </label>
                        </div>
                    </fieldset>
                    <div class="form-group">
                        <label class="form-label" for="observaciones">Observaciones (opcional)</label>
                        <textarea class="form-textarea" id="observaciones" name="observaciones" rows="3" maxlength="2000">{{ old('observaciones') }}</textarea>
                    </div>
                    <p x-show="tipo === 'gestion'">El crédito sigue en la cartera abierta. Finaliza el encargo para reactivar el cobro interno o registrar una venta posterior.</p>
                </div>
            </section>

            <section class="card" style="margin-bottom: 1rem;">
                <div class="card-header">
                    <div>
                        <h2 class="card-title">Cuentas incluidas</h2>
                        <p class="page-subtitle">Puedes elegir hasta 100 cuentas de la página actual.</p>
                    </div>
                </div>
                <div class="card-body" x-cloak x-show="tipo === 'venta'">
                    <p>Usa los importes conciliados con contabilidad. El precio debe ser positivo. Indica 0 para los demás importes cuando corresponda.</p>
                    <p>En «Deducción fiscal previa» registra el saldo pendiente de reintegro de deducciones ya reclamadas bajo el art. 31 LISR.</p>
                </div>
                <div class="data-table-wrapper" tabindex="0" aria-label="Cuentas disponibles para la operación">
                    <table class="data-table">
                        <thead><tr><th scope="col">Seleccionar crédito</th><th scope="col">Capital al declarar</th><th scope="col">Total al declarar</th><th scope="col">Días de mora al declarar</th></tr></thead>
                        @foreach($cuentas as $cuenta)
                            @php($seleccionada = in_array($cuenta->id, (array) old('cuentas', [])))
                            <tbody x-data="{ seleccionada: @js($seleccionada) }">
                                <tr>
                                    <td><label><input type="checkbox" name="cuentas[]" value="{{ $cuenta->id }}" x-model="seleccionada" @checked($seleccionada)>
                                        <strong>{{ $cuenta->credito->numero }}</strong> · {{ $cuenta->credito->cliente?->nombre }}
                                    </label></td>
                                    <td>&#36;{{ number_format($cuenta->saldo_capital, 2) }}</td>
                                    <td>&#36;{{ number_format($cuenta->saldo_total, 2) }}</td>
                                    <td>{{ $cuenta->dias_mora }}</td>
                                </tr>
                                <tr x-cloak x-show="tipo === 'venta' && seleccionada">
                                    <td colspan="4">
                                        <fieldset :disabled="tipo !== 'venta' || !seleccionada" style="border: 0; padding: 0; white-space: normal;">
                                            <legend>Importes de venta de {{ $cuenta->credito->numero }}</legend>
                                            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 12rem), 1fr)); gap: .75rem;">
                                                @foreach(['pactado' => 'Precio asignado', 'bruto' => 'Saldo bruto en libros', 'reserva' => 'Reserva contable', 'ajuste_fiscal' => 'Deducción fiscal previa'] as $campo => $etiqueta)
                                                    <div>
                                                        <label class="form-label" for="{{ $campo }}-{{ $cuenta->id }}">{{ $etiqueta }} (USD)</label>
                                                        <input class="form-input" id="{{ $campo }}-{{ $cuenta->id }}" name="detalle[{{ $cuenta->id }}][{{ $campo }}]"
                                                               value="{{ old("detalle.{$cuenta->id}.{$campo}") }}" type="number" min="{{ $campo === 'pactado' ? '0.01' : '0' }}" max="999999999999.99"
                                                               step="0.01" :required="tipo === 'venta' && seleccionada">
                                                    </div>
                                                @endforeach
                                            </div>
                                            <div style="margin-top: .75rem;">
                                                <label class="form-label" for="notificacion-{{ $cuenta->id }}">Referencia de notificación o aceptación del deudor (si está documentada)</label>
                                                <input class="form-input" id="notificacion-{{ $cuenta->id }}" maxlength="180"
                                                       name="detalle[{{ $cuenta->id }}][referencia_notificacion]" value="{{ old("detalle.{$cuenta->id}.referencia_notificacion") }}">
                                            </div>
                                        </fieldset>
                                    </td>
                                </tr>
                            </tbody>
                        @endforeach
                    </table>
                </div>
                @if($cuentas->hasPages())
                    <div class="card-body">{{ $cuentas->links() }}</div>
                @endif
            </section>
            <div class="page-actions">
                <button type="submit" class="btn btn-primary" x-text="tipo === 'venta' ? 'Registrar venta definitiva' : 'Registrar encargo'">Registrar operación</button>
                <a class="btn btn-ghost" href="{{ route('incobrables.index') }}">Cancelar</a>
            </div>
        </form>
    @endif
</x-app-layout>
