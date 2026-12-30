<?php

namespace App\Domain\Formularios\Modelos;

use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class FormularioAdmision extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'formulario_admision';

    protected $casts = ['campos' => 'array', 'activo' => 'boolean', 'en_portal' => 'boolean'];

    public const TIPOS = ['texto' => 'Respuesta corta', 'parrafo' => 'Respuesta larga', 'si_no' => 'Sí / No', 'opciones' => 'Elegir una opción', 'fecha' => 'Fecha', 'numero' => 'Número'];

    /** Preguntas sugeridas para empezar; la clínica las ajusta a su protocolo. */
    public const SUGERIDO = [
        ['etiqueta' => 'Motivo de la consulta', 'tipo' => 'parrafo', 'obligatorio' => true],
        ['etiqueta' => '¿Es alérgico a algún medicamento o material?', 'tipo' => 'si_no', 'obligatorio' => true, 'alerta' => true],
        ['etiqueta' => 'Si respondió sí, ¿a cuál?', 'tipo' => 'texto'],
        ['etiqueta' => '¿Toma algún medicamento actualmente?', 'tipo' => 'si_no', 'obligatorio' => true, 'alerta' => true],
        ['etiqueta' => '¿Cuál o cuáles?', 'tipo' => 'texto'],
        ['etiqueta' => '¿Tiene alguna enfermedad que debamos conocer (diabetes, presión alta, corazón, coagulación)?', 'tipo' => 'si_no', 'obligatorio' => true, 'alerta' => true],
        ['etiqueta' => 'Detalle', 'tipo' => 'texto'],
        ['etiqueta' => '¿Está embarazada o podría estarlo?', 'tipo' => 'opciones', 'opciones' => ['No', 'Sí', 'No aplica'], 'alerta_valor' => 'Sí'],
        ['etiqueta' => '¿Cómo nos conoció?', 'tipo' => 'opciones', 'opciones' => ['Recomendación', 'Redes sociales', 'Google', 'Pasaba por aquí', 'Otro']],
    ];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function respuestas()
    {
        return $this->hasMany(FormularioRespuesta::class, 'formulario_id');
    }

    /** Normaliza lo que llega del editor: claves estables y sin filas vacías. */
    public static function normalizar(array $filas): array
    {
        $campos = [];
        foreach ($filas as $f) {
            $etiqueta = trim((string) ($f['etiqueta'] ?? ''));
            if ($etiqueta === '') {
                continue;
            }
            $tipo = array_key_exists($f['tipo'] ?? '', self::TIPOS) ? $f['tipo'] : 'texto';
            $campo = ['clave' => ($f['clave'] ?? null) ?: 'c_'.Str::lower(Str::random(8)), 'etiqueta' => mb_substr($etiqueta, 0, 200), 'tipo' => $tipo, 'obligatorio' => ! empty($f['obligatorio'])];
            if ($tipo === 'opciones') {
                $opciones = is_array($f['opciones'] ?? null) ? $f['opciones'] : explode(',', (string) ($f['opciones'] ?? ''));
                $campo['opciones'] = array_values(array_filter(array_map('trim', $opciones)));
            }
            if (! empty($f['alerta'])) {
                $campo['alerta'] = true;
            }
            if (! empty($f['alerta_valor'])) {
                $campo['alerta_valor'] = $f['alerta_valor'];
            }
            $campos[] = $campo;
        }

        return $campos;
    }

    /** Reglas de validación de las respuestas. */
    public static function reglas(array $campos): array
    {
        $reglas = [];
        foreach ($campos as $c) {
            $base = [$c['obligatorio'] ? 'required' : 'nullable'];
            $reglas['r.'.$c['clave']] = array_merge($base, match ($c['tipo']) {
                'si_no' => [Rule::in(['si', 'no'])],
                'opciones' => [Rule::in($c['opciones'] ?? [])],
                'fecha' => ['date'],
                'numero' => ['numeric'],
                'parrafo' => ['string', 'max:3000'],
                default => ['string', 'max:300'],
            });
        }

        return $reglas;
    }

    /** ¿Alguna respuesta pide atención del profesional? (alergias, medicación…) */
    public static function hayAlertas(array $campos, array $respuestas): bool
    {
        foreach ($campos as $c) {
            $v = $respuestas[$c['clave']] ?? null;
            if ((! empty($c['alerta']) && $v === 'si') || (! empty($c['alerta_valor']) && $v === $c['alerta_valor'])) {
                return true;
            }
        }

        return false;
    }
}
