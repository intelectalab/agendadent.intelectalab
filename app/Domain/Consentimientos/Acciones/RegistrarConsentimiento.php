<?php

namespace App\Domain\Consentimientos\Acciones;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Consentimientos\Modelos\Consentimiento;
use App\Domain\Consentimientos\Modelos\PlantillaConsentimiento;
use App\Domain\HistoriaClinica\Modelos\Atencion;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Registra un consentimiento firmado a mano por el paciente y digitalizado.
 * El archivo se guarda fuera de la carpeta pública con su huella SHA-256.
 *
 * Pendiente (docs/modelo-datos.md): almacén S3 para documentos. Hoy se usa el disco
 * privado local; cambiar el disco en config/filesystems.php no toca este código.
 */
class RegistrarConsentimiento
{
    public function ejecutar(Atencion $atencion, PlantillaConsentimiento $plantilla, string $medio, UploadedFile $archivo, Usuario $usuario): Consentimiento
    {
        $uuid = (string) Str::uuid7();
        $ruta = $archivo->storeAs("consentimientos/{$atencion->empresa_id}", $uuid.'.'.$archivo->extension(), 'local');

        return Consentimiento::create([
            'uuid' => $uuid,
            'atencion_id' => $atencion->id,
            'plantilla_id' => $plantilla->id,
            'tipo' => $plantilla->tipo,
            'texto_version' => $plantilla->version,
            'medio' => $medio,
            'documento_ruta' => $ruta,
            'documento_nombre' => Str::limit($archivo->getClientOriginalName(), 250, ''),
            'documento_hash' => hash_file('sha256', Storage::disk('local')->path($ruta)),
            'registrado_por_id' => $usuario->id,
        ]);
    }
}
