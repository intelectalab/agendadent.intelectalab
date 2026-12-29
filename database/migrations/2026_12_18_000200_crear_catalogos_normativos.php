<?php

use App\Support\BaseDeDatos\Restricciones;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// docs/modelo-datos.md §3, "Catálogos normativos" y "Simbología del catálogo".
// Los catálogos son datos de referencia versionados, comunes a todas las
// empresas (no llevan empresa_id). El contenido se carga con seeders, nunca aquí.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalogo_pieza_fdi', function (Blueprint $t) {
            $t->smallInteger('codigo')->primary(); // 11..48 permanente, 51..85 decidua
            $t->smallInteger('cuadrante');
            $t->string('denticion', 12);
            $t->date('vigente_desde');
            $t->date('vigente_hasta')->nullable();
        });
        Restricciones::valoresPermitidos('catalogo_pieza_fdi', 'denticion', ['permanente', 'decidua']);

        Schema::create('catalogo_hallazgo', function (Blueprint $t) {
            $t->id();
            $t->string('codigo', 20);
            $t->string('nombre');
            $t->string('color', 5);   // Normado: no configurable por empresa (2.21)
            $t->string('ambito', 10);
            $t->string('sigla', 10)->nullable();
            $t->string('norma', 60);  // Ej. "NTS 188-MINSA/DGIESP-2022"
            $t->date('vigente_desde');
            $t->date('vigente_hasta')->nullable();
            $t->unique(['codigo', 'vigente_desde']);
        });
        Restricciones::valoresPermitidos('catalogo_hallazgo', 'color', ['rojo', 'azul', 'gris']);
        Restricciones::valoresPermitidos('catalogo_hallazgo', 'ambito', ['superficie', 'pieza']);

        Schema::create('catalogo_cie10', function (Blueprint $t) {
            $t->string('codigo', 10)->primary();
            $t->string('descripcion', 500);
            $t->date('vigente_desde');
            $t->date('vigente_hasta')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalogo_cie10');
        Schema::dropIfExists('catalogo_hallazgo');
        Schema::dropIfExists('catalogo_pieza_fdi');
    }
};
