<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password'          => 'hashed',
    ];

    // ─── Relationships ───────────────────────────────────────────────────────

    public function generatedWebsites()
    {
        return $this->hasMany(GeneratedWebsite::class);
    }

    public function aiGenerationLogs()
    {
        return $this->hasMany(AiGenerationLog::class);
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────

    /**
     * Count how many AI generations this user has made today.
     */
    public function todayGenerationCount(): int
    {
        return $this->aiGenerationLogs()
            ->where('generation_date', today()->toDateString())
            ->where('status', 'success')
            ->count();
    }
}
