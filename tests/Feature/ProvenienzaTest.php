<?php

use App\Models\{SignupEvent, Tenant, User};
use App\Services\Billing\StripeBilling;
use App\Support\Provenienza;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

// Provenienza delle registrazioni (signup_events), fonti LLM, pagina superadmin e GET /api/growth/stats.

function registra(array $extra = []): \Illuminate\Testing\TestResponse
{
    return test()->post('/registrati', [
        'nome' => 'Mario Rossi', 'agenzia' => 'Agenzia Rossi', 'email' => 'mario@agenzia.it', 'telefono' => '333 1234567',
        'attivita' => 'agenzia_assicurativa', 'sinistri' => '30–100', 'password' => 'password123', ...$extra,
    ]);
}

test('llmSource riconosce gli assistenti AI da utm_source e dal sito di provenienza', function (?string $utm, ?string $referrer, ?string $atteso) {
    expect(Provenienza::llmSource($utm, $referrer))->toBe($atteso);
})->with([
    ['chatgpt.com', null, 'chatgpt'],
    ['ChatGPT', null, 'chatgpt'],
    ['openai', null, 'chatgpt'],
    [null, 'https://chat.openai.com/', 'chatgpt'],
    [null, 'https://www.perplexity.ai/search', 'perplexity'],
    ['perplexity', null, 'perplexity'],
    [null, 'https://gemini.google.com/app', 'gemini'],
    [null, 'https://bard.google.com/', 'gemini'],
    [null, 'https://copilot.microsoft.com/', 'copilot'],
    ['copilot', null, 'copilot'],
    [null, 'https://claude.ai/chat', 'claude'],
    ['claude.ai', null, 'claude'],
    // utm_source vince sul referrer
    ['perplexity', 'https://chatgpt.com/', 'perplexity'],
    // Non sono assistenti AI
    [null, 'https://www.google.com/', null],
    ['facebook', 'https://l.facebook.com/', null],
    [null, 'https://notchatgpt.com/', null],
    [null, 'https://www.microsoft.com/', null],
    [null, 'claude', null],
    [null, null, null],
]);

test('la fonte è utm_source, poi il sito di provenienza senza www, poi direct', function () {
    expect(Provenienza::fonte('Facebook', 'https://www.google.com/'))->toBe('facebook')
        ->and(Provenienza::fonte(null, 'https://www.google.com/search'))->toBe('google.com')
        ->and(Provenienza::fonte(null, null))->toBe('direct');
});

test('la registrazione salva la provenienza passata dal sito, anche dopo un errore di validazione e un giro dal login', function () {
    $this->get('/registrati?utm_source=chatgpt.com&utm_medium=referral&utm_campaign=aeo&sp_ref=' . urlencode('https://chatgpt.com/c/abc?q=segreto') . '&sp_lp=' . urlencode('/prova/?x=1'))->assertOk();

    // Errore di validazione, poi login e ritorno su /registrati senza parametri: la provenienza resta.
    registra(['password' => 'corta'])->assertSessionHasErrors('password');
    $this->get('/login')->assertOk();
    $this->get('/registrati')->assertOk();
    registra()->assertRedirect(route('registrati.carta'));

    $user = User::where('email', 'mario@agenzia.it')->first();
    $ok = SignupEvent::where('esito', 'SUCCESS')->sole();
    expect($ok->tenant_id)->toBe($user->tenant_id)
        ->and($ok->user_id)->toBe($user->id)
        ->and($ok->utm_source)->toBe('chatgpt.com')
        ->and($ok->utm_medium)->toBe('referral')
        ->and($ok->utm_campaign)->toBe('aeo')
        ->and($ok->first_referrer)->toBe('https://chatgpt.com/c/abc') // senza parametri
        ->and($ok->landing_path)->toBe('/prova/')
        ->and($ok->llm_source)->toBe('chatgpt');

    $fallito = SignupEvent::where('esito', 'INVALID')->sole();
    expect($fallito->reason)->toBe('password')->and($fallito->tenant_id)->toBeNull()->and($fallito->utm_source)->toBe('chatgpt.com');

    // Resta anche dov'era prima (la usano Conversions API e CRM).
    expect($user->tenant->getSetting('attribuzione.utm_source'))->toBe('chatgpt.com');
});

test('chi arriva diretto sulla registrazione porta il proprio referrer; fbclid segna l\'annuncio Meta', function () {
    $this->get('/registrati', ['Referer' => 'https://www.perplexity.ai/search?q=gestionale+sinistri'])->assertOk();
    registra()->assertRedirect();

    $e = SignupEvent::where('esito', 'SUCCESS')->sole();
    expect($e->first_referrer)->toBe('https://www.perplexity.ai/search')
        ->and($e->llm_source)->toBe('perplexity')
        ->and($e->landing_path)->toBe('login:/registrati')
        ->and($e->click_source)->toBeNull();

    auth()->logout();
    $this->flushSession();
    $this->get('/registrati?fbclid=ABC&utm_source=facebook&utm_content=P1')->assertOk();
    registra(['email' => 'altra@agenzia.it'])->assertRedirect();
    $e = SignupEvent::where('esito', 'SUCCESS')->latest('id')->first();
    expect($e->click_source)->toBe('meta')->and($e->utm_source)->toBe('facebook')->and($e->llm_source)->toBeNull();
});

test('email già usata e bot restano nel registro senza dati della persona', function () {
    User::factory()->create(['email' => 'mario@agenzia.it']);

    registra()->assertSessionHasErrors('email');
    registra(['email' => 'bot@agenzia.it', 'sito' => 'x'])->assertStatus(422);

    expect(SignupEvent::orderBy('id')->pluck('esito')->all())->toBe(['DUPLICATE', 'BOT'])
        ->and(json_encode(SignupEvent::all()->toArray()))->not->toContain('agenzia.it')->not->toContain('Mario');
});

test('GET /api/growth/stats: 503 senza token configurato, 401 con token sbagliato o assente', function () {
    config(['services.growth.stats_token' => null]);
    $this->getJson('/api/growth/stats')->assertStatus(503);
    $this->getJson('/api/growth/stats', ['Authorization' => 'Bearer qualsiasi'])->assertStatus(503);

    config(['services.growth.stats_token' => 'segreto-di-prova']);
    $this->getJson('/api/growth/stats')->assertStatus(401);
    $this->getJson('/api/growth/stats', ['Authorization' => 'Bearer sbagliato'])->assertStatus(401);
    $this->getJson('/api/growth/stats?token=segreto-di-prova')->assertStatus(401);
    $this->getJson('/api/growth/stats', ['Authorization' => 'Bearer segreto-di-prova'])->assertOk();
});

test('GET /api/growth/stats restituisce solo aggregati: fonti, LLM, imbuto, paganti; mai dati personali', function () {
    config(['services.growth.stats_token' => 'segreto-di-prova']);

    $nuova = function (string $nome, array $provenienza, array $billing = [], ?string $quando = null) {
        $t = Tenant::create(['name' => $nome]);
        $t->forceFill(['billing_mode' => 'stripe', ...$billing])->save();
        $u = User::factory()->create(['tenant_id' => $t->id, 'role' => 'tenant-admin', 'name' => 'Persona Riservata', 'email' => strtolower(str_replace(' ', '', $nome)) . '@riservato.it']);
        $e = SignupEvent::create([...Provenienza::colonne($provenienza), 'esito' => 'SUCCESS', 'tenant_id' => $t->id, 'user_id' => $u->id]);
        if ($quando) {
            DB::table('signup_events')->where('id', $e->id)->update(['created_at' => now()->modify($quando)]);
        }

        return $t;
    };

    // Nel periodo: una da ChatGPT che paga, una da Facebook in prova con un sinistro, una diretta ferma.
    $nuova('Agenzia Segreta Uno', ['utm_source' => 'chatgpt.com', 'utm_campaign' => 'aeo'], ['subscription_status' => 'active', 'stripe_subscription_id' => 'sub_1', 'first_paid_at' => now()]);
    $prova = $nuova('Agenzia Segreta Due', ['utm_source' => 'facebook', 'utm_campaign' => 'C1', 'fbclid' => 'X'], ['subscription_status' => 'trialing', 'stripe_subscription_id' => 'sub_2']);
    DB::table('pratiche')->insert(['tenant_id' => $prova->id, 'utente_creatore_id' => User::where('tenant_id', $prova->id)->value('id'), 'created_at' => now(), 'updated_at' => now()]);
    $nuova('Agenzia Segreta Tre', []);
    // Fuori periodo: da Google, pagante da tempo.
    $nuova('Agenzia Segreta Quattro', ['first_referrer' => 'https://www.google.com/'], ['subscription_status' => 'active', 'stripe_subscription_id' => 'sub_4', 'first_paid_at' => now()->subDays(200)], '-100 days');
    // Creata da noi dopo una demo (nessuna registrazione), pagante; una fatturata a parte; una demo che non conta.
    Tenant::create(['name' => 'Agenzia Manuale'])->forceFill(['billing_mode' => 'stripe', 'subscription_status' => 'past_due', 'stripe_subscription_id' => 'sub_5'])->save();
    Tenant::create(['name' => 'Agenzia Esterna'])->forceFill(['billing_mode' => 'esterno', 'price_monthly_cents' => 5000])->save();
    Tenant::create(['name' => 'Demo', 'settings' => ['demo' => true]])->forceFill(['billing_mode' => 'stripe', 'subscription_status' => 'active', 'stripe_subscription_id' => 'sub_6'])->save();
    // Tentativi falliti: non contano.
    SignupEvent::create(['esito' => 'INVALID', 'utm_source' => 'facebook']);

    $json = $this->getJson('/api/growth/stats?days=30', ['Authorization' => 'Bearer segreto-di-prova'])->assertOk()
        ->assertJsonStructure(['product', 'days', 'since', 'until', 'generatedAt',
            'signups' => ['total', 'bySource' => [['source', 'count']], 'byCampaign' => [['campaign', 'count']]],
            'llm' => ['total', 'bySource' => [['source', 'count']]],
            'funnel' => [['step', 'label', 'count']],
            'paying' => ['total', 'newInPeriod', 'bySource' => [['source', 'count']]],
        ])->json();

    expect($json['product'])->toBe('sinistropro')->and($json['days'])->toBe(30)
        ->and($json['signups']['total'])->toBe(3)
        ->and(collect($json['signups']['bySource'])->pluck('count', 'source')->all())->toEqualCanonicalizing(['chatgpt.com' => 1, 'facebook' => 1, 'direct' => 1])
        ->and(collect($json['signups']['byCampaign'])->pluck('count', 'campaign')->all())->toEqualCanonicalizing(['aeo' => 1, 'C1' => 1])
        ->and($json['llm'])->toBe(['total' => 1, 'bySource' => [['source' => 'chatgpt', 'count' => 1]]])
        ->and(collect($json['funnel'])->pluck('count', 'step')->all())->toBe(['signup' => 3, 'card_added' => 2, 'trial_started' => 2, 'first_claim_created' => 1, 'paying' => 1])
        ->and($json['paying']['total'])->toBe(3)
        ->and($json['paying']['newInPeriod'])->toBe(1)
        ->and($json['paying']['externallyBilled'])->toBe(1)
        ->and(collect($json['paying']['bySource'])->pluck('count', 'source')->all())->toEqualCanonicalizing(['chatgpt.com' => 1, 'google.com' => 1, 'manual' => 1]);

    // Nessun dato personale: né email, né nomi di persone o agenzie, né id.
    $testo = json_encode($json);
    expect($testo)->not->toContain('riservato.it')->not->toContain('Riservata')->not->toContain('Segreta')->not->toContain('Manuale')->not->toContain('@');

    // days fuori scala viene riportato nei limiti; senza days vale 30.
    expect($this->getJson('/api/growth/stats?days=9999', ['Authorization' => 'Bearer segreto-di-prova'])->json('days'))->toBe(365)
        ->and($this->getJson('/api/growth/stats?days=abc', ['Authorization' => 'Bearer segreto-di-prova'])->json('days'))->toBe(30)
        ->and($this->getJson('/api/growth/stats?days=365', ['Authorization' => 'Bearer segreto-di-prova'])->json('signups.total'))->toBe(4);
});

test('il primo passaggio a pagante resta in first_paid_at (la prova non conta)', function () {
    $t = Tenant::create(['name' => 'Agenzia Stripe']);
    $t->forceFill(['billing_mode' => 'stripe'])->save();
    $sub = fn (string $status) => (object) ['id' => 'sub_1', 'customer' => 'cus_1', 'status' => $status, 'cancel_at_period_end' => false, 'cancel_at' => null,
        'items' => (object) ['data' => [(object) ['current_period_end' => now()->addMonth()->timestamp, 'price' => (object) ['recurring' => (object) ['interval' => 'month']]]]]];

    $billing = app(StripeBilling::class);
    $billing->syncSubscription($t, $sub('trialing'));
    expect($t->fresh()->first_paid_at)->toBeNull();

    $this->travel(30)->days();
    $billing->syncSubscription($t->fresh(), $sub('active'));
    $prima = $t->fresh()->first_paid_at;
    expect($prima)->not->toBeNull();

    $this->travel(30)->days();
    $billing->syncSubscription($t->fresh(), $sub('active'));
    expect($t->fresh()->first_paid_at->eq($prima))->toBeTrue();
});

test('la pagina Provenienza è solo del superadmin e mostra fonti e ultimi tentativi', function () {
    $tenant = Tenant::create(['name' => 'Agenzia Rossi']);
    $admin = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'tenant-admin']);
    $superadmin = User::factory()->create(['tenant_id' => null, 'role' => 'superadmin']);
    SignupEvent::create([...Provenienza::colonne(['utm_source' => 'perplexity', 'landing_path' => '/prova/']), 'esito' => 'SUCCESS', 'tenant_id' => $tenant->id]);

    $this->get('/superadmin/provenienza')->assertRedirect('/login');
    $this->actingAs($admin)->get('/superadmin/provenienza')->assertForbidden();

    $this->actingAs($superadmin)->get('/superadmin/provenienza?days=7')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Superadmin/Provenienza')
            ->where('days', 7)
            ->where('stats.signups.total', 1)
            ->where('stats.llm.bySource.0.source', 'perplexity')
            ->where('tentativi.0.tenant.name', 'Agenzia Rossi')
            ->where('tentativi.0.fonte', 'perplexity')
            ->where('tentativi.0.pagina', '/prova/'));
});

test('ritorno dal link di pagamento: la pagina Grazie riceve l\'evento di prova o di pagamento una sola volta', function () {
    $t = Tenant::create(['name' => 'Agenzia Link']);
    $t->forceFill(['billing_mode' => 'stripe', 'subscription_status' => 'trialing', 'stripe_subscription_id' => 'sub_1', 'subscription_ends_at' => now()->addDays(30)])->save();
    config(['services.stripe.secret' => null]);

    $url = \Illuminate\Support\Facades\URL::signedRoute('paga.grazie', $t);
    $this->get($url . '&session_id=cs_1')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('traccia.canonico', 'trial_started')->where('traccia.eventID', "sp-prova-{$t->id}")->where('traccia.anche.0.canonico', 'card_added'));
    // Pagina riaperta senza ritorno da Stripe: nessun evento.
    $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('traccia', null));

    $t->forceFill(['subscription_status' => 'active', 'subscription_interval' => 'month'])->save();
    $this->get($url . '&session_id=cs_1')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('traccia.canonico', 'payment_completed')->where('traccia.event', 'Purchase')->where('traccia.params.currency', 'EUR'));
});
