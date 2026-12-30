<?php

use App\Support\BaseDeDatos\Restricciones;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Bitácora única de todo envío al paciente (CLAUDE.md 2.11, docs/modelo-datos.md §9). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mensaje_enviado', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('paciente_id')->constrained('paciente')->restrictOnDelete();
            $t->string('canal', 20);
            $t->string('origen', 12);
            $t->unsignedBigInteger('referencia_id')->nullable();
            $t->string('plantilla', 60);
            $t->jsonb('variables')->nullable();
            $t->string('telefono', 20)->nullable();
            $t->string('estado', 10)->default('encolado');
            $t->string('proveedor_id', 120)->nullable()->unique();
            $t->text('error')->nullable();
            $t->foreignId('usuario_id')->nullable()->constrained('usuario')->restrictOnDelete(); // null = envío automático
            $t->timestampTz('enviado_en')->nullable();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->index(['empresa_id', 'creado_en']);
            $t->index(['origen', 'referencia_id']);
        });
        Restricciones::valoresPermitidos('mensaje_enviado', 'canal', ['whatsapp', 'whatsapp_manual', 'correo']);
        Restricciones::valoresPermitidos('mensaje_enviado', 'origen', ['cita', 'control', 'campania', 'cobranza']);
        Restricciones::valoresPermitidos('mensaje_enviado', 'estado', ['encolado', 'enviado', 'entregado', 'leido', 'fallido']);

        // Bitácora: no se borra.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION mensaje_enviado_no_se_borra() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'La bitácora de mensajes no se borra' USING ERRCODE = 'P0001';
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER mensaje_enviado_no_se_borra BEFORE DELETE ON mensaje_enviado
                FOR EACH ROW EXECUTE FUNCTION mensaje_enviado_no_se_borra();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('mensaje_enviado');
        Restricciones::eliminarFuncion('mensaje_enviado_no_se_borra');
    }
};
