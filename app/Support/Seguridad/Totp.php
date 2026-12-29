<?php

namespace App\Support\Seguridad;

/**
 * Códigos de un solo uso basados en tiempo (RFC 6238), compatibles con Google
 * Authenticator, Microsoft Authenticator y similares. SHA-1, 6 dígitos, 30 s.
 */
class Totp
{
    private const ALFABETO = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function generarSecreto(int $bytes = 20): string
    {
        return self::base32(random_bytes($bytes));
    }

    public static function codigo(string $secreto, ?int $momento = null): string
    {
        $contador = intdiv($momento ?? time(), 30);
        $hash = hash_hmac('sha1', pack('J', $contador), self::desdeBase32($secreto), true);
        $desplazamiento = ord($hash[19]) & 0x0F;
        $numero = (unpack('N', substr($hash, $desplazamiento, 4))[1] & 0x7FFFFFFF) % 1_000_000;

        return str_pad((string) $numero, 6, '0', STR_PAD_LEFT);
    }

    /** Acepta el código del periodo actual y uno de cada lado, por desfase de reloj. */
    public static function verificar(string $secreto, string $codigo, ?int $momento = null): bool
    {
        $codigo = preg_replace('/\D/', '', $codigo);
        if (strlen($codigo) !== 6) {
            return false;
        }
        $momento ??= time();
        foreach ([-30, 0, 30] as $desfase) {
            if (hash_equals(self::codigo($secreto, $momento + $desfase), $codigo)) {
                return true;
            }
        }

        return false;
    }

    public static function uri(string $secreto, string $cuenta, string $emisor = 'AgendaDent'): string
    {
        return 'otpauth://totp/'.rawurlencode($emisor.':'.$cuenta).'?'.http_build_query([
            'secret' => $secreto, 'issuer' => $emisor, 'algorithm' => 'SHA1', 'digits' => 6, 'period' => 30,
        ]);
    }

    private static function base32(string $datos): string
    {
        $bits = '';
        foreach (str_split($datos) as $c) {
            $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }
        $salida = '';
        foreach (str_split($bits, 5) as $grupo) {
            $salida .= self::ALFABETO[bindec(str_pad($grupo, 5, '0'))];
        }

        return $salida;
    }

    private static function desdeBase32(string $texto): string
    {
        $texto = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $texto));
        $bits = '';
        foreach (str_split($texto) as $c) {
            $bits .= str_pad(decbin(strpos(self::ALFABETO, $c)), 5, '0', STR_PAD_LEFT);
        }
        $salida = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $salida .= chr(bindec($byte));
            }
        }

        return $salida;
    }
}
