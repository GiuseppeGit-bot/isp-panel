<?php

namespace App\Jobs;

use App\Contracts\NetworkProvisioningAdapterInterface;
use App\Models\SiteAssignment;

class TerminatePppoeUserJob extends ProvisioningNetworkJob
{
    protected function perform(NetworkProvisioningAdapterInterface $adapter, SiteAssignment $assignment): void
    {
        $adapter->terminatePppoeUser($assignment, $assignment->ipAssignment);
    }
}
