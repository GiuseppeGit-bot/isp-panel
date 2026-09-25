<?php

namespace App\Providers;

use App\Contracts\NetworkProvisioningAdapterInterface;
use App\Services\NetworkProvisioning\NullNetworkProvisioningAdapter;
use Illuminate\Support\ServiceProvider;

class NetworkProvisioningServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->app->bind(NetworkProvisioningAdapterInterface::class, function (): NetworkProvisioningAdapterInterface {
            return new NullNetworkProvisioningAdapter;
        });
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        //
    }
}
