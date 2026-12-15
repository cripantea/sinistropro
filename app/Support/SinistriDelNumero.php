<?php

namespace App\Support;

use App\Models\Cliente;
use App\Models\Pratica;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use Illuminate\Support\Collection;

/**
 * Lo stesso numero WhatsApp può essere di più sinistri (cliente con due sinistri, amministratore di più condomini).
 * Qui: quali sinistri usano un numero e a quale sinistro va un messaggio che arriva.
 */
class SinistriDelNumero
{
    private const CAMPI_TELEFONO = ['telefono', 'tel', 'phone', 'cellulare', 'mobile', 'numero_tel'];

    /** Numero WhatsApp del sinistro: prima un campo telefono del sinistro, poi il telefono del cliente. */
    public static function numeroDelSinistro(Pratica $pratica): ?string
    {
        foreach ($pratica->custom_fields ?? [] as $chiave => $valore) {
            $chiave = mb_strtolower((string) $chiave);
            foreach (self::CAMPI_TELEFONO as $k) {
                if (str_contains($chiave, $k) && is_scalar($valore) && trim((string) $valore) !== '') {
                    $cifre = preg_replace('/\D/', '', (string) $valore);
                    if ($cifre === '') {
                        return null;
                    }

                    return strlen($cifre) <= 10 && ! str_starts_with($cifre, '39') ? '39'.$cifre : $cifre;
                }
            }
        }

        return NumeroWhatsapp::normalizza($pratica->cliente?->telefono);
    }

    /**
     * Sinistri dell'agenzia che scrivono a questo numero (aperti prima, poi i più recenti), massimo 20.
     *
     * @return Collection<int, Pratica>
     */
    public static function per(int $tenantId, ?string $numero): Collection
    {
        if (! $numero || strlen($numero) < 8) {
            return collect();
        }
        $coda = '%'.substr($numero, -9).'%';
        $soloCifre = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(telefono, ' ', ''), '.', ''), '-', ''), '/', ''), '+', '')";

        $clienti = Cliente::acrossAllTenants()->where('tenant_id', $tenantId)->whereRaw("$soloCifre LIKE ?", [$coda])->pluck('id');

        return Pratica::withoutGlobalScopes()->where('tenant_id', $tenantId)
            ->where(fn ($q) => $q->whereIn('cliente_id', $clienti->all() ?: [0])->orWhereRaw('CAST(custom_fields AS CHAR) LIKE ?', [$coda]))
            ->with(['cliente:id,nome,telefono', 'currentStatus:id,name,is_closed'])
            ->latest('id')->limit(50)->get()
            ->filter(fn (Pratica $p) => self::numeroDelSinistro($p) === $numero)
            ->sortBy(fn (Pratica $p) => $p->currentStatus?->is_closed ? 1 : 0)
            ->take(20)->values();
    }

    /**
     * A quale sinistro va un messaggio in arrivo (o scritto dal telefono dell'agenzia):
     * 1) risposta a un messaggio preciso (citato) → il sinistro di quel messaggio;
     * 2) il numero ha un solo sinistro → quello;
     * 3) l'ultimo messaggio della chat legato a un sinistro negli ultimi 30 giorni → quel sinistro;
     * altrimenti nessuno (si vede nella chat completa, l'agenzia lo sposta a mano).
     */
    public static function praticaPerMessaggio(WhatsappConversation $conversazione, ?string $citato = null): ?int
    {
        if ($citato) {
            $id = WhatsappMessage::acrossAllTenants()->where('whatsapp_conversation_id', $conversazione->id)
                ->where('wa_message_id', $citato)->value('pratica_id');
            if ($id) {
                return (int) $id;
            }
        }

        $sinistri = self::per((int) $conversazione->tenant_id, $conversazione->phone_number);
        if ($sinistri->count() === 1) {
            return $sinistri->first()->id;
        }

        $ultimo = WhatsappMessage::acrossAllTenants()->where('whatsapp_conversation_id', $conversazione->id)
            ->whereNotNull('pratica_id')
            ->whereRaw('COALESCE(wa_timestamp, created_at) >= ?', [now()->subDays(30)])
            ->orderByRaw('COALESCE(wa_timestamp, created_at) DESC')->orderByDesc('id')
            ->value('pratica_id');

        return $ultimo && ($sinistri->isEmpty() || $sinistri->contains('id', (int) $ultimo)) ? (int) $ultimo : null;
    }
}
