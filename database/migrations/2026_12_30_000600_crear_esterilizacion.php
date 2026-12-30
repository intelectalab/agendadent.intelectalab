<?php

use App\Support\BaseDeDatos\Restricciones;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Esterilización y cumplimiento operativo (docs/modelo-datos.md §10, CLAUDE.md 2.12). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('equipo_esterilizacion', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('sede_id')->constrained('sede')->restrictOnDelete();
            $t->string('nombre', 80);
            $t->string('marca', 60)->nullable();
            $t->string('modelo', 60)->nullable();
            $t->string('serie', 60)->nullable();
            $t->string('clase', 10)->nullable();
            $t->date('ultima_calibracion_en')->nullable();
            $t->date('proxima_calibracion_en')->nullable();
            // Cada cuántos días toca el control biológico: lo define la clínica según su protocolo.
            $t->unsignedSmallInteger('frecuencia_biologico_dias')->nullable();
            // Tras una reparación el control biológico es obligatorio antes de seguir confiando en el equipo.
            $t->boolean('requiere_biologico')->default(false);
            $t->boolean('activo')->default(true);
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
        });
        Restricciones::valoresPermitidos('equipo_esterilizacion', 'clase', ['B', 'N', 'S']);

        Schema::create('equipo_mantenimiento', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('equipo_id')->constrained('equipo_esterilizacion')->restrictOnDelete();
            $t->string('tipo', 14);
            $t->date('realizado_el');
            $t->date('proxima_el')->nullable();
            $t->string('proveedor', 120)->nullable();
            $t->string('certificado', 80)->nullable();
            $t->text('detalle')->nullable();
            $t->foreignId('usuario_id')->constrained('usuario')->restrictOnDelete();
            $t->timestampTz('creado_en')->nullable();
        });
        Restricciones::valoresPermitidos('equipo_mantenimiento', 'tipo', ['calibracion', 'reparacion', 'mantenimiento', 'cambio']);
        Restricciones::soloAgregar('equipo_mantenimiento');

        Schema::create('ciclo_esterilizacion', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('equipo_id')->constrained('equipo_esterilizacion')->restrictOnDelete();
            $t->unsignedInteger('numero_ciclo');
            $t->string('programa', 60);
            $t->timestampTz('inicio_en');
            $t->timestampTz('fin_en')->nullable();
            $t->decimal('temperatura', 5, 1)->nullable();
            $t->decimal('presion', 6, 2)->nullable();
            $t->unsignedSmallInteger('duracion_min')->nullable();
            $t->string('tipo_instrumental', 120)->nullable();
            $t->string('resultado', 12);
            $t->foreignId('responsable_id')->constrained('usuario')->restrictOnDelete();
            $t->text('motivo_anulacion')->nullable();
            $t->foreignId('anulado_por_id')->nullable()->constrained('usuario')->restrictOnDelete();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->unique(['equipo_id', 'numero_ciclo']);
        });
        Restricciones::valoresPermitidos('ciclo_esterilizacion', 'resultado', ['conforme', 'no_conforme', 'anulado']);
        DB::statement("ALTER TABLE ciclo_esterilizacion ADD CONSTRAINT ciclo_anulado_con_motivo CHECK (resultado <> 'anulado' OR length(trim(coalesce(motivo_anulacion, ''))) > 0)");
        DB::statement('ALTER TABLE ciclo_esterilizacion ADD CONSTRAINT ciclo_fin_despues CHECK (fin_en IS NULL OR fin_en >= inicio_en)');
        // Un ciclo cerrado no se reescribe: lo único posible es anularlo con motivo.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION ciclo_solo_se_anula() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'CICLO_INMUTABLE: un ciclo de esterilización no se borra, se anula' USING ERRCODE = 'P0001';
                END IF;
                IF OLD.resultado = 'anulado'
                   OR NEW.resultado <> 'anulado'
                   OR (to_jsonb(NEW) - ARRAY['resultado', 'motivo_anulacion', 'anulado_por_id', 'actualizado_en']) <> (to_jsonb(OLD) - ARRAY['resultado', 'motivo_anulacion', 'anulado_por_id', 'actualizado_en']) THEN
                    RAISE EXCEPTION 'CICLO_INMUTABLE: un ciclo cerrado no se edita; anúlalo con motivo y repítelo' USING ERRCODE = 'P0001';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER ciclo_solo_se_anula BEFORE UPDATE OR DELETE ON ciclo_esterilizacion FOR EACH ROW EXECUTE FUNCTION ciclo_solo_se_anula();
        SQL);

        Schema::create('paquete_esterilizado', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('ciclo_id')->constrained('ciclo_esterilizacion')->restrictOnDelete();
            $t->string('codigo', 40);
            $t->string('contenido', 160);
            $t->timestampTz('esterilizado_en');
            $t->date('caduca_el');
            $t->string('estado', 12)->default('disponible');
            $t->foreignId('usado_en_atencion_id')->nullable()->constrained('atencion')->restrictOnDelete();
            $t->timestampTz('usado_en')->nullable();
            $t->foreignId('usado_por_id')->nullable()->constrained('usuario')->restrictOnDelete();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->unique(['empresa_id', 'codigo']);
        });
        Restricciones::valoresPermitidos('paquete_esterilizado', 'estado', ['disponible', 'usado', 'vencido', 'descartado']);
        DB::statement("ALTER TABLE paquete_esterilizado ADD CONSTRAINT paquete_usado_con_atencion CHECK ((estado = 'usado') = (usado_en_atencion_id IS NOT NULL))");
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION paquete_trazable() RETURNS trigger AS $$
            DECLARE r text;
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'PAQUETE_TRAZABLE: un paquete esterilizado no se borra' USING ERRCODE = 'P0001';
                END IF;
                SELECT resultado INTO r FROM ciclo_esterilizacion WHERE id = NEW.ciclo_id;
                -- Lo que sale de un ciclo no conforme o anulado nace descartado.
                IF TG_OP = 'INSERT' THEN
                    IF r <> 'conforme' AND NEW.estado <> 'descartado' THEN
                        RAISE EXCEPTION 'PAQUETE_NO_CONFORME: el ciclo de este paquete no fue conforme' USING ERRCODE = 'P0001';
                    END IF;
                    IF NEW.estado = 'usado' THEN
                        RAISE EXCEPTION 'PAQUETE_TRAZABLE: un paquete nace disponible o descartado' USING ERRCODE = 'P0001';
                    END IF;
                    RETURN NEW;
                END IF;
                IF NEW.ciclo_id <> OLD.ciclo_id OR NEW.codigo <> OLD.codigo OR NEW.esterilizado_en <> OLD.esterilizado_en OR NEW.caduca_el <> OLD.caduca_el OR NEW.contenido <> OLD.contenido THEN
                    RAISE EXCEPTION 'PAQUETE_TRAZABLE: los datos de esterilización del paquete no se cambian' USING ERRCODE = 'P0001';
                END IF;
                IF OLD.estado IN ('usado', 'descartado') AND (NEW.estado <> OLD.estado OR NEW.usado_en_atencion_id IS DISTINCT FROM OLD.usado_en_atencion_id) THEN
                    RAISE EXCEPTION 'PAQUETE_TRAZABLE: un paquete usado o descartado ya no cambia' USING ERRCODE = 'P0001';
                END IF;
                IF NEW.estado = 'disponible' AND OLD.estado <> 'disponible' THEN
                    RAISE EXCEPTION 'PAQUETE_TRAZABLE: un paquete no vuelve a estar disponible' USING ERRCODE = 'P0001';
                END IF;
                IF NEW.estado = 'usado' AND OLD.estado <> 'usado' AND (OLD.estado <> 'disponible' OR r <> 'conforme' OR NEW.caduca_el < current_date) THEN
                    RAISE EXCEPTION 'PAQUETE_NO_USABLE: el paquete no está disponible, su ciclo no es conforme o ya caducó' USING ERRCODE = 'P0001';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER paquete_trazable BEFORE INSERT OR UPDATE OR DELETE ON paquete_esterilizado FOR EACH ROW EXECUTE FUNCTION paquete_trazable();
        SQL);

        Schema::create('control_esterilizacion', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('ciclo_id')->nullable()->constrained('ciclo_esterilizacion')->restrictOnDelete();
            $t->foreignId('equipo_id')->constrained('equipo_esterilizacion')->restrictOnDelete();
            $t->string('tipo', 20);
            $t->string('resultado', 12);
            $t->timestampTz('realizado_en');
            $t->foreignId('responsable_id')->constrained('usuario')->restrictOnDelete();
            $t->text('observaciones')->nullable();
            $t->timestampTz('creado_en')->nullable();
        });
        Restricciones::valoresPermitidos('control_esterilizacion', 'tipo', ['quimico_clase_1', 'quimico_clase_2', 'quimico_clase_3', 'quimico_clase_4', 'quimico_clase_5', 'quimico_clase_6', 'biologico', 'bowie_dick', 'vacio']);
        Restricciones::valoresPermitidos('control_esterilizacion', 'resultado', ['conforme', 'no_conforme']);
        Restricciones::soloAgregar('control_esterilizacion');

        Schema::create('documento_regulatorio', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('sede_id')->nullable()->constrained('sede')->restrictOnDelete();
            $t->foreignId('profesional_id')->nullable()->constrained('profesional')->restrictOnDelete();
            $t->string('tipo', 30);
            $t->string('descripcion', 160)->nullable();
            $t->string('identificador', 80)->nullable();
            $t->date('emitido_el')->nullable();
            $t->date('vence_el');
            $t->unsignedSmallInteger('dias_alerta')->default(30);
            $t->string('documento_ruta', 512)->nullable();
            $t->boolean('renovado')->default(false);
            $t->foreignId('renovado_por_id')->nullable()->constrained('documento_regulatorio')->restrictOnDelete();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
        });
        Restricciones::valoresPermitidos('documento_regulatorio', 'tipo', ['licencia_ipen', 'calibracion_autoclave', 'colegiatura', 'categorizacion_renipress', 'licencia_funcionamiento', 'otro']);
        DB::statement('ALTER TABLE documento_regulatorio ADD CONSTRAINT documento_vence_despues CHECK (emitido_el IS NULL OR vence_el >= emitido_el)');
    }

    public function down(): void
    {
        Schema::dropIfExists('documento_regulatorio');
        Schema::dropIfExists('control_esterilizacion');
        Schema::dropIfExists('paquete_esterilizado');
        Restricciones::eliminarFuncion('paquete_trazable');
        Schema::dropIfExists('ciclo_esterilizacion');
        Restricciones::eliminarFuncion('ciclo_solo_se_anula');
        Schema::dropIfExists('equipo_mantenimiento');
        Schema::dropIfExists('equipo_esterilizacion');
    }
};
