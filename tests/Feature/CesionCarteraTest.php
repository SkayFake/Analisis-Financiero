<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\CondicionCredito;
use App\Models\CuentaIncobrable;
use App\Models\OperacionCartera;
use App\Models\OperacionCarteraAsiento;
use App\Models\User;
use App\Models\Venta;
use App\Services\CesionCarteraService;
use App\Services\CobranzaNotificacionService;
use App\Services\CobranzaSecuenciaService;
use App\Services\CreditoService;
use App\Services\IncobrableService;
use App\Services\VendedorMetricasService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class CesionCarteraTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['expedientes.exigir_creditos_nuevos' => false]);
        Http::preventStrayRequests();
        Mail::fake();
    }

    public function test_venta_parcial_y_total_conserva_historia_y_cuadra_importes_y_reportes(): void
    {
        [$primera, $segunda, $restante] = [$this->cuenta(25), $this->cuenta(), $this->cuenta()];
        $actor = $this->operador();
        $antes = $primera->credito->cuotas()->get()->map->getAttributes()->all();
        $metricas = app(VendedorMetricasService::class);
        $secuencia = app(CobranzaSecuenciaService::class)->obtenerOSincronizar($primera->credito);
        $periodo = $metricas->periodo(today()->format('Y-m'));

        $this->actingAs($actor)->get(route('incobrables.cesiones.create'))
            ->assertOk()->assertSee($primera->credito->numero)->assertSee('Confirmo que el contrato');
        $datos = $this->venta([$primera, $segunda]);
        $datos['detalle'][$primera->id] = [
            'pactado' => '5.19', 'bruto' => '75.00', 'reserva' => '20.00', 'ajuste_fiscal' => '12.75',
            'referencia_notificacion' => 'ACUSE-01',
        ];
        $datos['detalle'][$segunda->id] = [
            'pactado' => '90.01', 'bruto' => '100.00', 'reserva' => '20.00', 'ajuste_fiscal' => '0',
        ];
        $this->post(route('incobrables.cesiones.store'), $datos)->assertSessionHasNoErrors();
        $venta = OperacionCartera::sole();
        $this->assertEquals([
            'nominal' => '175.00', 'pactado' => '95.20', 'bruto' => '175.00', 'reserva' => '40.00',
            'neto' => '135.00', 'resultado' => '-39.80', 'ajuste_fiscal' => '12.75',
            'usuario_id' => $actor->id, 'usuario_nombre' => $actor->name,
        ], $venta->only(['nominal', 'pactado', 'bruto', 'reserva', 'neto', 'resultado', 'ajuste_fiscal', 'usuario_id', 'usuario_nombre']));
        $this->assertEquals(['-49.81', '10.01'], $venta->detalles->pluck('resultado')->all());
        $this->assertSame('ACUSE-01', $venta->detalles->first()->referencia_notificacion);
        $this->assertSame('incobrable', $venta->detalles->first()->snapshot['estado_credito']);
        $this->assertSame('75.00', $venta->detalles->first()->snapshot['saldo_capital']);
        $this->assertCount(2, $venta->detalles->first()->snapshot['plan']);
        $this->assertEquals(175, $venta->asientos->sum('debe'));
        $this->assertEquals(175, $venta->asientos->sum('haber'));
        $this->assertEquals([
            'contraprestacion' => ['95.20', '0.00'], 'reserva' => ['40.00', '0.00'],
            'cuentas_por_cobrar' => ['0.00', '175.00'], 'perdida' => ['39.80', '0.00'],
        ], $venta->asientos->mapWithKeys(fn ($l) => [$l->cuenta => [$l->debe, $l->haber]])->all());

        foreach ([$primera, $segunda] as $cuenta) {
            $this->assertNull($cuenta->fresh()->abierta);
            $this->assertSame('cedido', $cuenta->credito->fresh()->estado);
            $this->assertSame('0.00', $cuenta->credito->fresh()->saldo_actual);
        }
        $this->assertSame('cedido', $secuencia->fresh()->estado);
        $this->assertSame($antes, $primera->credito->cuotas()->get()->map->getAttributes()->all());
        $this->assertDatabaseCount('pagos', 1);
        $this->assertDatabaseCount('ventas', 3);
        $this->assertTrue($restante->fresh()->abierta);
        $this->assertSame('incobrable', $restante->credito->fresh()->estado);
        $this->assertSame([$restante->credito_id], $metricas->cartera()->pluck('creditos.id')->all());
        $this->assertEquals(300, $metricas->ventas($periodo)->sum('total_pagar'));
        $this->assertEquals(25, $metricas->cobros($periodo)->sum('monto_total'));

        $cliente = $primera->credito->cliente;
        $cliente->update(['nombre' => 'Nombre vigente editado']);
        $auxiliar = $cliente->obtenerAuxiliar();
        $this->assertSame(['VENTA_CREDITO', 'PAGO_RECIBO', 'CESION_CARTERA'], $auxiliar->pluck('tipo')->all());
        $this->assertSame(0.0, $auxiliar->last()['saldo_acumulado']);
        $this->get(route('clientes.auxiliar', $cliente))->assertOk()->assertSee('Bajas por cesión');
        $this->get(route('incobrables.cesiones.show', $venta))->assertOk()
            ->assertSee('Cuenta por cobrar al comprador')->assertSee('Cliente histórico QA')->assertDontSee('Nombre vigente editado');
        $this->get(route('incobrables.index'))->assertOk()->assertDontSee($primera->credito->numero)->assertSee($restante->credito->numero);
        $this->get(route('incobrables.index', ['estado' => 'cedidas']))->assertSee($primera->credito->numero)->assertDontSee($restante->credito->numero);
        $this->get(route('incobrables.index', ['estado' => 'reactivadas']))->assertDontSee($primera->credito->numero);
        $this->get(route('creditos.show', $primera->credito))->assertOk()->assertSee('CEDIDO')->assertDontSee('Registrar Pago');
        $this->get(route('creditos.index', ['estado' => 'cedido']))->assertOk()->assertSee($primera->credito->numero);
        $this->get(route('cobros.dashboard'))->assertOk();
        $this->get(route('cobros.secuencia'))->assertOk()->assertDontSee($primera->credito->numero)->assertSee($restante->credito->numero);
        $this->assertFalse(app(CobranzaNotificacionService::class)->destinatariosElegibles(['criterio' => 'por_vencer'])->contains('id', $cliente->id));

        $todo = $this->venta([$restante]);
        $todo['contraprestacion'] = 'cobrada';
        $todo['detalle'][$restante->id]['bruto'] = '0';
        $this->post(route('incobrables.cesiones.store'), $todo)->assertSessionHasNoErrors();
        $completa = OperacionCartera::latest('id')->first();
        $this->assertEquals(['bancos', 'ganancia'], $completa->asientos->pluck('cuenta')->all());
        $this->assertSame('40.00', $completa->resultado);
        $this->assertSame(0, $metricas->cartera()->count());
        $this->assertDatabaseMissing('cuentas_incobrables', ['abierta' => true]);
        $this->get(route('incobrables.cesiones.index'))->assertOk()->assertSee('Venta definitiva');
        Http::assertNothingSent();
        Mail::assertNothingSent();
    }

    public function test_encargo_conserva_saldos_bloquea_duplicados_y_se_cierra_con_historial(): void
    {
        $cuenta = $this->cuenta();
        $actor = $this->operador();
        $datos = ['tipo' => 'gestion'] + $this->venta([$cuenta]);
        $this->actingAs($actor)->post(route('incobrables.cesiones.store'), $datos)->assertSessionHasNoErrors();
        $encargo = OperacionCartera::sole();
        $this->assertSame('gestion', $encargo->tipo);
        $this->assertSame('100.00', $encargo->nominal);
        $this->assertSame('0.00', $encargo->pactado);
        $this->assertTrue($cuenta->fresh()->abierta);
        $this->assertSame('100.00', $cuenta->credito->fresh()->saldo_actual);
        $this->assertSame('incobrable', $cuenta->credito->fresh()->estado);
        $this->assertDatabaseCount('operacion_cartera_asientos', 0);
        $this->get(route('incobrables.index', ['estado' => 'gestion_externa']))->assertOk()->assertSee($cuenta->credito->numero);
        $this->post(route('incobrables.cesiones.store'), $datos)->assertSessionHasErrors('cuentas');
        $this->post(route('incobrables.cesiones.store'), $this->venta([$cuenta]))->assertSessionHasErrors('cuentas');
        $this->post(route('creditos.reactivar', $cuenta->credito), ['motivo' => 'Reactivación de prueba controlada.'])->assertSessionHasErrors('incobrable_error');

        $cierre = ['motivo' => 'La agencia entregó la documentación.'];
        $this->post(route('incobrables.cesiones.finalizar', $encargo), $cierre)->assertSessionHasNoErrors();
        $this->post(route('incobrables.cesiones.finalizar', $encargo), $cierre)->assertSessionHasErrors('motivo');
        $this->assertTrue($cuenta->fresh()->abierta);
        $this->assertNull($cuenta->fresh()->gestionExterna);
        $this->assertSame($actor->id, $encargo->cierre->usuario_id);
        $this->get(route('incobrables.cesiones.show', $encargo))->assertOk()->assertSee('Encargo finalizado')->assertSee($cierre['motivo']);
        $this->post(route('incobrables.cesiones.store'), $this->venta([$cuenta]))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('operacion_cartera_detalles', 2);
        $this->assertDatabaseCount('operacion_cartera_cierres', 1);
    }

    public function test_revierte_historia_saldos_clasificacion_y_asiento_si_falla_una_linea(): void
    {
        $cuenta = $this->cuenta();
        $secuencia = app(CobranzaSecuenciaService::class)->obtenerOSincronizar($cuenta->credito);
        $estadoSecuenciaPrevio = $secuencia->estado;
        $historialPrevio = DB::table('historial_clasificaciones')->count();
        $evento = 'eloquent.creating: '.OperacionCarteraAsiento::class;
        Event::listen($evento, function (OperacionCarteraAsiento $linea) {
            if ($linea->cuenta === 'cuentas_por_cobrar') {
                throw new RuntimeException('Fallo de asiento simulado.');
            }
        });

        try {
            app(CesionCarteraService::class)->registrar($this->venta([$cuenta]), $this->operador());
            $this->fail('El fallo debía revertir toda la operación.');
        } catch (RuntimeException $e) {
            $this->assertSame('Fallo de asiento simulado.', $e->getMessage());
        } finally {
            Event::forget($evento);
        }

        $this->assertDatabaseCount('operaciones_cartera', 0);
        $this->assertDatabaseCount('operacion_cartera_detalles', 0);
        $this->assertDatabaseCount('operacion_cartera_asientos', 0);
        $this->assertDatabaseCount('historial_clasificaciones', $historialPrevio);
        $this->assertTrue($cuenta->fresh()->abierta);
        $this->assertSame('incobrable', $cuenta->credito->fresh()->estado);
        $this->assertSame('100.00', $cuenta->credito->fresh()->saldo_actual);
        $this->assertSame('D', $cuenta->credito->cliente->fresh()->clasificacion_cobro);
        $this->assertSame($estadoSecuenciaPrevio, $secuencia->fresh()->estado);
    }

    public function test_rechaza_un_lote_con_cuenta_ya_cedida_y_protege_historial(): void
    {
        $disponible = $this->cuenta();
        $cedida = $this->cuenta();
        $actor = $this->operador();
        $service = app(CesionCarteraService::class);
        $venta = $service->registrar($this->venta([$cedida]), $actor);
        $this->actingAs($actor)->post(route('incobrables.cesiones.store'), $this->venta([$disponible, $cedida]))->assertSessionHasErrors('cuentas');
        $this->assertTrue($disponible->fresh()->abierta);
        $this->assertSame('100.00', $disponible->credito->fresh()->saldo_actual);
        $this->assertDatabaseCount('operaciones_cartera', 1);
        $this->assertDatabaseCount('operacion_cartera_detalles', 1);

        foreach (['operaciones_cartera', 'operacion_cartera_detalles', 'operacion_cartera_asientos'] as $tabla) {
            try {
                DB::transaction(fn () => DB::table($tabla)->delete());
                $this->fail("El historial de {$tabla} debe conservarse.");
            } catch (QueryException $e) {
                $this->assertStringContainsString('solo permite agregar registros', $e->getMessage());
            }
        }
        $migracion = require database_path('migrations/2026_12_01_000001_create_operaciones_cartera.php');
        try {
            $migracion->down();
            $this->fail('Una migración no debe eliminar una cesión registrada.');
        } catch (RuntimeException $e) {
            $this->assertSame('Conserve el historial de cesiones antes de revertir esta migración.', $e->getMessage());
        }
        $this->assertDatabaseHas('operaciones_cartera', ['id' => $venta->id]);
        $this->post(route('incobrables.cesiones.finalizar', $venta), ['motivo' => 'Una venta no puede finalizarse como encargo.'])
            ->assertSessionHasErrors('motivo');
        $this->post(route('creditos.reactivar', $cedida->credito), ['motivo' => 'Crédito cerrado por venta definitiva.'])->assertForbidden();
    }

    public function test_lectores_no_pueden_operar_ni_ver_documentos_de_contraparte(): void
    {
        $cuenta = $this->cuenta();
        $actor = $this->operador();
        $encargo = app(CesionCarteraService::class)->registrar(['tipo' => 'gestion'] + $this->venta([$cuenta]), $actor);
        $lector = $this->usuario(['incobrables.view', 'creditos.view', 'cobros.process']);
        $this->actingAs($lector)->get(route('incobrables.index'))->assertOk()
            ->assertSee('En gestión externa')->assertDontSee('Institución de prueba')->assertDontSee('Registrar venta o encargo');
        $this->get(route('incobrables.cesiones.index'))->assertForbidden();
        $this->get(route('incobrables.cesiones.create'))->assertForbidden();
        $this->get(route('incobrables.cesiones.show', $encargo))->assertForbidden();
        $this->post(route('incobrables.cesiones.store'), [])->assertForbidden();
        $this->post(route('incobrables.cesiones.finalizar', $encargo), ['motivo' => 'Cierre sin autorización de prueba.'])->assertForbidden();
        $this->actingAs($this->usuario(['incobrables.ceder']))->get(route('incobrables.cesiones.index'))->assertForbidden();
        $this->assertNull($encargo->cierre);
    }

    #[DataProvider('ventasInvalidas')]
    public function test_valida_documentos_importes_e_identificacion(string $campo, mixed $valor, string $error): void
    {
        $cuenta = $this->cuenta();
        $datos = $this->venta([$cuenta]);
        $campo = str_replace('ID', (string) $cuenta->id, $campo);
        $error = str_replace('ID', (string) $cuenta->id, $error);
        data_set($datos, $campo, $valor);
        $this->actingAs($this->operador())->post(route('incobrables.cesiones.store'), $datos)->assertSessionHasErrors($error);
        $this->assertDatabaseCount('operaciones_cartera', 0);
        $this->assertTrue($cuenta->fresh()->abierta);
    }

    public static function ventasInvalidas(): array
    {
        return [
            'precio cero' => ['detalle.ID.pactado', '0', 'detalle.ID'],
            'precio negativo' => ['detalle.ID.pactado', '-0.01', 'detalle.ID.pactado'],
            'más de dos decimales' => ['detalle.ID.pactado', '1.001', 'detalle.ID.pactado'],
            'bruto mayor que nominal' => ['detalle.ID.bruto', '100.01', 'detalle.ID'],
            'reserva superior al bruto' => ['detalle.ID.reserva', '100.01', 'detalle.ID'],
            'ajuste superior al nominal' => ['detalle.ID.ajuste_fiscal', '100.01', 'detalle.ID'],
            'deducción sin declarar' => ['detalle.ID.ajuste_fiscal', null, 'detalle.ID.ajuste_fiscal'],
            'contrato sin confirmar' => ['confirmar_venta', '0', 'confirmar_venta'],
            'contrato sin referencia' => ['referencia_documental', '', 'referencia_documental'],
            'soporte contable ausente' => ['referencia_contable', null, 'referencia_contable'],
            'DUI inválido' => ['dui', '01234567-0', 'dui'],
            'identidad ausente' => ['dui', null, 'nit'],
            'fecha posterior al registro' => ['fecha_operacion', '2099-01-01', 'fecha_operacion'],
            'fecha anterior al expediente' => ['fecha_operacion', '2000-01-01', 'fecha_operacion'],
            'sin cuentas' => ['cuentas', [], 'cuentas'],
        ];
    }

    public function test_exige_respaldo_fiscal_y_conciliacion_de_recibos(): void
    {
        $cuenta = $this->cuenta();
        $datos = $this->venta([$cuenta]);
        $datos['detalle'][$cuenta->id]['ajuste_fiscal'] = '8.00';
        unset($datos['referencia_fiscal']);
        $this->actingAs($this->operador())->post(route('incobrables.cesiones.store'), $datos)->assertSessionHasErrors('referencia_fiscal');
        $cuenta->credito->update(['saldo_actual' => 90]);
        $this->post(route('incobrables.cesiones.store'), $this->venta([$cuenta]))->assertSessionHasErrors('cuentas');
        $duplicadas = $this->venta([$cuenta, $cuenta]);
        $this->post(route('incobrables.cesiones.store'), $duplicadas)->assertSessionHasErrors('cuentas.0');
        $this->assertDatabaseCount('operaciones_cartera', 0);
    }

    public function test_la_venta_detiene_cobranza_mora_y_pagos_incluso_con_un_credito_cargado_previamente(): void
    {
        $cuenta = $this->cuenta();
        $credito = $cuenta->credito;
        $actor = $this->operador();
        app(CesionCarteraService::class)->registrar($this->venta([$cuenta]), $actor);
        $acciones = [
            fn () => app(CreditoService::class)->procesarPago($credito, ['monto' => 10]),
            fn () => app(CreditoService::class)->calcularMora($credito),
            fn () => app(CobranzaSecuenciaService::class)->escalar($credito, 'visita'),
            fn () => app(CobranzaNotificacionService::class)->registrarNotificacion([
                'cliente_id' => $credito->cliente_id, 'credito_id' => $credito->id,
                'tipo_notificacion' => 'cobro_pendiente', 'canal' => 'correo',
                'destinatario_contacto' => 'prueba@example.test', 'asunto' => 'Prueba de bloqueo',
                'mensaje' => 'Esta notificación no debe enviarse.',
            ], $actor),
        ];
        foreach ($acciones as $accion) {
            try {
                $accion();
                $this->fail('Un crédito cedido no debe volver a gestionarse.');
            } catch (InvalidArgumentException|ValidationException) {
                $this->assertSame('cedido', $credito->fresh()->estado);
            }
        }
        $this->assertDatabaseCount('pagos', 0);
        $this->assertDatabaseCount('cobranza_notificaciones', 0);
        Mail::assertNothingSent();
    }

    private function operador(): User
    {
        return $this->usuario(['incobrables.view', 'incobrables.ceder', 'incobrables.reactivate',
            'creditos.view', 'clientes.view', 'cobros.view', 'cobros.process']);
    }

    private function usuario(array $permisos): User
    {
        $usuario = User::factory()->create();
        foreach ($permisos as $permiso) {
            $usuario->givePermissionTo(Permission::findOrCreate($permiso, 'web'));
        }

        return $usuario;
    }

    private function cuenta(float $abono = 0): CuentaIncobrable
    {
        $cliente = Cliente::create(['codigo' => 'CES-'.Str::random(10), 'nombre' => 'Cliente histórico QA', 'tipo' => 'natural']);
        $condicion = CondicionCredito::create([
            'nombre' => 'Dos cuotas sin interés', 'activa' => true, 'requiere_dui' => false, 'requiere_fiador' => false,
            'frecuencia_pago' => 'mensual', 'plazo_maximo_cuotas' => 12, 'compras_minimas_cliente_frecuente' => 0,
            'monto_auto_aprobado' => 1000, 'tasa_interes_anual' => 0,
        ]);
        $venta = Venta::create([
            'cliente_id' => $cliente->id, 'codigo_generacion' => (string) Str::uuid(),
            'numero_control' => 'CES-'.Str::random(12), 'tipo_documento' => 'TL', 'estado_dte' => 'local',
            'fecha_emision' => today()->toDateString(), 'hora_emision' => '12:00:00',
            'condicion_operacion' => '2', 'total_pagar' => 100,
        ]);
        $credito = app(CreditoService::class)->crearCreditoDesdeVenta($venta, [
            'condicion_credito_id' => $condicion->id, 'numero_cuotas' => 2,
            'fecha_primera_cuota' => today()->addDays(5)->toDateString(),
        ]);
        $credito->update(['calculo_interes' => 'historico']);
        if ($abono) {
            app(CreditoService::class)->procesarPago($credito, ['monto' => $abono]);
        }
        app(IncobrableService::class)->declararIncobrable($credito, 'Gestión de cobro agotada en el escenario de prueba.');

        return $credito->cuentasIncobrables()->sole();
    }

    private function venta(array $cuentas): array
    {
        $detalle = [];
        foreach ($cuentas as $cuenta) {
            $detalle[$cuenta->id] = ['pactado' => '40.00', 'bruto' => $cuenta->saldo_total, 'reserva' => '0', 'ajuste_fiscal' => '0'];
        }

        return [
            'tipo' => 'venta', 'fecha_operacion' => today()->toDateString(), 'contraparte' => 'Institución de prueba',
            'dui' => '01234567-8', 'referencia_documental' => 'CONTRATO-QA', 'referencia_contable' => 'MAYOR-QA',
            'contraprestacion' => 'por_cobrar', 'referencia_fiscal' => 'DECLARACION-QA', 'confirmar_venta' => '1',
            'cuentas' => array_map(fn ($c) => $c->id, $cuentas), 'detalle' => $detalle,
        ];
    }
}
