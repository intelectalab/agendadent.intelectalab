<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class InvitacionPortal extends Mailable
{
    use Queueable;

    public function __construct(public string $nombre, public string $clinica, public string $enlace) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Activa tu acceso al portal de '.$this->clinica);
    }

    public function content(): Content
    {
        return new Content(view: 'correos.invitacion-portal');
    }
}
