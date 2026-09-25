<?php

namespace App\Services;

use App\Jobs\SyncZabbixAlertsJob;
use App\Models\IpAddress;
use App\Models\IpSubnet;
use App\Models\SystemAlert;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Fotografia d'insieme per il NOC. Legge solo dati locali (allarmi, IPAM) e la
 * cache ticket: la dashboard non dipende mai dalla raggiungibilità delle API.
 */
class NocSnapshotService
{
    /** Un ticket aperto e non aggiornato da oltre queste ore è considerato "insoluto". */
    public const STALE_TICKET_HOURS = 48;

    public const ZABBIX_SYNC_MAX_AGE_MINUTES = 10;

    public const IPAM_WARNING_PERCENT = 80;

    public const IPAM_CRITICAL_PERCENT = 95;

    private const CLOSED_STATES = ['closed', 'merged', 'removed'];

    public function __construct(private readonly ZammadApiService $zammad, private readonly ZammadTicketCache $ticketCache) {}

    /**
     * @return array{alerts: array<string, mixed>, tickets: array<string, mixed>, ipam: array<string, mixed>}
     */
    public function snapshot(): array
    {
        return ['alerts' => $this->alerts(), 'tickets' => $this->tickets(), 'ipam' => $this->ipam()];
    }

    /**
     * @return array{critical: int, warning: int, info: int, total: int, last_sync: array{at: ?CarbonImmutable, failed_sites: int, stale: bool}, recent: Collection<int, SystemAlert>}
     */
    public function alerts(): array
    {
        $counts = SystemAlert::query()->where('status', 'open')->selectRaw('severity, count(*) as total')->groupBy('severity')->pluck('total', 'severity');

        return [
            'critical' => (int) ($counts['critical'] ?? 0),
            'warning' => (int) ($counts['warning'] ?? 0),
            'info' => (int) ($counts['info'] ?? 0),
            'total' => (int) $counts->sum(),
            'last_sync' => $this->lastZabbixSync(),
            'recent' => SystemAlert::query()->where('status', 'open')->whereIn('severity', ['critical', 'warning'])
                ->with('customer:id,name')->latest('detected_at')->limit(8)->get(),
        ];
    }

    /**
     * Ultima sincronizzazione Zabbix; "stale" se il job non gira da troppo tempo.
     *
     * @return array{at: ?CarbonImmutable, failed_sites: int, stale: bool}
     */
    private function lastZabbixSync(): array
    {
        $last = Cache::get(SyncZabbixAlertsJob::LAST_SYNC_CACHE_KEY);
        $at = $last !== null ? CarbonImmutable::parse($last['at']) : null;

        return [
            'at' => $at,
            'failed_sites' => (int) ($last['failed_sites'] ?? 0),
            'stale' => $at === null || $at->lt(now()->subMinutes(self::ZABBIX_SYNC_MAX_AGE_MINUTES)),
        ];
    }

    /**
     * @return array{configured: bool, available: bool, stale: bool, fetched_at: ?CarbonImmutable, open: int, unresolved: int, by_priority: array<string, int>}
     */
    public function tickets(): array
    {
        $empty = ['configured' => $this->zammad->isConfigured(), 'available' => false, 'stale' => false, 'fetched_at' => null, 'open' => 0, 'unresolved' => 0, 'by_priority' => []];
        if (! $empty['configured']) {
            return $empty;
        }

        $tickets = $this->ticketCache->tickets();
        $metadata = $this->ticketCache->metadata();
        if (! $tickets->isAvailable) {
            return $empty;
        }

        $closedStateIds = collect($metadata->data['states'] ?? [])
            ->filter(fn (array $state) => in_array(mb_strtolower((string) ($state['name'] ?? '')), self::CLOSED_STATES, true))
            ->pluck('id')->all();
        $priorities = collect($metadata->data['priorities'] ?? [])->pluck('name', 'id');

        $open = collect($tickets->data)->reject(fn (array $ticket) => in_array($ticket['state_id'] ?? null, $closedStateIds, true));
        $threshold = now()->subHours(self::STALE_TICKET_HOURS);

        return [
            ...$empty,
            'available' => true,
            'stale' => $tickets->isStale,
            'fetched_at' => $tickets->fetchedAt,
            'open' => $open->count(),
            'unresolved' => $open->filter(fn (array $ticket) => isset($ticket['updated_at']) && Carbon::parse($ticket['updated_at'])->lt($threshold))->count(),
            'by_priority' => $open->countBy(fn (array $ticket) => (string) ($priorities[$ticket['priority_id'] ?? null] ?? 'n/d'))->all(),
        ];
    }

    /**
     * Uso per subnet: assegnati + riservati sul totale degli indirizzi censiti.
     *
     * @return array{pools: Collection<int, array<string, mixed>>, totals: array<string, int>}
     */
    public function ipam(): array
    {
        $counts = IpAddress::query()->selectRaw('ip_subnet_id, status, count(*) as total')->groupBy('ip_subnet_id', 'status')->get()
            ->groupBy('ip_subnet_id');

        $pools = IpSubnet::query()->with(['kit:id,code', 'networkAccessServer:id,name'])->orderBy('cidr')->get()->map(function (IpSubnet $subnet) use ($counts): array {
            $byStatus = ($counts[$subnet->id] ?? collect())->pluck('total', 'status');
            $assigned = (int) ($byStatus['assigned'] ?? 0);
            $reserved = (int) ($byStatus['reserved'] ?? 0);
            $free = (int) ($byStatus['free'] ?? 0);
            $total = $assigned + $reserved + $free;
            $percent = $total > 0 ? (int) round((($assigned + $reserved) / $total) * 100) : 0;

            return [
                'cidr' => $subnet->cidr,
                'pool' => $subnet->networkAccessServer?->name ?? $subnet->kit?->code ?? 'Generale',
                'assigned' => $assigned, 'reserved' => $reserved, 'free' => $free, 'total' => $total, 'percent' => $percent,
                'level' => $percent >= self::IPAM_CRITICAL_PERCENT ? 'critical' : ($percent >= self::IPAM_WARNING_PERCENT ? 'warning' : 'ok'),
            ];
        });

        return [
            'pools' => $pools,
            'totals' => ['assigned' => (int) $pools->sum('assigned'), 'reserved' => (int) $pools->sum('reserved'), 'free' => (int) $pools->sum('free'), 'total' => (int) $pools->sum('total')],
        ];
    }
}
