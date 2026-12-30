<?php

namespace App\Http\Controllers;

use App\Domain\Mensajeria\Modelos\MensajeEnviado;
use Illuminate\Http\Request;

/** Avisos de Meta: entregado, leído o fallido. Sin sesión; se valida la firma. */
class WebhookWhatsAppController extends Controller
{
    private const ESTADOS = ['sent' => 'enviado', 'delivered' => 'entregado', 'read' => 'leido', 'failed' => 'fallido'];

    private const ORDEN = ['encolado' => 0, 'enviado' => 1, 'entregado' => 2, 'leido' => 3, 'fallido' => 4];

    public function verificar(Request $request)
    {
        $token = config('agendadent.whatsapp.verify_token');
        abort_unless(filled($token) && $request->query('hub_mode') === 'subscribe' && hash_equals($token, (string) $request->query('hub_verify_token')), 403);

        return response((string) $request->query('hub_challenge'));
    }

    public function recibir(Request $request)
    {
        $secreto = config('agendadent.whatsapp.app_secret');
        $firma = 'sha256='.hash_hmac('sha256', $request->getContent(), (string) $secreto);
        abort_unless(filled($secreto) && hash_equals($firma, (string) $request->header('X-Hub-Signature-256')), 403);

        foreach ($request->input('entry', []) as $entrada) {
            foreach ($entrada['changes'] ?? [] as $cambio) {
                foreach ($cambio['value']['statuses'] ?? [] as $s) {
                    $nuevo = self::ESTADOS[$s['status'] ?? ''] ?? null;
                    // El webhook no tiene empresa: se busca por el id único que dio Meta.
                    $mensaje = $nuevo ? MensajeEnviado::withoutGlobalScopes()->where('proveedor_id', $s['id'] ?? '')->first() : null;
                    if ($mensaje && self::ORDEN[$nuevo] > self::ORDEN[$mensaje->estado]) {
                        $mensaje->update(['estado' => $nuevo, 'error' => $nuevo === 'fallido' ? mb_substr($s['errors'][0]['title'] ?? 'Falló', 0, 500) : $mensaje->error]);
                    }
                }
            }
        }

        return response()->noContent();
    }
}
