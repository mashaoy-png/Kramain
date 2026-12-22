<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Quiz extends Model
{
    protected $fillable = [
        'level_id',
        'question_code',
        'question_type',
        'context_situation',
        'question_text',
        'xp_reward',
        'correct_answers',
        'feedback_explanation',
        'distractor_meta',
        'validation_status',
    ];

    protected function casts(): array
    {
        return [
            'xp_reward' => 'integer',
            'correct_answers' => 'array',
            'distractor_meta' => 'array',
        ];
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(Level::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(QuizOption::class)->orderBy('sort_order');
    }
}
