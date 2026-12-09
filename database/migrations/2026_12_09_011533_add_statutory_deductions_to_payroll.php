<?php

use App\Support\Payments\NigerianBanks;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Nigerian statutory deductions on payroll: PAYE (Nigeria Tax Act 2025), contributory
 * pension (Pension Reform Act 2014) and the National Housing Fund.
 *
 * On staff, `allowances` and `deductions` now mean "other" allowances and deductions;
 * housing and transport are kept apart because they count towards pension. On payroll
 * lines, `allowances` and `deductions` stay the totals, with the parts beside them.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('staff', function (Blueprint $table) {
            $table->unsignedBigInteger('housing_allowance')->default(0)->after('basic_salary');
            $table->unsignedBigInteger('transport_allowance')->default(0)->after('housing_allowance');
            $table->unsignedBigInteger('annual_rent')->default(0)->after('deductions');
            $table->string('tax_id', 20)->nullable()->after('annual_rent');
            $table->boolean('pays_pension')->default(true)->after('tax_id');
            $table->string('pension_pin', 20)->nullable()->after('pays_pension');
            $table->string('pension_administrator', 80)->nullable()->after('pension_pin');
            $table->boolean('pays_nhf')->default(false)->after('pension_administrator');
            $table->string('nhf_number', 30)->nullable()->after('pays_nhf');
            $table->string('bank_code', 10)->nullable()->after('bank_name');
        });

        Schema::table('payroll_lines', function (Blueprint $table) {
            $table->unsignedBigInteger('housing_allowance')->default(0)->after('basic_salary');
            $table->unsignedBigInteger('transport_allowance')->default(0)->after('housing_allowance');
            $table->unsignedBigInteger('paye')->default(0)->after('deductions');
            $table->unsignedBigInteger('taxable_pay')->default(0)->after('paye');
            $table->unsignedBigInteger('rent_relief')->default(0)->after('taxable_pay');
            $table->unsignedBigInteger('pension_employee')->default(0)->after('rent_relief');
            $table->unsignedBigInteger('pension_employer')->default(0)->after('pension_employee');
            $table->unsignedBigInteger('nhf')->default(0)->after('pension_employer');
            $table->unsignedBigInteger('other_deductions')->default(0)->after('nhf');
            $table->string('tax_id', 20)->nullable()->after('other_deductions');
            $table->string('pension_pin', 20)->nullable()->after('tax_id');
            $table->string('pension_administrator', 80)->nullable()->after('pension_pin');
            $table->string('nhf_number', 30)->nullable()->after('pension_administrator');
            $table->string('bank_code', 10)->nullable()->after('bank_name');
        });

        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->unsignedBigInteger('paye_total')->default(0)->after('deductions_total');
            $table->unsignedBigInteger('pension_employee_total')->default(0)->after('paye_total');
            $table->unsignedBigInteger('pension_employer_total')->default(0)->after('pension_employee_total');
            $table->unsignedBigInteger('nhf_total')->default(0)->after('pension_employer_total');
        });

        // Runs prepared before this change only had "other" deductions.
        DB::table('payroll_lines')->update(['other_deductions' => DB::raw('deductions')]);

        // Match free-text bank names to bank codes, for the bank payment file.
        $codes = collect(NigerianBanks::options())->mapWithKeys(fn (string $name, string $code) => [Str::lower($name) => $code])
            ->merge(['gtbank' => '058', 'gtb' => '058', 'uba' => '033', 'first bank' => '011', 'fcmb' => '214', 'stanbic ibtc' => '221', 'zenith' => '057', 'access' => '044']);

        foreach (['staff', 'payroll_lines'] as $table) {
            DB::table($table)->whereNotNull('bank_name')->whereNull('bank_code')->orderBy('id')
                ->each(function (object $row) use ($table, $codes): void {
                    $code = $codes->get(Str::lower(trim((string) $row->bank_name)));

                    if ($code !== null) {
                        DB::table($table)->where('id', $row->id)->update(['bank_code' => $code]);
                    }
                });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->dropColumn(['paye_total', 'pension_employee_total', 'pension_employer_total', 'nhf_total']);
        });

        Schema::table('payroll_lines', function (Blueprint $table) {
            $table->dropColumn([
                'housing_allowance', 'transport_allowance', 'paye', 'taxable_pay', 'rent_relief',
                'pension_employee', 'pension_employer', 'nhf', 'other_deductions',
                'tax_id', 'pension_pin', 'pension_administrator', 'nhf_number', 'bank_code',
            ]);
        });

        Schema::table('staff', function (Blueprint $table) {
            $table->dropColumn([
                'housing_allowance', 'transport_allowance', 'annual_rent', 'tax_id', 'pays_pension',
                'pension_pin', 'pension_administrator', 'pays_nhf', 'nhf_number', 'bank_code',
            ]);
        });
    }
};
