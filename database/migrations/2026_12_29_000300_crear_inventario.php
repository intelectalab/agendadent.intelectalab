<?php

use App\Support\BaseDeDatos\Restricciones;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// docs/modelo-datos.md §5 (producto, lote, movimiento_inventario). Por ahora el lote
// vive en la sede; los subalmacenes (§17) llegan después.
// El stock de un lote solo cambia por movimientos, que son de solo agregar, y nunca
// queda negativo: lo garantiza la base de datos.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('producto', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->string('codigo', 30)->nullable();
            $t->string('nombre', 150);
            $t->string('unidad_medida', 20);
            $t->decimal('stock_minimo', 12, 2)->default(0);
            $t->boolean('controlado')->default(false);
            $t->boolean('requiere_receta')->default(false);
            $t->string('digemid_codigo', 30)->nullable();
            $t->boolean('activo')->default(true);
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->unique(['empresa_id', 'nombre']);
        });
        DB::statement('ALTER TABLE producto ADD CONSTRAINT producto_stock_minimo_no_negativo CHECK (stock_minimo >= 0)');

        Schema::create('lote', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('producto_id')->constrained('producto')->restrictOnDelete();
            $t->foreignId('sede_id')->constrained('sede')->restrictOnDelete();
            $t->string('numero_lote', 40)->nullable();
            $t->date('vence_el')->nullable();
            $t->decimal('cantidad_disponible', 12, 2)->default(0);
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->index(['empresa_id', 'producto_id', 'sede_id']);
        });
        DB::statement('ALTER TABLE lote ADD CONSTRAINT lote_stock_no_negativo CHECK (cantidad_disponible >= 0)');

        Schema::create('movimiento_inventario', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('lote_id')->constrained('lote')->restrictOnDelete();
            $t->string('tipo', 10);
            $t->decimal('cantidad', 12, 2);
            $t->foreignId('atencion_id')->nullable()->constrained('atencion')->restrictOnDelete();
            $t->string('motivo', 255)->nullable();
            $t->foreignId('usuario_id')->constrained('usuario')->restrictOnDelete();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->index(['empresa_id', 'lote_id']);
        });
        Restricciones::valoresPermitidos('movimiento_inventario', 'tipo', ['ingreso', 'salida', 'ajuste', 'merma']);
        // ingreso/salida/merma llevan cantidad positiva; el ajuste lleva signo y no puede ser cero.
        DB::statement("ALTER TABLE movimiento_inventario ADD CONSTRAINT movimiento_cantidad_valida CHECK ((tipo = 'ajuste' AND cantidad <> 0) OR (tipo <> 'ajuste' AND cantidad > 0))");
        DB::statement("ALTER TABLE movimiento_inventario ADD CONSTRAINT movimiento_motivo_en_ajuste_y_merma CHECK (tipo NOT IN ('ajuste', 'merma') OR length(trim(coalesce(motivo, ''))) > 0)");
        Restricciones::soloAgregar('movimiento_inventario');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION movimiento_actualiza_lote() RETURNS trigger AS $$
            DECLARE
                delta numeric;
            BEGIN
                delta := CASE NEW.tipo WHEN 'ingreso' THEN NEW.cantidad WHEN 'ajuste' THEN NEW.cantidad ELSE -NEW.cantidad END;
                UPDATE lote SET cantidad_disponible = cantidad_disponible + delta, actualizado_en = now() WHERE id = NEW.lote_id;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER movimiento_actualiza_lote AFTER INSERT ON movimiento_inventario
                FOR EACH ROW EXECUTE FUNCTION movimiento_actualiza_lote();

            -- El stock del lote no se escribe a mano: solo a través de un movimiento.
            CREATE OR REPLACE FUNCTION lote_stock_solo_por_movimiento() RETURNS trigger AS $$
            BEGIN
                IF NEW.cantidad_disponible IS DISTINCT FROM OLD.cantidad_disponible AND pg_trigger_depth() < 2 THEN
                    RAISE EXCEPTION 'el stock de un lote solo cambia con un movimiento de inventario' USING ERRCODE = 'P0001';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER lote_stock_solo_por_movimiento BEFORE UPDATE ON lote
                FOR EACH ROW EXECUTE FUNCTION lote_stock_solo_por_movimiento();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('movimiento_inventario');
        Schema::dropIfExists('lote');
        Schema::dropIfExists('producto');
        foreach (['movimiento_actualiza_lote', 'lote_stock_solo_por_movimiento', 'movimiento_inventario_solo_agregar'] as $f) {
            Restricciones::eliminarFuncion($f);
        }
    }
};
