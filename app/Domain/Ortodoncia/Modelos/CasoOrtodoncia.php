<?php

namespace App\Domain\Ortodoncia\Modelos;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Imagenes\Modelos\RegistroImagen;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class CasoOrtodoncia extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'caso_ortodoncia';

    protected $casts = ['inicio_el' => 'date', 'fin_estimado_el' => 'date', 'fin_real_el' => 'date'];

    public const APARATOLOGIA = [
        'brackets_metalicos' => 'Brackets metálicos', 'brackets_esteticos' => 'Brackets estéticos', 'autoligado' => 'Autoligado',
        'alineadores' => 'Alineadores', 'ortopedia_funcional' => 'Ortopedia funcional', 'removible' => 'Removible', 'mixto' => 'Mixto',
    ];

    public const CLASES = ['clase_i' => 'Clase I', 'clase_ii_div_1' => 'Clase II división 1', 'clase_ii_div_2' => 'Clase II división 2', 'clase_iii' => 'Clase III'];

    public const ESTADOS = ['evaluacion' => 'En evaluación', 'activo' => 'Activo', 'retencion' => 'Retención', 'finalizado' => 'Finalizado', 'abandonado' => 'Abandonado', 'derivado' => 'Derivado'];

    public const ABIERTOS = ['evaluacion', 'activo', 'retencion'];

    public const FASES = ['alineacion' => 'Alineación', 'nivelacion' => 'Nivelación', 'cierre_espacios' => 'Cierre de espacios', 'correccion_sobremordida' => 'Corrección de sobremordida', 'detallado' => 'Detallado', 'retencion' => 'Retención'];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function paciente()
    {
        return $this->belongsTo(Paciente::class);
    }

    public function profesional()
    {
        return $this->belongsTo(Usuario::class, 'profesional_id');
    }

    public function fases()
    {
        return $this->hasMany(FaseOrtodoncia::class, 'caso_id')->orderBy('orden');
    }

    public function controles()
    {
        return $this->hasMany(ControlOrtodoncia::class, 'caso_id')->orderBy('numero_control');
    }

    public function aparatos()
    {
        return $this->hasMany(Aparatologia::class, 'caso_id')->orderBy('instalado_en');
    }

    public function extensiones()
    {
        return $this->hasMany(ExtensionCaso::class, 'caso_id')->orderBy('id');
    }

    public function imagenes()
    {
        return $this->hasMany(RegistroImagen::class, 'caso_id')->orderBy('tomado_el');
    }

    public function estaAbierto(): bool
    {
        return in_array($this->estado, self::ABIERTOS, true);
    }

    /** Avance en el tiempo: meses transcurridos sobre la duración estimada. */
    public function avance(): int
    {
        $total = max(1, $this->inicio_el->diffInDays($this->fin_estimado_el));

        return (int) min(100, max(0, round(100 * $this->inicio_el->diffInDays(min(now(), $this->fin_real_el ?? now())) / $total)));
    }
}
