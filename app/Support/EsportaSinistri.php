<?php

namespace App\Support;

use App\Models\Contatto;
use App\Models\Pratica;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Excel della lista sinistri: una riga per sinistro, con rubrica e campi personalizzati. */
class EsportaSinistri
{
    /**
     * @param  Collection<int, Pratica>  $pratiche
     * @return list<array<string, string|int|float|null>>  intestazione => valore
     */
    public static function righe(Collection $pratiche, array $schema): array
    {
        // Nomi della rubrica scelti nei sinistri, letti in una volta sola.
        $ids = $pratiche->flatMap(fn (Pratica $p) => array_values($p->contatti ?? []))->filter()->unique();
        $nomi = $ids->isEmpty() ? collect() : Contatto::whereIn('id', $ids)->pluck('nome', 'id');
        $categorie = $pratiche->flatMap(fn (Pratica $p) => array_keys(array_filter($p->contatti ?? [])))->unique()->sort()->values();

        return $pratiche->map(function (Pratica $p) use ($schema, $nomi, $categorie) {
            $riga = [
                'N°'                => $p->id,
                'Cliente'           => $p->cliente?->nome,
                'Email cliente'     => $p->cliente?->email,
                'Telefono cliente'  => $p->cliente?->telefono,
                'Compagnia'         => $p->compagnia,
                'Targa'             => $p->veicolo?->targa,
                'Veicolo'           => trim(($p->veicolo?->marca ?? '').' '.($p->veicolo?->modello ?? '')) ?: null,
                'Stato'             => $p->currentStatus?->name,
                'Prossimo avviso'   => $p->data_prossimo_avviso?->format('d/m/Y'),
                'Tag'               => implode(', ', $p->tags ?? []) ?: null,
            ];

            foreach ($categorie as $categoria) {
                $id = ($p->contatti ?? [])[$categoria] ?? null;
                $riga[mb_convert_case($categoria, MB_CASE_TITLE)] = $id ? ($nomi[$id] ?? null) : null;
            }

            foreach ($schema as $campo) {
                $valore = ($p->custom_fields ?? [])[$campo['name']] ?? null;
                $etichetta = $campo['label'] ?? $campo['name'];
                $riga[isset($riga[$etichetta]) ? "{$etichetta} ({$campo['name']})" : $etichetta] =
                    ($campo['type'] ?? null) === 'number' && is_numeric($valore) ? $valore + 0 : (Formato::valore($valore) ?: null);
            }

            $riga['Aperto da'] = $p->utenteCreatore?->name;
            $riga['Aperto il'] = $p->created_at?->timezone('Europe/Rome')->format('d/m/Y');

            return $riga;
        })->values()->all();
    }

    /** Scrive il file nell'output. */
    public static function xlsx(array $righe): void
    {
        $foglio = (new Spreadsheet)->getActiveSheet()->setTitle('Sinistri');
        $intestazioni = array_keys($righe[0] ?? ['N°' => null]);

        foreach ($intestazioni as $c => $titolo) {
            $foglio->setCellValueExplicit([$c + 1, 1], $titolo, DataType::TYPE_STRING);
        }
        $foglio->getStyle([1, 1, count($intestazioni), 1])->getFont()->setBold(true);
        $foglio->freezePane('A2');

        foreach ($righe as $r => $riga) {
            foreach ($intestazioni as $c => $titolo) {
                $valore = $riga[$titolo] ?? null;
                if ($valore === null || $valore === '') {
                    continue;
                }
                // Testo sempre come testo: niente formule da valori scritti dagli utenti, zeri iniziali salvi.
                is_int($valore) || is_float($valore)
                    ? $foglio->setCellValueExplicit([$c + 1, $r + 2], $valore, DataType::TYPE_NUMERIC)
                    : $foglio->setCellValueExplicit([$c + 1, $r + 2], (string) $valore, DataType::TYPE_STRING);
            }
        }

        foreach (range(1, count($intestazioni)) as $c) {
            $foglio->getColumnDimensionByColumn($c)->setAutoSize(true);
        }

        (new Xlsx($foglio->getParent()))->save('php://output');
    }
}
