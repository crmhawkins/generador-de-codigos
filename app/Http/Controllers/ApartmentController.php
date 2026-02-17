<?php

namespace App\Http\Controllers;

use App\Models\Apartment;
use App\Models\Building;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ApartmentController extends Controller
{
    public function index()
    {
        $apartments = Apartment::with('building')->get();
        return view('apartments.index', compact('apartments'));
    }

    public function create()
    {
        $buildings = Building::where('active', true)->get();
        return view('apartments.create', compact('buildings'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'building_id' => 'required|exists:buildings,id',
            'number' => 'required|string|max:255',
            'floor' => 'nullable|string|max:255',
        ]);

        Apartment::create($validated);

        return redirect()->route('apartments.index')
            ->with('success', 'Apartamento creado correctamente');
    }

    public function edit(Apartment $apartment)
    {
        $buildings = Building::where('active', true)->get();
        return view('apartments.edit', compact('apartment', 'buildings'));
    }

    public function update(Request $request, Apartment $apartment)
    {
        $validated = $request->validate([
            'building_id' => 'required|exists:buildings,id',
            'number' => 'required|string|max:255',
            'floor' => 'nullable|string|max:255',
            'active' => 'boolean',
        ]);

        $apartment->update($validated);

        return redirect()->route('apartments.index')
            ->with('success', 'Apartamento actualizado correctamente');
    }

    public function destroy(Apartment $apartment)
    {
        $apartment->delete();
        return redirect()->route('apartments.index')
            ->with('success', 'Apartamento eliminado correctamente');
    }

    public function syncFromCrm()
    {
        $baseUrl = rtrim(config('crm.base_url'), '/');
        $token = config('crm.token');

        try {
            $request = Http::timeout(30);

            if (!empty($token)) {
                $request = $request->withToken($token);
            }

            $url = $baseUrl . '/api/apartamentos';
            
            Log::info('Sincronizando apartamentos desde CRM', [
                'url' => $url,
                'base_url' => $baseUrl,
            ]);

            $response = $request->get($url);

            if (!$response->ok()) {
                Log::error('Error al llamar a la API de apartamentos', [
                    'url' => $url,
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
                return redirect()->route('apartments.index')
                    ->with('error', 'No se pudo contactar con la API de apartamentos (código ' . $response->status() . ').');
            }

            $payload = $response->json();
            $items = $payload['data'] ?? [];
            
            Log::info('Respuesta recibida de la API de apartamentos', [
                'total_items' => count($items),
                'primeros_3_items' => array_slice($items, 0, 3), // Log de los primeros 3 para ver estructura
            ]);

            $created = 0;
            $updated = 0;
            $skipped = 0;

            foreach ($items as $item) {
                $buildingName = $item['edificio_nombre'] ?? null;
                $apartmentCode = $item['nombre'] ?? null;
                $channexId = $item['id_channex'] ?? null;

                // Log para depuración - ver qué estamos recibiendo
                Log::debug('Procesando apartamento en sincronización', [
                    'item_completo' => $item,
                    'edificio_nombre' => $buildingName,
                    'nombre' => $apartmentCode,
                    'id_channex' => $channexId,
                ]);

                if (!$buildingName || !$apartmentCode || !$channexId) {
                    $skipped++;
                    Log::warning('Apartamento omitido en sincronización - datos incompletos', [
                        'item' => $item,
                        'tiene_edificio' => !is_null($buildingName),
                        'tiene_nombre' => !is_null($apartmentCode),
                        'tiene_channex_id' => !is_null($channexId),
                    ]);
                    continue;
                }

                $building = Building::where('name', $buildingName)->first();

                if (!$building) {
                    $skipped++;
                    Log::warning('Apartamento omitido - edificio no encontrado', [
                        'edificio_nombre' => $buildingName,
                        'apartment_code' => $apartmentCode
                    ]);
                    continue;
                }

                // 1. Buscar primero por channex_id (más preciso y evita duplicados)
                $apartment = Apartment::where('channex_id', $channexId)->first();

                // 2. Si no se encuentra por channex_id, buscar por building_id + number
                if (!$apartment) {
                    $apartment = Apartment::where('building_id', $building->id)
                        ->where('number', $apartmentCode)
                        ->first();
                }

                if ($apartment) {
                    // Verificar si el channex_id que vamos a asignar ya existe en otro apartamento
                    $existingWithChannexId = Apartment::where('channex_id', $channexId)
                        ->where('id', '!=', $apartment->id)
                        ->first();

                    if ($existingWithChannexId) {
                        // Si otro apartamento ya tiene este channex_id, actualizar ese otro primero
                        Log::warning('channex_id duplicado detectado', [
                            'channex_id' => $channexId,
                            'apartamento_actual' => $apartment->id,
                            'apartamento_con_channex_id' => $existingWithChannexId->id
                        ]);
                        // Limpiar el channex_id del otro apartamento para evitar conflicto
                        $existingWithChannexId->update(['channex_id' => null]);
                    }

                    // Actualizar el apartamento encontrado
                    $apartment->update([
                        'building_id' => $building->id,
                        'number' => $apartmentCode,
                        'channex_id' => $channexId, // SIEMPRE actualizar el channex_id
                        'active' => true,
                    ]);
                    $updated++;
                    
                    Log::info('Apartamento actualizado en sincronización', [
                        'apartamento_id' => $apartment->id,
                        'number' => $apartmentCode,
                        'channex_id' => $channexId,
                        'edificio' => $buildingName
                    ]);
                } else {
                    // Verificar que no exista otro apartamento con el mismo channex_id antes de crear
                    $existingWithChannexId = Apartment::where('channex_id', $channexId)->first();
                    
                    if ($existingWithChannexId) {
                        Log::warning('No se puede crear apartamento - channex_id ya existe', [
                            'channex_id' => $channexId,
                            'apartamento_existente_id' => $existingWithChannexId->id
                        ]);
                        $skipped++;
                        continue;
                    }

                    // Crear nuevo apartamento
                    Apartment::create([
                        'building_id' => $building->id,
                        'number' => $apartmentCode,
                        'channex_id' => $channexId, // Guardar el channex_id desde el inicio
                        'active' => true,
                    ]);
                    $created++;
                    
                    Log::info('Apartamento creado en sincronización', [
                        'number' => $apartmentCode,
                        'channex_id' => $channexId,
                        'edificio' => $buildingName
                    ]);
                }
            }

            return redirect()->route('apartments.index')
                ->with('success', "Sincronización completada. Creados: {$created}, actualizados: {$updated}, omitidos: {$skipped}.");
        } catch (\Throwable $e) {
            Log::error('Error sincronizando apartamentos desde CRM', [
                'message' => $e->getMessage(),
            ]);

            return redirect()->route('apartments.index')
                ->with('error', 'Se produjo un error al sincronizar los apartamentos. Revisa los logs para más detalle.');
        }
    }
}
