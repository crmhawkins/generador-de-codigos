<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\User;

class CreateAdminUser extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'admin:create 
                            {--email=admin@tuya.local : Email del administrador}
                            {--password=admin123 : Contraseña del administrador}
                            {--name=Admin : Nombre del administrador}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Crea o actualiza el usuario administrador';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $email = $this->option('email');
        $password = $this->option('password');
        $name = $this->option('name');

        $user = User::firstOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => bcrypt($password),
            ]
        );

        if ($user->wasRecentlyCreated) {
            $this->info("✅ Usuario administrador creado exitosamente");
        } else {
            // Actualizar contraseña si el usuario ya existía
            $user->password = bcrypt($password);
            $user->name = $name;
            $user->save();
            $this->info("✅ Usuario administrador actualizado");
        }

        $this->newLine();
        $this->info("Credenciales de acceso:");
        $this->line("  Email: {$email}");
        $this->line("  Password: {$password}");

        return Command::SUCCESS;
    }
}
