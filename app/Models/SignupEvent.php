<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un tentativo di registrazione da /registrati con la sua provenienza (vedi App\Support\Provenienza).
 * Non appartiene a un'agenzia finché la registrazione non riesce: niente TenantScope, lo legge solo il superadmin.
 */
class SignupEvent extends Model
{
    public const ESITI = ['SUCCESS' => 'Riuscita', 'INVALID' => 'Dati non validi', 'DUPLICATE' => 'Email già usata', 'BOT' => 'Bot'];

    protected $guarded = [];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
