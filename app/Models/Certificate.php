<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// FR-L36, AC-63: persist immutable learner-facing certificate snapshots.
class Certificate extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'module_id',
        'type',
        'milestone_key',
        'certificate_number',
        'verification_code',
        'learner_name',
        'module_title',
        'issued_at',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }
}
