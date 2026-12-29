<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuario', function (Blueprint $t) {
            $t->boolean('debe_cambiar_clave')->default(false);
            $t->text('segundo_factor_secreto')->nullable()->change(); // Se guarda cifrado.
            $t->timestampTz('segundo_factor_activado_en')->nullable();
            $t->timestampTz('ultimo_acceso_en')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('usuario', fn (Blueprint $t) => $t->dropColumn(['debe_cambiar_clave', 'segundo_factor_activado_en', 'ultimo_acceso_en']));
    }
};
