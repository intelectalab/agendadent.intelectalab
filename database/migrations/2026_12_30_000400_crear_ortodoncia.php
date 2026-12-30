<?php

use App\Support\BaseDeDatos\Restricciones;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Ortodoncia (docs/modelo-datos.md §11) y registro de imágenes compartido con estética. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('caso_ortodoncia', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('paciente_id')->constrained('paciente')->restrictOnDelete();
            $t->foreignId('profesional_id')->constrained('usuario')->restrictOnDelete();
            $t->foreignId('plan_id')->nullable()->constrained('plan_tratamiento')->restrictOnDelete();
            $t->string('tipo_aparatologia', 22);
            $t->string('diagnostico_clase', 16)->nullable();
            $t->text('objetivo')->nullable();
            $t->date('inicio_el');
            $t->unsignedSmallInteger('duracion_estimada_meses');
            $t->date('fin_estimado_el');
            $t->date('fin_real_el')->nullable();
            $t->string('estado', 12)->default('evaluacion');
            $t->text('motivo_cierre')->nullable();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
        });
        Restricciones::valoresPermitidos('caso_ortodoncia', 'tipo_aparatologia', ['brackets_metalicos', 'brackets_esteticos', 'autoligado', 'alineadores', 'ortopedia_funcional', 'removible', 'mixto']);
        Restricciones::valoresPermitidos('caso_ortodoncia', 'diagnostico_clase', ['clase_i', 'clase_ii_div_1', 'clase_ii_div_2', 'clase_iii']);
        Restricciones::valoresPermitidos('caso_ortodoncia', 'estado', ['evaluacion', 'activo', 'retencion', 'finalizado', 'abandonado', 'derivado']);
        DB::statement("ALTER TABLE caso_ortodoncia ADD CONSTRAINT caso_cierre_con_motivo CHECK (estado NOT IN ('abandonado', 'derivado') OR length(trim(coalesce(motivo_cierre, ''))) > 0)");
        DB::statement("ALTER TABLE caso_ortodoncia ADD CONSTRAINT caso_duracion CHECK (duracion_estimada_meses BETWEEN 1 AND 60 AND fin_estimado_el > inicio_el)");
        DB::statement("CREATE UNIQUE INDEX caso_ortodoncia_uno_abierto ON caso_ortodoncia (paciente_id) WHERE estado IN ('evaluacion', 'activo', 'retencion')");

        // La duración solo se mueve con una extensión registrada (docs/api.md: POST /extender).
        Schema::create('caso_ortodoncia_extension', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('caso_id')->constrained('caso_ortodoncia')->restrictOnDelete();
            $t->unsignedSmallInteger('meses');
            $t->date('fin_anterior_el');
            $t->date('fin_nuevo_el');
            $t->text('motivo');
            $t->foreignId('usuario_id')->constrained('usuario')->restrictOnDelete();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
        });
        Restricciones::soloAgregar('caso_ortodoncia_extension');
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION caso_fin_solo_por_extension() RETURNS trigger AS $$
            BEGIN
                IF NEW.fin_estimado_el IS DISTINCT FROM OLD.fin_estimado_el AND NOT EXISTS (
                    SELECT 1 FROM caso_ortodoncia_extension WHERE caso_id = NEW.id AND fin_nuevo_el = NEW.fin_estimado_el
                ) THEN
                    RAISE EXCEPTION 'fin_estimado_el solo cambia con una extensión registrada' USING ERRCODE = 'P0001';
                END IF;
                IF OLD.estado IN ('finalizado', 'abandonado', 'derivado') AND NEW.estado IS DISTINCT FROM OLD.estado THEN
                    RAISE EXCEPTION 'un caso cerrado no se reabre' USING ERRCODE = 'P0001';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER caso_fin_solo_por_extension BEFORE UPDATE ON caso_ortodoncia FOR EACH ROW EXECUTE FUNCTION caso_fin_solo_por_extension();
        SQL);

        Schema::create('fase_ortodoncia', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('caso_id')->constrained('caso_ortodoncia')->restrictOnDelete();
            $t->unsignedSmallInteger('orden');
            $t->string('nombre', 24);
            $t->date('inicio_real_el')->nullable();
            $t->date('fin_real_el')->nullable();
            $t->string('estado', 12)->default('pendiente');
            $t->unique(['caso_id', 'orden']);
        });
        Restricciones::valoresPermitidos('fase_ortodoncia', 'nombre', ['alineacion', 'nivelacion', 'cierre_espacios', 'correccion_sobremordida', 'detallado', 'retencion']);
        Restricciones::valoresPermitidos('fase_ortodoncia', 'estado', ['pendiente', 'en_curso', 'completada']);

        Schema::create('control_ortodoncia', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('caso_id')->constrained('caso_ortodoncia')->restrictOnDelete();
            $t->foreignId('atencion_id')->unique()->constrained('atencion')->restrictOnDelete();
            $t->unsignedInteger('numero_control');
            $t->foreignId('fase_id')->nullable()->constrained('fase_ortodoncia')->restrictOnDelete();
            $t->string('arco_superior', 60)->nullable();
            $t->string('arco_inferior', 60)->nullable();
            $t->string('elasticos', 120)->nullable();
            $t->text('procedimientos')->nullable();
            $t->string('adherencia_paciente', 10)->nullable();
            $t->date('proximo_control_el')->nullable();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->unique(['caso_id', 'numero_control']);
        });
        Restricciones::valoresPermitidos('control_ortodoncia', 'adherencia_paciente', ['buena', 'regular', 'deficiente']);
        Restricciones::inmutableSiAtencionFirmada('control_ortodoncia');

        Schema::create('aparatologia_instalada', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('caso_id')->constrained('caso_ortodoncia')->restrictOnDelete();
            $t->smallInteger('pieza_fdi')->nullable();
            $t->string('dispositivo', 20);
            $t->string('marca', 80)->nullable();
            $t->string('modelo', 80)->nullable();
            $t->timestampTz('instalado_en');
            $t->foreignId('atencion_instalacion_id')->constrained('atencion')->restrictOnDelete();
            $t->timestampTz('retirado_en')->nullable();
            $t->string('motivo_retiro', 16)->nullable();
            $t->foreignId('atencion_retiro_id')->nullable()->constrained('atencion')->restrictOnDelete();
        });
        Restricciones::valoresPermitidos('aparatologia_instalada', 'dispositivo', ['bracket', 'tubo', 'banda', 'boton', 'arco', 'placa', 'expansor', 'retenedor_fijo', 'retenedor_removible', 'alineador']);
        Restricciones::valoresPermitidos('aparatologia_instalada', 'motivo_retiro', ['fin_tratamiento', 'descementado', 'fractura', 'cambio_plan']);
        DB::statement("ALTER TABLE aparatologia_instalada ADD CONSTRAINT aparato_retiro_completo CHECK ((retirado_en IS NULL) = (motivo_retiro IS NULL))");
        DB::statement("CREATE UNIQUE INDEX aparato_uno_vigente_por_pieza ON aparatologia_instalada (caso_id, pieza_fdi, dispositivo) WHERE retirado_en IS NULL AND pieza_fdi IS NOT NULL");
        // Un recementado no reescribe la fila: solo se cierra (retiro) y se crea otra.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION aparato_solo_se_retira() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    IF EXISTS (SELECT 1 FROM atencion WHERE id = OLD.atencion_instalacion_id AND firmada_en IS NOT NULL) THEN
                        RAISE EXCEPTION 'aparatología de una atención firmada: no se borra, se retira con motivo' USING ERRCODE = 'P0001';
                    END IF;
                    RETURN OLD;
                END IF;
                IF OLD.retirado_en IS NOT NULL THEN
                    RAISE EXCEPTION 'un dispositivo retirado no cambia' USING ERRCODE = 'P0001';
                END IF;
                IF (NEW.caso_id, NEW.pieza_fdi, NEW.dispositivo, NEW.marca, NEW.modelo, NEW.instalado_en, NEW.atencion_instalacion_id)
                    IS DISTINCT FROM (OLD.caso_id, OLD.pieza_fdi, OLD.dispositivo, OLD.marca, OLD.modelo, OLD.instalado_en, OLD.atencion_instalacion_id)
                    AND EXISTS (SELECT 1 FROM atencion WHERE id = OLD.atencion_instalacion_id AND firmada_en IS NOT NULL) THEN
                    RAISE EXCEPTION 'un recementado crea una fila nueva: la anterior solo se retira' USING ERRCODE = 'P0001';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER aparato_solo_se_retira BEFORE UPDATE OR DELETE ON aparatologia_instalada FOR EACH ROW EXECUTE FUNCTION aparato_solo_se_retira();
        SQL);

        Schema::create('registro_imagen', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('paciente_id')->constrained('paciente')->restrictOnDelete();
            $t->foreignId('atencion_id')->nullable()->constrained('atencion')->restrictOnDelete();
            $t->foreignId('caso_id')->nullable()->constrained('caso_ortodoncia')->restrictOnDelete();
            $t->foreignId('sesion_estetica_id')->nullable()->constrained('sesion_estetica')->restrictOnDelete();
            $t->string('tipo', 24);
            $t->string('etapa', 10);
            $t->string('archivo_ruta', 512);
            $t->string('archivo_mime', 60);
            $t->timestampTz('tomado_el');
            $t->foreignId('subido_por_id')->constrained('usuario')->restrictOnDelete();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
        });
        Restricciones::valoresPermitidos('registro_imagen', 'tipo', ['intraoral_frontal', 'intraoral_lateral_der', 'intraoral_lateral_izq', 'oclusal_superior', 'oclusal_inferior', 'extraoral_frontal', 'extraoral_perfil', 'sonrisa', 'panoramica', 'cefalometrica', 'modelo_3d', 'otro']);
        Restricciones::valoresPermitidos('registro_imagen', 'etapa', ['inicial', 'progreso', 'final', 'control']);
        Restricciones::soloAgregar('registro_imagen');
    }

    public function down(): void
    {
        foreach (['registro_imagen', 'aparatologia_instalada', 'control_ortodoncia', 'fase_ortodoncia', 'caso_ortodoncia_extension', 'caso_ortodoncia'] as $t) {
            Schema::dropIfExists($t);
        }
        foreach (['caso_fin_solo_por_extension', 'aparato_solo_se_retira', 'control_ortodoncia_bloqueo_por_atencion_firmada', 'caso_ortodoncia_extension_solo_agregar', 'registro_imagen_solo_agregar'] as $f) {
            Restricciones::eliminarFuncion($f);
        }
    }
};
