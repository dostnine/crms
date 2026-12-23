<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CommentReview extends Model
{
    protected $fillable = [
        'customer_comment_id',
        'user_id',
        'user_name',
        'old_type',
        'old_is_complaint',
        'new_type',
    ];

    protected $casts = ['old_is_complaint' => 'boolean'];
}
