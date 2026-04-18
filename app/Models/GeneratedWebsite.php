<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class GeneratedWebsite extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'business_name',
        'business_type',
        'description',
        'website_title',
        'tagline',
        'about_section',
        'services_list',
        'status',
    ];

    protected $casts = [
        'services_list' => 'array',
    ];

    // ─── Relationships ───────────────────────────────────────────────────────

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function aiGenerationLogs()
    {
        return $this->hasMany(AiGenerationLog::class);
    }
}
