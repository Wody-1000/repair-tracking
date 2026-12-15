<?php

namespace Tests\Feature;

use App\Models\Part;
use App\Models\Ticket;
use App\Models\User;

// Loads the normal seed data and gives short ways to get the records the tests need
trait CreatesShopData
{
    protected function user(string $role): User
    {
        return User::where('role', $role)->firstOrFail();
    }

    protected function part(string $sku): Part
    {
        return Part::where('sku', $sku)->firstOrFail();
    }

    protected function openTicket(): Ticket
    {
        return Ticket::where('problem_description', 'Overheating')->firstOrFail();
    }

    protected function ticketData(array $changes = []): array
    {
        return $changes + [
            'customer_name' => 'Test Customer', 'customer_phone' => '0917-000-1234',
            'device_type' => 'Laptop', 'brand' => 'Acer', 'problem_description' => 'Will not boot',
        ];
    }
}
