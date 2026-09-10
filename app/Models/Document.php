<?php

namespace App\Models;

use Database\Factories\DocumentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Document extends Model
{
    /** @use HasFactory<DocumentFactory> */
    use HasFactory;

    protected $fillable = ['customer_id', 'title', 'type', 'path'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function interventionReport(): HasOne
    {
        return $this->hasOne(InterventionReport::class);
    }
}
