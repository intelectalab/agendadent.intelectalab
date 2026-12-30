<?php

use App\Support\BaseDeDatos\Restricciones;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Comisiones de asociados, liquidaciones y margen (modelo-datos §4 y §14). */
return new class extends Migration
{
    public function up(): void
    {
        // Ejecución del tratamiento: quién lo hizo, cuándo y en qué atención.
        Schema::table('plan_item', function (Blueprint $t) {
            $t->timestampTz('ejecutado_en')->nullable();
            $t->foreignId('ejecutado_por_id')->nullable()->constrained('profesional')->restrictOnDelete();
            $t->foreignId('atencion_id')->nullable()->constrained('atencion')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE plan_item ADD CONSTRAINT plan_item_ejecucion CHECK ((estado = 'ejecutado') = (ejecutado_en IS NOT NULL AND ejecutado_por_id IS NOT NULL))");

        // Costo de compra por lote, para el margen y la base neta de insumos.
        Schema::table('lote', fn (Blueprint $t) => $t->decimal('costo_unitario', 12, 4)->nullable());

        Schema::create('regla_comision', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('profesional_id')->nullable()->constrained('profesional')->restrictOnDelete();
            $t->foreignId('servicio_id')->nullable()->constrained('servicio')->restrictOnDelete();
            $t->string('modo', 12);
            $t->decimal('valor', 12, 2);
            $t->string('base', 22)->default('bruto');
            $t->string('devengue', 12)->default('al_ejecutar');
            $t->date('vigente_desde');
            $t->date('vigente_hasta')->nullable();
            $t->foreignId('creado_por_id')->constrained('usuario')->restrictOnDelete();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
        });
        Restricciones::valoresPermitidos('regla_comision', 'modo', ['porcentaje', 'monto_fijo']);
        Restricciones::valoresPermitidos('regla_comision', 'base', ['bruto', 'neto_de_laboratorio', 'neto_de_insumos', 'neto_total']);
        Restricciones::valoresPermitidos('regla_comision', 'devengue', ['al_ejecutar', 'al_cobrar']);
        DB::statement("ALTER TABLE regla_comision ADD CONSTRAINT regla_valor_valido CHECK (valor >= 0 AND (modo <> 'porcentaje' OR valor <= 100))");
        DB::statement('ALTER TABLE regla_comision ADD CONSTRAINT regla_vigencia CHECK (vigente_hasta IS NULL OR vigente_hasta >= vigente_desde)');

        Schema::create('liquidacion', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('profesional_id')->constrained('profesional')->restrictOnDelete();
            $t->unsignedInteger('numero');
            $t->date('periodo_inicio');
            $t->date('periodo_fin');
            $t->decimal('monto_total', 12, 2);
            $t->string('estado', 10)->default('emitida');
            $t->timestampTz('pagada_en')->nullable();
            $t->string('forma_pago', 20)->nullable();
            $t->text('motivo_anulacion')->nullable();
            $t->foreignId('creado_por_id')->constrained('usuario')->restrictOnDelete();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->unique(['empresa_id', 'numero']);
        });
        Restricciones::valoresPermitidos('liquidacion', 'estado', ['emitida', 'pagada', 'anulada']);
        DB::statement("ALTER TABLE liquidacion ADD CONSTRAINT liquidacion_anulada_con_motivo CHECK (estado <> 'anulada' OR length(trim(coalesce(motivo_anulacion, ''))) > 0)");
        DB::statement("ALTER TABLE liquidacion ADD CONSTRAINT liquidacion_pagada_con_fecha CHECK (estado <> 'pagada' OR pagada_en IS NOT NULL)");
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION liquidacion_cerrada() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'LIQUIDACION_INMUTABLE: una liquidación no se borra, se anula' USING ERRCODE = 'P0001';
                END IF;
                IF NEW.monto_total <> OLD.monto_total OR NEW.profesional_id <> OLD.profesional_id OR NEW.periodo_inicio <> OLD.periodo_inicio OR NEW.periodo_fin <> OLD.periodo_fin
                   OR OLD.estado IN ('pagada', 'anulada') AND NEW.estado <> OLD.estado THEN
                    RAISE EXCEPTION 'LIQUIDACION_INMUTABLE: una liquidación emitida solo se paga o se anula' USING ERRCODE = 'P0001';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER liquidacion_cerrada BEFORE UPDATE OR DELETE ON liquidacion FOR EACH ROW EXECUTE FUNCTION liquidacion_cerrada();
        SQL);

        // El devengo: una fila por ítem y liquidación, con el cálculo congelado.
        Schema::create('comision_profesional', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('profesional_id')->constrained('profesional')->restrictOnDelete();
            $t->foreignId('plan_item_id')->constrained('plan_item')->restrictOnDelete();
            $t->foreignId('regla_id')->constrained('regla_comision')->restrictOnDelete();
            $t->foreignId('liquidacion_id')->constrained('liquidacion')->restrictOnDelete();
            $t->string('modo', 12);
            $t->decimal('valor_configurado', 12, 2);
            $t->string('base', 22);
            $t->string('devengue', 12);
            $t->decimal('monto_bruto', 12, 2);
            $t->decimal('costo_laboratorio', 12, 2)->default(0);
            $t->decimal('costo_insumos', 12, 2)->default(0);
            $t->decimal('fraccion_cobrada', 6, 4)->default(1);
            $t->decimal('monto_devengado', 12, 2);
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
        });
        Restricciones::soloAgregar('comision_profesional');
    }

    public function down(): void
    {
        Schema::dropIfExists('comision_profesional');
        Schema::dropIfExists('liquidacion');
        Restricciones::eliminarFuncion('liquidacion_cerrada');
        Schema::dropIfExists('regla_comision');
        Schema::table('lote', fn (Blueprint $t) => $t->dropColumn('costo_unitario'));
        DB::statement('ALTER TABLE plan_item DROP CONSTRAINT plan_item_ejecucion');
        Schema::table('plan_item', function (Blueprint $t) {
            $t->dropConstrainedForeignId('atencion_id');
            $t->dropConstrainedForeignId('ejecutado_por_id');
            $t->dropColumn('ejecutado_en');
        });
    }
};
