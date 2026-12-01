<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const ESTADOS = ['pendiente_aprobacion', 'aprobado', 'vigente', 'vencido', 'incobrable', 'refinanciado', 'cancelado', 'rechazado'];
    private const TABLAS = ['operaciones_cartera', 'operacion_cartera_detalles', 'operacion_cartera_asientos', 'operacion_cartera_cierres'];

    public function up(): void
    {
        $this->estados([...self::ESTADOS, 'cedido']);
        Schema::create('operaciones_cartera', function (Blueprint $t) {
            $t->id();
            $t->enum('tipo', ['gestion', 'venta']);
            $t->date('fecha_operacion');
            $t->string('contraparte', 180);
            $t->string('nit', 20)->nullable();
            $t->string('nrc', 20)->nullable();
            $t->string('dui', 10)->nullable();
            $t->string('referencia_documental', 180);
            $t->string('referencia_contable', 180)->nullable();
            $t->string('referencia_fiscal', 180)->nullable();
            $t->enum('contraprestacion', ['cobrada', 'por_cobrar'])->nullable();
            $t->text('observaciones')->nullable();
            foreach (['nominal', 'pactado', 'bruto', 'reserva', 'neto', 'resultado', 'ajuste_fiscal'] as $campo) {
                $t->decimal($campo, 16, 2)->default(0);
            }
            $t->foreignId('usuario_id')->constrained('users')->restrictOnDelete();
            $t->string('usuario_nombre');
            $t->timestamp('created_at')->useCurrent();
            $t->index(['tipo', 'fecha_operacion']);
        });
        Schema::create('operacion_cartera_detalles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('operacion_id')->constrained('operaciones_cartera')->restrictOnDelete();
            $t->foreignId('cuenta_id')->constrained('cuentas_incobrables')->restrictOnDelete();
            $t->foreignId('credito_id')->constrained('creditos')->restrictOnDelete();
            $t->boolean('venta');
            $t->json('snapshot');
            $t->string('referencia_notificacion', 180)->nullable();
            foreach (['nominal', 'pactado', 'bruto', 'reserva', 'neto', 'resultado', 'ajuste_fiscal'] as $campo) {
                $t->decimal($campo, 14, 2)->default(0);
            }
            $t->unique(['operacion_id', 'cuenta_id']);
            $t->index('cuenta_id');
        });
        Schema::create('operacion_cartera_asientos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('operacion_id')->constrained('operaciones_cartera')->restrictOnDelete();
            $t->string('cuenta', 60);
            $t->decimal('debe', 16, 2)->default(0);
            $t->decimal('haber', 16, 2)->default(0);
            $t->unique(['operacion_id', 'cuenta']);
        });
        Schema::create('operacion_cartera_cierres', function (Blueprint $t) {
            $t->id();
            $t->foreignId('operacion_id')->unique()->constrained('operaciones_cartera')->restrictOnDelete();
            $t->foreignId('usuario_id')->constrained('users')->restrictOnDelete();
            $t->string('usuario_nombre');
            $t->text('motivo');
            $t->timestamp('created_at')->useCurrent();
        });
        if (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement('CREATE UNIQUE INDEX cartera_credito_vendido_unico ON operacion_cartera_detalles (credito_id) WHERE venta');
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared("CREATE OR REPLACE FUNCTION erp_cartera_inmutable() RETURNS trigger AS $$ BEGIN RAISE EXCEPTION 'El historial de cesiones solo permite agregar registros'; END; $$ LANGUAGE plpgsql");
            foreach (self::TABLAS as $tabla) {
                DB::statement("CREATE TRIGGER impedir_cambios BEFORE UPDATE OR DELETE ON {$tabla} FOR EACH ROW EXECUTE FUNCTION erp_cartera_inmutable()");
            }
        } elseif (DB::getDriverName() === 'sqlite') {
            foreach (self::TABLAS as $tabla) {
                foreach (['UPDATE', 'DELETE'] as $evento) {
                    DB::statement("CREATE TRIGGER {$tabla}_{$evento} BEFORE {$evento} ON {$tabla} BEGIN SELECT RAISE(ABORT, 'El historial de cesiones solo permite agregar registros'); END");
                }
            }
        }
        $permiso = Permission::findOrCreate('incobrables.ceder', 'web');
        foreach (['super-admin', 'admin', 'cobros-manager', 'qa-admin', 'qa-gerente'] as $nombre) {
            Role::where('name', $nombre)->where('guard_name', 'web')->first()?->givePermissionTo($permiso);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (DB::table('operaciones_cartera')->exists() || DB::table('creditos')->where('estado', 'cedido')->exists()) {
            throw new RuntimeException('Conserve el historial de cesiones antes de revertir esta migración.');
        }
        foreach (array_reverse(self::TABLAS) as $tabla) {
            Schema::dropIfExists($tabla);
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP FUNCTION erp_cartera_inmutable()');
        }
        $this->estados(self::ESTADOS);
        Permission::where('name', 'incobrables.ceder')->where('guard_name', 'web')->first()?->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function estados(array $estados): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $lista = implode("','", $estados);
            DB::statement('ALTER TABLE creditos DROP CONSTRAINT creditos_estado_check');
            DB::statement("ALTER TABLE creditos ADD CONSTRAINT creditos_estado_check CHECK (estado IN ('{$lista}'))");
        } else {
            Schema::table('creditos', fn (Blueprint $t) => $t->enum('estado', $estados)->default('pendiente_aprobacion')->change());
        }
    }
};
