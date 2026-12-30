<?php

use App\Support\BaseDeDatos\Restricciones;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Ficha de endodoncia (docs/modelo-datos.md §21). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tratamiento_endodoncia', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('atencion_id')->constrained('atencion')->restrictOnDelete();
            $t->smallInteger('pieza_fdi');
            $t->string('diagnostico_pulpar', 40);
            $t->string('diagnostico_periapical', 40);
            $t->string('tecnica_instrumentacion', 120)->nullable();
            $t->string('tecnica_obturacion', 120)->nullable();
            $t->string('cemento', 80)->nullable();
            $t->unsignedSmallInteger('sesiones')->default(1);
            $t->text('complicaciones')->nullable();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->unique(['atencion_id', 'pieza_fdi']);
        });
        Restricciones::valoresPermitidos('tratamiento_endodoncia', 'diagnostico_pulpar', ['pulpa_sana', 'pulpitis_reversible', 'pulpitis_irreversible_sintomatica', 'pulpitis_irreversible_asintomatica', 'necrosis_pulpar', 'previamente_tratado', 'previamente_iniciado']);
        Restricciones::valoresPermitidos('tratamiento_endodoncia', 'diagnostico_periapical', ['tejidos_normales', 'periodontitis_apical_sintomatica', 'periodontitis_apical_asintomatica', 'absceso_apical_agudo', 'absceso_apical_cronico', 'osteitis_condensante']);

        Schema::create('conducto', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('tratamiento_id')->constrained('tratamiento_endodoncia')->restrictOnDelete();
            $t->string('nombre', 6);
            $t->decimal('longitud_trabajo_mm', 4, 1);
            $t->string('referencia_cuspidea', 40);
            $t->string('lima_maestra', 20)->nullable();
            $t->boolean('obturado')->default(false);
            $t->unique(['tratamiento_id', 'nombre']);
        });
        Restricciones::valoresPermitidos('conducto', 'nombre', ['unico', 'MB', 'MB2', 'DB', 'P', 'MV', 'DV', 'V', 'L', 'M', 'D']);
        // La longitud sin referencia cuspídea no sirve: las dos son obligatorias.
        DB::statement("ALTER TABLE conducto ADD CONSTRAINT conducto_medida_con_referencia CHECK (longitud_trabajo_mm BETWEEN 5 AND 40 AND length(trim(referencia_cuspidea)) > 0)");

        Schema::create('prueba_vitalidad', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('atencion_id')->constrained('atencion')->restrictOnDelete();
            $t->smallInteger('pieza_fdi');
            $t->string('tipo', 25);
            $t->string('resultado', 15);
            $t->smallInteger('pieza_control_fdi')->nullable();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
        });
        Restricciones::valoresPermitidos('prueba_vitalidad', 'tipo', ['frio', 'calor', 'electrica', 'percusion_vertical', 'percusion_horizontal', 'palpacion']);
        Restricciones::valoresPermitidos('prueba_vitalidad', 'resultado', ['normal', 'exagerada', 'disminuida', 'negativa', 'dolorosa', 'no_dolorosa']);
        DB::statement('ALTER TABLE prueba_vitalidad ADD CONSTRAINT prueba_control_distinta CHECK (pieza_control_fdi IS NULL OR pieza_control_fdi <> pieza_fdi)');

        foreach (['tratamiento_endodoncia' => 'tratamiento_endo_fdi', 'prueba_vitalidad' => 'prueba_vitalidad_fdi'] as $tabla => $fk) {
            DB::statement("ALTER TABLE {$tabla} ADD CONSTRAINT {$fk} FOREIGN KEY (pieza_fdi) REFERENCES catalogo_pieza_fdi (codigo)");
        }
        Restricciones::inmutableSiAtencionFirmada('tratamiento_endodoncia');
        Restricciones::inmutableSiAtencionFirmada('prueba_vitalidad');
        Restricciones::inmutableSiAtencionFirmada('conducto', '(SELECT atencion_id FROM tratamiento_endodoncia WHERE id = {fila}.tratamiento_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('conducto');
        Schema::dropIfExists('tratamiento_endodoncia');
        Schema::dropIfExists('prueba_vitalidad');
        foreach (['tratamiento_endodoncia', 'prueba_vitalidad', 'conducto'] as $t) {
            Restricciones::eliminarFuncion("{$t}_bloqueo_por_atencion_firmada");
        }
    }
};
