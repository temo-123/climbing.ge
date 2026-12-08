<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

use App\Mail\UserNotificationMessage;
use Mail;

class UserNotifications implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $url;
    protected $text;
    protected $subject;
    protected $email;
    // optional: ['product' => MailProductService::product_card(), 'heading' => '…']
    protected $extra = [];

    // 3 attempts, spaced out — SMTP providers (Mailtrap sandbox especially) answer
    // "550 Too many emails per second" on bursts; an immediate retry hits the same limit.
    public $tries = 3;
    public $backoff = [30, 120];

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($const_url, $const_text, $const_subject, $const_email, array $const_extra = [])
    {
        $this->extra = $const_extra;
        $this->url = $const_url;
        $this->text = $const_text;
        $this->subject = $const_subject;
        $this->email = $const_email;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $emailData = array(
            'url' => $this->url,
            'subject' => $this->subject,
            'text' => $this->text,
            'email' => $this->email,   // UserNotificationMessage builds the one-click unsubscribe link from it
        ) + (array) ($this->extra ?? []);   // product card / heading (jobs queued before this have none)

        Mail::to($this->email)->send(new UserNotificationMessage($emailData));
    }
}
