<x-app-layout>
    <x-slot name="title">Historial de cesiones de cartera</x-slot>
    <div class="page-header">
        <div><h1 class="page-title">Historial de cesiones de cartera</h1></div>
        <div class="page-actions">
            <a class="btn btn-secondary" href="{{ route('incobrables.index') }}">Volver a cartera</a>
            <a class="btn btn-primary" href="{{ route('incobrables.cesiones.create') }}">Registrar venta o encargo</a>
        </div>
    </div>
    <div class="card">
        <div class="data-table-wrapper" tabindex="0" aria-label="Historial de operaciones">
            <table class="data-table">
                <thead><tr><th scope="col">Operación</th><th scope="col">Fecha</th><th scope="col">Contraparte</th><th scope="col">Cuentas</th><th scope="col">Nominal</th><th scope="col">Precio pactado</th><th scope="col">Resultado</th></tr></thead>
                <tbody>
                    @forelse($operaciones as $operacion)
                        <tr>
                            <td><a href="{{ route('incobrables.cesiones.show', $operacion) }}">CES-{{ $operacion->id }}</a>
                                <div>{{ $operacion->tipo === 'venta' ? 'Venta definitiva' : ($operacion->cierre ? 'Encargo finalizado' : 'Encargo vigente') }}</div>
                            </td>
                            <td>{{ $operacion->fecha_operacion->format('d/m/Y') }}</td>
                            <td>{{ $operacion->contraparte }}</td>
                            <td>{{ $operacion->detalles_count }}</td>
                            <td>&#36;{{ number_format($operacion->nominal, 2) }}</td>
                            <td>{{ $operacion->tipo === 'venta' ? '$'.number_format($operacion->pactado, 2) : '—' }}</td>
                            <td>{{ $operacion->tipo === 'venta' ? '$'.number_format($operacion->resultado, 2) : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7">Todavía no hay operaciones registradas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-body">{{ $operaciones->links() }}</div>
    </div>
</x-app-layout>
