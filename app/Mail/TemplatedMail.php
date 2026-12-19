<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class TemplatedMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param array<int, string> $attachmentPaths */
    public function __construct(public string $mailSubject, public string $htmlBody, public ?string $replyTo = null, public array $attachmentPaths = []) {}

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->mailSubject, replyTo: $this->replyTo ? [$this->replyTo] : []);
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(htmlString: $this->htmlBody);
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return array_values(array_filter(array_map(static function (string $path): ?Attachment {
            return is_file($path) ? Attachment::fromPath($path) : null;
        }, $this->attachmentPaths)));
    }
}
