<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Machine extends Model
{
    use HasFactory;

    protected $fillable = [
        'customer_id',
        'machine_id',
        'hostname',
        'assigned_user',
        'assigned_user_is_manual',
        'os',
        'platform',
        'status',
        'enabled',
        'last_seen_at',
        'last_heartbeat_at',
        'last_report_at',
        'registered_at',
        'revoked_at',
        'last_ip',
        'license_valid',
        'is_online',
        'metadata',
        'configuration',
        'full_check_requested_at',
        'full_check_period_from',
        'full_check_period_to',
        'last_full_check_at',
        'last_security_scan_at',
        'last_security_scan_result',
    ];

    protected $casts = [
        'last_seen_at' => 'datetime',
        'last_heartbeat_at' => 'datetime',
        'last_report_at' => 'datetime',
        'registered_at' => 'datetime',
        'revoked_at' => 'datetime',
        'last_security_scan_at' => 'datetime',
        'license_valid' => 'boolean',
        'is_online' => 'boolean',
        'enabled' => 'boolean',
        'assigned_user_is_manual' => 'boolean',
        'metadata' => 'array',
        'configuration' => 'array',
        'full_check_requested_at' => 'datetime',
        'full_check_period_from' => 'date',
        'full_check_period_to' => 'date',
        'last_full_check_at' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(MachineReport::class);
    }

    public function issueApiToken(): string
    {
        $plainTextToken = 'wfa_'.Str::random(64);

        $this->forceFill([
            'api_token_hash' => hash('sha256', $plainTextToken),
            'revoked_at' => null,
        ])->save();

        return $plainTextToken;
    }

    public function isAgentUsable(): bool
    {
        return $this->enabled
            && $this->revoked_at === null
            && filled($this->api_token_hash)
            && $this->customer->hasActiveAgentLicense();
    }

    /**
     * Valore di riserva se il cliente non ne ha uno proprio (non dovrebbe
     * succedere, la colonna ha un default a livello di database, ma un
     * cliente creato prima di questa migrazione o senza customer caricato
     * non deve mai far esplodere questo calcolo).
     */
    private const DEFAULT_FULL_CHECK_INTERVAL_HOURS = 3;

    /**
     * Ogni quante ore gira da sola la scansione completa (giro su tutto il
     * dominio: AD, WinRM su ogni PC, Zabbix) - configurabile per cliente
     * (Customer::data_collection_interval_hours, richiesto esplicitamente:
     * "il tecnico ha sempre il potere di decidere"), invece di un valore
     * fisso uguale per tutti. Più fotografie durante il mese per calcolare
     * medie sensate, non solo l'ultima lettura.
     *
     * L'agente lo controlla ad ogni ciclo leggero (ogni minuto): se true,
     * lancia la scansione pesante invece del solo controllo di attività/
     * inattività locale. True anche subito quando un tecnico chiede "manda
     * ora i dati" dal gestionale, senza aspettare l'intervallo configurato.
     */
    public function shouldRunFullCheck(): bool
    {
        if ($this->full_check_requested_at !== null) {
            return true;
        }

        $intervalHours = $this->customer?->data_collection_interval_hours ?? self::DEFAULT_FULL_CHECK_INTERVAL_HOURS;

        return $this->last_full_check_at === null
            || $this->last_full_check_at->diffInHours(now()) >= $intervalHours;
    }

    /**
     * Chiamato da un tecnico dal gestionale ("manda ora i dati"): al
     * prossimo controllo leggero (entro un minuto) l'agente vede il
     * flag e lancia subito la scansione completa.
     *
     * $from/$to: intervallo di date scelto dal tecnico (es. "dal 1 al 15
     * settembre"), richiesto esplicitamente invece del solo "dal primo del
     * mese corrente ad ora" di default - null su entrambi mantiene il
     * comportamento invariato.
     */
    public function requestFullCheck(?CarbonInterface $from = null, ?CarbonInterface $to = null): void
    {
        $this->update([
            'full_check_requested_at' => now(),
            'full_check_period_from' => $from,
            'full_check_period_to' => $to,
        ]);
    }

    /**
     * Chiamato quando arriva davvero una scansione completa (non il
     * controllo leggero) da questa macchina - toglie la richiesta
     * pendente e registra il mese, così shouldRunFullCheck() torna a
     * false fino al mese prossimo (o alla prossima richiesta esplicita).
     */
    public function markFullCheckCompleted(?CarbonInterface $completedAt = null): void
    {
        $completedAt ??= now();
        // Non deve mai tornare indietro nel tempo: i report arretrati dal
        // relay possono arrivare fuori ordine cronologico (l'ordine è quello
        // di caricamento sul relay, non quello di generazione), quindi un
        // report più vecchio processato dopo uno più recente non deve
        // "resettare" last_full_check_at a una data precedente.
        if ($this->last_full_check_at !== null && $completedAt->lt($this->last_full_check_at)) {
            $completedAt = $this->last_full_check_at;
        }

        $this->update([
            'full_check_requested_at' => null,
            'full_check_period_from' => null,
            'full_check_period_to' => null,
            'last_full_check_at' => $completedAt,
        ]);
    }

    /**
     * Suggerisce chi usa questo PC dall'utente loggato rilevato
     * dall'agente (remote_metrics.LoggedOnUser) - MAI se il tecnico ha già
     * scritto un nome a mano (assigned_user_is_manual): un PC condiviso
     * tra più persone o con un nome scritto apposta non deve tornare a
     * scriversi da solo al giro successivo dell'agente.
     */
    public function suggestAssignedUser(?string $loggedOnUser): void
    {
        if ($this->assigned_user_is_manual || blank($loggedOnUser)) {
            return;
        }

        if ($this->assigned_user === $loggedOnUser) {
            return;
        }

        $this->update(['assigned_user' => $loggedOnUser]);
    }

    /**
     * Il tecnico scrive/corregge il nome a mano - da quel momento
     * suggestAssignedUser() non lo tocca più (assigned_user_is_manual).
     */
    public function assignUserManually(?string $name): void
    {
        $this->update([
            'assigned_user' => filled($name) ? $name : null,
            'assigned_user_is_manual' => filled($name),
        ]);
    }
}
