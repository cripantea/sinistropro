<?php

use App\Models\{Cliente, Pratica, Tenant, TenantStatus, User};

// Pacchetto PDF del sinistro: mostra il numero sinistro dell'agenzia, non l'id interno.

test('il pacchetto PDF usa il numero sinistro scelto in Impostazioni, altrimenti l\'id', function () {
    $tenant = Tenant::create(['name' => 'Agenzia Pdf', 'settings' => ['custom_fields_schema' => [['name' => 'numero_sinistro', 'label' => 'N. sinistro', 'type' => 'text']]]]);
    $stato = TenantStatus::create(['tenant_id' => $tenant->id, 'name' => 'Aperto', 'color' => '#000000', 'order' => 0, 'is_initial' => true]);
    $admin = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'tenant-admin']);
    $cliente = Cliente::create(['tenant_id' => $tenant->id, 'nome' => 'Anna Bianchi']);
    $pratica = Pratica::create(['tenant_id' => $tenant->id, 'utente_creatore_id' => $admin->id, 'cliente_id' => $cliente->id, 'current_status_id' => $stato->id, 'custom_fields' => ['numero_sinistro' => 'SX 2026/4455']]);

    $this->actingAs($admin);
    $html = fn () => view('pdf.pratica', ['pratica' => Pratica::find($pratica->id)->load('tenant')])->render();

    expect($html())->toContain('Sinistro #'.$pratica->id);

    $tenant->update(['settings' => [...$tenant->settings, 'numero_sinistro_campo' => 'numero_sinistro']]);
    Pratica::dimenticaCampoNumero();

    expect($html())->toContain('Sinistro SX 2026/4455')->not->toContain('Sinistro #'.$pratica->id);

    $this->get("/pratiche/{$pratica->id}/export-pdf")->assertOk()
        ->assertHeader('content-disposition', 'attachment; filename=sinistro-SX-2026-4455-'.now()->format('Y-m-d').'.pdf');
});

test('il pacchetto PDF mostra il nome del cliente e la compagnia', function () {
    $tenant = Tenant::create(['name' => 'Agenzia Pdf']);
    $stato = TenantStatus::create(['tenant_id' => $tenant->id, 'name' => 'Aperto', 'color' => '#000000', 'order' => 0, 'is_initial' => true]);
    $admin = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'tenant-admin']);
    $cliente = Cliente::create(['tenant_id' => $tenant->id, 'nome' => 'Leonardo Minzoturo']);
    $pratica = Pratica::create(['tenant_id' => $tenant->id, 'utente_creatore_id' => $admin->id, 'cliente_id' => $cliente->id, 'current_status_id' => $stato->id, 'compagnia' => 'Generali']);

    $this->actingAs($admin);
    $html = fn () => view('pdf.pratica', ['pratica' => Pratica::find($pratica->id)->load('tenant')])->render();

    expect($html())->toContain('Cliente')->toContain('Leonardo Minzoturo')
        ->toContain('Compagnia')->toContain('Generali');

    $pratica->update(['compagnia' => null]);
    expect($html())->toContain('Leonardo Minzoturo')->not->toContain('Generali');

    $this->get("/pratiche/{$pratica->id}/export-pdf")->assertOk();
});

test('solo le agenzie abilitate vedono il liquidatore nel pacchetto PDF', function () {
    $tenant = Tenant::create(['name' => 'Agenzia Prova']);
    $stato = TenantStatus::create(['tenant_id' => $tenant->id, 'name' => 'Aperto', 'color' => '#000000', 'order' => 0, 'is_initial' => true]);
    $admin = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'tenant-admin']);
    $cliente = Cliente::create(['tenant_id' => $tenant->id, 'nome' => 'Mario Rossi']);
    $liq = \App\Models\Contatto::create(['tenant_id' => $tenant->id, 'nome' => 'Paolo Verdi', 'tags' => ['liquidatore'], 'telefono' => '3331112222', 'email' => 'paolo@compagnia.it', 'is_active' => true]);
    $pratica = Pratica::create(['tenant_id' => $tenant->id, 'utente_creatore_id' => $admin->id, 'cliente_id' => $cliente->id, 'current_status_id' => $stato->id, 'compagnia' => 'Generali', 'contatti' => ['liquidatore' => $liq->id]]);

    $this->actingAs($admin);
    $html = fn () => view('pdf.pratica', \App\Http\Controllers\PdfExportController::datiVista(Pratica::find($pratica->id)->load('tenant')))->render();

    expect($html())->toContain('Mario Rossi')->not->toContain('Liquidatore')->not->toContain('Paolo Verdi');

    config(['agenzie.'.$tenant->id => ['pdf_liquidatore' => true]]);

    expect($html())->toContain('Liquidatore')->toContain('Paolo Verdi')
        ->toContain('3331112222')->toContain('paolo@compagnia.it');

    $this->get("/pratiche/{$pratica->id}/export-pdf")->assertOk();
});

test('Infortunistica Milano: data del sinistro compilata nella scheda e mostrata nei Dati Principali del PDF', function () {
    // Tenant con l'id di Infortunistica Milano, così vale la config/agenzie.php reale.
    $tenant = Tenant::forceCreate(['id' => 11, 'name' => 'Infortunistica Milano', 'settings' => ['custom_fields_schema' => [
        ['name' => 'numero_sinistro_compagnia', 'label' => 'Numero sinistro compagnia', 'type' => 'text'],
        ['name' => 'data_accadimento_sinistro', 'label' => 'Data Sinistro', 'type' => 'date'],
    ]]]);
    $stato = TenantStatus::create(['tenant_id' => $tenant->id, 'name' => 'Aperto', 'color' => '#000000', 'order' => 0, 'is_initial' => true]);
    $admin = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'tenant-admin']);
    $cliente = Cliente::create(['tenant_id' => $tenant->id, 'nome' => 'Mario Rossi']);
    $pratica = Pratica::create(['tenant_id' => $tenant->id, 'utente_creatore_id' => $admin->id, 'cliente_id' => $cliente->id, 'current_status_id' => $stato->id]);

    $this->actingAs($admin);
    $html = fn () => view('pdf.pratica', \App\Http\Controllers\PdfExportController::datiVista(Pratica::find($pratica->id)->load('tenant')))->render();

    // Senza data: la riga c'è, con il trattino.
    expect($html())->toContain('Data del sinistro')->not->toContain('14/03/2026');

    // L'utente compila la data nella scheda del sinistro.
    $this->put("/pratiche/{$pratica->id}", ['custom_fields' => ['data_accadimento_sinistro' => '2026-03-14']])->assertSessionHasNoErrors();
    expect(Pratica::find($pratica->id)->custom_fields['data_accadimento_sinistro'])->toBe('2026-03-14');

    expect($html())->toContain('Data del sinistro')->toContain('14/03/2026');
    $this->get("/pratiche/{$pratica->id}/export-pdf")->assertOk();
});

test('Infortunistica Milano: se il campo data ha un altro nome, vale il primo campo data con "sinistro" nell\'etichetta', function () {
    $tenant = Tenant::forceCreate(['id' => 11, 'name' => 'Infortunistica Milano', 'settings' => ['custom_fields_schema' => [
        ['name' => 'data_perizia', 'label' => 'Data perizia', 'type' => 'date'],
        ['name' => 'data_del_sinistro', 'label' => 'Data del sinistro', 'type' => 'date'],
    ]]]);
    $stato = TenantStatus::create(['tenant_id' => $tenant->id, 'name' => 'Aperto', 'color' => '#000000', 'order' => 0, 'is_initial' => true]);
    $admin = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'tenant-admin']);
    $pratica = Pratica::create(['tenant_id' => $tenant->id, 'utente_creatore_id' => $admin->id, 'current_status_id' => $stato->id,
        'custom_fields' => ['data_perizia' => '2026-05-01', 'data_del_sinistro' => '2026-04-02']]);

    $this->actingAs($admin);
    $dati = \App\Http\Controllers\PdfExportController::datiVista(Pratica::find($pratica->id)->load('tenant'));

    expect($dati['dataSinistro'])->toBe('02/04/2026');
});

test('le altre agenzie non hanno la riga data del sinistro nel PDF, anche con un campo data sinistro', function () {
    $tenant = Tenant::create(['name' => 'Altra Agenzia', 'settings' => ['custom_fields_schema' => [
        ['name' => 'data_accadimento_sinistro', 'label' => 'Data Sinistro', 'type' => 'date'],
    ]]]);
    $stato = TenantStatus::create(['tenant_id' => $tenant->id, 'name' => 'Aperto', 'color' => '#000000', 'order' => 0, 'is_initial' => true]);
    $admin = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'tenant-admin']);
    $pratica = Pratica::create(['tenant_id' => $tenant->id, 'utente_creatore_id' => $admin->id, 'current_status_id' => $stato->id,
        'custom_fields' => ['data_accadimento_sinistro' => '2026-03-14']]);

    $this->actingAs($admin);
    $dati = \App\Http\Controllers\PdfExportController::datiVista(Pratica::find($pratica->id)->load('tenant'));

    expect($dati['dataSinistro'])->toBeNull();
    expect(view('pdf.pratica', $dati)->render())->not->toContain('Data del sinistro');
});

test('Infortunistica Milano: nome e cognome della persona (dalle etichette) sotto il cliente nel PDF, solo se c\'è', function () {
    $tenant = Tenant::forceCreate(['id' => 11, 'name' => 'Infortunistica Milano']);
    $stato = TenantStatus::create(['tenant_id' => $tenant->id, 'name' => 'Aperto', 'color' => '#000000', 'order' => 0, 'is_initial' => true]);
    $admin = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'tenant-admin']);
    $cliente = Cliente::create(['tenant_id' => $tenant->id, 'nome' => 'CARROZZERIA PROVA SAS']);
    $pratica = Pratica::create(['tenant_id' => $tenant->id, 'utente_creatore_id' => $admin->id, 'cliente_id' => $cliente->id, 'current_status_id' => $stato->id]);

    $this->actingAs($admin);
    $html = fn () => view('pdf.pratica', \App\Http\Controllers\PdfExportController::datiVista(Pratica::find($pratica->id)->load('tenant')))->render();

    // Senza etichette: nessuna riga.
    expect($html())->toContain('CARROZZERIA PROVA SAS')->not->toContain('Nome e cognome');

    $pratica->update(['tags' => ['ROSSI MARIO']]);
    expect($html())->toContain('Nome e cognome')->toContain('ROSSI MARIO');

    $this->get("/pratiche/{$pratica->id}/export-pdf")->assertOk();
});

test('le altre agenzie non hanno la riga nome e cognome nel PDF, anche con etichette', function () {
    $tenant = Tenant::create(['name' => 'Altra Agenzia']);
    $stato = TenantStatus::create(['tenant_id' => $tenant->id, 'name' => 'Aperto', 'color' => '#000000', 'order' => 0, 'is_initial' => true]);
    $admin = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'tenant-admin']);
    $pratica = Pratica::create(['tenant_id' => $tenant->id, 'utente_creatore_id' => $admin->id, 'current_status_id' => $stato->id, 'tags' => ['urgente']]);

    $this->actingAs($admin);
    $dati = \App\Http\Controllers\PdfExportController::datiVista(Pratica::find($pratica->id)->load('tenant'));

    expect($dati['persona'])->toBeNull();
    expect(view('pdf.pratica', $dati)->render())->not->toContain('Nome e cognome');
});
