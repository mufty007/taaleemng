{{-- Payslips as a PDF: one page per person. $lines holds one (a single payslip) or a whole run. --}}
@php
    use App\Support\Money;
@endphp

@extends('pdf.layout', ['title' => $title, 'footer' => $school->name.' · '.$run->label().' payroll'])

@section('content')
    @foreach ($lines as $line)
        <div class="page">
            @include('pdf._letterhead', ['document' => 'Payslip', 'heading' => $run->label(), 'subheading' => $line->staff_no])

            <table style="margin-bottom: 16px;">
                <tr>
                    <td style="width: 50%; padding: 6px 0;">
                        <div class="small">Employee</div>
                        <div class="bold">{{ $line->staff_name }}</div>
                    </td>
                    <td style="width: 50%; padding: 6px 0;">
                        <div class="small">Designation</div>
                        <div class="bold">{{ $line->designation ?: '—' }}</div>
                    </td>
                </tr>
                <tr>
                    <td style="padding: 6px 0;">
                        <div class="small">Bank</div>
                        <div class="bold">{{ $line->bank_name ? $line->bank_name.($line->bank_account_number ? ' · '.$line->bank_account_number : '') : '—' }}</div>
                    </td>
                    <td style="padding: 6px 0;">
                        <div class="small">Account name</div>
                        <div class="bold">{{ $line->bank_account_name ?? '—' }}</div>
                    </td>
                </tr>
            </table>

            <table>
                <tr style="border-bottom: 1px solid #e4e7f2;">
                    <td class="muted" style="padding: 8px 0;">Basic salary</td>
                    <td class="right mono bold" style="padding: 8px 0;">{{ Money::format($line->basic_salary) }}</td>
                </tr>
                <tr style="border-bottom: 1px solid #e4e7f2;">
                    <td class="muted" style="padding: 8px 0;">Allowances</td>
                    <td class="right mono bold" style="padding: 8px 0;">{{ Money::format($line->allowances) }}</td>
                </tr>
                <tr style="border-bottom: 1px solid #e4e7f2;">
                    <td class="bold" style="padding: 8px 0;">Gross</td>
                    <td class="right mono bold" style="padding: 8px 0;">{{ Money::format($line->gross()) }}</td>
                </tr>
                <tr style="border-bottom: 1px solid #e4e7f2;">
                    <td class="muted" style="padding: 8px 0;">Deductions</td>
                    <td class="right mono bold" style="padding: 8px 0;">{{ Money::format($line->deductions) }}</td>
                </tr>
                <tr>
                    <td class="bold" style="padding: 10px 0; font-size: 13pt;">Net pay</td>
                    <td class="right bold" style="padding: 10px 0; font-size: 17pt; color: #4b4dc2;">{{ Money::format($line->net_pay) }}</td>
                </tr>
            </table>

            <div class="box" style="margin-top: 10px;">
                <span class="small">The sum of</span>
                <span class="bold">{{ Money::inWords($line->net_pay) }}</span>
            </div>

            <table style="margin-top: 42px;">
                <tr>
                    <td class="small" style="vertical-align: bottom;">{{ $line->isPaid() ? 'Paid '.$line->paid_at->format('j M Y') : 'Prepared · awaiting payment' }}</td>
                    <td class="small right" style="vertical-align: bottom; width: 45%;">
                        <div style="border-top: 1px dashed #c3c9d9; padding-top: 4px; text-align: center;">Bursar’s signature &amp; stamp</div>
                    </td>
                </tr>
            </table>
        </div>
    @endforeach
@endsection
