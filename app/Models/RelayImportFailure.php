<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Traccia i tentativi falliti di importare un report dal relay (vedi
 * PullRelayReports::handleImportFailure()) - senza questo, un report
 * permanentemente non importabile (macchina cancellata, payload corrotto,
 * cliente non corrispondente) veniva ritentato all'infinito ad ogni giro,
 * restando per sempre in testa alla coda del relay (ORDER BY created_at
 * ASC) e rischiando di bloccare l'arrivo di tutti i report più recenti
 * dietro di lui.
 */
class RelayImportFailure extends Model
{
    protected $fillable = [
        'relay_uuid', 'machine_id', 'attempts', 'last_error',
        'quarantined_payload_path', 'quarantined_at',
    ];

    protected function casts(): array
    {
        return [
            'quarantined_at' => 'datetime',
        ];
    }
}
