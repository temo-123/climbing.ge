<?php

namespace App\Models\Guide;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Article_comment_answer extends Model
{
    use HasFactory;

    // comment_id = top-level comment, answer_id = the reply (both article_comments.id)
    // replied_to_id = the comment actually answered when that was a reply (NULL = comment_id)
    protected $fillable = ['comment_id', 'answer_id', 'replied_to_id'];
}
