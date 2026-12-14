<?php

namespace App\Support;

use App\Models\SignupEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Da dove arriva chi si registra. Il sito (sinistropro.it) salva la fonte alla prima visita e la passa ai
 * link verso /registrati: utm_*, fbclid/gclid, sp_ref (sito esterno di provenienza) e sp_lp (prima pagina
 * vista). Qui la si tiene in sessione fino all'invio del form (regge errori di validazione e il passaggio
 * login ↔ registrati) e la si salva in signup_events. Le stesse regole valgono in FusionWA e Fusion CRM.
 */
class Provenienza
{
    public const SESSIONE = 'attribuzione';

    private const UTM = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];

    private const MAX = 300;

    /** Assistenti AI riconosciuti: host (anche sottodomini) e nome nudo usato in utm_source. */
    private const LLM = [
        'chatgpt'    => ['host' => ['chatgpt.com', 'chat.openai.com', 'openai.com'], 'nomi' => ['chatgpt', 'openai']],
        'perplexity' => ['host' => ['perplexity.ai'], 'nomi' => ['perplexity']],
        'gemini'     => ['host' => ['gemini.google.com', 'bard.google.com'], 'nomi' => ['gemini']],
        'copilot'    => ['host' => ['copilot.microsoft.com'], 'nomi' => ['copilot']],
        'claude'     => ['host' => ['claude.ai'], 'nomi' => ['claude']],
    ];

    /** chatgpt | perplexity | gemini | copilot | claude, oppure null. Conta prima utm_source, poi il sito di provenienza. */
    public static function llmSource(?string $utmSource, ?string $referrer): ?string
    {
        foreach ([$utmSource, $referrer] as $i => $valore) {
            $valore = strtolower(trim((string) $valore));
            if ($valore === '') {
                continue;
            }
            $host = self::host($valore);

            foreach (self::LLM as $llm => $regole) {
                foreach ($regole['host'] as $h) {
                    if ($host !== null && ($host === $h || str_ends_with($host, ".{$h}"))) {
                        return $llm;
                    }
                }
                // Il nome nudo vale solo per utm_source ("chatgpt"), non per un referrer.
                if ($i === 0 && in_array($valore, $regole['nomi'], true)) {
                    return $llm;
                }
            }
        }

        return null;
    }

    /** Etichetta della fonte: utm_source, altrimenti il sito di provenienza senza www, altrimenti "direct". */
    public static function fonte(?string $utmSource, ?string $referrer): string
    {
        if (filled($utmSource)) {
            return strtolower(trim($utmSource));
        }

        return self::host(strtolower(trim((string) $referrer))) ?? 'direct';
    }

    /** Legge la provenienza dalla pagina (parametri del link o, arrivando diretti, il referrer) e la tiene in sessione. */
    public static function ricorda(Request $request): void
    {
        $nuova = self::pulisci([
            ...$request->only([...self::UTM, 'fbclid', 'gclid']),
            'first_referrer' => $request->query('sp_ref'),
            'landing_path'   => $request->query('sp_lp'),
        ]);

        if ($nuova) {
            if (isset($nuova['fbclid'])) {
                $nuova['fbclid_at'] = (int) (microtime(true) * 1000);
            }
            $request->session()->put(self::SESSIONE, $nuova);

            return;
        }

        // Arrivo senza parametri: vale solo se non c'è già una provenienza (la prima vince).
        if ($request->session()->has(self::SESSIONE)) {
            return;
        }

        $referer = (string) $request->headers->get('referer');
        $esterno = self::host(strtolower($referer)) !== null && self::host(strtolower($referer)) !== self::host(strtolower($request->getSchemeAndHttpHost()));

        $request->session()->put(self::SESSIONE, self::pulisci([
            'first_referrer' => $esterno ? $referer : null,
            'landing_path'   => 'login:' . $request->getPathInfo(),
        ]));
    }

    /** Solo le chiavi note, come stringhe corte; il referrer senza parametri (possono contenere dati personali). */
    public static function pulisci(array $dati): array
    {
        $pulita = [];
        foreach ([...self::UTM, 'fbclid', 'gclid', 'first_referrer', 'landing_path'] as $chiave) {
            $valore = $dati[$chiave] ?? null;
            if (! is_string($valore) || trim($valore) === '' || strlen($valore) >= self::MAX) {
                continue;
            }
            $valore = trim($valore);

            if ($chiave === 'first_referrer') {
                $p = parse_url($valore);
                if (! in_array($p['scheme'] ?? '', ['http', 'https'], true) || empty($p['host'])) {
                    continue;
                }
                $valore = "{$p['scheme']}://{$p['host']}" . ($p['path'] ?? '/');
            }
            if ($chiave === 'landing_path') {
                $valore = strtok($valore, '?#');
                if (! preg_match('#^(login:)?/#', (string) $valore)) {
                    continue;
                }
            }

            $pulita[$chiave] = $valore;
        }

        return $pulita;
    }

    /** Colonne di signup_events a partire dalla provenienza pulita. */
    public static function colonne(array $a): array
    {
        return [
            'utm_source'     => $a['utm_source'] ?? null,
            'utm_medium'     => $a['utm_medium'] ?? null,
            'utm_campaign'   => $a['utm_campaign'] ?? null,
            'utm_term'       => $a['utm_term'] ?? null,
            'utm_content'    => $a['utm_content'] ?? null,
            'first_referrer' => $a['first_referrer'] ?? null,
            'landing_path'   => $a['landing_path'] ?? null,
            'llm_source'     => self::llmSource($a['utm_source'] ?? null, $a['first_referrer'] ?? null),
            'click_source'   => isset($a['fbclid']) ? 'meta' : (isset($a['gclid']) ? 'google' : null),
        ];
    }

    /** Salva il tentativo di registrazione. Non deve mai bloccare la registrazione. */
    public static function registra(Request $request, string $esito, array $extra = []): void
    {
        try {
            $a = self::pulisci((array) $request->session()->get(self::SESSIONE, []));
            SignupEvent::create([...self::colonne($a), 'esito' => $esito, ...$extra]);
        } catch (\Throwable $e) {
            Log::warning('Provenienza: tentativo di registrazione non salvato', ['error' => $e->getMessage()]);
        }
    }

    /** Host senza "www." di un URL o di un host nudo ("chatgpt.com"); null se non è un host. */
    private static function host(string $valore): ?string
    {
        if ($valore === '') {
            return null;
        }
        $host = parse_url(str_contains($valore, '://') ? $valore : "https://{$valore}", PHP_URL_HOST);
        if (! is_string($host) || ! str_contains($host, '.')) {
            return null;
        }

        return preg_replace('/^www\./', '', $host);
    }
}
