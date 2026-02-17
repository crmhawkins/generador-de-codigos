# 📦 Instrucciones para usar el Seeder de Producción

## ¿Qué es esto?

He creado un **seeder** que contiene todos tus datos actuales:
- ✅ 2 Edificios (Hawkins Suites, Hawkins Costa) con sus credenciales de Tuya
- ✅ 16 Apartamentos con sus `channex_id` correctos
- ✅ 1 Cerradura (1B) con su `device_id` de Tuya

## 🎯 Casos de uso

### 1. Instalación en un nuevo servidor

```bash
# Clonar el repositorio
git clone <tu-repo>
cd Tuyalaravel

# Configurar .env
cp .env.example .env
# Editar .env con tus datos de base de datos

# Instalar dependencias
composer install

# Crear base de datos y cargar datos
php artisan migrate:fresh --seed
```

Esto creará:
- Usuario admin: `admin@tuya.local` / `admin123`
- Todos los edificios, apartamentos y cerraduras

### 2. Resetear la base de datos local (desarrollo)

⚠️ **ADVERTENCIA**: Esto borrará TODOS los datos actuales.

```bash
# 1. Hacer backup primero (IMPORTANTE)
./backup-database.sh

# 2. Resetear y cargar datos frescos
php artisan migrate:fresh --seed

# 3. Verificar que todo está bien
php artisan tinker --execute="
    echo 'Edificios: ' . \App\Models\Building::count() . PHP_EOL;
    echo 'Apartamentos: ' . \App\Models\Apartment::count() . PHP_EOL;
    echo 'Cerraduras: ' . \App\Models\Lock::count() . PHP_EOL;
"
```

### 3. Solo cargar los datos (sin borrar nada)

Si ya tienes las tablas creadas y solo quieres agregar los datos:

```bash
php artisan db:seed --class=ProductionDataSeeder
```

⚠️ **Nota**: Esto puede causar duplicados si ya existen los datos.

## 📋 Contenido del Seeder

### Edificios

**1. Hawkins Suites**
- Dirección: `0000119330`
- Tuya Client ID: `rgkg4vgr5rjcgmq7sxcg`
- Tuya Client Secret: `cf771c4d219b41b6b1b1852e5d8b83b2`
- Apartamentos: 7

**2. Hawkins Costa**
- Dirección: `0000119331`
- Tuya Client ID: `admin@tuya.local`
- Tuya Client Secret: `admin123`
- Apartamentos: 9

### Apartamentos (16 total)

Todos incluyen:
- Nombre completo
- `channex_id` para sincronización con el CRM
- Relación con su edificio

### Cerraduras (1 total)

**Cerradura 1B**
- Apartamento: "Apartamento de 2020 a estrenar en pleno centro1B"
- Device ID: `bfb9c80d3fa0b59b6daugi`
- Modelo: standart
- Edificio: Hawkins Suites

## 🔄 Actualizar el Seeder

Si agregas más apartamentos o cerraduras en producción, actualiza el seeder:

### Paso 1: Exportar datos actuales

```bash
php artisan tinker --execute="
echo '=== EDIFICIOS ===' . PHP_EOL;
\$buildings = \App\Models\Building::all();
foreach (\$buildings as \$b) {
    echo 'ID: ' . \$b->id . ', Nombre: ' . \$b->name . PHP_EOL;
    echo '  Client ID: ' . \$b->tuya_client_id . PHP_EOL;
    echo '  Client Secret: ' . \$b->tuya_client_secret . PHP_EOL;
}

echo PHP_EOL . '=== APARTAMENTOS ===' . PHP_EOL;
\$apartments = \App\Models\Apartment::with('building')->get();
foreach (\$apartments as \$a) {
    echo 'ID: ' . \$a->id . ', Número: ' . \$a->number . ', Edificio: ' . \$a->building->name . PHP_EOL;
    echo '  Channex ID: ' . \$a->channex_id . PHP_EOL;
}

echo PHP_EOL . '=== CERRADURAS ===' . PHP_EOL;
\$locks = \App\Models\Lock::with('apartment')->get();
foreach (\$locks as \$l) {
    echo 'ID: ' . \$l->id . ', Nombre: ' . \$l->name . ', Device ID: ' . \$l->device_id . PHP_EOL;
    if (\$l->apartment) {
        echo '  Apartamento: ' . \$l->apartment->number . PHP_EOL;
    }
}
"
```

### Paso 2: Actualizar el archivo

Edita `database/seeders/ProductionDataSeeder.php` con los nuevos datos.

### Paso 3: Hacer commit

```bash
git add database/seeders/ProductionDataSeeder.php
git commit -m "Actualizar seeder con nuevos datos de producción"
git push
```

## 🛡️ Seguridad

⚠️ **IMPORTANTE**: Este seeder contiene credenciales reales de Tuya.

- ✅ Está bien para desarrollo y staging
- ❌ NO lo compartas públicamente
- ✅ Asegúrate de que tu repositorio es privado
- ✅ Considera usar variables de entorno para las credenciales en producción

## 🆘 Restaurar desde Backup

Si algo sale mal, restaura el backup:

```bash
# Listar backups disponibles
ls -lh backups/

# Restaurar un backup específico
mysql -h localhost -u tu_usuario -p tu_base_de_datos < backups/backup_20260217_143000.sql
```

## ✅ Verificación

Después de ejecutar el seeder, verifica que todo está correcto:

```bash
php artisan tinker --execute="
echo '✅ Edificios: ' . \App\Models\Building::count() . ' (esperado: 2)' . PHP_EOL;
echo '✅ Apartamentos: ' . \App\Models\Apartment::count() . ' (esperado: 16)' . PHP_EOL;
echo '✅ Cerraduras: ' . \App\Models\Lock::count() . ' (esperado: 1)' . PHP_EOL;
echo '✅ Usuario admin: ' . (\App\Models\User::where('email', 'admin@tuya.local')->exists() ? 'Sí' : 'No') . PHP_EOL;
"
```

## 📞 Soporte

Si tienes problemas:
1. Revisa los logs: `tail -f storage/logs/laravel.log`
2. Verifica tu `.env` (credenciales de base de datos)
3. Asegúrate de que la base de datos existe
4. Restaura desde backup si es necesario
