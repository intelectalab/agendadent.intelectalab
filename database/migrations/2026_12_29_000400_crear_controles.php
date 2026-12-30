<?php

use App\Support\BaseDeDatos\Restricciones;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Recordatorios de control (docs/modelo-datos.md §9). El control nace solo al firmar
 * la atención que lo origina: no existe control sin acto clínico firmado.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Procedimiento principal de la atención: define a cuántos meses toca el control.
        Schema::table('atencion', function (Blueprint $t) {
            $t->foreignId('servicio_id')->nullable()->constrained('servicio')->restrictOnDelete();
        });

        Schema::create('regla_control', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('servicio_id')->nullable()->constrained('servicio')->restrictOnDelete(); // null = regla general
            $t->unsignedSmallInteger('meses_hasta_control');
            $t->string('canal', 10)->default('whatsapp');
            $t->unsignedSmallInteger('dias_antelacion')->default(15);
            $t->boolean('activa')->default(true);
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->unique(['empresa_id', 'servicio_id']);
        });
        DB::statement('CREATE UNIQUE INDEX regla_control_general_unica ON regla_control (empresa_id) WHERE servicio_id IS NULL');
        DB::statement('ALTER TABLE regla_control ADD CONSTRAINT regla_control_meses CHECK (meses_hasta_control BETWEEN 1 AND 60)');
        DB::statement('ALTER TABLE regla_control ADD CONSTRAINT regla_control_antelacion CHECK (dias_antelacion BETWEEN 0 AND 90)');
        Restricciones::valoresPermitidos('regla_control', 'canal', ['whatsapp', 'correo', 'ambos']);

        Schema::create('preferencia_contacto', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('paciente_id')->unique()->constrained('paciente')->restrictOnDelete();
            $t->boolean('acepta_recordatorios')->default(true);
            $t->boolean('acepta_campanias')->default(false);
            $t->string('canal_preferido', 10)->default('whatsapp');
            $t->timestampTz('revocado_en')->nullable();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
        });
        Restricciones::valoresPermitidos('preferencia_contacto', 'canal_preferido', ['whatsapp', 'correo', 'llamada']);

        Schema::create('control_programado', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('sede_id')->constrained('sede')->restrictOnDelete();
            $t->foreignId('paciente_id')->constrained('paciente')->restrictOnDelete();
            $t->foreignId('regla_control_id')->constrained('regla_control')->restrictOnDelete();
            $t->foreignId('atencion_origen_id')->unique()->constrained('atencion')->restrictOnDelete();
            $t->foreignId('servicio_id')->nullable()->constrained('servicio')->restrictOnDelete();
            $t->foreignId('profesional_id')->constrained('profesional')->restrictOnDelete();
            $t->date('vence_el');
            $t->string('estado', 12)->default('programado');
            $t->timestampTz('avisado_en')->nullable();
            $t->unsignedSmallInteger('avisos')->default(0);
            $t->foreignId('cita_id')->nullable()->constrained('cita')->restrictOnDelete();
            $t->text('motivo_descarte')->nullable();
            $t->foreignId('descartado_por_id')->nullable()->constrained('usuario')->restrictOnDelete();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->index(['empresa_id', 'estado', 'vence_el']);
        });
        Restricciones::valoresPermitidos('control_programado', 'estado', ['programado', 'avisado', 'agendado', 'descartado']);
        DB::statement("ALTER TABLE control_programado ADD CONSTRAINT control_descarte_con_motivo CHECK (estado <> 'descartado' OR length(trim(coalesce(motivo_descarte, ''))) > 0)");
        DB::statement("ALTER TABLE control_programado ADD CONSTRAINT control_agendado_con_cita CHECK (estado <> 'agendado' OR cita_id IS NOT NULL)");

        // Invariante 2.14: no existe control sin una atención firmada. Y no se borra: se descarta con motivo.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION control_requiere_atencion_firmada() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Un control no se elimina: se descarta con motivo' USING ERRCODE = 'P0001';
                END IF;
                IF TG_OP = 'INSERT' AND NOT EXISTS (SELECT 1 FROM atencion WHERE id = NEW.atencion_origen_id AND firmada_en IS NOT NULL) THEN
                    RAISE EXCEPTION 'CONTROL_REQUIERE_ATENCION: el control nace de una atención firmada' USING ERRCODE = 'P0001';
                END IF;
                IF TG_OP = 'UPDATE' AND OLD.estado = 'descartado' THEN
                    RAISE EXCEPTION 'Un control descartado ya no cambia' USING ERRCODE = 'P0001';
                END IF;
                IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER control_requiere_atencion_firmada BEFORE INSERT OR UPDATE OR DELETE ON control_programado
                FOR EACH ROW EXECUTE FUNCTION control_requiere_atencion_firmada();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('control_programado');
        Restricciones::eliminarFuncion('control_requiere_atencion_firmada');
        Schema::dropIfExists('preferencia_contacto');
        Schema::dropIfExists('regla_control');
        Schema::table('atencion', fn (Blueprint $t) => $t->dropConstrainedForeignId('servicio_id'));
    }
};
