<?php

use App\Support\BaseDeDatos\Restricciones;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// docs/modelo-datos.md §1. Contexto multiempresa.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('empresa', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique(); // DECISIÓN ABIERTA (vacío del diccionario): id público UUID como columna aparte
            $t->char('ruc', 11)->unique();
            $t->string('razon_social');
            $t->string('nombre_comercial')->nullable();
            $t->string('plan', 20);
            $t->string('estado', 20)->default('activa');
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->timestampTz('borrado_en')->nullable();
        });
        Restricciones::valoresPermitidos('empresa', 'plan', ['consultorio', 'clinica', 'multisede']);
        Restricciones::valoresPermitidos('empresa', 'estado', ['activa', 'suspendida', 'cancelada']);

        Schema::create('sede', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->string('nombre');
            $t->string('codigo_renipress', 20)->nullable();
            $t->string('categoria', 20)->nullable();
            $t->string('direccion');
            $t->char('ubigeo', 6)->nullable();
            $t->string('serie_comprobante', 4)->nullable(); // Ver ambigüedad de series en el análisis
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->index(['empresa_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sede');
        Schema::dropIfExists('empresa');
    }
};
