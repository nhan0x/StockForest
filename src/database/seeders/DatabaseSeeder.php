<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        User::query()->firstOrCreate(
            ['email' => 'admin@stockforest.local'],
            [
                'name' => 'Admin StockForest',
                'password' => bcrypt('password'),
            ]
        );

        $this->call([
            CatalogDemoSeeder::class,
        ]);
    }
}
