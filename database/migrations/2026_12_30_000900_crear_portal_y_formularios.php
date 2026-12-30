<?php

use App\Support\BaseDeDatos\Restricciones;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Portal del paciente y formularios de admisión (modelo-datos §8, CLAUDE.md 2.10). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usuario_paciente', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('paciente_id')->unique()->constrained('paciente')->restrictOnDelete();
            $t->string('correo', 120);
            $t->string('clave_hash', 255)->nullable();
            $t->string('token_activacion', 64)->nullable();   // se guarda el hash, no el token
            $t->timestampTz('token_vence_en')->nullable();
            $t->timestampTz('ultimo_acceso_en')->nullable();
            $t->boolean('activo')->default(true);
            $t->string('remember_token', 100)->nullable();
            $t->foreignId('invitado_por_id')->constrained('usuario')->restrictOnDelete();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->unique(['empresa_id', 'correo']);
        });

        Schema::create('solicitud_cita', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('sede_id')->constrained('sede')->restrictOnDelete();
            $t->foreignId('paciente_id')->constrained('paciente')->restrictOnDelete();
            $t->foreignId('profesional_preferido_id')->nullable()->constrained('profesional')->restrictOnDelete();
            $t->string('motivo', 255);
            $t->date('fecha_preferida');
            $t->string('franja_preferida', 10);
            $t->string('estado', 10)->default('pendiente');
            $t->text('respuesta')->nullable();
            $t->foreignId('cita_id')->nullable()->constrained('cita')->restrictOnDelete();
            $t->foreignId('atendida_por_id')->nullable()->constrained('usuario')->restrictOnDelete();
            $t->timestampTz('solicitada_en');
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
        });
        Restricciones::valoresPermitidos('solicitud_cita', 'franja_preferida', ['manana', 'tarde', 'noche']);
        Restricciones::valoresPermitidos('solicitud_cita', 'estado', ['pendiente', 'confirmada', 'rechazada', 'caducada', 'cancelada']);
        DB::statement("ALTER TABLE solicitud_cita ADD CONSTRAINT solicitud_confirmada_con_cita CHECK ((estado = 'confirmada') = (cita_id IS NOT NULL))");

        Schema::create('formulario_admision', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->uuid('grupo');                    // todas las versiones de un mismo formulario
            $t->string('nombre', 120);
            $t->unsignedSmallInteger('version');
            $t->jsonb('campos');
            $t->boolean('activo')->default(true);
            $t->boolean('en_portal')->default(true);
            $t->foreignId('creado_por_id')->constrained('usuario')->restrictOnDelete();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->unique(['grupo', 'version']);
        });
        // Una versión publicada no cambia sus preguntas: cambiar es crear otra versión.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION formulario_version_fija() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' OR NEW.campos::text <> OLD.campos::text OR NEW.version <> OLD.version OR NEW.grupo <> OLD.grupo THEN
                    RAISE EXCEPTION 'FORMULARIO_VERSIONADO: las preguntas de una versión no cambian; crea una versión nueva' USING ERRCODE = 'P0001';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER formulario_version_fija BEFORE UPDATE OR DELETE ON formulario_admision FOR EACH ROW EXECUTE FUNCTION formulario_version_fija();
        SQL);

        Schema::create('formulario_respuesta', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('formulario_id')->constrained('formulario_admision')->restrictOnDelete();
            $t->unsignedSmallInteger('version_formulario');
            $t->jsonb('campos');                  // copia de las preguntas tal como se respondieron
            $t->foreignId('paciente_id')->constrained('paciente')->restrictOnDelete();
            $t->foreignId('cita_id')->nullable()->constrained('cita')->restrictOnDelete();
            $t->jsonb('respuestas');
            $t->boolean('tiene_alertas')->default(false);
            $t->string('origen', 10);
            $t->timestampTz('completado_en');
            $t->foreignId('registrado_por_id')->nullable()->constrained('usuario')->restrictOnDelete();
            $t->foreignId('revisado_por_id')->nullable()->constrained('usuario')->restrictOnDelete();
            $t->timestampTz('revisado_en')->nullable();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
        });
        Restricciones::valoresPermitidos('formulario_respuesta', 'origen', ['portal', 'clinica']);
        // Lo que el paciente declaró no se toca; solo se marca como revisado una vez.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION respuesta_solo_se_revisa() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' OR OLD.revisado_por_id IS NOT NULL
                   OR (to_jsonb(NEW) - ARRAY['revisado_por_id', 'revisado_en', 'actualizado_en']) <> (to_jsonb(OLD) - ARRAY['revisado_por_id', 'revisado_en', 'actualizado_en']) THEN
                    RAISE EXCEPTION 'RESPUESTA_INMUTABLE: lo declarado por el paciente no se modifica' USING ERRCODE = 'P0001';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER respuesta_solo_se_revisa BEFORE UPDATE OR DELETE ON formulario_respuesta FOR EACH ROW EXECUTE FUNCTION respuesta_solo_se_revisa();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('formulario_respuesta');
        Restricciones::eliminarFuncion('respuesta_solo_se_revisa');
        Schema::dropIfExists('formulario_admision');
        Restricciones::eliminarFuncion('formulario_version_fija');
        Schema::dropIfExists('solicitud_cita');
        Schema::dropIfExists('usuario_paciente');
    }
};
