<?php

use App\Support\BaseDeDatos\Restricciones;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Laboratorio dental (docs/modelo-datos.md §13). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('laboratorio', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->string('razon_social');
            $t->char('ruc', 11)->nullable();
            $t->string('contacto', 120)->nullable();
            $t->string('telefono', 30)->nullable();
            $t->string('email')->nullable();
            $t->string('direccion')->nullable();
            $t->unsignedSmallInteger('dias_entrega_promedio')->default(7);
            $t->boolean('activo')->default(true);
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
        });

        Schema::create('orden_laboratorio', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('sede_id')->constrained('sede')->restrictOnDelete();
            $t->foreignId('laboratorio_id')->constrained('laboratorio')->restrictOnDelete();
            $t->foreignId('paciente_id')->constrained('paciente')->restrictOnDelete();
            $t->foreignId('plan_item_id')->nullable()->constrained('plan_item')->restrictOnDelete();
            $t->string('numero', 20);
            $t->string('tipo_trabajo', 30);
            $t->string('piezas_fdi', 60)->nullable();
            $t->text('especificaciones')->nullable();
            $t->string('color_vita', 10)->nullable();
            $t->date('enviado_el')->nullable();
            $t->date('prometido_para_el')->nullable();
            $t->date('recibido_el')->nullable();
            $t->date('instalado_el')->nullable();
            $t->string('estado', 12)->default('borrador');
            $t->decimal('costo', 12, 2)->nullable();
            $t->string('comprobante_proveedor', 40)->nullable();
            $t->foreignId('gasto_id')->nullable()->constrained('gasto')->restrictOnDelete();
            $t->foreignId('reenvio_de_id')->nullable()->constrained('orden_laboratorio')->restrictOnDelete();
            $t->text('motivo_reenvio')->nullable();
            $t->foreignId('creado_por_id')->constrained('usuario')->restrictOnDelete();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->unique(['empresa_id', 'numero']);
        });
        Restricciones::valoresPermitidos('orden_laboratorio', 'tipo_trabajo', ['corona_metal_porcelana', 'corona_zirconio', 'corona_emax', 'incrustacion', 'carilla', 'protesis_total', 'protesis_parcial_removible', 'protesis_flexible', 'ferula_descarga', 'guarda_oclusal', 'aparato_ortodoncia', 'modelo_estudio', 'otro']);
        Restricciones::valoresPermitidos('orden_laboratorio', 'estado', ['borrador', 'enviada', 'en_proceso', 'recibida', 'probada', 'instalada', 'reenviada', 'anulada']);
        DB::statement("ALTER TABLE orden_laboratorio ADD CONSTRAINT orden_reenvio_con_motivo CHECK (reenvio_de_id IS NULL OR length(trim(coalesce(motivo_reenvio, ''))) > 0)");
        DB::statement("ALTER TABLE orden_laboratorio ADD CONSTRAINT orden_costo_positivo CHECK (costo IS NULL OR costo >= 0)");

        Schema::create('orden_laboratorio_evento', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('orden_id')->constrained('orden_laboratorio')->restrictOnDelete();
            $t->string('estado_anterior', 12)->nullable();
            $t->string('estado_nuevo', 12);
            $t->timestampTz('ocurrio_en');
            $t->foreignId('usuario_id')->constrained('usuario')->restrictOnDelete();
            $t->text('nota')->nullable();
        });
        Restricciones::soloAgregar('orden_laboratorio_evento');

        // La cita de instalación no se agenda mientras el trabajo no llegó.
        Schema::table('cita', function (Blueprint $t) {
            $t->foreignId('orden_laboratorio_id')->nullable()->constrained('orden_laboratorio')->restrictOnDelete();
        });
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION cita_instalacion_requiere_trabajo() RETURNS trigger AS $$
            BEGIN
                IF NEW.orden_laboratorio_id IS NOT NULL
                   AND (TG_OP = 'INSERT' OR NEW.orden_laboratorio_id IS DISTINCT FROM OLD.orden_laboratorio_id)
                   AND NOT EXISTS (SELECT 1 FROM orden_laboratorio WHERE id = NEW.orden_laboratorio_id AND estado IN ('recibida', 'probada')) THEN
                    RAISE EXCEPTION 'ORDEN_NO_RECIBIDA: la cita de instalación se agenda cuando el trabajo ya llegó' USING ERRCODE = 'P0001';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER cita_instalacion_requiere_trabajo BEFORE INSERT OR UPDATE ON cita FOR EACH ROW EXECUTE FUNCTION cita_instalacion_requiere_trabajo();
        SQL);
    }

    public function down(): void
    {
        Restricciones::eliminarFuncion('cita_instalacion_requiere_trabajo');
        Schema::table('cita', fn (Blueprint $t) => $t->dropConstrainedForeignId('orden_laboratorio_id'));
        Schema::dropIfExists('orden_laboratorio_evento');
        Schema::dropIfExists('orden_laboratorio');
        Schema::dropIfExists('laboratorio');
        Restricciones::eliminarFuncion('orden_laboratorio_evento_solo_agregar');
    }
};
