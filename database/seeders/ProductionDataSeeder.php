<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Building;
use App\Models\Apartment;
use App\Models\Lock;

class ProductionDataSeeder extends Seeder
{
    /**
     * Seed the application's database with production data.
     * 
     * Este seeder contiene los datos reales de producción:
     * - Edificios con sus credenciales de Tuya
     * - Apartamentos con sus IDs de Channex
     * - Cerraduras con sus Device IDs de Tuya
     */
    public function run(): void
    {
        // ============================================
        // EDIFICIOS
        // ============================================
        
        $hawkinsSuites = Building::create([
            'name' => 'Hawkins Suites',
            'address' => '0000119330',
            'tuya_client_id' => 'rgkg4vgr5rjcgmq7sxcg',
            'tuya_client_secret' => 'cf771c4d219b41b6b1b1852e5d8b83b2',
            'active' => true,
        ]);

        $hawkinsCosta = Building::create([
            'name' => 'Hawkins Costa',
            'address' => '0000119331',
            'tuya_client_id' => 'admin@tuya.local',
            'tuya_client_secret' => 'admin123',
            'active' => true,
        ]);

        // ============================================
        // APARTAMENTOS - HAWKINS SUITES
        // ============================================
        
        $apartments = [
            // Hawkins Suites
            [
                'building_id' => $hawkinsSuites->id,
                'number' => 'Apartamento Atico',
                'channex_id' => 'b4f1a9a1-31f6-4abf-9683-a0dff5712d8c',
                'active' => true,
            ],
            [
                'building_id' => $hawkinsSuites->id,
                'number' => 'Apartamentos 2A',
                'channex_id' => '4e6e1928-ff1a-44d1-8f0f-c8825d1945e8',
                'active' => true,
            ],
            [
                'building_id' => $hawkinsSuites->id,
                'number' => 'Apartamento en el absoluto centro 2B',
                'channex_id' => '0c58587d-990c-44c2-8144-d131fbe44b73',
                'active' => true,
            ],
            [
                'building_id' => $hawkinsSuites->id,
                'number' => 'Apartamento interior centro en Algeciras 1º A',
                'channex_id' => 'f254f04b-252b-4c4e-9795-3c1fa96c4559',
                'active' => true,
            ],
            [
                'building_id' => $hawkinsSuites->id,
                'number' => 'Apartamento de 2020 a estrenar en pleno centro1B',
                'channex_id' => '069107fc-def7-4fe2-a7d7-b7e4cb6d896d',
                'active' => true,
            ],
            [
                'building_id' => $hawkinsSuites->id,
                'number' => 'Apartamento interior en el absoluto centro BA',
                'channex_id' => '3330777a-e12a-426e-8f9a-2cf1f8ffc796',
                'active' => true,
            ],
            [
                'building_id' => $hawkinsSuites->id,
                'number' => 'Apartamento BB Centro Algeciras',
                'channex_id' => 'c2536888-bf89-490b-ab13-c0420b8588e5',
                'active' => true,
            ],
            
            // Hawkins Costa
            [
                'building_id' => $hawkinsCosta->id,
                'number' => 'Atico Algeciras centro- Hawkins Costa',
                'channex_id' => '32f8d245-3510-4334-b802-d61454de6171',
                'active' => true,
            ],
            [
                'building_id' => $hawkinsCosta->id,
                'number' => 'Habitación Algeciras centro - Hawkins Costa 3A',
                'channex_id' => '4bf29b2c-daba-4d14-a43b-d4ceb236446a',
                'active' => true,
            ],
            [
                'building_id' => $hawkinsCosta->id,
                'number' => 'Apartamento Exterior Algeciras -Hawkins Costa 3B',
                'channex_id' => '4c085fa7-6adf-4b8d-8f37-2b68d008448b',
                'active' => true,
            ],
            [
                'building_id' => $hawkinsCosta->id,
                'number' => 'Apartamento Interior Algeciras -Hawkins Costa 3C',
                'channex_id' => '4830df86-1847-4295-8ed2-f22a3b2d92ca',
                'active' => true,
            ],
            [
                'building_id' => $hawkinsCosta->id,
                'number' => 'Apartamento Exterior Algeciras -Hawkins Costa 2A',
                'channex_id' => '2654d85a-dc28-4607-bece-d9cca35dec56',
                'active' => true,
            ],
            [
                'building_id' => $hawkinsCosta->id,
                'number' => 'Apartamento Interior Algeciras -Hawkins Costa 2B',
                'channex_id' => '47a52bf8-cc8c-485d-ac6c-e54a9c5c2928',
                'active' => true,
            ],
            [
                'building_id' => $hawkinsCosta->id,
                'number' => 'Apartamento Hawkins Costa 1A',
                'channex_id' => 'd816d7cf-8ca8-4b88-b866-ff28bd024256',
                'active' => true,
            ],
            [
                'building_id' => $hawkinsCosta->id,
                'number' => 'Apartamento Interior Algeciras -Hawkins Costa 1B',
                'channex_id' => 'd6a581e0-f06d-47d1-8270-560585d7c51d',
                'active' => true,
            ],
            [
                'building_id' => $hawkinsCosta->id,
                'number' => 'Apartamento BA Costa',
                'channex_id' => '9c393934-d6a8-4bf6-ba04-690aac2ee22f',
                'active' => true,
            ],
        ];

        foreach ($apartments as $apartmentData) {
            Apartment::create($apartmentData);
        }

        // ============================================
        // CERRADURAS
        // ============================================
        
        // Encontrar el apartamento "Apartamento de 2020 a estrenar en pleno centro1B"
        $apartment1B = Apartment::where('channex_id', '069107fc-def7-4fe2-a7d7-b7e4cb6d896d')->first();
        
        Lock::create([
            'apartment_id' => $apartment1B->id,
            'building_id' => null, // Es de apartamento, no de edificio
            'device_id' => 'bfb9c80d3fa0b59b6daugi',
            'name' => '1B',
            'model' => 'standart',
            'active' => true,
        ]);

        $this->command->info('✅ Datos de producción creados correctamente:');
        $this->command->info('   - 2 Edificios (Hawkins Suites, Hawkins Costa)');
        $this->command->info('   - 16 Apartamentos');
        $this->command->info('   - 1 Cerradura (1B)');
    }
}
