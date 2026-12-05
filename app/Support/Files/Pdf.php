<?php

namespace App\Support\Files;

use App\Models\School;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Documents as real PDF files (payslips), drawn by dompdf from a Blade view in
 * resources/views/pdf. Those views use plain tables and inline CSS: dompdf knows
 * CSS 2.1, not the app's Tailwind. Nothing is fetched over the network while
 * drawing; the school's logo is embedded from storage.
 */
final class Pdf
{
    /**
     * The PDF's bytes.
     *
     * @param  array<string, mixed>  $data
     */
    public static function render(string $view, array $data = [], string $paper = 'A4', string $orientation = 'portrait'): string
    {
        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $options->setTempDir(sys_get_temp_dir());

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(view($view, $data)->render(), 'UTF-8');
        $dompdf->setPaper($paper, $orientation);
        $dompdf->render();

        return (string) $dompdf->output();
    }

    /**
     * Send the PDF as a download.
     *
     * @param  array<string, mixed>  $data
     */
    public static function download(string $view, array $data, string $filename, string $paper = 'A4'): Response
    {
        return response(self::render($view, $data, $paper), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.self::filename($filename).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * "Payslip October 2026 – Emeka Okonkwo" → "payslip-october-2026-emeka-okonkwo.pdf".
     */
    public static function filename(string $name): string
    {
        return Str::slug(Str::beforeLast($name, '.pdf')).'.pdf';
    }

    /**
     * The school's logo as a data: URI for the letterhead, or null to draw its initials.
     */
    public static function logo(School $school): ?string
    {
        if (! $school->logo_path || ! Storage::disk('public')->exists($school->logo_path)) {
            return null;
        }

        $mime = Storage::disk('public')->mimeType($school->logo_path) ?: 'image/png';

        if (! in_array($mime, ['image/png', 'image/svg+xml', 'image/gif'], true) && ! ($mime === 'image/jpeg' && function_exists('imagecreatefromjpeg'))) {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode((string) Storage::disk('public')->get($school->logo_path));
    }
}
