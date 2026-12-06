<?php

namespace App\Mail;

use App\Models\Examen;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Aviso al docente: un examen suyo (o el que acaba de programar) coincide en horario con otro examen. */
class ConflictoDocenteMail extends Mailable
{
    /**
     * @param  array<int, Examen>  $otros  los exámenes con los que se cruza $examen
     */
    public function __construct(
        public User $docente,
        public Examen $examen,
        public array $otros,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'SCIEM · Un examen coincide en fecha y hora con otro');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.conflicto-docente');
    }
}
