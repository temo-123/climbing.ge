<?php

namespace App\Models\User;

use Illuminate\Database\Eloquent\Model;

/**
 * user_id blocked blocked_user_id — docs/FUNCTIONS_DOCS/user/user_blocks.md
 */
class UserBlock extends Model
{
    protected $table = 'user_blocks';

    protected $fillable = ['user_id', 'blocked_user_id'];
}
