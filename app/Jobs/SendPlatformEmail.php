<?php

namespace App\Jobs;

use App\Mail\BrandedMessage;
use App\Services\NotificationMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Queued workspace email on the shared branded layout. Failures never undo the action. */
class SendPlatformEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    // Mail servers drop idle or slow connections (SMTP 451). Retry with growing gaps; after the last try
    // the job lands in failed_jobs and the failure is logged.
    public int $tries = 4;

    public array $backoff = [30, 120, 600];

    public function __construct(
        public string $to,
        public string $subject,
        public string $body,
        public ?string $group = null,
    ) {}

    public function handle(): void
    {
        if ($this->group && ! NotificationMail::enabled($this->group)) {
            return;
        }
        Mail::to($this->to)->send(BrandedMessage::fromPlain($this->subject, $this->body));
    }

    public function failed(\Throwable $e): void
    {
        // Recipient addresses are not logged; only the domain helps tell which provider refused it.
        Log::error('Platform email failed after all retries', ['exception_type' => get_class($e), 'message' => preg_replace('/[^\s@<>"]+@/', '***@', mb_substr($e->getMessage(), 0, 300)), 'recipient_domain' => substr(strrchr($this->to, '@') ?: '', 1), 'subject' => $this->subject, 'attempts' => $this->attempts()]);
    }

    /**
     * Queue the email. A dispatch or synchronous delivery failure is logged, never thrown.
     * Invitations pass $afterCommit false so a rejected message can be reported on the response.
     */
    public static function safely(string $to, string $subject, string $body, ?string $group = null, bool $afterCommit = true): bool
    {
        if ($group && ! NotificationMail::enabled($group)) {
            return false;
        }
        try {
            $job = new self($to, $subject, $body, $group);
            if ($afterCommit) {
                $job->afterCommit();
            }
            app(Dispatcher::class)->dispatch($job);

            return true;
        } catch (\Throwable $e) {
            Log::warning('Owner console email could not be queued', ['exception_type' => get_class($e)]);

            return false;
        }
    }
}
