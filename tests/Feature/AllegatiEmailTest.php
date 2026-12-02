<?php

use App\Jobs\ExecuteAutomationJob;
use App\Models\{Automation, Cliente, EmailMessage, Pratica, Tenant, TenantStatus, User};
use App\Services\TenantMailerResolver;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Storage;

// Foto e file nelle email: scritte a mano (anche dal sinistro) e nelle automazioni.

beforeEach(function () {
    Storage::fake('s3');
    $GLOBALS['inviate'] = [];
    app()->bind(TenantMailerResolver::class, fn () => new class extends TenantMailerResolver {
        public function send(Tenant $tenant, string $to, Mailable $mailable, array $cc = [], array $logContext = []): void
        {
            // Email vera, come arriva al destinatario.
            config(['mail.default' => 'array', 'mail.mailers.array' => ['transport' => 'array']]);
            app()->forgetInstance('mail.manager');
            $transport = app('mail.manager')->mailer('array')->getSymfonyTransport();
            app('mail.manager')->mailer('array')->to($to)->send($mailable->from('a@b.it'));
            $GLOBALS['inviate'][] = $transport->messages()->last()->getOriginalMessage();
        }
    });
    $this->tenant = Tenant::create(['name' => 'Agenzia File']);
    $this->stato = TenantStatus::create(['tenant_id' => $this->tenant->id, 'name' => 'Aperto', 'color' => '#000000', 'order' => 0, 'is_initial' => true]);
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'tenant-admin']);
    $cliente = Cliente::create(['tenant_id' => $this->tenant->id, 'nome' => 'Anna', 'email' => 'anna@example.com']);
    $this->pratica = Pratica::create(['tenant_id' => $this->tenant->id, 'utente_creatore_id' => $this->admin->id, 'cliente_id' => $cliente->id, 'current_status_id' => $this->stato->id]);
    $this->foto = fn ($n = 'danno.jpg') => UploadedFile::fake()->image($n, 40, 30);
    $this->pdf = fn ($kb = 5) => UploadedFile::fake()->create('modulo.pdf', $kb, 'application/pdf');
    $this->bozza = fn (array $extra = []) => [
        'name' => 'Con file', 'trigger_type' => 'status', 'tenant_status_id' => $this->stato->id, 'channel' => 'email',
        'recipients_to' => [['type' => 'cliente']], 'recipients_cc' => [], 'message_template' => 'Ciao', 'document_category_ids' => [], ...$extra,
    ];
});

function parti($email): array
{
    return collect($email->getAttachments())->map(fn ($p) => [$p->getFilename(), $p->getDisposition(), $p->getDisposition() === 'inline' ? $p->getContentId() : null])->all();
}

test('email scritta a mano: foto nel testo e file allegati, anche nella copia salvata', function () {
    $this->actingAs($this->admin)->post('/email/compose', ['to' => 'x@y.it', 'subject' => 'Foto', 'body' => 'Ecco', 'pratica_id' => $this->pratica->id,
        'foto_nel_testo' => '1', 'attachments' => [($this->foto)(), ($this->pdf)()]])->assertOk()->assertJsonPath('message.status', 'sent');

    $email = $GLOBALS['inviate'][0];
    $p = collect(parti($email));
    expect($p)->toHaveCount(2)
        ->and($p->firstWhere(0, 'modulo.pdf')[1])->toBe('attachment')
        ->and($p->firstWhere(1, 'inline'))->not->toBeNull()
        ->and($email->getHtmlBody())->toContain('cid:'.$p->firstWhere(1, 'inline')[2]);

    $m = EmailMessage::sole();
    $foto = $m->attachments->firstWhere('is_inline', true);
    expect($m->attachments)->toHaveCount(2)->and($foto->filename)->toBe('danno.jpg')
        ->and($m->body_html)->toContain("/email/attachments/{$foto->id}/view")->not->toContain('cid:');
    Storage::disk('s3')->assertExists($foto->s3_key);

    // Senza la spunta la foto è un normale allegato; vale anche rispondendo.
    $this->post("/email/threads/{$m->email_thread_id}/reply", ['body' => 'Altra', 'attachments' => [($this->foto)()]])->assertOk();
    expect(parti($GLOBALS['inviate'][1])[0][1])->toBe('attachment');
});

test('file troppo grandi o troppi: errore chiaro e niente invio', function () {
    $manda = fn (array $f) => $this->actingAs($this->admin)->post('/email/compose', ['to' => 'x@y.it', 'subject' => 'S', 'body' => 'B', 'attachments' => $f]);
    $manda([($this->pdf)(11 * 1024)])->assertStatus(422)->assertJsonPath('message', '«modulo.pdf» non si può allegare: ogni file può pesare al massimo 10 MB.');
    $manda([($this->pdf)(9500), ($this->pdf)(9500)])->assertStatus(422);
    $manda(array_map(fn () => ($this->pdf)(1), range(1, 11)))->assertStatus(422);
    expect($GLOBALS['inviate'])->toBe([])->and(EmailMessage::count())->toBe(0);
});

test('automazione con foto nel testo e file: partono nell\'email, si vedono in anteprima, tolti si cancellano', function () {
    $this->actingAs($this->admin);
    $foto = $this->post('/impostazioni/automazioni/allegato', ['file' => ($this->foto)('logo.png')])->assertOk()->json('allegato');
    $pdf = $this->post('/impostazioni/automazioni/allegato', ['file' => ($this->pdf)()])->assertOk()->json('allegato');
    expect($foto['nel_testo'])->toBeTrue()->and($pdf['nel_testo'])->toBeFalse();

    $this->post('/impostazioni/automazioni', ($this->bozza)(['allegati' => [$foto, $pdf]]))->assertSessionHasNoErrors();
    $auto = Automation::sole();
    $this->post('/impostazioni/automazioni/anteprima', ($this->bozza)(['allegati' => [$foto, $pdf]]))->assertOk()->assertJsonPath('piano.allegati.1.nome', 'modulo.pdf');

    ExecuteAutomationJob::dispatchSync($this->pratica, $auto);
    $email = $GLOBALS['inviate'][0];
    $p = collect(parti($email));
    expect($p)->toHaveCount(2)->and($p->firstWhere(0, 'modulo.pdf')[1])->toBe('attachment')
        ->and($email->getHtmlBody())->toContain('cid:'.$p->firstWhere(1, 'inline')[2]);

    $this->post('/impostazioni/automazioni/prova', ($this->bozza)(['allegati' => [$pdf]]))->assertOk();
    expect(parti($GLOBALS['inviate'][1]))->toHaveCount(1);

    // Chi salva senza gestire gli allegati (editor del superadmin) non li perde.
    $this->put("/impostazioni/automazioni/{$auto->id}", ($this->bozza)())->assertSessionHasNoErrors();
    expect($auto->fresh()->allegati)->toHaveCount(2);

    $this->put("/impostazioni/automazioni/{$auto->id}", ($this->bozza)(['allegati' => [$foto]]))->assertSessionHasNoErrors();
    Storage::disk('s3')->assertMissing($pdf['key']);
    Storage::disk('s3')->assertExists($foto['key']);
    $this->delete("/impostazioni/automazioni/{$auto->id}");
    Storage::disk('s3')->assertMissing($foto['key']);
});

test('non si possono allegare file di un\'altra agenzia né percorsi inventati; file mancante = l\'email non parte', function () {
    Storage::disk('s3')->put('tenant_999/automazioni/11111111-1111-1111-1111-111111111111.pdf', 'segreto');
    $this->actingAs($this->admin);
    foreach (['tenant_999/automazioni/11111111-1111-1111-1111-111111111111.pdf', "tenant_{$this->tenant->id}/automazioni/../../x.pdf"] as $key) {
        $this->post('/impostazioni/automazioni', ($this->bozza)(['allegati' => [['nome' => 'x', 'key' => $key, 'mime' => 'application/pdf', 'size' => 1]]]))->assertSessionHasErrors('allegati.0.key');
    }

    $auto = Automation::create(['tenant_id' => $this->tenant->id] + ($this->bozza)(['is_active' => true, 'allegati' => [
        ['nome' => 'perso.pdf', 'key' => "tenant_{$this->tenant->id}/automazioni/22222222-2222-2222-2222-222222222222.pdf", 'mime' => 'application/pdf', 'size' => 1, 'nel_testo' => false]]]));
    expect(fn () => ExecuteAutomationJob::dispatchSync($this->pratica, $auto))->toThrow(RuntimeException::class, 'perso.pdf');
    expect($GLOBALS['inviate'])->toBe([]);

    $this->actingAs(User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'user']))
        ->post('/impostazioni/automazioni/allegato', ['file' => ($this->pdf)()])->assertForbidden();
});
