<?php

use App\Support\BaseDeDatos\Restricciones;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Almacenes por ubicación con transferencias (modelo de datos §17) e insumos por
 * procedimiento (§24).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('almacen', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('sede_id')->constrained('sede')->restrictOnDelete();
            $t->string('nombre', 80);
            $t->string('tipo', 16);
            $t->foreignId('responsable_id')->nullable()->constrained('usuario')->restrictOnDelete();
            $t->boolean('activo')->default(true);
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->unique(['sede_id', 'nombre']);
        });
        Restricciones::valoresPermitidos('almacen', 'tipo', ['central', 'gabinete', 'esterilizacion', 'laboratorio']);
        DB::statement("CREATE UNIQUE INDEX almacen_un_central_por_sede ON almacen (sede_id) WHERE tipo = 'central'");

        // Cada sede existente arranca con su almacén central: ahí queda el stock que ya tenía.
        DB::statement("INSERT INTO almacen (uuid, empresa_id, sede_id, nombre, tipo, activo, creado_en, actualizado_en)
            SELECT gen_random_uuid(), empresa_id, id, 'Almacén central', 'central', true, now(), now() FROM sede");

        Schema::table('sillon', function (Blueprint $t) {
            $t->foreignId('almacen_id')->nullable()->constrained('almacen')->nullOnDelete();
        });

        Schema::table('lote', function (Blueprint $t) {
            $t->foreignId('almacen_id')->nullable()->constrained('almacen')->restrictOnDelete();
        });
        DB::statement("UPDATE lote l SET almacen_id = a.id FROM almacen a WHERE a.sede_id = l.sede_id AND a.tipo = 'central'");
        DB::statement('ALTER TABLE lote ALTER COLUMN almacen_id SET NOT NULL');

        // La sede del lote se deriva del almacén. Si quien inserta solo conoce la sede,
        // el lote va al almacén central de esa sede (que se crea si aún no existe).
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION lote_almacen_y_sede() RETURNS trigger AS $$
            DECLARE
                a record;
            BEGIN
                IF TG_OP = 'UPDATE' AND NEW.almacen_id IS DISTINCT FROM OLD.almacen_id THEN
                    RAISE EXCEPTION 'un lote no cambia de almacén: se registra una transferencia' USING ERRCODE = 'P0001';
                END IF;
                IF NEW.almacen_id IS NULL THEN
                    SELECT id INTO NEW.almacen_id FROM almacen WHERE sede_id = NEW.sede_id AND tipo = 'central';
                    IF NEW.almacen_id IS NULL THEN
                        INSERT INTO almacen (uuid, empresa_id, sede_id, nombre, tipo, activo, creado_en, actualizado_en)
                            VALUES (gen_random_uuid(), NEW.empresa_id, NEW.sede_id, 'Almacén central', 'central', true, now(), now())
                            RETURNING id INTO NEW.almacen_id;
                    END IF;
                END IF;
                SELECT sede_id, empresa_id INTO a FROM almacen WHERE id = NEW.almacen_id;
                IF a.empresa_id <> NEW.empresa_id THEN
                    RAISE EXCEPTION 'el almacén es de otra empresa' USING ERRCODE = 'P0001';
                END IF;
                NEW.sede_id := a.sede_id;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER lote_almacen_y_sede BEFORE INSERT OR UPDATE ON lote
                FOR EACH ROW EXECUTE FUNCTION lote_almacen_y_sede();
        SQL);

        Schema::create('stock_minimo_almacen', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('producto_id')->constrained('producto')->cascadeOnDelete();
            $t->foreignId('almacen_id')->constrained('almacen')->cascadeOnDelete();
            $t->decimal('minimo', 12, 2);
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->unique(['producto_id', 'almacen_id']);
        });
        DB::statement('ALTER TABLE stock_minimo_almacen ADD CONSTRAINT stock_minimo_almacen_no_negativo CHECK (minimo >= 0)');

        Schema::table('plan_item', function (Blueprint $t) {
            $t->timestampTz('insumos_registrados_en')->nullable();
        });

        Schema::table('movimiento_inventario', function (Blueprint $t) {
            $t->foreignId('lote_destino_id')->nullable()->constrained('lote')->restrictOnDelete();
            $t->foreignId('almacen_origen_id')->nullable()->constrained('almacen')->restrictOnDelete();
            $t->foreignId('almacen_destino_id')->nullable()->constrained('almacen')->restrictOnDelete();
            $t->foreignId('plan_item_id')->nullable()->constrained('plan_item')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE movimiento_inventario DROP CONSTRAINT movimiento_inventario_tipo_valido');
        DB::statement('ALTER TABLE movimiento_inventario ALTER COLUMN tipo TYPE varchar(16)');
        Restricciones::valoresPermitidos('movimiento_inventario', 'tipo', ['ingreso', 'salida', 'ajuste', 'merma', 'transferencia']);
        DB::statement("ALTER TABLE movimiento_inventario ADD CONSTRAINT movimiento_transferencia_dos_extremos CHECK (
            (tipo = 'transferencia' AND lote_destino_id IS NOT NULL AND almacen_origen_id IS NOT NULL AND almacen_destino_id IS NOT NULL AND almacen_origen_id <> almacen_destino_id)
            OR (tipo <> 'transferencia' AND lote_destino_id IS NULL AND almacen_destino_id IS NULL))");

        // Una transferencia es un solo movimiento con dos extremos: sale de un lote y entra
        // al otro en la misma operación, o no pasa nada (§17).
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION movimiento_transferencia_coherente() RETURNS trigger AS $$
            DECLARE
                o record; d record;
            BEGIN
                IF NEW.tipo <> 'transferencia' THEN RETURN NEW; END IF;
                SELECT producto_id, almacen_id INTO o FROM lote WHERE id = NEW.lote_id;
                SELECT producto_id, almacen_id INTO d FROM lote WHERE id = NEW.lote_destino_id;
                IF o.producto_id <> d.producto_id THEN
                    RAISE EXCEPTION 'una transferencia mueve el mismo producto' USING ERRCODE = 'P0001';
                END IF;
                IF o.almacen_id <> NEW.almacen_origen_id OR d.almacen_id <> NEW.almacen_destino_id THEN
                    RAISE EXCEPTION 'los lotes no corresponden a los almacenes de la transferencia' USING ERRCODE = 'P0001';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER movimiento_transferencia_coherente BEFORE INSERT ON movimiento_inventario
                FOR EACH ROW EXECUTE FUNCTION movimiento_transferencia_coherente();

            CREATE OR REPLACE FUNCTION movimiento_actualiza_lote() RETURNS trigger AS $$
            DECLARE
                delta numeric;
            BEGIN
                delta := CASE NEW.tipo WHEN 'ingreso' THEN NEW.cantidad WHEN 'ajuste' THEN NEW.cantidad ELSE -NEW.cantidad END;
                UPDATE lote SET cantidad_disponible = cantidad_disponible + delta, actualizado_en = now() WHERE id = NEW.lote_id;
                IF NEW.tipo = 'transferencia' THEN
                    UPDATE lote SET cantidad_disponible = cantidad_disponible + NEW.cantidad, actualizado_en = now() WHERE id = NEW.lote_destino_id;
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
        SQL);

        Schema::create('servicio_insumo', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('servicio_id')->constrained('servicio')->cascadeOnDelete();
            $t->foreignId('producto_id')->constrained('producto')->restrictOnDelete();
            $t->decimal('cantidad', 10, 2);
            $t->boolean('obligatorio')->default(true);
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->unique(['servicio_id', 'producto_id']);
        });
        DB::statement('ALTER TABLE servicio_insumo ADD CONSTRAINT servicio_insumo_cantidad CHECK (cantidad > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('servicio_insumo');
        Restricciones::eliminarFuncion('movimiento_transferencia_coherente');
        DB::statement("DELETE FROM movimiento_inventario WHERE tipo = 'transferencia'");
        DB::statement('ALTER TABLE movimiento_inventario DROP CONSTRAINT movimiento_transferencia_dos_extremos');
        DB::statement('ALTER TABLE movimiento_inventario DROP CONSTRAINT movimiento_inventario_tipo_valido');
        Restricciones::valoresPermitidos('movimiento_inventario', 'tipo', ['ingreso', 'salida', 'ajuste', 'merma']);
        Schema::table('movimiento_inventario', function (Blueprint $t) {
            foreach (['lote_destino_id', 'almacen_origen_id', 'almacen_destino_id', 'plan_item_id'] as $c) {
                $t->dropConstrainedForeignId($c);
            }
        });
        Schema::table('plan_item', fn (Blueprint $t) => $t->dropColumn('insumos_registrados_en'));
        Schema::dropIfExists('stock_minimo_almacen');
        Restricciones::eliminarFuncion('lote_almacen_y_sede');
        Schema::table('lote', fn (Blueprint $t) => $t->dropConstrainedForeignId('almacen_id'));
        Schema::table('sillon', fn (Blueprint $t) => $t->dropConstrainedForeignId('almacen_id'));
        Schema::dropIfExists('almacen');
    }
};
