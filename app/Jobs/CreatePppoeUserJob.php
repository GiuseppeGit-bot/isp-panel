<?php

namespace App\Jobs;

use App\Contracts\NetworkProvisioningAdapterInterface;
use App\Models\SiteAssignment;
use App\Services\ProvisioningLifecycleService;

class CreatePppoeUserJob extends ProvisioningNetworkJob
{
    protected function perform(NetworkProvisioningAdapterInterface $adapter, SiteAssignment $assignment): void
    {
        $adapter->createPppoeUser($assignment, $assignment->ipAssignment);
    }

    protected function afterSuccessfulProvisioning(ProvisioningLifecycleService $lifecycle, SiteAssignment $assignment): void
    {
        $lifecycle->transition($assignment, 'active', null, 'Provisioning PPPoE completato.');
    }
}
