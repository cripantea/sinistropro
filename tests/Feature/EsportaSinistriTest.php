<?php

use App\Models\{Cliente, Contatto, Pratica, Tenant, TenantStatus, User};
use PhpOffice\PhpSpreadsheet\IOFactory;

test('esportazione Excel dei sinistri: solo per chi la ha in config, con i filtri della lista e solo i propri sinistri', function () {
    $tenant = Tenant::create(['name' => 'A', 'settings' => ['custom_fields_schema' => [
        ['name' => 'riserva', 'label' => 'Riserva', 'type' => 'number'],
        ['name' => 'numero_sinistro', 'label' => 'Numero sinistro', 'type' => 'text'],
    ]]]);
    $aperto = TenantStatus::create(['tenant_id' => $tenant->id, 'name' => 'Aperto', 'color' => '#000000', 'order' => 0, 'is_initial' => true]);
    $chiuso = TenantStatus::create(['tenant_id' => $tenant->id, 'name' => 'Chiuso', 'color' => '#000000', 'order' => 1, 'is_closed' => true]);
    $user = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'user']);
    $cliente = Cliente::create(['tenant_id' => $tenant->id, 'nome' => 'Condominio Casa E', 'email' => 'c@e.it']);
    $studio = Contatto::create(['tenant_id' => $tenant->id, 'nome' => 'Studio Magni', 'tags' => ['studio peritale'], 'is_active' => true]);
    Pratica::create(['tenant_id' => $tenant->id, 'utente_creatore_id' => $user->id, 'cliente_id' => $cliente->id, 'current_status_id' => $aperto->id,
        'custom_fields' => ['riserva' => '1250.5', 'numero_sinistro' => '=0814783'], 'contatti' => ['studio peritale' => $studio->id]]);
    Pratica::create(['tenant_id' => $tenant->id, 'utente_creatore_id' => $user->id, 'current_status_id' => $chiuso->id]);
    $altra = Tenant::create(['name' => 'B']);
    Pratica::create(['tenant_id' => $altra->id, 'utente_creatore_id' => $user->id, 'current_status_id' => $aperto->id]);

    config(['agenzie' => []]);
    $this->actingAs($user)->get('/pratiche')->assertInertia(fn ($p) => $p->where('esportaExcel', false));
    $this->get('/pratiche/esporta')->assertForbidden();

    config(["agenzie.{$tenant->id}.esporta_sinistri" => true]);
    $this->get('/pratiche')->assertInertia(fn ($p) => $p->where('esportaExcel', true));

    $leggi = function (string $url) {
        $file = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($file, $this->get($url)->assertOk()->streamedContent());

        return IOFactory::load($file)->getActiveSheet()->toArray(null, false, false);
    };

    $righe = $leggi("/pratiche/esporta?status_id={$aperto->id}");
    expect($righe)->toHaveCount(2);
    $riga = array_combine($righe[0], $righe[1]);
    expect($riga['Cliente'])->toBe('Condominio Casa E')
        ->and($riga['Email cliente'])->toBe('c@e.it')
        ->and($riga['Stato'])->toBe('Aperto')
        ->and($riga['Studio Peritale'])->toBe('Studio Magni')
        ->and($riga['Riserva'])->toBe(1250.5)
        ->and($riga['Numero sinistro'])->toBe('=0814783');

    expect($leggi('/pratiche/esporta'))->toHaveCount(3);
});

test('lista sinistri: "tutti tranne" questi stati e campo "diverso da", solo per chi li ha in config (vale anche per l\'Excel)', function () {
    $tenant = Tenant::create(['name' => 'A', 'settings' => ['custom_fields_schema' => [
        ['name' => 'perito', 'label' => 'Perito', 'type' => 'text'],
        ['name' => 'pagato', 'label' => 'Pagato', 'type' => 'boolean'],
    ]]]);
    $stato = fn ($n, $o) => TenantStatus::create(['tenant_id' => $tenant->id, 'name' => $n, 'color' => '#000000', 'order' => $o]);
    [$aperto, $chiuso, $archiviato] = [$stato('Aperto', 0), $stato('Chiuso', 1), $stato('Archiviato', 2)];
    $user = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'user']);
    $nuova = fn ($s, $cf) => Pratica::create(['tenant_id' => $tenant->id, 'utente_creatore_id' => $user->id, 'current_status_id' => $s->id, 'custom_fields' => $cf])->id;
    $a = $nuova($aperto, ['perito' => 'Rossi', 'pagato' => true]);
    $b = $nuova($aperto, ['perito' => 'Bianchi', 'pagato' => false]);
    $c = $nuova($aperto, []);
    $d = $nuova($chiuso, ['perito' => 'Rossi']);
    $e = $nuova($archiviato, []);

    $ids = fn (string $q) => collect($this->actingAs($user)->get('/pratiche?' . $q)->viewData('page')['props']['pratiche']['data'])->pluck('id')->sort()->values()->all();
    $escludi = "escludi_stati[]={$chiuso->id}&escludi_stati[]={$archiviato->id}";

    config(['agenzie' => []]);
    expect($ids($escludi))->toBe([$a, $b, $c, $d, $e])
        ->and($ids('filter_field=perito&filter_value=Rossi&filter_op=diverso'))->toBe([$a, $d]);

    config(["agenzie.{$tenant->id}" => ['filtri_esclusione' => true, 'esporta_sinistri' => true]]);
    expect($ids($escludi))->toBe([$a, $b, $c])
        ->and($ids('filter_field=perito&filter_value=Rossi&filter_op=diverso'))->toBe([$b, $c, $e])
        ->and($ids('filter_field=pagato&filter_value=true&filter_op=diverso'))->toBe([$b, $c, $d, $e])
        ->and($ids("filter_field=perito&filter_value=Rossi&filter_op=diverso&{$escludi}"))->toBe([$b, $c]);

    $file = tempnam(sys_get_temp_dir(), 'xlsx');
    file_put_contents($file, $this->get('/pratiche/esporta?' . $escludi)->assertOk()->streamedContent());
    expect(IOFactory::load($file)->getActiveSheet()->toArray())->toHaveCount(4);
});
