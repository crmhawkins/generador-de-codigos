<?php

namespace App\Http\Controllers;

use App\Models\Building;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class BuildingController extends Controller
{
    public function index()
    {
        $buildings = Building::withCount('apartments')->get();
        return view('buildings.index', compact('buildings'));
    }

    public function create()
    {
        return view('buildings.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'address' => 'nullable|string',
            'tuya_client_id' => 'required|string',
            'tuya_client_secret' => 'required|string',
        ]);

        Building::create($validated);

        return redirect()->route('buildings.index')
            ->with('success', 'Edificio creado correctamente');
    }

    public function edit(Building $building)
    {
        return view('buildings.edit', compact('building'));
    }

    public function update(Request $request, Building $building)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'address' => 'nullable|string',
            'tuya_client_id' => 'required|string',
            'tuya_client_secret' => 'nullable|string',
            'active' => 'boolean',
        ]);

        if (! $request->filled('tuya_client_secret')) {
            unset($validated['tuya_client_secret']);
        }
        $building->update($validated);

        return redirect()->route('buildings.index')
            ->with('success', 'Edificio actualizado correctamente');
    }

    public function destroy(Building $building)
    {
        $building->delete();
        return redirect()->route('buildings.index')
            ->with('success', 'Edificio eliminado correctamente');
    }

    /**
     * Sincronizar edificios desde la otra plataforma (CRM / motor de reservas).
     *
     * Hace una petición GET al endpoint remoto /api/edificios y
     * crea/actualiza edificios locales sin duplicar por nombre.
     */
    public function syncFromCrm()
    {
        $baseUrl = config('services.crm.base_url');

        if (!$baseUrl) {
            return redirect()->route('buildings.index')
                ->with('error', 'No está configurada la URL base del CRM (services.crm.base_url).');
        }

        try {
            $url = rtrim($baseUrl, '/') . '/api/edificios';

            $response = Http::acceptJson()
                // ->withToken(config('services.crm.token')) // descomentar si usas token
                ->get($url);

            if (!$response->successful()) {
                $body = $response->body();
                $preview = strlen($body) > 500 ? substr($body, 0, 500) . '…' : $body;
                $curl = $this->buildCurlEdificios($url);
                Log::warning('API edificios no exitosa', [
                    'status' => $response->status(),
                    'url' => $url,
                    'body' => $body,
                ]);

                return redirect()->route('buildings.index')
                    ->with('error', 'Error al llamar a la API de edificios (HTTP ' . $response->status() . ').')
                    ->with('error_url', $url)
                    ->with('error_curl', $curl)
                    ->with('error_detail', 'Respuesta del servidor: ' . $preview);
            }

            $payload = $response->json();
            $rawBody = $response->body();

            if (!($payload['success'] ?? false) || !isset($payload['data']) || !is_array($payload['data'])) {
                $preview = strlen($rawBody) > 500 ? substr($rawBody, 0, 500) . '…' : $rawBody;
                $curl = $this->buildCurlEdificios($url);
                return redirect()->route('buildings.index')
                    ->with('error', 'Respuesta inesperada al obtener edificios desde el CRM (falta success o data).')
                    ->with('error_url', $url)
                    ->with('error_curl', $curl)
                    ->with('error_detail', 'Respuesta: ' . $preview);
            }

            $created = 0;
            $updated = 0;

            foreach ($payload['data'] as $remote) {
                // Campos mínimos esperados desde el otro sistema
                $nombre = $remote['nombre'] ?? null;
                if (!$nombre) {
                    continue;
                }

                // Evitar duplicados: usamos el nombre comercial como clave
                $building = Building::firstOrNew(['name' => $nombre]);
                $isNew = !$building->exists;

                $building->name = $nombre;

                // Si es nuevo, rellenamos algunos campos básicos y dejamos
                // las credenciales de Tuya para que se completen a mano.
                if ($isNew) {
                    $building->address = $remote['codigo_establecimiento'] ?? $building->address;
                    $building->active = true;

                    // Evitar nulls en campos requeridos a nivel de BD
                    $building->tuya_client_id = $building->tuya_client_id ?? '';
                    $building->tuya_client_secret = $building->tuya_client_secret ?? '';
                }

                $building->save();

                if ($isNew) {
                    $created++;
                } else {
                    $updated++;
                }
            }

            return redirect()->route('buildings.index')
                ->with('success', "Sincronización completada. Nuevos: {$created}, actualizados: {$updated}.");
        } catch (\Throwable $e) {
            Log::error('Error al sincronizar edificios desde CRM: ' . $e->getMessage());

            return redirect()->route('buildings.index')
                ->with('error', 'Error al sincronizar edificios: ' . $e->getMessage());
        }
    }

    /**
     * Genera un comando cURL equivalente para la petición GET a /api/edificios.
     */
    private function buildCurlEdificios(string $url): string
    {
        $token = config('services.crm.token');
        $curl = "curl -X GET " . escapeshellarg($url) . " -H 'Accept: application/json'";
        if (! empty($token)) {
            $curl .= " -H 'Authorization: Bearer " . addslashes($token) . "'";
        }
        return $curl;
    }
}
