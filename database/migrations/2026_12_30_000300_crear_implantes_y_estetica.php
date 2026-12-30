<?php

use App\Support\BaseDeDatos\Restricciones;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Implantología (§20) y estética facial (§12). Los dos dejan algo dentro del paciente
 * y por eso exigen lote: dado un lote, qué pacientes lo llevan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('implante_colocado', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('paciente_id')->constrained('paciente')->restrictOnDelete();
            $t->foreignId('atencion_id')->constrained('atencion')->restrictOnDelete();
            $t->foreignId('profesional_id')->constrained('profesional')->restrictOnDelete();
            $t->smallInteger('pieza_fdi');
            $t->string('marca', 80);
            $t->string('sistema', 80)->nullable();
            $t->decimal('diametro_mm', 4, 2);
            $t->decimal('longitud_mm', 4, 1);
            $t->string('lote', 60);
            $t->unsignedSmallInteger('torque_insercion_ncm')->nullable();
            $t->string('tipo_carga', 12)->default('sin_definir');
            $t->boolean('injerto_oseo')->default(false);
            $t->boolean('membrana')->default(false);
            $t->date('colocado_el');
            $t->string('estado', 16)->default('osteointegrando');
            $t->date('cargado_el')->nullable();
            $t->date('falla_el')->nullable();
            $t->text('motivo_falla')->nullable();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->index(['empresa_id', 'lote']);
        });
        Restricciones::valoresPermitidos('implante_colocado', 'tipo_carga', ['inmediata', 'diferida', 'sin_definir']);
        Restricciones::valoresPermitidos('implante_colocado', 'estado', ['osteointegrando', 'cargado', 'fallido', 'explantado']);
        DB::statement("ALTER TABLE implante_colocado ADD CONSTRAINT implante_lote_obligatorio CHECK (length(trim(lote)) > 0)");
        DB::statement("ALTER TABLE implante_colocado ADD CONSTRAINT implante_falla_con_motivo CHECK (estado NOT IN ('fallido', 'explantado') OR (falla_el IS NOT NULL AND length(trim(coalesce(motivo_falla, ''))) > 0))");
        DB::statement("ALTER TABLE implante_colocado ADD CONSTRAINT implante_cargado_con_fecha CHECK (estado <> 'cargado' OR cargado_el IS NOT NULL)");
        DB::statement("ALTER TABLE implante_colocado ADD CONSTRAINT implante_medidas CHECK (diametro_mm BETWEEN 2 AND 8 AND longitud_mm BETWEEN 4 AND 25 AND (torque_insercion_ncm IS NULL OR torque_insercion_ncm <= 150))");
        DB::statement('ALTER TABLE implante_colocado ADD CONSTRAINT implante_fdi FOREIGN KEY (pieza_fdi) REFERENCES catalogo_pieza_fdi (codigo)');

        // Firmada la colocación, lo que se puso no cambia: solo avanza su estado. Nunca se borra.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION implante_trazable() RETURNS trigger AS $$
            DECLARE firmada boolean;
            BEGIN
                SELECT firmada_en IS NOT NULL INTO firmada FROM atencion WHERE id = OLD.atencion_id;
                IF TG_OP = 'DELETE' THEN
                    IF firmada THEN RAISE EXCEPTION 'implante de una atención firmada: no se borra' USING ERRCODE = 'P0001'; END IF;
                    RETURN OLD;
                END IF;
                IF firmada AND (NEW.paciente_id, NEW.atencion_id, NEW.profesional_id, NEW.pieza_fdi, NEW.marca, NEW.sistema, NEW.diametro_mm, NEW.longitud_mm, NEW.lote, NEW.torque_insercion_ncm, NEW.injerto_oseo, NEW.membrana, NEW.colocado_el)
                    IS DISTINCT FROM (OLD.paciente_id, OLD.atencion_id, OLD.profesional_id, OLD.pieza_fdi, OLD.marca, OLD.sistema, OLD.diametro_mm, OLD.longitud_mm, OLD.lote, OLD.torque_insercion_ncm, OLD.injerto_oseo, OLD.membrana, OLD.colocado_el) THEN
                    RAISE EXCEPTION 'implante de una atención firmada: solo cambia su estado (CLAUDE.md 2.2)' USING ERRCODE = 'P0001';
                END IF;
                IF OLD.estado IN ('fallido', 'explantado') AND NEW.estado IS DISTINCT FROM OLD.estado THEN
                    RAISE EXCEPTION 'un implante fallido o explantado no cambia de estado' USING ERRCODE = 'P0001';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER implante_trazable BEFORE UPDATE OR DELETE ON implante_colocado FOR EACH ROW EXECUTE FUNCTION implante_trazable();
        SQL);

        Schema::create('implante_control', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('implante_id')->constrained('implante_colocado')->restrictOnDelete();
            $t->foreignId('atencion_id')->constrained('atencion')->restrictOnDelete();
            $t->date('fecha');
            $t->string('estabilidad', 16);
            $t->boolean('sangrado_perimplantario')->default(false);
            $t->unsignedSmallInteger('profundidad_sondaje_mm')->nullable();
            $t->text('observaciones')->nullable();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
        });
        Restricciones::valoresPermitidos('implante_control', 'estabilidad', ['firme', 'movilidad_leve', 'movil']);
        Restricciones::inmutableSiAtencionFirmada('implante_control');

        Schema::create('sesion_estetica', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('atencion_id')->constrained('atencion')->restrictOnDelete();
            $t->foreignId('paciente_id')->constrained('paciente')->restrictOnDelete();
            $t->foreignId('profesional_id')->constrained('profesional')->restrictOnDelete();
            $t->foreignId('servicio_id')->constrained('servicio')->restrictOnDelete();
            $t->foreignId('consentimiento_id')->constrained('consentimiento')->restrictOnDelete(); // sin consentimiento no hay sesión
            $t->string('zona', 20);
            $t->string('tecnica', 120)->nullable();
            $t->text('observaciones')->nullable();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
        });
        Restricciones::valoresPermitidos('sesion_estetica', 'zona', ['tercio_superior', 'glabela', 'patas_de_gallo', 'surco_nasogeniano', 'labios', 'menton', 'pomulos', 'linea_mandibular', 'atm', 'otro']);
        // El consentimiento debe ser de la misma atención.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION sesion_estetica_consentimiento() RETURNS trigger AS $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM consentimiento WHERE id = NEW.consentimiento_id AND atencion_id = NEW.atencion_id) THEN
                    RAISE EXCEPTION 'la sesión estética exige un consentimiento registrado en la misma atención' USING ERRCODE = 'P0001';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER sesion_estetica_consentimiento BEFORE INSERT OR UPDATE ON sesion_estetica FOR EACH ROW EXECUTE FUNCTION sesion_estetica_consentimiento();
        SQL);
        Restricciones::inmutableSiAtencionFirmada('sesion_estetica');

        Schema::create('sesion_estetica_insumo', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('sesion_estetica_id')->constrained('sesion_estetica')->restrictOnDelete();
            $t->foreignId('producto_id')->constrained('producto')->restrictOnDelete();
            $t->foreignId('lote_id')->constrained('lote')->restrictOnDelete();       // invariante 2.16: nunca null
            $t->decimal('cantidad', 10, 3);
            $t->string('unidad', 10);
            $t->foreignId('movimiento_inventario_id')->constrained('movimiento_inventario')->restrictOnDelete();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
        });
        Restricciones::valoresPermitidos('sesion_estetica_insumo', 'unidad', ['ui', 'ml']);
        DB::statement('ALTER TABLE sesion_estetica_insumo ADD CONSTRAINT estetica_cantidad_positiva CHECK (cantidad > 0)');
        Restricciones::soloAgregar('sesion_estetica_insumo');
    }

    public function down(): void
    {
        Schema::dropIfExists('sesion_estetica_insumo');
        Schema::dropIfExists('sesion_estetica');
        Schema::dropIfExists('implante_control');
        Schema::dropIfExists('implante_colocado');
        foreach (['implante_trazable', 'sesion_estetica_consentimiento', 'implante_control_bloqueo_por_atencion_firmada', 'sesion_estetica_bloqueo_por_atencion_firmada', 'sesion_estetica_insumo_solo_agregar'] as $f) {
            Restricciones::eliminarFuncion($f);
        }
    }
};
