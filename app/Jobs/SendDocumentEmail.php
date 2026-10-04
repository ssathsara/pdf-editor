<?php

namespace App\Jobs;

use App\Mail\DocumentEmail;
use App\Models\Document;
use App\Models\EmailLog;
use App\Models\User;
use App\Services\Storage\DocumentStorage;
use App\Services\Storage\TemporaryFiles;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Sends one document email and records queued → sent/failed in email_logs. */
class SendDocumentEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [30, 120, 600];

    /** Attachments above this size are skipped (the link is used instead). */
    public const MAX_ATTACHMENT_BYTES = 10 * 1024 * 1024;

    public function __construct(
        public string $emailLogId,
        public string $documentId,
        public string $senderId,
        public string $subject,
        public ?string $body,
        public ?string $linkUrl,
        public bool $attach,
    ) {
        $this->onQueue('mail');
    }

    public function handle(DocumentStorage $storage): void
    {
        $log = EmailLog::findOrFail($this->emailLogId);
        $document = Document::findOrFail($this->documentId);
        $sender = User::findOrFail($this->senderId);

        $temp = new TemporaryFiles;
        try {
            $attachment = null;
            if ($this->attach && $document->currentVersion && $document->currentVersion->size_bytes <= self::MAX_ATTACHMENT_BYTES) {
                $attachment = $storage->toLocalTemp($document->currentVersion, $temp);
            }

            Mail::to($log->to_email)->send(new DocumentEmail($document, $sender, $this->subject, $this->body, $this->linkUrl, $attachment));
            $log->forceFill(['status' => EmailLog::SENT, 'sent_at' => now(), 'error' => null])->save();
        } finally {
            $temp->cleanup();
        }
    }

    public function failed(Throwable $e): void
    {
        EmailLog::query()->whereKey($this->emailLogId)->update(['status' => EmailLog::FAILED, 'error' => mb_substr($e->getMessage(), 0, 500)]);
    }
}
