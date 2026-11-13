<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** An already-rendered template (HTML + text), optionally with a PDF attached. */
final class TemplatedMail extends Mailable
{
    use Queueable;

    /** @param list<array{data: string, name: string}> $pdfs */
    public function __construct(
        public readonly string $subjectLine,
        public readonly string $htmlBody,
        public readonly string $textBody,
        public readonly array $pdfs = [],
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(htmlString: $this->htmlBody, text: 'emails.text', with: ['text' => $this->textBody]);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return array_map(fn (array $pdf) => Attachment::fromData(fn () => $pdf['data'], $pdf['name'])->withMime('application/pdf'), $this->pdfs);
    }
}
