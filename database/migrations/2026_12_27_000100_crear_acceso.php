<?php

use App\Support\BaseDeDatos\Restricciones;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// docs/modelo-datos.md §7 (acceso) y §16 (tipo de licencia); docs/convenciones.md §6.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usuario', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('empresa_id')->constrained('empresa')->restrictOnDelete();
            $t->string('nombre', 160);
            // Único global para que el inicio de sesión no tenga que preguntar la clínica.
            // Ver análisis: el diccionario no dice si es único global o por empresa.
            $t->string('correo', 120)->unique();
            $t->string('clave_hash');
            $t->string('segundo_factor_secreto')->nullable(); // Pendiente: 2FA obligatorio para roles clínicos y admin
            $t->string('tipo_licencia', 15)->default('completa');
            $t->boolean('activo')->default(true);
            $t->rememberToken();
            $t->timestampTz('creado_en')->nullable();
            $t->timestampTz('actualizado_en')->nullable();
            $t->index(['empresa_id', 'id']);
        });
        Restricciones::valoresPermitidos('usuario', 'tipo_licencia', ['completa', 'administrativa', 'temporal']);

        // Perfiles base de docs/convenciones.md §6. Los roles propios de cada empresa
        // llevarán empresa_id; los base lo tienen nulo.
        Schema::create('rol', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->nullable()->constrained('empresa')->restrictOnDelete();
            $t->string('codigo', 40);
            $t->string('nombre', 80);
            $t->unique(['empresa_id', 'codigo']);
        });

        Schema::create('permiso', function (Blueprint $t) {
            $t->id();
            $t->string('codigo', 60)->unique();
            $t->string('nombre', 120);
        });

        Schema::create('rol_permiso', function (Blueprint $t) {
            $t->foreignId('rol_id')->constrained('rol')->cascadeOnDelete();
            $t->foreignId('permiso_id')->constrained('permiso')->cascadeOnDelete();
            $t->primary(['rol_id', 'permiso_id']);
        });

        Schema::create('usuario_rol', function (Blueprint $t) {
            $t->foreignId('usuario_id')->constrained('usuario')->cascadeOnDelete();
            $t->foreignId('rol_id')->constrained('rol')->restrictOnDelete();
            $t->primary(['usuario_id', 'rol_id']);
        });

        Schema::table('profesional', function (Blueprint $t) {
            $t->foreign('usuario_id')->references('id')->on('usuario')->restrictOnDelete();
        });
        Schema::table('auditoria_acceso', function (Blueprint $t) {
            $t->foreign('usuario_id')->references('id')->on('usuario')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('auditoria_acceso', fn (Blueprint $t) => $t->dropForeign(['usuario_id']));
        Schema::table('profesional', fn (Blueprint $t) => $t->dropForeign(['usuario_id']));
        Schema::dropIfExists('usuario_rol');
        Schema::dropIfExists('rol_permiso');
        Schema::dropIfExists('permiso');
        Schema::dropIfExists('rol');
        Schema::dropIfExists('usuario');
    }
};
