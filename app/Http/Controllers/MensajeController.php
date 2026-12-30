<?php

namespace App\Http\Controllers;

use App\Domain\Mensajeria\Acciones\EnviarMensaje;
use App\Domain\Mensajeria\Modelos\MensajeEnviado;
use App\Integrations\WhatsApp\MensajeriaWhatsApp;
use Illuminate\Http\Request;

/** Bitácora de mensajes y el botón para correr los recordatorios del día a mano. */
class MensajeController extends Controller
{
    public function index(Request $request, MensajeriaWhatsApp $whatsapp)
    {
        $estado = array_key_exists((string) $request->query('estado'), MensajeEnviado::ESTADOS) ? $request->query('estado') : null;
        $mensajes = MensajeEnviado::with(['paciente', 'usuario'])->when($estado, fn ($q) => $q->where('estado', $estado))
            ->orderByDesc('id')->paginate(50)->withQueryString();
        $ultimos30 = MensajeEnviado::where('creado_en', '>=', now()->subDays(30))->get(['estado']);

        return view('mensajes.index', [
            'mensajes' => $mensajes, 'estado' => $estado, 'simulado' => $whatsapp->esSimulado(),
            'conteo' => $ultimos30->countBy('estado'), 'total' => $ultimos30->count(),
        ]);
    }

    public function enviarAhora(Request $request, EnviarMensaje $enviar)
    {
        $r = $enviar->recordatoriosDelDia($request->user());
        $texto = "Se enviaron {$r['citas']} recordatorios de cita y {$r['controles']} de control.";
        if ($r['fallidos']) {
            $texto .= " {$r['fallidos']} fallaron.";
        }
        if ($r['omitidos']) {
            $texto .= " {$r['omitidos']} no salieron porque el paciente no acepta recordatorios o no tiene celular.";
        }

        return redirect()->route('mensajes.index')->with('exito', $texto);
    }
}
