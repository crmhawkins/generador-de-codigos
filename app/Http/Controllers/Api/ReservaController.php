<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Apartment;
use App\Models\Lock;
use App\Models\TempPassword;
use App\Services\TuyaApiService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class ReservaController extends Controller
{
    /**
     * Crear código de reserva
     * 
     * POST /api/reservas
     * {
     *   "fecha_entrada": "2023-10-26",
     *   "fecha_salida": "2023-10-27",
     *   "codigo_reserva": "HMTE3ZARRN",
     *   "apartamento_id": 14,
     *   "nombre_apartamento": "Suite 2A"
     * }
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'fecha_entrada' => 'required|date',
            'fecha_salida' => 'required|date|after:fecha_entrada',
            'codigo_reserva' => 'required|string|max:255',
            'apartamento_id' => 'required|integer',
            'nombre_apartamento' => 'nullable|string|max:255',
            'id_channex' => 'required|string|max:255',
        ]);

        try {
            // Buscar apartamento PRIMERO por id_channex (más preciso y confiable)
            $apartment = Apartment::where('channex_id', $validated['id_channex'])->first();

            // Si encontramos por id_channex, confiamos en él (es el identificador único)
            // NO rechazamos aunque el nombre no coincida, porque el id_channex es la fuente de verdad
            if ($apartment) {
                Log::info('Apartamento encontrado por id_channex', [
                    'id_channex' => $validated['id_channex'],
                    'apartamento_id' => $apartment->id,
                    'apartamento_number' => $apartment->number,
                    'nombre_enviado' => $validated['nombre_apartamento'] ?? null,
                ]);
            }

            // Si no se encontró por id_channex, intentar buscar por apartamento_id como fallback
            if (!$apartment && isset($validated['apartamento_id'])) {
                $apartment = Apartment::where('channex_id', (string) $validated['apartamento_id'])->first();
            }

            // Si aún no se encuentra, intentar buscar por nombre_apartamento (último recurso)
            if (!$apartment && isset($validated['nombre_apartamento'])) {
                $nombreBuscar = trim($validated['nombre_apartamento']);
                // Intentar buscar por número exacto o que contenga el número
                $apartment = Apartment::where('number', $nombreBuscar)
                    ->orWhere('number', 'LIKE', '%' . $nombreBuscar . '%')
                    ->first();
            }

            if (!$apartment) {
                return response()->json([
                    'error' => 'Apartamento no encontrado',
                    'detalles' => [
                        'id_channex_buscado' => $validated['id_channex'],
                        'apartamento_id_buscado' => $validated['apartamento_id'] ?? null,
                        'nombre_apartamento_buscado' => $validated['nombre_apartamento'] ?? null,
                    ]
                ], 404);
            }

            // Log para depuración
            Log::info('Apartamento encontrado para reserva', [
                'id_channex' => $validated['id_channex'],
                'apartamento_id' => $apartment->id,
                'apartamento_number' => $apartment->number,
                'apartamento_channex_id' => $apartment->channex_id,
                'nombre_enviado' => $validated['nombre_apartamento'] ?? null,
            ]);

            // Buscar la cerradura asociada al apartamento
            $lock = Lock::where('apartment_id', $apartment->id)->first();

            if (!$lock) {
                return response()->json([
                    'error' => 'No se encontró cerradura para el apartamento',
                    'detalles' => [
                        'apartamento_id' => $apartment->id,
                        'apartamento_number' => $apartment->number,
                        'apartamento_channex_id' => $apartment->channex_id,
                        'edificio' => $apartment->building->name ?? 'N/A',
                        'id_channex_buscado' => $validated['id_channex'],
                        'nombre_apartamento_enviado' => $validated['nombre_apartamento'] ?? null,
                    ]
                ], 404);
            }

            // Parsear fechas y establecer horas por defecto
            $fechaEntrada = Carbon::parse($validated['fecha_entrada'])->setTime(15, 0, 0);
            $fechaSalida = Carbon::parse($validated['fecha_salida'])->setTime(11, 0, 0);

            // Validar que las fechas no sean en el pasado
            $ahora = Carbon::now();
            
            // Si la fecha de entrada es en el pasado, usar la fecha/hora actual como mínimo
            if ($fechaEntrada->isPast()) {
                Log::warning('Fecha de entrada en el pasado, ajustando a fecha/hora actual', [
                    'fecha_entrada_original' => $fechaEntrada->toDateTimeString(),
                    'fecha_entrada_ajustada' => $ahora->toDateTimeString(),
                ]);
                $fechaEntrada = $ahora->copy();
            }

            // Si la fecha de salida es anterior a la fecha de entrada, ajustarla
            if ($fechaSalida->isBefore($fechaEntrada)) {
                Log::warning('Fecha de salida anterior a fecha de entrada, ajustando', [
                    'fecha_entrada' => $fechaEntrada->toDateTimeString(),
                    'fecha_salida_original' => $fechaSalida->toDateTimeString(),
                ]);
                // Establecer la salida al día siguiente de la entrada a las 11:00
                $fechaSalida = $fechaEntrada->copy()->addDay()->setTime(11, 0, 0);
            }

            // Generar PIN único por mes (no repetido durante el mismo mes)
            // Determinar si es apartamento (7 dígitos) o edificio (6 dígitos)
            $isBuilding = !$lock->apartment_id;
            $pin = $this->generateUniquePinForMonth($lock->id, $fechaEntrada, $isBuilding);

            // Crear PIN en Tuya
            $tuyaService = new TuyaApiService($apartment->building);
            $tuyaResult = $tuyaService->createTempPassword(
                $lock->device_id,
                $pin,
                $fechaEntrada->timestamp,
                $fechaSalida->timestamp,
                $validated['codigo_reserva'] // El nombre del PIN es el código de reserva
            );

            // Intentar obtener detalles completos de Tuya (opcional, puede fallar)
            $tuyaSn = null;
            try {
                $details = $tuyaService->getTempPassword($lock->device_id, (string) $tuyaResult['id']);
                $tuyaSn = $details['sn'] ?? null;
            } catch (\Exception $e) {
                // Si falla obtener detalles, continuamos sin el sn (no es crítico)
                Log::warning('No se pudo obtener detalles del PIN desde Tuya, continuando sin sn', [
                    'tuya_password_id' => $tuyaResult['id'] ?? null,
                    'error' => $e->getMessage(),
                ]);
            }

            // Guardar en base de datos (TempPassword para historial)
            $tempPassword = TempPassword::create([
                'lock_id' => $lock->id,
                'name' => $validated['codigo_reserva'],
                'tuya_password_id' => (string) $tuyaResult['id'],
                'tuya_sn' => $tuyaSn,
                'pin' => $pin, // Guardar sin cifrar (7 dígitos caben en string(7))
                'effective_time' => $fechaEntrada,
                'invalid_time' => $fechaSalida,
                'status' => 'created_cloud',
                'external_reference' => $validated['codigo_reserva'],
            ]);

            // También guardar en LockCode para que se muestre en la vista de códigos
            \App\Models\LockCode::create([
                'lock_id' => $lock->id,
                'tuya_password_id' => (string) $tuyaResult['id'],
                'name' => $validated['codigo_reserva'],
                'pin' => $pin, // Guardar sin cifrar para mostrar en la vista
                'start_date' => $fechaEntrada,
                'end_date' => $fechaSalida,
            ]);

            return response()->json([
                'success' => true,
                'codigo_reserva' => $validated['codigo_reserva'],
                'codigo_pin' => $pin, // Código generado (solo se devuelve una vez)
                'fecha_entrada' => $fechaEntrada->format('Y-m-d H:i:s'),
                'fecha_salida' => $fechaSalida->format('Y-m-d H:i:s'),
                'apartamento_id' => $validated['apartamento_id'],
                'tuya_password_id' => $tempPassword->tuya_password_id,
            ], 201);

        } catch (\Exception $e) {
            Log::error('Error al crear código de reserva: ' . $e->getMessage(), [
                'request' => $validated,
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'error' => 'Error al crear código de reserva: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Genera un PIN único que no se repite durante el mismo mes
     * 
     * @param int $lockId
     * @param Carbon $fechaEntrada
     * @param bool $isBuilding Si es edificio (6 dígitos) o apartamento (7 dígitos)
     * @return string
     */
    private function generateUniquePinForMonth(int $lockId, Carbon $fechaEntrada, bool $isBuilding = false): string
    {
        $maxAttempts = 100;
        $attempt = 0;
        
        // Edificio: 6 dígitos, Apartamento: 7 dígitos
        $digits = $isBuilding ? 6 : 7;
        $min = $isBuilding ? 100000 : 1000000;
        $max = $isBuilding ? 999999 : 9999999;

        do {
            // Generar PIN aleatorio
            $pin = str_pad((string) random_int($min, $max), $digits, '0', STR_PAD_LEFT);

            // Obtener todos los PINs del mes para esta cerradura
            $existingPasswords = TempPassword::where('lock_id', $lockId)
                ->whereYear('effective_time', $fechaEntrada->year)
                ->whereMonth('effective_time', $fechaEntrada->month)
                ->whereNotNull('pin')
                ->get();

            // Verificar si el PIN ya existe (descifrando cada uno)
            $exists = false;
            foreach ($existingPasswords as $existing) {
                try {
                    $decryptedPin = decrypt($existing->pin);
                    if ($decryptedPin === $pin) {
                        $exists = true;
                        break;
                    }
                } catch (\Exception $e) {
                    // Si falla el descifrado, continuar con el siguiente
                    continue;
                }
            }

            // Si no existe, lo encontramos
            if (!$exists) {
                return $pin;
            }

            $attempt++;
        } while ($attempt < $maxAttempts);

        // Si después de 100 intentos no encontramos uno único, usar timestamp como último recurso
        $fallbackPin = substr(str_pad((string) (time() % 10000000), 7, '0', STR_PAD_LEFT), -7);
        Log::warning("No se pudo generar PIN único después de {$maxAttempts} intentos, usando fallback: {$fallbackPin}");
        
        return $fallbackPin;
    }
}
