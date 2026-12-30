<?php

use App\Support\BaseDeDatos\Restricciones;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Campos personalizables por clínica (modelo de datos §18, invariante 2.19). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campo_personalizado', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->string('ambito', 20);
            $t->string('especialidad', 60)->nullable();
            $t->string('clave', 60);
            $t->string('etiqueta', 120);
            $t->string('tipo', 12);
            $t->jsonb('opciones')->nullable();
            $t->boolean('obligatorio')->default(false);
            $t->unsignedSmallInteger('orden')->default(0);
            $t->boolean('activo')->default(true);
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->unique(['empresa_id', 'ambito', 'clave']);
        });
        Restricciones::valoresPermitidos('campo_personalizado', 'ambito', ['paciente', 'atencion', 'caso_ortodoncia', 'sesion_estetica']);
        Restricciones::valoresPermitidos('campo_personalizado', 'tipo', ['texto', 'texto_largo', 'numero', 'fecha', 'seleccion', 'booleano']);
        DB::statement("ALTER TABLE campo_personalizado ADD CONSTRAINT campo_clave_formato CHECK (clave ~ '^[a-z][a-z0-9_]*$')");
        DB::statement("ALTER TABLE campo_personalizado ADD CONSTRAINT campo_seleccion_con_opciones CHECK (tipo <> 'seleccion' OR jsonb_array_length(opciones) > 0)");
        // Un campo propio no puede llamarse como un campo normado: se agrega, no reemplaza (2.19).
        DB::statement("ALTER TABLE campo_personalizado ADD CONSTRAINT campo_no_pisa_normados CHECK (clave NOT IN ('motivo_consulta', 'anamnesis', 'examen_estomatologico', 'diagnostico_cie10', 'plan_terapeutico'))");
        // Una vez creado, el campo no cambia de ámbito, clave ni tipo: los valores guardados dependen de eso.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION campo_personalizado_estructura_fija() RETURNS trigger AS $$
            BEGIN
                IF NEW.ambito <> OLD.ambito OR NEW.clave <> OLD.clave OR NEW.tipo <> OLD.tipo THEN
                    RAISE EXCEPTION 'un campo personalizado no cambia de ámbito, clave ni tipo: desactívalo y crea otro' USING ERRCODE = 'P0001';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER campo_personalizado_estructura_fija BEFORE UPDATE ON campo_personalizado
                FOR EACH ROW EXECUTE FUNCTION campo_personalizado_estructura_fija();
        SQL);

        Schema::create('valor_campo_personalizado', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('campo_id')->constrained('campo_personalizado')->restrictOnDelete();
            $t->unsignedBigInteger('entidad_id');
            $t->text('valor')->nullable();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->unique(['campo_id', 'entidad_id']);
        });

        // El valor hereda la inmutabilidad de la entidad que acompaña (2.19).
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION valor_campo_sigue_a_su_entidad() RETURNS trigger AS $$
            DECLARE
                fila record;
                amb text;
                v_atencion bigint;
            BEGIN
                fila := CASE WHEN TG_OP = 'DELETE' THEN OLD ELSE NEW END;
                SELECT ambito INTO amb FROM campo_personalizado WHERE id = fila.campo_id;
                IF amb = 'atencion' THEN
                    v_atencion := fila.entidad_id;
                ELSIF amb = 'sesion_estetica' THEN
                    SELECT atencion_id INTO v_atencion FROM sesion_estetica WHERE id = fila.entidad_id;
                END IF;
                IF v_atencion IS NOT NULL AND EXISTS (SELECT 1 FROM atencion WHERE id = v_atencion AND firmada_en IS NOT NULL) THEN
                    RAISE EXCEPTION 'atencion firmada: su campo personalizado no admite % (CLAUDE.md 2.19)', TG_OP USING ERRCODE = 'P0001';
                END IF;
                IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER valor_campo_sigue_a_su_entidad BEFORE INSERT OR UPDATE OR DELETE ON valor_campo_personalizado
                FOR EACH ROW EXECUTE FUNCTION valor_campo_sigue_a_su_entidad();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('valor_campo_personalizado');
        Restricciones::eliminarFuncion('valor_campo_sigue_a_su_entidad');
        Schema::dropIfExists('campo_personalizado');
        Restricciones::eliminarFuncion('campo_personalizado_estructura_fija');
    }
};
