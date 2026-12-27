<?php

use App\Models\Protocollo\Attesa;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // SHA-256 del messaggio originale: lo stesso file non entra due volte, nemmeno dopo essere stato protocollato o scartato.
        Schema::table('protocollo_attese', fn (Blueprint $t) => $t->char('impronta', 64)->nullable()->index());
        foreach (Attesa::where('tipo', 'posta')->whereNull('origine_type')->whereNotNull('dati')->lazyById(100) as $a) {
            $eml = collect($a->dati['documenti'] ?? [])->firstWhere('mime', 'message/rfc822');
            if ($eml) {
                Attesa::whereKey($a->id)->toBase()->update(['impronta' => $eml['sha256']]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('protocollo_attese', function (Blueprint $t) {
            $t->dropIndex(['impronta']);
            $t->dropColumn('impronta');
        });
    }
};
