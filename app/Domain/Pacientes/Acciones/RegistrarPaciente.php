<?php

namespace App\Domain\Pacientes\Acciones;

use App\Domain\HistoriaClinica\Modelos\HistoriaClinica;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Integrations\Reniec\ConsultaReniec;
use Illuminate\Support\Facades\DB;

/**
 * Admisión: registra al paciente y abre su historia clínica en una sola transacción.
 *
 * RENIEC es dependencia blanda (CLAUDE.md 2.9): si no responde, el paciente se
 * registra igual con validado_reniec_en nulo (docs/api.md §3).
 */
class RegistrarPaciente
{
    public function __construct(private ConsultaReniec $reniec) {}

    /** @param array<string,mixed> $datos */
    public function ejecutar(array $datos, bool $consultarReniec = true): Paciente
    {
        $validadoEn = null;
        // En una importación masiva no se consulta RENIEC fila por fila: queda pendiente de validar.
        if ($consultarReniec && $datos['tipo_documento'] === 'DNI' && ! empty($datos['numero_documento'])) {
            $validadoEn = $this->reniec->consultarDni($datos['numero_documento']) !== null ? now() : null;
            // Pendiente: encolar reintento cuando RENIEC no responde.
        }

        return DB::transaction(function () use ($datos, $validadoEn) {
            $paciente = Paciente::create([...$datos, 'validado_reniec_en' => $validadoEn]);

            // Correlativo por empresa. Suficiente para el esqueleto; con concurrencia
            // real se reemplaza por una secuencia por empresa.
            $siguiente = HistoriaClinica::count() + 1;

            HistoriaClinica::create([
                'paciente_id' => $paciente->id,
                'numero' => sprintf('HC-%06d', $siguiente),
                'abierta_en' => now(),
            ]);

            return $paciente;
        });
    }
}
