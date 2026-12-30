<?php

use App\Support\BaseDeDatos\Restricciones;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Licenciamiento y cuotas de uso (modelo de datos §16, invariante 2.18).
 * Los números de cada plan son del contrato, no del código: se cargan por empresa y
 * un tope vacío significa "sin tope".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suscripcion', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->string('plan', 20);
            $t->unsignedSmallInteger('licencias_completas')->nullable();
            $t->unsignedSmallInteger('licencias_administrativas')->nullable();
            $t->unsignedSmallInteger('licencias_temporales')->nullable();
            $t->unsignedSmallInteger('sedes_incluidas')->nullable();
            $t->unsignedSmallInteger('almacenamiento_gb')->nullable();
            $t->unsignedInteger('cuota_citas_temporal')->nullable();
            $t->unsignedInteger('cuota_atenciones_temporal')->nullable();
            $t->unsignedInteger('cuota_caja_temporal')->nullable();
            $t->date('vigente_desde');
            $t->date('vigente_hasta')->nullable();
            $t->string('estado', 12)->default('activa');
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
        });
        Restricciones::valoresPermitidos('suscripcion', 'estado', ['activa', 'suspendida', 'vencida']);
        DB::statement("CREATE UNIQUE INDEX suscripcion_una_activa ON suscripcion (empresa_id) WHERE estado = 'activa'");

        Schema::create('cuota_uso', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('usuario_id')->constrained('usuario')->restrictOnDelete();
            $t->char('periodo', 7);
            $t->unsignedInteger('citas_usadas')->default(0);
            $t->unsignedInteger('atenciones_usadas')->default(0);
            $t->unsignedInteger('registros_caja_usados')->default(0);
            $t->timestampTz('agotada_avisada_en')->nullable();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->unique(['usuario_id', 'periodo']);
        });
        DB::statement("ALTER TABLE cuota_uso ADD CONSTRAINT cuota_uso_periodo CHECK (periodo ~ '^[0-9]{4}-(0[1-9]|1[0-2])$')");
        // El histórico de periodos cerrados no se reescribe.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION cuota_uso_solo_suma() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'el uso de un periodo queda como histórico' USING ERRCODE = 'P0001';
                END IF;
                IF NEW.citas_usadas < OLD.citas_usadas OR NEW.atenciones_usadas < OLD.atenciones_usadas
                    OR NEW.registros_caja_usados < OLD.registros_caja_usados OR NEW.periodo <> OLD.periodo OR NEW.usuario_id <> OLD.usuario_id THEN
                    RAISE EXCEPTION 'el contador de uso solo suma dentro de su periodo' USING ERRCODE = 'P0001';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER cuota_uso_solo_suma BEFORE UPDATE OR DELETE ON cuota_uso
                FOR EACH ROW EXECUTE FUNCTION cuota_uso_solo_suma();
        SQL);

        // Bajar de licencia surte efecto el periodo siguiente; subir es inmediato (§16).
        Schema::table('usuario', function (Blueprint $t) {
            $t->string('licencia_pendiente', 15)->nullable();
            $t->char('licencia_pendiente_desde', 7)->nullable();
        });
        DB::statement("ALTER TABLE usuario ADD CONSTRAINT usuario_licencia_pendiente CHECK (licencia_pendiente IS NULL OR (licencia_pendiente IN ('completa', 'temporal') AND licencia_pendiente_desde IS NOT NULL))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE usuario DROP CONSTRAINT IF EXISTS usuario_licencia_pendiente');
        Schema::table('usuario', fn (Blueprint $t) => $t->dropColumn(['licencia_pendiente', 'licencia_pendiente_desde']));
        Schema::dropIfExists('cuota_uso');
        Restricciones::eliminarFuncion('cuota_uso_solo_suma');
        Schema::dropIfExists('suscripcion');
    }
};
