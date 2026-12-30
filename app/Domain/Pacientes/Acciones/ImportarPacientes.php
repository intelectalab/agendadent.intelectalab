<?php

namespace App\Domain\Pacientes\Acciones;

use App\Http\Requests\RegistrarPacienteRequest;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use OpenSpout\Reader\CSV\Options as OpcionesCsv;
use OpenSpout\Reader\CSV\Reader as LectorCsv;
use OpenSpout\Reader\XLSX\Reader as LectorXlsx;

/**
 * Importa pacientes desde la hoja de Excel o CSV que la clínica ya tenía.
 * Primero revisa todo y muestra qué entra y qué no; recién al confirmar registra.
 * Cada fila pasa por las mismas reglas que el registro manual.
 */
class ImportarPacientes
{
    public const MAXIMO_FILAS = 3000;

    private const NOMBRES = [
        'tipo_documento' => 'Tipo de documento', 'numero_documento' => 'Documento', 'nombres' => 'Nombres', 'apellido_paterno' => 'Apellido paterno',
        'apellido_materno' => 'Apellido materno', 'fecha_nacimiento' => 'Nacimiento', 'sexo' => 'Sexo', 'telefono' => 'Teléfono', 'correo' => 'Correo',
    ];

    /** Encabezados aceptados para cada dato, ya normalizados (minúsculas, sin tildes). */
    private const ENCABEZADOS = [
        'tipo_documento' => ['tipo documento', 'tipo de documento', 'tipo doc', 'tipo'],
        'numero_documento' => ['numero documento', 'numero de documento', 'nro documento', 'n documento', 'documento', 'dni', 'doc'],
        'nombres' => ['nombres', 'nombre'],
        'apellido_paterno' => ['apellido paterno', 'primer apellido', 'paterno', 'apellido'],
        'apellido_materno' => ['apellido materno', 'segundo apellido', 'materno'],
        'fecha_nacimiento' => ['fecha nacimiento', 'fecha de nacimiento', 'nacimiento', 'f nacimiento', 'fec nac', 'fecha nac'],
        'sexo' => ['sexo', 'genero'],
        'telefono' => ['telefono', 'celular', 'movil', 'whatsapp', 'telefono celular'],
        'correo' => ['correo', 'email', 'e mail', 'correo electronico'],
    ];

    /**
     * @return array{validas: list<array>, errores: list<array{fila:int, nombre:string, errores:list<string>}>, columnas: array<string,string>, sin_reconocer: list<string>}
     */
    public function revisar(string $ruta, string $extension): array
    {
        $filas = $this->leer($ruta, $extension);
        if ($filas === []) {
            return ['validas' => [], 'errores' => [], 'columnas' => [], 'sin_reconocer' => []];
        }
        $encabezado = array_shift($filas);
        [$columnas, $sinReconocer] = $this->mapear($encabezado);

        $validas = [];
        $errores = [];
        $vistos = [];
        foreach (array_slice($filas, 0, self::MAXIMO_FILAS) as $i => $fila) {
            $numeroFila = $i + 2;
            $datos = $this->normalizar($fila, $columnas);
            if (array_filter($datos, fn ($v) => $v !== null && $v !== '') === []) {
                continue; // Fila vacía.
            }
            $request = (new RegistrarPacienteRequest)->merge($datos);
            $v = Validator::make($datos, $request->rules(), $request->messages() + [
                'sexo.in' => 'Usa F o M.', 'tipo_documento.in' => 'Usa DNI, CE, PASAPORTE o SIN_DOCUMENTO.', 'date' => 'Fecha no válida (usa dd/mm/aaaa).',
                'regex' => 'Formato no válido.', 'max' => 'Demasiado largo.',
            ], [
                'numero_documento' => 'documento', 'apellido_paterno' => 'apellido paterno', 'fecha_nacimiento' => 'fecha de nacimiento',
            ]);
            $mensajes = $v->fails() ? collect($v->errors()->messages())->map(fn ($m, $campo) => (self::NOMBRES[$campo] ?? str_replace('_', ' ', $campo)).': '.$m[0])->values()->all() : [];
            $doc = $datos['numero_documento'] ?? null;
            if ($doc && isset($vistos[$doc])) {
                $mensajes[] = "documento repetido en la fila {$vistos[$doc]} del archivo";
            }
            if ($doc) {
                $vistos[$doc] ??= $numeroFila;
            }
            if ($mensajes) {
                $errores[] = ['fila' => $numeroFila, 'nombre' => trim(($datos['nombres'] ?? '').' '.($datos['apellido_paterno'] ?? '')), 'errores' => $mensajes];
            } else {
                if ($datos['tipo_documento'] === 'SIN_DOCUMENTO') {
                    $datos['numero_documento'] = null;
                }
                $validas[] = ['fila' => $numeroFila] + $datos;
            }
        }

        return ['validas' => $validas, 'errores' => $errores, 'columnas' => $columnas, 'sin_reconocer' => $sinReconocer, 'excedidas' => max(0, count($filas) - self::MAXIMO_FILAS)];
    }

    /** @return list<list<mixed>> */
    private function leer(string $ruta, string $extension): array
    {
        if ($extension === 'csv' || $extension === 'txt') {
            $primera = (string) fgets(fopen($ruta, 'r'));
            $delimitador = substr_count($primera, ';') > substr_count($primera, ',') ? ';' : ',';
            $lector = new LectorCsv(new OpcionesCsv(FIELD_DELIMITER: $delimitador));
        } else {
            $lector = new LectorXlsx;
        }
        $lector->open($ruta);
        $filas = [];
        foreach ($lector->getSheetIterator() as $hoja) {
            foreach ($hoja->getRowIterator() as $fila) {
                $filas[] = $fila->toArray();
                if (count($filas) > self::MAXIMO_FILAS + 1) {
                    break;
                }
            }
            break; // Solo la primera hoja.
        }
        $lector->close();

        return $filas;
    }

    /** @return array{0: array<string,int>, 1: list<string>} */
    private function mapear(array $encabezado): array
    {
        $columnas = [];
        $sinReconocer = [];
        foreach ($encabezado as $i => $titulo) {
            $normal = Str::of((string) $titulo)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', ' ')->trim()->value();
            $campo = collect(self::ENCABEZADOS)->search(fn ($opciones) => in_array($normal, $opciones, true));
            if ($campo && ! isset($columnas[$campo])) {
                $columnas[$campo] = $i;
            } elseif ($normal !== '') {
                $sinReconocer[] = (string) $titulo;
            }
        }

        return [$columnas, $sinReconocer];
    }

    private function normalizar(array $fila, array $columnas): array
    {
        $valor = function (string $campo) use ($fila, $columnas) {
            if (! isset($columnas[$campo])) {
                return null;
            }
            $v = $fila[$columnas[$campo]] ?? null;
            if ($v instanceof DateTimeInterface) {
                return $v;
            }
            $v = is_float($v) && floor($v) === $v ? (string) (int) $v : (is_scalar($v) ? trim((string) $v) : null);

            return $v === '' ? null : $v;
        };

        $doc = $valor('numero_documento');
        $doc = $doc !== null ? preg_replace('/\s+/', '', (string) $doc) : null;
        $tipo = Str::upper(Str::ascii((string) $valor('tipo_documento')));
        $tipo = match (true) {
            in_array($tipo, ['DNI', 'CE', 'PASAPORTE', 'SIN_DOCUMENTO'], true) => $tipo,
            str_contains($tipo, 'EXTRANJ') || $tipo === 'C.E.' => 'CE',
            str_contains($tipo, 'PASAP') => 'PASAPORTE',
            $doc === null => 'SIN_DOCUMENTO',
            default => 'DNI',
        };
        // Excel suele perder el cero inicial de un DNI guardado como número.
        if ($tipo === 'DNI' && $doc !== null && preg_match('/^\d{7}$/', $doc)) {
            $doc = '0'.$doc;
        }
        $sexo = Str::upper(Str::ascii((string) $valor('sexo')));
        $sexo = match (true) {
            in_array($sexo, ['F', 'FEMENINO', 'MUJER'], true) => 'F',
            in_array($sexo, ['M', 'MASCULINO', 'HOMBRE', 'VARON'], true) => 'M',
            default => $sexo ?: null,
        };

        return [
            'tipo_documento' => $tipo,
            'numero_documento' => $doc,
            'nombres' => $this->nombre($valor('nombres')),
            'apellido_paterno' => $this->nombre($valor('apellido_paterno')),
            'apellido_materno' => $this->nombre($valor('apellido_materno')),
            'fecha_nacimiento' => $this->fecha($valor('fecha_nacimiento')),
            'sexo' => $sexo,
            'telefono' => $valor('telefono'),
            'correo' => $valor('correo') ? Str::lower($valor('correo')) : null,
        ];
    }

    private function nombre($v): ?string
    {
        return $v === null ? null : Str::title(Str::lower(preg_replace('/\s+/', ' ', (string) $v)));
    }

    /** Acepta fecha de Excel, número de serie, dd/mm/aaaa, dd-mm-aaaa o aaaa-mm-dd. */
    private function fecha($v): ?string
    {
        if ($v === null) {
            return null;
        }
        if ($v instanceof DateTimeInterface) {
            return $v->format('Y-m-d');
        }
        if (preg_match('/^\d{5}$/', $v)) {
            return Carbon::create(1899, 12, 30)->addDays((int) $v)->toDateString();
        }
        foreach (['d/m/Y', 'd-m-Y', 'Y-m-d', 'd/m/y', 'd.m.Y'] as $formato) {
            $f = \DateTime::createFromFormat('!'.$formato, $v);
            if ($f && $f->format($formato) === $v) {
                return $f->format('Y-m-d');
            }
        }

        return $v; // Se marca como inválida al validar.
    }
}
