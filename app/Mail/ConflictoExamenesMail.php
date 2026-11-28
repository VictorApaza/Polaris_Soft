<?php

namespace App\Mail;

use App\Models\Estudiante;
use App\Models\Examen;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Aviso al estudiante: tiene dos exámenes que se cruzan en el mismo horario. */
class ConflictoExamenesMail extends Mailable
{
    /**
     * @param  array<int, Examen>  $otros  los exámenes con los que se cruza $examen
     */
    public function __construct(
        public Estudiante $estudiante,
        public Examen $examen,
        public array $otros,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'SCIEM · Tienes dos exámenes a la misma hora');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.conflicto-examenes');
    }
}
