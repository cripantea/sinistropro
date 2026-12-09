<?php

// Personalizzazioni chieste da una sola agenzia, per id tenant.
return [
    // Assiponte
    10 => [
        // Categorie della rubrica usabili come dato nei messaggi: {rubrica.studio_peritale} = nome di chi è scelto nel sinistro.
        'variabili_rubrica' => ['studio peritale'],
        // Categorie proposte in rubrica, oltre a quelle di tutti (per l'amministratore, nella nota c'è il referente).
        'categorie_rubrica' => ['amministratore di condominio'],
        // Lista sinistri: pulsante "Esporta Excel" (stessi filtri della lista).
        'esporta_sinistri' => true,
        // Lista sinistri: "tutti tranne" questi stati, e campo personalizzato "diverso da".
        'filtri_esclusione' => true,
    ],
    // Infortunistica Milano (Carlo La Vecchia)
    11 => [
        // Pacchetto PDF: seconda riga con il liquidatore del sinistro (telefono, email).
        'pdf_liquidatore' => true,
        // Pacchetto PDF: riga "Data del sinistro" in Dati Principali, presa da questo campo data
        // del sinistro (Impostazioni → Campi). Se non c'è, il primo campo data con "sinistro" nel nome.
        'pdf_data_sinistro' => 'data_accadimento_sinistro',
        // Pacchetto PDF: riga "Nome e cognome" sotto il cliente, presa dalle etichette del sinistro
        // (quando il cliente è una carrozzeria, qui scrivono il nome della persona). Solo se piene.
        'pdf_persona_da_etichette' => true,
        // Categorie proposte in rubrica, oltre a quelle di tutti.
        'categorie_rubrica' => ['medico legale di parte', 'medico legale assicurazione'],
    ],
];
