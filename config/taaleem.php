<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Document numbering
    |--------------------------------------------------------------------------
    |
    | Default patterns for per-school numbering sequences. A school can change
    | its own pattern later; these seed the sequence the first time it is used.
    | Tokens: {SCHOOL} {YYYY} {YY} {SEQ:n}
    |
    */

    'numbering' => [
        'admission_no' => '{SCHOOL}/{YYYY}/{SEQ:4}',
        'staff_no' => '{SCHOOL}/STF/{SEQ:3}',
        'application_no' => 'APP/{YYYY}/{SEQ:4}',
        'invoice_no' => 'INV/{YY}/{SEQ:5}',
        'receipt_no' => 'RCT/{YY}/{SEQ:5}',
        'payslip_no' => 'PAY/{YY}/{SEQ:5}',
        'certificate_no' => '{SCHOOL}/LC/{YYYY}/{SEQ:3}',
    ],

    /*
    |--------------------------------------------------------------------------
    | School setting defaults
    |--------------------------------------------------------------------------
    */

    'settings' => [
        'currency' => 'NGN',
        'date_format' => 'd/m/Y',
        'show_positions' => true,
        'promotion_pass_mark' => 40,
        'admissions_open' => true,
        'paystack_subaccount' => null,
        'payout_bank_code' => null,
        'payout_bank_name' => null,
        'payout_account_number' => null,
        'payout_account_name' => null,
        // Admission letters. Placeholders: {name} {first_name} {class} {session} {resumption_date} {accept_by} {school} {parent}
        'letter_resumption_date' => null,
        'letter_accept_days' => 14,
        'letter_body' => implode("\n\n", [
            'We are pleased to offer {name} provisional admission into {class} for the {session} academic session.',
            'Resumption is on {resumption_date}. Please accept this offer by {accept_by} and pay the first term’s fees listed below to secure the place.',
            'On resumption, please bring two recent passport photographs, a copy of the birth certificate and the last school report.',
            'Congratulations, and welcome to the {school} family.',
        ]),
        'letter_signatory_name' => null,
        'letter_signatory_title' => 'Principal',
        // Automatic messages to parents (see App\Support\Messaging\ParentMessages).
        'notify_payment_receipts' => true,
        'notify_results' => true,
        'notify_absence' => true,
        'notify_behaviour' => true,
        'notify_email' => true,
        'notify_sms' => false,
        // Payroll deductions (see App\Support\Finance\Payroll\PayrollSettings).
        'payroll_paye' => true,
        'payroll_pension' => true,
        'payroll_pension_employee_rate' => 8,
        'payroll_pension_employer_rate' => 10,
        'payroll_pencom_code' => null,
        // The school's public web page (see App\Http\Controllers\SchoolSiteController).
        'site_published' => false,
        'site_tagline' => null,
        'site_about' => null,
        'site_highlights' => [],
        'site_hours' => null,
        'site_whatsapp' => null,
        'site_show_results' => true,
        'site_theme' => 'green',
        'site_founded' => null,
        'site_welcome' => null,
        'site_welcome_name' => null,
        'site_welcome_title' => null,
        'site_cover' => null,
        'site_photos' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Trial length (days) for schools created by the platform
    |--------------------------------------------------------------------------
    */

    'trial_days' => 30,

    /*
    |--------------------------------------------------------------------------
    | Filing PAYE, pension and NHF
    |--------------------------------------------------------------------------
    |
    | "practice" lets bursars try a filing that sends nothing; "none" hides it. The pension
    | providers are the 11 PenCom had approved by December 2025, with the web addresses NLPC
    | Pension lists for them. No address: NLPC was still confirming it.
    |
    */

    'filing' => [
        'partner' => env('TAALEEM_FILING_PARTNER', 'practice'),
        'pension_providers' => [
            'Awabah (PenPay)' => 'https://www.penpay.com.ng',
            'EPCCOS (NIBSS)' => 'https://epccos.nibss-plc.com.ng/EPCCOS/login',
            'eTranzact' => 'https://pensiongateway.com',
            'Interswitch' => null,
            'PayPen' => 'https://paypen.ng',
            'PenCentral' => 'https://pencentral.ng',
            'PenCo (Pencco)' => 'https://pencco.ng',
            'PenRemit' => 'https://penremit.ng',
            'PenSol' => null,
            'PenSphere' => 'https://pensphere.ng',
            'Remita' => 'https://www.remita.net',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Subscription renewals
    |--------------------------------------------------------------------------
    |
    | How many days before a school's paid time ends its renewal invoice is issued
    | and emailed. 0 switches automatic renewals off for every school.
    |
    */

    'renewal_days' => (int) env('TAALEEM_RENEWAL_DAYS', 14),

    /*
    |--------------------------------------------------------------------------
    | Backups
    |--------------------------------------------------------------------------
    |
    | Where nightly backups are written, so the platform Health page can show when
    | the last one ran. Defaults to storage/app/backups, which PHP can always write.
    |
    */

    'backup_path' => env('BACKUP_PATH', storage_path('app/backups')),

    /*
    |--------------------------------------------------------------------------
    | Subscription plans
    |--------------------------------------------------------------------------
    |
    | Every plan includes all features. Caps and prices are in Naira and can be
    | changed here (or via env) without a code change. Schools choose flat fee
    | (termly or annual) or per-student billing.
    |
    */

    'plans' => [
        'basic' => [
            'label' => 'Starter',
            'max_students' => (int) env('TAALEEM_STARTER_STUDENTS', 150),
            'max_staff' => (int) env('TAALEEM_STARTER_STAFF', 15),
            'flat_termly' => env('TAALEEM_STARTER_FLAT_TERM') ?: '45000',
            'flat_annual' => env('TAALEEM_STARTER_FLAT_YEAR') ?: '120000',
            'per_student' => env('TAALEEM_PRICE_BASIC') ?: '800',
            'description' => 'For small nursery and primary schools getting off paper and Excel.',
            'features' => [
                'All core modules included',
                'Up to 150 students',
                'Up to 15 staff logins',
                'Email support',
            ],
        ],
        'standard' => [
            'label' => 'Growth',
            'max_students' => (int) env('TAALEEM_GROWTH_STUDENTS', 500),
            'max_staff' => (int) env('TAALEEM_GROWTH_STAFF', 40),
            'flat_termly' => env('TAALEEM_GROWTH_FLAT_TERM') ?: '95000',
            'flat_annual' => env('TAALEEM_GROWTH_FLAT_YEAR') ?: '250000',
            'per_student' => env('TAALEEM_PRICE_STANDARD') ?: '600',
            'description' => 'For growing primary and secondary schools that want everything in one place.',
            'features' => [
                'All core modules included',
                'Up to 500 students',
                'Up to 40 staff logins',
                'Phone & WhatsApp support',
            ],
        ],
        'premium' => [
            'label' => 'Campus',
            'max_students' => (int) env('TAALEEM_CAMPUS_STUDENTS', 2000),
            'max_staff' => (int) env('TAALEEM_CAMPUS_STAFF', 120),
            'flat_termly' => env('TAALEEM_CAMPUS_FLAT_TERM') ?: '180000',
            'flat_annual' => env('TAALEEM_CAMPUS_FLAT_YEAR') ?: '480000',
            'per_student' => env('TAALEEM_PRICE_PREMIUM') ?: '450',
            'description' => 'For larger campuses with full staff and accounts teams.',
            'features' => [
                'All core modules included',
                'Up to 2,000 students',
                'Up to 120 staff logins',
                'Dedicated account manager',
            ],
        ],
        'custom' => [
            'label' => 'Custom',
            'max_students' => null,
            'max_staff' => null,
            'flat_termly' => null,
            'flat_annual' => null,
            'per_student' => null,
            'description' => 'Negotiated seats and pricing.',
            'features' => ['Custom seats', 'Custom pricing', 'Priority support'],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Paid add-ons
    |--------------------------------------------------------------------------
    |
    | Modules a school pays for each month on top of its plan (prices in Naira).
    | Super admins can change these, or make other modules add-ons, in the
    | platform console (Modules). Schools on a free trial get every add-on.
    |
    */

    'addons' => [
        'hostel' => ['monthly' => env('TAALEEM_ADDON_HOSTEL') ?: '5000', 'pitch' => 'Boarding houses, rooms and bed spaces, boarders’ lists and hostel fees.'],
        'transport' => ['monthly' => env('TAALEEM_ADDON_TRANSPORT') ?: '5000', 'pitch' => 'Bus routes, stops and riders, drivers’ manifests and bus fees.'],
        'library' => ['monthly' => env('TAALEEM_ADDON_LIBRARY') ?: '3000', 'pitch' => 'Book catalogue, loans and returns, fines and overdue reminders.'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Marketing site
    |--------------------------------------------------------------------------
    |
    | Legacy per-student price env keys still work; plan cards prefer taaleem.plans.
    |
    */

    'marketing' => [
        'contact_email' => env('TAALEEM_CONTACT_EMAIL', 'hello@taaleem.ng'),
        'whatsapp_number' => env('TAALEEM_WHATSAPP_NUMBER'),
        // Who runs Ta'aleem, shown in the footer, on the contact page and in the legal pages.
        // The super admin can change these in Platform console > Settings > Company.
        'phone' => env('TAALEEM_PHONE'),
        'company_name' => env('TAALEEM_COMPANY_NAME'),
        'rc_number' => env('TAALEEM_RC_NUMBER'),
        'address' => env('TAALEEM_ADDRESS'),
        // Where schools pay Ta'aleem invoices by transfer while online payment is off.
        'bank' => [
            'name' => env('TAALEEM_BANK_NAME'),
            'account_number' => env('TAALEEM_BANK_ACCOUNT_NUMBER'),
            'account_name' => env('TAALEEM_BANK_ACCOUNT_NAME'),
        ],
        'socials' => [
            'facebook' => env('TAALEEM_FACEBOOK_URL'),
            'instagram' => env('TAALEEM_INSTAGRAM_URL'),
            'x' => env('TAALEEM_X_URL'),
            'linkedin' => env('TAALEEM_LINKEDIN_URL'),
        ],
        // The date the privacy policy and terms of service last changed (Y-m-d).
        'legal_updated' => env('TAALEEM_LEGAL_UPDATED', '2026-12-08'),
        'prices' => [
            'basic' => env('TAALEEM_PRICE_BASIC') ?: '800',
            'standard' => env('TAALEEM_PRICE_STANDARD') ?: '600',
            'premium' => env('TAALEEM_PRICE_PREMIUM') ?: '450',
        ],
    ],

];
