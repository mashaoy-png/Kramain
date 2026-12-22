<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Level extends Model
{
    protected $fillable = [
        'level_number',
        'slug',
        'name',
        'description',
        'xp_reward',
        'passing_score',
    ];

    protected function casts(): array
    {
        return [
            'level_number' => 'integer',
            'xp_reward' => 'integer',
            'passing_score' => 'integer',
        ];
    }

    public function badge(): HasOne
    {
        return $this->hasOne(Badge::class);
    }

    public function materials(): HasMany
    {
        return $this->hasMany(Material::class)->orderBy('sort_order');
    }

    public function quizzes(): HasMany
    {
        return $this->hasMany(Quiz::class)->orderBy('id');
    }

    public function userProgress(): HasMany
    {
        return $this->hasMany(UserProgress::class);
    }
}
