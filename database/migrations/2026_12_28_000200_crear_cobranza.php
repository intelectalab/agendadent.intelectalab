<?php

use App\Support\BaseDeDatos\Restricciones;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// docs/modelo-datos.md §4 (planes y cobranza), §5 (servicio) y §14 (caja).
// Invariantes: 2.7 saldos derivados, 2.8 IGV configurable, 2.15 caja abierta.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('servicio', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->string('codigo', 30);
            $t->string('nombre', 255);
            $t->string('cpms_codigo', 20)->nullable();
            $t->decimal('precio_lista', 12, 2);
            $t->string('tipo_afectacion_igv', 2);
            $t->boolean('requiere_pieza')->default(false);
            $t->boolean('activo')->default(true);
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->unique(['empresa_id', 'codigo']);
        });
        DB::statement('ALTER TABLE servicio ADD CONSTRAINT servicio_precio_no_negativo CHECK (precio_lista >= 0)');

        Schema::create('plan_tratamiento', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('historia_clinica_id')->constrained('historia_clinica')->restrictOnDelete();
            $t->unsignedSmallInteger('version')->default(1);
            $t->string('estado', 20)->default('borrador');
            $t->string('titulo', 120);
            $t->text('observaciones')->nullable();
            $t->date('vigente_hasta')->nullable();
            $t->timestampTz('aceptado_en')->nullable();
            $t->decimal('monto_total', 12, 2)->nullable(); // Se congela al aceptar.
            $t->foreignId('profesional_responsable_id')->nullable()->constrained('profesional')->restrictOnDelete();
            $t->foreignId('creado_por_id')->constrained('usuario')->restrictOnDelete();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->index(['empresa_id', 'historia_clinica_id']);
        });
        Restricciones::valoresPermitidos('plan_tratamiento', 'estado', ['borrador', 'presentado', 'aceptado_total', 'aceptado_parcial', 'rechazado', 'ejecutado', 'anulado']);

        Schema::create('plan_item', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('plan_tratamiento_id')->constrained('plan_tratamiento')->cascadeOnDelete();
            $t->unsignedSmallInteger('pieza_fdi')->nullable();
            $t->string('superficie', 20)->nullable();
            $t->foreignId('procedimiento_id')->constrained('servicio')->restrictOnDelete();
            $t->decimal('precio_unitario', 12, 2);
            $t->unsignedSmallInteger('cantidad')->default(1);
            $t->unsignedSmallInteger('sesiones_previstas')->nullable();
            $t->string('estado', 20)->default('propuesto');
            $t->foreignId('profesional_asignado_id')->nullable()->constrained('profesional')->restrictOnDelete();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
        });
        Restricciones::valoresPermitidos('plan_item', 'estado', ['propuesto', 'aceptado', 'rechazado', 'ejecutado', 'anulado']);
        DB::statement('ALTER TABLE plan_item ADD CONSTRAINT plan_item_montos CHECK (precio_unitario >= 0 AND cantidad > 0)');

        // Precio congelado al aceptar: con el plan aceptado, ningún ítem cambia de precio
        // ni de cantidad, y no se agregan ni quitan ítems.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION plan_item_precio_congelado() RETURNS trigger AS $$
            DECLARE
                estado_plan text;
            BEGIN
                SELECT estado INTO estado_plan FROM plan_tratamiento
                    WHERE id = COALESCE(NEW.plan_tratamiento_id, OLD.plan_tratamiento_id);
                IF estado_plan IN ('borrador', 'presentado') THEN
                    IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
                    RETURN NEW;
                END IF;
                IF TG_OP = 'UPDATE' AND NEW.precio_unitario = OLD.precio_unitario
                    AND NEW.cantidad = OLD.cantidad AND NEW.procedimiento_id = OLD.procedimiento_id THEN
                    RETURN NEW; -- Solo cambia el estado del ítem (p. ej. ejecutado).
                END IF;
                RAISE EXCEPTION 'plan aceptado: precio congelado, plan_item no admite % (CLAUDE.md 2.7)', TG_OP
                    USING ERRCODE = 'P0001';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER plan_item_precio_congelado
                BEFORE INSERT OR UPDATE OR DELETE ON plan_item
                FOR EACH ROW EXECUTE FUNCTION plan_item_precio_congelado();
        SQL);

        Schema::create('cuota', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('plan_tratamiento_id')->constrained('plan_tratamiento')->restrictOnDelete();
            $t->unsignedSmallInteger('numero');
            $t->date('vence_el');
            $t->decimal('monto', 12, 2);
            $t->string('estado', 20)->default('pendiente');
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->unique(['plan_tratamiento_id', 'numero']);
        });
        Restricciones::valoresPermitidos('cuota', 'estado', ['pendiente', 'parcial', 'pagada', 'vencida', 'condonada']);
        DB::statement('ALTER TABLE cuota ADD CONSTRAINT cuota_monto_positivo CHECK (monto > 0)');

        Schema::create('sesion_caja', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('sede_id')->constrained('sede')->restrictOnDelete();
            $t->timestampTz('abierta_en');
            $t->foreignId('usuario_apertura_id')->constrained('usuario')->restrictOnDelete();
            $t->decimal('monto_apertura', 12, 2);
            $t->timestampTz('cerrada_en')->nullable();
            $t->foreignId('usuario_cierre_id')->nullable()->constrained('usuario')->restrictOnDelete();
            $t->string('estado', 10)->default('abierta');
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
        });
        Restricciones::valoresPermitidos('sesion_caja', 'estado', ['abierta', 'cerrada']);
        DB::statement("CREATE UNIQUE INDEX sesion_caja_una_abierta_por_sede ON sesion_caja (sede_id) WHERE estado = 'abierta'");
        DB::statement('ALTER TABLE sesion_caja ADD CONSTRAINT sesion_caja_apertura_no_negativa CHECK (monto_apertura >= 0)');
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION sesion_caja_cerrada_inmutable() RETURNS trigger AS $$
            BEGIN
                IF OLD.estado = 'cerrada' THEN
                    RAISE EXCEPTION 'sesion_caja cerrada: no admite % (CLAUDE.md 2.15)', TG_OP USING ERRCODE = 'P0001';
                END IF;
                IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER sesion_caja_cerrada_inmutable BEFORE UPDATE OR DELETE ON sesion_caja
                FOR EACH ROW EXECUTE FUNCTION sesion_caja_cerrada_inmutable();
        SQL);

        Schema::create('pago', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('sede_id')->constrained('sede')->restrictOnDelete();
            $t->foreignId('paciente_id')->constrained('paciente')->restrictOnDelete();
            $t->foreignId('sesion_caja_id')->nullable()->constrained('sesion_caja')->restrictOnDelete();
            $t->string('medio', 20);
            $t->decimal('monto', 12, 2);
            $t->timestampTz('recibido_en');
            $t->foreignId('usuario_id')->constrained('usuario')->restrictOnDelete();
            $t->string('referencia', 100)->nullable();
            $t->unsignedInteger('numero_constancia');
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->unique(['empresa_id', 'numero_constancia']);
            $t->index(['empresa_id', 'paciente_id']);
        });
        Restricciones::valoresPermitidos('pago', 'medio', ['efectivo', 'tarjeta', 'transferencia', 'billetera', 'nota_credito']);
        DB::statement('ALTER TABLE pago ADD CONSTRAINT pago_monto_positivo CHECK (monto > 0)');
        // Un pago no se edita ni se borra: si hubo un error, se registra la devolución.
        Restricciones::soloAgregar('pago');
        // 2.15: efectivo exige sesión abierta de la misma sede. Ningún pago entra a una sesión cerrada.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION pago_exige_caja_abierta() RETURNS trigger AS $$
            DECLARE
                s record;
            BEGIN
                IF NEW.sesion_caja_id IS NULL THEN
                    IF NEW.medio = 'efectivo' THEN
                        RAISE EXCEPTION 'pago en efectivo sin sesión de caja abierta (CLAUDE.md 2.15)' USING ERRCODE = 'P0001';
                    END IF;
                    RETURN NEW;
                END IF;
                SELECT estado, sede_id INTO s FROM sesion_caja WHERE id = NEW.sesion_caja_id;
                IF s.estado <> 'abierta' OR s.sede_id <> NEW.sede_id THEN
                    RAISE EXCEPTION 'la sesión de caja no está abierta en esta sede (CLAUDE.md 2.15)' USING ERRCODE = 'P0001';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER pago_exige_caja_abierta BEFORE INSERT ON pago
                FOR EACH ROW EXECUTE FUNCTION pago_exige_caja_abierta();
        SQL);

        Schema::create('pago_aplicacion', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('pago_id')->constrained('pago')->restrictOnDelete();
            $t->foreignId('cuota_id')->constrained('cuota')->restrictOnDelete();
            $t->decimal('monto', 12, 2);
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
        });
        DB::statement('ALTER TABLE pago_aplicacion ADD CONSTRAINT pago_aplicacion_monto_positivo CHECK (monto > 0)');
        Restricciones::soloAgregar('pago_aplicacion');
        // Una cuota no recibe más de su monto, ni un pago se aplica por más de lo que es.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION pago_aplicacion_sin_exceso() RETURNS trigger AS $$
            BEGIN
                IF (SELECT COALESCE(SUM(monto), 0) FROM pago_aplicacion WHERE cuota_id = NEW.cuota_id) + NEW.monto
                    > (SELECT monto FROM cuota WHERE id = NEW.cuota_id) THEN
                    RAISE EXCEPTION 'la aplicación supera el saldo de la cuota (CLAUDE.md 2.7)' USING ERRCODE = 'P0001';
                END IF;
                IF (SELECT COALESCE(SUM(monto), 0) FROM pago_aplicacion WHERE pago_id = NEW.pago_id) + NEW.monto
                    > (SELECT monto FROM pago WHERE id = NEW.pago_id) THEN
                    RAISE EXCEPTION 'la aplicación supera el monto del pago' USING ERRCODE = 'P0001';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER pago_aplicacion_sin_exceso BEFORE INSERT ON pago_aplicacion
                FOR EACH ROW EXECUTE FUNCTION pago_aplicacion_sin_exceso();
        SQL);

        Schema::create('arqueo_caja', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('sesion_caja_id')->constrained('sesion_caja')->restrictOnDelete();
            $t->string('medio_pago', 20);
            $t->decimal('monto_contado', 12, 2);
            $t->decimal('monto_sistema', 12, 2); // Lo calcula el sistema al cerrar; nunca se captura.
            $t->text('motivo_diferencia')->nullable();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->unique(['sesion_caja_id', 'medio_pago']);
        });
        Restricciones::soloAgregar('arqueo_caja');
    }

    public function down(): void
    {
        foreach (['arqueo_caja', 'pago_aplicacion', 'pago', 'sesion_caja', 'cuota', 'plan_item', 'plan_tratamiento', 'servicio'] as $tabla) {
            Schema::dropIfExists($tabla);
        }
        foreach (['plan_item_precio_congelado', 'sesion_caja_cerrada_inmutable', 'pago_exige_caja_abierta', 'pago_aplicacion_sin_exceso', 'pago_solo_agregar', 'pago_aplicacion_solo_agregar', 'arqueo_caja_solo_agregar'] as $f) {
            Restricciones::eliminarFuncion($f);
        }
    }
};
