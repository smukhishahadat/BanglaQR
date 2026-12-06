<?php

namespace Tests\Concerns;

use App\Models\Merchant;
use App\Models\User;

trait MakesMerchants
{
    protected function makeUser(string $role, ?string $email = null): User
    {
        return User::create([
            'name' => ucfirst($role).' Test',
            'email' => $email ?? $role.'-'.uniqid().'@example.test',
            'phone' => '01700000000',
            'password' => 'password',
            'role' => $role,
        ]);
    }

    protected function makeMerchant(string $status = Merchant::APPROVED, float $mdr = 2.0): Merchant
    {
        return $this->makeUser(User::CUSTOMER)->merchant()->create([
            'business_name' => 'Test Mart', 'mcc' => '5411', 'business_type' => 'Grocery',
            'city' => 'Dhaka', 'status' => $status, 'mdr_percent' => $mdr,
        ]);
    }
}
