<?php

namespace App\Mail;

use App\Mail\Concerns\ComLayoutDeEmail;
use App\Models\FatDocumento;
use App\Services\FatPdf;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * An invoice, pro forma or receipt sent to the client with its PDF attached,
 * in the same layout as the other client emails. The subject and message are
 * what the person wrote (or left as proposed) in the send dialog.
 */
class FatDocumentoMail extends Mailable
{
    use ComLayoutDeEmail;

    /**
     * @param  array<string, string>  $resumo  label => value, shown as the summary card
     */
    public function __construct(
        public FatDocumento $documento,
        private string $assunto,
        private string $mensagem,
        private string $titulo,
        private array $resumo,
        private string $pdf,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->assunto);
    }

    public function content(): Content
    {
        return $this->contentComLayout($this->titulo, $this->mensagem, $this->resumo);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return [Attachment::fromData(fn () => $this->pdf, FatPdf::nomeFicheiro($this->documento))->withMime('application/pdf')];
    }
}
