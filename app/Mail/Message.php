<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class Message extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    // declared so they survive queue serialization (SerializesModels skips dynamic properties)
    public $name;
    public $surname;
    public $email;
    public $num;
    public $country;
    public $msg;
    public $from_site;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct($EmailArray)
    {
        $this->onQueue('emails');   // sent by the supervisor queue worker
        $this->name = $EmailArray['name'];
        $this->surname = $EmailArray['surname'];
        $this->email = $EmailArray['email'];
        $this->num = $EmailArray['num'];
        $this->country = $EmailArray['country'];
        $this->msg = $EmailArray['message'];
        $this->from_site = $EmailArray['from_site'];
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        $subject = 'User message from the site - '.$this->from_site;
        
        return $this
        ->markdown('emails/message')
        ->with([
            'name'=>$this->name,
            'surname'=>$this->surname,
            'email'=>$this->email,
            'num'=>$this->num,
            'country'=>$this->country,
            'msg'=>$this->msg,
            'from_site'=>$this->from_site,
        ])
        ->subject($subject);
    }
}
