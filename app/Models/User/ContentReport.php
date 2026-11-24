<?php

namespace App\Models\User;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * A report on user-generated content — docs/FUNCTIONS_DOCS/user/content_reports.md
 */
class ContentReport extends Model
{
    protected $table = 'content_reports';

    const STATUSES = ['open', 'resolved', 'dismissed'];

    protected $fillable = [
        'reporter_user_id', 'reporter_email', 'reporter_ip',
        'type', 'content_id', 'content_user_id',
        'reason', 'details',
        'status', 'action', 'handled_by', 'handled_at',
    ];

    protected $hidden = ['reporter_ip'];

    protected $casts = [
        'handled_at' => 'datetime',
    ];

    public function reporter()
    {
        return $this->belongsTo(User::class, 'reporter_user_id');
    }

    public function content_user()
    {
        return $this->belongsTo(User::class, 'content_user_id');
    }

    public function handler()
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
