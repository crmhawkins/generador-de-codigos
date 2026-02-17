<?php

namespace App\Http\Controllers;

use App\Models\Lock;
use App\Models\Apartment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class LockController extends Controller
{
    public function index()
    {
        $locks = Lock::with(['apartment.building', 'building'])->get();

        // Optional: Auto-refresh status on load (could be slow if many locks)
        // For now, let's do it to ensure battery is shown.
        foreach ($locks as $lock) {
            try {
                $tuya = $this->getTuyaService($lock);
                $status = $tuya->getDeviceStatus($lock->device_id);
                $lock->updateStatus($status);

                // Check for Low Battery Alert
                $battery = $lock->battery_level; // 'high', 'medium', 'low', 'poweroff'
                if (in_array($battery, ['low', 'poweroff'])) {
                    // Create Alert if not exists recently?
                    // For now simple log
                    \App\Models\AlertLog::firstOrCreate([
                        'lock_id' => $lock->id,
                        'alert_code' => 'low_battery',
                        'notified' => false
                    ], [
                        'alert_time' => now(),
                        'raw_data' => ['level' => $battery]
                    ]);
                }

            } catch (\Exception $e) {
                // Ignore errors on index to not break the page (lock might be offline)
            }
        }

        return view('locks.index', compact('locks'));
    }

    public function create()
    {
        $apartments = Apartment::with('building')
            ->where('active', true)
            ->get();
        return view('locks.create', compact('apartments'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'apartment_id' => 'nullable|exists:apartments,id',
            'building_id' => 'nullable|exists:buildings,id',
            'device_id' => 'required|string|unique:locks,device_id',
            'name' => 'required|string|max:255',
            'model' => 'nullable|string|max:255',
        ]);

        if (empty($validated['apartment_id']) && empty($validated['building_id'])) {
            return back()->withErrors(['apartment_id' => 'Debe asignar la cerradura a un apartamento o edificio.']);
        }

        Lock::create($validated);

        return redirect()->route('locks.index')
            ->with('success', 'Cerradura creada correctamente');
    }

    public function edit(Lock $lock)
    {
        $apartments = Apartment::with('building')
            ->where('active', true)
            ->get();
        // Allow creating locks for all active buildings
        $buildings = \App\Models\Building::where('active', true)->get();

        return view('locks.edit', compact('lock', 'apartments', 'buildings'));
    }

    public function update(Request $request, Lock $lock)
    {
        $validated = $request->validate([
            'apartment_id' => 'nullable|exists:apartments,id',
            'building_id' => 'nullable|exists:buildings,id',
            'device_id' => 'required|string|unique:locks,device_id,' . $lock->id,
            'name' => 'required|string|max:255',
            'model' => 'nullable|string|max:255',
            'active' => 'boolean',
        ]);

        $lock->update($validated);

        return redirect()->route('locks.index')
            ->with('success', 'Cerradura actualizada correctamente');
    }

    public function destroy(Lock $lock)
    {
        $lock->delete();
        return redirect()->route('locks.index')
            ->with('success', 'Cerradura eliminada correctamente');
    }

    // Code Management Methods

    private function getTuyaService(Lock $lock)
    {
        $building = $lock->apartment ? $lock->apartment->building : $lock->building;
        if (!$building) {
            throw new \Exception('La cerradura no está asociada a ningún edificio configurado.');
        }
        return new \App\Services\TuyaApiService($building);
    }

    public function codes(Lock $lock)
    {
        try {
            // Get local codes first
            $localCodes = \App\Models\LockCode::where('lock_id', $lock->id)->get();
            
            try {
                $tuya = $this->getTuyaService($lock);
                $data = $tuya->getTempPasswords($lock->device_id);
                $apiCodes = $data['list'] ?? [];
            } catch (\Throwable $e) {
                Log::warning('No se pudo obtener códigos desde Tuya, mostrando solo códigos locales', [
                    'lock_id' => $lock->id,
                    'error' => $e->getMessage(),
                ]);
                $apiCodes = [];
            }

            // Index local codes by tuya_password_id for quick lookup
            $localCodesIndexed = $localCodes->keyBy(function ($c) {
                return (string) $c->tuya_password_id;
            });

            // Merge API data with local PINs
            $codes = collect($apiCodes)->map(function ($code) use ($localCodesIndexed) {
                $id = (string) ($code['id'] ?? $code['password_id'] ?? '');
                $local = $localCodesIndexed->get($id);
                $code['pin_visible'] = $local ? (string) $local->pin : '******';
                return $code;
            });

            // Add local codes that are not in Tuya response (fallback para códigos recién creados)
            foreach ($localCodes as $local) {
                $localId = (string) $local->tuya_password_id;
                // Si el código local no está en la respuesta de Tuya, añadirlo
                if (!$codes->contains(function ($code) use ($localId) {
                    $id = (string) ($code['id'] ?? $code['password_id'] ?? '');
                    return $id === $localId;
                })) {
                    // Crear un código "mock" con los datos locales
                    $codes->push([
                        'id' => $local->tuya_password_id,
                        'password_id' => $local->tuya_password_id,
                        'name' => $local->name,
                        'effective_time' => strtotime($local->start_date),
                        'invalid_time' => strtotime($local->end_date),
                        'pin_visible' => (string) $local->pin,
                        'from_local' => true, // Marca para identificar códigos solo locales
                    ]);
                }
            }

            return view('locks.codes', compact('lock', 'codes'));
        } catch (\Throwable $e) {
            $building = $lock->apartment ? $lock->apartment->building : $lock->building;
            $buildingName = $building ? $building->name : 'desconocido';
            $buildingId = $building ? $building->id : null;
            $msg = 'Error al obtener códigos: ' . $e->getMessage();
            $msg .= ' (Edificio: ' . $buildingName . ($buildingId ? ' #' . $buildingId : '') . ')';
            return back()->with('error', $msg);
        }
    }

    public function storeCode(Request $request, Lock $lock)
    {
        // Determinar si es apartamento (7 dígitos) o edificio (6 dígitos)
        $isBuilding = !$lock->apartment_id; // Si no tiene apartment_id, es edificio
        $pinDigits = $isBuilding ? 6 : 7;
        
        $validated = $request->validate([
            'name' => 'required|string|max:50',
            'password' => 'required|numeric|digits:' . $pinDigits,
            'start_date' => 'required|date',
            'end_date' => 'required|date|after:start_date',
        ]);

        try {
            $tuya = $this->getTuyaService($lock);

            // Fix: Re-parse to ensure 15:00 / 11:00 times are set even if input is just date
            $startDate = \Carbon\Carbon::parse($validated['start_date'])->setTime(15, 0, 0);
            $endDate = \Carbon\Carbon::parse($validated['end_date'])->setTime(11, 0, 0);

            // Ajustar fecha de inicio si es en el pasado
            if ($startDate->isBefore(now())) {
                Log::warning('Fecha de inicio en el pasado, ajustando a ahora', [
                    'start_date_original' => $startDate->toDateTimeString(),
                    'ahora' => now()->toDateTimeString(),
                ]);
                $startDate = now();
            }

            // Si la fecha de fin es anterior a la de inicio, ajustarla
            if ($endDate->isBefore($startDate)) {
                Log::warning('Fecha de fin anterior a fecha de inicio, ajustando', [
                    'start_date' => $startDate->toDateTimeString(),
                    'end_date_original' => $endDate->toDateTimeString(),
                ]);
                $endDate = $startDate->copy()->addDay()->setTime(11, 0, 0);
            }

            $effectiveTime = $startDate->timestamp;
            $invalidTime = $endDate->timestamp;

            // Uniqueness Check
            $exists = \App\Models\LockCode::where('lock_id', $lock->id)
                ->whereDate('start_date', $startDate->toDateString())
                ->exists();

            if ($exists) {
                return back()->with('error', 'Error: Ya existe un código para esta fecha de entrada (' . $startDate->toDateString() . ').');
            }

            Log::info('Creando código temporal en Tuya', [
                'lock_id' => $lock->id,
                'device_id' => $lock->device_id,
                'name' => $validated['name'],
                'pin' => $validated['password'],
                'effective_time' => $effectiveTime,
                'invalid_time' => $invalidTime,
                'start_date' => $startDate->toDateTimeString(),
                'end_date' => $endDate->toDateTimeString(),
            ]);

            $result = $tuya->createTempPassword(
                $lock->device_id,
                $validated['password'],
                $effectiveTime,
                $invalidTime,
                $validated['name']
            );

            Log::info('Código creado exitosamente en Tuya', [
                'tuya_password_id' => $result['id'] ?? null,
                'result' => $result,
            ]);

            // Save locally to keep the PIN visible
            \App\Models\LockCode::create([
                'lock_id' => $lock->id,
                'tuya_password_id' => $result['id'] ?? null, // Tuya returns 'id'
                'name' => $validated['name'],
                'pin' => $validated['password'],
                'start_date' => $startDate,
                'end_date' => $endDate,
            ]);

            return redirect()->route('locks.codes', $lock)
                ->with('success', 'Código creado correctamente');
        } catch (\Exception $e) {
            Log::error('Error al crear código desde formulario manual', [
                'lock_id' => $lock->id,
                'device_id' => $lock->device_id,
                'error' => $e->getMessage(),
                'validated' => $validated,
            ]);
            return back()->with('error', 'Error al crear código: ' . $e->getMessage());
        }
    }

    public function updateCode(Request $request, Lock $lock, string $codeId)
    {
        // Update logic disabled by user request.
        // Frontend now only shows PIN.
        return back()->with('error', 'La modificación de códigos está desactivada.');
    }

    public function early(Lock $lock, string $codeId)
    {
        return $this->atomicReschedule($lock, $codeId, function ($startDate, $endDate) {
            // Start at 12:00 on the same start day
            $newStart = \Carbon\Carbon::parse($startDate)->setTime(12, 0, 0);
            return [
                'start' => $newStart,
                'end' => $endDate
            ];
        });
    }

    public function late(Lock $lock, string $codeId)
    {
        return $this->atomicReschedule($lock, $codeId, function ($startDate, $endDate) {
            // End at 14:00 on the same end day
            $newEnd = \Carbon\Carbon::parse($endDate)->setTime(14, 0, 0);
            return [
                'start' => $startDate, // Keep same start
                'end' => $newEnd
            ];
        });
    }

    /**
     * Helper to atomically delete and recreate a code with new dates.
     */
    private function atomicReschedule(Lock $lock, string $codeId, callable $dateModifier)
    {
        try {
            // 1. Find Local Code
            $localCode = \App\Models\LockCode::where('lock_id', $lock->id)
                ->where('tuya_password_id', $codeId)
                ->firstOrFail();

            // 2. Calculate New Dates
            $dates = $dateModifier($localCode->start_date, $localCode->end_date);
            $newStart = \Carbon\Carbon::parse($dates['start']);
            $newEnd = \Carbon\Carbon::parse($dates['end']);

            // 3. Delete Old (Tuya + Local)
            $tuya = $this->getTuyaService($lock);
            try {
                $tuya->deleteTempPassword($lock->device_id, $codeId);
            } catch (\Exception $e) {
                // Ignore delete errors (maybe already gone)
            }
            $localCode->delete();

            // 4. Create New (Tuya)
            // Ensure 7 digits PIN
            $pin = $localCode->pin;
            if (strlen($pin) < 7) {
                $pin = str_pad(mt_rand(0, 9999999), 7, '0', STR_PAD_LEFT);
            }

            $effectiveTime = $newStart->timestamp;
            $invalidTime = $newEnd->timestamp;

            $result = $tuya->createTempPassword(
                $lock->device_id,
                $pin,
                $effectiveTime,
                $invalidTime,
                $localCode->name
            );

            // 5. Create New (Local)
            \App\Models\LockCode::create([
                'lock_id' => $lock->id,
                'tuya_password_id' => $result['id'],
                'name' => $localCode->name,
                'pin' => $pin,
                'start_date' => $newStart,
                'end_date' => $newEnd,
            ]);

            return back()->with('success', 'Horario actualizado correctamente.');

        } catch (\Exception $e) {
            return back()->with('error', 'Error al reprogramar: ' . $e->getMessage());
        }
    }

    public function destroyCode(Lock $lock, string $codeId)
    {
        try {
            $tuya = $this->getTuyaService($lock);
            $tuya->deleteTempPassword($lock->device_id, $codeId);

            // Delete locally
            \App\Models\LockCode::where('lock_id', $lock->id)
                ->where('tuya_password_id', $codeId)
                ->delete();

            if (request()->wantsJson()) {
                return response()->json(['success' => true, 'message' => 'Código eliminado correctamente']);
            }

            return redirect()->route('locks.codes', $lock)
                ->with('success', 'Código eliminado correctamente');
        } catch (\Exception $e) {
            // If error is "password has expired", consider it successful and delete locally
            if (str_contains($e->getMessage(), '2304') || str_contains($e->getMessage(), 'expired')) {
                \App\Models\LockCode::where('lock_id', $lock->id)
                    ->where('tuya_password_id', $codeId)
                    ->delete();

                if (request()->wantsJson()) {
                    return response()->json(['success' => true, 'message' => 'Código eliminado (ya estaba expirado)']);
                }

                return redirect()->route('locks.codes', $lock)
                    ->with('success', 'Código eliminado (ya estaba expirado)');
            }

            if (request()->wantsJson()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
            }

            return back()->with('error', 'Error al eliminar código: ' . $e->getMessage());
        }
    }

    public function status(Lock $lock)
    {
        $lock->load('apartment.building', 'tempPasswords');
        return view('locks.status', compact('lock'));
    }

    public function logs(Lock $lock)
    {
        $logs = $lock->unlockLogs()
            ->with('tempPassword')
            ->orderBy('unlocked_at', 'desc')
            ->paginate(50);

        return view('locks.logs', compact('lock', 'logs'));
    }
}
