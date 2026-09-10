<?php

namespace App\Models;

use Database\Factories\CustomerReportTemplateFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerReportTemplate extends Model
{
    /** @use HasFactory<CustomerReportTemplateFactory> */
    use HasFactory;

    protected $fillable = ['customer_id', 'name', 'content', 'html', 'settings'];

    protected function casts(): array
    {
        return ['content' => 'array', 'settings' => 'array'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
