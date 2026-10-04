<?php

namespace App\Mail;

use App\Models\Document;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** "Email this document": optional PDF attachment and/or secure link. */
class DocumentEmail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Document $document,
        public User $sender,
        public string $emailSubject,
        public ?string $body,
        public ?string $linkUrl,
        public ?string $attachmentPath,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->emailSubject, replyTo: [$this->sender->email]);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.document-email');
    }

    public function attachments(): array
    {
        if ($this->attachmentPath === null) {
            return [];
        }

        return [Attachment::fromPath($this->attachmentPath)->as($this->document->title.'.pdf')->withMime('application/pdf')];
    }
}
