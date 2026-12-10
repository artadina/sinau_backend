<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        // FR-A06
        'business_name',
        'password',
        'role',
        'is_temp_password',
        'consent_given',
        'consent_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_temp_password' => 'boolean',
            'consent_given' => 'boolean',
            'consent_at' => 'datetime',
        ];
    }

    // FR-SA03, FR-SA05: keep authored content connected after soft deletion.
    public function forumPosts(): HasMany
    {
        return $this->hasMany(ForumPost::class);
    }

    // FR-L36, AC-63: certificates belong only to their issued Learner.
    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class);
    }

    // FR-SA05: label soft-deleted authors without exposing their anonymized identity.
    public function getDisplayNameAttribute(): string
    {
        return $this->trashed() ? "{$this->name} (akun dihapus)" : $this->name;
    }
}
