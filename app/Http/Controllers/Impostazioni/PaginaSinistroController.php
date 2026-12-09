<?php

namespace App\Http\Controllers\Impostazioni;

use App\Http\Controllers\Controller;
use App\Support\AccessoImpostazioni;
use App\Support\BlocchiSinistro;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Impostazioni → Pagina sinistro: ordine dei blocchi della pagina del sinistro e quali mostrare. */
class PaginaSinistroController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('Impostazioni/PaginaSinistro', [
            'blocchi'     => AccessoImpostazioni::tenant()->blocchiSinistro(),
            'predefiniti' => BlocchiSinistro::normalizza(null),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $tenant = AccessoImpostazioni::tenant();
        $data = $request->validate([
            'blocchi'            => ['required', 'array'],
            'blocchi.*.chiave'   => ['required', 'string', Rule::in(array_keys(BlocchiSinistro::ELENCO))],
            'blocchi.*.visibile' => ['required', 'boolean'],
        ]);

        $tenant->forceFill(['blocchi_sinistro' => BlocchiSinistro::daSalvare($data['blocchi'])])->save();

        return back()->with('success', 'Pagina del sinistro salvata.');
    }
}
