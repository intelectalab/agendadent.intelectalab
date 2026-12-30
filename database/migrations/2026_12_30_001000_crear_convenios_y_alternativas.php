<?php

use App\Support\BaseDeDatos\Restricciones;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Aranceles y convenios (modelo de datos §22) y alternativas de presupuesto (§23).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lista_precio', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->string('nombre', 120);
            $t->string('tipo', 24);
            $t->date('vigente_desde');
            $t->date('vigente_hasta')->nullable();
            $t->boolean('activa')->default(true);
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
        });
        Restricciones::valoresPermitidos('lista_precio', 'tipo', ['particular', 'convenio_corporativo', 'eps', 'iafas']);
        DB::statement('ALTER TABLE lista_precio ADD CONSTRAINT lista_precio_vigencia CHECK (vigente_hasta IS NULL OR vigente_hasta >= vigente_desde)');
        // Una y solo una lista particular activa por empresa.
        DB::statement("CREATE UNIQUE INDEX lista_precio_una_particular ON lista_precio (empresa_id) WHERE tipo = 'particular' AND activa");

        Schema::create('lista_precio_item', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('lista_precio_id')->constrained('lista_precio')->cascadeOnDelete();
            $t->foreignId('servicio_id')->constrained('servicio')->restrictOnDelete();
            $t->decimal('precio', 12, 2);
            $t->decimal('descuento_max_porcentaje', 5, 2)->default(0);
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->unique(['lista_precio_id', 'servicio_id']);
        });
        DB::statement('ALTER TABLE lista_precio_item ADD CONSTRAINT lista_precio_item_montos CHECK (precio >= 0 AND descuento_max_porcentaje BETWEEN 0 AND 100)');

        Schema::create('convenio', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->string('nombre', 150);
            $t->string('ruc', 11)->nullable();
            $t->string('tipo', 24);
            $t->foreignId('lista_precio_id')->constrained('lista_precio')->restrictOnDelete();
            $t->string('contacto', 120)->nullable();
            $t->string('telefono', 20)->nullable();
            $t->date('vigente_hasta')->nullable();
            $t->boolean('activo')->default(true);
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
        });
        Restricciones::valoresPermitidos('convenio', 'tipo', ['convenio_corporativo', 'eps', 'iafas']);
        DB::statement("ALTER TABLE convenio ADD CONSTRAINT convenio_ruc_valido CHECK (ruc IS NULL OR ruc ~ '^[0-9]{11}$')");

        Schema::table('paciente', function (Blueprint $t) {
            $t->foreignId('convenio_id')->nullable()->constrained('convenio')->restrictOnDelete();
        });

        // Umbral del aviso "avance clínico supera al financiero": lo fija cada empresa (§24).
        // Vacío = sin aviso. No hay valor por defecto: es decisión de negocio de la clínica.
        Schema::table('empresa', function (Blueprint $t) {
            $t->decimal('umbral_avance_sin_pago_pct', 5, 2)->nullable();
        });

        Schema::table('plan_item', function (Blueprint $t) {
            $t->foreignId('lista_precio_id')->nullable()->constrained('lista_precio')->restrictOnDelete();
        });

        // El precio y la lista que lo originó se congelan juntos al aceptar (2.22).
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION plan_item_precio_congelado() RETURNS trigger AS $$
            DECLARE
                estado_plan text;
            BEGIN
                SELECT estado INTO estado_plan FROM plan_tratamiento
                    WHERE id = COALESCE(NEW.plan_tratamiento_id, OLD.plan_tratamiento_id);
                IF estado_plan IN ('borrador', 'presentado') THEN
                    IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
                    RETURN NEW;
                END IF;
                IF TG_OP = 'UPDATE' AND NEW.precio_unitario = OLD.precio_unitario
                    AND NEW.cantidad = OLD.cantidad AND NEW.procedimiento_id = OLD.procedimiento_id
                    AND NEW.lista_precio_id IS NOT DISTINCT FROM OLD.lista_precio_id THEN
                    RETURN NEW;
                END IF;
                RAISE EXCEPTION 'plan aceptado: precio congelado, plan_item no admite % (CLAUDE.md 2.22)', TG_OP
                    USING ERRCODE = 'P0001';
            END;
            $$ LANGUAGE plpgsql;
        SQL);

        Schema::table('plan_tratamiento', function (Blueprint $t) {
            $t->uuid('grupo_alternativas_id')->nullable()->index();
            $t->string('etiqueta_alternativa', 80)->nullable();
            $t->timestampTz('descartada_en')->nullable();
            $t->foreignId('descartada_por_id')->nullable()->constrained('usuario')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE plan_tratamiento DROP CONSTRAINT plan_tratamiento_estado_valido');
        Restricciones::valoresPermitidos('plan_tratamiento', 'estado', ['borrador', 'presentado', 'aceptado_total', 'aceptado_parcial', 'rechazado', 'ejecutado', 'anulado', 'descartada']);
        DB::statement("ALTER TABLE plan_tratamiento ADD CONSTRAINT plan_alternativa_con_etiqueta CHECK (grupo_alternativas_id IS NULL OR length(trim(coalesce(etiqueta_alternativa, ''))) > 0)");
        DB::statement("ALTER TABLE plan_tratamiento ADD CONSTRAINT plan_descartada_con_fecha CHECK (estado <> 'descartada' OR (descartada_en IS NOT NULL AND grupo_alternativas_id IS NOT NULL))");

        // Dentro de un grupo, solo una alternativa puede quedar aceptada.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION plan_una_alternativa_aceptada() RETURNS trigger AS $$
            BEGIN
                IF NEW.grupo_alternativas_id IS NOT NULL
                    AND NEW.estado IN ('aceptado_total', 'aceptado_parcial', 'ejecutado')
                    AND EXISTS (SELECT 1 FROM plan_tratamiento p WHERE p.grupo_alternativas_id = NEW.grupo_alternativas_id
                        AND p.id <> NEW.id AND p.estado IN ('aceptado_total', 'aceptado_parcial', 'ejecutado')) THEN
                    RAISE EXCEPTION 'ya hay otra alternativa aceptada en este grupo' USING ERRCODE = 'P0001';
                END IF;
                IF TG_OP = 'UPDATE' AND OLD.estado = 'descartada' AND NEW.estado <> 'descartada' THEN
                    RAISE EXCEPTION 'una alternativa descartada no vuelve atrás: queda como constancia de lo ofrecido' USING ERRCODE = 'P0001';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER plan_una_alternativa_aceptada BEFORE INSERT OR UPDATE ON plan_tratamiento
                FOR EACH ROW EXECUTE FUNCTION plan_una_alternativa_aceptada();
        SQL);
    }

    public function down(): void
    {
        Restricciones::eliminarFuncion('plan_una_alternativa_aceptada');
        DB::statement('ALTER TABLE plan_tratamiento DROP CONSTRAINT IF EXISTS plan_descartada_con_fecha');
        DB::statement('ALTER TABLE plan_tratamiento DROP CONSTRAINT IF EXISTS plan_alternativa_con_etiqueta');
        DB::statement('ALTER TABLE plan_tratamiento DROP CONSTRAINT plan_tratamiento_estado_valido');
        Restricciones::valoresPermitidos('plan_tratamiento', 'estado', ['borrador', 'presentado', 'aceptado_total', 'aceptado_parcial', 'rechazado', 'ejecutado', 'anulado']);
        Schema::table('plan_tratamiento', function (Blueprint $t) {
            $t->dropConstrainedForeignId('descartada_por_id');
            $t->dropColumn(['grupo_alternativas_id', 'etiqueta_alternativa', 'descartada_en']);
        });
        Schema::table('plan_item', fn (Blueprint $t) => $t->dropConstrainedForeignId('lista_precio_id'));
        Schema::table('paciente', fn (Blueprint $t) => $t->dropConstrainedForeignId('convenio_id'));
        Schema::table('empresa', fn (Blueprint $t) => $t->dropColumn('umbral_avance_sin_pago_pct'));
        Schema::dropIfExists('convenio');
        Schema::dropIfExists('lista_precio_item');
        Schema::dropIfExists('lista_precio');
    }
};
