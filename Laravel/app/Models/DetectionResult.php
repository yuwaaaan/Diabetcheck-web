<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DetectionResult extends Model
{
    protected $fillable = [
        'user_id',
        'class_name',
        'confidence',
        'image_path',
        'risk_level',
        'all_probabilities',
        'recommendations',
        'ai_explanation',
        'ai_provider',
        'detected_at',
    ];

    protected function casts(): array
    {
        return [
            'all_probabilities' => 'array',
            'recommendations' => 'array',
            'detected_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
