<?php

use App\Http\Controllers\AbbonamentoController;
use App\Http\Controllers\Auth\RegistrazioneAgenziaController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AutomationPreviewController;
use App\Http\Controllers\ClienteController;
use App\Http\Controllers\ContattoController;
use App\Http\Controllers\EmailLogController;
use App\Http\Controllers\ImportClientiController;
use App\Http\Controllers\VeicoloController;
use App\Http\Controllers\ListaValoriController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmailController;
use App\Http\Controllers\ImpersonateController;
use App\Http\Controllers\ImpostazioniEmailController;
use App\Http\Controllers\Impostazioni\AutomazioniController as ImpAutomazioni;
use App\Http\Controllers\Impostazioni\CampiController as ImpCampi;
use App\Http\Controllers\Impostazioni\CategorieController as ImpCategorie;
use App\Http\Controllers\Impostazioni\GeneraleController as ImpGenerale;
use App\Http\Controllers\Impostazioni\StatiController as ImpStati;
use App\Http\Controllers\TenantContextController;
use App\Http\Controllers\IspezioneController;
use App\Http\Controllers\PdfExportController;
use App\Http\Controllers\PraticaController;
use App\Http\Controllers\PraticaNotaController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\WhatsappConversationController;
use App\Http\Controllers\WhatsappEmbeddedSignupController;
use App\Http\Controllers\WhatsappSessionController;
use App\Http\Controllers\Superadmin\AutomationController;
use App\Http\Controllers\Superadmin\DocumentCategoryController;
use App\Http\Controllers\Superadmin\FieldDictionaryController;
use App\Http\Controllers\Superadmin\ModuleTemplateController;
use App\Http\Controllers\Superadmin\ProvenienzaController;
use App\Http\Controllers\Superadmin\SuperadminController;
use App\Http\Controllers\Superadmin\TenantBillingController;
use App\Http\Controllers\Superadmin\TenantController;
use App\Http\Controllers\Superadmin\TenantMailSettingsController;
use App\Http\Controllers\Superadmin\TenantWhatsappController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

Route::get('/dashboard', DashboardController::class)->middleware(['auth', 'verified'])->name('dashboard');

// --- Pratiche ---
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/pratiche',              [PraticaController::class, 'index'])->name('pratiche.index');
    Route::get('/pratiche/create',       [PraticaController::class, 'create'])->name('pratiche.create');
    Route::get('/pratiche/esporta',      [PraticaController::class, 'esporta'])->name('pratiche.esporta');
    Route::get('/pratiche/kanban',       [PraticaController::class, 'kanban'])->name('pratiche.kanban');
    Route::post('/pratiche',             [PraticaController::class, 'store'])->name('pratiche.store');
    Route::get('/pratiche/{pratica}',    [PraticaController::class, 'show'])->name('pratiche.show');
    Route::get('/pratiche/{pratica}/edit',   [PraticaController::class, 'edit'])->name('pratiche.edit');
    Route::put('/pratiche/{pratica}',        [PraticaController::class, 'update'])->name('pratiche.update');
    Route::patch('/pratiche/{pratica}/status', [PraticaController::class, 'updateStatus'])->name('pratiche.update-status');
    Route::patch('/pratiche/{pratica}/avviso', [PraticaController::class, 'updateAvviso'])->name('pratiche.update-avviso');
    Route::patch('/pratiche/{pratica}/compagnia', [PraticaController::class, 'updateCompagnia'])->name('pratiche.update-compagnia');
    Route::patch('/pratiche/{pratica}/tag',    [PraticaController::class, 'updateTag'])->name('pratiche.update-tag');
    Route::patch('/pratiche/{pratica}/contatti', [PraticaController::class, 'updateContatti'])->name('pratiche.update-contatti');
    Route::delete('/pratiche/{pratica}', [PraticaController::class, 'destroy'])->name('pratiche.destroy');

    // Anteprima automazioni "richiede conferma" prima di confermare cambio stato/data
    Route::post('/pratiche/{pratica}/automations/preview', [AutomationPreviewController::class, 'preview'])->name('pratiche.automations.preview');
    Route::post('/pratiche/{pratica}/automations/apertura', [AutomationPreviewController::class, 'apertura'])->name('pratiche.automations.apertura');

    // Clienti — gestione completa + creazione rapida da modale (store mantiene JSON response)
    Route::get('/clienti',                  [ClienteController::class, 'index'])->name('clienti.index');
    Route::get('/clienti/create',           [ClienteController::class, 'create'])->name('clienti.create');
    Route::post('/clienti',                 [ClienteController::class, 'store'])->name('clienti.store');
    Route::get('/clienti/import',           [ImportClientiController::class, 'create'])->name('clienti.import');
    Route::post('/clienti/import/preview',  [ImportClientiController::class, 'preview'])->name('clienti.import.preview');
    Route::post('/clienti/import/{importazione}/analizza', [ImportClientiController::class, 'analizza'])->name('clienti.import.analizza');
    Route::post('/clienti/import/{importazione}/esegui',   [ImportClientiController::class, 'esegui'])->name('clienti.import.esegui');
    Route::get('/clienti/import/{importazione}',           [ImportClientiController::class, 'stato'])->name('clienti.import.stato');
    Route::get('/clienti/cerca',            [ClienteController::class, 'cerca'])->name('clienti.cerca');
    Route::get('/clienti/{cliente}/scheda', [ClienteController::class, 'scheda'])->name('clienti.scheda');
    Route::patch('/clienti/{cliente}/dati', [ClienteController::class, 'aggiornaDati'])->name('clienti.dati');
    Route::post('/clienti/{cliente}/veicoli', [VeicoloController::class, 'store'])->name('clienti.veicoli.store');
    Route::put('/veicoli/{veicolo}',        [VeicoloController::class, 'update'])->name('veicoli.update');
    Route::delete('/veicoli/{veicolo}',     [VeicoloController::class, 'destroy'])->name('veicoli.destroy');
    Route::get('/clienti/{cliente}',        [ClienteController::class, 'show'])->name('clienti.show');
    Route::get('/clienti/{cliente}/edit',   [ClienteController::class, 'edit'])->name('clienti.edit');
    Route::put('/clienti/{cliente}',        [ClienteController::class, 'update'])->name('clienti.update');
    Route::delete('/clienti/{cliente}',     [ClienteController::class, 'destroy'])->name('clienti.destroy');

    // Note della pratica
    Route::post('/pratiche/{pratica}/note', [PraticaNotaController::class, 'store'])->name('pratiche.note.store');
    Route::delete('/pratiche/{pratica}/note/{nota}', [PraticaNotaController::class, 'destroy'])->name('pratiche.note.destroy');
    Route::patch('/pratiche/{pratica}/note/{nota}', [PraticaNotaController::class, 'update'])->name('pratiche.note.update');

    // Allegati: upload, download presigned URL, cancellazione
    Route::post('/pratiche/{pratica}/allegati', [\App\Http\Controllers\AllegatoController::class, 'store'])->name('allegati.store');
    Route::get('/allegati/{allegato}/download',  [\App\Http\Controllers\AllegatoController::class, 'download'])->name('allegati.download');
    Route::delete('/allegati/{allegato}',         [\App\Http\Controllers\AllegatoController::class, 'destroy'])->name('allegati.web.destroy');

    // Esportazione PDF "Il Pacchetto"
    Route::get('/pratiche/{pratica}/export-pdf', PdfExportController::class)->name('pratiche.export-pdf');
    // Tutti gli allegati del sinistro in uno ZIP
    Route::get('/pratiche/{pratica}/allegati/zip', \App\Http\Controllers\AllegatiZipController::class)->name('pratiche.allegati.zip');
    // Scheda + tutti gli allegati in un solo PDF con indice (è anche dentro lo ZIP)
    Route::get('/pratiche/{pratica}/pdf-unico', \App\Http\Controllers\PdfUnicoController::class)->name('pratiche.pdf-unico');

    // Ispezioni (sopralluoghi) — crea/aggiorna ispezione + aggiorna stato pratica
    Route::post('/pratiche/{pratica}/ispezioni', [IspezioneController::class, 'store'])->name('ispezioni.store');

    // Chat WhatsApp filtrata sul numero della pratica
    Route::get('/pratiche/{pratica}/whatsapp', [WhatsappConversationController::class, 'forPratica'])->name('pratiche.whatsapp');

    // Moduli dinamici — compila + genera PDF
    Route::post('/pratiche/{pratica}/modules', [\App\Http\Controllers\PraticaModuleController::class, 'store'])->name('pratica-modules.store');

    // Liste valori personalizzate (feature: lista_personalizzate)
    Route::get('/liste',                        [ListaValoriController::class, 'index'])->name('liste.index');
    Route::post('/liste',                       [ListaValoriController::class, 'store'])->name('liste.store');
    Route::put('/liste/{listaValori}',          [ListaValoriController::class, 'update'])->name('liste.update');
    Route::delete('/liste/{listaValori}',       [ListaValoriController::class, 'destroy'])->name('liste.destroy');
    Route::get('/liste/{slug}/items',           [ListaValoriController::class, 'show'])->name('liste.items');
});

// --- Periti e carrozzerie (anagrafica, senza account utente) + registro email inviate ---
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/rubrica', [ContattoController::class, 'index'])->name('rubrica.index');
    Route::get('/contatti',    fn () => redirect()->route('rubrica.index'))->name('contatti.index');
    Route::get('/periti',      fn () => redirect()->route('rubrica.index', ['tag' => 'perito']))->name('periti.index');
    Route::get('/carrozzerie', fn () => redirect()->route('rubrica.index', ['tag' => 'carrozzeria']))->name('carrozzerie.index');
    Route::post('/contatti',             [ContattoController::class, 'store'])->name('contatti.store');
    Route::put('/contatti/{contatto}',   [ContattoController::class, 'update'])->name('contatti.update');
    Route::delete('/contatti/{contatto}', [ContattoController::class, 'destroy'])->name('contatti.destroy');

    Route::get('/email-log', [EmailLogController::class, 'index'])->name('email-log.index');
});

// --- Team (solo tenant-admin) ---
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/team',                              [TeamController::class, 'index'])->name('team.index');
    Route::post('/team',                             [TeamController::class, 'store'])->name('team.store');
    Route::patch('/team/{member}',                   [TeamController::class, 'update'])->name('team.update');
    Route::patch('/team/{member}/toggle-active',     [TeamController::class, 'toggleActive'])->name('team.toggle-active');
});

// --- WhatsApp ---
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/whatsapp', [WhatsappSessionController::class, 'index'])->name('whatsapp.index');
    Route::get('/whatsapp/media/{message}', \App\Http\Controllers\WhatsappMediaController::class)
        ->middleware('throttle:120,1')->name('whatsapp.media');
    Route::post('/whatsapp/embedded-signup', [WhatsappEmbeddedSignupController::class, 'sync'])->name('whatsapp.embedded-signup.sync');

    Route::get('/whatsapp/conversations', [WhatsappConversationController::class, 'index'])->name('whatsapp.conversations.index');
    Route::get('/whatsapp/cerca', [WhatsappConversationController::class, 'cerca'])->middleware('throttle:120,1')->name('whatsapp.cerca');
    Route::post('/whatsapp/conversations', [WhatsappConversationController::class, 'apri'])->middleware('throttle:60,1')->name('whatsapp.conversations.apri');
    Route::get('/whatsapp/conversations/{conversation}/messages', [WhatsappConversationController::class, 'messages'])->name('whatsapp.conversations.messages');
    Route::post('/whatsapp/conversations/{conversation}/messages', [WhatsappConversationController::class, 'store'])->name('whatsapp.conversations.store');
    Route::delete('/whatsapp/messaggi/{id}', [\App\Http\Controllers\EliminaMessaggiController::class, 'whatsapp'])->whereNumber('id')->name('whatsapp.messaggi.destroy');
    Route::post('/whatsapp/messaggi/{id}/sinistro', [\App\Http\Controllers\CollegaSinistroController::class, 'collegaWhatsapp'])->whereNumber('id')->name('whatsapp.messaggi.sinistro');
});

// --- Email ---
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/email', [EmailController::class, 'index'])->name('email.index');
    Route::get('/email/threads', [EmailController::class, 'threads'])->name('email.threads.index');
    Route::post('/email/sync', [EmailController::class, 'sync'])->name('email.sync');
    Route::get('/email/threads/{thread}/messages', [EmailController::class, 'messages'])->name('email.threads.messages');
    Route::post('/email/threads/{thread}/reply', [EmailController::class, 'reply'])->name('email.threads.reply');
    Route::delete('/email/messaggi/{id}', [\App\Http\Controllers\EliminaMessaggiController::class, 'email'])->whereNumber('id')->name('email.messaggi.destroy');
    Route::delete('/email/automatiche/{id}', [\App\Http\Controllers\EliminaMessaggiController::class, 'emailAutomatica'])->whereNumber('id')->name('email.automatiche.destroy');
    Route::post('/email/compose', [EmailController::class, 'compose'])->name('email.compose');
    Route::get('/pratiche/{pratica}/email', [EmailController::class, 'perPratica'])->name('pratiche.email');
    Route::get('/pratiche/{pratica}/email/da-aggiungere', [\App\Http\Controllers\CollegaSinistroController::class, 'emailDaAggiungere'])->name('pratiche.email.da-aggiungere');
    Route::get('/sinistri/cerca', [\App\Http\Controllers\CollegaSinistroController::class, 'cerca'])->middleware('throttle:120,1')->name('sinistri.cerca');
    Route::post('/email/messaggi/{id}/sinistro', [\App\Http\Controllers\CollegaSinistroController::class, 'collegaEmail'])->whereNumber('id')->name('email.messaggi.sinistro');
    Route::delete('/email/messaggi/{id}/sinistro', [\App\Http\Controllers\CollegaSinistroController::class, 'scollegaEmail'])->whereNumber('id')->name('email.messaggi.sinistro.destroy');
    Route::post('/email/firme', [\App\Http\Controllers\FirmaEmailController::class, 'store'])->name('email.firme.store');
    Route::put('/email/firme/{firma}', [\App\Http\Controllers\FirmaEmailController::class, 'update'])->name('email.firme.update');
    Route::delete('/email/firme/{firma}', [\App\Http\Controllers\FirmaEmailController::class, 'destroy'])->name('email.firme.destroy');
    Route::post('/email/firme/preferita', [\App\Http\Controllers\FirmaEmailController::class, 'preferita'])->name('email.firme.preferita');
    Route::post('/email/firme/predefinita', [\App\Http\Controllers\FirmaEmailController::class, 'predefinita'])->name('email.firme.predefinita');
    Route::get('/email/firme/{firma}/immagine', [\App\Http\Controllers\FirmaEmailController::class, 'immagine'])->name('email.firme.immagine');
    Route::post('/email/firme/{firma}', [\App\Http\Controllers\FirmaEmailController::class, 'update'])->name('email.firme.update-file');
    Route::get('/email/attachments/{attachment}/download', [EmailController::class, 'downloadAttachment'])->name('email.attachments.download');
    Route::get('/email/attachments/{attachment}/view', [EmailController::class, 'viewAttachment'])->middleware('throttle:300,1')->name('email.attachments.view');

    // Collegamento della casella fatto dall'agenzia (tenant-admin o superadmin nel tenant)
    Route::get('/impostazioni/email',          [ImpostazioniEmailController::class, 'show'])->name('impostazioni.email');
    Route::post('/impostazioni/email/rileva',  [ImpostazioniEmailController::class, 'rileva'])->middleware('throttle:30,1')->name('impostazioni.email.rileva');
    Route::post('/impostazioni/email',         [ImpostazioniEmailController::class, 'store'])->middleware('throttle:10,1')->name('impostazioni.email.store');
    Route::delete('/impostazioni/email',       [ImpostazioniEmailController::class, 'destroy'])->name('impostazioni.email.destroy');
    Route::get('/impostazioni/email/microsoft',          [ImpostazioniEmailController::class, 'microsoft'])->middleware('throttle:10,1')->name('impostazioni.email.microsoft');
    Route::get('/impostazioni/email/microsoft/callback', [ImpostazioniEmailController::class, 'microsoftCallback'])->middleware('throttle:10,1')->name('impostazioni.email.microsoft.callback');
    Route::get('/impostazioni/email/google',             [ImpostazioniEmailController::class, 'google'])->middleware('throttle:10,1')->name('impostazioni.email.google');
    Route::get('/impostazioni/email/google/callback',    [ImpostazioniEmailController::class, 'googleCallback'])->middleware('throttle:10,1')->name('impostazioni.email.google.callback');
});

// --- Impostazioni dell'agenzia (amministratore dell'agenzia o superadmin dentro l'agenzia) ---
Route::middleware(['auth', 'verified'])->prefix('impostazioni')->name('impostazioni.')->group(function () {
    Route::get('/', fn () => redirect()->route('impostazioni.generale'))->name('index');
    Route::get('/generale',   [ImpGenerale::class, 'show'])->name('generale');
    Route::post('/generale',  [ImpGenerale::class, 'update'])->name('generale.update');
    Route::get('/stati',      [ImpStati::class, 'show'])->name('stati');
    Route::post('/stati',     [ImpStati::class, 'update'])->name('stati.update');
    Route::get('/campi',      [ImpCampi::class, 'show'])->name('campi');
    Route::post('/campi',     [ImpCampi::class, 'update'])->name('campi.update');
    Route::get('/categorie',  [ImpCategorie::class, 'show'])->name('categorie');
    Route::post('/categorie', [ImpCategorie::class, 'update'])->name('categorie.update');
    Route::get('/pagina-sinistro',  [\App\Http\Controllers\Impostazioni\PaginaSinistroController::class, 'show'])->name('pagina-sinistro');
    Route::post('/pagina-sinistro', [\App\Http\Controllers\Impostazioni\PaginaSinistroController::class, 'update'])->name('pagina-sinistro.update');

    Route::get('/automazioni',                        [ImpAutomazioni::class, 'index'])->name('automazioni.index');
    Route::get('/automazioni/nuova',                  [ImpAutomazioni::class, 'create'])->name('automazioni.create');
    Route::post('/automazioni',                       [ImpAutomazioni::class, 'store'])->name('automazioni.store');
    Route::post('/automazioni/anteprima',             [ImpAutomazioni::class, 'anteprima'])->middleware('throttle:60,1')->name('automazioni.anteprima');
    Route::post('/automazioni/allegato',              [ImpAutomazioni::class, 'allegato'])->middleware('throttle:60,1')->name('automazioni.allegato');
    Route::post('/automazioni/prova',                 [ImpAutomazioni::class, 'prova'])->middleware('throttle:10,1')->name('automazioni.prova');
    Route::get('/automazioni/{automazione}',          [ImpAutomazioni::class, 'edit'])->name('automazioni.edit');
    Route::put('/automazioni/{automazione}',          [ImpAutomazioni::class, 'update'])->name('automazioni.update');
    Route::patch('/automazioni/{automazione}/attiva', [ImpAutomazioni::class, 'toggle'])->name('automazioni.toggle');
    Route::delete('/automazioni/{automazione}',       [ImpAutomazioni::class, 'destroy'])->name('automazioni.destroy');

    Route::get('/whatsapp-template',                  [\App\Http\Controllers\Impostazioni\WhatsappTemplateController::class, 'index'])->name('whatsapp-template.index');
    Route::post('/whatsapp-template/sincronizza',     [\App\Http\Controllers\Impostazioni\WhatsappTemplateController::class, 'sincronizza'])->middleware('throttle:20,1')->name('whatsapp-template.sincronizza');
    Route::post('/whatsapp-template',                 [\App\Http\Controllers\Impostazioni\WhatsappTemplateController::class, 'store'])->middleware('throttle:20,1')->name('whatsapp-template.store');
    Route::put('/whatsapp-template/{template}',       [\App\Http\Controllers\Impostazioni\WhatsappTemplateController::class, 'update'])->middleware('throttle:20,1')->name('whatsapp-template.update');
    Route::delete('/whatsapp-template/{template}',    [\App\Http\Controllers\Impostazioni\WhatsappTemplateController::class, 'destroy'])->name('whatsapp-template.destroy');
});

// --- Abbonamento (la pagina la vedono tutti, pagare e gestire solo il tenant-admin) ---
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/registrati/carta',      [RegistrazioneAgenziaController::class, 'carta'])->name('registrati.carta');
    Route::get('/registrati/tecnico',    [RegistrazioneAgenziaController::class, 'onboarding'])->name('registrati.onboarding');
    Route::get('/registrati/inizia',     [RegistrazioneAgenziaController::class, 'primoSinistro'])->name('registrati.inizia');
    Route::get('/registrati/demo',       [RegistrazioneAgenziaController::class, 'demo'])->name('registrati.demo');
    Route::get('/abbonamento',           [AbbonamentoController::class, 'show'])->name('abbonamento');
    Route::post('/abbonamento/checkout', [AbbonamentoController::class, 'checkout'])->name('abbonamento.checkout');
    Route::post('/abbonamento/sessione', [AbbonamentoController::class, 'sessione'])->middleware('throttle:20,1')->name('abbonamento.sessione');
    Route::get('/abbonamento/attivo',    [AbbonamentoController::class, 'attivo'])->name('abbonamento.attivo');
    Route::post('/abbonamento/annuale',  [AbbonamentoController::class, 'annuale'])->name('abbonamento.annuale');
    Route::post('/abbonamento/gestisci', [AbbonamentoController::class, 'portale'])->name('abbonamento.gestisci');
});

// Link di pagamento senza login, mandato dal superadmin dopo la demo (URL firmato, non scade).
Route::middleware('throttle:30,1')->group(function () {
    Route::get('/paga/{tenant}',           [AbbonamentoController::class, 'paga'])->middleware('signed')->name('paga');
    Route::post('/paga/{tenant}/checkout', [AbbonamentoController::class, 'pagaCheckout'])->middleware('signed')->name('paga.checkout');
    Route::get('/paga/{tenant}/grazie',    [AbbonamentoController::class, 'pagaGrazie'])->name('paga.grazie');
});

// --- Audit Log (solo tenant-admin) ---
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
});

// --- Impersonazione: uscita (qualsiasi utente autenticato con sessione attiva) ---
Route::middleware('auth')->group(function () {
    Route::post('/impersonate/leave', [ImpersonateController::class, 'leave'])
        ->name('impersonate.leave');
});

// --- Pannello Superadmin (dashboard, utenti, tenant CRUD, impersonazione) ---
Route::middleware(['auth', 'superadmin'])->prefix('superadmin')->name('superadmin.')->group(function () {
    Route::get('/',            [SuperadminController::class, 'dashboard'])->name('dashboard');
    Route::post('/obiettivo',  [SuperadminController::class, 'obiettivo'])->name('obiettivo');
    Route::get('/audit-logs', [SuperadminController::class, 'auditLogs'])->name('audit-logs');
    Route::get('/provenienza', ProvenienzaController::class)->name('provenienza');
    Route::get('/users',      [SuperadminController::class, 'users'])->name('users');
    Route::post('/users',    [SuperadminController::class, 'store'])->name('users.store');
    Route::patch('/users/{user}/toggle-active', [SuperadminController::class, 'toggleActive'])->name('users.toggle-active');
    Route::patch('/users/{user}', [SuperadminController::class, 'update'])->name('users.update');

    // Impersonazione
    Route::post('/impersonate/{user}',            [ImpersonateController::class, 'start'])->name('impersonate.start');
    Route::post('/tenants/{tenant}/enter',         [ImpersonateController::class, 'enterTenant'])->name('impersonate.enter-tenant');

    // Tenant context (superadmin naviga da sé senza impersonare)
    Route::post('/tenants/{tenant}/context',       [TenantContextController::class, 'set'])->name('tenants.context.set');
    Route::get('/tenants/{tenant}/impostazioni/{sezione?}', [TenantContextController::class, 'impostazioni'])->name('tenants.impostazioni');
    Route::post('/tenant-context/clear',           [TenantContextController::class, 'clear'])->name('tenant-context.clear');
    Route::get('/tenants/list-json',               [TenantController::class, 'listJson'])->name('tenants.list-json');

    // Categorie documenti (globali)
    Route::get('/document-categories',                        [DocumentCategoryController::class, 'index'])->name('document-categories.index');
    Route::post('/document-categories',                       [DocumentCategoryController::class, 'store'])->name('document-categories.store');
    Route::patch('/document-categories/{documentCategory}',   [DocumentCategoryController::class, 'update'])->name('document-categories.update');
    Route::delete('/document-categories/{documentCategory}',  [DocumentCategoryController::class, 'destroy'])->name('document-categories.destroy');

    // Configurazione categorie per tenant
    Route::post('/tenants/{tenant}/document-categories', [TenantController::class, 'syncDocumentCategories'])->name('tenants.document-categories.sync');

    // Abbonamento del tenant: modalità, prezzi personalizzati, link di pagamento
    Route::post('/tenants/{tenant}/billing', [TenantBillingController::class, 'update'])->name('tenants.billing.update');
    Route::get('/tenants/{tenant}/billing/fatture', [TenantBillingController::class, 'fatture'])->name('tenants.billing.fatture');
    Route::post('/tenants/{tenant}/billing/azione', [TenantBillingController::class, 'azione'])->name('tenants.billing.azione');

    // Configurazione email per tenant
    Route::post('/tenants/{tenant}/mail-settings', [TenantMailSettingsController::class, 'update'])->name('tenants.mail-settings.update');
    Route::post('/tenants/{tenant}/mail-settings/test', [TenantMailSettingsController::class, 'test'])->name('tenants.mail-settings.test');
    Route::post('/tenants/{tenant}/mail-settings/test-imap', [TenantMailSettingsController::class, 'testImap'])->name('tenants.mail-settings.test-imap');

    // WhatsApp: pannello di sola lettura per supporto
    Route::post('/tenants/{tenant}/whatsapp/disconnect', [TenantWhatsappController::class, 'disconnect'])->name('tenants.whatsapp.disconnect');

    // Template Moduli PDF — static segments MUST precede {moduleTemplate} wildcard
    Route::get('/module-templates/preview', [ModuleTemplateController::class, 'previewPage'])->name('tenants.module-templates.preview');
    Route::post('/tenants/{tenant}/module-templates/extract-fields', [ModuleTemplateController::class, 'extractFields'])->name('tenants.module-templates.extract-fields');
    Route::post('/tenants/{tenant}/module-templates', [ModuleTemplateController::class, 'store'])->name('tenants.module-templates.store');
    Route::patch('/tenants/{tenant}/module-templates/{moduleTemplate}', [ModuleTemplateController::class, 'update'])->name('tenants.module-templates.update');
    Route::delete('/tenants/{tenant}/module-templates/{moduleTemplate}', [ModuleTemplateController::class, 'destroy'])->name('tenants.module-templates.destroy');

    // Automazioni tenant
    Route::post('/tenants/{tenant}/automations', [AutomationController::class, 'store'])->name('tenants.automations.store');
    Route::patch('/tenants/{tenant}/automations/{automation}', [AutomationController::class, 'update'])->name('tenants.automations.update');
    Route::delete('/tenants/{tenant}/automations/{automation}', [AutomationController::class, 'destroy'])->name('tenants.automations.destroy');

    // Dizionario campi condivisi tra i moduli PDF di un tenant
    Route::post('/tenants/{tenant}/field-dictionary', [FieldDictionaryController::class, 'store'])->name('tenants.field-dictionary.store');
    Route::post('/tenants/{tenant}/field-dictionary/bulk', [FieldDictionaryController::class, 'storeBulk'])->name('tenants.field-dictionary.bulk-store');
    Route::patch('/tenants/{tenant}/field-dictionary/{fieldDictionaryEntry}', [FieldDictionaryController::class, 'update'])->name('tenants.field-dictionary.update');
    Route::delete('/tenants/{tenant}/field-dictionary/{fieldDictionaryEntry}', [FieldDictionaryController::class, 'destroy'])->name('tenants.field-dictionary.destroy');

    // Tenant CRUD
    Route::resource('tenants', TenantController::class)->names([
        'index'   => 'tenants.index',
        'create'  => 'tenants.create',
        'store'   => 'tenants.store',
        'edit'    => 'tenants.edit',
        'update'  => 'tenants.update',
        'destroy' => 'tenants.destroy',
    ]);
});

// --- Profilo ---
Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__ . '/auth.php';
