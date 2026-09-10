<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un giorno di scansione Safety Scanner per una macchina - una riga per
 * (macchina, giorno), aggiornata se la macchina scansiona più volte lo
 * stesso giorno. Serve a costruire il calendario "Safety Scanner"
 * (SecurityScanDailySummaryBuilder), separato da Machine::
 * last_security_scan_at/last_security_scan_result (che restano solo
 * l'ULTIMO esito, senza storico).
 */
class MachineSecurityScanDay extends Model
{
    protected $fillable = ['machine_id', 'customer_id', 'scan_date', 'scanned_at', 'result'];

    protected function casts(): array
    {
        return [
            'scan_date' => 'date',
            'scanned_at' => 'datetime',
        ];
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
