<?php

use App\Models\{Cliente, Pratica, Tenant, TenantStatus, User};
use App\Support\BlocchiSinistro;
use Inertia\Testing\AssertableInertia as Assert;

// Impostazioni → Pagina sinistro: ordine e visibilità dei blocchi della pagina del sinistro, per agenzia.

function agenziaConSinistro(array $attr = []): array
{
    $tenant = Tenant::forceCreate(['name' => 'Agenzia Blocchi', ...$attr]);
    $stato = TenantStatus::create(['tenant_id' => $tenant->id, 'name' => 'Aperto', 'color' => '#000000', 'order' => 0, 'is_initial' => true]);
    $admin = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'tenant-admin']);
    $cliente = Cliente::create(['tenant_id' => $tenant->id, 'nome' => 'Mario Rossi']);
    $pratica = Pratica::create(['tenant_id' => $tenant->id, 'utente_creatore_id' => $admin->id, 'cliente_id' => $cliente->id, 'current_status_id' => $stato->id]);

    return [$tenant, $admin, $pratica];
}

function chiavi(array $blocchi): array
{
    return array_column($blocchi, 'chiave');
}

test('senza scelta: ordine predefinito e tutti visibili, nella pagina del sinistro', function () {
    [$tenant, $admin, $pratica] = agenziaConSinistro();

    $this->actingAs($admin)->get("/pratiche/{$pratica->id}")->assertOk()
        ->assertInertia(fn (Assert $p) => $p->component('Pratiche/Show')
            ->where('blocchi', fn ($b) => chiavi(collect($b)->all()) === array_keys(BlocchiSinistro::ELENCO)
                && collect($b)->every(fn ($r) => $r['visibile'] === true)));

    expect($tenant->fresh()->blocchi_sinistro)->toBeNull();
});

test('l\'amministratore cambia ordine e nasconde un blocco; la pagina del sinistro lo segue', function () {
    [$tenant, $admin, $pratica] = agenziaConSinistro();
    $ordine = ['cliente', 'stato', 'note', 'campi', 'contatti', 'allegati', 'moduli', 'email', 'whatsapp'];

    $this->actingAs($admin)->get('/impostazioni/pagina-sinistro')->assertOk()
        ->assertInertia(fn (Assert $p) => $p->component('Impostazioni/PaginaSinistro')->has('blocchi', 9)->has('predefiniti', 9));

    $this->post('/impostazioni/pagina-sinistro', ['blocchi' => array_map(fn ($c) => ['chiave' => $c, 'visibile' => $c !== 'whatsapp'], $ordine)])
        ->assertSessionHasNoErrors();

    $salvati = $tenant->fresh()->blocchi_sinistro;
    expect(chiavi($salvati))->toBe($ordine)
        ->and(collect($salvati)->firstWhere('chiave', 'whatsapp')['visibile'])->toBeFalse();

    $this->get("/pratiche/{$pratica->id}")->assertInertia(fn (Assert $p) => $p
        ->where('blocchi', fn ($b) => chiavi(collect($b)->all()) === $ordine
            && collect($b)->firstWhere('chiave', 'whatsapp')['visibile'] === false));
});

test('tornare all\'ordine predefinito salva null; le altre agenzie non cambiano', function () {
    [$tenant, $admin] = agenziaConSinistro();
    [$altra] = agenziaConSinistro(['name' => 'Altra']);

    $this->actingAs($admin)->post('/impostazioni/pagina-sinistro', ['blocchi' => BlocchiSinistro::normalizza(null)])->assertSessionHasNoErrors();

    expect($tenant->fresh()->blocchi_sinistro)->toBeNull()
        ->and($altra->fresh()->blocchi_sinistro)->toBeNull();
});

test('stato e avviso restano sempre visibili; blocchi sconosciuti rifiutati; i blocchi mancanti vanno in coda', function () {
    [$tenant, $admin] = agenziaConSinistro();

    $this->actingAs($admin)->post('/impostazioni/pagina-sinistro', ['blocchi' => [['chiave' => 'inventato', 'visibile' => true]]])
        ->assertSessionHasErrors('blocchi.0.chiave');

    $this->post('/impostazioni/pagina-sinistro', ['blocchi' => [['chiave' => 'allegati', 'visibile' => true], ['chiave' => 'stato', 'visibile' => false]]])
        ->assertSessionHasNoErrors();

    $blocchi = $tenant->fresh()->blocchiSinistro();
    expect(chiavi($blocchi))->toBe(['allegati', 'stato', 'cliente', 'note', 'campi', 'contatti', 'moduli', 'email', 'whatsapp'])
        ->and(collect($blocchi)->firstWhere('chiave', 'stato')['visibile'])->toBeTrue();
});

test('un collaboratore non può cambiare la pagina del sinistro', function () {
    [$tenant] = agenziaConSinistro();
    $collab = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'user']);

    $this->actingAs($collab)->post('/impostazioni/pagina-sinistro', ['blocchi' => BlocchiSinistro::normalizza(null)])->assertForbidden();
    expect($tenant->fresh()->blocchi_sinistro)->toBeNull();
});

test('la migrazione mette gli Allegati sopra i Moduli per Infortunistica Milano e lascia le altre agenzie invariate', function () {
    $infort = Tenant::forceCreate(['id' => 11, 'name' => 'infortunistica milano']);
    $assiponte = Tenant::forceCreate(['id' => 10, 'name' => 'Assiponte']);
    $infort->forceFill(['blocchi_sinistro' => null])->save();

    $migrazione = require database_path('migrations/2026_12_09_000001_tenants_blocchi_sinistro.php');
    $migrazione->down();
    $migrazione->up();

    $chiaviInfort = chiavi($infort->fresh()->blocchiSinistro());
    expect(array_search('allegati', $chiaviInfort))->toBeLessThan(array_search('moduli', $chiaviInfort))
        ->and($assiponte->fresh()->blocchi_sinistro)->toBeNull();
});
