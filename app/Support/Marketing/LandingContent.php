<?php

namespace App\Support\Marketing;

use App\Enums\Plan;
use App\Support\Billing\AddonCatalog;
use App\Support\Billing\PlanCatalog;
use App\Support\Finance\Payroll\PayCalculator;
use App\Support\Finance\Payroll\PayrollSettings;
use App\Support\Money;

/**
 * Copy and demo data for the marketing landing page, kept out of the Blade view
 * so the template stays readable.
 */
final class LandingContent
{
    /**
     * Module groups with their chip colours (Tailwind classes).
     *
     * @return array<string, array{chip: string, text: string}>
     */
    public static function moduleGroups(): array
    {
        return [
            'Academics' => ['chip' => 'bg-[#EEEEFD] text-brand-700', 'text' => 'text-brand-700'],
            'Students & staff' => ['chip' => 'bg-naija-50 text-naija-700', 'text' => 'text-naija-700'],
            'Money' => ['chip' => 'bg-gold-50 text-gold', 'text' => 'text-gold'],
            'Admin & control' => ['chip' => 'bg-sky-50 text-sky', 'text' => 'text-sky'],
        ];
    }

    /**
     * The modules, in the order they appear on the page. The fifth value is the module's
     * key in App\Support\Platform\Modules, so paid add-ons can be marked.
     *
     * @return list<array{name: string, group: string, icon: string, description: string, addon: bool}>
     */
    public static function modules(): array
    {
        return array_map(fn (array $module): array => [
            'name' => $module[0],
            'group' => $module[1],
            'icon' => $module[2],
            'description' => $module[3],
            'addon' => isset($module[4]) && AddonCatalog::isAddon($module[4]),
        ], [
            ['Admissions & Enrolment', 'Students & staff', 'user-plus', 'Online applications, entrance exams and admission letters families accept online, then enrol straight into a class.', 'admissions'],
            ['Student Management', 'Students & staff', 'graduation-cap', 'Every student’s profile, parents or guardians, medical notes and class history across sessions.'],
            ['Staff & Payroll', 'Students & staff', 'briefcase', 'Staff records and salary structures, with PAYE, pension and NHF worked out, payslips and a bank payment file.', 'payroll'],
            ['School Fees Management', 'Money', 'receipt-text', 'Fee items per class and term, sibling discounts and part-payments. Parents pay online by card, transfer or USSD and get a receipt.'],
            ['Cashflow & Finance', 'Money', 'wallet', 'Income and expenses, bank and cash balances, and clear reports for the proprietor.', 'expenses'],
            ['Inventory Management', 'Money', 'package', 'Uniforms, textbooks and store items, with stock levels and sales to students.', 'inventory'],
            ['Exams & CBT', 'Academics', 'monitor-check', 'A shared question bank and timed computer-based tests that mark themselves, for classwork, entrance and WAEC/JAMB practice.', 'classwork'],
            ['Results Processing', 'Academics', 'file-text', 'CA and exam scores become report cards with grades, positions and remarks. Families check published results online with a PIN card.'],
            ['Special Exams', 'Academics', 'award', 'Entrance, mock and WAEC, NECO or JAMB practice exams, kept apart from termly results.', 'special-exams'],
            ['Attendance (Staff & Students)', 'Academics', 'clipboard-check', 'Daily class registers for students and clock-in for staff, with absence reports.'],
            ['Classes & Subjects', 'Academics', 'layers', 'Nursery to SS 3, class arms like JSS 1A and 1B, and subjects linked to their teachers.'],
            ['Sessions & Terms', 'Academics', 'calendar-range', 'Set up each session with First, Second and Third Term, then promote students at the end.'],
            ['Time Table Management', 'Academics', 'calendar-days', 'Build class and teacher timetables without clashes.', 'timetable'],
            ['Lesson Notes & Schemes', 'Academics', 'notebook-text', 'Schemes of work for every subject and weekly lesson notes, reviewed and approved by the principal.', 'lesson-notes'],
            ['Behaviour & Discipline', 'Students & staff', 'shield-check', 'Merits and incidents, actions taken, and notes to parents when it matters.', 'behaviour'],
            ['ID Cards & Certificates', 'Students & staff', 'id-card', 'Student and staff ID cards, transcripts and leaving certificates, each with a QR code anyone can scan to check it is genuine.', 'id-cards'],
            ['Library', 'Students & staff', 'library', 'The book catalogue, loans and returns, with reminders for overdue books.', 'library'],
            ['Hostels & Boarding', 'Students & staff', 'bed-double', 'Boarding houses, rooms and beds, and who sleeps where this session.', 'hostel'],
            ['Exeats & Sickbay', 'Students & staff', 'stethoscope', 'Leave passes for boarders signed out and back in at the gate, and a sickbay register with each child’s health notes.', 'sickbay'],
            ['School Bus', 'Money', 'bus', 'Routes, stops and riders, driver manifests, and bus fees added to invoices.', 'transport'],
            ['Parent Messages (SMS, email & WhatsApp)', 'Admin & control', 'send', 'Receipts, results and absence alerts go out by email and SMS on their own. Fee reminders and report cards go to WhatsApp in one tap.'],
            ['Staff Chat', 'Admin & control', 'messages-square', 'Channels and direct messages for staff, with files, threads and @mentions.', 'chat'],
            ['School Information', 'Admin & control', 'school', 'Your school’s name, logo, address, motto and signatures on every report card and receipt.'],
            ['School Web Page', 'Admin & control', 'globe', 'A simple public page for your school, with admissions, the result checker and how to reach you.', 'web-page'],
            ['User & Admin Management', 'Admin & control', 'users-round', 'Logins and permissions for the proprietor, principal, bursar, teachers and parents.'],
            ['Activity Log', 'Admin & control', 'history', 'See who logged in and what they changed, so every score and payment is accountable.'],
            ['System Settings', 'Admin & control', 'settings', 'Grading scale, CA and exam weights, fee rules and notifications, set your way.'],
        ]);
    }

    /**
     * @return list<string>
     */
    public static function fits(): array
    {
        return ['3-term sessions', 'CA + exam scoring', 'Nursery to SS 3', 'Fees in Naira', 'Card, transfer & USSD payments', 'WAEC, NECO & JAMB practice', 'Islamiyya subjects'];
    }

    /**
     * Spotlight tabs. Each key matches a panel partial in marketing/partials/spotlight.
     *
     * @return list<array{key: string, label: string, kicker: string, title: string, body: string, points: list<string>}>
     */
    public static function spotlight(): array
    {
        return [
            [
                'key' => 'results',
                'label' => 'Results',
                'kicker' => 'Results processing',
                'title' => 'Report cards ready the day exams end.',
                'body' => 'Teachers enter CA and exam scores per subject. Ta’aleem works out totals, grades, class positions and cumulative results, then prints report cards with your logo, remarks and signatures.',
                'points' => ['Your CA and exam weights and grading scale', 'Positions, averages and broadsheets', 'Parents check results online'],
            ],
            [
                'key' => 'cbt',
                'label' => 'Exams & CBT',
                'kicker' => 'Exams & CBT · Special exams',
                'title' => 'Computer-based tests that mark themselves.',
                'body' => 'Build a question bank, set timed objective tests, and let students write on a computer, tablet or phone. Use it for termly exams, entrance exams and WAEC, NECO or JAMB practice.',
                'points' => ['Timed tests with shuffled questions', 'Automatic marking and score sheets', 'Mock exams kept apart from term results'],
            ],
            [
                'key' => 'fees',
                'label' => 'School fees',
                'kicker' => 'School fees · Cashflow & finance',
                'title' => 'Know who has paid, who is owing, and how much.',
                'body' => 'Set fees per class and term once. Parents pay online by card, bank transfer or USSD, straight into the school’s account, and the payment lands on the right invoice with a receipt. Cash, POS and bank-teller payments are recorded in seconds.',
                'points' => ['Online payment through Paystack, with automatic receipts', 'Debtors’ list with one-tap WhatsApp reminders and pay links', 'Sibling discounts, scholarships and part-payments'],
            ],
            [
                'key' => 'payroll',
                'label' => 'Payroll',
                'kicker' => 'Staff & payroll',
                'title' => 'Pay your staff correctly, every month.',
                'body' => 'Keep each person’s salary structure on their staff record. Payroll works out PAYE under the 2026 tax law, pension and NHF, then gives you the payslips, a bank payment file and the remittance schedules.',
                'points' => ['PAYE, pension (8% + 10%) and NHF worked out for you', 'Bank payment file and PAYE, pension and NHF schedules', 'Payslips as PDFs, by email and in each person’s account'],
            ],
            [
                'key' => 'attendance',
                'label' => 'Attendance',
                'kicker' => 'Attendance · Staff & students',
                'title' => 'See who is in school, every morning.',
                'body' => 'Form teachers mark the class register in seconds, and staff clock in when they arrive. Spot students who keep missing school and staff who keep coming late.',
                'points' => ['Daily student registers', 'Staff clock-in and lateness', 'Weekly and termly attendance reports'],
            ],
        ];
    }

    /**
     * @return list<array{subject: string, ca: int, exam: int}>
     */
    public static function reportRows(): array
    {
        return [
            ['subject' => 'Mathematics', 'ca' => 38, 'exam' => 55],
            ['subject' => 'English Language', 'ca' => 36, 'exam' => 52],
            ['subject' => 'Basic Science', 'ca' => 37, 'exam' => 50],
            ['subject' => 'Civic Education', 'ca' => 35, 'exam' => 54],
            ['subject' => 'Islamic Studies', 'ca' => 39, 'exam' => 57],
        ];
    }

    /**
     * The fee list in the school fees spotlight. The same JSS 2A students as the broadsheet
     * and report card; JSS 2A First Term fees are ₦185,000.
     *
     * @return list<array{name: string, detail: string, paid: string, owing: ?string, status: string}>
     */
    public static function invoices(): array
    {
        return [
            ['name' => 'Chinedu Okafor', 'detail' => 'JSS 2A · paid online by card', 'paid' => '₦185,000', 'owing' => null, 'status' => 'Paid'],
            ['name' => 'Aisha & Fatima Bello', 'detail' => 'JSS 2A & Primary 4 · sibling discount · bank transfer', 'paid' => '₦320,000', 'owing' => null, 'status' => 'Paid'],
            ['name' => 'Tunde Adeyemi', 'detail' => 'JSS 2A · POS at the school', 'paid' => '₦120,000', 'owing' => '₦65,000', 'status' => 'Part-paid'],
            ['name' => 'Ngozi Eze', 'detail' => 'JSS 2A · reminder sent on WhatsApp', 'paid' => '₦0', 'owing' => '₦185,000', 'status' => 'Owing'],
        ];
    }

    /**
     * The payroll spotlight: a month for the same 38 staff the attendance spotlight counts,
     * worked out with the real calculator (2026 PAYE bands, 8% + 10% pension). Four of them
     * are shown; the totals cover all 38.
     *
     * @return array{month: string, staff: int, net: string, paye: string, pension: string, nhf: string, rows: list<array{name: string, role: string, gross: string, paye: string, pension: string, net: string}>}
     */
    public static function payroll(): array
    {
        $settings = new PayrollSettings;
        $pay = function (int $gross, bool $nhf = false) use ($settings) {
            $thousand = fn (float $amount): int => (int) (round($amount / 1_000_00) * 1_000_00);
            $basic = $thousand($gross * 0.55);
            $housing = $thousand($gross * 0.25);
            $transport = $thousand($gross * 0.12);

            return PayCalculator::calculate($settings, basic: $basic, housing: $housing, transport: $transport, otherAllowances: $gross - $basic - $housing - $transport, paysNhf: $nhf);
        };

        $shown = [
            ['name' => 'Mrs. Adebayo', 'role' => 'Principal', 'pay' => $pay(450_000_00)],
            ['name' => 'Mrs. Udo', 'role' => 'Bursar', 'pay' => $pay(200_000_00, nhf: true)],
            ['name' => 'Mr. Okonkwo', 'role' => 'Mathematics teacher', 'pay' => $pay(180_000_00)],
            ['name' => 'Mallam Sani', 'role' => 'Islamic Studies teacher', 'pay' => $pay(150_000_00)],
        ];
        // The other 34: a vice principal, teachers and support staff.
        $everyone = collect($shown)->pluck('pay')
            ->push($pay(350_000_00))
            ->merge(array_fill(0, 23, $pay(180_000_00)))
            ->merge(array_fill(0, 5, $pay(150_000_00)))
            ->merge(array_fill(0, 5, $pay(90_000_00)));

        return [
            'month' => 'November 2026',
            'staff' => $everyone->count(),
            'net' => Money::format((int) $everyone->sum(fn ($line) => $line->net())),
            'paye' => Money::format((int) $everyone->sum('paye')),
            'pension' => Money::format((int) $everyone->sum(fn ($line) => $line->pensionEmployee + $line->pensionEmployer)),
            'nhf' => Money::format((int) $everyone->sum('nhf')),
            'rows' => array_map(fn (array $row): array => [
                'name' => $row['name'],
                'role' => $row['role'],
                'gross' => Money::format($row['pay']->gross()),
                'paye' => Money::format($row['pay']->paye),
                'pension' => Money::format($row['pay']->pensionEmployee),
                'net' => Money::format($row['pay']->net()),
            ], $shown),
        ];
    }

    /**
     * The attendance spotlight: a whole school of 428 students and 38 staff (inside the
     * Growth plan's 500 students), on a Friday, with each day's absences this week.
     *
     * @return array{students: int, staff: int, staffIn: int, week: list<array{day: string, absent: int, today: bool}>}
     */
    public static function attendance(): array
    {
        return [
            'students' => 428,
            'staff' => 38,
            'staffIn' => 36,
            'week' => [
                ['day' => 'Mon', 'absent' => 11, 'today' => false],
                ['day' => 'Tue', 'absent' => 7, 'today' => false],
                ['day' => 'Wed', 'absent' => 15, 'today' => false],
                ['day' => 'Thu', 'absent' => 26, 'today' => false],
                ['day' => 'Fri', 'absent' => 17, 'today' => true],
            ],
        ];
    }

    /**
     * @return list<array{tag: string, tagClass: string, title: string, body: string, items: list<string>}>
     */
    public static function roles(): array
    {
        return [
            ['tag' => 'Proprietor & principal', 'tagClass' => 'bg-brand-200', 'title' => 'The whole school on one dashboard.', 'body' => 'Enrolment, results, fees and staff at a glance, with reports for board meetings and PTA.', 'items' => ['Dashboards', 'Results overview', 'Activity log']],
            ['tag' => 'Bursar & accounts', 'tagClass' => 'bg-gold-200', 'title' => 'Every naira accounted for.', 'body' => 'Fees, receipts, debtors, expenses and payroll, without a separate ledger book.', 'items' => ['School fees', 'Cashflow', 'Payroll']],
            ['tag' => 'Teachers', 'tagClass' => 'bg-[#BFE8D3]', 'title' => 'Scores in, report cards out.', 'body' => 'Mark the register, enter CA and exam scores and set CBT questions from any device.', 'items' => ['Registers', 'Score entry', 'CBT']],
            ['tag' => 'Parents & students', 'tagClass' => 'bg-sky-100', 'title' => 'Results and fees, without coming to school.', 'body' => 'Parents check results and attendance and pay fees from their phone. Students write CBT exams and practice tests.', 'items' => ['Online results', 'Pay fees online', 'CBT']],
        ];
    }

    /**
     * @return list<array{number: string, time: string, title: string, body: string}>
     */
    public static function steps(): array
    {
        return [
            ['number' => '01', 'time' => 'Day 1', 'title' => 'Send us your records', 'body' => 'Share your student list, classes, subjects and fee schedule, in Excel or from your old software.'],
            ['number' => '02', 'time' => 'Day 2–5', 'title' => 'We set up your school', 'body' => 'Your session, terms, class arms, subjects, grading scale and fees, set up to match how you run.'],
            ['number' => '03', 'time' => 'Before resumption', 'title' => 'Train your staff, invite parents', 'body' => 'A hands-on session for your teachers and bursar, then parents get their logins.'],
        ];
    }

    /**
     * Pricing plans, from the plan catalog (config/taaleem.php, edited in Platform console >
     * Billing). A null termly price shows "Get a quote".
     *
     * @return list<array{key: string, name: string, price: ?string, annual: ?string, annualSaving: ?string, description: string, cta: string, popular: bool, features: list<string>, per_student: ?string, seats: string}>
     */
    public static function plans(): array
    {
        return collect(PlanCatalog::publicPlans())->map(function (array $plan): array {
            $tier = Plan::from($plan['key']);
            $termly = $tier->flatPriceTermly();
            $annual = $tier->flatPriceAnnual();
            $saving = $termly !== null && $annual !== null ? 3 * $termly - $annual : null;

            return [
                'key' => $plan['key'],
                'name' => $plan['name'],
                'price' => $plan['flat_termly'],
                'annual' => $plan['flat_annual'],
                'annualSaving' => $saving !== null && $saving > 0 ? Money::format($saving) : null,
                'description' => $plan['description'],
                'cta' => $plan['key'] === 'premium' ? 'Talk to us' : 'Start free trial',
                'popular' => $plan['popular'],
                'features' => $plan['features'],
                'per_student' => $plan['per_student'],
                'seats' => number_format((int) $plan['max_students']).' students · '.number_format((int) $plan['max_staff']).' staff',
            ];
        })->all();
    }

    /**
     * A worked example of per-student billing on the most popular plan, and the school
     * size where the flat fee becomes cheaper.
     *
     * @return array{plan: string, students: int, unit: string, total: string, breakEven: int}|null
     */
    public static function perStudentExample(): ?array
    {
        $tier = Plan::Standard;
        $unit = $tier->defaultPrice();
        $flat = $tier->flatPriceTermly();

        if (! $unit || ! $flat) {
            return null;
        }

        $breakEven = (int) ceil($flat / $unit);
        $students = max(1, (int) (floor(($breakEven * 0.75) / 10) * 10));

        return [
            'plan' => $tier->label(),
            'students' => $students,
            'unit' => Money::format($unit),
            'total' => Money::format($unit * $students),
            'breakEven' => $breakEven,
        ];
    }

    /**
     * Student-number bands for the contact form, lined up with the plans' seat limits.
     *
     * @return list<string>
     */
    public static function studentBands(): array
    {
        $limits = collect(Plan::publicTiers())
            ->map(fn (Plan $plan): ?int => $plan->maxStudents())
            ->filter()
            ->sort()
            ->values();

        if ($limits->isEmpty()) {
            return ['Under 150', '150–500', 'Over 500'];
        }

        $bands = [];
        $previous = 0;

        foreach ($limits as $limit) {
            $bands[] = $previous === 0 ? 'Up to '.number_format($limit) : number_format($previous + 1).'–'.number_format($limit);
            $previous = $limit;
        }

        $bands[] = 'Over '.number_format($previous);

        return $bands;
    }

    /**
     * Paid add-ons, priced per month on top of any plan.
     *
     * @return list<array{name: string, icon: string, pitch: string, price: ?string}>
     */
    public static function addons(): array
    {
        return collect(AddonCatalog::all())->map(fn (array $addon): array => [
            'name' => $addon['label'],
            'icon' => $addon['icon'],
            'pitch' => $addon['pitch'],
            'price' => $addon['monthly'] ? Money::format($addon['monthly']) : null,
        ])->values()->all();
    }

    /**
     * @return list<array{question: string, answer: string}>
     */
    public static function faqs(): array
    {
        $trialDays = (int) config('taaleem.trial_days');

        return array_map(fn (array $faq): array => ['question' => $faq[0], 'answer' => $faq[1]], array_values(array_filter([
            ['How much does Ta’aleem cost?', self::priceAnswer()],
            ['Is there a free trial?', "Yes. Every new school gets {$trialDays} days free, with every module and add-on switched on. You don’t need a card to start, and you pay nothing until you choose a plan."],
            ['Can parents pay school fees online?', 'Yes. Parents pay from their portal, or from the pay link in a fee reminder, by card, bank transfer or USSD through Paystack. The money settles into the school’s own bank account, the payment is marked on the student’s invoice straight away, and the parent gets a receipt. The bursar still records cash, POS and bank-teller payments by hand.'],
            ['Can we reach parents on WhatsApp?', 'Yes. From the debtors’ list, the bursar sends each parent a WhatsApp message with the balance and a pay link in one tap; report cards, admission letters and entrance exam codes can be shared the same way. The message opens on the sender’s phone, ready to send. Receipts, results and absence alerts also go out by email, and by SMS when SMS is switched on.'],
            ['Is there an app for parents?', 'Parents don’t need to install anything. Ta’aleem works in the browser on any smartphone, and parents can add it to their home screen. They log in with their phone number to see results, fee balances and attendance, pay fees and message the school.'],
            ['What happens when the internet is poor?', 'Ta’aleem needs an internet connection, but ordinary phone data is enough. During a CBT exam each answer is saved as the student picks it, so if the connection drops nothing is lost: the student logs back in and carries on until time runs out.'],
            ['Is our school’s data safe?', 'Each school’s records are kept apart from every other school’s. Everyone logs in with their own account and sees only what their role allows, staff can turn on two-step login, every change to a score or payment is in the activity log, connections are encrypted and the data is backed up every night. We handle personal data in line with the Nigeria Data Protection Act 2023, and your school can download its lists and reports as spreadsheets at any time.'],
            ['Does it follow the Nigerian school calendar?', 'Yes. You set up each academic session with First, Second and Third Term. At the end of the session you promote students to their next class in one step.'],
            ['Can it compute results the way our school does?', 'Yes. You choose your CA and exam weights, your grading scale (A1 to F9 or your own), and whether to show positions. Ta’aleem works out totals, averages, positions and cumulative results for you.'],
            ['Can students write CBT exams on it?', 'Yes. Teachers set objective questions with a time limit, and the scores are marked automatically. You can also run entrance exams and WAEC, NECO or JAMB practice exams under Special Exams.'],
            ['Does payroll handle PAYE, pension and NHF?', 'Yes. Put each person’s basic salary and allowances on their staff record, and payroll works out PAYE on the Nigeria Tax Act 2025 bands (including rent relief and the minimum-wage exemption), 8% and 10% pension, and NHF for staff who contribute. You get payslips, a bank payment file and the PAYE, pension and NHF schedules to remit with.'],
            ['Can we move from Excel or our old software?', 'Yes. Send us your student list, classes and fee records, and we’ll import them for you before resumption, free on every plan.'],
            ['Who can see and change what?', 'Each person gets a role, such as proprietor, principal, bursar, teacher or parent, and only sees what that role allows. The activity log shows who changed any score or payment, and when.'],
        ])));
    }

    /**
     * The price answer in the FAQ, written from the live plan catalog.
     */
    private static function priceAnswer(): string
    {
        $plans = collect(self::plans());
        $priced = $plans->filter(fn (array $plan): bool => $plan['price'] !== null)
            ->map(fn (array $plan): string => "{$plan['name']} is {$plan['price']} a term for up to ".explode(' ', $plan['seats'])[0].' students');

        $answer = $priced->isEmpty()
            ? 'Every plan includes all the core modules. Tell us your school’s size and we’ll send you a quote.'
            : $priced->join(', ', ' and ').'. Every plan includes all the core modules.';

        $answer .= ' Paying once a year costs less than three terms, or you can pay per student each term instead.';

        $addons = collect(self::addons());

        if ($addons->isNotEmpty()) {
            $answer .= ' '.$addons->pluck('name')->join(', ', ' and ').' are optional monthly add-ons.';
        }

        return $answer;
    }

    /**
     * WAEC grade for a score out of 100 (used by the static report card demo).
     */
    public static function waecGrade(int $total): string
    {
        return match (true) {
            $total >= 75 => 'A1',
            $total >= 70 => 'B2',
            $total >= 65 => 'B3',
            $total >= 60 => 'C4',
            $total >= 55 => 'C5',
            $total >= 50 => 'C6',
            $total >= 45 => 'D7',
            $total >= 40 => 'E8',
            default => 'F9',
        };
    }
}
