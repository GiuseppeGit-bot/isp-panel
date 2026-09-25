<?php

namespace App\Jobs;

use App\Contracts\NetworkProvisioningAdapterInterface;
use App\Models\SiteAssignment;

class ReactivatePppoeUserJob extends ProvisioningNetworkJob
{
    protected function perform(NetworkProvisioningAdapterInterface $adapter, SiteAssignment $assignment): void
    {
        $adapter->reactivatePppoeUser($assignment, $assignment->ipAssignment);
    }
}
