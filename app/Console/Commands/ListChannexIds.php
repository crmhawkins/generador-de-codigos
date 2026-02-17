<?php

namespace App\Console\Commands;

use App\Models\Apartment;
use Illuminate\Console\Command;

class ListChannexIds extends Command
{
    protected $signature = 'apartments:list-channex';
    protected $description = 'Lista todos los apartamentos y sus channex_id';

    public function handle()
    {
        $this->info('=== LISTADO DE APARTAMENTOS Y SUS CHANNEX_ID ===');
        $this->newLine();

        $apartments = Apartment::with('building')->get();

        if ($apartments->isEmpty()) {
            $this->warn('No hay apartamentos en la base de datos.');
            return 0;
        }

        $headers = ['ID', 'NOMBRE', 'EDIFICIO', 'CHANNEX_ID'];
        $rows = [];

        foreach ($apartments as $apartment) {
            $rows[] = [
                $apartment->id,
                $apartment->number,
                $apartment->building->name ?? 'N/A',
                $apartment->channex_id ?? '(NULL)',
            ];
        }

        $this->table($headers, $rows);

        $this->newLine();
        $this->info('=== RESUMEN ===');
        $this->line('Total apartamentos: ' . $apartments->count());
        $this->line('Apartamentos con channex_id: ' . $apartments->whereNotNull('channex_id')->count());
        $this->line('Apartamentos sin channex_id: ' . $apartments->whereNull('channex_id')->count());

        $this->newLine();
        $this->info('=== BUSCANDO ID ESPECÍFICO ===');
        $searchId = "4cc6d740-0892-4156-9853-1142e06154ca";
        $found = Apartment::where('channex_id', $searchId)->first();

        if ($found) {
            $this->info('✅ ENCONTRADO:');
            $this->line("   ID: {$found->id}");
            $this->line("   Nombre: {$found->number}");
            $this->line("   Edificio: " . ($found->building->name ?? 'N/A'));
            $this->line("   channex_id: {$found->channex_id}");
        } else {
            $this->error("❌ NO ENCONTRADO el channex_id: {$searchId}");
            $this->newLine();
            $this->line('Buscando por nombre "Suite 1A":');
            
            $byName = Apartment::where('number', 'LIKE', '%Suite 1A%')
                ->orWhere('number', 'LIKE', '%1A%')
                ->get();
            
            if ($byName->isNotEmpty()) {
                foreach ($byName as $apt) {
                    $this->line("   - ID: {$apt->id}, Nombre: {$apt->number}, channex_id: " . ($apt->channex_id ?? 'NULL'));
                }
            } else {
                $this->warn('   No se encontró ningún apartamento con "Suite 1A" o "1A"');
            }
        }

        return 0;
    }
}
