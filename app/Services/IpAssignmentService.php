<?php

namespace App\Services;

use App\Models\IpAddress;
use App\Models\IpAssignment;
use App\Models\SiteAssignment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Unico punto in cui un IP viene legato o slegato da un servizio cliente:
 * l'indirizzo passa free -> assigned all'assegnazione e torna free al rilascio,
 * sempre sotto lock di riga per evitare doppie assegnazioni concorrenti.
 */
class IpAssignmentService
{
    public function assign(SiteAssignment $assignment, string $connectionType, ?int $ipAddressId = null): IpAssignment
    {
        return DB::transaction(function () use ($assignment, $connectionType, $ipAddressId): IpAssignment {
            $assignment = SiteAssignment::query()->lockForUpdate()->findOrFail($assignment->id);

            $hasActiveIp = $assignment->ip_assignment_id !== null
                && IpAssignment::query()->whereKey($assignment->ip_assignment_id)->where('status', '!=', 'released')->exists();
            if ($hasActiveIp) {
                throw ValidationException::withMessages(['ip_address_id' => 'Il servizio ha già un\'assegnazione IP attiva.']);
            }

            $address = null;
            if ($ipAddressId !== null) {
                $address = IpAddress::query()->lockForUpdate()->findOrFail($ipAddressId);
                $inUse = IpAssignment::query()->where('ip_address_id', $address->id)->where('status', '!=', 'released')->exists();
                if ($address->status !== 'free' || $inUse) {
                    throw ValidationException::withMessages(['ip_address_id' => "L'indirizzo {$address->address} non è disponibile."]);
                }
            }

            $ipAssignment = IpAssignment::create([
                'customer_site_id' => $assignment->customer_site_id,
                'site_assignment_id' => $assignment->id,
                'ip_address_id' => $address?->id,
                'connection_type' => $connectionType,
                'status' => 'active',
                'assigned_at' => now(),
            ]);

            $address?->update(['status' => 'assigned']);
            $assignment->update(['ip_assignment_id' => $ipAssignment->id]);

            return $ipAssignment;
        });
    }

    public function release(IpAssignment $ipAssignment): IpAssignment
    {
        return DB::transaction(function () use ($ipAssignment): IpAssignment {
            $ipAssignment = IpAssignment::query()->lockForUpdate()->findOrFail($ipAssignment->id);
            if ($ipAssignment->status === 'released') {
                return $ipAssignment;
            }

            $ipAssignment->update(['status' => 'released', 'released_at' => now()]);

            if ($ipAssignment->ip_address_id !== null) {
                IpAddress::query()->lockForUpdate()->whereKey($ipAssignment->ip_address_id)
                    ->where('status', 'assigned')->update(['status' => 'free']);
            }

            return $ipAssignment;
        });
    }

    /**
     * Rilascia tutti gli IP ancora attivi di un servizio (cessazione).
     */
    public function releaseForService(SiteAssignment $assignment): void
    {
        IpAssignment::query()
            ->where('site_assignment_id', $assignment->id)
            ->where('status', '!=', 'released')
            ->get()
            ->each(fn (IpAssignment $ipAssignment) => $this->release($ipAssignment));
    }
}
