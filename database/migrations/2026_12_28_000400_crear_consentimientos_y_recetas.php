<?php

use App\Support\BaseDeDatos\Restricciones;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// docs/modelo-datos.md §2 (consentimiento) y §5 (receta). CLAUDE.md 2.2 y 2.5.
return new class extends Migration
{
    public function up(): void
    {
        // Texto versionado de cada consentimiento. Un texto usado no se reescribe:
        // se publica una versión nueva.
        Schema::create('plantilla_consentimiento', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->string('tipo', 20);
            $t->string('titulo', 160);
            $t->text('texto');
            $t->string('version', 20);
            $t->boolean('activa')->default(true);
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->unique(['empresa_id', 'tipo', 'titulo', 'version']);
        });
        Restricciones::valoresPermitidos('plantilla_consentimiento', 'tipo', ['informado', 'tratamiento_datos', 'uso_imagenes']);
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION plantilla_texto_inmutable() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' OR NEW.texto <> OLD.texto OR NEW.version <> OLD.version OR NEW.tipo <> OLD.tipo OR NEW.titulo <> OLD.titulo THEN
                    RAISE EXCEPTION 'plantilla_consentimiento: el texto publicado no cambia, se crea una versión nueva' USING ERRCODE = 'P0001';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER plantilla_texto_inmutable BEFORE UPDATE OR DELETE ON plantilla_consentimiento
                FOR EACH ROW EXECUTE FUNCTION plantilla_texto_inmutable();
        SQL);

        Schema::create('consentimiento', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('atencion_id')->constrained('atencion')->restrictOnDelete();
            $t->foreignId('plantilla_id')->constrained('plantilla_consentimiento')->restrictOnDelete();
            $t->string('tipo', 20);
            $t->string('texto_version', 20);
            $t->string('medio', 30);
            $t->string('documento_ruta', 512);
            $t->string('documento_nombre', 255);
            $t->char('documento_hash', 64);
            $t->foreignId('registrado_por_id')->constrained('usuario')->restrictOnDelete();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
        });
        Restricciones::valoresPermitidos('consentimiento', 'tipo', ['informado', 'tratamiento_datos', 'uso_imagenes']);
        // Sin "firma_electronica_paciente": prohibido para el consentimiento informado (NTS 139, CLAUDE.md).
        Restricciones::valoresPermitidos('consentimiento', 'medio', ['manuscrito_digitalizado', 'biometrico_presencial']);
        Restricciones::soloAgregar('consentimiento');

        Schema::create('receta', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('atencion_id')->constrained('atencion')->restrictOnDelete();
            $t->foreignId('profesional_id')->constrained('profesional')->restrictOnDelete();
            $t->text('indicaciones_generales')->nullable();
            $t->timestampTz('firmada_en')->nullable();
            $t->text('firma_valor')->nullable();
            $t->text('firma_certificado')->nullable();
            $t->text('firma_sello_tiempo')->nullable();
            $t->char('hash_contenido', 64)->nullable();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
        });
        Restricciones::inmutableAlFirmar('receta', 'firmada_en');

        Schema::create('receta_item', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('receta_id')->constrained('receta')->restrictOnDelete();
            $t->unsignedBigInteger('producto_id')->nullable(); // FK cuando exista el módulo de inventario
            $t->string('denominacion_libre', 200);
            $t->string('dosis', 100);
            $t->string('frecuencia', 100);
            $t->string('duracion', 100);
            $t->text('indicaciones')->nullable();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
        });
        Restricciones::hijoInmutableSiPadreFirmado('receta_item', 'receta_id', 'receta', 'firmada_en');
    }

    public function down(): void
    {
        foreach (['receta_item', 'receta', 'consentimiento', 'plantilla_consentimiento'] as $tabla) {
            Schema::dropIfExists($tabla);
        }
        foreach (['plantilla_texto_inmutable', 'consentimiento_solo_agregar', 'receta_inmutable_al_firmar', 'receta_item_bloqueo_por_receta_firmado'] as $f) {
            Restricciones::eliminarFuncion($f);
        }
    }
};
