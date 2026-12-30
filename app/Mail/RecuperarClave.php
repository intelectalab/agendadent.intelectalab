<?php

namespace App\Mail;

use App\Domain\Acceso\Modelos\Usuario;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class RecuperarClave extends Mailable
{
    use Queueable;

    public function __construct(public Usuario $usuario, public string $enlace, public int $minutos) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Restablece tu contraseña de AgendaDent');
    }

    public function content(): Content
    {
        return new Content(view: 'correos.recuperar-clave');
    }
}
