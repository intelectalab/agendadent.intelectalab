<?php

namespace App\Http\Controllers;

use App\Domain\Pacientes\Acciones\ImportarPacientes;
use App\Domain\Pacientes\Acciones\RegistrarPaciente;
use App\Domain\Pacientes\Modelos\Paciente;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class ImportacionPacientesController extends Controller
{
    public function create()
    {
        return view('pacientes.importar', ['revision' => null]);
    }

    public function plantilla()
    {
        $contenido = "\u{FEFF}tipo_documento;numero_documento;nombres;apellido_paterno;apellido_materno;fecha_nacimiento;sexo;telefono;correo\n";

        return response($contenido, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="plantilla-pacientes.csv"',
        ]);
    }

    public function revisar(Request $request, ImportarPacientes $importar)
    {
        $request->validate(['archivo' => ['required', 'file', 'max:5120', 'mimes:xlsx,csv,txt']], [
            'archivo.required' => 'Elige el archivo.', 'archivo.mimes' => 'Sube un Excel (.xlsx) o un CSV.', 'archivo.max' => 'El archivo pasa de 5 MB.',
        ]);
        $archivo = $request->file('archivo');
        $extension = Str::lower($archivo->getClientOriginalExtension()) === 'xlsx' ? 'xlsx' : 'csv';
        try {
            $revision = $importar->revisar($archivo->getRealPath(), $extension);
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['archivo' => 'No se pudo leer el archivo. Guárdalo como Excel (.xlsx) o CSV y vuelve a intentar.']);
        }
        if (! isset($revision['columnas']['nombres'], $revision['columnas']['apellido_paterno'])) {
            return back()->withErrors(['archivo' => 'No encontramos las columnas de nombres y apellido paterno en la primera fila. Usa la plantilla como guía.']);
        }

        $token = (string) Str::uuid();
        Cache::put("importacion:{$request->user()->id}:{$token}", $revision['validas'], now()->addMinutes(30));

        return view('pacientes.importar', ['revision' => $revision, 'token' => $token, 'nombreArchivo' => $archivo->getClientOriginalName()]);
    }

    public function confirmar(Request $request, RegistrarPaciente $registrar)
    {
        $token = (string) $request->input('token');
        $filas = Cache::pull("importacion:{$request->user()->id}:{$token}");
        if (! is_array($filas)) {
            return redirect()->route('pacientes.importar')->withErrors(['archivo' => 'La revisión venció. Sube el archivo de nuevo.']);
        }

        $creados = 0;
        $omitidos = [];
        foreach ($filas as $fila) {
            $numero = $fila['fila'];
            unset($fila['fila']);
            // Entre la revisión y la confirmación alguien pudo registrar al mismo paciente.
            if ($fila['numero_documento'] && Paciente::where('numero_documento', $fila['numero_documento'])->exists()) {
                $omitidos[] = $numero;

                continue;
            }
            $registrar->ejecutar($fila, consultarReniec: false);
            $creados++;
        }

        $msg = "Se importaron {$creados} pacientes con su historia clínica.";
        if ($omitidos) {
            $msg .= ' Se omitieron '.count($omitidos).' que ya estaban registrados (filas '.implode(', ', array_slice($omitidos, 0, 10)).(count($omitidos) > 10 ? '…' : '').').';
        }

        return redirect()->route('pacientes.index')->with('exito', $msg);
    }
}
