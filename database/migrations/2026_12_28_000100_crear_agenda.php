<?php

use App\Support\BaseDeDatos\Restricciones;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// docs/modelo-datos.md §6 (cita, sillon) y §25 (sala de espera).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sillon', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('sede_id')->constrained('sede')->restrictOnDelete();
            $t->string('nombre', 60);
            $t->boolean('activo')->default(true);
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->unique(['sede_id', 'nombre']);
        });

        Schema::create('cita', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('sede_id')->constrained('sede')->restrictOnDelete();
            $t->foreignId('sillon_id')->constrained('sillon')->restrictOnDelete();
            $t->foreignId('profesional_id')->constrained('profesional')->restrictOnDelete();
            $t->foreignId('paciente_id')->constrained('paciente')->restrictOnDelete();
            $t->timestampTz('inicia_en');
            $t->timestampTz('termina_en');
            $t->string('estado', 20)->default('programada');
            $t->string('motivo', 255)->nullable();
            $t->timestampTz('llego_el')->nullable();
            $t->timestampTz('paso_a_sillon_el')->nullable();
            $t->timestampTz('recordatorio_enviado_en')->nullable();
            $t->text('motivo_cancelacion')->nullable();
            $t->foreignId('creada_por_id')->nullable()->constrained('usuario')->restrictOnDelete();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->index(['empresa_id', 'sede_id', 'inicia_en']);
            $t->index(['empresa_id', 'paciente_id']);
        });
        Restricciones::valoresPermitidos('cita', 'estado', ['programada', 'confirmada', 'en_sala_espera', 'en_atencion', 'atendida', 'no_asistio', 'cancelada']);
        DB::statement('ALTER TABLE cita ADD CONSTRAINT cita_termina_despues CHECK (termina_en > inicia_en)');

        // Dos citas vigentes no pueden ocupar el mismo sillón ni al mismo profesional
        // a la misma hora. La regla vive en la base de datos, no solo en el formulario.
        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');
        DB::statement("ALTER TABLE cita ADD CONSTRAINT cita_sillon_sin_cruce EXCLUDE USING gist (sillon_id WITH =, tstzrange(inicia_en, termina_en) WITH &&) WHERE (estado NOT IN ('cancelada', 'no_asistio'))");
        DB::statement("ALTER TABLE cita ADD CONSTRAINT cita_profesional_sin_cruce EXCLUDE USING gist (profesional_id WITH =, tstzrange(inicia_en, termina_en) WITH &&) WHERE (estado NOT IN ('cancelada', 'no_asistio'))");

        Schema::table('atencion', function (Blueprint $t) {
            $t->foreign('cita_id')->references('id')->on('cita')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('atencion', fn (Blueprint $t) => $t->dropForeign(['cita_id']));
        Schema::dropIfExists('cita');
        Schema::dropIfExists('sillon');
    }
};
