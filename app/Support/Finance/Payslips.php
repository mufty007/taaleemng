<?php

namespace App\Support\Finance;

use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\School;
use App\Support\Files\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;

/**
 * Payslips as PDF files: one person's, or a whole month's (one page each), for the
 * bursary to download or print, for staff to download from "My payslips", and to email.
 */
final class Payslips
{
    /**
     * @param  Collection<int, PayrollLine>  $lines
     */
    public static function pdf(School $school, PayrollRun $run, Collection $lines): string
    {
        return Pdf::render('pdf.payslips', [
            'title' => self::title($run, $lines->count() === 1 ? $lines->first() : null),
            'school' => $school,
            'logo' => Pdf::logo($school),
            'run' => $run,
            'lines' => $lines,
        ], 'A4');
    }

    /**
     * @param  Collection<int, PayrollLine>  $lines
     */
    public static function download(School $school, PayrollRun $run, Collection $lines): Response
    {
        $single = $lines->count() === 1 ? $lines->first() : null;

        return response(self::pdf($school, $run, $lines), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.self::filename($run, $single).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public static function filename(PayrollRun $run, ?PayrollLine $line = null): string
    {
        return Pdf::filename($line ? "Payslip {$run->label()} {$line->staff_name}" : "Payslips {$run->label()}");
    }

    public static function title(PayrollRun $run, ?PayrollLine $line = null): string
    {
        return $line ? "Payslip · {$run->label()} · {$line->staff_name}" : "Payslips · {$run->label()}";
    }
}
