<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserProfile extends Model
{
    protected $fillable = [
        'user_id',
        'age',
        'gender',
        'weight',
        'height',
        'blood_type',
        'medical_history',
        'current_medications',
        'allergies',
        'family_diabetes_history',
        'last_detection_result',
        'risk_level',
        'risk_factors',
        'last_detection_date',
    ];

    protected function casts(): array
    {
        return [
            'medical_history' => 'array',
            'current_medications' => 'array',
            'allergies' => 'array',
            'last_detection_date' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
