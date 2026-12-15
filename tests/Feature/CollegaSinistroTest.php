<?php

use App\Models\{Cliente, EmailMessage, EmailThread, Pratica, Tenant, TenantStatus, User, Veicolo, WhatsappConversation, WhatsappMessage, WhatsappSession, WhatsappTemplate};
use App\Support\SinistriDelNumero;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\{Event, Http};

// Email e WhatsApp nel sinistro giusto quando lo stesso indirizzo/numero scrive per più sinistri
// (es. l'amministratore di più condomini): collegamento a mano, "togli", scelta del sinistro in chat.

beforeEach(function () {
    config(['services.fusionwa.base_url' => 'https://fusionwa.test', 'services.fusionwa.api_key' => 'k', 'services.fusionwa.api_secret' => 's']);
    $this->tenant = Tenant::create(['name' => 'Agenzia Condomini', 'settings' => [
        'custom_fields_schema' => [['name' => 'numero_sinistro', 'label' => 'N. sinistro compagnia', 'type' => 'text']],
        'numero_sinistro_campo' => 'numero_sinistro',
    ]]);
    $stato = TenantStatus::create(['tenant_id' => $this->tenant->id, 'name' => 'Aperto', 'color' => '#000000', 'order' => 0, 'is_initial' => true]);
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'tenant-admin']);
    $nuovo = fn (string $nome, string $numero, array $cliente = []) => Pratica::create([
        'tenant_id' => $this->tenant->id, 'utente_creatore_id' => $this->admin->id, 'current_status_id' => $stato->id,
        'cliente_id' => Cliente::create(['tenant_id' => $this->tenant->id, 'nome' => $nome, ...$cliente])->id,
        'custom_fields' => ['numero_sinistro' => $numero],
    ]);
    // Stesso amministratore (email e cellulare) per due condomini, scritti in modo diverso.
    $this->primavera = $nuovo('CONDOMINIO PRIMAVERA', '0840/99/000595', ['email' => 'studio@ghisleni.it', 'telefono' => '347 123 4567']);
    $this->aurora = $nuovo('CONDOMINIO AURORA', '0840/99/000777', ['email' => 'Studio@Ghisleni.it', 'telefono' => '+39 347-1234567']);
    $this->privato = $nuovo('Anna Bianchi', '0840/99/000111', ['email' => 'anna@example.com', 'telefono' => '3330001111']);

    $this->altraAgenzia = Tenant::create(['name' => 'Altra']);
    $this->estranea = Pratica::create(['tenant_id' => $this->altraAgenzia->id, 'utente_creatore_id' => $this->admin->id,
        'cliente_id' => Cliente::create(['tenant_id' => $this->altraAgenzia->id, 'nome' => 'CONDOMINIO PRIMAVERA', 'telefono' => '3471234567'])->id]);
});

function emailDa(int $tenantId, string $da, string $oggetto, array $extra = []): EmailMessage
{
    $thread = EmailThread::firstOrCreate(['tenant_id' => $tenantId, 'counterpart_email' => $da]);

    return EmailMessage::create([
        'tenant_id' => $tenantId, 'email_thread_id' => $thread->id, 'direction' => 'inbound', 'folder' => 'inbox',
        'from_address' => $da, 'to_addresses' => ['sinistri@agenzia.it'], 'subject' => $oggetto, 'body_text' => 'testo',
        'email_timestamp' => now()->subDay(), ...$extra,
    ]);
}

function idsEmailSinistro($test, Pratica $p): array
{
    return collect($test->getJson("/pratiche/{$p->id}/email")->assertOk()->json('messages'))->pluck('id')->sort()->values()->all();
}

test('un\'email dell\'amministratore senza numero si collega a mano al sinistro, con le risposte, e si può spostare', function () {
    $senzaNumero = emailDa($this->tenant->id, 'studio@ghisleni.it', 'Preventivo infiltrazioni', ['message_id' => '<a1@ghisleni.it>']);
    $risposta = emailDa($this->tenant->id, 'studio@ghisleni.it', 'Re: Preventivo infiltrazioni', ['message_id' => '<a2@ghisleni.it>', 'in_reply_to' => '<a1@ghisleni.it>']);
    // Con allegati (uno nel testo, uno vero): in "Aggiungi email" si conta solo quello vero.
    foreach ([false, true] as $nelTesto) {
        \App\Models\EmailAttachment::create(['tenant_id' => $this->tenant->id, 'email_message_id' => $senzaNumero->id, 'filename' => 'preventivo.pdf', 'mime_type' => 'application/pdf', 'size' => 10, 's3_key' => 'x/'.(int) $nelTesto, 'is_inline' => $nelTesto]);
    }
    $this->actingAs($this->admin);

    // Prima non si vede (indirizzo di più condomini, non cita il sinistro); in "Aggiungi email" sì.
    expect(idsEmailSinistro($this, $this->primavera))->toBe([]);
    $this->getJson("/pratiche/{$this->primavera->id}/email/da-aggiungere")->assertOk()
        ->assertJsonPath('indirizzi', ['studio@ghisleni.it'])
        ->assertJsonCount(2, 'email')
        ->assertJson(fn ($j) => $j->where('email', fn ($e) => collect($e)->firstWhere('id', $senzaNumero->id)['allegati'] === 1)->etc());

    $this->postJson("/email/messaggi/{$senzaNumero->id}/sinistro", ['pratica_id' => $this->primavera->id])->assertOk()
        ->assertJsonPath('sinistro.etichetta', '0840/99/000595 · CONDOMINIO PRIMAVERA')
        ->assertJsonPath('collegate', 2);
    expect(idsEmailSinistro($this, $this->primavera))->toBe([$senzaNumero->id, $risposta->id]);
    $this->getJson("/pratiche/{$this->primavera->id}/email/da-aggiungere")->assertJsonCount(0, 'email');

    // Nella Posta si vede a quale sinistro è collegata.
    $this->getJson("/email/threads/{$senzaNumero->email_thread_id}/messages")->assertOk()
        ->assertJsonPath('messages.0.sinistro.numero', '0840/99/000595');

    // Già in un sinistro: per metterla in un altro serve "sposta".
    $this->postJson("/email/messaggi/{$senzaNumero->id}/sinistro", ['pratica_id' => $this->aurora->id])->assertStatus(409)
        ->assertJsonPath('giaCollegata.id', $this->primavera->id);
    $this->postJson("/email/messaggi/{$senzaNumero->id}/sinistro", ['pratica_id' => $this->aurora->id, 'sposta' => true])->assertOk();
    expect(idsEmailSinistro($this, $this->primavera))->toBe([])
        ->and(idsEmailSinistro($this, $this->aurora))->toBe([$senzaNumero->id, $risposta->id]);

    // Le risposte che arrivano dopo seguono il sinistro (catena In-Reply-To, già gestita dalla sincronizzazione).
    expect(EmailMessage::find($risposta->id)->pratica_id)->toBe($this->aurora->id);
});

test('"Togli dal sinistro": l\'email non ricompare lì anche se cita il numero, e si può rimettere', function () {
    $colNumero = emailDa($this->tenant->id, 'liquidazioni@axa.it', 'Sinistro 0840/99/000595 offerta');
    $delCliente = emailDa($this->privato->tenant_id, 'anna@example.com', 'Foto');
    $this->actingAs($this->admin);
    expect(idsEmailSinistro($this, $this->primavera))->toBe([$colNumero->id]);

    $this->deleteJson("/email/messaggi/{$colNumero->id}/sinistro", ['pratica_id' => $this->primavera->id])->assertOk();
    expect(idsEmailSinistro($this, $this->primavera))->toBe([]);
    // Si ritrova cercandola in "Aggiungi email" e si rimette.
    $this->getJson("/pratiche/{$this->primavera->id}/email/da-aggiungere?q=offerta")->assertJsonPath('email.0.id', $colNumero->id);
    $this->postJson("/email/messaggi/{$colNumero->id}/sinistro", ['pratica_id' => $this->primavera->id])->assertOk();
    expect(idsEmailSinistro($this, $this->primavera))->toBe([$colNumero->id]);

    // Tolta da un sinistro collegato a mano: torna libera (pratica vuota).
    $this->deleteJson("/email/messaggi/{$colNumero->id}/sinistro", ['pratica_id' => $this->primavera->id])->assertOk();
    expect(EmailMessage::find($colNumero->id)->pratica_id)->toBeNull();

    // Cliente con indirizzo solo suo: come prima, si vedono tutte; togliendone una sparisce solo quella.
    expect(idsEmailSinistro($this, $this->privato))->toBe([$delCliente->id]);
    $this->deleteJson("/email/messaggi/{$delCliente->id}/sinistro", ['pratica_id' => $this->privato->id])->assertOk();
    expect(idsEmailSinistro($this, $this->privato))->toBe([]);
});

test('collegare e togliere: solo email e sinistri della propria agenzia', function () {
    $mia = emailDa($this->tenant->id, 'studio@ghisleni.it', 'X');
    $sua = emailDa($this->altraAgenzia->id, 'studio@ghisleni.it', 'Y');
    $this->actingAs($this->admin);

    $this->postJson("/email/messaggi/{$sua->id}/sinistro", ['pratica_id' => $this->primavera->id])->assertNotFound();
    $this->deleteJson("/email/messaggi/{$sua->id}/sinistro", ['pratica_id' => $this->primavera->id])->assertNotFound();
    $this->postJson("/email/messaggi/{$mia->id}/sinistro", ['pratica_id' => $this->estranea->id])->assertStatus(422);
    $this->getJson("/pratiche/{$this->estranea->id}/email/da-aggiungere")->assertNotFound();
    expect($mia->fresh()->pratica_id)->toBeNull()->and($sua->fresh()->pratica_id)->toBeNull();

    // La ricerca in "Aggiungi email" non pesca nella casella di un'altra agenzia.
    $this->getJson("/pratiche/{$this->primavera->id}/email/da-aggiungere?q=ghisleni")->assertJsonCount(1, 'email')->assertJsonPath('email.0.id', $mia->id);
});

test('ricerca del sinistro da collegare: per numero, cliente o targa, solo della propria agenzia', function () {
    Veicolo::create(['tenant_id' => $this->tenant->id, 'cliente_id' => $this->privato->cliente_id, 'targa' => 'AB123CD']);
    $this->privato->update(['veicolo_id' => Veicolo::first()->id]);
    $this->actingAs($this->admin);

    $this->getJson('/sinistri/cerca?q=000595')->assertOk()->assertJsonCount(1, 'sinistri')->assertJsonPath('sinistri.0.id', $this->primavera->id);
    expect(collect($this->getJson('/sinistri/cerca?q=condominio')->json('sinistri'))->pluck('id')->sort()->values()->all())
        ->toBe(collect([$this->primavera->id, $this->aurora->id])->sort()->values()->all());
    $this->getJson('/sinistri/cerca?q=ab 123')->assertJsonPath('sinistri.0.id', $this->privato->id);
    $this->getJson('/sinistri/cerca?q=x')->assertJsonCount(0, 'sinistri');
});

test('stesso cellulare scritto in modi diversi: il numero ha due sinistri (mai quelli di un\'altra agenzia)', function () {
    $sinistri = SinistriDelNumero::per($this->tenant->id, '393471234567');
    expect($sinistri->pluck('id')->sort()->values()->all())->toBe(collect([$this->primavera->id, $this->aurora->id])->sort()->values()->all())
        ->and(SinistriDelNumero::per($this->tenant->id, '393330001111')->pluck('id')->all())->toBe([$this->privato->id])
        ->and(SinistriDelNumero::per($this->tenant->id, '390000000000'))->toHaveCount(0);
});

function webhookWhatsapp($test, string $id, string $da, array $extra = []): void
{
    config(['services.whatsapp_cloud.app_secret' => 'webhook-test']);
    $body = json_encode(['entry' => [['changes' => [['field' => 'messages', 'value' => [
        'metadata' => ['phone_number_id' => 'P1'],
        'messages' => [['id' => $id, 'from' => $da, 'type' => 'text', 'text' => ['body' => 'messaggio '.$id], ...$extra]],
    ]]]]]]);
    $test->call('POST', '/api/whatsapp/webhook', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'webhook-test'),
    ], $body)->assertOk();
}

test('WhatsApp in arrivo: va al sinistro del messaggio citato, altrimenti a quello dell\'ultimo scambio', function () {
    Event::fake();
    Http::fake(['fusionwa.test/api/v1/messages/send' => Http::sequence()
        ->push(['status' => 'success', 'messageId' => 'wamid.out1'])
        ->push(['status' => 'success', 'messageId' => 'wamid.out2'])]);
    WhatsappSession::create(['tenant_id' => $this->tenant->id, 'status' => 'active', 'waba_id' => 'W1', 'phone_number_id' => 'P1']);
    $conv = WhatsappConversation::create(['tenant_id' => $this->tenant->id, 'phone_number' => '393471234567']);
    $this->actingAs($this->admin);

    // Dal sinistro Primavera parte un messaggio: è di Primavera.
    $this->postJson("/whatsapp/conversations/{$conv->id}/messages", ['body' => 'Per Primavera', 'pratica_id' => $this->primavera->id])->assertOk()
        ->assertJsonPath('message.praticaId', $this->primavera->id);
    webhookWhatsapp($this, 'wamid.in1', '393471234567');
    expect(WhatsappMessage::where('wa_message_id', 'wamid.in1')->value('pratica_id'))->toBe($this->primavera->id);

    // Poi uno per Aurora: la risposta generica va ad Aurora, quella che cita il messaggio di Primavera a Primavera.
    $this->postJson("/whatsapp/conversations/{$conv->id}/messages", ['body' => 'Per Aurora', 'pratica_id' => $this->aurora->id])->assertOk();
    webhookWhatsapp($this, 'wamid.in2', '393471234567');
    webhookWhatsapp($this, 'wamid.in3', '393471234567', ['context' => ['id' => 'wamid.out1']]);
    expect(WhatsappMessage::where('wa_message_id', 'wamid.in2')->value('pratica_id'))->toBe($this->aurora->id)
        ->and(WhatsappMessage::where('wa_message_id', 'wamid.in3')->value('pratica_id'))->toBe($this->primavera->id);

    // Numero con un solo sinistro: sempre quello.
    webhookWhatsapp($this, 'wamid.in4', '393330001111');
    expect(WhatsappMessage::where('wa_message_id', 'wamid.in4')->value('pratica_id'))->toBe($this->privato->id);
});

test('chat di un numero con più sinistri: template compilati per ognuno, senza scelta non parte, si sposta a mano', function () {
    Http::fake(['fusionwa.test/api/v1/messages/send' => Http::response(['status' => 'success', 'messageId' => 'wamid.t'])]);
    WhatsappSession::create(['tenant_id' => $this->tenant->id, 'status' => 'active', 'waba_id' => 'W1', 'phone_number_id' => 'P1']);
    $template = WhatsappTemplate::create(['tenant_id' => $this->tenant->id, 'name' => 'aggiornamento_sinistro', 'status' => 'APPROVED',
        'body' => 'Gentile {{1}}, novità sul sinistro n. {{2}}.', 'variabili' => ['1' => '{nome_cliente}', '2' => '{numero_pratica}'], 'variable_count' => 2]);
    // La chat "ricorda" Aurora (ultimo sinistro aperto): prima i template si compilavano con quello.
    $conv = WhatsappConversation::create(['tenant_id' => $this->tenant->id, 'phone_number' => '393471234567', 'pratica_id' => $this->aurora->id]);
    $vecchio = WhatsappMessage::create(['tenant_id' => $this->tenant->id, 'whatsapp_conversation_id' => $conv->id, 'direction' => 'inbound', 'body' => 'vecchio', 'status' => 'received']);
    $this->actingAs($this->admin);

    // Dalla pagina WhatsApp: nessun valore precompilato "a caso", ma pronti per ognuno dei due sinistri.
    $r = $this->getJson("/whatsapp/conversations/{$conv->id}/messages")->assertOk()->assertJsonCount(2, 'sinistri')
        ->assertJsonPath('templates.0.usaSinistro', true)
        ->assertJsonPath('templates.0.valori', ['', ''])
        ->assertJsonPath('templates.0.valoriPerSinistro.'.$this->primavera->id, ['CONDOMINIO PRIMAVERA', '0840/99/000595'])
        ->assertJsonPath('templates.0.valoriPerSinistro.'.$this->aurora->id, ['CONDOMINIO AURORA', '0840/99/000777']);

    $this->postJson("/whatsapp/conversations/{$conv->id}/messages", ['template_id' => $template->id, 'params' => ['A', 'B']])
        ->assertStatus(422)->assertJsonPath('message', 'Questo numero ha più sinistri: scegli per quale sinistro è il messaggio.');
    Http::assertNothingSent();
    $this->postJson("/whatsapp/conversations/{$conv->id}/messages", ['template_id' => $template->id, 'params' => ['CONDOMINIO PRIMAVERA', '0840/99/000595'], 'pratica_id' => $this->primavera->id])
        ->assertOk()->assertJsonPath('message.praticaId', $this->primavera->id);
    Http::assertSent(fn (Request $q) => $q['template']['bodyParams'] === ['CONDOMINIO PRIMAVERA', '0840/99/000595']);
    // Il testo libero si può mandare anche senza scegliere.
    $this->postJson("/whatsapp/conversations/{$conv->id}/messages", ['body' => 'Buongiorno'])->assertOk()->assertJsonPath('message.praticaId', null);

    // Dal sinistro: valori del sinistro aperto; i messaggi vecchi senza sinistro si mettono lì a mano.
    $this->getJson("/pratiche/{$this->primavera->id}/whatsapp")->assertOk()->assertJsonCount(2, 'sinistri');
    $this->getJson("/whatsapp/conversations/{$conv->id}/messages?pratica_id={$this->primavera->id}")
        ->assertJsonPath('templates.0.valori', ['CONDOMINIO PRIMAVERA', '0840/99/000595']);
    $this->postJson("/whatsapp/messaggi/{$vecchio->id}/sinistro", ['pratica_id' => $this->primavera->id])->assertOk();
    expect($vecchio->fresh()->pratica_id)->toBe($this->primavera->id);
    $this->postJson("/whatsapp/messaggi/{$vecchio->id}/sinistro", ['pratica_id' => null])->assertOk();
    expect($vecchio->fresh()->pratica_id)->toBeNull();

    // Mai sinistri o messaggi di un'altra agenzia.
    $this->postJson("/whatsapp/messaggi/{$vecchio->id}/sinistro", ['pratica_id' => $this->estranea->id])->assertStatus(422);
    $altro = WhatsappMessage::create(['tenant_id' => $this->altraAgenzia->id, 'whatsapp_conversation_id' => WhatsappConversation::create(['tenant_id' => $this->altraAgenzia->id, 'phone_number' => '1'])->id, 'direction' => 'inbound', 'status' => 'received']);
    $this->postJson("/whatsapp/messaggi/{$altro->id}/sinistro", ['pratica_id' => $this->primavera->id])->assertNotFound();
});
