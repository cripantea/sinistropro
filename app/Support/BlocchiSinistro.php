<?php

namespace App\Support;

/**
 * Blocchi della pagina del sinistro (Pratiche/Show.vue): ordine e visibilità scelti dall'agenzia
 * in Impostazioni → Pagina sinistro. Salvati in tenants.blocchi_sinistro come [{chiave, visibile}];
 * null = ordine predefinito, tutti visibili.
 */
class BlocchiSinistro
{
    /** Ordine predefinito (= ordine nella pagina). */
    const ELENCO = [
        'cliente'   => 'Cliente, compagnia e veicolo',
        'stato'     => 'Stato, avviso ed etichette',
        'note'      => 'Note',
        'campi'     => 'Dati del sinistro',
        'contatti'  => 'Perito, carrozzeria e contatti',
        'moduli'    => 'Moduli',
        'allegati'  => 'Allegati',
        'email'     => 'Email',
        'whatsapp'  => 'WhatsApp',
    ];

    /** Blocchi che non si possono nascondere (stato e avviso del sinistro). */
    const SEMPRE_VISIBILI = ['stato'];

    /**
     * Elenco completo e pulito: chiavi sconosciute tolte, doppioni tolti, blocchi mancanti
     * (es. aggiunti in futuro) in coda e visibili.
     *
     * @return list<array{chiave: string, etichetta: string, visibile: bool, nascondibile: bool}>
     */
    public static function normalizza(?array $salvati): array
    {
        $righe = collect($salvati ?? [])
            ->filter(fn ($r) => is_array($r) && isset(self::ELENCO[$r['chiave'] ?? '']))
            ->unique('chiave')
            ->map(fn ($r) => ['chiave' => $r['chiave'], 'visibile' => (bool) ($r['visibile'] ?? true)]);

        foreach (array_keys(self::ELENCO) as $chiave) {
            if (! $righe->contains('chiave', $chiave)) {
                $righe->push(['chiave' => $chiave, 'visibile' => true]);
            }
        }

        return $righe->map(fn ($r) => [
            'chiave'       => $r['chiave'],
            'etichetta'    => self::ELENCO[$r['chiave']],
            'visibile'     => in_array($r['chiave'], self::SEMPRE_VISIBILI, true) ? true : $r['visibile'],
            'nascondibile' => ! in_array($r['chiave'], self::SEMPRE_VISIBILI, true),
        ])->values()->all();
    }

    /** Da salvare: null se è uguale al predefinito (così chi non ha scelto segue eventuali blocchi nuovi). */
    public static function daSalvare(array $righe): ?array
    {
        $norm = collect(self::normalizza($righe))->map(fn ($r) => ['chiave' => $r['chiave'], 'visibile' => $r['visibile']])->all();
        $predef = collect(self::normalizza(null))->map(fn ($r) => ['chiave' => $r['chiave'], 'visibile' => $r['visibile']])->all();

        return $norm === $predef ? null : $norm;
    }
}
