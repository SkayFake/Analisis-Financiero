<?php

namespace App\Services;

use App\Models\Cliente;
use App\Models\Credito;
use App\Models\CuentaIncobrable;
use App\Models\OperacionCartera;
use App\Models\User;
use App\Rules\DuiSalvador;
use App\Rules\NitSalvador;
use App\Rules\NrcSalvador;
use App\Support\DatosSalvador;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CesionCarteraService
{
    public function __construct(private IncobrableService $incobrables) {}

    public function registrar(array $entrada, User $actor): OperacionCartera
    {
        Gate::forUser($actor)->authorize('cedeIncobrables', Credito::class);
        $datos = $this->validar($entrada);
        $venta = $datos['tipo'] === 'venta';
        $ids = $datos['cuentas'];

        return DB::transaction(function () use ($datos, $actor, $venta, $ids) {
            $creditosId = CuentaIncobrable::whereKey($ids)->pluck('credito_id');
            $clientesId = Credito::withTrashed()->whereKey($creditosId->all())->pluck('cliente_id');
            // El orden coincide con reactivaciones, aprobaciones y cambios de clasificación.
            $clientes = Cliente::withTrashed()->whereKey($clientesId->all())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $creditos = Credito::withTrashed()->whereKey($creditosId->all())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $cuentas = CuentaIncobrable::whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            if ($cuentas->count() !== count($ids) || $creditos->count() !== count($ids)) {
                throw ValidationException::withMessages(['cuentas' => 'Seleccione cuentas distintas, existentes y abiertas.']);
            }

            $totales = array_fill_keys(['nominal', 'pactado', 'bruto', 'reserva', 'neto', 'resultado', 'ajuste_fiscal'], 0);
            $detalles = [];
            foreach ($cuentas as $cuenta) {
                $credito = $creditos->get($cuenta->credito_id);
                $cliente = $clientes->get($credito->cliente_id);
                if (! $cuenta->abierta || $credito->trashed() || $credito->estado !== 'incobrable' || $credito->cesionDefinitiva()->exists()) {
                    throw ValidationException::withMessages(['cuentas' => "El crédito {$credito->numero} ya no está abierto para una cesión o un encargo."]);
                }
                if ($cuenta->gestionExterna()->exists()) {
                    throw ValidationException::withMessages(['cuentas' => "Finalice primero el encargo vigente del crédito {$credito->numero}."]);
                }
                $linea = $datos['detalle'][$cuenta->id] ?? [];
                [$snapshot, $nominal] = $this->corte($cuenta, $credito, $cliente, $datos['fecha_operacion']);
                $montos = ['nominal' => $nominal] + ($venta ? $this->importesVenta($cuenta, $linea, $nominal) : []);
                foreach ($montos as $campo => $importe) {
                    $totales[$campo] += $importe;
                }
                $detalles[] = $this->decimales($montos) + [
                    'cuenta_id' => $cuenta->id, 'credito_id' => $credito->id, 'venta' => $venta,
                    'snapshot' => $snapshot, 'referencia_notificacion' => $venta ? ($linea['referencia_notificacion'] ?? null) : null,
                ];
            }
            if ($totales['ajuste_fiscal'] > 0 && empty($datos['referencia_fiscal'])) {
                throw ValidationException::withMessages(['referencia_fiscal' => 'Indique el respaldo de las deducciones fiscales reclamadas.']);
            }

            $operacion = OperacionCartera::create($this->decimales($totales) + [
                'tipo' => $datos['tipo'], 'fecha_operacion' => $datos['fecha_operacion'], 'contraparte' => $datos['contraparte'],
                'nit' => $datos['nit'] ?? null, 'nrc' => $datos['nrc'] ?? null, 'dui' => $datos['dui'] ?? null,
                'referencia_documental' => $datos['referencia_documental'], 'referencia_contable' => $datos['referencia_contable'] ?? null,
                'referencia_fiscal' => $datos['referencia_fiscal'] ?? null, 'contraprestacion' => $datos['contraprestacion'] ?? null,
                'observaciones' => $datos['observaciones'] ?? null, 'usuario_id' => $actor->id, 'usuario_nombre' => $actor->name,
            ]);
            $operacion->detalles()->createMany($detalles);
            if ($venta) {
                foreach ($cuentas as $cuenta) {
                    $credito = $creditos->get($cuenta->credito_id);
                    $cuenta->update(['abierta' => null]);
                    $credito->update(['estado' => 'cedido', 'saldo_actual' => 0, 'dias_mora' => 0, 'mora_acumulada' => 0, 'interes_acumulado' => 0]);
                    $credito->secuenciaCobranza()->update(['estado' => 'cedido']);
                }
                foreach ($clientes as $cliente) {
                    $this->incobrables->clasificarCliente($cliente, $actor->id);
                }
                $operacion->asientos()->createMany($this->asientos($totales, $datos['contraprestacion']));
            }

            return $operacion;
        }, 3);
    }

    public function finalizarGestion(OperacionCartera $operacion, array $datos, User $actor): void
    {
        Gate::forUser($actor)->authorize('cedeIncobrables', Credito::class);
        $datos = Validator::make(DatosSalvador::normalizar($datos), ['motivo' => 'required|string|min:10|max:2000'])->validate();
        DB::transaction(function () use ($operacion, $datos, $actor) {
            $operacion = OperacionCartera::whereKey($operacion->id)->lockForUpdate()->firstOrFail();
            if ($operacion->tipo !== 'gestion' || $operacion->cierre()->exists()) {
                throw ValidationException::withMessages(['motivo' => 'Solo se puede finalizar un encargo vigente.']);
            }
            CuentaIncobrable::whereKey($operacion->detalles()->pluck('cuenta_id')->all())->orderBy('id')->lockForUpdate()->get();
            $operacion->cierre()->create(['motivo' => $datos['motivo'], 'usuario_id' => $actor->id, 'usuario_nombre' => $actor->name]);
        }, 3);
    }

    private function validar(array $entrada): array
    {
        $entrada = DatosSalvador::normalizar($entrada);
        $importe = 'numeric|decimal:0,2|min:0|max:999999999999.99';

        return Validator::make($entrada, [
            'tipo' => 'required|in:gestion,venta',
            'fecha_operacion' => 'required|date_format:Y-m-d|before_or_equal:today',
            'contraparte' => 'required|string|max:180',
            'nit' => ['nullable', 'required_without:dui', 'string', new NitSalvador],
            'dui' => ['nullable', 'string', new DuiSalvador],
            'nrc' => ['nullable', 'string', new NrcSalvador],
            'referencia_documental' => 'required|string|max:180',
            'referencia_contable' => 'exclude_unless:tipo,venta|required|string|max:180',
            'referencia_fiscal' => 'exclude_unless:tipo,venta|nullable|string|max:180',
            'contraprestacion' => 'exclude_unless:tipo,venta|required|in:cobrada,por_cobrar',
            'observaciones' => 'nullable|string|max:2000',
            'confirmar_venta' => 'exclude_unless:tipo,venta|accepted',
            'cuentas' => 'required|array|list|min:1|max:100',
            'cuentas.*' => 'required|integer|min:1|distinct',
            'detalle' => 'exclude_unless:tipo,venta|required|array|max:100',
            'detalle.*' => 'array:pactado,bruto,reserva,ajuste_fiscal,referencia_notificacion',
            'detalle.*.pactado' => 'nullable|'.$importe,
            'detalle.*.bruto' => 'nullable|'.$importe,
            'detalle.*.reserva' => 'nullable|'.$importe,
            'detalle.*.ajuste_fiscal' => 'nullable|'.$importe,
            'detalle.*.referencia_notificacion' => 'nullable|string|max:180',
        ])->validate();
    }

    private function corte(CuentaIncobrable $cuenta, Credito $credito, Cliente $cliente, string $fecha): array
    {
        $ultimoPago = $credito->pagos()->max('fecha_pago');
        $ultimaFecha = max(
            $credito->fecha_solicitud->toDateString(), $cuenta->declarado_at?->toDateString() ?? '',
            $credito->fecha_ultimo_devengo?->toDateString() ?? '', $ultimoPago ?? ''
        );
        if ($ultimaFecha > $fecha) {
            throw ValidationException::withMessages(['fecha_operacion' => "La fecha es anterior al expediente o a un movimiento registrado de {$credito->numero}."]);
        }

        $cuotas = $credito->cuotas()->lockForUpdate()->get();
        $capital = $this->centavos($credito->saldo_actual);
        $capitalHistorico = $this->centavos($credito->monto_original) - $this->centavos($credito->pagos()->sum('abono_capital'));
        if ($capital !== $capitalHistorico) {
            throw ValidationException::withMessages(['cuentas' => "Concilie el capital y los recibos de {$credito->numero} antes de registrar la operación."]);
        }
        $pendiente = $this->centavos($cuotas->sum('saldo_por_pagar'));
        $nominal = max($pendiente, $capital);
        if ($nominal <= 0 || $nominal > 99999999999999) {
            throw ValidationException::withMessages(['cuentas' => "El saldo registrado de {$credito->numero} no admite la operación."]);
        }
        $primera = $cuotas->filter(fn ($c) => $c->saldo_por_pagar > 0)->min('fecha_vencimiento');
        $dias = $primera && $primera->toDateString() < $fecha ? (int) $primera->diffInDays(CarbonImmutable::parse($fecha)) : 0;

        return [[
            'numero_credito' => $credito->numero, 'estado_credito' => $credito->estado, 'cliente_id' => $cliente->id,
            'cliente' => $cliente->nombre, 'codigo_cliente' => $cliente->codigo, 'monto_original' => $credito->monto_original,
            'saldo_capital' => $credito->saldo_actual, 'saldo_total_declarado' => $cuenta->saldo_total,
            'saldo_capital_declarado' => $cuenta->saldo_capital, 'cuotas_pendientes' => $this->decimal($pendiente),
            'interes_registrado' => $credito->interes_acumulado, 'mora_registrada' => $credito->mora_acumulada,
            'dias_mora' => max($dias, $credito->dias_mora, $cuenta->dias_mora), 'estado_previo_al_incobrable' => $cuenta->estado_anterior,
            'declarado_at' => $cuenta->declarado_at?->toDateTimeString(), 'fecha_vencimiento_credito' => $credito->fecha_vencimiento?->toDateString(),
            'primer_vencimiento_pendiente' => $primera?->toDateString(), 'ultimo_pago' => $ultimoPago,
            'fecha_captura' => now()->toDateTimeString(), 'saldo_cortado_al' => $ultimaFecha,
            'plan' => $cuotas->map(fn ($c) => [
                'numero' => $c->numero_cuota, 'fecha_vencimiento' => $c->fecha_vencimiento->toDateString(),
                'dias_mora' => $c->dias_mora, 'capital' => $c->capital, 'interes' => $c->interes, 'mora' => $c->mora, 'pagado' => $c->monto_pagado,
                'saldo' => $c->saldo_por_pagar, 'estado' => $c->estado,
            ])->all(),
        ], $nominal];
    }

    private function importesVenta(CuentaIncobrable $cuenta, array $linea, int $nominal): array
    {
        $montos = [];
        foreach (['pactado', 'bruto', 'reserva', 'ajuste_fiscal'] as $campo) {
            if (! isset($linea[$campo])) {
                throw ValidationException::withMessages(["detalle.{$cuenta->id}.{$campo}" => 'Declare los cuatro importes de cada cuenta seleccionada. Use cero cuando corresponda.']);
            }
            $montos[$campo] = $this->centavos($linea[$campo]);
        }
        if ($montos['pactado'] <= 0 || $montos['bruto'] > $nominal || $montos['reserva'] > $montos['bruto'] || $montos['ajuste_fiscal'] > $nominal) {
            throw ValidationException::withMessages(["detalle.{$cuenta->id}" => 'El precio debe ser positivo. El bruto contable y la deducción fiscal no pueden exceder el nominal, y la reserva no puede superar el bruto.']);
        }
        $montos['neto'] = $montos['bruto'] - $montos['reserva'];
        $montos['resultado'] = $montos['pactado'] - $montos['neto'];

        return $montos;
    }

    private function asientos(array $t, string $contraprestacion): array
    {
        $renglones = [
            [$contraprestacion === 'cobrada' ? 'bancos' : 'contraprestacion', $t['pactado'], 0],
            ['reserva', $t['reserva'], 0],
            ['cuentas_por_cobrar', 0, $t['bruto']],
            ['perdida', max(0, -$t['resultado']), 0],
            ['ganancia', 0, max(0, $t['resultado'])],
        ];

        return collect($renglones)->filter(fn ($r) => $r[1] || $r[2])->map(fn ($r) => [
            'cuenta' => $r[0], 'debe' => $this->decimal($r[1]), 'haber' => $this->decimal($r[2]),
        ])->values()->all();
    }

    private function centavos(mixed $valor): int
    {
        return (int) round((float) $valor * 100);
    }

    private function decimal(int $monto): string
    {
        return sprintf('%s%d.%02d', $monto < 0 ? '-' : '', intdiv(abs($monto), 100), abs($monto) % 100);
    }

    private function decimales(array $montos): array
    {
        return array_map($this->decimal(...), $montos);
    }
}
