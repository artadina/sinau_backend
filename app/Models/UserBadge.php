<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// FR-L27, AB-10: one personal badge per Learner and module.
class UserBadge extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'module_id',
        'earned_at',
    ];

    protected function casts(): array
    {
        return ['earned_at' => 'datetime'];
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
