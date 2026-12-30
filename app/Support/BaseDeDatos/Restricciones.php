<?php

namespace App\Support\BaseDeDatos;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Restricciones que viven en la base de datos y no solo en PHP
 * (CLAUDE.md 2.2, 2.3, 2.13; docs/convenciones.md §3).
 *
 * DECISIÓN ABIERTA: motor de base de datos (PostgreSQL o MySQL).
 * El diccionario de datos usa tipos de PostgreSQL y este esqueleto implementa
 * las restricciones para PostgreSQL. Si se adopta MySQL hay que escribir el
 * equivalente de cada método (triggers con SIGNAL SQLSTATE, columna generada en
 * lugar de índice parcial). No se elige por criterio propio: se lanza error.
 */
class Restricciones
{
    /**
     * Rechaza UPDATE y DELETE de una fila cuando la columna de firma no es nula.
     * Mientras la fila está en borrador (columna nula) se puede editar y firmar.
     */
    public static function inmutableAlFirmar(string $tabla, string $columnaFirma): void
    {
        self::exigirPostgres();

        $funcion = "{$tabla}_inmutable_al_firmar";

        DB::unprepared(<<<SQL
            CREATE OR REPLACE FUNCTION {$funcion}() RETURNS trigger AS \$\$
            BEGIN
                IF OLD.{$columnaFirma} IS NOT NULL THEN
                    RAISE EXCEPTION '{$tabla} firmado: no admite % (CLAUDE.md 2.2)', TG_OP
                        USING ERRCODE = 'P0001';
                END IF;
                IF TG_OP = 'DELETE' THEN
                    RETURN OLD;
                END IF;
                RETURN NEW;
            END;
            \$\$ LANGUAGE plpgsql;

            CREATE TRIGGER {$funcion}
                BEFORE UPDATE OR DELETE ON {$tabla}
                FOR EACH ROW EXECUTE FUNCTION {$funcion}();
        SQL);
    }

    /**
     * Rechaza cualquier escritura sobre una fila hija cuando su padre está firmado.
     * Ej.: un hallazgo de un odontograma firmado no se inserta, cambia ni borra.
     */
    public static function hijoInmutableSiPadreFirmado(string $tabla, string $fk, string $tablaPadre, string $columnaFirma): void
    {
        self::exigirPostgres();

        $funcion = "{$tabla}_bloqueo_por_{$tablaPadre}_firmado";

        DB::unprepared(<<<SQL
            CREATE OR REPLACE FUNCTION {$funcion}() RETURNS trigger AS \$\$
            DECLARE
                padre_id bigint;
                firmado timestamptz;
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    padre_id := OLD.{$fk};
                ELSE
                    padre_id := NEW.{$fk};
                END IF;
                SELECT {$columnaFirma} INTO firmado FROM {$tablaPadre} WHERE id = padre_id;
                IF firmado IS NULL AND TG_OP = 'UPDATE' AND OLD.{$fk} <> NEW.{$fk} THEN
                    SELECT {$columnaFirma} INTO firmado FROM {$tablaPadre} WHERE id = OLD.{$fk};
                END IF;
                IF firmado IS NOT NULL THEN
                    RAISE EXCEPTION '{$tablaPadre} firmado: {$tabla} no admite % (CLAUDE.md 2.2)', TG_OP
                        USING ERRCODE = 'P0001';
                END IF;
                IF TG_OP = 'DELETE' THEN
                    RETURN OLD;
                END IF;
                RETURN NEW;
            END;
            \$\$ LANGUAGE plpgsql;

            CREATE TRIGGER {$funcion}
                BEFORE INSERT OR UPDATE OR DELETE ON {$tabla}
                FOR EACH ROW EXECUTE FUNCTION {$funcion}();
        SQL);
    }

    /**
     * Registro clínico que cuelga (directa o indirectamente) de una atención: se edita
     * mientras la atención es borrador y queda inmutable cuando se firma.
     * $atencionDe es una expresión SQL con el marcador {fila}, que se reemplaza por OLD
     * o NEW; por ejemplo "{fila}.atencion_id" o
     * "(SELECT atencion_id FROM periodontograma WHERE id = {fila}.periodontograma_id)".
     */
    public static function inmutableSiAtencionFirmada(string $tabla, string $atencionDe = '{fila}.atencion_id'): void
    {
        self::exigirPostgres();

        $funcion = "{$tabla}_bloqueo_por_atencion_firmada";
        $viejo = str_replace('{fila}', 'OLD', $atencionDe);
        $nuevo = str_replace('{fila}', 'NEW', $atencionDe);

        DB::unprepared(<<<SQL
            CREATE OR REPLACE FUNCTION {$funcion}() RETURNS trigger AS \$\$
            BEGIN
                IF TG_OP IN ('UPDATE', 'DELETE') AND EXISTS (SELECT 1 FROM atencion WHERE id = {$viejo} AND firmada_en IS NOT NULL) THEN
                    RAISE EXCEPTION 'atencion firmada: {$tabla} no admite % (CLAUDE.md 2.2)', TG_OP USING ERRCODE = 'P0001';
                END IF;
                IF TG_OP IN ('INSERT', 'UPDATE') AND EXISTS (SELECT 1 FROM atencion WHERE id = {$nuevo} AND firmada_en IS NOT NULL) THEN
                    RAISE EXCEPTION 'atencion firmada: {$tabla} no admite % (CLAUDE.md 2.2)', TG_OP USING ERRCODE = 'P0001';
                END IF;
                IF TG_OP = 'DELETE' THEN
                    RETURN OLD;
                END IF;
                RETURN NEW;
            END;
            \$\$ LANGUAGE plpgsql;

            CREATE TRIGGER {$funcion}
                BEFORE INSERT OR UPDATE OR DELETE ON {$tabla}
                FOR EACH ROW EXECUTE FUNCTION {$funcion}();
        SQL);
    }

    /**
     * Tabla append-only: ni UPDATE ni DELETE, nunca (auditoría, trazas de eventos).
     */
    public static function soloAgregar(string $tabla): void
    {
        self::exigirPostgres();

        $funcion = "{$tabla}_solo_agregar";

        DB::unprepared(<<<SQL
            CREATE OR REPLACE FUNCTION {$funcion}() RETURNS trigger AS \$\$
            BEGIN
                RAISE EXCEPTION '{$tabla} es append-only: no admite % (CLAUDE.md 2.13)', TG_OP
                    USING ERRCODE = 'P0001';
            END;
            \$\$ LANGUAGE plpgsql;

            CREATE TRIGGER {$funcion}
                BEFORE UPDATE OR DELETE ON {$tabla}
                FOR EACH ROW EXECUTE FUNCTION {$funcion}();
        SQL);
    }

    /** Restricción CHECK de valores permitidos (los enums del diccionario). */
    public static function valoresPermitidos(string $tabla, string $columna, array $valores): void
    {
        self::exigirPostgres();

        $lista = implode(', ', array_map(fn ($v) => DB::getPdo()->quote($v), $valores));

        DB::statement("ALTER TABLE {$tabla} ADD CONSTRAINT {$tabla}_{$columna}_valido CHECK ({$columna} IN ({$lista}))");
    }

    public static function eliminarFuncion(string $nombre): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared("DROP FUNCTION IF EXISTS {$nombre}() CASCADE");
        }
    }

    private static function exigirPostgres(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            throw new RuntimeException(
                'DECISIÓN ABIERTA: motor de base de datos. Las restricciones de inmutabilidad '
                .'solo están escritas para PostgreSQL. Ver app/Support/BaseDeDatos/Restricciones.php.'
            );
        }
    }
}
