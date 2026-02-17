# Seeders de Producción

Este directorio contiene los seeders con los datos reales de producción del sistema.

## ProductionDataSeeder

Contiene todos los datos actuales de producción:

### Edificios (2)
1. **Hawkins Suites**
   - Dirección: 0000119330
   - Tuya Client ID: `rgkg4vgr5rjcgmq7sxcg`
   - Tuya Client Secret: `cf771c4d219b41b6b1b1852e5d8b83b2`

2. **Hawkins Costa**
   - Dirección: 0000119331
   - Tuya Client ID: `admin@tuya.local`
   - Tuya Client Secret: `admin123`

### Apartamentos (16)
- 7 apartamentos en Hawkins Suites
- 9 apartamentos en Hawkins Costa
- Todos con sus `channex_id` correctos para sincronización

### Cerraduras (1)
- **1B** (Apartamento de 2020 a estrenar en pleno centro1B)
  - Device ID: `bfb9c80d3fa0b59b6daugi`
  - Modelo: standart

## Uso

### Instalación inicial (base de datos vacía)

```bash
php artisan migrate:fresh --seed
```

Esto creará:
- Usuario admin (admin@tuya.local / admin123)
- Todos los edificios, apartamentos y cerraduras

### Solo ejecutar el seeder de producción

Si ya tienes la base de datos migrada y solo quieres cargar los datos:

```bash
php artisan db:seed --class=ProductionDataSeeder
```

### Resetear todo y empezar de cero

```bash
php artisan migrate:fresh --seed
```

## Importante

⚠️ **NUNCA ejecutes `migrate:fresh` en producción** - esto borrará todos los datos.

Para actualizar datos en producción, es mejor:
1. Hacer backup de la base de datos
2. Ejecutar solo las migraciones nuevas: `php artisan migrate`
3. Actualizar manualmente los registros que cambien

## Actualizar el Seeder

Si cambias datos en producción (nuevos apartamentos, cerraduras, etc.), actualiza el seeder:

1. Obtén los datos actuales:
```bash
php artisan tinker
```

2. Copia la salida de:
```php
\App\Models\Building::all();
\App\Models\Apartment::all();
\App\Models\Lock::all();
```

3. Actualiza `ProductionDataSeeder.php` con los nuevos datos

4. Haz commit del seeder actualizado para tener respaldo
