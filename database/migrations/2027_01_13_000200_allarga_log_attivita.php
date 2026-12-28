<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** MySQL e MariaDB rifiutano i testi più lunghi della colonna; SQLite li accetta già. */
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('log_attivita', fn (Blueprint $t) => $t->string('azione', 60)->change());
        }
    }

    public function down(): void {}
};
