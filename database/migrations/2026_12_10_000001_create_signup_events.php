<?php

use App\Support\Provenienza;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Provenienza delle registrazioni (/registrati): una riga per tentativo, con la fonte raccolta alla prima
 * visita (utm, sito di provenienza, prima pagina vista) e la fonte LLM (ChatGPT, Perplexity, Gemini, Copilot,
 * Claude). Niente email, nomi o IP: la riga rimanda solo all'agenzia creata.
 * tenants.first_paid_at: primo passaggio ad abbonamento pagante (per contare i nuovi paganti nel periodo).
 * Le agenzie già registrate da sole entrano con i dati salvati finora in settings.attribuzione.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signup_events', function (Blueprint $table) {
            $table->id();
            // SUCCESS | INVALID | DUPLICATE | BOT
            $table->string('esito', 20);
            $table->string('reason')->nullable();
            $table->foreignId('tenant_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('utm_source', 300)->nullable();
            $table->string('utm_medium', 300)->nullable();
            $table->string('utm_campaign', 300)->nullable();
            $table->string('utm_term', 300)->nullable();
            $table->string('utm_content', 300)->nullable();
            // Sito esterno da cui è arrivato il visitatore (origine + percorso, senza parametri).
            $table->string('first_referrer', 300)->nullable();
            $table->string('landing_path', 300)->nullable();
            // chatgpt | perplexity | gemini | copilot | claude (App\Support\Provenienza::llmSource)
            $table->string('llm_source', 20)->nullable();
            // Arrivo da un annuncio a pagamento: meta (fbclid) o google (gclid). L'identificativo del clic non si salva qui.
            $table->string('click_source', 20)->nullable();
            $table->timestamps();

            $table->index('created_at');
            $table->index(['esito', 'created_at']);
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->timestamp('first_paid_at')->nullable();
        });

        foreach (DB::table('tenants')->orderBy('id')->get(['id', 'settings', 'created_at']) as $tenant) {
            $settings = json_decode((string) $tenant->settings, true) ?: [];
            if (empty($settings['registrazione_da_solo'])) {
                continue;
            }

            $a = Provenienza::pulisci((array) ($settings['attribuzione'] ?? []));
            DB::table('signup_events')->insert([
                ...Provenienza::colonne($a),
                'esito'      => 'SUCCESS',
                'tenant_id'  => $tenant->id,
                'user_id'    => DB::table('users')->where('tenant_id', $tenant->id)->where('role', 'tenant-admin')->orderBy('id')->value('id'),
                'created_at' => $tenant->created_at,
                'updated_at' => $tenant->created_at,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn('first_paid_at');
        });
        Schema::dropIfExists('signup_events');
    }
};
