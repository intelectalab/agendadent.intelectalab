<?php

use App\Support\BaseDeDatos\Restricciones;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// docs/modelo-datos.md §3. Invariantes 2.2, 2.3, 2.4 y 2.21.
// La estructura queda lista; el catálogo de hallazgos NTS 188 está VACÍO a propósito.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('odontograma', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('historia_clinica_id')->constrained('historia_clinica')->restrictOnDelete();
            $t->foreignId('atencion_id')->nullable()->constrained('atencion')->restrictOnDelete();
            $t->string('tipo', 10);
            $t->string('dentadura', 12);
            $t->foreignId('odontograma_previo_id')->nullable()->constrained('odontograma')->restrictOnDelete();
            $t->timestampTz('firmado_en')->nullable();
            $t->char('hash_contenido', 64)->nullable();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->index(['empresa_id', 'historia_clinica_id']);
        });
        Restricciones::valoresPermitidos('odontograma', 'tipo', ['inicial', 'evolucion']);
        Restricciones::valoresPermitidos('odontograma', 'dentadura', ['permanente', 'decidua', 'mixta']);
        // 2.3: como máximo un odontograma inicial por historia clínica.
        DB::statement("CREATE UNIQUE INDEX odontograma_un_inicial_por_historia ON odontograma (historia_clinica_id) WHERE tipo = 'inicial'");
        Restricciones::inmutableAlFirmar('odontograma', 'firmado_en');

        Schema::create('hallazgo', function (Blueprint $t) {
            $t->id();
            // empresa_id también en la tabla hija: ver contradicción B3 del análisis.
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('odontograma_id')->constrained('odontograma')->restrictOnDelete();
            $t->smallInteger('pieza_fdi');
            $t->foreign('pieza_fdi')->references('codigo')->on('catalogo_pieza_fdi')->restrictOnDelete();
            $t->string('superficie', 20)->nullable();
            $t->foreignId('catalogo_hallazgo_id')->constrained('catalogo_hallazgo')->restrictOnDelete();
            $t->string('posicion_recuadro', 10);
            $t->string('estado', 10)->nullable();
            $t->string('especificaciones')->nullable();
            $t->text('observaciones')->nullable();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->index(['empresa_id', 'odontograma_id']);
        });
        Restricciones::valoresPermitidos('hallazgo', 'superficie', ['vestibular', 'palatina_lingual', 'mesial', 'distal', 'oclusal_incisal']);
        Restricciones::valoresPermitidos('hallazgo', 'posicion_recuadro', ['superior', 'inferior']);
        Restricciones::valoresPermitidos('hallazgo', 'estado', ['bueno', 'malo', 'por_hacer']);
        Restricciones::hijoInmutableSiPadreFirmado('hallazgo', 'odontograma_id', 'odontograma', 'firmado_en');
    }

    public function down(): void
    {
        Schema::dropIfExists('hallazgo');
        Schema::dropIfExists('odontograma');
        foreach (['odontograma_inmutable_al_firmar', 'hallazgo_bloqueo_por_odontograma_firmado'] as $f) {
            Restricciones::eliminarFuncion($f);
        }
    }
};
