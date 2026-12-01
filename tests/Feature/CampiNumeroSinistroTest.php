<?php

use App\Models\{Pratica, Tenant, TenantStatus, User};

test('campi Numero e Sì/No del sinistro si salvano (0, 1, decimali, vuoto)', function () {
    $campo = fn ($n, $t) => ['name' => $n, 'label' => ucfirst($n), 'type' => $t];
    $tenant = Tenant::create(['name' => 'A', 'settings' => ['custom_fields_schema' => [$campo('riserva', 'number'), $campo('pagato', 'boolean'), $campo('note', 'text')]]]);
    $stato = TenantStatus::create(['tenant_id' => $tenant->id, 'name' => 'Aperto', 'color' => '#000000', 'order' => 0, 'is_initial' => true]);
    $user = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'user']);
    $p = Pratica::create(['tenant_id' => $tenant->id, 'utente_creatore_id' => $user->id, 'current_status_id' => $stato->id]);
    $salva = fn (array $c) => $this->actingAs($user)->putJson("/pratiche/{$p->id}", ['current_status_id' => $stato->id, 'custom_fields' => $c]);

    foreach ([[0, '0'], [1, '1'], [1250.5, '1250.5'], ['1250,50', '1250.50'], ['7', '7'], ['', null]] as [$dato, $atteso]) {
        $salva(['riserva' => $dato, 'pagato' => false, 'note' => 'ok'])->assertRedirect();
        expect($p->fresh()->custom_fields)->toBe(['riserva' => $atteso, 'pagato' => false, 'note' => 'ok']);
    }
    $salva(['riserva' => 1, 'pagato' => true, 'note' => ''])->assertRedirect();
    expect($p->fresh()->custom_fields['pagato'])->toBeTrue();

    $this->put("/pratiche/{$p->id}", ['current_status_id' => $stato->id, 'custom_fields' => ['riserva' => 'abc']])
        ->assertSessionHasErrors(['custom_fields.riserva' => 'Il campo "Riserva" deve essere un numero.']);
});
