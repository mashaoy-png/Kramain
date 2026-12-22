<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Material extends Model
{
    protected $fillable = [
        'level_id',
        'type',
        'sort_order',
        'title',
        'content',
        'scenario',
        'meta',
        'validation_status',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'meta' => 'array',
        ];
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(Level::class);
    }
}
