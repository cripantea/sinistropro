<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Automation extends Model
{
    use BelongsToTenant;

    protected $table = 'automations';

    protected $fillable = [
        'tenant_id',
        'name',
        'trigger_type',
        'tenant_status_id',
        'watched_field',
        'days_before',
        'offset_days',
        'ripeti',
        'channel',
        'whatsapp_template_id',
        'whatsapp_params',
        'subject',
        'recipient',
        'recipients_to',
        'recipients_cc',
        'message_template',
        'allegati',
        'is_active',
        'requires_confirmation',
    ];

    protected $casts = [
        'is_active'             => 'boolean',
        'requires_confirmation' => 'boolean',
        'days_before'           => 'integer',
        'offset_days'           => 'integer',
        'ripeti'                => 'boolean',
        'whatsapp_params'       => 'array',
        'allegati'              => 'array',
        'recipients_to'         => 'array',
        'recipients_cc'         => 'array',
    ];

    /** Inneschi supportati, con l'etichetta mostrata all'agenzia. */
    public const TRIGGER = [
        'status'             => 'Cambio di stato del sinistro',
        'pratica_created'    => 'Nuovo sinistro aperto',
        'date_field'         => 'Cambio di una data del sinistro',
        'date_reminder'      => 'Giorni prima/dopo una data del sinistro',
        'status_duration'    => 'Sinistro fermo da X giorni in uno stato (sollecito)',
        'cliente_date_field' => 'Scadenza di una data del cliente',
    ];

    /** Data del veicolo (non del cliente) usabile nei promemoria "Scadenza di una data del cliente". */
    public const CAMPO_REVISIONE = 'veicolo.scadenza_revisione';

    /** days_before speciale: il promemoria parte il 1° del mese in cui cade la scadenza. */
    public const INIZIO_MESE = -1;

    public function suVeicolo(): bool
    {
        return str_starts_with((string) $this->watched_field, 'veicolo.');
    }

    public function whatsappTemplate(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(WhatsappTemplate::class);
    }

    /** Automazioni "a stato" che scattano entrando in questo stato (vuoto = qualsiasi stato). */
    public function scopePerStato($query, int $statusId)
    {
        return $query->where('trigger_type', 'status')
            ->where(fn ($q) => $q->where('tenant_status_id', $statusId)->orWhereNull('tenant_status_id'));
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(TenantStatus::class, 'tenant_status_id');
    }

    protected static function booted(): void
    {
        // I file tolti (o dell'automazione eliminata) si cancellano anche da S3.
        static::updated(function (Automation $a): void {
            if ($a->wasChanged('allegati')) {
                $tenute = array_column($a->allegati ?? [], 'key');
                $prima = json_decode((string) ($a->getPrevious()['allegati'] ?? ''), true) ?: [];
                \App\Support\AllegatiEmail::elimina(array_filter($prima, fn ($x) => ! in_array($x['key'] ?? '', $tenute, true)), (int) $a->tenant_id);
            }
        });
        static::deleted(fn (Automation $a) => \App\Support\AllegatiEmail::elimina($a->allegati ?? [], (int) $a->tenant_id));
    }

    public function documentCategories(): BelongsToMany
    {
        return $this->belongsToMany(
            DocumentCategory::class,
            'automation_document_categories',
            'automation_id',
            'document_category_id'
        );
    }
}
