<?php

use App\Models\{Allegato, Cliente, Contatto, DocumentCategory, Pratica, PraticaNota, Tenant, TenantStatus, User};
use Illuminate\Support\Facades\Storage;

// Email dal sinistro a chi si vuole, note modificabili, tutti gli allegati in uno ZIP.

beforeEach(function () {
    $this->tenant = Tenant::create(['name' => 'Agenzia']);
    $stato = TenantStatus::create(['tenant_id' => $this->tenant->id, 'name' => 'Aperto', 'color' => '#000', 'order' => 0, 'is_initial' => true]);
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'tenant-admin']);
    $this->utente = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'user']);
    $cliente = Cliente::create(['tenant_id' => $this->tenant->id, 'nome' => 'Anna Bianchi', 'email' => 'anna@example.com; Anna@Example.com']);
    $this->pratica = Pratica::create(['tenant_id' => $this->tenant->id, 'utente_creatore_id' => $this->admin->id, 'cliente_id' => $cliente->id, 'current_status_id' => $stato->id]);
});

test('scrivendo dal sinistro si sceglie tra cliente, studio peritale e amministratore; il resto della rubrica si cerca', function () {
    $studio = Contatto::create(['tenant_id' => $this->tenant->id, 'nome' => 'Studio Rossi', 'email' => 'studio@rossi.it', 'tags' => ['studio peritale'], 'is_active' => true]);
    $amm = Contatto::create(['tenant_id' => $this->tenant->id, 'nome' => 'Amm. Verdi', 'email' => 'verdi@condominio.it', 'tags' => ['amministratore di condominio'], 'is_active' => true]);
    Contatto::create(['tenant_id' => $this->tenant->id, 'nome' => 'Altro perito', 'email' => 'altro@periti.it', 'tags' => ['perito'], 'is_active' => true]);
    Contatto::create(['tenant_id' => $this->tenant->id, 'nome' => 'Spento', 'email' => 'spento@x.it', 'tags' => ['perito'], 'is_active' => false]);
    $estranea = Tenant::create(['name' => 'Estranea']);
    Contatto::create(['tenant_id' => $estranea->id, 'nome' => 'Di altri', 'email' => 'altri@x.it', 'tags' => ['perito'], 'is_active' => true]);
    $this->pratica->update(['contatti' => ['studio peritale' => $studio->id, 'amministratore di condominio' => $amm->id]]);

    $r = $this->actingAs($this->admin)->getJson("/pratiche/{$this->pratica->id}/email")->assertOk();

    expect($r->json('destinatari'))->toBe([
        ['label' => 'Cliente', 'nome' => 'Anna Bianchi', 'email' => 'anna@example.com'],
        ['label' => 'Studio peritale', 'nome' => 'Studio Rossi', 'email' => 'studio@rossi.it'],
        ['label' => 'Amministratore di condominio', 'nome' => 'Amm. Verdi', 'email' => 'verdi@condominio.it'],
    ]);
    expect(collect($r->json('rubrica'))->pluck('email')->all())->toBe(['altro@periti.it']);
});

test('la nota si modifica: autore o amministratore sì, altri no', function () {
    $nota = PraticaNota::create(['tenant_id' => $this->tenant->id, 'pratica_id' => $this->pratica->id, 'user_id' => $this->utente->id, 'nota' => 'Prima']);
    $altro = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'user']);

    $this->actingAs($altro)->patch("/pratiche/{$this->pratica->id}/note/{$nota->id}", ['nota' => 'No'])->assertForbidden();
    $this->actingAs($this->utente)->patch("/pratiche/{$this->pratica->id}/note/{$nota->id}", ['nota' => 'Corretta'])->assertRedirect();
    expect($nota->fresh()->nota)->toBe('Corretta');
    $this->actingAs($this->admin)->patch("/pratiche/{$this->pratica->id}/note/{$nota->id}", ['nota' => ''])->assertSessionHasErrors('nota');
    $this->actingAs($this->admin)->patch("/pratiche/{$this->pratica->id}/note/{$nota->id}", ['nota' => 'Dall\'admin'])->assertRedirect();
    expect($nota->fresh()->nota)->toBe('Dall\'admin');

    // Nota di un altro sinistro passata con questo sinistro: no.
    $altra = Pratica::create(['tenant_id' => $this->tenant->id, 'utente_creatore_id' => $this->admin->id, 'cliente_id' => $this->pratica->cliente_id]);
    $this->patch("/pratiche/{$altra->id}/note/{$nota->id}", ['nota' => 'X'])->assertForbidden();
});

test('tutti gli allegati in uno ZIP, una cartella per categoria, nomi uguali non si sovrascrivono', function () {
    Storage::fake('s3');
    $cai = DocumentCategory::create(['name' => 'CAI']);
    foreach ([['a.pdf', $cai->id, 'uno'], ['a.pdf', $cai->id, 'due'], ['foto/1.jpg', null, 'tre']] as $i => [$nome, $cat, $contenuto]) {
        Storage::disk('s3')->put("k$i", $contenuto);
        Allegato::create(['tenant_id' => $this->tenant->id, 'pratica_id' => $this->pratica->id, 'nome_file' => $nome, 's3_key' => "k$i", 'document_category_id' => $cat]);
    }
    Allegato::create(['tenant_id' => $this->tenant->id, 'pratica_id' => $this->pratica->id, 'nome_file' => 'perso.pdf', 's3_key' => 'non-esiste']);

    $r = $this->actingAs($this->utente)->get("/pratiche/{$this->pratica->id}/allegati/zip")->assertOk();

    $zip = new ZipArchive;
    $zip->open($r->baseResponse->getFile()->getPathname());
    expect($zip->getFromName('CAI/a.pdf'))->toBe('uno')
        ->and($zip->getFromName('CAI/a (2).pdf'))->toBe('due')
        ->and($zip->getFromName('Altri documenti/foto_1.jpg'))->toBe('tre')
        ->and($zip->getFromName('LEGGIMI - file non trovati.txt'))->toContain('perso.pdf');
    $zip->close();

    // Un'altra agenzia non scarica.
    $estranea = Tenant::create(['name' => 'Estranea']);
    $this->actingAs(User::factory()->create(['tenant_id' => $estranea->id, 'role' => 'tenant-admin']))
        ->get("/pratiche/{$this->pratica->id}/allegati/zip")->assertNotFound();
});
