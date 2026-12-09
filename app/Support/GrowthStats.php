<?php

namespace App\Support;

use App\Models\SignupEvent;
use App\Models\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Numeri aggregati della crescita: registrazioni per fonte, imbuto, paganti e fonti LLM.
 * Li leggono la pagina /superadmin/provenienza e GET /api/growth/stats (agenti): solo conteggi,
 * mai email, nomi, IP o nomi di agenzie. Stessa forma in FusionWA e Fusion CRM.
 */
class GrowthStats
{
    public const GIORNI_MAX = 365;

    public const GIORNI_PREDEFINITI = 30;

    /** Stati Stripe di chi sta pagando (la prova non conta). */
    private const PAGANTE = ['active', 'past_due'];

    public static function giorni(mixed $valore): int
    {
        $giorni = filter_var($valore, FILTER_VALIDATE_INT);

        return $giorni === false ? self::GIORNI_PREDEFINITI : max(1, min(self::GIORNI_MAX, $giorni));
    }

    public static function dati(int $days): array
    {
        $until = now();
        $since = $until->copy()->subDays($days);

        $registrazioni = SignupEvent::where('esito', 'SUCCESS')->where('created_at', '>=', $since)->get();
        $llm = $registrazioni->whereNotNull('llm_source');

        // Agenzie vere: fuori gli account demo e di prova interni (come nella dashboard superadmin).
        $tenants = Tenant::all()->reject(fn (Tenant $t) => $t->getSetting('demo') || $t->getSetting('prova'))->keyBy('id');
        $coorte = $registrazioni->pluck('tenant_id')->filter()->unique()->map(fn ($id) => $tenants->get($id))->filter();
        $conSinistri = DB::table('pratiche')->whereIn('tenant_id', $coorte->pluck('id'))->distinct()->pluck('tenant_id');
        $prove = $coorte->filter(fn (Tenant $t) => $t->stripe_subscription_id !== null)->count();

        $paganti = $tenants->filter(fn (Tenant $t) => self::pagante($t));
        $fonti = SignupEvent::where('esito', 'SUCCESS')->whereIn('tenant_id', $paganti->keys())->orderBy('id')->get()->keyBy('tenant_id');

        return [
            'product'     => 'sinistropro',
            'days'        => $days,
            'since'       => $since->toIso8601String(),
            'until'       => $until->toIso8601String(),
            'generatedAt' => $until->toIso8601String(),
            'signups' => [
                'total'      => $registrazioni->count(),
                'bySource'   => self::conta($registrazioni->map(fn (SignupEvent $e) => Provenienza::fonte($e->utm_source, $e->first_referrer)), 'source'),
                'byCampaign' => self::conta($registrazioni->pluck('utm_campaign')->filter(), 'campaign'),
            ],
            'llm' => [
                'total'    => $llm->count(),
                'bySource' => self::conta($llm->pluck('llm_source'), 'source'),
            ],
            // Imbuto delle agenzie registrate nel periodo (stato di oggi). La prova parte con la carta: i due passi coincidono.
            'funnel' => [
                ['step' => 'signup', 'label' => 'Registrate', 'count' => $registrazioni->count()],
                ['step' => 'card_added', 'label' => 'Carta inserita', 'count' => $prove],
                ['step' => 'trial_started', 'label' => 'Prova attivata', 'count' => $prove],
                ['step' => 'first_claim_created', 'label' => 'Primo sinistro', 'count' => $conSinistri->count()],
                ['step' => 'paying', 'label' => 'Paganti', 'count' => $coorte->filter(fn (Tenant $t) => self::pagante($t))->count()],
            ],
            // Paganti di oggi con Stripe (tutte, non solo le registrate nel periodo). "manual" = agenzia creata da noi dopo una demo.
            'paying' => [
                'total'       => $paganti->count(),
                'newInPeriod' => $paganti->filter(fn (Tenant $t) => $t->first_paid_at && $t->first_paid_at->gte($since))->count(),
                'bySource'    => self::conta($paganti->map(function (Tenant $t) use ($fonti) {
                    $e = $fonti->get($t->id);

                    return $e ? Provenienza::fonte($e->utm_source, $e->first_referrer) : 'manual';
                }), 'source'),
                // Clienti fatturati fuori da Stripe (contratti su misura): pagano, ma non passano dall'imbuto.
                'externallyBilled' => $tenants->filter(fn (Tenant $t) => $t->isBilledExternally() && ($t->price_monthly_cents > 0 || $t->price_yearly_cents > 0))->count(),
            ],
        ];
    }

    private static function pagante(Tenant $t): bool
    {
        return ! $t->isBilledExternally() && in_array($t->subscription_status, self::PAGANTE, true);
    }

    /** [{<chiave>: valore, count: n}] dal più frequente. */
    private static function conta(Collection $valori, string $chiave): array
    {
        return $valori->countBy()->sortDesc()->map(fn ($n, $valore) => [$chiave => (string) $valore, 'count' => $n])->values()->all();
    }
}
