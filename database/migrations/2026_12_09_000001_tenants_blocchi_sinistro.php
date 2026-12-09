<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ordine e visibilità dei blocchi della pagina del sinistro, per agenzia: [{chiave, visibile}], null = predefinito.
 * Infortunistica Milano (id 11) parte con gli Allegati sopra i Moduli (richiesta del 9/12/2026).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->json('blocchi_sinistro')->nullable()->after('settings');
        });

        $ordine = ['cliente', 'stato', 'note', 'campi', 'contatti', 'allegati', 'moduli', 'email', 'whatsapp'];
        DB::table('tenants')->where('id', 11)->where('name', 'like', '%Infortunistica%')->update([
            'blocchi_sinistro' => json_encode(array_map(fn ($c) => ['chiave' => $c, 'visibile' => true], $ordine)),
        ]);
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn('blocchi_sinistro');
        });
    }
};
