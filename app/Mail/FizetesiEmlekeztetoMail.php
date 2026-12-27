<?php

namespace App\Mail;

use App\Models\Szamla;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class FizetesiEmlekeztetoMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Szamla $szamla,
        public int $napokHatra,  // hány nap van még a határidőig; negatív, ha már lejárt
    ) {
    }

    public function hataridoSzoveg(): string
    {
        return match (true) {
            $this->napokHatra < 0 => abs($this->napokHatra).' napja lejárt',
            $this->napokHatra === 0 => 'ma jár le',
            $this->napokHatra === 1 => 'holnap jár le',
            default => $this->napokHatra.' nap múlva jár le',
        };
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Fizetési emlékeztető – a határidő '.$this->hataridoSzoveg(),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.fizetesi_emlekezteto',
            with: ['megrendeles' => $this->szamla->megrendeles, 'hatarido' => $this->hataridoSzoveg()],
        );
    }
}
