<?php

namespace Tests;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Empresa\Modelos\Empresa;
use App\Domain\Empresa\Modelos\Sede;
use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Domain\HistoriaClinica\Modelos\HistoriaClinica;
use App\Domain\HistoriaClinica\Modelos\Profesional;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\ContextoEmpresa;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    /** Inicia sesión como un usuario de las clínicas de demostración. */
    protected function comoUsuario(string $correo): static
    {
        return $this->actingAs(Usuario::where('correo', $correo)->firstOrFail());
    }

    protected function crearEmpresa(string $ruc, string $nombre): Empresa
    {
        return Empresa::create(['ruc' => $ruc, 'razon_social' => $nombre, 'plan' => 'clinica']);
    }

    protected function comoEmpresa(Empresa $empresa): void
    {
        app(ContextoEmpresa::class)->fijar($empresa->id);
    }

    /** Crea, dentro de la empresa activa, una atención en borrador con todo lo que necesita. */
    protected function crearAtencionBorrador(string $documento = '40000001'): Atencion
    {
        $sede = Sede::create(['nombre' => 'Sede principal', 'direccion' => 'Av. Prueba 123']);
        $profesional = Profesional::create([
            'tipo_documento' => 'DNI', 'numero_documento' => '10000001',
            'nombres' => 'Ana', 'apellidos' => 'Prueba', 'numero_colegiatura' => 'COP-PRUEBA',
        ]);
        $paciente = Paciente::create([
            'tipo_documento' => 'DNI', 'numero_documento' => $documento,
            'nombres' => 'Luis', 'apellido_paterno' => 'Prueba',
            'fecha_nacimiento' => '1990-05-01', 'sexo' => 'M',
        ]);
        $historia = HistoriaClinica::create([
            'paciente_id' => $paciente->id, 'numero' => 'HC-'.$documento, 'abierta_en' => now(),
        ]);

        return Atencion::create([
            'historia_clinica_id' => $historia->id, 'sede_id' => $sede->id,
            'profesional_id' => $profesional->id, 'tipo' => 'primera_vez',
            'motivo_consulta' => 'Control',
        ]);
    }

    /**
     * Ejecuta una escritura que la BASE DE DATOS debe rechazar. Se corre dentro de
     * un savepoint para que el error no aborte la transacción de la prueba.
     */
    protected function assertRechazadoPorBaseDeDatos(callable $escritura, string $contiene = ''): void
    {
        try {
            DB::transaction(fn () => $escritura());
        } catch (QueryException $e) {
            if ($contiene !== '') {
                $this->assertStringContainsString($contiene, $e->getMessage());
            }
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('La base de datos aceptó una escritura que debía rechazar.');
    }
}
