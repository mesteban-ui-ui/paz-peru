<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActaItem extends Model
{
    protected $fillable = [
        'acta_id',
        'orden',
        'producto',
        'um',
        'cantidad',
    ];

    protected $casts = [
        'cantidad' => 'decimal:2',
    ];

    public function acta(): BelongsTo
    {
        return $this->belongsTo(Acta::class);
    }
}
