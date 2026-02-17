<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('temp_passwords', function (Blueprint $table) {
            // Cambiar de string(7) a text para poder almacenar PINs cifrados
            $table->text('pin')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('temp_passwords', function (Blueprint $table) {
            // Revertir a string(7) si es necesario
            $table->string('pin', 7)->nullable()->change();
        });
    }
};
