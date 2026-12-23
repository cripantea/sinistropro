<?php

namespace App\Http\Controllers;

use App\Models\Automation;
use App\Events\PraticaCampoDataAggiornato;
use App\Events\PraticaStatoAggiornato;
use App\Http\Requests\Pratica\StorePraticaRequest;
use App\Http\Requests\Pratica\UpdatePraticaRequest;
use App\Mail\PraticaStatoAggiornatoMail;
use App\Models\Cliente;
use App\Models\Contatto;
use App\Models\ListaValori;
use App\Models\DocumentCategory;
use App\Models\FieldDictionaryEntry;
use App\Models\Ispezione;
use App\Models\ModuleTemplate;
use App\Models\Pratica;
use App\Models\PraticaModule;
use App\Models\TenantStatus;
use App\Support\TenantContext;
use App\Models\User;
use App\Services\AutomationPlanner;
use App\Services\TenantMailerResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PraticaController extends Controller
{
    public function index(Request $request): Response
    {
        $user     = auth()->user();
        $tenant   = $user->tenant;
        $statuses = $tenant?->statuses ?? collect();

        $customFieldsSchema = $tenant?->getCustomFieldsSchema() ?? [];

        $pratiche = $this->queryElenco($request, $customFieldsSchema)
            ->with(['currentStatus', 'utenteCreatore:id,name', 'cliente:id,nome'])
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('Pratiche/Index', [
            'pratiche'           => $pratiche,
            'statuses'           => $statuses,
            'customFieldsSchema' => $customFieldsSchema,
            'filters'            => $request->only(['search', 'status_id', 'tag', 'sort_field', 'sort_dir', 'filter_field', 'filter_value', 'filter_op', 'escludi_stati']),
            'tagUsati'           => Pratica::tagUsati((int) TenantContext::id()),
            'esportaExcel'       => self::puoEsportare(),
            'filtriEsclusione'   => self::filtriEsclusione(),
        ]);
    }

    /** Esportazione Excel dei sinistri: solo per le agenzie che l'hanno in config/agenzie.php. */
    public static function puoEsportare(): bool
    {
        return (bool) config('agenzie.'.TenantContext::id().'.esporta_sinistri');
    }

    /** Filtri "tutti tranne" (stati esclusi, campo diverso da): solo per le agenzie che li hanno in config/agenzie.php. */
    public static function filtriEsclusione(): bool
    {
        return (bool) config('agenzie.'.TenantContext::id().'.filtri_esclusione');
    }

    /** Excel dei sinistri con gli stessi filtri e lo stesso ordine della lista, tutti (non solo la pagina). */
    public function esporta(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        abort_unless(self::puoEsportare(), 403);

        $schema = auth()->user()->tenant?->getCustomFieldsSchema() ?? [];
        $righe = \App\Support\EsportaSinistri::righe(
            $this->queryElenco($request, $schema)
                ->with(['currentStatus', 'utenteCreatore:id,name', 'cliente:id,nome,email,telefono', 'veicolo:id,targa,marca,modello'])
                ->get(),
            $schema,
        );

        return response()->streamDownload(
            fn () => \App\Support\EsportaSinistri::xlsx($righe),
            'sinistri-'.now()->format('Y-m-d').'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    /** Filtri e ordinamento della lista sinistri (usati anche dall'esportazione Excel). */
    private function queryElenco(Request $request, array $customFieldsSchema): Builder
    {
        $customFieldNames = collect($customFieldsSchema)->pluck('name')->all();

        // Ordinamento: colonne fisse oppure un campo personalizzato del tenant (whitelist,
        // per evitare che un valore arbitrario finisca in un path JSON della query).
        $sortableColumns = ['id', 'cliente', 'current_status_id', 'data_prossimo_avviso', 'utente_creatore', 'created_at'];
        $sortField         = (string) $request->input('sort_field', 'data_prossimo_avviso');
        $sortDir           = $request->input('sort_dir') === 'asc' ? 'asc' : 'desc';
        $isCustomFieldSort = in_array($sortField, $customFieldNames, true);
        if (! $isCustomFieldSort && ! in_array($sortField, $sortableColumns, true)) {
            $sortField = 'data_prossimo_avviso';
        }

        // Filtro per campo personalizzato: stessa whitelist del sort.
        $filterField       = $request->input('filter_field');
        $filterValue       = $request->input('filter_value');
        $filterFieldSchema = collect($customFieldsSchema)->firstWhere('name', $filterField);
        $diverso           = self::filtriEsclusione() && $request->input('filter_op') === 'diverso';
        $escludiStati      = array_values(array_filter(array_map('intval', (array) $request->input('escludi_stati', []))));

        return Pratica::query()
            ->when(
                $request->filled('search'),
                fn (Builder $q) => $q->where(function (Builder $q) use ($request): void {
                    $term = '%' . $request->search . '%';
                    $q->where('id', 'like', $term)
                      ->orWhereRaw('CAST(custom_fields AS CHAR) LIKE ?', [$term])
                      ->orWhereRaw('CAST(tags AS CHAR) LIKE ?', [$term])
                      ->orWhereHas('cliente', fn (Builder $c) => $c->where('nome', 'like', $term))
                      // Targa scritta con o senza spazi/trattini ("AB 123 CD" trova "AB123CD").
                      ->orWhereHas('veicolo', fn (Builder $v) => $v->whereRaw(
                          "REPLACE(REPLACE(UPPER(targa), ' ', ''), '-', '') LIKE ?",
                          ['%' . str_replace([' ', '-'], '', mb_strtoupper((string) $request->search)) . '%']
                      ));
                })
            )
            ->when(
                $request->filled('tag'),
                fn (Builder $q) => $q->whereJsonContains('tags', (string) $request->input('tag'))
            )
            ->when(
                $request->filled('status_id'),
                fn (Builder $q) => $q->where('current_status_id', $request->integer('status_id'))
            )
            // "Tutti tranne": stati da escludere (anche più di uno).
            ->when(
                self::filtriEsclusione() && $escludiStati !== [],
                fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereNull('current_status_id')->orWhereNotIn('current_status_id', $escludiStati))
            )
            ->when(
                $filterFieldSchema && $filterValue !== null && $filterValue !== '',
                function (Builder $q) use ($filterFieldSchema, $filterValue, $diverso): void {
                    $key = "custom_fields->{$filterFieldSchema['name']}";
                    $valore = $filterFieldSchema['type'] === 'boolean' ? filter_var($filterValue, FILTER_VALIDATE_BOOLEAN) : $filterValue;
                    [$op, $valore] = match ($filterFieldSchema['type']) {
                        'boolean', 'date', 'number', 'select' => ['=', $valore],
                        default                               => ['like', '%' . $filterValue . '%'],
                    };
                    // "Diverso da": anche i sinistri dove il campo è vuoto.
                    $diverso
                        ? $q->where(fn (Builder $q) => $q->whereNull($key)->orWhere($key, $op === 'like' ? 'not like' : '!=', $valore))
                        : $q->where($key, $op, $valore);
                }
            )
            ->when(
                $isCustomFieldSort,
                fn (Builder $q) => $q->orderBy("custom_fields->{$sortField}", $sortDir)
            )
            ->when(
                ! $isCustomFieldSort && $sortField === 'cliente',
                fn (Builder $q) => $q->orderBy(Cliente::select('nome')->whereColumn('clienti.id', 'pratiche.cliente_id'), $sortDir)
            )
            ->when(
                ! $isCustomFieldSort && $sortField === 'current_status_id',
                fn (Builder $q) => $q->orderBy(TenantStatus::select('order')->whereColumn('tenant_statuses.id', 'pratiche.current_status_id'), $sortDir)
            )
            ->when(
                ! $isCustomFieldSort && $sortField === 'utente_creatore',
                fn (Builder $q) => $q->orderBy(User::select('name')->whereColumn('users.id', 'pratiche.utente_creatore_id'), $sortDir)
            )
            ->when(
                ! $isCustomFieldSort && in_array($sortField, ['id', 'data_prossimo_avviso', 'created_at'], true),
                fn (Builder $q) => $q->orderBy($sortField, $sortDir)
            );
    }

    public function kanban(): Response
    {
        $user   = auth()->user();
        $tenant = $user->tenant;

        abort_unless($tenant !== null, 403, 'Nessun tenant associato a questo account.');

        $statuses = $tenant->statuses;

        // Prossimo avviso più vicino in cima (le scadute prima di tutte); senza data in fondo.
        // L'ordine è globale, quindi vale per ogni colonna anche dopo lo spostamento di una scheda.
        $pratiche = Pratica::with(['cliente:id,nome', 'veicolo:id,targa,marca,modello'])
            ->orderByRaw('data_prossimo_avviso is null')
            ->orderBy('data_prossimo_avviso')
            ->orderBy('id')
            ->get(['id', 'tenant_id', 'custom_fields', 'cliente_id', 'veicolo_id', 'compagnia', 'current_status_id', 'data_prossimo_avviso', 'tags', 'created_at']);

        $periti = Contatto::tag(Contatto::TAG_PERITO)->where('is_active', true)->orderBy('nome')->get(['id', 'nome']);

        return Inertia::render('Pratiche/Kanban', [
            'statuses'      => $statuses,
            'pratiche'      => $pratiche,
            'periti'        => $periti,
            // Gli esterni non vedono la rubrica (come in ContattoController).
            'rubrica'       => auth()->user()->role === 'external' ? [] : self::rubricaApertura(),
            // Per aprire un sinistro direttamente dalla Board.
            'compagnie'     => $this->compagnie(),
            'chiediVeicolo' => $tenant->hasFeature('veicoli'),
            'nuovaPraticaId' => session('nuova_pratica_id'),
            'tagUsati'      => Pratica::tagUsati($tenant->id),
        ]);
    }

    public function create(): Response
    {
        $user   = auth()->user();
        $tenant = $user->tenant;

        abort_unless($tenant !== null, 403, 'Nessun tenant associato a questo account.');

        return Inertia::render('Pratiche/Create', [
            // I clienti si cercano mentre si digita (clienti.cerca): non si caricano più tutti nella pagina.
            'chiediVeicolo' => $tenant->hasFeature('veicoli'),
            'periti'  => Contatto::tag(Contatto::TAG_PERITO)->where('is_active', true)->orderBy('nome')->get(['id', 'nome']),
            'rubrica' => $user->role === 'external' ? [] : self::rubricaApertura(),
            'compagnie' => $this->compagnie(),
        ]);
    }

    public function store(StorePraticaRequest $request): RedirectResponse
    {
        $user   = auth()->user();
        $tenant = $user->tenant;

        $statoIniziale = $tenant->initialStatus();
        abort_unless($statoIniziale !== null, 422, 'Nessuno stato iniziale configurato per questo tenant. Contatta l\'amministratore della piattaforma.');

        $pratica = DB::transaction(function () use ($request, $user, $tenant, $statoIniziale): Pratica {
            $pratica = Pratica::create([
                'tenant_id'            => $tenant->id,
                'utente_creatore_id'   => $user->id,
                'cliente_id'           => $request->integer('cliente_id'),
                'veicolo_id'           => $request->filled('veicolo_id') ? $request->integer('veicolo_id') : null,
                'compagnia'            => $request->input('compagnia') ?: null,
                'conducente_nome'      => trim((string) $request->input('conducente_nome')) ?: null,
                'conducente_telefono'  => trim((string) $request->input('conducente_telefono')) ?: null,
                'current_status_id'    => $statoIniziale->id,
                'data_prossimo_avviso' => now()->addDays($tenant->noticeDaysFor($statoIniziale->id))->toDateString(),
                // Altre categorie della rubrica scelte in apertura (es. studio peritale): facoltative.
                'contatti'             => $this->contattiApertura($request) ?: null,
            ]);

            Ispezione::create([
                'tenant_id'           => $tenant->id,
                'pratica_id'          => $pratica->id,
                'perito_contatto_id'  => $request->filled('perito_contatto_id') ? $request->integer('perito_contatto_id') : null,
                'carrozzeria_contatto_id' => $request->filled('carrozzeria_contatto_id') ? $request->integer('carrozzeria_contatto_id') : null,
                'stato'               => 'pianificata',
            ]);

            return $pratica;
        });

        // Automazioni "Nuovo sinistro aperto": come per i cambi di stato si chiede conferma
        // (finestra mostrata dalla pagina successiva, AutomazioniApertura nel layout).
        $daConfermare = Automation::where('tenant_id', $tenant->id)->where('trigger_type', 'pratica_created')->where('is_active', true)->exists();
        if ($daConfermare) {
            session()->flash('apertura_pratica_id', $pratica->id);
        }

        // Aperto dalla Board: si resta sulla Board e la nuova scheda viene evidenziata.
        if ($request->input('da') === 'kanban') {
            return redirect()
                ->route('pratiche.kanban')
                ->with('success', "Sinistro #{$pratica->id} aperto.")
                ->with('nuova_pratica_id', $pratica->id);
        }

        $redirect = redirect()
            ->route('pratiche.show', $pratica)
            ->with('success', "Sinistro #{$pratica->id} creato con successo.");

        // Agenzia in prova al suo primo sinistro: il passo dopo è caricare i clienti.
        $tenant = $request->user()->tenant;
        if ($tenant?->billingState() === 'prova' && Pratica::where('tenant_id', $tenant->id)->count() === 1) {
            $redirect->with('primi_passi', 'importa_clienti');
        }

        return $redirect;
    }

    public function show(Pratica $pratica): Response
    {
        $pratica->load([
            'tenant.statuses',
            'utenteCreatore:id,name,email',
            'currentStatus',
            'cliente:id,nome,telefono,email,indirizzo,cap,citta,provincia,codice_fiscale,partita_iva,custom_fields',
            'veicolo:id,targa,marca,modello,telaio,data_immatricolazione',
            'note.user:id,name',
            'allegati.category:id,name',
            'ispezioni.peritoContatto:id,nome,telefono,email',
            'ispezioni.carrozzeriaContatto:id,nome,telefono,email',
        ]);

        $pratica->logView();

        $tenantId  = TenantContext::id();
        $allCats   = DocumentCategory::orderBy('name')->get(['id', 'name']);
        $pivotRows = DB::table('tenant_document_categories')
            ->where('tenant_id', $tenantId)
            ->get()
            ->keyBy('document_category_id');

        $enabledCategories = $allCats
            ->filter(fn ($cat) => ! $pivotRows->has($cat->id) || (bool) $pivotRows[$cat->id]->is_enabled)
            ->map(fn ($cat) => [
                'id'               => $cat->id,
                'name'             => $cat->name,
                'max_file_size_mb' => $pivotRows->has($cat->id) ? (int) $pivotRows[$cat->id]->max_file_size_mb : 50,
            ])
            ->values();

        $moduleTemplates = ModuleTemplate::orderBy('name')
            ->get(['id', 'name', 'fields_schema', 'pdf_template_s3_key', 'output_document_category_id']);

        $praticaModules = PraticaModule::where('pratica_id', $pratica->id)
            ->get(['id', 'module_template_id', 'values']);

        $contatti    = Contatto::where('is_active', true)->orderBy('nome')->get(['id', 'tags', 'nome']);
        $periti      = $contatti->filter(fn ($c) => $c->hasTag(Contatto::TAG_PERITO))->values();
        $carrozzerie = $contatti->filter(fn ($c) => $c->hasTag(Contatto::TAG_CARROZZERIA))->values();

        $fieldDictionary = FieldDictionaryEntry::where('tenant_id', $tenantId)
            ->get(['key', 'source_type', 'source_field']);

        return Inertia::render('Pratiche/Show', [
            'pratica'         => $pratica,
            'puoEliminare'    => self::puoEliminare($pratica),
            'categorieRubrica' => auth()->user()->role === 'external' ? [] : self::categorieRubrica(),
            'firme'           => FirmaEmailController::elenco(),
            'categories'      => $enabledCategories,
            'moduleTemplates' => $moduleTemplates,
            'praticaModules'  => $praticaModules,
            'periti'          => $periti,
            'carrozzerie'     => $carrozzerie,
            'fieldDictionary' => $fieldDictionary,
            'tagUsati'        => Pratica::tagUsati($pratica->tenant_id),
            'compagnie'       => $this->compagnie(),
            'blocchi'         => $pratica->tenant?->blocchiSinistro() ?? \App\Support\BlocchiSinistro::normalizza(null),
        ]);
    }

    public function edit(Pratica $pratica): Response
    {
        $pratica->load('currentStatus');

        $tenant = auth()->user()->tenant?->load('statuses');

        return Inertia::render('Pratiche/Edit', [
            'pratica' => $pratica,
            'puoEliminare' => self::puoEliminare($pratica),
            'tenant'  => $tenant,
            'compagnie' => $this->compagnie(),
        ]);
    }

    public function update(UpdatePraticaRequest $request, Pratica $pratica): RedirectResponse
    {
        $tenant       = auth()->user()->tenant;
        $schema       = $tenant->getCustomFieldsSchema();
        $customFields = [];
        foreach ($schema as $field) {
            $key = $field['name'];
            if ($request->has("custom_fields.{$key}")) {
                $customFields[$key] = $request->input("custom_fields.{$key}");
            }
        }

        $oldStatusId    = $pratica->current_status_id;
        $oldCustomFields = $pratica->custom_fields ?? [];
        $newStatusId    = $request->current_status_id;
        $skip           = $request->boolean('skip_confirmable_automations', false);
        $overrides      = AutomationPlanner::normalizeOverrides($request->input('automation_overrides'));

        $pratica->update([
            'current_status_id' => $newStatusId,
            'custom_fields'     => $customFields ?: null,
        // La compagnia non la cambiano gli esterni (come in updateCompagnia).
        ] + ($request->has('compagnia') && $request->user()->role !== 'external' ? ['compagnia' => trim((string) $request->input('compagnia')) ?: null] : []));

        // Event-driven: lancia il sistema Automazioni se lo stato è cambiato.
        if ($newStatusId && $newStatusId != $oldStatusId) {
            event(new PraticaStatoAggiornato($pratica, $oldStatusId, $newStatusId, $skip, $overrides));
        }

        // Event-driven: lancia il sistema Automazioni per ogni campo data osservato che è cambiato.
        foreach ($schema as $field) {
            if ($field['type'] !== 'date') {
                continue;
            }
            $key = $field['name'];
            $old = (string) ($oldCustomFields[$key] ?? '');
            $new = (string) ($customFields[$key] ?? '');
            if ($old !== $new) {
                event(new PraticaCampoDataAggiornato($pratica, $key, $skip, $overrides));
            }
        }

        return redirect()
            ->route('pratiche.show', $pratica)
            ->with('success', 'Pratica aggiornata.');
    }

    /**
     * PATCH /pratiche/{pratica}/status
     * Cambio rapido di stato dalla pagina di dettaglio e dal Kanban.
     *
     * Sicurezza multi-tenant:
     *  1. Route model binding su Pratica rispetta BelongsToTenant → 404 se pratica di altro tenant.
     *  2. La closure di validazione verifica che current_status_id appartenga allo stesso tenant.
     */
    /**
     * Compagnia del sinistro, cambiata dalla scheda: serve soprattutto per i sinistri
     * aperti prima che l'agenzia avesse la lista compagnie (prima restava vuota per sempre).
     */
    public function updateCompagnia(Request $request, Pratica $pratica): RedirectResponse
    {
        abort_unless((int) $pratica->tenant_id === (int) TenantContext::id(), 404);
        abort_if($request->user()->role === 'external', 403);

        $data = $request->validate(['compagnia' => ['nullable', 'string', 'max:255']]);
        $pratica->update(['compagnia' => trim((string) ($data['compagnia'] ?? '')) ?: null]);

        return back();
    }

    /** Tag del sinistro (etichette libere, max 10): li cambia chiunque dell'agenzia tranne gli esterni. */
    public function updateTag(Request $request, Pratica $pratica): RedirectResponse
    {
        abort_unless((int) $pratica->tenant_id === (int) TenantContext::id(), 404);
        abort_if($request->user()->role === 'external', 403);

        $data = $request->validate([
            'tags' => ['present', 'array', 'max:10'],
            'tags.*' => ['nullable', 'string', 'max:30'],
        ], ['tags.max' => 'Al massimo 10 tag per sinistro.', 'tags.*.max' => 'Ogni tag può avere al massimo 30 caratteri.']);

        $tags = Pratica::pulisciTag($data['tags']);
        $pratica->update(['tags' => $tags ?: null]);

        return back();
    }

    /** Data del prossimo avviso scelta a mano (es. "risentiamoci tra 10 giorni"); vuota = nessun avviso. */
    public function updateAvviso(Request $request, Pratica $pratica): RedirectResponse
    {
        abort_unless((int) $pratica->tenant_id === (int) TenantContext::id(), 404);
        abort_if($request->user()->role === 'external', 403);

        $data = $request->validate([
            'data_prossimo_avviso' => ['nullable', 'date', 'after_or_equal:today', 'before:+3 years'],
        ], [
            'data_prossimo_avviso.after_or_equal' => 'La data del prossimo avviso non può essere nel passato.',
            'data_prossimo_avviso.before' => 'Scegli una data entro tre anni.',
        ]);

        $pratica->update(['data_prossimo_avviso' => $data['data_prossimo_avviso'] ?? null]);

        return back()->with('success', $pratica->data_prossimo_avviso
            ? 'Prossimo avviso spostato al '.$pratica->data_prossimo_avviso->format('d/m/Y').'.'
            : 'Avvisi sospesi per questo sinistro.');
    }

    public function updateStatus(Request $request, Pratica $pratica, TenantMailerResolver $mailer): RedirectResponse|JsonResponse
    {
        $tenantId = TenantContext::id();

        $request->validate([
            'current_status_id' => [
                'nullable',
                'exists:tenant_statuses,id',
                function ($attr, $value, $fail) use ($tenantId): void {
                    if ($value && ! \App\Models\TenantStatus::where('id', $value)->where('tenant_id', $tenantId)->exists()) {
                        $fail('Stato non valido per questo tenant.');
                    }
                },
            ],
        ]);

        $oldStatusId = $pratica->current_status_id;
        $newStatusId = $request->integer('current_status_id') ?: null;
        $skip        = $request->boolean('skip_confirmable_automations', false);
        $overrides   = AutomationPlanner::normalizeOverrides($request->input('automation_overrides'));

        $pratica->update(['current_status_id' => $newStatusId]);

        // Legacy: notifica email diretta tramite flag send_email_notification sullo stato
        if ($newStatusId) {
            $stato = TenantStatus::find($newStatusId);
            // Come le automazioni: non parte se nella conferma sono state bloccate o se questa
            // voce è stata esclusa; se sono stati cambiati i destinatari, va a quelli.
            $ovStato = $overrides[AutomationPlanner::EMAIL_STATO] ?? null;
            if ($stato && $stato->send_email_notification && ! $skip && ($ovStato['send'] ?? true)) {
                $fields = $pratica->custom_fields ?? [];
                $pratica->loadMissing('cliente');
                $emailCliente = $ovStato
                    ? (collect($ovStato['recipients'])->pluck('email')->filter()->first())
                    : ($pratica->cliente?->email ?? $fields['email'] ?? $fields['email_cliente'] ?? $fields['email_contatto'] ?? null);
                if ($emailCliente && filter_var($emailCliente, FILTER_VALIDATE_EMAIL)) {
                    $pratica->load('tenant');
                    try {
                        // Sincrono (non ->queue()): il mittente può essere specifico
                        // del tenant, e quella configurazione al volo non
                        // sopravvivrebbe al passaggio a un worker separato se
                        // l'invio fosse accodato.
                        $mailer->send($pratica->tenant, $emailCliente, new PraticaStatoAggiornatoMail($pratica, $stato, $emailCliente), [], ['tipo' => 'stato', 'pratica_id' => $pratica->id]);
                    } catch (\Throwable $e) {
                        Log::error('PraticaController::updateStatus: invio email fallito', [
                            'pratica_id' => $pratica->id,
                            'tenant_id'  => $pratica->tenant_id,
                            'errore'     => $e->getMessage(),
                        ]);
                    }
                }
            }
        }

        // Event-driven: lancia il sistema Automazioni per il nuovo stato
        if ($newStatusId) {
            event(new PraticaStatoAggiornato($pratica, $oldStatusId, $newStatusId, $skip, $overrides));
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return redirect()
            ->back()
            ->with('success', 'Stato aggiornato.');
    }

    public function destroy(Pratica $pratica): RedirectResponse
    {
        abort_unless(self::puoEliminare($pratica), 403, 'Solo l\'amministratore dell\'agenzia o chi ha aperto il sinistro può eliminarlo.');

        // I file degli allegati non spariscono con le righe in cascata: si tolgono dallo storage uno per uno.
        $servizio = app(\App\Services\AllegatoService::class);
        foreach ($pratica->allegati()->get() as $allegato) {
            $servizio->delete($allegato);
        }
        $numero = $pratica->id;
        $pratica->delete();

        return redirect()
            ->route('pratiche.index')
            ->with('success', "Sinistro #{$numero} eliminato.");
    }

    /**
     * Contatti della rubrica assegnati al sinistro per categoria (es. "studio peritale"): le automazioni
     * con destinatario "Studio peritale del sinistro" scrivono a quello scelto qui.
     */
    public function updateContatti(Request $request, Pratica $pratica): JsonResponse
    {
        abort_if(auth()->user()->role === 'external', 403);
        $data = $request->validate(['contatti' => ['present', 'array', 'max:20'], 'contatti.*' => ['nullable', 'integer']]);

        $puliti = [];
        foreach ($data['contatti'] as $categoria => $id) {
            $categoria = Contatto::normalizeTag((string) $categoria);
            if ($categoria === '' || ! $id) {
                continue;
            }
            $contatto = Contatto::where('is_active', true)->tag($categoria)->find($id);
            abort_unless($contatto, 422, "Il contatto scelto non è nella categoria «{$categoria}» della rubrica.");
            $puliti[$categoria] = $contatto->id;
        }
        $pratica->update(['contatti' => $puliti ?: null]);

        return response()->json(['contatti' => $puliti]);
    }

    /** {categoria: contatto} scelti in apertura, solo contatti attivi davvero in quella categoria. */
    private function contattiApertura(Request $request): array
    {
        $puliti = [];
        foreach ((array) $request->input('contatti', []) as $categoria => $id) {
            $categoria = Contatto::normalizeTag((string) $categoria);
            if ($categoria === '' || ! $id || in_array($categoria, [Contatto::TAG_PERITO, Contatto::TAG_CARROZZERIA], true)) {
                continue;
            }
            if ($c = Contatto::where('is_active', true)->tag($categoria)->find((int) $id)) {
                $puliti[$categoria] = $c->id;
            }
        }

        return $puliti;
    }

    /** Categorie della rubrica da proporre all'apertura (tutte: studio peritale, perito, carrozzeria…), facoltative. */
    public static function rubricaApertura(): array
    {
        $ordine = ['studio peritale' => 0, Contatto::TAG_PERITO => 1, Contatto::TAG_CARROZZERIA => 2, 'liquidatore' => 3];

        return Contatto::where('is_active', true)->orderBy('nome')->get(['id', 'nome', 'tags'])
            ->flatMap(fn (Contatto $c) => collect($c->tags ?? [])->map(fn ($t) => ['tag' => $t, 'contatto' => ['id' => $c->id, 'label' => $c->nome]]))
            ->groupBy('tag')
            ->map(fn ($righe, $tag) => ['tag' => $tag, 'contatti' => $righe->pluck('contatto')->values()])
            ->sortBy(fn ($c) => [$ordine[$c['tag']] ?? 9, $c['tag']])
            ->values()->all();
    }

    /** Categorie della rubrica (oltre a perito e carrozzeria, che hanno già il loro posto) con i loro contatti. */
    public static function categorieRubrica(): array
    {
        return Contatto::where('is_active', true)->orderBy('nome')->get(['id', 'nome', 'email', 'telefono', 'tags'])
            ->flatMap(fn (Contatto $c) => collect($c->tags ?? [])->map(fn ($t) => ['tag' => $t, 'contatto' => ['id' => $c->id, 'nome' => $c->nome, 'email' => $c->email, 'telefono' => $c->telefono]]))
            ->reject(fn ($r) => in_array($r['tag'], [Contatto::TAG_PERITO, Contatto::TAG_CARROZZERIA], true))
            ->groupBy('tag')
            ->map(fn ($righe, $tag) => ['tag' => $tag, 'contatti' => $righe->pluck('contatto')->values()])
            ->sortKeys()->values()->all();
    }

    /** Eliminare è irreversibile: amministratore dell'agenzia, superadmin o chi ha aperto il sinistro. */
    public static function puoEliminare(Pratica $pratica): bool
    {
        $user = auth()->user();

        return in_array($user?->role, ['tenant-admin', 'superadmin'], true)
            || ($user?->role === 'user' && $pratica->utente_creatore_id === $user->id);
    }

    /**
     * Compagnie assicurative selezionabili all'apertura del sinistro: sono la lista
     * valori con slug "compagnie" del tenant (modificabile da Liste). Vuota = il
     * menu a tendina non compare.
     *
     * @return array<int, string>
     */
    private function compagnie(): array
    {
        return ListaValori::where('slug', 'compagnie')->first()?->items ?? [];
    }
}
