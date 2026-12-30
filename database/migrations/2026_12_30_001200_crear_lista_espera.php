<?php

use App\Support\BaseDeDatos\Restricciones;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Lista de espera (modelo de datos §25): a quién llamar cuando se libera un espacio. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lista_espera', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('sede_id')->constrained('sede')->restrictOnDelete();
            $t->foreignId('paciente_id')->constrained('paciente')->restrictOnDelete();
            $t->foreignId('profesional_id')->nullable()->constrained('profesional')->restrictOnDelete();
            $t->foreignId('servicio_id')->nullable()->constrained('servicio')->restrictOnDelete();
            $t->string('prioridad', 8)->default('normal');
            $t->date('disponible_desde');
            $t->date('disponible_hasta')->nullable();
            $t->string('turno', 12)->default('cualquiera');
            $t->text('notas')->nullable();
            $t->string('estado', 10)->default('activa');
            $t->foreignId('cita_id')->nullable()->constrained('cita')->restrictOnDelete();
            $t->timestampTz('registrada_el');
            $t->foreignId('registrada_por_id')->constrained('usuario')->restrictOnDelete();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->index(['empresa_id', 'sede_id', 'estado']);
        });
        Restricciones::valoresPermitidos('lista_espera', 'prioridad', ['normal', 'alta']);
        Restricciones::valoresPermitidos('lista_espera', 'estado', ['activa', 'agendada', 'vencida', 'cancelada']);
        Restricciones::valoresPermitidos('lista_espera', 'turno', ['cualquiera', 'manana', 'tarde']);
        DB::statement('ALTER TABLE lista_espera ADD CONSTRAINT lista_espera_rango CHECK (disponible_hasta IS NULL OR disponible_hasta >= disponible_desde)');
        DB::statement("ALTER TABLE lista_espera ADD CONSTRAINT lista_espera_agendada_con_cita CHECK (estado <> 'agendada' OR cita_id IS NOT NULL)");
        // Una sola entrada activa por paciente y sede: evita llamar dos veces a la misma persona.
        DB::statement("CREATE UNIQUE INDEX lista_espera_una_activa ON lista_espera (sede_id, paciente_id) WHERE estado = 'activa'");
    }

    public function down(): void
    {
        Schema::dropIfExists('lista_espera');
    }
};
