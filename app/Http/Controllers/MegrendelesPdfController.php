<?php

namespace App\Http\Controllers;

use App\Models\Megrendeles;
use App\Services\EsemenyLogService;
use Barryvdh\DomPDF\Facade\Pdf;

class MegrendelesPdfController extends Controller
{
    public function generate(int $id)
    {
        $megrendeles = Megrendeles::with([
            'ugyfel',
            'varos',
            'munkak.szerelo',
            'munkak.szolgaltatas',
            'munkak.felhasznaltAnyagok.anyag',
        ])->findOrFail($id);

        $this->authorize('view', $megrendeles);

        $pdf = Pdf::loadView('megrendeles.pdf_osszesito', compact('megrendeles'))
            ->setPaper('a4', 'portrait');

        $fajlnev = 'megrendeles-osszesito-' . str_pad($megrendeles->id, 5, '0', STR_PAD_LEFT) . '.pdf';

        EsemenyLogService::pdf(
            'pdf_generalva',
            'Megrendelés összesítő PDF generálva: ' . $megrendeles->megrendeles_nev,
            $megrendeles->id,
            ['fajlnev' => $fajlnev]
        );

        return $pdf->download($fajlnev);
    }
}
