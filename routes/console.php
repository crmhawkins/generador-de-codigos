<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

Artisan::command('tuya:test-token {--building=1} {--lock=1}', function () {
    $buildingId = (int) $this->option('building');
    $lockId = (int) $this->option('lock');

    $building = \App\Models\Building::find($buildingId);
    if (! $building) {
        $this->error("Edificio #{$buildingId} no encontrado.");
        return 1;
    }

    $this->info("Edificio: {$building->name} (#{$building->id})");
    $this->info("Client ID: " . $building->tuya_client_id);
    $this->info("Base URL: " . config('tuya.base_url'));
    $this->newLine();

    try {
        $tuya = new \App\Services\TuyaApiService($building);
        $token = $tuya->getAccessToken(true);
        $this->info("Token obtenido correctamente (longitud: " . strlen($token) . ")");
    } catch (\Throwable $e) {
        $this->error("Error al obtener token: " . $e->getMessage());
        $this->line("Revisa storage/logs/laravel.log para la respuesta completa de Tuya.");
        return 1;
    }

    $lock = \App\Models\Lock::find($lockId);
    if (! $lock) {
        $this->warn("Cerradura #{$lockId} no encontrada. Solo se probó el token.");
        return 0;
    }

    $this->info("Cerradura: {$lock->name} (device_id: {$lock->device_id})");
    try {
        $data = $tuya->getTempPasswords($lock->device_id);
        $list = $data['list'] ?? $data['records'] ?? [];
        $this->info("Códigos obtenidos: " . count($list) . " registros.");
    } catch (\Throwable $e) {
        $this->error("Error al obtener códigos: " . $e->getMessage());
        return 1;
    }

    $this->info("Todo correcto.");
    return 0;
})->purpose('Probar petición a Tuya (token + códigos) con el edificio y cerradura indicados');

Artisan::command('lock:delete-local-codes {lock_id : ID de la cerradura} {date? : Fecha de entrada (Y-m-d), ej. 2026-02-11}', function () {
    $lockId = (int) $this->argument('lock_id');
    $date = $this->argument('date');

    $lock = \App\Models\Lock::find($lockId);
    if (! $lock) {
        $this->error("Cerradura #{$lockId} no encontrada.");
        return 1;
    }

    $query = \App\Models\LockCode::where('lock_id', $lock->id);
    if ($date !== null && $date !== '') {
        $query->whereDate('start_date', $date);
    }
    $codes = $query->get();
    $count = $codes->count();

    if ($count === 0) {
        $this->warn($date ? "No hay reservas locales para la cerradura {$lock->name} con fecha {$date}." : "No hay reservas locales para la cerradura {$lock->name}.");
        return 0;
    }

    foreach ($codes as $code) {
        $this->line("  - {$code->name} | entrada: {$code->start_date} | PIN: {$code->pin}");
    }
    $this->newLine();
    $this->info("Se eliminarán {$count} reserva(s) local(es). La cerradura en Tuya no se modifica.");
    if (! $this->confirm('¿Continuar?')) {
        return 0;
    }
    $query->delete();
    $this->info("Eliminadas {$count} reserva(s) local(es). Ya puedes crear una nueva para esa fecha.");
    return 0;
})->purpose('Borrar reservas locales (LockCode) que ya no aparecen en la cerradura');

/*
|--------------------------------------------------------------------------
| Scheduled Tasks
|--------------------------------------------------------------------------
*/

// Sync unlock logs every 15 minutes
Schedule::job(new \App\Jobs\SyncUnlockLogs)->everyFifteenMinutes();

// Sync alerts every 10 minutes
Schedule::job(new \App\Jobs\SyncAlerts)->everyTenMinutes();
