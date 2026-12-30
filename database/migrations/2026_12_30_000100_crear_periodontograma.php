<?php

use App\Support\BaseDeDatos\Restricciones;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Periodontograma (docs/modelo-datos.md §3): seis sitios por pieza, versionado por atención. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('periodontograma', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('historia_clinica_id')->constrained('historia_clinica')->restrictOnDelete();
            $t->foreignId('atencion_id')->unique()->constrained('atencion')->restrictOnDelete();
            $t->foreignId('periodontograma_previo_id')->nullable()->constrained('periodontograma')->restrictOnDelete();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
        });

        Schema::create('periodontograma_pieza', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('periodontograma_id')->constrained('periodontograma')->restrictOnDelete();
            $t->unsignedSmallInteger('pieza_fdi');
            $t->boolean('ausente')->default(false);
            $t->unsignedSmallInteger('movilidad')->nullable();
            $t->unsignedSmallInteger('furca')->nullable();
            $t->unique(['periodontograma_id', 'pieza_fdi']);
        });
        DB::statement('ALTER TABLE periodontograma_pieza ADD CONSTRAINT perio_pieza_grados CHECK ((movilidad IS NULL OR movilidad BETWEEN 0 AND 3) AND (furca IS NULL OR furca BETWEEN 0 AND 3))');

        Schema::create('periodontograma_medicion', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('periodontograma_id')->constrained('periodontograma')->restrictOnDelete();
            $t->unsignedSmallInteger('pieza_fdi');
            $t->string('sitio', 2);
            $t->smallInteger('profundidad_sondaje')->nullable();
            $t->smallInteger('recesion')->nullable();
            $t->boolean('sangrado')->default(false);
            $t->boolean('placa')->default(false);
            $t->unique(['periodontograma_id', 'pieza_fdi', 'sitio']);
        });
        Restricciones::valoresPermitidos('periodontograma_medicion', 'sitio', ['mv', 'v', 'dv', 'ml', 'l', 'dl']);
        DB::statement('ALTER TABLE periodontograma_medicion ADD CONSTRAINT perio_medidas_rango CHECK ((profundidad_sondaje IS NULL OR profundidad_sondaje BETWEEN 0 AND 15) AND (recesion IS NULL OR recesion BETWEEN -5 AND 15))');
        DB::statement('ALTER TABLE periodontograma_pieza ADD CONSTRAINT perio_pieza_fdi FOREIGN KEY (pieza_fdi) REFERENCES catalogo_pieza_fdi (codigo)');
        DB::statement('ALTER TABLE periodontograma_medicion ADD CONSTRAINT perio_medicion_fdi FOREIGN KEY (pieza_fdi) REFERENCES catalogo_pieza_fdi (codigo)');

        Restricciones::inmutableSiAtencionFirmada('periodontograma');
        Restricciones::inmutableSiAtencionFirmada('periodontograma_pieza', '(SELECT atencion_id FROM periodontograma WHERE id = {fila}.periodontograma_id)');
        Restricciones::inmutableSiAtencionFirmada('periodontograma_medicion', '(SELECT atencion_id FROM periodontograma WHERE id = {fila}.periodontograma_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('periodontograma_medicion');
        Schema::dropIfExists('periodontograma_pieza');
        Schema::dropIfExists('periodontograma');
        foreach (['periodontograma', 'periodontograma_pieza', 'periodontograma_medicion'] as $t) {
            Restricciones::eliminarFuncion("{$t}_bloqueo_por_atencion_firmada");
        }
    }
};
