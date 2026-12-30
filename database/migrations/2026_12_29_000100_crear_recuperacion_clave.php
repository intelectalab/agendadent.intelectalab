<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Enlaces de un solo uso para restablecer la contraseña. Se guarda solo el hash del token.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recuperacion_clave', function (Blueprint $t) {
            $t->id();
            $t->foreignId('usuario_id')->constrained('usuario')->cascadeOnDelete();
            $t->char('token_hash', 64)->unique();
            $t->timestampTz('expira_en');
            $t->timestampTz('usado_en')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestampTz('creado_en')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recuperacion_clave');
    }
};
