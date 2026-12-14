<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\Billing\StripeBilling;
use App\Services\MetaConversions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Abbonamento del tenant: pagina in app (/abbonamento) e link di pagamento senza login
 * (/paga/{tenant}, firmato) che il superadmin manda al cliente dopo la demo.
 * Pagare e gestire l'abbonamento è riservato all'amministratore dell'agenzia.
 */
class AbbonamentoController extends Controller
{
    public function show(Request $request): Response
    {
        $tenant = $this->tenant($request);

        return Inertia::render('Abbonamento/Index', [
            'billing'  => $tenant->billingSummary(),
            'canManage' => $request->user()->isTenantAdmin(),
            'stripeReady' => StripeBilling::configured(),
            'trialDays' => $tenant->trialDays(),
        ]);
    }

    public function checkout(Request $request, StripeBilling $billing): HttpResponse
    {
        $tenant = $this->tenantAdmin($request);
        $interval = $request->validate(['interval' => ['required', 'in:month,year']])['interval'];

        if ($tenant->hasSubscription()) {
            return redirect()->route('abbonamento')->with('error', 'L\'abbonamento è già attivo.');
        }

        return $this->toStripe(fn () => $billing->checkoutUrl(
            $tenant,
            $interval,
            route('abbonamento.attivo'),
            route('abbonamento'),
            $request->user()->email,
            $tenant->trialDays(),
        ));
    }

    /** Pagamento dentro la pagina (Stripe.js): client secret della sessione Checkout. */
    public function sessione(Request $request, StripeBilling $billing): JsonResponse
    {
        $tenant = $this->tenantAdmin($request);
        $interval = $request->validate(['interval' => ['required', 'in:month,year']])['interval'];

        abort_if($tenant->hasSubscription(), 409, 'L\'abbonamento è già attivo.');
        abort_unless(StripeBilling::configured(), 503, 'Pagamento non ancora disponibile.');

        try {
            $secret = $billing->embeddedClientSecret($tenant, $interval, route('abbonamento.attivo'), $request->user()->email, $tenant->trialDays());
        } catch (\Throwable $e) {
            Log::error('Stripe: sessione incorporata non disponibile', ['tenant' => $tenant->id, 'error' => $e->getMessage()]);
            abort(503, 'Al momento non riusciamo ad aprire il pagamento. Riprova tra qualche minuto.');
        }

        return response()->json(['clientSecret' => $secret]);
    }

    /** Ritorno dal Checkout: attiva subito, senza aspettare il webhook. */
    public function attivo(Request $request, StripeBilling $billing): RedirectResponse
    {
        $tenant = $this->tenant($request);

        if ($request->filled('session_id') && StripeBilling::configured()) {
            try {
                $billing->completeCheckout($tenant, (string) $request->string('session_id'));
            } catch (\Throwable $e) {
                Log::warning('Stripe: verifica sessione al ritorno fallita', ['tenant' => $tenant->id, 'error' => $e->getMessage()]);
            }
        }

        $tenant->refresh();

        if ($tenant->billingState() === 'prova') {
            // Prova attivata: evento per Meta (browser + server, stesso event_id).
            $eventId = "sp-prova-{$tenant->id}";
            MetaConversions::send($request, 'StartTrial', $eventId, $request->user(), ['value' => 0, 'currency' => 'EUR', 'predicted_ltv' => 297]);
            $request->session()->flash('traccia', ['event' => 'StartTrial', 'eventID' => $eventId, 'params' => ['value' => 0, 'currency' => 'EUR', 'predicted_ltv' => 297], 'canonico' => 'trial_started',
                // La prova parte inserendo la carta: i due eventi nascono insieme.
                'anche' => [['event' => 'AddPaymentInfo', 'eventID' => "sp-carta-{$tenant->id}", 'params' => [], 'canonico' => 'card_added']],
            ]);

            // Prima la call col tecnico (se c'è il calendario), poi il primo sinistro e i clienti: chi mette dentro i suoi dati resta.
            if (config('billing.onboarding_url') && $tenant->getSetting('registrazione_da_solo')) {
                return redirect()->route('registrati.onboarding');
            }

            return redirect()->route('pratiche.create')->with('primi_passi', 'primo_sinistro');
        }

        return $tenant->hasAccess()
            ? redirect()->route('abbonamento')->with('success', 'Abbonamento attivo. Grazie!')
            : redirect()->route('abbonamento')->with('success', 'Pagamento ricevuto: l\'attivazione richiede qualche secondo, ricarica la pagina tra poco.');
    }

    public function annuale(Request $request, StripeBilling $billing): RedirectResponse
    {
        $tenant = $this->tenantAdmin($request);

        if (! $tenant->hasSubscription() || $tenant->subscription_interval !== 'month') {
            return back()->with('error', 'Il passaggio all\'annuale è possibile solo da un abbonamento mensile attivo.');
        }

        try {
            $billing->switchToYearly($tenant);
        } catch (\Throwable $e) {
            Log::error('Stripe: passaggio ad annuale fallito', ['tenant' => $tenant->id, 'error' => $e->getMessage()]);

            return back()->with('error', 'Non siamo riusciti a completare il passaggio (pagamento non riuscito?). Controlla la carta in "Gestisci pagamento" e riprova.');
        }

        return back()->with('success', 'Fatto: ora l\'abbonamento è annuale. Il credito del mese già pagato è stato scalato.');
    }

    public function portale(Request $request, StripeBilling $billing): HttpResponse
    {
        $tenant = $this->tenantAdmin($request);

        if (! $tenant->stripe_customer_id) {
            return back()->with('error', 'Nessun abbonamento da gestire.');
        }

        return $this->toStripe(fn () => $billing->portalUrl($tenant, route('abbonamento')));
    }

    // ── Link di pagamento senza login ──────────────────────────────────────

    // ?prova=7|14|30 lo sceglie il superadmin creando il link ed è coperto dalla firma (middleware
    // signed). I link senza ?prova, mandati prima della scelta, restano com'erano: prova standard
    // (config billing.trial_days, 30 giorni). Un valore non ammesso non passa mai: vale la standard.

    public function paga(Request $request, Tenant $tenant): Response
    {
        $prova = Tenant::provaScelta($request->query('prova'));

        return Inertia::render('Abbonamento/Paga', [
            'tenantName'  => $tenant->name,
            'billing'     => $tenant->billingSummary(),
            'stripeReady' => StripeBilling::configured(),
            'checkoutUrl' => $tenant->paymentLink($prova, 'paga.checkout'),
            'trialDays'   => $tenant->trialDays($prova),
        ]);
    }

    public function pagaCheckout(Request $request, Tenant $tenant, StripeBilling $billing): HttpResponse
    {
        $interval = $request->validate(['interval' => ['required', 'in:month,year']])['interval'];
        $prova = Tenant::provaScelta($request->query('prova'));

        if ($tenant->isBilledExternally() || $tenant->hasSubscription()) {
            return redirect($tenant->paymentLink($prova));
        }

        return $this->toStripe(fn () => $billing->checkoutUrl(
            $tenant,
            $interval,
            $tenant->paymentLink($prova, 'paga.grazie'),
            $tenant->paymentLink($prova),
            $tenant->users()->where('role', 'tenant-admin')->orderBy('id')->value('email'),
            $tenant->trialDays($prova),
        ));
    }

    public function pagaGrazie(Request $request, Tenant $tenant, StripeBilling $billing): Response
    {
        // session_id lo aggiunge Stripe dopo la firma: va escluso dalla verifica (prova invece è firmato).
        abort_unless($request->hasValidSignatureWhileIgnoring(['session_id']), 403);

        if ($request->filled('session_id') && StripeBilling::configured()) {
            try {
                $billing->completeCheckout($tenant, (string) $request->string('session_id'));
            } catch (\Throwable $e) {
                Log::warning('Stripe: verifica sessione al ritorno fallita', ['tenant' => $tenant->id, 'error' => $e->getMessage()]);
            }
        }

        $tenant->refresh();
        $inProva = $tenant->billingState() === 'prova';
        $interval = $tenant->subscription_interval === 'year' ? 'year' : 'month';

        $stato = $tenant->billingState();

        return Inertia::render('Abbonamento/Grazie', [
            'tenantName'  => $tenant->name,
            'attivo'      => $tenant->hasAccess(),
            'provaFino'   => $inProva ? $tenant->subscription_ends_at?->format('d/m/Y') : null,
            'giorniProva' => $inProva ? (Tenant::provaScelta($request->query('prova')) ?? (int) config('billing.trial_days')) : null,
            'prezzoCents' => $tenant->priceCents($interval),
            'interval'    => $interval,
            // Eventi di conversione per Umami, GA4 e pixel (solo nel browser, una volta per agenzia).
            'traccia'     => match (true) {
                ! $request->filled('session_id') => null,
                $stato === 'prova'  => ['event' => 'StartTrial', 'eventID' => "sp-prova-{$tenant->id}", 'params' => ['value' => 0, 'currency' => 'EUR'], 'canonico' => 'trial_started',
                    'anche' => [['event' => 'AddPaymentInfo', 'eventID' => "sp-carta-{$tenant->id}", 'params' => [], 'canonico' => 'card_added']]],
                $stato === 'attivo' => ['event' => 'Purchase', 'eventID' => "sp-pagamento-{$tenant->id}", 'canonico' => 'payment_completed',
                    'params' => ['value' => $tenant->priceCents($tenant->subscription_interval ?? 'month') / 100, 'currency' => 'EUR', 'transaction_id' => "sp-pagamento-{$tenant->id}"]],
                default => null,
            },
        ]);
    }

    // ──────────────────────────────────────────────────────────────────────

    private function tenant(Request $request): Tenant
    {
        $tenant = $request->user()->tenant;
        abort_unless($tenant && ! $tenant->isBilledExternally(), 404);

        return $tenant;
    }

    private function tenantAdmin(Request $request): Tenant
    {
        abort_unless($request->user()->isTenantAdmin(), 403, 'Solo l\'amministratore dell\'agenzia può gestire l\'abbonamento.');

        return $this->tenant($request);
    }

    /** Redirect a una pagina Stripe; se Stripe non risponde, torna indietro con un messaggio. */
    private function toStripe(callable $url): HttpResponse
    {
        if (! StripeBilling::configured()) {
            return back()->with('error', 'Pagamento non ancora disponibile: riprova tra poco.');
        }

        try {
            return Inertia::location($url());
        } catch (\Throwable $e) {
            Log::error('Stripe: pagina di pagamento non disponibile', ['error' => $e->getMessage()]);

            return back()->with('error', 'Al momento non riusciamo ad aprire il pagamento. Riprova tra qualche minuto o scrivici.');
        }
    }
}
