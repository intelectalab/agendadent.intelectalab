<?php

namespace App\Support\Tenancy;

/**
 * Empresa activa de la petición o del proceso en curso.
 *
 * La empresa se fija UNA vez, a partir del usuario autenticado (invariante 2.1).
 * Nunca se lee de la petición del cliente.
 */
class ContextoEmpresa
{
    private ?int $empresaId = null;

    public function fijar(int $empresaId): void
    {
        $this->empresaId = $empresaId;
    }

    public function limpiar(): void
    {
        $this->empresaId = null;
    }

    public function empresaId(): ?int
    {
        return $this->empresaId;
    }

    public function tieneEmpresa(): bool
    {
        return $this->empresaId !== null;
    }

    /**
     * Ejecuta un bloque dentro de otra empresa y restaura la anterior.
     * Pensado para tareas programadas que recorren empresas una por una.
     */
    public function ejecutarComo(int $empresaId, callable $bloque): mixed
    {
        $anterior = $this->empresaId;
        $this->empresaId = $empresaId;

        try {
            return $bloque();
        } finally {
            $this->empresaId = $anterior;
        }
    }
}
