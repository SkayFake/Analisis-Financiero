<?php

namespace Database\Seeders;

use App\Models\ActivoFijo;
use App\Models\Bodega;
use App\Models\Cartera;
use App\Models\Categoria;
use App\Models\CategoriaActivo;
use App\Models\Cliente;
use App\Models\ClienteJuridico;
use App\Models\CobranzaNotificacion;
use App\Models\CobranzaSecuencia;
use App\Models\CondicionCredito;
use App\Models\ConfiguracionDTE;
use App\Models\Credito;
use App\Models\Embargo;
use App\Models\EventoInvalidacion;
use App\Models\ExpedienteDocumento;
use App\Models\Institucion;
use App\Models\LoteContingencia;
use App\Models\Marca;
use App\Models\MovimientoInventario;
use App\Models\Pago;
use App\Models\PoliticaCobro;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Refinanciamiento;
use App\Models\Unidad;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Models\Vendedor;
use App\Models\Venta;
use App\Models\Zona;
use App\Services\ActivoFijoService;
use App\Services\CobranzaNotificacionService;
use App\Services\CobranzaSecuenciaService;
use App\Services\CreditoService;
use App\Services\ExpedienteService;
use App\Services\FacturacionService;
use App\Services\IncobrableService;
use App\Services\InventarioService;
use App\Services\VendedorService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

/**
 * Seeder integral con datos reales de El Salvador para "El Tablazo — Mueblería y Electrodomésticos".
 * Genera ~30+ registros por entidad cubriendo todos los flujos y casos de borde del ERP.
 */
class DatosRealesSeeder extends Seeder
{
    private User $admin;
    private User $gerenteCobros;
    private User $agenteCobros;
    private array $zonas = [];
    private array $vendedores = [];
    private array $carteras = [];
    private array $condiciones = [];
    private array $politicas = [];
    private array $bodegas = [];
    private array $proveedores = [];
    private array $productos = [];
    private array $clientesNaturales = [];
    private array $clientesJuridicos = [];
    private array $creditosCreados = [];
    private int $duiBase = 14250000;

    public function run(): void
    {
        $dteAnterior = config('erp.dte.enabled');
        $limitesAnteriores = config('erp.creditos.limites_legales');
        $expedienteAnterior = config('expedientes.exigir_creditos_nuevos');

        config(['erp.dte.enabled' => false]);
        config(['expedientes.exigir_creditos_nuevos' => false]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        try {
            $this->usuarios();
            $this->zonasYVendedores();
            $this->politicasYCondiciones();
            $this->inventarioReal();
            $this->clientesReales();

            config(['erp.creditos.limites_legales' => array_map(fn ($c) => [
                'condicion_credito_id' => $c->id,
                'desde' => '2000-01-01',
                'hasta' => '2100-12-31',
                'monto_minimo' => 0,
                'monto_maximo' => 999999999999,
                'tasa_maxima_efectiva' => 10000,
                'fuente' => 'https://www.bcr.gob.sv/regulacion-ley-usura',
            ], array_values($this->condiciones))]);

            $this->ventasYCreditosReales();
            $this->secuenciaYNotificacionesReales();
            $this->activosFijosReales();
            $this->configuracionYEventosDte();
            $this->expedientesDocumentalesReales();
        } finally {
            config([
                'erp.creditos.limites_legales' => $limitesAnteriores,
                'erp.dte.enabled' => $dteAnterior,
                'expedientes.exigir_creditos_nuevos' => $expedienteAnterior,
            ]);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    private function usuarios(): void
    {
        $this->admin = User::create([
            'name' => 'René Alejandro Domínguez',
            'email' => 'admin@erp.sv',
            'password' => Hash::make('admin123'),
            'email_verified_at' => now(),
        ]);
        $this->admin->assignRole('super-admin');

        $this->gerenteCobros = User::create([
            'name' => 'Patricia Morales de Castro',
            'email' => 'gerente@erp.sv',
            'password' => Hash::make('gerente123'),
            'email_verified_at' => now(),
        ]);
        $this->gerenteCobros->assignRole('cobros-manager');

        $this->agenteCobros = User::create([
            'name' => 'Nelson Mauricio Vásquez',
            'email' => 'agente@erp.sv',
            'password' => Hash::make('agente123'),
            'email_verified_at' => now(),
        ]);
        $this->agenteCobros->assignRole('cobros-agent');

        $facturacion = User::create([
            'name' => 'Gabriela Beatriz Martínez',
            'email' => 'facturacion@eltablazo.com.sv',
            'password' => Hash::make('ElTablazo2026!'),
            'email_verified_at' => now(),
        ]);
        $facturacion->assignRole('facturacion-operator');

        $inventario = User::create([
            'name' => 'Óscar Armando Mejía',
            'email' => 'inventario@eltablazo.com.sv',
            'password' => Hash::make('ElTablazo2026!'),
            'email_verified_at' => now(),
        ]);
        $inventario->assignRole('inventario-manager');

        $activos = User::create([
            'name' => 'Sofía Guadalupe Quintanilla',
            'email' => 'activos@eltablazo.com.sv',
            'password' => Hash::make('ElTablazo2026!'),
            'email_verified_at' => now(),
        ]);
        $activos->assignRole('activos-manager');

        $visor = User::create([
            'name' => 'Ricardo Ernesto Pineda',
            'email' => 'auditoria@eltablazo.com.sv',
            'password' => Hash::make('ElTablazo2026!'),
            'email_verified_at' => now(),
        ]);
        $visor->assignRole('viewer');
    }

    private function zonasYVendedores(): void
    {
        $zonasData = [
            ['codigo' => 'ZN-SSC', 'nombre' => 'San Salvador Centro'],
            ['codigo' => 'ZN-ST',  'nombre' => 'Santa Tecla y Antiguo Cuscatlán'],
            ['codigo' => 'ZN-SOY', 'nombre' => 'Soyapango e Ilopango'],
            ['codigo' => 'ZN-MEJ', 'nombre' => 'Mejicanos y Ayutuxtepeque'],
            ['codigo' => 'ZN-APO', 'nombre' => 'Apopa y Nejapa'],
            ['codigo' => 'ZN-LOU', 'nombre' => 'Lourdes Colón y Quezaltepeque'],
            ['codigo' => 'ZN-SA',  'nombre' => 'Santa Ana'],
            ['codigo' => 'ZN-SM',  'nombre' => 'San Miguel'],
            ['codigo' => 'ZN-SON', 'nombre' => 'Sonsonate'],
            ['codigo' => 'ZN-USU', 'nombre' => 'Usulután'],
            ['codigo' => 'ZN-SVI', 'nombre' => 'San Vicente'],
            ['codigo' => 'ZN-HIS', 'nombre' => 'Zona Paracentral Histórica', 'activa' => false],
        ];
        foreach ($zonasData as $z) {
            $this->zonas[] = Zona::create($z);
        }

        $vendedorService = app(VendedorService::class);
        $vendedoresData = [
            ['codigo' => 'VND-001', 'nombre' => 'Carlos Eduardo Ramírez', 'telefono' => '7845-1201', 'email' => 'c.ramirez@eltablazo.com.sv', 'meta_mensual' => 18000, 'zona_id' => $this->zonas[0]->id],
            ['codigo' => 'VND-002', 'nombre' => 'María Fernanda López', 'telefono' => '7892-3402', 'email' => 'm.lopez@eltablazo.com.sv', 'meta_mensual' => 15500, 'zona_id' => $this->zonas[1]->id],
            ['codigo' => 'VND-003', 'nombre' => 'José Roberto Hernández', 'telefono' => '7712-4503', 'email' => 'j.hernandez@eltablazo.com.sv', 'meta_mensual' => 14000, 'zona_id' => $this->zonas[2]->id],
            ['codigo' => 'VND-004', 'nombre' => 'Claudia Lorena Alas', 'telefono' => '7634-5604', 'email' => 'c.alas@eltablazo.com.sv', 'meta_mensual' => 12500, 'zona_id' => $this->zonas[3]->id],
            ['codigo' => 'VND-005', 'nombre' => 'Kevin Alexander Portillo', 'telefono' => '7521-6705', 'email' => 'k.portillo@eltablazo.com.sv', 'meta_mensual' => 11000, 'zona_id' => $this->zonas[4]->id],
            ['codigo' => 'VND-006', 'nombre' => 'Andrea Carolina Figueroa', 'telefono' => '7410-7806', 'email' => 'a.figueroa@eltablazo.com.sv', 'meta_mensual' => 13500, 'zona_id' => $this->zonas[5]->id],
            ['codigo' => 'VND-007', 'nombre' => 'Daniel Ernesto Meléndez', 'telefono' => '7305-8907', 'email' => 'd.melendez@eltablazo.com.sv', 'meta_mensual' => 16000, 'zona_id' => $this->zonas[6]->id],
            ['codigo' => 'VND-008', 'nombre' => 'Roxana Lisseth Guevara', 'telefono' => '7214-9008', 'email' => 'r.guevara@eltablazo.com.sv', 'meta_mensual' => 14500, 'zona_id' => $this->zonas[7]->id],
            ['codigo' => 'VND-009', 'nombre' => 'Héctor Mauricio Escobar', 'telefono' => '7120-0109', 'email' => 'h.escobar@eltablazo.com.sv', 'meta_mensual' => 10500, 'zona_id' => $this->zonas[8]->id],
            ['codigo' => 'VND-010', 'nombre' => 'Karla Vanessa Zelaya', 'telefono' => '7908-1210', 'email' => 'k.zelaya@eltablazo.com.sv', 'meta_mensual' => 9500, 'zona_id' => $this->zonas[9]->id],
        ];

        $periodos = [
            now()->subMonthsNoOverflow(2)->format('Y-m'),
            now()->subMonthNoOverflow()->format('Y-m'),
            now()->format('Y-m'),
        ];

        foreach ($vendedoresData as $idx => $vData) {
            $vendedor = $vendedorService->guardar(null, $vData + ['activo' => true], 'Contratación e integración a fuerza de ventas El Tablazo', $this->admin);
            $this->vendedores[] = $vendedor;

            $this->carteras[] = Cartera::create([
                'codigo' => sprintf('CAR-%03d', $idx + 1),
                'nombre' => 'Cartera ' . $this->zonas[$idx]->nombre,
                'vendedor_id' => $vendedor->id,
                'activa' => true,
            ]);

            // 3 meses de metas por cada uno de los 10 vendedores = 30 registros en vendedor_metas
            foreach ($periodos as $pIdx => $periodo) {
                $vendedorService->meta($vendedor, $periodo, [
                    'meta_ventas' => $vData['meta_mensual'] + ($pIdx * 500),
                    'meta_cobros' => round(($vData['meta_mensual'] + ($pIdx * 500)) * 0.75, 2),
                ], "Planificación comercial período {$periodo}", $this->admin);
            }
        }

        // Vendedor inactivo para validar bloqueo en nuevas ventas
        $inactivo = $vendedorService->guardar(null, [
            'codigo' => 'VND-011',
            'nombre' => 'Luis Alberto Recinos (Retirado)',
            'telefono' => '7001-9988',
            'email' => 'l.recinos@eltablazo.com.sv',
            'zona_id' => $this->zonas[10]->id,
            'activo' => true,
        ], 'Registro histórico de asesor anterior', $this->admin);
        $vendedorService->guardar($inactivo->id, [
            'codigo' => 'VND-011',
            'nombre' => 'Luis Alberto Recinos (Retirado)',
            'telefono' => '7001-9988',
            'email' => 'l.recinos@eltablazo.com.sv',
            'zona_id' => $this->zonas[10]->id,
            'activo' => false,
        ], 'Finalización de contrato laboral en sucursal Paracentral', $this->admin);
    }

    private function politicasYCondiciones(): void
    {
        $this->politicas['estandar'] = PoliticaCobro::create([
            'nombre' => 'Política Estándar Residencial',
            'descripcion' => '5 días de gracia, interés moratorio 12% anual, traslado a incobrable a los 180 días.',
            'dias_gracia' => 5,
            'dias_cobro_30' => 30,
            'dias_cobro_60' => 60,
            'interes_moratorio' => 12.0000,
            'dias_incobrable' => 180,
            'activa' => true,
        ]);
        $this->politicas['corporativa'] = PoliticaCobro::create([
            'nombre' => 'Política Corporativa B2B',
            'descripcion' => 'Para empresas y clientes jurídicos con facturación CCF. 3 días de gracia.',
            'dias_gracia' => 3,
            'dias_cobro_30' => 30,
            'dias_cobro_60' => 60,
            'interes_moratorio' => 15.0000,
            'dias_incobrable' => 150,
            'activa' => true,
        ]);
        $this->politicas['flexible'] = PoliticaCobro::create([
            'nombre' => 'Política Flexible Clientes Frecuentes',
            'descripcion' => '7 días de gracia para clientes con historial categoría A.',
            'dias_gracia' => 7,
            'dias_cobro_30' => 30,
            'dias_cobro_60' => 60,
            'interes_moratorio' => 10.0000,
            'dias_incobrable' => 180,
            'activa' => true,
        ]);
        PoliticaCobro::create([
            'nombre' => 'Política Temporada Navideña 2024 (Cerrada)',
            'descripcion' => 'Política promocional fuera de vigencia.',
            'dias_gracia' => 10,
            'dias_cobro_30' => 30,
            'dias_cobro_60' => 60,
            'interes_moratorio' => 8.0000,
            'dias_incobrable' => 180,
            'activa' => false,
        ]);

        $condicionesData = [
            'PRONTO_PAGO' => [
                'nombre' => 'Crédito 30 días (2/10, neto 30)',
                'descripcion' => '2% de descuento si cancela dentro de los primeros 10 días; vence el neto al día 30.',
                'activa' => true,
                'tasa_interes_anual' => 0.0000,
                'tasa_mora_mensual' => 3.0000,
                'dias_gracia' => 5,
                'dias_pronto_pago' => 10,
                'descuento_pronto_pago' => 2.00,
                'termino_pago' => '2/10, neto 30',
                'frecuencia_pago' => 'mensual',
                'plazo_maximo_cuotas' => 1,
                'monto_auto_aprobado' => 800.00,
                'compras_minimas_cliente_frecuente' => 1,
                'requiere_fiador' => false,
                'requiere_dui' => true,
            ],
            'MENSUAL_SIN_INTERES' => [
                'nombre' => 'Cuotas Mensuales Sin Interés (Hasta 12m)',
                'descripcion' => 'Financiamiento de mobiliario en cuotas mensuales iguales sin recargo de interés.',
                'activa' => true,
                'tasa_interes_anual' => 0.0000,
                'tasa_mora_mensual' => 3.0000,
                'dias_gracia' => 3,
                'dias_pronto_pago' => 10,
                'descuento_pronto_pago' => 2.00,
                'termino_pago' => '2/10, neto 30',
                'frecuencia_pago' => 'mensual',
                'plazo_maximo_cuotas' => 12,
                'monto_auto_aprobado' => 1200.00,
                'compras_minimas_cliente_frecuente' => 2,
                'requiere_fiador' => false,
                'requiere_dui' => true,
            ],
            'CON_INTERES_18' => [
                'nombre' => 'Crédito Comercial 18% Anual',
                'descripcion' => 'Línea con interés del 18% anual sobre saldos (conforme Ley de Usura D.720 SV).',
                'activa' => true,
                'tasa_interes_anual' => 18.0000,
                'tasa_mora_mensual' => 4.0000,
                'dias_gracia' => 3,
                'dias_pronto_pago' => 15,
                'descuento_pronto_pago' => 3.00,
                'termino_pago' => '3/15, neto 45',
                'frecuencia_pago' => 'mensual',
                'plazo_maximo_cuotas' => 24,
                'monto_auto_aprobado' => 600.00,
                'compras_minimas_cliente_frecuente' => 3,
                'requiere_fiador' => false,
                'requiere_dui' => true,
            ],
            'QUINCENAL' => [
                'nombre' => 'Crédito Quincenal Sin Interés',
                'descripcion' => 'Pagos cada 15 días para clientes asalariados.',
                'activa' => true,
                'tasa_interes_anual' => 0.0000,
                'tasa_mora_mensual' => 3.5000,
                'dias_gracia' => 3,
                'dias_pronto_pago' => 10,
                'descuento_pronto_pago' => 2.00,
                'termino_pago' => '2/10, neto 30',
                'frecuencia_pago' => 'quincenal',
                'plazo_maximo_cuotas' => 12,
                'monto_auto_aprobado' => 750.00,
                'compras_minimas_cliente_frecuente' => 2,
                'requiere_fiador' => false,
                'requiere_dui' => true,
            ],
            'SEMANAL' => [
                'nombre' => 'Crédito Semanal Popular',
                'descripcion' => 'Cuotas semanales accesibles para comerciantes.',
                'activa' => true,
                'tasa_interes_anual' => 12.0000,
                'tasa_mora_mensual' => 3.0000,
                'dias_gracia' => 2,
                'dias_pronto_pago' => 7,
                'descuento_pronto_pago' => 1.50,
                'termino_pago' => '1.5/7, neto 30',
                'frecuencia_pago' => 'semanal',
                'plazo_maximo_cuotas' => 24,
                'monto_auto_aprobado' => 450.00,
                'compras_minimas_cliente_frecuente' => 1,
                'requiere_fiador' => false,
                'requiere_dui' => true,
            ],
            'CON_FIADOR' => [
                'nombre' => 'Crédito Especial con Fiador y Expediente',
                'descripcion' => 'Para montos mayores o clientes nuevos. Exige fiador solidario y aprobación manual.',
                'activa' => true,
                'tasa_interes_anual' => 0.0000,
                'tasa_mora_mensual' => 3.0000,
                'dias_gracia' => 5,
                'dias_pronto_pago' => 10,
                'descuento_pronto_pago' => 2.00,
                'termino_pago' => '2/10, neto 30',
                'frecuencia_pago' => 'mensual',
                'plazo_maximo_cuotas' => 18,
                'monto_auto_aprobado' => 0.00,
                'compras_minimas_cliente_frecuente' => 10,
                'requiere_fiador' => true,
                'requiere_dui' => true,
            ],
            'INACTIVA' => [
                'nombre' => 'Promoción Black Friday 2025 (Inactiva)',
                'descripcion' => 'Condición deshabilitada para validar rechazo de nuevas operaciones.',
                'activa' => false,
                'tasa_interes_anual' => 0.0000,
                'tasa_mora_mensual' => 3.0000,
                'dias_gracia' => 5,
                'dias_pronto_pago' => 10,
                'descuento_pronto_pago' => 2.00,
                'termino_pago' => '2/10, neto 30',
                'frecuencia_pago' => 'mensual',
                'plazo_maximo_cuotas' => 6,
                'monto_auto_aprobado' => 500.00,
                'compras_minimas_cliente_frecuente' => 1,
                'requiere_fiador' => false,
                'requiere_dui' => true,
            ],
        ];

        foreach ($condicionesData as $key => $data) {
            $this->condiciones[$key] = CondicionCredito::create($data);
        }
    }

    private function inventarioReal(): void
    {
        $proveedoresData = [
            ['nombre' => 'Maderas del Pacífico S.A. de C.V.', 'nit' => $this->nit(101), 'nrc' => '1845201', 'direccion' => 'Km 14 Carretera al Puerto, Zaragoza, La Libertad', 'telefono' => '2312-4500', 'email' => 'ventas@maderaspacifico.com.sv', 'dias_credito' => 30, 'activo' => true],
            ['nombre' => 'Industrias Capri El Salvador S.A. de C.V.', 'nit' => $this->nit(102), 'nrc' => '1023456', 'direccion' => 'Blvd. del Ejército Nacional Km 5.5, Soyapango', 'telefono' => '2294-8800', 'email' => 'pedidos@capri.com.sv', 'dias_credito' => 45, 'activo' => true],
            ['nombre' => 'Distribuidora Electra Centroamérica S.A.', 'nit' => $this->nit(103), 'nrc' => '2198342', 'direccion' => 'Calle Gerardo Barrios #412, San Salvador', 'telefono' => '2221-7700', 'email' => 'mayoreo@electrasv.com', 'dias_credito' => 30, 'activo' => true],
            ['nombre' => 'Colchones Indufoam S.A. de C.V.', 'nit' => $this->nit(104), 'nrc' => '1543219', 'direccion' => 'Zona Industrial Santa Elena, Antiguo Cuscatlán', 'telefono' => '2505-6000', 'email' => 'corporativo@indufoam.com.sv', 'dias_credito' => 60, 'activo' => true],
            ['nombre' => 'Importaciones Mabe & Whirlpool S.A.', 'nit' => $this->nit(105), 'nrc' => '2987123', 'direccion' => 'Av. Jerusalén y Calle El Mirador, San Salvador', 'telefono' => '2263-9100', 'email' => 'distribucion@mabewhirlpool.sv', 'dias_credito' => 45, 'activo' => true],
            ['nombre' => 'Tapicería Artesanal Antigua S.A. (Inactiva)', 'nit' => $this->nit(106), 'nrc' => '1122334', 'direccion' => 'Nahuizalco, Sonsonate', 'telefono' => '2453-1100', 'email' => 'contacto@tapiceriaantigua.sv', 'dias_credito' => 0, 'activo' => false],
        ];
        foreach ($proveedoresData as $p) {
            $this->proveedores[] = Proveedor::create($p);
        }

        $bodegasData = [
            ['nombre' => 'Bodega Central San Salvador', 'direccion' => '29 Av. Sur y Calle Rubén Darío #118, San Salvador', 'activa' => true],
            ['nombre' => 'Sucursal Santa Tecla', 'direccion' => '2a Calle Poniente #3-4, Santa Tecla, La Libertad', 'activa' => true],
            ['nombre' => 'Sucursal San Miguel', 'direccion' => 'Av. Roosevelt Sur #502, San Miguel', 'activa' => true],
            ['nombre' => 'Bodega Temporal Feria (Inactiva)', 'direccion' => 'CIFCO, San Salvador', 'activa' => false],
        ];
        foreach ($bodegasData as $b) {
            $this->bodegas[] = Bodega::create($b);
        }

        $categorias = [
            'salas' => Categoria::create(['nombre' => 'Salas y Sofás']),
            'comedores' => Categoria::create(['nombre' => 'Comedores']),
            'dormitorios' => Categoria::create(['nombre' => 'Dormitorios y Camas']),
            'electro' => Categoria::create(['nombre' => 'Electrodomésticos']),
            'blanca' => Categoria::create(['nombre' => 'Línea Blanca']),
            'oficina' => Categoria::create(['nombre' => 'Oficina y Escritorios']),
        ];

        $marcas = [
            'tablazo' => Marca::create(['nombre' => 'Muebles El Tablazo']),
            'capri' => Marca::create(['nombre' => 'Capri']),
            'indufoam' => Marca::create(['nombre' => 'Indufoam']),
            'lg' => Marca::create(['nombre' => 'LG']),
            'samsung' => Marca::create(['nombre' => 'Samsung']),
            'whirlpool' => Marca::create(['nombre' => 'Whirlpool']),
            'mabe' => Marca::create(['nombre' => 'Mabe']),
        ];

        $umUnidad = UnidadMedida::create(['nombre' => 'Unidad', 'abreviatura' => 'UND']);
        $umJuego = UnidadMedida::create(['nombre' => 'Juego', 'abreviatura' => 'JGO']);
        $umMetro = UnidadMedida::create(['nombre' => 'Metro lineal', 'abreviatura' => 'MT']);

        // 30 Productos reales de mueblería y electrodomésticos
        $productosCatalogo = [
            ['MUE-001', 'Juego de Sala Esquinero Milán 5 Pzas', 'salas', 'tablazo', $umJuego, 0, 'PROMEDIO', 420.00, 695.00, 3, 25, false, 18],
            ['MUE-002', 'Sofá Cama Reclinable Tela Gris', 'salas', 'capri', $umUnidad, 1, 'ULTIMA_COMPRA', 260.00, 425.00, 3, 20, false, 14],
            ['MUE-003', 'Juego de Sala Clásico Cedro 3-2-1', 'salas', 'tablazo', $umJuego, 0, 'PROMEDIO', 510.00, 850.00, 2, 15, false, 10],
            ['MUE-004', 'Sillón Poltrona Giratorio Cuero Sintético', 'salas', 'capri', $umUnidad, 1, 'PEPS', 145.00, 240.00, 4, 30, false, 16],
            ['MUE-005', 'Mesa de Centro Vidrio Templado y Madera', 'salas', 'tablazo', $umUnidad, 0, 'PROMEDIO_ALIGACION', 85.00, 145.00, 5, 40, false, 22],
            ['COM-001', 'Juego de Comedor 6 Sillas Madera Conacaste', 'comedores', 'tablazo', $umJuego, 0, 'PROMEDIO', 380.00, 620.00, 2, 18, false, 12],
            ['COM-002', 'Juego de Comedor 4 Sillas Compacto Roble', 'comedores', 'tablazo', $umJuego, 0, 'ULTIMA_COMPRA', 210.00, 349.00, 4, 25, false, 15],
            ['COM-003', 'Desayunador Barra con 2 Bancos Altos', 'comedores', 'capri', $umJuego, 1, 'PROMEDIO', 135.00, 229.00, 3, 20, false, 11],
            ['COM-004', 'Trinchante / Vitrina 4 Puertas Nogal', 'comedores', 'tablazo', $umUnidad, 0, 'PEPS', 240.00, 395.00, 2, 12, false, 8],
            ['COM-005', 'Juego de Comedor Imperial 8 Sillas', 'comedores', 'tablazo', $umJuego, 0, 'PROMEDIO', 650.00, 1090.00, 1, 10, false, 6],
            ['DOR-001', 'Cama Ortopédica Matrimonial Indufoam Plus', 'dormitorios', 'indufoam', $umJuego, 3, 'PROMEDIO', 230.00, 389.00, 5, 40, false, 20],
            ['DOR-002', 'Cama Queen Orthopedic Pillow Top', 'dormitorios', 'indufoam', $umJuego, 3, 'ULTIMA_COMPRA', 320.00, 525.00, 4, 30, false, 14],
            ['DOR-003', 'Cama King Size Luxury Resort', 'dormitorios', 'capri', $umJuego, 1, 'PEPS', 490.00, 799.00, 2, 15, false, 7],
            ['DOR-004', 'Ropero Clóset 4 Puertas y 3 Gavetas Pino', 'dormitorios', 'tablazo', $umUnidad, 0, 'PROMEDIO', 195.00, 325.00, 3, 20, false, 12],
            ['DOR-005', 'Gavetero Cómoda 6 Cajones con Espejo', 'dormitorios', 'tablazo', $umUnidad, 0, 'PROMEDIO_ALIGACION', 120.00, 199.00, 4, 25, false, 14],
            ['DOR-006', 'Camarote Metálico Reforzado Doble', 'dormitorios', 'capri', $umUnidad, 1, 'PROMEDIO', 165.00, 275.00, 3, 20, false, 9],
            ['ELC-001', 'Smart TV LG 55" 4K UHD ThinQ AI', 'electro', 'lg', $umUnidad, 2, 'PROMEDIO', 360.00, 549.00, 5, 35, false, 18],
            ['ELC-002', 'Smart TV Samsung 65" QLED 4K', 'electro', 'samsung', $umUnidad, 2, 'PEPS', 580.00, 899.00, 3, 20, false, 10],
            ['ELC-003', 'Smart TV LG 43" Full HD', 'electro', 'lg', $umUnidad, 2, 'ULTIMA_COMPRA', 210.00, 329.00, 6, 40, false, 24],
            ['ELC-004', 'Equipo de Sonido Samsung Tower 1500W', 'electro', 'samsung', $umUnidad, 2, 'PROMEDIO', 195.00, 315.00, 3, 20, false, 12],
            ['LBL-001', 'Refrigeradora Mabe No Frost 14 Pies', 'blanca', 'mabe', $umUnidad, 4, 'PROMEDIO', 340.00, 545.00, 4, 25, false, 15],
            ['LBL-002', 'Refrigeradora Whirlpool Side by Side 21 Pies', 'blanca', 'whirlpool', $umUnidad, 4, 'PEPS', 720.00, 1149.00, 2, 12, false, 6],
            ['LBL-003', 'Cocina Mabe 30" 6 Quemadores Acero Inox', 'blanca', 'mabe', $umUnidad, 4, 'ULTIMA_COMPRA', 290.00, 469.00, 4, 25, false, 14],
            ['LBL-004', 'Lavadora Automática LG 19 Kg Inverter', 'blanca', 'lg', $umUnidad, 2, 'PROMEDIO', 350.00, 559.00, 3, 20, false, 11],
            ['LBL-005', 'Lavadora Secadora Whirlpool Carga Frontal', 'blanca', 'whirlpool', $umUnidad, 4, 'PROMEDIO_ALIGACION', 560.00, 879.00, 2, 10, false, 5],
            ['OFI-001', 'Escritorio Ejecutivo en L Melamina Roble', 'oficina', 'tablazo', $umUnidad, 0, 'PROMEDIO', 130.00, 219.00, 4, 30, false, 16],
            ['OFI-002', 'Silla Ergonómica Gerencial Malla Negra', 'oficina', 'capri', $umUnidad, 1, 'PROMEDIO', 75.00, 129.00, 6, 50, false, 25],
            ['OFI-003', 'Archivador Metálico 4 Gavetas con Llave', 'oficina', 'capri', $umUnidad, 1, 'PROMEDIO', 110.00, 185.00, 5, 25, false, 2], // Stock bajo
            ['OFI-004', 'Librero Estantería 5 Niveles Nogal', 'oficina', 'tablazo', $umUnidad, 0, 'PROMEDIO', 65.00, 115.00, 5, 30, false, 1], // Agotado tras salida
            ['INS-001', 'Barniz Protector Madera 1 Galón (Perecedero)', 'oficina', 'tablazo', $umMetro, 0, 'PEPS', 18.00, 32.00, 5, 50, true, 12.5], // Fraccionado y perecedero
        ];

        $invService = app(InventarioService::class);
        foreach ($productosCatalogo as $idx => $p) {
            [$cod, $nom, $catK, $marK, $um, $provIdx, $met, $costo, $precio, $sMin, $sMax, $perec, $cant] = $p;
            $prod = Producto::create([
                'codigo' => $cod,
                'nombre' => $nom,
                'categoria_id' => $categorias[$catK]->id,
                'marca_id' => $marcas[$marK]->id,
                'unidad_medida_id' => $um->id,
                'proveedor_id' => $this->proveedores[$provIdx]->id,
                'metodo_costeo' => $met,
                'costo_unitario' => $costo,
                'precio_venta' => $precio,
                'stock_minimo' => $sMin,
                'stock_maximo' => $sMax,
                'tiempo_espera_dias' => 10,
                'perecedero' => $perec,
                'activo' => true,
            ]);
            $this->productos[$cod] = $prod;

            $detalle = [
                'producto_id' => $prod->id,
                'cantidad' => $cant,
                'costo_unitario' => $costo,
                'lote' => 'LOT-' . $cod . '-01',
            ];
            if ($perec) {
                $detalle['fecha_vencimiento'] = today()->addMonths(6)->toDateString();
            }

            $invService->registrarEntrada([
                'bodega_id' => $this->bodegas[0]->id,
                'proveedor_id' => $this->proveedores[$provIdx]->id,
                'fecha' => today()->subDays(120 - ($idx * 2))->toDateString(),
                'referencia' => "Compra inicial proveedor — {$cod}",
                'detalles' => [$detalle],
            ], $this->admin->id);

            // Traslados a sucursales para los primeros 6 productos
            if ($idx < 6) {
                $invService->transferirBodega([
                    'bodega_origen_id' => $this->bodegas[0]->id,
                    'bodega_destino_id' => $this->bodegas[($idx % 2) + 1]->id,
                    'fecha' => today()->subDays(45)->toDateString(),
                    'referencia' => "Abastecimiento sucursal — {$cod}",
                    'detalles' => [['producto_id' => $prod->id, 'cantidad' => 2, 'lote' => 'LOT-' . $cod . '-01']],
                ], $this->admin->id);
            }
        }

        // Salida de inventario para dejar OFI-004 agotado y registrar ajuste
        $invService->registrarSalida([
            'bodega_id' => $this->bodegas[0]->id,
            'referencia' => 'Salida por exhibición dañada en sala de ventas',
            'detalles' => [['producto_id' => $this->productos['OFI-004']->id, 'cantidad' => 1]],
        ], $this->admin->id);
    }

    private function clientesReales(): void
    {
        $personas = [
            ['nombre' => 'Juan Carlos Méndez Valladares', 'dir' => 'Col. Escalón, Calle La Mascota #214', 'depto' => 'San Salvador', 'mun' => 'San Salvador', 'tel' => '2263-1122', 'cel' => '7845-2211', 'email' => 'juan.mendez@gmail.com', 'trabajo' => 'Banco Agrícola S.A.', 'ing' => 1850, 'egr' => 650, 'ec' => 'casado'],
            ['nombre' => 'Ana María García de Rivas', 'dir' => 'Res. Santa Elena, Senda Los Pinos #12', 'depto' => 'La Libertad', 'mun' => 'Antiguo Cuscatlán', 'tel' => '2278-3344', 'cel' => '7912-4433', 'email' => 'anamaria.rivas@hotmail.com', 'trabajo' => 'Hospital de Diagnóstico', 'ing' => 2200, 'egr' => 800, 'ec' => 'casado'],
            ['nombre' => 'Roberto Alejandro Flores Castro', 'dir' => 'Col. Miramonte, Calle Los Sisimiles #45', 'depto' => 'San Salvador', 'mun' => 'San Salvador', 'tel' => '2260-5566', 'cel' => '7723-6655', 'email' => 'roberto.flores@yahoo.com', 'trabajo' => 'Tigo El Salvador', 'ing' => 1600, 'egr' => 580, 'ec' => 'soltero'],
            ['nombre' => 'Carmen Elena Rivas de Solórzano', 'dir' => 'Urb. Jardines de La Sabana, Pol. B #8', 'depto' => 'La Libertad', 'mun' => 'Santa Tecla', 'tel' => '2228-7788', 'cel' => '7634-8877', 'email' => 'carmen.rivas@gmail.com', 'trabajo' => 'Almacenes Simán S.A.', 'ing' => 1350, 'egr' => 500, 'ec' => 'casado'],
            ['nombre' => 'Pedro Antonio López Guardado', 'dir' => 'Col. Zacamil, Edif. 14 Apto. 3', 'depto' => 'San Salvador', 'mun' => 'Mejicanos', 'tel' => '2272-9900', 'cel' => '7545-0099', 'email' => 'pedro.lopez@gmail.com', 'trabajo' => 'Industrias La Constancia', 'ing' => 1100, 'egr' => 450, 'ec' => 'union_libre'],
            ['nombre' => 'María José Martínez de Ayala', 'dir' => 'Col. Bosques del Río, Pje. 5 #19', 'depto' => 'San Salvador', 'mun' => 'Soyapango', 'tel' => '2291-1234', 'cel' => '7456-4321', 'email' => 'mariajose.ayala@outlook.com', 'trabajo' => 'Ministerio de Educación', 'ing' => 980, 'egr' => 410, 'ec' => 'casado'],
            ['nombre' => 'Diego Fernando Hernández Cruz', 'dir' => 'Res. Campos Verdes II, Senda 3 #22', 'depto' => 'La Libertad', 'mun' => 'Colón', 'tel' => '2318-2345', 'cel' => '7367-5432', 'email' => 'diego.hernandez@gmail.com', 'trabajo' => 'Aeroman El Salvador', 'ing' => 1450, 'egr' => 520, 'ec' => 'soltero'],
            ['nombre' => 'Claudia Patricia Cruz de Zelaya', 'dir' => 'Col. Ciudad Jardín, Calle Principal #10', 'depto' => 'San Miguel', 'mun' => 'San Miguel', 'tel' => '2661-3456', 'cel' => '7278-6543', 'email' => 'claudia.zelaya@gmail.com', 'trabajo' => 'Hospital San Juan de Dios', 'ing' => 1700, 'egr' => 600, 'ec' => 'casado'],
            ['nombre' => 'Ricardo Arturo Vásquez Pineda', 'dir' => 'Col. El Palmar, 10a Av. Norte #33', 'depto' => 'Santa Ana', 'mun' => 'Santa Ana', 'tel' => '2440-4567', 'cel' => '7189-7654', 'email' => 'ricardo.vasquez@hotmail.com', 'trabajo' => 'Banco Cuscatlán', 'ing' => 1550, 'egr' => 550, 'ec' => 'divorciado'],
            ['nombre' => 'Lucía Fernanda Portillo Morales', 'dir' => 'Barrio El Ángel, 3a Calle Oriente #7', 'depto' => 'Sonsonate', 'mun' => 'Sonsonate', 'tel' => '2451-5678', 'cel' => '7090-8765', 'email' => 'lucia.portillo@gmail.com', 'trabajo' => 'Farmacias Económicas', 'ing' => 920, 'egr' => 380, 'ec' => 'soltero'],
            ['nombre' => 'Manuel Ernesto Ayala Aguilar', 'dir' => 'Col. San Benito, Blvd. del Hipódromo #305', 'depto' => 'San Salvador', 'mun' => 'San Salvador', 'tel' => '2243-6789', 'cel' => '7811-9876', 'email' => 'manuel.ayala@gmail.com', 'trabajo' => 'Grupo Q El Salvador', 'ing' => 2800, 'egr' => 950, 'ec' => 'casado'],
            ['nombre' => 'Sandra Isabel Mejía de Chavarría', 'dir' => 'Urb. Valle del Sol, Pol. G #15', 'depto' => 'San Salvador', 'mun' => 'Apopa', 'tel' => '2216-7890', 'cel' => '7722-0987', 'email' => 'sandra.mejia@yahoo.com', 'trabajo' => 'Súper Selectos', 'ing' => 880, 'egr' => 390, 'ec' => 'casado'],
            ['nombre' => 'Francisco Javier Romero Benítez', 'dir' => 'Col. Satélite, Av. Bernal #88', 'depto' => 'San Salvador', 'mun' => 'San Salvador', 'tel' => '2274-8901', 'cel' => '7633-1098', 'email' => 'francisco.romero@gmail.com', 'trabajo' => 'Universidad de El Salvador', 'ing' => 1650, 'egr' => 620, 'ec' => 'casado'],
            ['nombre' => 'Patricia Guadalupe Orellana', 'dir' => 'Res. Las Arboledas, Senda 6 #4', 'depto' => 'La Libertad', 'mun' => 'Colón', 'tel' => '2338-9012', 'cel' => '7544-2109', 'email' => 'patricia.orellana@gmail.com', 'trabajo' => 'Teleperformance El Salvador', 'ing' => 1150, 'egr' => 480, 'ec' => 'soltero'],
            ['nombre' => 'Luis Alberto Recinos Cornejo', 'dir' => 'Col. Layco, 23 Calle Poniente #114', 'depto' => 'San Salvador', 'mun' => 'San Salvador', 'tel' => '2225-0123', 'cel' => '7455-3210', 'email' => 'luis.recinos@outlook.com', 'trabajo' => 'Comerciante Independiente', 'ing' => 1400, 'egr' => 600, 'ec' => 'union_libre'],
            ['nombre' => 'Rosa María Campos de Sorto', 'dir' => 'Col. Hirleman, Calle Principal #21', 'depto' => 'San Miguel', 'mun' => 'San Miguel', 'tel' => '2669-1122', 'cel' => '7366-4321', 'email' => 'rosa.campos@gmail.com', 'trabajo' => 'Comercializadora Oriente', 'ing' => 1050, 'egr' => 420, 'ec' => 'viudo'],
            ['nombre' => 'Edgar Mauricio Solano Alvarado', 'dir' => 'Col. Quezaltepec, 4a Calle Pte. #17', 'depto' => 'La Libertad', 'mun' => 'Santa Tecla', 'tel' => '2288-2233', 'cel' => '7277-5432', 'email' => 'edgar.solano@gmail.com', 'trabajo' => 'Claro El Salvador', 'ing' => 1750, 'egr' => 640, 'ec' => 'casado'],
            ['nombre' => 'Andrea Carolina Figueroa', 'dir' => 'Col. Flor Blanca, 4a Calle Pte. #2310', 'depto' => 'San Salvador', 'mun' => 'San Salvador', 'tel' => '2221-3344', 'cel' => '7188-6543', 'email' => 'andrea.figueroa@gmail.com', 'trabajo' => 'Aseguradora SISA', 'ing' => 1900, 'egr' => 700, 'ec' => 'soltero'],
            ['nombre' => 'Óscar Armando Pineda Alfaro', 'dir' => 'Col. El Trébol, Calle Los Pinos #9', 'depto' => 'Santa Ana', 'mun' => 'Santa Ana', 'tel' => '2447-4455', 'cel' => '7099-7654', 'email' => 'oscar.pineda@hotmail.com', 'trabajo' => 'Ingeniería Civil del Occidente', 'ing' => 2100, 'egr' => 850, 'ec' => 'casado'],
            ['nombre' => 'Karla Sofía Castillo Navas', 'dir' => 'Urb. Altavista, Pol. 12 #34', 'depto' => 'San Salvador', 'mun' => 'Ilopango', 'tel' => '2295-5566', 'cel' => '7821-8765', 'email' => 'karla.castillo@gmail.com', 'trabajo' => 'Zona Franca San Bartolo', 'ing' => 780, 'egr' => 360, 'ec' => 'soltero'],
            ['nombre' => 'Fernando José Guevara Rivas', 'dir' => 'Col. La Rábida, 35 Calle Ote. #102', 'depto' => 'San Salvador', 'mun' => 'San Salvador', 'tel' => '2276-6677', 'cel' => '7732-9876', 'email' => 'fernando.guevara@gmail.com', 'trabajo' => 'Alcaldía de San Salvador', 'ing' => 1250, 'egr' => 510, 'ec' => 'casado'],
            ['nombre' => 'Martha Cecilia Quintanilla', 'dir' => 'Barrio El Calvario, Av. Morazán #14', 'depto' => 'Usulután', 'mun' => 'Usulután', 'tel' => '2624-7788', 'cel' => '7643-0987', 'email' => 'martha.quintanilla@gmail.com', 'trabajo' => 'Clínica Médica Oriental', 'ing' => 1320, 'egr' => 490, 'ec' => 'casado'],
            ['nombre' => 'Carlos Eduardo Rodríguez Mena', 'dir' => 'Col. Metrópolis, Pol. C #41', 'depto' => 'San Salvador', 'mun' => 'Mejicanos', 'tel' => '2284-8899', 'cel' => '7554-1098', 'email' => 'carlos.rodriguez@gmail.com', 'trabajo' => 'Transporte Terrestre S.A.', 'ing' => 950, 'egr' => 450, 'ec' => 'union_libre'],
            ['nombre' => 'Silvia Elena Tobar de Molina', 'dir' => 'Col. Santa Lucía, Calle Circunvalación #5', 'depto' => 'San Salvador', 'mun' => 'Ilopango', 'tel' => '2294-9900', 'cel' => '7465-2109', 'email' => 'silvia.tobar@yahoo.com', 'trabajo' => 'Textiles del Pacífico', 'ing' => 840, 'egr' => 380, 'ec' => 'casado'],
            ['nombre' => 'Marvin Alexander Coreas', 'dir' => 'Res. Villa Olímpica, Senda 2 #11', 'depto' => 'San Miguel', 'mun' => 'San Miguel', 'tel' => '2667-0011', 'cel' => '7376-3210', 'email' => 'marvin.coreas@gmail.com', 'trabajo' => 'Distribuidora Morazán', 'ing' => 1120, 'egr' => 540, 'ec' => 'soltero'],
            ['nombre' => 'Verónica Beatriz Lemus Chávez', 'dir' => 'Barrio San Francisco, 2a Av. Sur #18', 'depto' => 'San Vicente', 'mun' => 'San Vicente', 'tel' => '2393-1122', 'cel' => '7287-4321', 'email' => 'veronica.lemus@gmail.com', 'trabajo' => 'Cooperativa San Vicente', 'ing' => 1080, 'egr' => 430, 'ec' => 'casado'],
            ['nombre' => 'Jorge Alberto Sibrián Díaz', 'dir' => 'Col. San Mateo, Calle Bogotá #29', 'depto' => 'San Salvador', 'mun' => 'San Salvador', 'tel' => '2223-2233', 'cel' => '7198-5432', 'email' => 'jorge.sibrian@gmail.com', 'trabajo' => 'Consultor Informático', 'ing' => 2400, 'egr' => 800, 'ec' => 'soltero'],
            ['nombre' => 'Evelyn Tatiana Márquez', 'dir' => 'Urb. San Antonio, Pje. Los Cedros #6', 'depto' => 'La Libertad', 'mun' => 'Santa Tecla', 'tel' => '2229-3344', 'cel' => '7834-6543', 'email' => 'evelyn.marquez@gmail.com', 'trabajo' => 'Docente Colegio Belén', 'ing' => 960, 'egr' => 420, 'ec' => 'soltero'],
            ['nombre' => 'Héctor Danilo Guzmán Flores', 'dir' => 'Col. Escalón Norte, Pje. Istmania #14', 'depto' => 'San Salvador', 'mun' => 'San Salvador', 'tel' => '2264-4455', 'cel' => '7745-7654', 'email' => 'hector.guzman@gmail.com', 'trabajo' => 'Servicios Logísticos SV', 'ing' => 1500, 'egr' => 950, 'ec' => 'casado'],
            ['nombre' => 'Natalia Verónica Salgado', 'dir' => 'Col. Atlacatl, Av. Los Héroes #72', 'depto' => 'San Salvador', 'mun' => 'San Salvador', 'tel' => '2276-5566', 'cel' => '7656-8765', 'email' => 'natalia.salgado@gmail.com', 'trabajo' => 'Agencia Publicitaria Creativa', 'ing' => 1380, 'egr' => 520, 'ec' => 'soltero'],
            ['nombre' => 'Raúl Eduardo Montoya Castro', 'dir' => 'Col. San Francisco, Calle Las Camelias #18', 'depto' => 'San Salvador', 'mun' => 'San Salvador', 'tel' => '2245-6677', 'cel' => '7812-3344', 'email' => 'raul.montoya@gmail.com', 'trabajo' => 'Distribuidora Morazán S.A.', 'ing' => 1420, 'egr' => 560, 'ec' => 'casado'],
            ['nombre' => 'Gabriela Alejandra Serrano', 'dir' => 'Res. Brisas de San Marcos, Pol. D #9', 'depto' => 'San Salvador', 'mun' => 'San Marcos', 'tel' => '2290-7788', 'cel' => '7723-4455', 'email' => 'gabriela.serrano@gmail.com', 'trabajo' => 'Clínica Dental Sonsonate', 'ing' => 1280, 'egr' => 480, 'ec' => 'soltero'],
        ];

        foreach ($personas as $idx => $p) {
            $dui = $this->dui(++$this->duiBase);
            $vIdx = $idx % count($this->vendedores);
            $this->clientesNaturales[] = Cliente::create([
                'codigo' => Cliente::generarCodigo('natural'),
                'tipo' => 'natural',
                'nombre' => $p['nombre'],
                'direccion' => $p['dir'],
                'departamento' => $p['depto'],
                'municipio' => $p['mun'],
                'telefono' => $p['tel'],
                'celular' => $p['cel'],
                'email' => $p['email'],
                'dui' => $dui,
                'nit' => $dui,
                'estado_civil' => $p['ec'],
                'lugar_trabajo' => $p['trabajo'],
                'ingresos' => $p['ing'],
                'egresos' => $p['egr'],
                'clasificacion_cobro' => 'A',
                'zona_id' => $this->zonas[$vIdx]->id,
                'cartera_id' => $this->carteras[$vIdx]->id,
                'vendedor_id' => $this->vendedores[$vIdx]->id,
                'activo' => true,
            ]);
        }

        // Casos especiales adicionales de clientes naturales: Inactivo, Archivado, Sin DUI
        Cliente::create([
            'codigo' => Cliente::generarCodigo('natural'),
            'tipo' => 'natural',
            'nombre' => 'Ernesto Benjamín Cortez (Inactivo)',
            'direccion' => 'Col. Centroamérica, San Salvador',
            'departamento' => 'San Salvador',
            'municipio' => 'San Salvador',
            'telefono' => '2226-9911',
            'celular' => '7111-2233',
            'email' => 'ernesto.cortez@gmail.com',
            'dui' => $this->dui(++$this->duiBase),
            'ingresos' => 800,
            'egresos' => 400,
            'clasificacion_cobro' => 'A',
            'zona_id' => $this->zonas[0]->id,
            'cartera_id' => $this->carteras[0]->id,
            'vendedor_id' => $this->vendedores[0]->id,
            'activo' => false,
            'observaciones' => 'Cuenta cerrada a solicitud del cliente.',
        ]);

        $archivado = Cliente::create([
            'codigo' => Cliente::generarCodigo('natural'),
            'tipo' => 'natural',
            'nombre' => 'Mario René Paredes (Archivado)',
            'direccion' => 'Soyapango, San Salvador',
            'departamento' => 'San Salvador',
            'municipio' => 'Soyapango',
            'telefono' => '2291-8877',
            'dui' => $this->dui(++$this->duiBase),
            'ingresos' => 900,
            'egresos' => 400,
            'clasificacion_cobro' => 'A',
            'zona_id' => $this->zonas[2]->id,
            'cartera_id' => $this->carteras[2]->id,
            'vendedor_id' => $this->vendedores[2]->id,
            'activo' => true,
        ]);
        $archivado->delete();

        // 5 Clientes Jurídicos reales
        $empresas = [
            ['nombre' => 'Ferretería San José S.A. de C.V.', 'giro' => 'Venta al por mayor de materiales de construcción', 'rep' => 'José Luis Santamaría', 'ing' => 28000, 'egr' => 16000, 'solvente' => true],
            ['nombre' => 'Hotel Mirador del Pacífico S.A. de C.V.', 'giro' => 'Servicios de hotelería y turismo', 'rep' => 'Marta Alicia de Huezo', 'ing' => 35000, 'egr' => 19500, 'solvente' => true],
            ['nombre' => 'Restaurante La Hacienda S.A. de C.V.', 'giro' => 'Servicios de alimentación y eventos', 'rep' => 'Carlos Mauricio Regalado', 'ing' => 22000, 'egr' => 14000, 'solvente' => true],
            ['nombre' => 'Clínica Médica Escalón S.A. de C.V.', 'giro' => 'Servicios médicos y hospitalarios', 'rep' => 'Dr. Mauricio Antonio Chávez', 'ing' => 18000, 'egr' => 19500, 'solvente' => false],
            ['nombre' => 'Constructora Atlacatl S.A. de C.V.', 'giro' => 'Construcción de obras civiles', 'rep' => 'Ing. Rodrigo Alberto Valencia', 'ing' => 42000, 'egr' => 25000, 'solvente' => true],
        ];

        foreach ($empresas as $idx => $e) {
            $cliente = Cliente::create([
                'codigo' => Cliente::generarCodigo('juridica'),
                'tipo' => 'juridica',
                'nombre' => $e['nombre'],
                'direccion' => 'Zona Rosa / Paseo General Escalón, San Salvador',
                'departamento' => 'San Salvador',
                'municipio' => 'San Salvador',
                'telefono' => '2264-800' . $idx,
                'celular' => '7890-500' . $idx,
                'email' => 'contabilidad@' . Str::slug(Str::before($e['nombre'], ' S.A.')) . '.com.sv',
                'nit' => $this->nit(201 + $idx),
                'nrc' => (string) (245001 + $idx),
                'ingresos' => $e['ing'],
                'egresos' => $e['egr'],
                'clasificacion_cobro' => 'A',
                'zona_id' => $this->zonas[$idx % 3]->id,
                'cartera_id' => $this->carteras[$idx % 3]->id,
                'vendedor_id' => $this->vendedores[$idx % 3]->id,
                'activo' => true,
            ]);

            $balance = ClienteJuridico::estructuraBalanceGeneral();
            $balance['activo_corriente'] = ['efectivo' => 25000, 'cuentas_por_cobrar' => 32000, 'inventarios' => 48000, 'otros_activos_corrientes' => 5000];
            $balance['activo_no_corriente']['propiedad_planta_equipo'] = 120000;
            $balance['pasivo_corriente']['cuentas_por_pagar'] = 28000;
            $balance['pasivo_no_corriente']['prestamos_largo_plazo'] = $e['solvente'] ? 42000 : 145000;
            $balance['patrimonio'] = ['capital_social' => 100000, 'reserva_legal' => 15000, 'utilidades_retenidas' => $e['solvente'] ? 45000 : -58000];

            $resultados = array_replace(ClienteJuridico::estructuraEstadoResultados(), [
                'ingresos_operacionales' => $e['ing'] * 12,
                'costo_ventas' => $e['solvente'] ? $e['ing'] * 7 : $e['ing'] * 11,
                'gastos_operacionales' => 24000,
                'gastos_administrativos' => 18000,
                'gastos_financieros' => 6000,
                'impuesto_renta' => $e['solvente'] ? 14500 : 0,
            ]);

            $juridico = ClienteJuridico::create([
                'cliente_id' => $cliente->id,
                'nombre_comercial' => $e['nombre'],
                'giro' => $e['giro'],
                'representante_legal' => $e['rep'],
                'dui_representante' => $this->dui(++$this->duiBase),
                'fecha_constitucion' => today()->subYears(8 - $idx),
                'fecha_balance' => today()->subMonth()->endOfMonth(),
                'numero_empleados' => 18 + ($idx * 5),
                'balance_general' => $balance,
                'estado_resultados' => $resultados,
            ]);
            $juridico->recalcularRatios();
            $this->clientesJuridicos[] = $cliente;
        }
    }

    private function ventasYCreditosReales(): void
    {
        $facturacion = app(FacturacionService::class);
        $creditoService = app(CreditoService::class);
        $incobrableService = app(IncobrableService::class);
        $prodKeys = array_keys($this->productos);

        // Helper para crear venta + crédito
        $crearOp = function (Cliente $cli, string $prodCod, int $cant, string $condKey, int $cuotas, int $antiguedadDias, array $extras = [], string $tipoDoc = '01', bool $aprobarSiPendiente = true) use ($facturacion, $creditoService) {
            $prod = $this->productos[$prodCod];
            $fecha = today()->subDays($antiguedadDias)->setTime(10, 30);

            return Carbon::withTestNow($fecha, function () use ($cli, $prod, $cant, $condKey, $cuotas, $extras, $tipoDoc, $aprobarSiPendiente, $facturacion, $creditoService) {
                $venta = $facturacion->procesarVenta([
                    'cliente_id' => $cli->id,
                    'vendedor_id' => $cli->vendedor_id,
                    'bodega_id' => $this->bodegas[0]->id,
                    'tipo_documento' => $tipoDoc,
                    'condicion_operacion' => '2',
                    'condiciones_credito' => array_replace([
                        'condicion_credito_id' => $this->condiciones[$condKey]->id,
                        'numero_cuotas' => $cuotas,
                        'fecha_primera_cuota' => now()->addMonthNoOverflow()->toDateString(),
                        'cartera_id' => $cli->cartera_id,
                        'politica_cobro_id' => $this->politicas['estandar']->id,
                        'dui_verificado' => true,
                        'referencia_verificada' => true,
                    ], $extras),
                ], [['producto_id' => $prod->id, 'cantidad' => $cant, 'precio_unitario' => $prod->precio_venta]], $this->admin->id);

                if ($venta->credito) {
                    $credito = $venta->credito;
                    if ($aprobarSiPendiente && $credito->estado === 'pendiente_aprobacion') {
                        $credito = $creditoService->aprobarCredito($credito, 'Aprobación tras verificación de identidad y capacidad de pago.', $this->admin->id);
                    }
                    $credito->update(['calculo_interes' => 'historico']);
                    if ($credito->estado === 'vigente') {
                        $creditoService->generarPlanPago($credito);
                    }
                    $this->creditosCreados[] = $credito;

                    return $credito;
                }

                return null;
            });
        };

        $pagar = function (Credito $c, float $monto, string $forma = 'efectivo', ?Carbon $fecha = null) use ($creditoService) {
            Carbon::withTestNow($fecha ?? now(), fn () => $creditoService->procesarPago($c, [
                'monto' => $monto,
                'forma_pago' => $forma,
                'fecha_pago' => today()->toDateString(),
                'referencia' => strtoupper($forma) . '-' . rand(10000, 99999),
                'observaciones' => 'Abono recibido en caja central El Tablazo.',
                'recibido_por' => $this->admin->id,
            ]));
        };

        $marcarMora = function (Credito $c) use ($creditoService, $incobrableService) {
            $creditoService->calcularMora($c);
            foreach ($c->cuotas()->get() as $cuota) {
                if ($cuota->fecha_vencimiento->lt(today()) && $cuota->saldo_por_pagar > 0 && $cuota->estado === 'pendiente') {
                    $cuota->update(['estado' => 'vencida']);
                }
            }
            if ($c->cuotas()->where('fecha_vencimiento', '<', today())->where('estado', '!=', 'pagada')->exists()) {
                $c->update(['estado' => 'vencido']);
            }
            $incobrableService->clasificarCliente($c->cliente, $this->admin->id);
        };

        // 1-4: Créditos vigentes al día dentro de ventana de pronto pago (2/10, neto 30)
        for ($i = 0; $i < 4; $i++) {
            $crearOp($this->clientesNaturales[$i], $prodKeys[$i], 1, 'PRONTO_PAGO', 1, 3);
        }

        // 5-8: Créditos vigentes con cuotas mensuales y abonos parciales (efectivo, transferencia, tarjeta, cheque)
        $formas = ['efectivo', 'transferencia', 'tarjeta', 'cheque'];
        for ($i = 4; $i < 8; $i++) {
            $c = $crearOp($this->clientesNaturales[$i], $prodKeys[$i], 1, 'MENSUAL_SIN_INTERES', 6, 20);
            $pagar($c, 100.00, $formas[$i - 4], today()->subDays(5));
        }

        // 9-11: Créditos con interés 18% anual
        for ($i = 8; $i < 11; $i++) {
            $c = $crearOp($this->clientesNaturales[$i], $prodKeys[$i], 1, 'CON_INTERES_18', 12, 45);
            $pagar($c, 25.00, 'transferencia', today()->subDays(10));
        }

        // 12-13: Créditos quincenal y semanal
        $crearOp($this->clientesNaturales[11], 'DOR-001', 1, 'QUINCENAL', 6, 12);
        $crearOp($this->clientesNaturales[12], 'ELC-003', 1, 'SEMANAL', 12, 5);

        // 14-15: Créditos cancelados / liquidados al 100%
        for ($i = 13; $i < 15; $i++) {
            $c = $crearOp($this->clientesNaturales[$i], 'COM-002', 1, 'MENSUAL_SIN_INTERES', 3, 90);
            $saldo = round((float) $c->cuotas()->get()->sum('saldo_por_pagar'), 2);
            $pagar($c, $saldo, 'efectivo', today()->subDays(15));
        }

        // 16-22: Créditos en mora en distintos tramos (Cat A: 1-30d, Cat B: 31-60d, Cat C: 61-90d, Cat D: >90d)
        $moraAntiguedades = [40, 50, 75, 85, 105, 115, 145];
        foreach ($moraAntiguedades as $idx => $ant) {
            $c = $crearOp($this->clientesNaturales[15 + $idx], $prodKeys[16 + $idx], 1, 'CON_INTERES_18', 6, $ant);
            $marcarMora($c);
            if ($idx % 2 === 0) {
                $pagar($c, 25.00, 'efectivo', today()->subDays(5));
            }
        }

        // 23-24: Créditos pendientes de aprobación y rechazado
        $crearOp($this->clientesNaturales[22], 'LBL-002', 1, 'CON_FIADOR', 12, 2, [], '01', false);
        $rechazado = $crearOp($this->clientesNaturales[23], 'COM-005', 1, 'CON_FIADOR', 12, 4, [], '01', false);
        $creditoService->rechazarCredito($rechazado, 'Capacidad de pago comprometida; relación cuota/ingreso supera el 45%.', $this->admin->id);

        // 25: Crédito aprobado manualmente con Fiador Solidario
        $fiadorData = [
            'nombre' => 'Miguel Ángel Santamaría López',
            'dui' => $this->dui(++$this->duiBase),
            'telefono' => '7899-4411',
            'direccion' => 'Col. Zacamil, Mejicanos, San Salvador',
            'observaciones' => 'Fiador solidario con constancia de salario verificada.',
        ];
        $conFiador = $crearOp($this->clientesNaturales[24], 'MUE-003', 1, 'CON_FIADOR', 12, 10, [
            'dui_verificado' => true,
            'referencia_verificada' => true,
            'fiador' => $fiadorData,
        ], '01', false);
        $creditoService->aprobarCredito($conFiador, 'Expediente completo, DUI y fiador solidario verificados.', $this->admin->id);

        // 26-27: Créditos incobrables y reactivado
        $incob = $crearOp($this->clientesNaturales[25], 'ELC-002', 1, 'CON_INTERES_18', 6, 220);
        $marcarMora($incob);
        $incobrableService->declararIncobrable($incob, 'Agotadas gestiones administrativas y visitas presenciales sin respuesta.', $this->admin->id);

        $reactivado = $crearOp($this->clientesNaturales[26], 'LBL-001', 1, 'MENSUAL_SIN_INTERES', 6, 190);
        Carbon::withTestNow(today()->subDays(5), function () use ($reactivado, $incobrableService, $marcarMora) {
            $marcarMora($reactivado);
            $incobrableService->declararIncobrable($reactivado, 'Traslado preventivo por falta de contacto temporal.', $this->admin->id);
        });
        $incobrableService->reactivarCredito($reactivado, 'Cliente se presentó a sucursal y firmó convenio de abonos.', $this->admin->id);
        $marcarMora($reactivado);
        $pagar($reactivado, 120.00, 'transferencia');

        // 28: Crédito Refinanciado + Nuevo crédito por refinanciamiento
        $originalRef = $crearOp($this->clientesNaturales[27], 'DOR-003', 1, 'CON_INTERES_18', 6, 150);
        $marcarMora($originalRef);
        $interesPend = (float) $originalRef->cuotas()->sum('interes');
        $montoNuevo = round((float) $originalRef->saldo_actual + $interesPend + (float) $originalRef->fresh()->mora_acumulada, 2);
        $nuevoRef = $originalRef->replicate();
        $nuevoRef->fill([
            'numero' => Credito::generarNumero(),
            'venta_id' => null,
            'monto_original' => $montoNuevo,
            'saldo_actual' => $montoNuevo,
            'interes_acumulado' => 0,
            'mora_acumulada' => 0,
            'dias_mora' => 0,
            'estado' => 'vigente',
            'fecha_solicitud' => today(),
            'fecha_aprobacion' => today(),
            'fecha_cancelacion' => null,
            'fecha_primera_cuota' => today()->addMonthNoOverflow(),
            'fecha_vencimiento' => $creditoService->calcularFechaVencimiento(today()->addMonthNoOverflow(), 12, 'mensual', true),
            'numero_cuotas' => 12,
            'aprobado_por' => $this->admin->id,
            'observaciones' => 'Crédito reestructurado por convenio de refinanciamiento.',
        ])->save();
        $creditoService->generarPlanPago($nuevoRef);
        $originalRef->update(['estado' => 'refinanciado']);
        Refinanciamiento::create([
            'credito_original_id' => $originalRef->id,
            'credito_nuevo_id' => $nuevoRef->id,
            'saldo_anterior' => $originalRef->saldo_actual,
            'nuevo_monto' => $montoNuevo,
            'intereses_pendientes' => $interesPend,
            'motivo' => 'Reestructuración de plazo a 12 meses por reducción temporal de ingresos del cliente.',
            'fecha' => today(),
            'aprobado_por' => $this->admin->id,
        ]);
        $this->creditosCreados[] = $nuevoRef;

        // 29-31: Créditos con Embargos (activo, ejecutado, liberado)
        foreach (['activo', 'ejecutado', 'liberado'] as $eIdx => $eEstado) {
            $cEmb = $crearOp($this->clientesNaturales[28 + $eIdx], 'MUE-001', 1, 'CON_INTERES_18', 6, 175 + ($eIdx * 10));
            $marcarMora($cEmb);
            Embargo::create([
                'credito_id' => $cEmb->id,
                'fecha_embargo' => today()->subDays(15),
                'descripcion_bienes' => 'Juego de sala esquinero y televisor de 55 pulgadas en garantía judicial.',
                'valor_estimado' => 650.00,
                'estado' => $eEstado,
                'registrado_por' => $this->admin->id,
                'observaciones' => "Proceso ejecutivo mercantil en estado {$eEstado}.",
            ]);
        }

        // 32-34: Créditos Corporativos CCF (03) a Clientes Jurídicos
        foreach (array_slice($this->clientesJuridicos, 0, 3) as $jIdx => $emp) {
            $crearOp($emp, 'OFI-001', 3, 'PRONTO_PAGO', 1, 5 + ($jIdx * 12), [
                'politica_cobro_id' => $this->politicas['corporativa']->id,
            ], '03');
        }

        // Ventas adicionales al contado (Ticket TL y Factura FCF 01) para superar 35 ventas reales
        for ($v = 0; $v < 6; $v++) {
            $cli = $this->clientesNaturales[$v];
            $prod = $this->productos[$prodKeys[20 + $v]];
            $facturacion->procesarVenta([
                'cliente_id' => $cli->id,
                'vendedor_id' => $cli->vendedor_id,
                'bodega_id' => $this->bodegas[0]->id,
                'tipo_documento' => $v % 2 === 0 ? '01' : 'TL',
                'condicion_operacion' => '1',
            ], [['producto_id' => $prod->id, 'cantidad' => 1, 'precio_unitario' => $prod->precio_venta]], $this->admin->id);
        }
    }

    private function secuenciaYNotificacionesReales(): void
    {
        $secuenciaService = app(CobranzaSecuenciaService::class);
        $notifService = app(CobranzaNotificacionService::class);
        $vendedorService = app(VendedorService::class);

        $etapas = ['notificacion_escrita', 'llamada', 'visita', 'agencia_cobranza', 'recurso_legal'];
        $canales = ['correo', 'llamada', 'notificacion_escrita', 'visita'];
        $respuestas = [
            'pendiente_respuesta',
            'contesto_llamada',
            'respondio_correo',
            'promesa_pago',
            'solicita_prorroga',
            'no_contesto',
            'se_niega_pagar',
            'contacto_invalido',
        ];
        $tiposNotif = ['cobro_pendiente', 'cobro_vencido', 'pago_realizado', 'aviso_secuencia'];

        // Ubicar los créditos en las 5 etapas oficiales de la secuencia
        $creditosActivos = Credito::whereIn('estado', ['vigente', 'vencido', 'incobrable'])
            ->with('cliente')
            ->orderBy('id')
            ->get();

        foreach ($creditosActivos as $idx => $credito) {
            $etapa = match (true) {
                $credito->estado === 'incobrable' => 'recurso_legal',
                $credito->dias_mora > 90 => 'recurso_legal',
                $credito->dias_mora > 60 => 'agencia_cobranza',
                $credito->dias_mora > 30 => 'visita',
                $credito->dias_mora > 10 => 'llamada',
                default => $etapas[$idx % 2],
            };

            $agencia = $etapa === 'agencia_cobranza' ? 'Recuperadora Salvadoreña de Carteras S.A. de C.V.' : null;
            $refLegal = $etapa === 'recurso_legal' ? 'Juzgado 2° de lo Mercantil — Exp. ' . (100 + $idx) . '-2026' : null;

            $secuenciaService->escalar(
                $credito,
                $etapa,
                "Clasificación en etapa {$etapa} según días de mora ({$credito->dias_mora} d.) y seguimiento de cartera.",
                $this->gerenteCobros,
                $agencia,
                $refLegal
            );
        }

        // Generar 35 notificaciones reales cubriendo todos los canales, tipos y estados de respuesta
        $totalNotif = 35;
        for ($i = 0; $i < $totalNotif; $i++) {
            $credito = $creditosActivos[$i % $creditosActivos->count()];
            $cliente = $credito->cliente;
            $canal = $canales[$i % count($canales)];
            $tipo = $tiposNotif[$i % count($tiposNotif)];
            $respuesta = $respuestas[$i % count($respuestas)];

            $destinatario = $canal === 'correo'
                ? ($cliente->email ?? 'cliente@eltablazo.com.sv')
                : ($cliente->celular ?? $cliente->telefono ?? '7000-0000');

            $asunto = match ($tipo) {
                'cobro_pendiente' => "Recordatorio preventivo de cuota — Crédito {$credito->numero}",
                'cobro_vencido' => "Aviso de mora ({$credito->dias_mora} días) — Crédito {$credito->numero}",
                'pago_realizado' => "Confirmación de abono recibido — Crédito {$credito->numero}",
                'aviso_secuencia' => "Notificación formal de escalamiento — Crédito {$credito->numero}",
            };

            $mensaje = match ($tipo) {
                'cobro_pendiente' => "Estimado(a) {$cliente->nombre}, le recordamos cordialmente el próximo vencimiento de su cuota comercial en El Tablazo por saldo actual de \${$credito->saldo_actual}.",
                'cobro_vencido' => "Estimado(a) {$cliente->nombre}, su crédito {$credito->numero} registra {$credito->dias_mora} días de mora. Agradecemos realizar su abono a la brevedad.",
                'pago_realizado' => "Estimado(a) {$cliente->nombre}, confirmamos la recepción de su pago en caja. Su saldo actual es de \${$credito->saldo_actual}. ¡Gracias por su puntualidad!",
                'aviso_secuencia' => "Por medio de la presente le notificamos formalmente que su cuenta {$credito->numero} se encuentra en gestión de cobranza escalonada.",
            };

            $datosNotif = [
                'cliente_id' => $cliente->id,
                'credito_id' => $credito->id,
                'tipo_notificacion' => $tipo,
                'canal' => $canal,
                'destinatario_contacto' => $destinatario,
                'asunto' => $asunto,
                'mensaje' => $mensaje,
                'estado_respuesta' => $respuesta,
                'notas_respuesta' => $respuesta === 'pendiente_respuesta'
                    ? null
                    : "Seguimiento registrado: estado '{$respuesta}' tras contacto con el cliente.",
            ];

            if ($respuesta === 'promesa_pago') {
                $datosNotif['fecha_compromiso'] = today()->addDays(3 + ($i % 5))->toDateString();
                $datosNotif['monto_compromiso'] = min(150.00, max(25.00, (float) $credito->saldo_actual));
            }

            $notifService->registrarNotificacion($datosNotif, $this->agenteCobros);
        }

        // Generar 30 gestiones de cobro inmutables en gestiones_cobro
        $mediosGestion = ['telefono', 'visita', 'mensaje', 'correo', 'oficina'];
        $resultadosGestion = ['contactado', 'promesa_pago', 'sin_respuesta', 'se_niega', 'datos_incorrectos'];

        for ($g = 0; $g < 30; $g++) {
            $credito = $creditosActivos[$g % $creditosActivos->count()];
            if (! $credito->vendedor_id) {
                continue;
            }
            $res = $resultadosGestion[$g % count($resultadosGestion)];
            $datosG = [
                'medio' => $mediosGestion[$g % count($mediosGestion)],
                'resultado' => $res,
                'notas' => "Gestión de cobro #{$g} documentada sobre crédito {$credito->numero} con saldo pendiente.",
            ];
            if ($res === 'promesa_pago') {
                $datosG['fecha_compromiso'] = today()->addDays(2 + ($g % 7))->toDateString();
                $datosG['monto_compromiso'] = min(100.00, max(10.00, (float) $credito->saldo_actual));
            }
            $vendedorService->registrarGestion($credito, $datosG, $this->agenteCobros);
        }
    }

    private function activosFijosReales(): void
    {
        $inst = Institucion::create(['codigo' => 'ET01', 'nombre' => 'El Tablazo S.A. de C.V.']);
        $uAdmin = Unidad::create(['institucion_id' => $inst->id, 'codigo' => 'ADM', 'nombre' => 'Administración y Finanzas']);
        $uOps = Unidad::create(['institucion_id' => $inst->id, 'codigo' => 'OPS', 'nombre' => 'Operaciones y Reparto']);
        $uTenda = Unidad::create(['institucion_id' => $inst->id, 'codigo' => 'VEN', 'nombre' => 'Sala de Ventas']);

        $catEdif = CategoriaActivo::create(['codigo' => 'EDIF', 'nombre' => 'Edificaciones', 'porcentaje_depreciacion' => 5.00]);
        $catMaq = CategoriaActivo::create(['codigo' => 'MAQU', 'nombre' => 'Maquinaria y Taller', 'porcentaje_depreciacion' => 20.00]);
        $catVeh = CategoriaActivo::create(['codigo' => 'VEHI', 'nombre' => 'Vehículos de Reparto', 'porcentaje_depreciacion' => 25.00]);
        $catOtro = CategoriaActivo::create(['codigo' => 'OTRO', 'nombre' => 'Mobiliario y Equipo de Cómputo', 'porcentaje_depreciacion' => 50.00]);

        $service = app(ActivoFijoService::class);
        $unidades = [$uAdmin, $uOps, $uTenda];

        // 30 Activos Fijos reales de la mueblería
        $activosLista = [
            ['Local Comercial Centro San Salvador', 'edificaciones', $catEdif, 120000, 12000, 0, false, 36],
            ['Bodega Industrial Apopa', 'edificaciones', $catEdif, 85000, 8500, 0, false, 24],
            ['Camión Repartidor Isuzu ELF 2024', 'vehiculos', $catVeh, 34000, 3400, 0, false, 18],
            ['Camión Repartidor Hino Dutro 2022', 'vehiculos', $catVeh, 28000, 2800, 2, false, 14],
            ['Pickup Toyota Hilux 4x4 Supervisión', 'vehiculos', $catVeh, 31500, 3150, 1, false, 12],
            ['Panel Hyundai H-100 Entregas Rápidas', 'vehiculos', $catVeh, 19500, 1950, 3, false, 12],
            ['Motocicleta Honda XR150 Cobranzas #1', 'vehiculos', $catVeh, 2800, 280, 0, false, 10],
            ['Motocicleta Honda XR150 Cobranzas #2', 'vehiculos', $catVeh, 2800, 280, 0, false, 10],
            ['Motocicleta Suzuki GN125 Cobranzas #3', 'vehiculos', $catVeh, 1950, 195, 4, false, 8],
            ['Sierra Escuadradora Industrial SCM', 'maquinaria', $catMaq, 8900, 890, 0, true, 16],
            ['Enchapadora de Cantos Automática', 'maquinaria', $catMaq, 7400, 740, 0, true, 14],
            ['Compresor de Aire Industrial 100 Gal', 'maquinaria', $catMaq, 1850, 185, 0, false, 12],
            ['Montacargas Eléctrico Bodega Central', 'maquinaria', $catMaq, 14500, 1450, 1, true, 12],
            ['Torno Copiador para Madera', 'maquinaria', $catMaq, 3200, 320, 0, false, 12],
            ['Lijadora de Banda Ancha Taller', 'maquinaria', $catMaq, 4100, 410, 0, false, 12],
            ['Cabina de Pintura y Barnizado', 'maquinaria', $catMaq, 5600, 560, 0, false, 12],
            ['Servidor Dell PowerEdge T350 ERP', 'otros_muebles', $catOtro, 3800, 380, 0, false, 12],
            ['Laptop Dell Latitude Gerencia General', 'otros_muebles', $catOtro, 1450, 145, 0, false, 10],
            ['PC Escritorio Caja Facturación #1', 'otros_muebles', $catOtro, 850, 85, 0, false, 12],
            ['PC Escritorio Caja Facturación #2', 'otros_muebles', $catOtro, 850, 85, 0, false, 12],
            ['PC Escritorio Atención al Cliente', 'otros_muebles', $catOtro, 820, 82, 0, false, 12],
            ['PC Escritorio Departamento de Cobros', 'otros_muebles', $catOtro, 850, 85, 0, false, 12],
            ['Impresora Térmica Epson TM-T88VI #1', 'otros_muebles', $catOtro, 380, 38, 0, false, 12],
            ['Impresora Multifuncional Epson L6270', 'otros_muebles', $catOtro, 460, 46, 0, false, 10],
            ['Aire Acondicionado Inverter 24000 BTU', 'otros_muebles', $catOtro, 1100, 110, 0, false, 12],
            ['Sistema de Cámaras CCTV 16 Canales', 'otros_muebles', $catOtro, 1650, 165, 0, false, 12],
            ['Estantería Metálica Pesada Bodega (Set)', 'otros_muebles', $catOtro, 4200, 420, 0, false, 15],
            ['Planta Eléctrica de Emergencia 15KW', 'maquinaria', $catMaq, 4900, 490, 0, false, 12],
            ['Escritorio Antiguo Recepción (Vendido)', 'otros_muebles', $catOtro, 450, 45, 0, false, 24],
            ['Impresora Matriz Puntos Legacy (Botada)', 'otros_muebles', $catOtro, 320, 32, 0, false, 30],
        ];

        $ids = [];
        foreach ($activosLista as $idx => $a) {
            [$nom, $clase, $cat, $val, $res, $usadoAnios, $importada, $meses] = $a;
            $fecha = today()->startOfMonth()->subMonthsNoOverflow($meses)->addDays(5)->toDateString();
            $activo = $service->registrarActivo([
                'unidad_id' => $unidades[$idx % 3]->id,
                'categoria_id' => $cat->id,
                'nombre' => $nom,
                'descripcion' => "Activo fijo operativo de El Tablazo ({$clase}).",
                'clase_fiscal' => $clase,
                'fecha_adquisicion' => $fecha,
                'fecha_inicio_uso' => $fecha,
                'valor_adquisicion' => $val,
                'valor_residual' => $res,
                'es_usado' => $usadoAnios > 0,
                'anios_uso_previo' => $usadoAnios,
                'valor_bien_nuevo' => $usadoAnios > 0 ? round($val * 1.4, 2) : null,
                'maquinaria_importada_exenta' => $importada,
                'valor_aduana' => $importada ? $val : null,
            ]);
            $ids[$idx] = $activo->id;
        }

        // Calcular depreciaciones de los últimos 6 meses para poblar tabla depreciacions
        for ($m = 6; $m >= 1; $m--) {
            $service->calcularDepreciacionMasiva(today()->startOfMonth()->subMonthsNoOverflow($m), $ids);
        }

        // Dar de baja los últimos 2 activos de ejemplo
        $service->desincorporarActivo($ids[28], 'vendido', 'Venta directa por renovación de mobiliario de recepción.');
        $service->desincorporarActivo($ids[29], 'botado', 'Equipo obsoleto e irreparable tras fin de vida útil.');
    }

    private function configuracionYEventosDte(): void
    {
        ConfiguracionDTE::create([
            'nit' => $this->nit(500),
            'nrc' => '1954321',
            'nombre_comercial' => 'Mueblería El Tablazo S.A. de C.V.',
            'actividad_economica' => '47591',
            'url_firmador' => 'http://localhost:8113',
            'ambiente' => '00',
        ]);

        // Simular una venta en contingencia y una invalidación
        $ventaContingencia = Venta::where('tipo_documento', '01')->first();
        if ($ventaContingencia) {
            $lote = LoteContingencia::create([
                'codigo_lote' => (string) Str::uuid(),
                'fecha_transmision' => today(),
                'hora_transmision' => now()->toTimeString(),
                'estado' => 'pendiente',
                'motivo_contingencia' => 'Interrupción temporal de conectividad en sucursal.',
            ]);
            $ventaContingencia->update([
                'estado_dte' => 'contingencia',
                'lote_contingencia_id' => $lote->id,
                'mensaje_mh' => 'Documento en lote de contingencia pendiente de transmisión.',
            ]);
        }

        $ventaInvalidada = Venta::where('tipo_documento', 'TL')->latest('id')->first();
        if ($ventaInvalidada) {
            EventoInvalidacion::create([
                'venta_id' => $ventaInvalidada->id,
                'codigo_generacion' => $ventaInvalidada->codigo_generacion,
                'sello_recepcion' => 'MH-SIMULACION-LOCAL-001',
                'tipo_documento_anulado' => 1,
                'motivo_invalidacion' => 2,
                'estado' => 'pendiente',
                'responsable_nit' => str_replace('-', '', $this->nit(500)),
            ]);
        }
    }

    private function expedientesDocumentalesReales(): void
    {
        $servicio = app(ExpedienteService::class);
        $creditos = Credito::with(['cliente', 'fiadores'])->take(6)->get();

        $subirPdf = function (Credito $credito, string $categoria, string $nota, string $estado = 'validado', $fiador = null) use ($servicio) {
            $ruta = tempnam(sys_get_temp_dir(), 'et-doc-');
            file_put_contents($ruta, Pdf::loadHTML("<h2>El Tablazo — Respaldo Documental</h2><p>Categoría: {$categoria}</p><p>Referencia: {$nota}</p>")->output());
            try {
                $doc = $servicio->subir(
                    $credito->cliente,
                    $fiador || in_array($categoria, ['solicitud', 'contrato']) ? $credito : null,
                    $fiador,
                    new UploadedFile($ruta, "{$categoria}_{$credito->numero}.pdf", 'application/pdf', null, true),
                    ['categoria' => $categoria, 'notas' => $nota, 'fecha_emision' => today()->subMonths(3)->toDateString()],
                    $this->admin
                );
                if ($estado !== 'pendiente') {
                    $servicio->revisar($doc, $estado, 'Documento verificado en archivo físico y digital.', $this->admin);
                }
            } finally {
                @unlink($ruta);
            }
        };

        foreach ($creditos as $idx => $credito) {
            $estadoDoc = $idx === 0 ? 'pendiente' : 'validado';
            $subirPdf($credito, 'dui_completo', "DUI frente y vuelto — {$credito->cliente->nombre}", $estadoDoc);
            $subirPdf($credito, 'domicilio', "Recibo de energía eléctrica — {$credito->cliente->nombre}", $estadoDoc);
            $subirPdf($credito, 'solicitud', "Solicitud de crédito firmada — {$credito->numero}", $estadoDoc);
            $subirPdf($credito, 'contrato', "Pagaré y contrato comercial — {$credito->numero}", $estadoDoc);

            if ($fiador = $credito->fiadores->first()) {
                $subirPdf($credito, 'dui_completo', "DUI Fiador — {$fiador->nombre}", 'validado', $fiador);
                $subirPdf($credito, 'fianza', "Documento de fianza solidaria — {$fiador->nombre}", 'validado', $fiador);
            }
        }
    }

    private function dui(int $numero): string
    {
        $base = sprintf('%08d', $numero);
        $suma = 0;
        foreach (str_split($base) as $i => $digito) {
            $suma += (int) $digito * (9 - $i);
        }

        return $base . '-' . ((10 - $suma % 10) % 10);
    }

    private function nit(int $secuencia): string
    {
        $base = '0614150595' . sprintf('%03d', $secuencia);
        $suma = 0;
        foreach ([2, 7, 6, 5, 4, 3, 2, 7, 6, 5, 4, 3, 2] as $i => $peso) {
            $suma += (int) $base[$i] * $peso;
        }
        $residuo = $suma % 11;
        $control = $residuo > 1 ? 11 - $residuo : 0;

        return substr($base, 0, 4) . '-' . substr($base, 4, 6) . '-' . substr($base, 10, 3) . '-' . $control;
    }
}
