<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TechnicianMobileAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_technician_can_get_a_mobile_access_token(): void
    {
        $technician = User::factory()->create(['password' => 'password']);
        $technician->givePermissionTo('work_orders.view');

        $this->postJson('/api/technician/auth/login', [
            'email' => $technician->email,
            'password' => 'password',
            'device_name' => 'Android aziendale',
        ])->assertOk()->assertJsonStructure(['token', 'user' => ['id', 'name']]);
    }
}
