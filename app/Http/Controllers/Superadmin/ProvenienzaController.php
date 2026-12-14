<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\SignupEvent;
use App\Support\GrowthStats;
use App\Support\Provenienza;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Da dove arrivano le registrazioni: fonti, campagne, assistenti AI e ultimi tentativi. */
class ProvenienzaController extends Controller
{
    private const ULTIMI = 200;

    public function __invoke(Request $request): Response
    {
        $days = GrowthStats::giorni($request->query('days'));
        $since = now()->subDays($days);

        $tentativi = SignupEvent::with('tenant')->where('created_at', '>=', $since)->latest('id')->get();

        return Inertia::render('Superadmin/Provenienza', [
            'days'      => $days,
            'stats'     => GrowthStats::dati($days),
            'esiti'     => $tentativi->countBy('esito')->map(fn ($n, $esito) => ['esito' => SignupEvent::ESITI[$esito] ?? $esito, 'count' => $n])->values(),
            'pagine'    => $tentativi->where('esito', 'SUCCESS')->countBy(fn (SignupEvent $e) => $e->landing_path ?? '—')->sortDesc()
                ->map(fn ($n, $pagina) => ['pagina' => $pagina, 'count' => $n])->values(),
            'tentativi' => $tentativi->take(self::ULTIMI)->map(fn (SignupEvent $e) => [
                'id'        => $e->id,
                'data'      => $e->created_at->format('d/m/Y H:i'),
                'esito'     => $e->esito,
                'esito_label' => SignupEvent::ESITI[$e->esito] ?? $e->esito,
                'reason'    => $e->reason,
                'tenant'    => $e->tenant ? ['id' => $e->tenant->id, 'name' => $e->tenant->name, 'stato' => $e->tenant->billingState()] : null,
                'fonte'     => Provenienza::fonte($e->utm_source, $e->first_referrer),
                'medium'    => $e->utm_medium,
                'campagna'  => $e->utm_campaign,
                'contenuto' => $e->utm_content,
                'referrer'  => $e->first_referrer,
                'pagina'    => $e->landing_path,
                'llm'       => $e->llm_source,
                'annuncio'  => $e->click_source,
            ])->values(),
        ]);
    }
}
