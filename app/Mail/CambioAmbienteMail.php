<?php

namespace App\Mail;

use App\Models\Estudiante;
use App\Models\Examen;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Aviso al estudiante: el aula de su examen cambió (o le tocó una aula al dividir el examen). */
class CambioAmbienteMail extends Mailable
{
    public function __construct(
        public Estudiante $estudiante,
        public Examen $examen,
        public ?string $anterior,
        public string $nuevo,
        public ?string $motivo = null,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'SCIEM · Cambió el aula de tu examen');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.cambio-ambiente');
    }
}
