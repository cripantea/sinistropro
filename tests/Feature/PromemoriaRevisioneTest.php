<?php

use App\Jobs\ExecuteClienteAutomationJob;
use App\Models\{Automation, Cliente, Tenant, User, Veicolo, WhatsappTemplate};
use App\Services\WhatsappInvio;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->tenant = Tenant::create(['name' => 'Malacrida Test', 'settings' => ['features' => ['clienti' => true, 'veicoli' => true]]]);
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'tenant-admin']);
    $this->cliente = Cliente::create(['tenant_id' => $this->tenant->id, 'nome' => 'Mario Rossi', 'telefono' => '3331112222']);
    $this->auto = Automation::create([
        'tenant_id' => $this->tenant->id, 'name' => 'Revisione', 'trigger_type' => 'cliente_date_field',
        'watched_field' => Automation::CAMPO_REVISIONE, 'days_before' => Automation::INIZIO_MESE,
        'channel' => 'whatsapp', 'recipients_to' => [['type' => 'cliente']], 'is_active' => true,
        'message_template' => 'Ciao {nome_cliente}, la revisione di {targa} scade a {mese_scadenza} ({data_scadenza}).',
    ]);
    $veicolo = fn (string $targa, ?string $data) => Veicolo::create(['tenant_id' => $this->tenant->id, 'cliente_id' => $this->cliente->id, 'targa' => $targa, 'scadenza_revisione' => $data]);
    $this->gennaio = $veicolo('AB123CD', '2027-01-31');
    $this->gennaio2 = $veicolo('EF456GH', '2027-01-15');
    $veicolo('ZZ999ZZ', '2027-02-28');
    $veicolo('NODATA1', null);
});

afterEach(fn () => Carbon::setTestNow());

test('il 1° del mese parte un messaggio per ogni veicolo con la revisione in quel mese, una volta sola', function () {
    Queue::fake();
    Carbon::setTestNow('2027-01-01 08:00');

    $this->artisan('app:process-cliente-date-reminders')->assertSuccessful();
    $this->artisan('app:process-cliente-date-reminders')->assertSuccessful(); // rilancio: niente doppioni
    Carbon::setTestNow('2027-01-02 08:00');
    $this->artisan('app:process-cliente-date-reminders')->assertSuccessful();

    Queue::assertPushed(ExecuteClienteAutomationJob::class, 2);
    Queue::assertPushed(ExecuteClienteAutomationJob::class, fn ($j) => $j->veicolo?->id === $this->gennaio->id);
});

test('a metà mese non parte niente', function () {
    Queue::fake();
    Carbon::setTestNow('2027-01-15 08:00');

    $this->artisan('app:process-cliente-date-reminders')->assertSuccessful();

    Queue::assertNothingPushed();
});

test('il messaggio contiene targa e scadenza del veicolo, anche nel template WhatsApp', function () {
    $template = WhatsappTemplate::create([
        'tenant_id' => $this->tenant->id, 'name' => 'revisione', 'language' => 'it', 'category' => 'UTILITY', 'status' => 'APPROVED',
        'body' => 'Gentile {{1}}, la revisione del veicolo {{2}} scade entro il {{3}}.', 'variable_count' => 3,
    ]);
    $this->auto->update(['whatsapp_template_id' => $template->id, 'whatsapp_params' => ['{nome_cliente}', '{targa}', '{data_scadenza}']]);

    $inviati = [];
    app()->instance(WhatsappInvio::class, new class($inviati) extends WhatsappInvio {
        public function __construct(public array &$inviati) {}
        public function invia(int $tenantId, string $telefono, string $testo, ?WhatsappTemplate $template = null, array $valori = [], ?int $praticaId = null, ?int $userId = null, ?string $nome = null): array
        {
            $this->inviati[] = compact('telefono', 'testo', 'valori');
            return ['ok' => true, 'errore' => null];
        }
    });

    (new ExecuteClienteAutomationJob($this->cliente, $this->auto->fresh(), Automation::CAMPO_REVISIONE, null, $this->gennaio))
        ->handle(app(\App\Services\TenantMailerResolver::class), app(\App\Services\AutomationPlanner::class));

    expect($inviati)->toHaveCount(1)
        ->and($inviati[0]['telefono'])->toBe('3331112222')
        ->and($inviati[0]['valori'])->toBe(['Mario Rossi', 'AB123CD', '31/01/2027'])
        ->and($inviati[0]['testo'])->toBe('Ciao Mario Rossi, la revisione di AB123CD scade a gennaio 2027 (31/01/2027).');
});

test('nell\'editor si sceglie la scadenza revisione e l\'anteprima usa un veicolo vero', function () {
    $dati = [
        'name' => 'Revisione', 'trigger_type' => 'cliente_date_field', 'watched_field' => Automation::CAMPO_REVISIONE,
        'days_before' => -1, 'channel' => 'whatsapp', 'message_template' => 'Revisione {targa} entro {data_scadenza}',
    ];
    Carbon::setTestNow('2027-01-10');

    $this->actingAs($this->admin)->get('/impostazioni/automazioni/nuova')->assertOk()
        ->assertInertia(fn ($p) => $p->where('opzioni.dateCliente', fn ($d) => collect($d)->contains('name', Automation::CAMPO_REVISIONE)));

    $res = $this->actingAs($this->admin)->postJson('/impostazioni/automazioni/anteprima', $dati)->assertOk();
    expect($res->json('piano.message'))->toBe('Revisione EF456GH entro 15/01/2027');

    $this->actingAs($this->admin)->post('/impostazioni/automazioni', $dati)->assertSessionHasNoErrors();
    expect(Automation::where('tenant_id', $this->tenant->id)->latest('id')->first()->days_before)->toBe(-1);
});

test('senza la funzione veicoli la scadenza revisione non si può scegliere', function () {
    $this->tenant->update(['settings' => ['features' => ['clienti' => true, 'veicoli' => false]]]);

    $this->actingAs($this->admin)->post('/impostazioni/automazioni', [
        'name' => 'x', 'trigger_type' => 'cliente_date_field', 'watched_field' => Automation::CAMPO_REVISIONE,
        'days_before' => -1, 'channel' => 'whatsapp', 'message_template' => 'x',
    ])->assertSessionHasErrors('watched_field');
});
