<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use App\Models\Client;
use App\Models\Room;
use App\Models\GstRate;
use App\Models\Account;
use App\Models\ExpenseCategory;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Admin User
        User::create([
            'name' => 'Admin User',
            'email' => 'admin@dlhr.com',
            'password' => bcrypt('password'),
        ]);

        // GST Rates
        GstRate::create(['name' => 'Zero', 'rate_percentage' => 0.00]);
        GstRate::create(['name' => 'Standard 12%', 'rate_percentage' => 12.00]);
        GstRate::create(['name' => 'Standard 18%', 'rate_percentage' => 18.00]);

        // Accounts
        Account::create(['name' => 'Cash', 'type' => 'payment_method']);
        Account::create(['name' => 'HDFC Bank', 'type' => 'payment_method']);

        // Rooms
        Room::create(['room_number' => '101', 'room_type' => 'Deluxe', 'base_rate' => 2500, 'status' => 'available']);
        Room::create(['room_number' => '102', 'room_type' => 'Deluxe', 'base_rate' => 2500, 'status' => 'available']);
        Room::create(['room_number' => '201', 'room_type' => 'Suite', 'base_rate' => 4500, 'status' => 'available']);

        // Clients
        Client::create([
            'name' => 'John Doe',
            'phone' => '9876543210',
            'email' => 'john@example.com',
            'address' => '123 Main St, City'
        ]);

        // Expense Categories
        ExpenseCategory::create(['name' => 'Maintenance', 'is_operational' => true]);
        ExpenseCategory::create(['name' => 'Groceries', 'is_operational' => true]);
        ExpenseCategory::create(['name' => 'Salary', 'is_operational' => true]);
        ExpenseCategory::create(['name' => 'Owner Drawings', 'is_operational' => false]);
    }
}
