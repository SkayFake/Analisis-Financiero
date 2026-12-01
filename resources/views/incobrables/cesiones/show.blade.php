<x-app-layout>
    <x-slot name="title">Operación CES-{{ $operacion->id }}</x-slot>
    @php($venta = $operacion->tipo === 'venta')
    <div class="page-header">
        <div>
            <h1 class="page-title">CES-{{ $operacion->id }}</h1>
            <p class="page-subtitle">{{ $venta ? 'Venta definitiva' : ($operacion->cierre ? 'Encargo finalizado' : 'Encargo vigente') }} · {{ $operacion->fecha_operacion->format('d/m/Y') }}</p>
        </div>
        <div class="page-actions"><a class="btn btn-secondary" href="{{ route('incobrables.cesiones.index') }}">Volver al historial</a></div>
    </div>
    @include('components.errores-validacion')

    <section class="card" style="margin-bottom: 1rem;">
        <div class="card-header"><h2 class="card-title">Contraparte y respaldo</h2></div>
        <div class="card-body">
            <dl style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 14rem), 1fr)); gap: 1rem; overflow-wrap: anywhere;">
                <div><dt><strong>Nombre o razón social</strong></dt><dd>{{ $operacion->contraparte }}</dd></div>
                @foreach(['nit' => 'NIT', 'nrc' => 'NRC', 'dui' => 'DUI'] as $campo => $etiqueta)
                    @if($operacion->$campo)<div><dt><strong>{{ $etiqueta }}</strong></dt><dd>{{ $operacion->$campo }}</dd></div>@endif
                @endforeach
                <div><dt><strong>Referencia documental</strong></dt><dd>{{ $operacion->referencia_documental }}</dd></div>
                <div><dt><strong>Registrada por</strong></dt><dd>{{ $operacion->usuario_nombre }} · {{ $operacion->created_at->format('d/m/Y H:i') }}</dd></div>
                @if($venta)
                    <div><dt><strong>Soporte contable</strong></dt><dd>{{ $operacion->referencia_contable }}</dd></div>
                    <div><dt><strong>Cobro al comprador</strong></dt><dd>{{ $operacion->contraprestacion === 'cobrada' ? 'Cobrado' : 'Por cobrar' }}</dd></div>
                    @if($operacion->referencia_fiscal)
                        <div><dt><strong>Respaldo fiscal</strong></dt><dd>{{ $operacion->referencia_fiscal }}</dd></div>
                    @endif
                @endif
                @if($operacion->observaciones)
                    <div><dt><strong>Observaciones</strong></dt><dd>{{ $operacion->observaciones }}</dd></div>
                @endif
            </dl>
        </div>
    </section>

    <section class="card" style="margin-bottom: 1rem;">
        <div class="card-header"><h2 class="card-title">Saldos y resultado (USD)</h2></div>
        <div class="card-body">
            <dl style="display: flex; gap: 1rem 2rem; flex-wrap: wrap;">
                <div><dt><strong>Nominal</strong></dt><dd>&#36;{{ number_format($operacion->nominal, 2) }}</dd></div>
                @if($venta)
                    @foreach(['pactado' => 'Precio pactado', 'bruto' => 'Bruto en libros', 'reserva' => 'Reserva aplicada', 'neto' => 'Neto en libros', 'resultado' => 'Ganancia / pérdida', 'ajuste_fiscal' => 'Reintegro fiscal (art. 31 LISR)'] as $campo => $etiqueta)
                        <div><dt><strong>{{ $etiqueta }}</strong></dt><dd>&#36;{{ number_format($operacion->$campo, 2) }}</dd></div>
                    @endforeach
                @endif
            </dl>
        </div>
    </section>

    <section class="card" style="margin-bottom: 1rem;">
        <div class="card-header"><h2 class="card-title">Detalle histórico de créditos</h2></div>
        <div class="data-table-wrapper" tabindex="0" aria-label="Detalle de créditos">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">Crédito / Cliente</th><th scope="col">Capital</th><th scope="col">Nominal</th><th scope="col">Días de mora</th>
                        @if($venta)<th scope="col">Precio</th><th scope="col">Bruto</th><th scope="col">Reserva</th><th scope="col">Neto</th><th scope="col">Resultado</th><th scope="col">Ajuste fiscal</th>@endif
                        <th scope="col">Corte</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($operacion->detalles as $detalle)
                        @php($saldos = $detalle->snapshot)
                        <tr>
                            <td><strong>{{ $saldos['numero_credito'] }}</strong><div>{{ $saldos['cliente'] }}</div></td>
                            <td>&#36;{{ number_format($saldos['saldo_capital'], 2) }}</td>
                            <td>&#36;{{ number_format($detalle->nominal, 2) }}</td>
                            <td>{{ $saldos['dias_mora'] }}</td>
                            @if($venta)
                                @foreach(['pactado', 'bruto', 'reserva', 'neto', 'resultado', 'ajuste_fiscal'] as $campo)
                                    <td>&#36;{{ number_format($detalle->$campo, 2) }}</td>
                                @endforeach
                            @endif
                            <td>{{ $saldos['saldo_cortado_al'] }}</td>
                        </tr>
                        <tr>
                            <td colspan="{{ $venta ? 11 : 5 }}" style="white-space: normal;">
                                <details>
                                    <summary>Ver expediente y cuotas de {{ $saldos['numero_credito'] }}</summary>
                                    <p>Estado al corte: {{ $saldos['estado_credito'] }}. Antes del traslado: {{ $saldos['estado_previo_al_incobrable'] }}.</p>
                                    <p>Declaración: {{ $saldos['declarado_at'] ?? 'Sin fecha registrada' }}. Primer vencimiento pendiente: {{ $saldos['primer_vencimiento_pendiente'] ?? '—' }}. Último pago: {{ $saldos['ultimo_pago'] ?? '—' }}.</p>
                                    <p>Interés registrado: &#36;{{ number_format($saldos['interes_registrado'], 2) }}. Mora registrada: &#36;{{ number_format($saldos['mora_registrada'], 2) }}.</p>
                                    @if($detalle->referencia_notificacion)
                                        <p>Constancia de notificación o aceptación: {{ $detalle->referencia_notificacion }}</p>
                                    @endif
                                    @if($saldos['plan'])
                                        <table class="data-table" aria-label="Cuotas al corte">
                                            <thead><tr><th scope="col">Cuota</th><th scope="col">Vence</th><th scope="col">Estado</th><th scope="col">Capital</th><th scope="col">Interés</th><th scope="col">Mora</th><th scope="col">Pagado</th><th scope="col">Saldo</th></tr></thead>
                                            <tbody>
                                                @foreach($saldos['plan'] as $cuota)
                                                    <tr>
                                                        <td>{{ $cuota['numero'] }}</td><td>{{ $cuota['fecha_vencimiento'] }}</td><td>{{ $cuota['estado'] }}</td>
                                                        @foreach(['capital', 'interes', 'mora', 'pagado', 'saldo'] as $campo)
                                                            <td>&#36;{{ number_format($cuota[$campo], 2) }}</td>
                                                        @endforeach
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    @endif
                                </details>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    @if($venta)
        <section class="card">
            <div class="card-header"><h2 class="card-title">Asiento auxiliar de la venta</h2></div>
            <div class="data-table-wrapper" tabindex="0" aria-label="Asiento auxiliar">
                <table class="data-table">
                    <thead><tr><th scope="col">Cuenta</th><th scope="col">Debe</th><th scope="col">Haber</th></tr></thead>
                    <tbody>
                        @foreach($operacion->asientos as $linea)
                            <tr><td>{{ \App\Models\OperacionCarteraAsiento::CUENTAS[$linea->cuenta] }}</td><td>&#36;{{ number_format($linea->debe, 2) }}</td><td>&#36;{{ number_format($linea->haber, 2) }}</td></tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr><th scope="row">Total</th><td>&#36;{{ number_format($operacion->asientos->sum('debe'), 2) }}</td><td>&#36;{{ number_format($operacion->asientos->sum('haber'), 2) }}</td></tr></tfoot>
                </table>
            </div>
        </section>
    @else
        <section class="card">
            <div class="card-header"><h2 class="card-title">Cierre del encargo</h2></div>
            <div class="card-body">
                @if($operacion->cierre)
                    <p>{{ $operacion->cierre->usuario_nombre }} finalizó el encargo el {{ $operacion->cierre->created_at->format('d/m/Y H:i') }}.</p>
                    <p>{{ $operacion->cierre->motivo }}</p>
                @else
                    <form method="POST" action="{{ route('incobrables.cesiones.finalizar', $operacion) }}">
                        @csrf
                        <div class="form-group">
                            <label class="form-label" for="motivo">Motivo del cierre</label>
                            <textarea class="form-textarea" id="motivo" name="motivo" minlength="10" maxlength="2000" required rows="3">{{ old('motivo') }}</textarea>
                        </div>
                        <button class="btn btn-primary" type="submit">Finalizar encargo</button>
                    </form>
                @endif
            </div>
        </section>
    @endif
</x-app-layout>
