<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Da quale registro arriva ogni importazione: quelle già fatte venivano da LAMPSchool.
        Schema::table('lampschool_importazioni', fn (Blueprint $t) => $t->string('provenienza', 12)->default('lampschool'));
    }

    public function down(): void
    {
        Schema::table('lampschool_importazioni', fn (Blueprint $t) => $t->dropColumn('provenienza'));
    }
};
