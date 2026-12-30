<?php

use App\Support\BaseDeDatos\Restricciones;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// docs/modelo-datos.md §14 (gastos). Un gasto pagado en efectivo desde la caja
// queda ligado a la sesión y descuenta del efectivo esperado al cerrar.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categoria_gasto', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->string('nombre', 80);
            $t->string('tipo', 10);
            $t->boolean('activo')->default(true);
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->unique(['empresa_id', 'nombre']);
        });
        Restricciones::valoresPermitidos('categoria_gasto', 'tipo', ['fijo', 'variable']);

        Schema::create('gasto', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('sede_id')->constrained('sede')->restrictOnDelete();
            $t->foreignId('categoria_id')->constrained('categoria_gasto')->restrictOnDelete();
            $t->string('proveedor_ruc', 11)->nullable();
            $t->string('proveedor_nombre', 150);
            $t->string('descripcion', 255)->nullable();
            $t->string('tipo_comprobante', 20);
            $t->string('serie', 20)->nullable();
            $t->string('numero', 20)->nullable();
            $t->date('emitido_el');
            $t->char('moneda', 3)->default('PEN');
            $t->decimal('subtotal', 12, 2);
            $t->decimal('igv', 12, 2)->default(0);
            $t->decimal('total', 12, 2);
            $t->string('forma_pago', 20);
            $t->date('pagado_el')->nullable();
            $t->string('estado', 10);
            $t->foreignId('sesion_caja_id')->nullable()->constrained('sesion_caja')->restrictOnDelete();
            $t->string('documento_ruta', 512)->nullable();
            $t->foreignId('usuario_id')->constrained('usuario')->restrictOnDelete();
            $t->text('motivo_anulacion')->nullable();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->index(['empresa_id', 'emitido_el']);
        });
        Restricciones::valoresPermitidos('gasto', 'tipo_comprobante', ['factura', 'boleta', 'recibo_honorarios', 'nota_credito', 'sin_comprobante']);
        Restricciones::valoresPermitidos('gasto', 'estado', ['registrado', 'pagado', 'anulado']);
        Restricciones::valoresPermitidos('gasto', 'forma_pago', ['efectivo', 'tarjeta', 'transferencia', 'billetera']);
        DB::statement('ALTER TABLE gasto ADD CONSTRAINT gasto_total_cuadra CHECK (total = subtotal + igv AND subtotal >= 0 AND igv >= 0 AND total > 0)');
        DB::statement("ALTER TABLE gasto ADD CONSTRAINT gasto_anulado_con_motivo CHECK (estado <> 'anulado' OR length(trim(coalesce(motivo_anulacion, ''))) > 0)");
        DB::statement("ALTER TABLE gasto ADD CONSTRAINT gasto_caja_solo_efectivo CHECK (sesion_caja_id IS NULL OR forma_pago = 'efectivo')");

        // El efectivo sale de una caja abierta de la misma sede, y un gasto de una caja
        // ya cerrada no se modifica (el arqueo de esa caja no puede cambiar después).
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION gasto_respeta_caja() RETURNS trigger AS $$
            DECLARE
                s record;
            BEGIN
                IF TG_OP <> 'INSERT' AND OLD.sesion_caja_id IS NOT NULL THEN
                    IF (SELECT estado FROM sesion_caja WHERE id = OLD.sesion_caja_id) = 'cerrada' THEN
                        RAISE EXCEPTION 'el gasto pertenece a una caja cerrada y no se modifica (CLAUDE.md 2.15)' USING ERRCODE = 'P0001';
                    END IF;
                END IF;
                IF TG_OP = 'DELETE' THEN
                    RETURN OLD;
                END IF;
                IF NEW.sesion_caja_id IS NOT NULL AND (TG_OP = 'INSERT' OR NEW.sesion_caja_id IS DISTINCT FROM OLD.sesion_caja_id) THEN
                    SELECT estado, sede_id INTO s FROM sesion_caja WHERE id = NEW.sesion_caja_id;
                    IF s.estado <> 'abierta' OR s.sede_id <> NEW.sede_id THEN
                        RAISE EXCEPTION 'la sesión de caja no está abierta en esta sede (CLAUDE.md 2.15)' USING ERRCODE = 'P0001';
                    END IF;
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER gasto_respeta_caja BEFORE INSERT OR UPDATE OR DELETE ON gasto
                FOR EACH ROW EXECUTE FUNCTION gasto_respeta_caja();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('gasto');
        Schema::dropIfExists('categoria_gasto');
        Restricciones::eliminarFuncion('gasto_respeta_caja');
    }
};
