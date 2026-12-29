<?php

use App\Support\BaseDeDatos\Restricciones;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// docs/modelo-datos.md §1 (profesional) y §2 (paciente, historia_clinica,
// atencion, auditoria_acceso). Invariantes 2.1, 2.2, 2.6 y 2.13.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profesional', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->unsignedBigInteger('usuario_id')->nullable(); // FK a usuario cuando exista el módulo de acceso
            $t->string('tipo_documento', 10);
            $t->string('numero_documento', 20);
            $t->string('nombres', 120);
            $t->string('apellidos', 120);
            $t->string('numero_colegiatura', 20)->nullable();
            $t->string('especialidad', 120)->nullable();
            $t->string('certificado_huella', 128)->nullable();
            $t->boolean('es_asociado')->default(false);
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->unique(['empresa_id', 'numero_documento']);
        });
        Restricciones::valoresPermitidos('profesional', 'tipo_documento', ['DNI', 'CE', 'PASAPORTE']);

        Schema::create('paciente', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->string('tipo_documento', 15);
            $t->string('numero_documento', 20)->nullable();
            $t->timestampTz('validado_reniec_en')->nullable();
            $t->string('nombres', 120);
            $t->string('apellido_paterno', 120);
            $t->string('apellido_materno', 120)->nullable();
            $t->date('fecha_nacimiento');
            $t->string('sexo', 10);
            $t->string('telefono', 120)->nullable();
            $t->string('correo', 120)->nullable();
            $t->string('direccion')->nullable();
            // DECISIÓN ABIERTA: edad de corte y fecha de referencia para exigir apoderado.
            // Es dato legal; no se codifica la regla hasta tenerlo.
            $t->string('apoderado_nombres', 240)->nullable();
            $t->string('apoderado_documento', 20)->nullable();
            $t->timestampTz('anonimizado_en')->nullable();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->index(['empresa_id', 'apellido_paterno']);
        });
        Restricciones::valoresPermitidos('paciente', 'tipo_documento', ['DNI', 'CE', 'PASAPORTE', 'SIN_DOCUMENTO']);
        DB::statement('CREATE UNIQUE INDEX paciente_documento_unico ON paciente (empresa_id, numero_documento) WHERE numero_documento IS NOT NULL');

        Schema::create('historia_clinica', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('paciente_id')->constrained('paciente')->restrictOnDelete();
            $t->string('numero', 20);
            $t->timestampTz('abierta_en');
            $t->timestampTz('ultima_atencion_en')->nullable(); // Base del cómputo de 20 años (2.6)
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->unique(['empresa_id', 'paciente_id']);
            $t->unique(['empresa_id', 'numero']);
        });

        Schema::create('atencion', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('historia_clinica_id')->constrained('historia_clinica')->restrictOnDelete();
            $t->foreignId('sede_id')->constrained('sede')->restrictOnDelete();
            $t->foreignId('profesional_id')->constrained('profesional')->restrictOnDelete();
            $t->unsignedBigInteger('cita_id')->nullable(); // FK cuando exista agenda
            $t->string('tipo', 15);
            // Los cinco campos clínicos normados (NTS 139). No se desactivan (2.19).
            $t->text('motivo_consulta');
            $t->text('anamnesis')->nullable();
            $t->jsonb('examen_estomatologico')->nullable();
            // Nota: el diccionario usa varchar(10)[]. Aquí se modela como tabla hija
            // atencion_diagnostico para poder validar contra catalogo_cie10 con FK.
            // Ver análisis, sección "Impacto si se elige MySQL".
            $t->text('plan_terapeutico')->nullable();
            $t->timestampTz('firmada_en')->nullable();
            $t->text('firma_valor')->nullable();
            $t->text('firma_certificado')->nullable();
            $t->text('firma_sello_tiempo')->nullable();
            $t->char('hash_contenido', 64)->nullable();
            $t->foreignId('corrige_atencion_id')->nullable()->constrained('atencion')->restrictOnDelete();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->index(['empresa_id', 'historia_clinica_id']);
        });
        Restricciones::valoresPermitidos('atencion', 'tipo', ['primera_vez', 'continuadora', 'emergencia']);
        // 2.2: sin excepciones. El diccionario permite escribir corrige_atencion_id en la
        // atención corregida, pero el mecanismo lo escribe en la nueva (contradicción B4).
        Restricciones::inmutableAlFirmar('atencion', 'firmada_en');

        Schema::create('atencion_diagnostico', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->foreignId('atencion_id')->constrained('atencion')->restrictOnDelete();
            $t->string('codigo_cie10', 10);
            $t->foreign('codigo_cie10')->references('codigo')->on('catalogo_cie10')->restrictOnDelete();
            $t->unique(['atencion_id', 'codigo_cie10']);
        });
        Restricciones::hijoInmutableSiPadreFirmado('atencion_diagnostico', 'atencion_id', 'atencion', 'firmada_en');

        Schema::create('auditoria_acceso', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->unsignedBigInteger('usuario_id')->nullable();
            $t->foreignId('paciente_id')->nullable()->constrained('paciente')->restrictOnDelete();
            $t->string('accion', 40);
            $t->string('recurso', 120);
            $t->string('ip', 45)->nullable();
            $t->string('agente_usuario', 255)->nullable();
            $t->unsignedBigInteger('autorizacion_id')->nullable();
            $t->timestampTz('ocurrido_en');
            $t->index(['empresa_id', 'paciente_id', 'ocurrido_en']);
        });
        // Pendiente (RNF §1): particionado mensual desde el inicio. Se hace junto con
        // la decisión de motor, porque la sintaxis cambia.
        Restricciones::soloAgregar('auditoria_acceso');
    }

    public function down(): void
    {
        Schema::dropIfExists('auditoria_acceso');
        Schema::dropIfExists('atencion_diagnostico');
        Schema::dropIfExists('atencion');
        Schema::dropIfExists('historia_clinica');
        Schema::dropIfExists('paciente');
        Schema::dropIfExists('profesional');
        foreach (['atencion_inmutable_al_firmar', 'atencion_diagnostico_bloqueo_por_atencion_firmado', 'auditoria_acceso_solo_agregar'] as $f) {
            Restricciones::eliminarFuncion($f);
        }
    }
};
