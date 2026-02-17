<?php

require __DIR__ . '/vendor/autoload.php';

$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\Apartment;

echo "=== LISTADO DE APARTAMENTOS Y SUS CHANNEX_ID ===\n\n";

$apartments = Apartment::with('building')->get();

if ($apartments->isEmpty()) {
    echo "No hay apartamentos en la base de datos.\n";
    exit;
}

echo sprintf("%-5s | %-50s | %-30s | %-40s\n", "ID", "NOMBRE", "EDIFICIO", "CHANNEX_ID");
echo str_repeat("-", 130) . "\n";

foreach ($apartments as $apartment) {
    $channexId = $apartment->channex_id ?? '(NULL)';
    $buildingName = $apartment->building->name ?? 'N/A';
    
    echo sprintf(
        "%-5s | %-50s | %-30s | %-40s\n",
        $apartment->id,
        substr($apartment->number, 0, 50),
        substr($buildingName, 0, 30),
        substr($channexId, 0, 40)
    );
}

echo "\n\n=== RESUMEN ===\n";
echo "Total apartamentos: " . $apartments->count() . "\n";
echo "Apartamentos con channex_id: " . $apartments->whereNotNull('channex_id')->count() . "\n";
echo "Apartamentos sin channex_id: " . $apartments->whereNull('channex_id')->count() . "\n";

echo "\n=== BUSCANDO EL ID ESPECÍFICO ===\n";
$searchId = "4cc6d740-0892-4156-9853-1142e06154ca";
$found = Apartment::where('channex_id', $searchId)->first();

if ($found) {
    echo "✅ ENCONTRADO:\n";
    echo "   ID: {$found->id}\n";
    echo "   Nombre: {$found->number}\n";
    echo "   Edificio: " . ($found->building->name ?? 'N/A') . "\n";
    echo "   channex_id: {$found->channex_id}\n";
} else {
    echo "❌ NO ENCONTRADO el channex_id: {$searchId}\n";
    echo "\nBuscando por nombre 'Suite 1A':\n";
    $byName = Apartment::where('number', 'LIKE', '%Suite 1A%')
        ->orWhere('number', 'LIKE', '%1A%')
        ->get();
    
    if ($byName->isNotEmpty()) {
        foreach ($byName as $apt) {
            echo "   - ID: {$apt->id}, Nombre: {$apt->number}, channex_id: " . ($apt->channex_id ?? 'NULL') . "\n";
        }
    } else {
        echo "   No se encontró ningún apartamento con 'Suite 1A' o '1A'\n";
    }
}
