<?php

// Abbonamento SinistroPro con Stripe. Importi in centesimi, IVA inclusa.
// Ogni tenant può avere prezzi propri (tenants.price_*_cents): questi sono i valori standard.
return [
    'price_monthly_cents' => (int) env('BILLING_PRICE_MONTHLY_CENTS', 9900),
    'price_yearly_cents'  => (int) env('BILLING_PRICE_YEARLY_CENTS', 99000),
    'currency'            => 'eur',

    // Prova gratuita con carta: primo addebito alla fine della prova. Vale per /registrati e per
    // i link /paga senza ?prova (quelli mandati prima della scelta). 0 = niente prova.
    'trial_days'          => (int) env('BILLING_TRIAL_DAYS', 30),
    // Durate che il superadmin può scegliere per il link /paga dopo la demo (?prova=N, firmato).
    'trial_choices'       => [7, 14, 30],
    'trial_choice_default' => 30,

    // Dopo la carta: prenotazione della call di onboarding col tecnico (pagina di prenotazione
    // del CRM Fusion, incorporata). Vuoto = si salta e si va diretti a Importa clienti.
    // Demo di 20 minuti (calendario "Demo SinistroPro" del CRM) per chi non è ancora convinto.
    'demo_url'            => env('DEMO_BOOKING_URL', 'https://crm.fusionsoft.it/prenota/cmvj7gm94000801loys23zc9a'),
    'onboarding_url'      => env('ONBOARDING_BOOKING_URL', 'https://crm.fusionsoft.it/prenota/cmw27p7sq002801q68vaacqe6'),

    // L'account Stripe è condiviso con gli altri prodotti Fusion: tutto ciò che creiamo
    // (prodotto, prezzi, checkout, abbonamenti, portale) porta metadata app = questo valore.
    'stripe_app'          => 'sinistropro',
    'product_name'        => 'SinistroPro',
];
