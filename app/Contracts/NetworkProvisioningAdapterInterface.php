<?php

namespace App\Contracts;

use App\Models\IpAssignment;
use App\Models\SiteAssignment;

interface NetworkProvisioningAdapterInterface
{
    public function createPppoeUser(SiteAssignment $assignment, IpAssignment $ipAssignment): void;

    public function suspendPppoeUser(SiteAssignment $assignment, IpAssignment $ipAssignment): void;

    public function reactivatePppoeUser(SiteAssignment $assignment, IpAssignment $ipAssignment): void;

    public function terminatePppoeUser(SiteAssignment $assignment, IpAssignment $ipAssignment): void;
}
