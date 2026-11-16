<?php

namespace App\Notifications\comments;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CommentEmailVarificationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    // declared so they survive queue serialization (SerializesModels skips dynamic properties)
    public $host;
    public $id;
    public $user_email;
    public $token;

    // Sent by the supervisor queue worker, not inside the web request.
    public function viaQueues(): array
    {
        return ['mail' => 'emails'];
    }

    /**
     * Create a new notification instance.
     *
     * @return void
     */
    public function __construct($info)
    {
        $this->host = $info['host'];
        $this->id = $info['id'];
        $this->user_email = $info['user_email'];
        $this->token = $info['token'];
    }

    /**
     * Get the notification's delivery channels.
     *
     * @param  mixed  $notifiable
     * @return array
     */
    public function via($notifiable)
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     *
     * @param  mixed  $notifiable
     * @return \Illuminate\Notifications\Messages\MailMessage
     */
    public function toMail($notifiable)
    {
        return (new MailMessage)
        ->markdown('emails.comment.comment_email_varification', [
            'action_url'=> url(config('app.app_ssh').$this->host.'/confirm_comment_email/'.$this->id.'/'.$this->user_email.'/'.$this->token),
            // 'title'=> 'Confirmation completion of your task.',
            // 'text'=> 'Thank you for execution task. Pleas visit your task panel for check other tasks',
        ])
        ->subject('One click to publish your comment ✍️');
    }

    /**
     * Get the array representation of the notification.
     *
     * @param  mixed  $notifiable
     * @return array
     */
    public function toArray($notifiable)
    {
        return [
            //
        ];
    }
}
