<?php

namespace App\Http\Controllers;

use App\Models\Cegadat;
use App\Models\Megrendeles;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Mail;
use PDF;

class MailController extends Controller
{
    /** A legutóbbi megrendelés szerződésének előnézete a böngészőben */
    public function previewPdf()
    {
        return view('mail', $this->szerzodesAdatok(Megrendeles::latest()->firstOrFail(), 'Szerződéskötés'));
    }

    /** Új megrendelés mentése után: szerződés készítése és elküldése pontosan ahhoz a megrendeléshez */
    public function ujMegrendelesLevele(Megrendeles $megrendeles)
    {
        try {
            $data = $this->szerzodesAdatok($megrendeles, 'Szerződéskötés');
            $pdf = $this->szerzodesPdf($megrendeles, $data);
        } catch (\Throwable $e) {
            Log::error('PDF generálás hiba (új megrendelés #'.$megrendeles->id.'): '.$e->getMessage());

            return redirect()->route('megrendeles.index')
                ->with('error', 'A megrendelés elmentve, de a PDF generálása sikertelen: '.$e->getMessage());
        }

        try {
            $this->kuldes($megrendeles, $data, $pdf);
        } catch (\Throwable $e) {
            Log::error('Email küldési hiba (új megrendelés #'.$megrendeles->id.'): '.$e->getMessage());

            return redirect()->route('megrendeles.index')
                ->with('email_hiba', $megrendeles->id)
                ->with('error', 'A megrendelés elmentve, de az emailt nem sikerült elküldeni. Az email később újraküldhető a megrendelés oldalán.');
        }

        return redirect()->route('megrendeles.index')
            ->with('success', 'A megrendelés elmentve, a szerződést elküldtük az ügyfélnek.');
    }

    /** Meglévő megrendelés szerződésének újraküldése */
    public function resendMail(Megrendeles $megrendeles)
    {
        if (! $megrendeles->ugyfel?->email) {
            return back()->with('error', 'Az ügyfélhez nincs email cím rögzítve.');
        }

        try {
            $data = $this->szerzodesAdatok($megrendeles, 'Szerződéskötés – '.$megrendeles->megrendeles_nev);
            $pdf = $this->szerzodesPdf($megrendeles, $data);
        } catch (\Throwable $e) {
            Log::error('PDF generálás hiba (resendMail #'.$megrendeles->id.'): '.$e->getMessage());

            return back()->with('error', 'A PDF generálása sikertelen: '.$e->getMessage());
        }

        try {
            $this->kuldes($megrendeles, $data, $pdf);
        } catch (\Throwable $e) {
            Log::error('Email újraküldési hiba (resendMail #'.$megrendeles->id.'): '.$e->getMessage());

            return back()->with('error', 'Az emailt nem sikerült elküldeni: '.$e->getMessage());
        }

        return back()->with('success', 'Email sikeresen elküldve ('.$data['email'].')!');
    }

    private function szerzodesAdatok(Megrendeles $megrendeles, string $title): array
    {
        $megrendeles->load([
            'ugyfel.varos', 'munkak.szerelo', 'munkak.szolgaltatas', 'felhasznaltAnyagok.anyag',
        ]);
        $szerelo = $megrendeles->munkak->first()?->szerelo;

        return [
            'imgPathSzerelo' => ($szerelo?->id ?? '').'_'.($szerelo?->nev ?? '').'.png',
            'email' => $megrendeles->ugyfel?->email,
            'title' => $title,
            'megrendeles' => $megrendeles,
            'cegadat' => Cegadat::get(),
        ];
    }

    /** Elkészíti és eltárolja a szerződést, majd visszaadja a PDF tartalmát */
    private function szerzodesPdf(Megrendeles $megrendeles, array $data): string
    {
        $utvonal = storage_path('app/public/'.($megrendeles->ugyfel->id ?? 0)
            .'_'.($megrendeles->ugyfel->nev ?? 'ismeretlen')
            .'_'.($megrendeles->munkak->first()?->szolgaltatas_id ?? 0)
            .'_'.$megrendeles->id.'.pdf');

        // Külön tárolt aláírás nélkül (régi megrendelés) a meglévő, aláírt PDF-et küldjük,
        // mert újragenerálva elveszne róla az aláírás
        if (Storage::exists(Megrendeles::alairasUtvonal($megrendeles->id)) || ! is_file($utvonal)) {
            PDF::loadView('mail', $data)->setOptions([
                'defaultFont' => 'DejaVu Sans',
                'isRemoteEnabled' => true,
                'isHtml5ParserEnabled' => true,
                'chroot' => public_path(),
            ])->save($utvonal);
        }

        $megrendeles->pdf_eleresi_ut = $utvonal;
        $megrendeles->save();

        return file_get_contents($utvonal);
    }

    private function kuldes(Megrendeles $megrendeles, array $data, string $pdf): void
    {
        $fajlnev = ($megrendeles->ugyfel->id ?? 0).'_'.($megrendeles->ugyfel->nev ?? 'ismeretlen').'.pdf';

        Mail::send('mail', $data, fn ($message) => $message
            ->to($data['email'])
            ->subject($data['title'])
            ->attachData($pdf, $fajlnev));
    }
}
