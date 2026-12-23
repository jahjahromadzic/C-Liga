<?php

namespace App\League;

use App\Models\Tournament;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Karton turnira as a PDF. It is made every time somebody opens it and not kept as a file, so a
 * correction by the admin is in it at once and there are never two versions.
 */
final class TournamentCardPdf
{
    private const string FONT = 'onest';

    /** The card and the order of the teams. */
    private const int PAGES = 2;

    public static function render(Tournament $tournament): string
    {
        $data = [
            'card' => (new TournamentCard($tournament))->data(),
            'logo' => 'data:image/png;base64,'.base64_encode(File::get(public_path('images/c-liga-logo-round.png'))),
        ];
        $pdf = self::make([...$data, 'compact' => false]);

        // Long names must not push the end of the card to a page of its own.
        if ($pdf->getCanvas()->get_page_count() > self::PAGES) {
            $pdf = self::make([...$data, 'compact' => true]);
        }

        return (string) $pdf->output();
    }

    /** @param  array<string, mixed>  $data */
    private static function make(array $data): Dompdf
    {
        // Dompdf keeps the prepared fonts here.
        $cache = storage_path('framework/cache/pdf-fonts');
        File::ensureDirectoryExists($cache);

        $pdf = new Dompdf(new Options([
            'fontDir' => $cache,
            'fontCache' => $cache,
            'isRemoteEnabled' => false,
            'defaultFont' => self::FONT,
        ]));

        foreach (['normal' => 'Onest-Regular.ttf', 'bold' => 'Onest-Bold.ttf'] as $weight => $file) {
            $pdf->getFontMetrics()->registerFont(
                ['family' => self::FONT, 'style' => 'normal', 'weight' => $weight],
                'data:font/ttf;base64,'.base64_encode(File::get(resource_path("fonts/{$file}"))),
            );
        }

        $pdf->setPaper('a4');
        $pdf->loadHtml(view('pdf.tournament-card', $data)->render(), 'UTF-8');
        $pdf->render();

        return $pdf;
    }

    public static function fileName(Tournament $tournament): string
    {
        return sprintf('karton-%02d-%s.pdf', $tournament->ordinal, Str::slug($tournament->name));
    }
}
