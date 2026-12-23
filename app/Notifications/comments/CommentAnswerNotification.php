<?php

namespace App\Notifications\comments;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CommentAnswerNotification extends Notification implements ShouldQueue
{
    use Queueable;

    // declared so they survive queue serialization (SerializesModels skips dynamic properties)
    public $article_title;
    public $url_title;
    public $category;
    public $url;
    public $replier_name;
    public $answer_text;
    public $comment_text;
    public $locale;   // 'ka' | 'us' — the answered author's account language (guests: 'us')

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
        // $this->article_title -> $info->article_title;

        $this->article_title = $info['us_article_title'];
        $this->url_title = $info['url_title'];
        $this->category = $info['category'];
        $this->url = $info['url'] ?? null;
        $this->replier_name = $info['replier_name'] ?? null;
        $this->answer_text = $info['answer_text'] ?? null;
        $this->comment_text = $info['comment_text'] ?? null;
        $this->locale = ($info['locale'] ?? null) === 'ka' ? 'ka' : 'us';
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
        // return (new MailMessage)
        //             ->line('The introduction to the notification.')
        //             ->action('Notification Action', url('/'))
        //             ->line('Thank you for using our application!');

        // a notification mail: muted by "turn off all notification e-mails" (NotificationPreferenceService)
        $email = $notifiable->routes['mail'] ?? ($notifiable->email ?? null);
        $manage_url = \App\Mail\UserNotificationMessage::manage_alerts_url();
        $unsubscribe_url = \App\Services\NotificationPreferenceService::unsubscribe_url_for_email(is_string($email) ? $email : null);

        $ka = $this->locale === 'ka';
        $l = [
            'subject'  => $ka ? '💬 შენს კომენტარს უპასუხეს' : '💬 Someone replied to your comment',
            'title'    => $ka ? 'შენს კომენტარს უპასუხეს 💬' : 'Someone replied to your comment 💬',
            'someone'  => $ka ? 'მეცოცავე' : 'a climber',
            // :name / :title are filled in the template
            'intro'    => $ka ? 'კარგი ამბავი — შენს კომენტარს სტატიაში **„:title“** ახალი პასუხი აქვს. ავტორი: :name.' : 'Good news — :name answered your comment on **“:title”**.',
            'you_wrote'=> $ka ? 'შენ დაწერე:' : 'You wrote:',
            'reply'    => $ka ? 'პასუხი:' : 'The reply:',
            'outro'    => $ka ? 'გადადი და ნახე მთელი მიმოწერა — საუბარი გააგრძელე.' : 'Hop over to see the whole thread and keep the conversation going.',
            'button'   => $ka ? 'პასუხის ნახვა' : 'Read the reply',
            'dont_want'=> $ka ? 'არ გინდა ასეთი წერილები?' : "Don't want these?",
            'manage'   => $ka ? 'აირჩიე, რომელი წერილები მიიღო' : 'Choose which emails you get',
            'or'       => $ka ? 'ან' : 'or',
            'unsubscribe' => $ka ? 'გამოიწერე ყველა' : 'unsubscribe from all',
            'bye'      => $ka ? 'კლდეზე შევხვდეთ! 🧗' : 'See you on the crag! 🧗',
            'team'     => $ka ? config('app.name') . '-ს გუნდი' : 'The ' . config('app.name') . ' team',
        ];

        return (new MailMessage)
            ->markdown('emails.comment.comment_answer_notificatione',
                [
                    'l' => $l,
                    'article_title'=>$this->article_title,
                    // config(), not env(): env() is null after config:cache
                    'url'=>$this->url ?: rtrim((string) config('app.base_url_ssh'), '/').'/'.$this->category.'/'.$this->url_title,
                    'replier_name'=>$this->replier_name,
                    'answer_text'=>$this->answer_text,
                    'comment_text'=>$this->comment_text,
                    'unsubscribe_url'=>$unsubscribe_url,   // null for guest commenters
                    'manage_url'=>$manage_url,
                ]
            )
            ->subject($l['subject'])
            ->withSymfonyMessage(function ($message) use ($manage_url, $unsubscribe_url) {
                \App\Services\NotificationPreferenceService::add_headers($message, $manage_url, $unsubscribe_url);
            });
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
