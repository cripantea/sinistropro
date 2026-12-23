<?php

use App\Models\{Cliente, Contatto, Tenant, User, WhatsappConversation, WhatsappSession};

// "Cerca o inizia una nuova chat" come WhatsApp Web: nomi della rubrica, ricerca clienti/contatti, chat con un numero nuovo.

beforeEach(function () {
    $this->tenant = Tenant::create(['name' => 'Agenzia']);
    $this->altro = Tenant::create(['name' => 'Altra agenzia']);
    $this->user = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'tenant-admin']);
    WhatsappSession::create(['tenant_id' => $this->tenant->id, 'status' => 'active', 'waba_id' => 'W1', 'phone_number_id' => 'P1']);
    Cliente::create(['tenant_id' => $this->tenant->id, 'nome' => 'Mario Rossi', 'telefono' => '333 111 2222']);
    Contatto::create(['tenant_id' => $this->tenant->id, 'nome' => 'Studio Bianchi', 'tags' => ['perito'], 'telefono' => '+39 340-999-8888', 'is_active' => true]);
    Cliente::create(['tenant_id' => $this->altro->id, 'nome' => 'Mario Segreto', 'telefono' => '333 777 0000']);
});

test('le chat mostrano il nome del cliente o del contatto salvato', function () {
    WhatsappConversation::create(['tenant_id' => $this->tenant->id, 'phone_number' => '393331112222', 'contact_name' => 'mario82']);
    WhatsappConversation::create(['tenant_id' => $this->tenant->id, 'phone_number' => '393409998888']);
    WhatsappConversation::create(['tenant_id' => $this->tenant->id, 'phone_number' => '393500000000', 'contact_name' => 'Profilo WA']);

    $nomi = collect($this->actingAs($this->user)->getJson('/whatsapp/conversations')->assertOk()->json('conversations'))->pluck('contactName', 'phoneNumber');

    expect($nomi->all())->toBe(['393331112222' => 'Mario Rossi', '393409998888' => 'Studio Bianchi', '393500000000' => 'Profilo WA']);
});

test('la ricerca trova clienti e contatti per nome o numero, solo della propria agenzia', function () {
    $this->actingAs($this->user);

    expect($this->getJson('/whatsapp/cerca?q=mario')->json('risultati'))->toBe([['tipo' => 'cliente', 'nome' => 'Mario Rossi', 'telefono' => '393331112222']]);
    // Numero scritto con il prefisso e senza spazi: trova anche quelli salvati con spazi o trattini.
    expect($this->getJson('/whatsapp/cerca?q=%2B393409998888')->json('risultati.0.nome'))->toBe('Studio Bianchi');
    expect($this->getJson('/whatsapp/cerca?q=1112')->json('risultati.0.nome'))->toBe('Mario Rossi');
    // Due cifre bastano, come su WhatsApp.
    expect(collect($this->getJson('/whatsapp/cerca?q=99')->json('risultati'))->pluck('nome')->all())->toBe(['Studio Bianchi']);
    expect($this->getJson('/whatsapp/cerca?q=Segreto')->json('risultati'))->toBe([]);
    expect($this->getJson('/whatsapp/cerca?q=m')->json('risultati'))->toBe([]);
});

test('nuova chat: si apre con un numero mai scritto, senza doppioni, col nome della rubrica', function () {
    $this->actingAs($this->user);

    $c = $this->postJson('/whatsapp/conversations', ['telefono' => '389 654 2866'])->assertOk()->json('conversation');
    expect($c['phoneNumber'])->toBe('393896542866');

    // Stesso numero scritto diverso: stessa chat.
    expect($this->postJson('/whatsapp/conversations', ['telefono' => '+39 389-654-2866'])->json('conversation.id'))->toBe($c['id']);
    expect(WhatsappConversation::where('phone_number', '393896542866')->count())->toBe(1);

    // Numero di un cliente: la chat prende il suo nome.
    expect($this->postJson('/whatsapp/conversations', ['telefono' => '3331112222'])->json('conversation.contactName'))->toBe('Mario Rossi');

    $this->postJson('/whatsapp/conversations', ['telefono' => '123'])->assertStatus(422);
    expect(WhatsappConversation::where('tenant_id', $this->altro->id)->count())->toBe(0);
});

test('gli esterni non cercano in rubrica né aprono chat, e non vedono i nomi dei contatti', function () {
    $esterno = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'external']);
    WhatsappConversation::create(['tenant_id' => $this->tenant->id, 'phone_number' => '393409998888']);
    $this->actingAs($esterno);

    $this->getJson('/whatsapp/cerca?q=studio')->assertForbidden();
    $this->postJson('/whatsapp/conversations', ['telefono' => '3896542866'])->assertForbidden();
    expect($this->getJson('/whatsapp/conversations')->json('conversations.0.contactName'))->toBeNull();
});
