<?php

use App\Support\BaseDeDatos\Restricciones;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Campañas de reactivación (modelo-datos §9). Nunca le llegan a quien no aceptó campañas. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campania', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->string('nombre', 120);
            $t->string('tipo', 14);
            $t->jsonb('criterio');
            $t->string('canal', 16);
            $t->string('plantilla_mensaje', 80);
            $t->string('estado', 10)->default('borrador');
            $t->timestampTz('enviada_en')->nullable();
            $t->foreignId('creada_por_id')->constrained('usuario')->restrictOnDelete();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
        });
        Restricciones::valoresPermitidos('campania', 'tipo', ['reactivacion', 'control', 'promocional']);
        Restricciones::valoresPermitidos('campania', 'canal', ['whatsapp', 'whatsapp_manual']);
        Restricciones::valoresPermitidos('campania', 'estado', ['borrador', 'enviada', 'cerrada']);

        Schema::create('campania_destinatario', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('campania_id')->constrained('campania')->cascadeOnDelete();
            $t->foreignId('paciente_id')->constrained('paciente')->restrictOnDelete();
            $t->string('estado', 10)->default('pendiente');
            $t->string('motivo_exclusion', 60)->nullable();
            $t->string('razon', 120)->nullable();
            $t->timestampTz('enviado_en')->nullable();
            $t->foreignId('mensaje_id')->nullable()->constrained('mensaje_enviado')->restrictOnDelete();
            $t->foreignId('cita_id')->nullable()->constrained('cita')->restrictOnDelete();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->unique(['campania_id', 'paciente_id']);
        });
        Restricciones::valoresPermitidos('campania_destinatario', 'estado', ['pendiente', 'enviado', 'fallido', 'respondio', 'agendo', 'excluido']);
    }

    public function down(): void
    {
        Schema::dropIfExists('campania_destinatario');
        Schema::dropIfExists('campania');
    }
};
