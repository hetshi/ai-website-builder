<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AiGenerationLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'generated_website_id',
        'prompt',
        'raw_response',
        'model_used',
        'generation_date',
        'status',
        'error_message',
    ];

    protected $casts = [
        'generation_date' => 'date',
    ];

    // ─── Relationships ───────────────────────────────────────────────────────

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function generatedWebsite()
    {
        return $this->belongsTo(GeneratedWebsite::class);
    }
}
