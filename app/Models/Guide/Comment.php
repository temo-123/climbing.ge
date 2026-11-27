<?php

namespace App\Models\Guide;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notifiable;

use App\Models\User;

class Comment extends Model
{
  use Notifiable;

    public $table = 'article_comments';

    // GuestDataLinkingService::linkComments() uses update(['published' => 1]) — without
    // $fillable that was silently discarded. Request input goes through CommentService's whitelist.
    protected $fillable = ['name', 'surname', 'email', 'text', 'article_id', 'published'];

    // protected $fillable = [
    //     'id',
    //     'name',
    //     'surname',
    //     'email',
    //     'text',

    //     // 'user_id',
    //     'article_id',

    //     'comment_deleted_reason'
    // ];

    public function article()
    {
      return $this->hasOne(Article::class, 'id', 'article_id');
    }

    public function user()
    {
      return $this->belongsToMany(User::class, 'article_comment_user', 'comment_id', 'user_id');
    }

    public function answers()
    {
      return $this->belongsToMany(Comment::class, 'article_comment_answers', 'comment_id', 'answer_id');
    }
}
