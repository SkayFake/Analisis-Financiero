<?php

namespace App\Http\Controllers;

use App\Models\Credito;
use App\Models\CuentaIncobrable;
use App\Models\OperacionCartera;
use App\Services\CesionCarteraService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CesionCarteraController extends Controller
{
    public function index()
    {
        Gate::authorize('cedeIncobrables', Credito::class);
        $operaciones = OperacionCartera::with('cierre')->withCount('detalles')->latest('id')->paginate(20);

        return view('incobrables.cesiones.index', compact('operaciones'));
    }

    public function create(Request $request)
    {
        Gate::authorize('cedeIncobrables', Credito::class);
        $datos = $request->validate(['buscar' => 'nullable|string|max:150']);
        $buscar = $datos['buscar'] ?? null;
        $cuentas = CuentaIncobrable::with(['credito.cliente' => fn ($q) => $q->withTrashed()])
            ->where('abierta', true)->whereDoesntHave('gestionExterna')->whereDoesntHave('cesionDefinitiva')
            ->whereHas('credito', fn ($q) => $q->withoutTrashed()->where('estado', 'incobrable')
                ->when($buscar, fn ($q) => $q->where(fn ($q) => $q->where('numero', 'ilike', "%{$buscar}%")
                    ->orWhereHas('cliente', fn ($q) => $q->withTrashed()->buscar($buscar)))))
            ->orderByDesc('id')->paginate(100)->withQueryString();

        return view('incobrables.cesiones.create', compact('cuentas'));
    }

    public function store(Request $request, CesionCarteraService $service)
    {
        $operacion = $service->registrar($request->all(), $request->user());

        return redirect()->route('incobrables.cesiones.show', $operacion)->with('success', 'Operación de cartera registrada.');
    }

    public function show(OperacionCartera $operacion)
    {
        Gate::authorize('cedeIncobrables', Credito::class);
        $operacion->load(['detalles', 'asientos', 'cierre']);

        return view('incobrables.cesiones.show', compact('operacion'));
    }

    public function finalizar(Request $request, OperacionCartera $operacion, CesionCarteraService $service)
    {
        $service->finalizarGestion($operacion, $request->only('motivo'), $request->user());

        return redirect()->route('incobrables.cesiones.show', $operacion)->with('success', 'Encargo finalizado. Las cuentas quedan disponibles en la cartera.');
    }
}
