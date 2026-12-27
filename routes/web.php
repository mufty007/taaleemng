<?php

use App\Http\Controllers\Account\AccountController;
use App\Http\Controllers\Admissions\ApplicationFormController;
use App\Http\Controllers\Admissions\ExamRoomController;
use App\Http\Controllers\Admissions\OfferController;
use App\Http\Controllers\AppEntryController;
use App\Http\Controllers\CertificateCheckController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\Marketing\DemoRequestController;
use App\Http\Controllers\Marketing\MarketingController;
use App\Http\Controllers\Marketing\SchoolSignupController;
use App\Http\Controllers\PayLinkController;
use App\Http\Controllers\Platform;
use App\Http\Controllers\Portal;
use App\Http\Controllers\Portal\PortalController;
use App\Http\Controllers\ReportCardLinkController;
use App\Http\Controllers\ResultCheckController;
use App\Http\Controllers\School;
use App\Http\Controllers\SchoolPickerController;
use App\Http\Controllers\SchoolSiteController;
use App\Http\Controllers\Webhooks\PaystackWebhookController;
use App\Support\Reports\ReportCatalogue;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Marketing site
|--------------------------------------------------------------------------
*/

Route::get('/', [MarketingController::class, 'home'])->name('home');
Route::get('/contact', [MarketingController::class, 'contact'])->name('contact');
Route::get('/privacy', [MarketingController::class, 'legal'])->defaults('page', 'privacy')->name('privacy');
Route::get('/terms', [MarketingController::class, 'legal'])->defaults('page', 'terms')->name('terms');

// Addresses people type or share for sections of the home page.
Route::redirect('/pricing', '/#pricing')->name('pricing');
Route::redirect('/features', '/#spotlight');
Route::redirect('/modules', '/#modules');
Route::redirect('/faq', '/#faq');
Route::redirect('/register', '/signup');
Route::get('/signup', [SchoolSignupController::class, 'create'])->middleware('guest')->name('signup');
Route::post('/signup', [SchoolSignupController::class, 'store'])->middleware(['guest', 'throttle:10,1'])->name('signup.store');
Route::post('/demo-requests', [DemoRequestController::class, 'store'])
    ->middleware('throttle:demo-requests')
    ->name('demo-requests.store');

// A school's public admission form.
Route::middleware('school.public')->prefix('/apply/{school}')->name('apply.')->group(function () {
    Route::get('/', [ApplicationFormController::class, 'show'])->name('show');
    Route::post('/', [ApplicationFormController::class, 'store'])->middleware('throttle:applications')->name('store');
    Route::get('/thanks', [ApplicationFormController::class, 'thanks'])->name('thanks');
});

// The exam room: an applicant types the code the school sent and sits the entrance exam, at home or at the school.
Route::middleware('school.public')->prefix('/exam/{school}')->name('exam.')->group(function () {
    Route::get('/', [ExamRoomController::class, 'show'])->name('show');
    Route::post('/', [ExamRoomController::class, 'enter'])->middleware('throttle:exam-codes')->name('enter');
    Route::get('/sitting', [ExamRoomController::class, 'sitting'])->name('sitting');
    Route::post('/sitting/start', [ExamRoomController::class, 'start'])->name('start');
    Route::put('/sitting/answers', [ExamRoomController::class, 'answer'])->name('answer');
    Route::post('/sitting/submit', [ExamRoomController::class, 'submit'])->name('submit');
    Route::post('/leave', [ExamRoomController::class, 'leave'])->name('leave');
});

// An admission letter: the family reads it and accepts the offer from the school's signed link.
Route::middleware(['school.public', 'throttle:30,1', 'signed'])->prefix('/offer/{school}')->name('offer.')->group(function () {
    Route::get('/{applicant}', [OfferController::class, 'show'])->where('applicant', '[0-9a-z]{26}')->name('show');
    Route::post('/{applicant}/accept', [OfferController::class, 'accept'])->where('applicant', '[0-9a-z]{26}')->name('accept');
});

// A report card shared with a parent (results message or WhatsApp), while the class's results are published.
// The visitor confirms the parent's phone number first, so a forwarded link shows nothing.
Route::middleware(['school.public', 'signed'])->prefix('/report/{school}/{student}/{term}')
    ->where(['student' => '[0-9a-z]{26}', 'term' => '[0-9]+'])
    ->name('report-card.')
    ->group(function () {
        Route::get('/', [ReportCardLinkController::class, 'show'])->middleware('throttle:60,1')->name('show');
        Route::post('/', [ReportCardLinkController::class, 'unlock'])->middleware('throttle:6,1')->name('unlock');
    });

// A school's public web page, once the school publishes it.
Route::middleware(['school.public', 'throttle:60,1'])->get('/s/{school}', [SchoolSiteController::class, 'show'])->name('site.show');

// The public result checker: admission number + scratch-card PIN opens a published report card.
Route::middleware('school.public')->prefix('/results/{school}')->name('results.')->group(function () {
    Route::get('/', [ResultCheckController::class, 'show'])->name('check');
    Route::post('/', [ResultCheckController::class, 'check'])->middleware('throttle:10,1')->name('check.submit');
});

// What the QR code on a leaving certificate opens: was it really issued by the school?
Route::middleware(['school.public', 'throttle:60,1'])->get('/verify/{school}/certificate/{ulid}', [CertificateCheckController::class, 'show'])
    ->where('ulid', '[0-9a-z]{26}')
    ->name('certificates.verify');

// What the QR code on an ID card opens: is this card genuine and current?
Route::middleware(['school.public', 'throttle:60,1'])->get('/verify/{school}/{kind}/{ulid}', [School\IdCardController::class, 'verify'])
    ->whereIn('kind', ['student', 'staff'])
    ->name('id-cards.verify');

// The pay link in a fee reminder: what a student owes and a "Pay now" button, no sign-in needed.
Route::middleware(['school.public', 'throttle:30,1'])->prefix('/pay/{school}')->name('pay.')->group(function () {
    Route::get('/done', [PayLinkController::class, 'callback'])->name('callback');
    Route::middleware('signed')->group(function () {
        Route::get('/{student}', [PayLinkController::class, 'show'])->where('student', '[0-9a-z]{26}')->name('show');
        Route::post('/{student}', [PayLinkController::class, 'start'])->where('student', '[0-9a-z]{26}')->name('start');
    });
});

// Paystack payment notifications (signature-checked, then re-verified with Paystack).
Route::post('/webhooks/paystack', PaystackWebhookController::class)->name('webhooks.paystack');

// Invitation emails: choose a password from a signed, single-use link.
Route::middleware(['signed', 'throttle:6,1'])->group(function () {
    Route::get('/invitation/{user:ulid}', [InvitationController::class, 'show'])->name('invitation.show');
    Route::post('/invitation/{user:ulid}', [InvitationController::class, 'store'])->name('invitation.store');
});

/*
|--------------------------------------------------------------------------
| Signed-in area
|--------------------------------------------------------------------------
*/

Route::middleware('auth')->group(function () {
    Route::get('/app', AppEntryController::class)->name('app');
    Route::get('/app/schools', SchoolPickerController::class)->name('schools.pick');
    Route::get('/account', [AccountController::class, 'edit'])->name('account');

    // A super admin stops viewing as someone (see Platform\ViewAsController::start).
    Route::post('/view-as/stop', [Platform\ViewAsController::class, 'stop'])->name('view-as.stop');

    // Everything inside a school. {school} is the school's slug; see EnsureSchoolContext.
    Route::prefix('app/{school}')
        ->middleware(['school', 'school.active', 'module'])
        ->name('school.')
        ->group(function () {
            Route::get('/', School\DashboardController::class)->name('dashboard');

            // Notice board, for everyone in the school
            Route::get('/notices', [School\AnnouncementController::class, 'index'])->name('announcements.index');
            Route::post('/notices', [School\AnnouncementController::class, 'store'])->name('announcements.store');
            Route::post('/notices/read', [School\AnnouncementController::class, 'markAllRead'])->name('announcements.read');
            Route::post('/notices/{announcement}/read', [School\AnnouncementController::class, 'markRead'])->name('announcements.mark-read');
            Route::get('/notices/{announcement}', [School\AnnouncementController::class, 'show'])->name('announcements.show');
            Route::delete('/notices/{announcement}', [School\AnnouncementController::class, 'destroy'])->name('announcements.destroy');
            Route::post('/broadcasts/{broadcast}/dismiss', School\BroadcastDismissalController::class)->name('broadcasts.dismiss');

            // Parent and student portal
            Route::get('/portal', [PortalController::class, 'index'])->name('portal');
            Route::get('/portal/children/{student}', [PortalController::class, 'child'])->name('portal.child');
            Route::post('/portal/invoices/{invoice}/pay', [Portal\FeeController::class, 'pay'])->name('portal.invoices.pay');
            Route::post('/portal/children/{student}/pay', [Portal\FeeController::class, 'payAll'])->name('portal.children.pay');
            Route::get('/portal/payments/callback', [Portal\FeeController::class, 'callback'])->name('portal.payments.callback');

            // Parents writing to the school, and the school's replies
            Route::prefix('/portal/messages')->name('portal.messages.')->group(function () {
                Route::get('/', [Portal\MessageController::class, 'index'])->name('index');
                Route::post('/', [Portal\MessageController::class, 'store'])->middleware('throttle:20,60')->name('store');
                Route::get('/{thread}', [Portal\MessageController::class, 'show'])->name('show');
                Route::get('/{thread}/feed', [Portal\MessageController::class, 'feed'])->name('feed');
                Route::post('/{thread}', [Portal\MessageController::class, 'reply'])->middleware('throttle:30,10')->name('reply');
            });

            // Classwork: assignments (scores.enter) and quizzes and CBT exams (cbt.manage)
            Route::middleware('can:classwork.access')->prefix('/classwork')->name('classwork.')->group(function () {
                Route::get('/', [School\ClassworkController::class, 'index'])->name('index');
                Route::middleware('can:cbt.manage')->group(function () {
                    Route::post('/quizzes', [School\ClassworkController::class, 'storeQuiz'])->name('quizzes.store');
                    Route::get('/quizzes/{quiz}', [School\ClassworkController::class, 'editQuiz'])->name('quizzes.edit');
                    Route::patch('/quizzes/{quiz}', [School\ClassworkController::class, 'updateQuiz'])->name('quizzes.update');
                    Route::put('/quizzes/{quiz}/questions', [School\ClassworkController::class, 'saveQuestions'])->name('quizzes.questions');
                    Route::post('/quizzes/{quiz}/publish', [School\ClassworkController::class, 'togglePublish'])->name('quizzes.publish');
                    Route::get('/quizzes/{quiz}/results', [School\ClassworkController::class, 'quizResults'])->name('quizzes.results');
                    Route::post('/quizzes/{quiz}/scorebook', [School\ClassworkController::class, 'sendToScorebook'])->middleware('can:scores.enter')->name('quizzes.scorebook');
                    Route::post('/quizzes/{quiz}/bank', [School\QuestionBankController::class, 'fromQuiz'])->name('quizzes.bank');
                });
                Route::middleware('can:scores.enter')->group(function () {
                    Route::post('/assignments', [School\ClassworkController::class, 'storeAssignment'])->name('assignments.store');
                    Route::get('/assignments/{assignment}', [School\ClassworkController::class, 'showAssignment'])->name('assignments.show');
                    Route::get('/submissions/{submission}', [School\ClassworkController::class, 'showSubmission'])->name('submissions.show');
                    Route::patch('/submissions/{submission}', [School\ClassworkController::class, 'markSubmission'])->name('submissions.mark');
                });
            });

            // Question bank: questions kept by subject, class and topic for quizzes and exams
            Route::middleware('can:cbt.manage')->prefix('/question-bank')->name('question-bank.')->group(function () {
                Route::get('/', [School\QuestionBankController::class, 'index'])->name('index');
                Route::get('/new', [School\QuestionBankController::class, 'create'])->name('create');
                Route::post('/', [School\QuestionBankController::class, 'store'])->name('store');
                Route::get('/search', [School\QuestionBankController::class, 'search'])->name('search');
                Route::get('/{item}/edit', [School\QuestionBankController::class, 'edit'])->name('edit');
                Route::put('/{item}', [School\QuestionBankController::class, 'update'])->name('update');
                Route::delete('/{item}', [School\QuestionBankController::class, 'destroy'])->name('destroy');
            });
            Route::get('/classwork/assignments/{assignment}/files/{index}', [School\ClassworkFileController::class, 'assignment'])->whereNumber('index')->name('classwork.assignments.file');
            Route::get('/classwork/submissions/{submission}/files/{index}', [School\ClassworkFileController::class, 'submission'])->whereNumber('index')->name('classwork.submissions.file');
            Route::get('/portal/classwork', [Portal\ClassworkController::class, 'index'])->name('portal.classwork');
            Route::get('/portal/assignments/{assignment}', [Portal\ClassworkController::class, 'assignment'])->name('portal.assignments.show');
            Route::post('/portal/assignments/{assignment}', [Portal\ClassworkController::class, 'submitAssignment'])->name('portal.assignments.submit');
            Route::get('/portal/quizzes/{quiz}', [Portal\ClassworkController::class, 'quiz'])->name('portal.quizzes.show');
            Route::post('/portal/quizzes/{quiz}/start', [Portal\ClassworkController::class, 'start'])->name('portal.quizzes.start');
            Route::put('/portal/quizzes/{quiz}/answers', [Portal\ClassworkController::class, 'answer'])->name('portal.quizzes.answer');
            Route::post('/portal/quizzes/{quiz}/submit', [Portal\ClassworkController::class, 'submit'])->name('portal.quizzes.submit');
            Route::get('/portal/special-exams/{paper}', [Portal\SpecialExamController::class, 'show'])->name('portal.special-exams.show');
            Route::post('/portal/special-exams/{paper}/start', [Portal\SpecialExamController::class, 'start'])->name('portal.special-exams.start');
            Route::put('/portal/special-exams/{paper}/answers', [Portal\SpecialExamController::class, 'answer'])->name('portal.special-exams.answer');
            Route::post('/portal/special-exams/{paper}/submit', [Portal\SpecialExamController::class, 'submit'])->name('portal.special-exams.submit');

            // Timetable
            Route::get('/timetable', [School\TimetableController::class, 'index'])->name('timetable.index');
            Route::get('/timetable/teachers/{staff}', [School\TimetableController::class, 'teacher'])->name('timetable.teacher');
            Route::get('/timetable/print/{kind}/{ulid}', [School\TimetableController::class, 'print'])->whereIn('kind', ['class', 'teacher'])->name('timetable.print');
            Route::middleware('can:timetable.manage')->group(function () {
                Route::get('/timetable/periods', [School\TimetableController::class, 'periods'])->name('timetable.periods');
                Route::post('/timetable/periods', [School\TimetableController::class, 'storePeriod'])->name('timetable.periods.store');
                Route::post('/timetable/periods/defaults', [School\TimetableController::class, 'defaultPeriods'])->name('timetable.periods.defaults');
                Route::patch('/timetable/periods/{period}', [School\TimetableController::class, 'updatePeriod'])->name('timetable.periods.update');
                Route::delete('/timetable/periods/{period}', [School\TimetableController::class, 'destroyPeriod'])->name('timetable.periods.destroy');
                Route::put('/timetable/{classArm}/slots', [School\TimetableController::class, 'saveSlot'])->name('timetable.slots');
                Route::post('/timetable/autofill-all', [School\TimetableController::class, 'autofillAll'])->name('timetable.autofill-all');
                Route::post('/timetable/rebuild-all', [School\TimetableController::class, 'rebuildAll'])->name('timetable.rebuild-all');
                Route::post('/timetable/{classArm}/autofill', [School\TimetableController::class, 'autofill'])->name('timetable.autofill');
                Route::post('/timetable/{classArm}/clear', [School\TimetableController::class, 'clear'])->name('timetable.clear');
            });

            // Lesson notes and schemes of work
            Route::middleware('can:lessons.access')->group(function () {
                Route::get('/lesson-notes', [School\LessonNoteController::class, 'index'])->name('lesson-notes.index');
                Route::post('/lesson-notes', [School\LessonNoteController::class, 'store'])->middleware('can:lessons.write')->name('lesson-notes.store');
                Route::get('/lesson-notes/{note}', [School\LessonNoteController::class, 'show'])->name('lesson-notes.show');
                Route::get('/lesson-notes/{note}/print', [School\LessonNoteController::class, 'print'])->name('lesson-notes.print');
                Route::get('/lesson-notes/{note}/edit', [School\LessonNoteController::class, 'edit'])->middleware('can:lessons.write')->name('lesson-notes.edit');
                Route::put('/lesson-notes/{note}', [School\LessonNoteController::class, 'update'])->middleware('can:lessons.write')->name('lesson-notes.update');
                Route::delete('/lesson-notes/{note}', [School\LessonNoteController::class, 'destroy'])->middleware('can:lessons.write')->name('lesson-notes.destroy');
                Route::post('/lesson-notes/{note}/review', [School\LessonNoteController::class, 'review'])->middleware('can:lessons.review')->name('lesson-notes.review');
                Route::get('/schemes', [School\SchemeController::class, 'index'])->name('schemes.index');
                Route::put('/schemes', [School\SchemeController::class, 'save'])->name('schemes.save');
            });

            // Exam timetable
            Route::get('/exams', [School\ExamTimetableController::class, 'index'])->name('exams.index');
            Route::get('/exams/print', [School\ExamTimetableController::class, 'print'])->name('exams.print');
            Route::middleware('can:timetable.manage')->group(function () {
                Route::post('/exams', [School\ExamTimetableController::class, 'store'])->name('exams.store');
                Route::post('/exams/generate', [School\ExamTimetableController::class, 'generate'])->name('exams.generate');
                Route::post('/exams/clear', [School\ExamTimetableController::class, 'clear'])->name('exams.clear');
                Route::patch('/exams/{examPaper}', [School\ExamTimetableController::class, 'update'])->name('exams.update');
                Route::delete('/exams/{examPaper}', [School\ExamTimetableController::class, 'destroy'])->name('exams.destroy');
            });

            // Attendance
            Route::middleware('can:attendance.view')->group(function () {
                Route::get('/attendance/staff', [School\StaffAttendanceController::class, 'register'])->name('attendance.staff');
                Route::put('/attendance/staff', [School\StaffAttendanceController::class, 'save'])->name('attendance.staff.save');
                Route::get('/attendance/reports', [School\AttendanceReportController::class, 'index'])->name('attendance.reports');
                Route::post('/attendance/mark-remaining', [School\AttendanceController::class, 'markRemaining'])->name('attendance.mark-remaining');
            });
            Route::middleware('can:attendance.take')->group(function () {
                Route::get('/attendance', [School\AttendanceController::class, 'index'])->name('attendance.index');
                Route::get('/attendance/{classArm}', [School\AttendanceController::class, 'register'])->name('attendance.register');
                Route::put('/attendance/{classArm}', [School\AttendanceController::class, 'save'])->name('attendance.save');
            });
            Route::post('/attendance/{classArm}/reopen', [School\AttendanceController::class, 'reopen'])->name('attendance.reopen');

            // Fees
            Route::middleware('can:fees.manage')->group(function () {
                Route::get('/fees/setup', [School\FeeSetupController::class, 'index'])->name('fees.setup');
                Route::post('/fees/items', [School\FeeSetupController::class, 'storeItem'])->name('fees.items.store');
                Route::post('/fees/items/defaults', [School\FeeSetupController::class, 'defaults'])->name('fees.items.defaults');
                Route::patch('/fees/items/{feeItem}', [School\FeeSetupController::class, 'updateItem'])->name('fees.items.update');
                Route::delete('/fees/items/{feeItem}', [School\FeeSetupController::class, 'destroyItem'])->name('fees.items.destroy');
                Route::post('/fees/items/{feeItem}/toggle', [School\FeeSetupController::class, 'toggleItem'])->name('fees.items.toggle');
                Route::put('/fees/schedule', [School\FeeSetupController::class, 'saveSchedule'])->name('fees.schedule.update');
                Route::post('/fees/schedule/copy', [School\FeeSetupController::class, 'copySchedule'])->name('fees.schedule.copy');
                Route::get('/concessions', [School\FeeConcessionController::class, 'index'])->name('concessions.index');
                Route::post('/concessions', [School\FeeConcessionController::class, 'store'])->name('concessions.store');
                Route::post('/concessions/{feeConcession}/end', [School\FeeConcessionController::class, 'end'])->name('concessions.end');
                Route::post('/invoices/generate', [School\InvoiceController::class, 'generate'])->name('invoices.generate');
                Route::patch('/invoices/{invoice}', [School\InvoiceController::class, 'update'])->name('invoices.update');
                Route::post('/invoices/{invoice}/lines', [School\InvoiceController::class, 'addLine'])->name('invoices.lines.store');
                Route::patch('/invoices/{invoice}/lines/{line}', [School\InvoiceController::class, 'updateLine'])->name('invoices.lines.update');
                Route::delete('/invoices/{invoice}/lines/{line}', [School\InvoiceController::class, 'destroyLine'])->name('invoices.lines.destroy');
                Route::post('/invoices/{invoice}/void', [School\InvoiceController::class, 'void'])->name('invoices.void');
            });
            Route::middleware('can:finance.view')->group(function () {
                Route::get('/invoices', [School\InvoiceController::class, 'index'])->name('invoices.index');
                Route::get('/invoices/{invoice}', [School\InvoiceController::class, 'show'])->name('invoices.show');
                Route::get('/payments', [School\PaymentController::class, 'index'])->name('payments.index');
                Route::get('/debtors', [School\DebtorController::class, 'index'])->name('debtors.index');
            });
            Route::middleware('can:fees.remind')->group(function () {
                Route::post('/fee-reminders', [School\FeeReminderController::class, 'bulk'])->middleware('throttle:6,1')->name('fee-reminders.bulk');
                Route::post('/fee-reminders/{student}', [School\FeeReminderController::class, 'store'])->name('fee-reminders.store');
            });
            Route::middleware('can:finance.view')->group(function () {
                Route::get('/expenses', [School\ExpenseController::class, 'index'])->name('expenses.index');
                Route::get('/expenses/{expense}/receipt', [School\ExpenseController::class, 'receipt'])->name('expenses.receipt');
                Route::get('/cashflow', [School\CashflowController::class, 'index'])->name('cashflow.index');
                Route::get('/cashflow/print', [School\CashflowController::class, 'print'])->name('cashflow.print');
            });
            Route::middleware('can:expenses.manage')->group(function () {
                Route::post('/expenses', [School\ExpenseController::class, 'store'])->name('expenses.store');
                Route::post('/expenses/{expense}/void', [School\ExpenseController::class, 'void'])->name('expenses.void');
            });
            Route::middleware('can:payroll.manage')->group(function () {
                Route::get('/payroll', [School\PayrollController::class, 'index'])->name('payroll.index');
                Route::post('/payroll', [School\PayrollController::class, 'store'])->name('payroll.store');
                Route::put('/payroll/settings', [School\PayrollController::class, 'updateSettings'])->name('payroll.settings');
                Route::get('/payroll/annual/{year}', [School\PayrollController::class, 'annualReturn'])->whereNumber('year')->name('payroll.annual');
                Route::get('/payroll/{payrollRun}', [School\PayrollController::class, 'show'])->name('payroll.show');
                Route::post('/payroll/{payrollRun}/paid', [School\PayrollController::class, 'markPaid'])->name('payroll.paid');
                Route::post('/payroll/{payrollRun}/void', [School\PayrollController::class, 'void'])->name('payroll.void');
                Route::post('/payroll/{payrollRun}/lines/{payrollLine}/paid', [School\PayrollController::class, 'markLinePaid'])->name('payroll.line-paid');
                Route::get('/payroll/{payrollRun}/sheet', [School\PayrollController::class, 'sheet'])->name('payroll.sheet');
                Route::get('/payroll/{payrollRun}/pdf', [School\PayrollController::class, 'payslipsPdf'])->name('payroll.pdf');
                Route::get('/payroll/{payrollRun}/bank-file', [School\PayrollController::class, 'bankFile'])->name('payroll.bank-file');
                Route::get('/payroll/{payrollRun}/schedules/{schedule}', [School\PayrollController::class, 'schedule'])->whereIn('schedule', ['paye', 'pension', 'nhf'])->name('payroll.schedule');
                Route::post('/payroll/{payrollRun}/remittances', [School\PayrollRemittanceController::class, 'store'])->name('payroll.remittances.store');
                Route::post('/payroll/{payrollRun}/remittances/practice', [School\PayrollRemittanceController::class, 'practice'])->name('payroll.remittances.practice');
                Route::post('/payroll/{payrollRun}/email', [School\PayrollController::class, 'email'])->middleware('throttle:6,1')->name('payroll.email');
                Route::get('/payroll/{payrollRun}/payslips/{payrollLine}', [School\PayrollController::class, 'payslip'])->name('payroll.payslip');
                Route::get('/payroll/{payrollRun}/payslips/{payrollLine}/pdf', [School\PayrollController::class, 'payslipPdf'])->name('payroll.payslip.pdf');
            });

            // A member of staff's own payslips (paid ones only)
            Route::prefix('/my/payslips')->name('my-payslips.')->group(function () {
                Route::get('/', [School\MyPayslipController::class, 'index'])->name('index');
                Route::get('/{payrollLine}', [School\MyPayslipController::class, 'show'])->name('show');
                Route::get('/{payrollLine}/pdf', [School\MyPayslipController::class, 'pdf'])->name('pdf');
            });

            Route::middleware('can:inventory.manage')->group(function () {
                Route::get('/inventory', [School\InventoryController::class, 'index'])->name('inventory.index');
                Route::post('/inventory', [School\InventoryController::class, 'store'])->name('inventory.store');
                Route::get('/inventory/{inventoryItem}', [School\InventoryController::class, 'show'])->name('inventory.show');
                Route::post('/inventory/{inventoryItem}/move', [School\InventoryController::class, 'move'])->name('inventory.move');
            });
            Route::middleware('can:payments.record')->group(function () {
                Route::post('/students/{student}/payments', [School\PaymentController::class, 'store'])->name('payments.store');
                Route::post('/payments/{payment}/reverse', [School\PaymentController::class, 'reverse'])->name('payments.reverse');
            });
            Route::get('/receipts/{payment}', [School\PaymentController::class, 'receipt'])->name('payments.receipt');
            Route::get('/invoices/{invoice}/print', [School\InvoiceController::class, 'print'])->name('invoices.print');

            // Academics
            Route::middleware('can:academics.manage')->group(function () {
                Route::get('/sessions', [School\SessionController::class, 'index'])->name('sessions.index');
                Route::post('/sessions', [School\SessionController::class, 'store'])->name('sessions.store');
                Route::post('/terms/{term}/current', [School\SessionController::class, 'makeCurrent'])->name('terms.current');
                Route::patch('/terms/{term}', [School\SessionController::class, 'update'])->name('terms.update');
                Route::post('/terms/{term}/status', [School\SessionController::class, 'toggleStatus'])->name('terms.status');

                Route::post('/classes', [School\ClassArmController::class, 'store'])->name('classes.store');
                Route::post('/classes/defaults', [School\ClassArmController::class, 'applyDefaults'])->name('classes.defaults');
                Route::patch('/classes/{classArm}', [School\ClassArmController::class, 'update'])->name('classes.update');
                Route::delete('/classes/{classArm}', [School\ClassArmController::class, 'destroy'])->name('classes.destroy');

                Route::get('/subjects', [School\SubjectController::class, 'index'])->name('subjects.index');
                Route::post('/subjects', [School\SubjectController::class, 'store'])->name('subjects.store');
                Route::patch('/subjects/{subject}', [School\SubjectController::class, 'update'])->name('subjects.update');
                Route::delete('/subjects/{subject}', [School\SubjectController::class, 'destroy'])->name('subjects.destroy');
                Route::put('/subjects/{subject}/classes', [School\SubjectController::class, 'syncClasses'])->name('subjects.classes');
                Route::post('/classes/{classArm}/subjects', [School\SubjectController::class, 'assign'])->name('class-subjects.store');
                Route::patch('/class-subjects/{classSubject}', [School\SubjectController::class, 'updateTeacher'])->name('class-subjects.update');
                Route::delete('/class-subjects/{classSubject}', [School\SubjectController::class, 'unassign'])->name('class-subjects.destroy');

                Route::get('/promotion', [School\PromotionController::class, 'index'])->name('promotion.index');
                Route::get('/promotion/{classArm}', [School\PromotionController::class, 'show'])->name('promotion.show');
                Route::post('/promotion/{classArm}', [School\PromotionController::class, 'store'])->name('promotion.store');
            });

            // Results
            Route::middleware('can:scores.enter')->group(function () {
                Route::get('/scores', [School\ScoreController::class, 'index'])->name('scores.index');
                Route::get('/scores/{classSubject}', [School\ScoreController::class, 'edit'])->name('scores.edit');
                Route::put('/scores/{classSubject}', [School\ScoreController::class, 'update'])->name('scores.update');
            });
            Route::middleware('can:results.view')->group(function () {
                Route::get('/results', [School\ResultController::class, 'index'])->name('results.index');
                Route::get('/results/{classArm}', [School\ResultController::class, 'show'])->name('results.show');
                Route::get('/results/{classArm}/remarks', [School\ReportRemarksController::class, 'edit'])->name('remarks.edit');
                Route::put('/results/{classArm}/remarks/{enrolment}', [School\ReportRemarksController::class, 'update'])->name('remarks.update');
                Route::post('/results/{classArm}/remarks/fill', [School\ReportRemarksController::class, 'autofill'])->name('remarks.autofill');
            });
            Route::post('/results/{classArm}/publish', [School\ResultController::class, 'togglePublication'])->middleware('can:results.publish')->name('results.publish');

            // Special exams: mocks and WAEC, NECO, JAMB, BECE and Common Entrance practice
            Route::middleware('can:academics.manage')->prefix('/special-exams')->name('special-exams.')->group(function () {
                Route::get('/', [School\SpecialExamController::class, 'index'])->name('index');
                Route::post('/', [School\SpecialExamController::class, 'store'])->name('store');
                Route::get('/{specialExam}', [School\SpecialExamController::class, 'show'])->name('show');
                Route::get('/{specialExam}/scores', [School\SpecialExamController::class, 'scores'])->name('scores');
                Route::put('/{specialExam}/scores', [School\SpecialExamController::class, 'saveScores'])->name('scores.update');
                Route::post('/{specialExam}/publish', [School\SpecialExamController::class, 'publish'])->name('publish');
                Route::get('/{specialExam}/print', [School\SpecialExamController::class, 'print'])->name('print');
                Route::get('/{specialExam}/slips', [School\SpecialExamController::class, 'slips'])->name('slips');
                Route::get('/{specialExam}/papers/{paper}', [School\SpecialExamPaperController::class, 'show'])->name('papers.show');
                Route::patch('/{specialExam}/papers/{paper}', [School\SpecialExamPaperController::class, 'update'])->name('papers.update');
                Route::put('/{specialExam}/papers/{paper}/questions', [School\SpecialExamPaperController::class, 'saveQuestions'])->name('papers.questions');
                Route::post('/{specialExam}/papers/{paper}/bank', [School\SpecialExamPaperController::class, 'toBank'])->middleware('can:cbt.manage')->name('papers.bank');
                Route::delete('/{specialExam}/papers/{paper}/attempts/{candidate}', [School\SpecialExamPaperController::class, 'resetAttempt'])->name('papers.reset');
                Route::delete('/{specialExam}', [School\SpecialExamController::class, 'destroy'])->name('destroy');
            });
            Route::get('/report-cards/{student}', [School\ResultController::class, 'report'])->name('results.report');

            Route::middleware('can:students.view')->group(function () {
                Route::get('/classes', [School\ClassArmController::class, 'index'])->name('classes.index');
                Route::get('/classes/{classArm}', [School\ClassArmController::class, 'show'])->name('classes.show');
            });

            // People
            Route::middleware('can:admissions.manage')->prefix('/admissions')->name('admissions.')->group(function () {
                Route::get('/', [School\AdmissionController::class, 'index'])->name('index');
                Route::post('/', [School\AdmissionController::class, 'store'])->name('store');
                Route::post('/bulk', [School\AdmissionController::class, 'bulk'])->name('bulk');
                Route::post('/form', [School\AdmissionController::class, 'toggleForm'])->name('form');
                Route::get('/letters', [School\AdmissionLetterController::class, 'batch'])->name('letters');

                // Entrance exams: on the computer through the exam room, or on paper with scores typed in.
                Route::get('/exams', [School\EntranceExamController::class, 'index'])->name('exams.index');
                Route::post('/exams', [School\EntranceExamController::class, 'store'])->name('exams.store');
                Route::get('/exams/{exam}', [School\EntranceExamController::class, 'show'])->name('exams.show');
                Route::patch('/exams/{exam}', [School\EntranceExamController::class, 'update'])->name('exams.update');
                Route::delete('/exams/{exam}', [School\EntranceExamController::class, 'destroy'])->name('exams.destroy');
                Route::put('/exams/{exam}/questions', [School\EntranceExamController::class, 'saveQuestions'])->name('exams.questions');
                Route::post('/exams/{exam}/status', [School\EntranceExamController::class, 'status'])->name('exams.status');
                Route::put('/exams/{exam}/scores', [School\EntranceExamController::class, 'scores'])->name('exams.scores');
                Route::post('/exams/{exam}/email', [School\EntranceExamController::class, 'emailCodes'])->name('exams.email');
                Route::get('/sittings/{sitting}', [School\EntranceExamSittingController::class, 'show'])->name('sittings.show');
                Route::post('/sittings/{sitting}/code', [School\EntranceExamSittingController::class, 'renewCode'])->name('sittings.code');
                Route::post('/sittings/{sitting}/email', [School\EntranceExamSittingController::class, 'email'])->name('sittings.email');
                Route::delete('/sittings/{sitting}', [School\EntranceExamSittingController::class, 'destroy'])->name('sittings.destroy');
                Route::post('/{applicant}/exams', [School\EntranceExamSittingController::class, 'store'])->name('sittings.store');

                Route::get('/{applicant}', [School\AdmissionController::class, 'show'])->name('show');
                Route::patch('/{applicant}', [School\AdmissionController::class, 'update'])->name('update');
                Route::post('/{applicant}/enrol', [School\AdmissionController::class, 'enrol'])->name('enrol');
                Route::get('/{applicant}/letter', [School\AdmissionLetterController::class, 'show'])->name('letter');
                Route::post('/{applicant}/letter/email', [School\AdmissionLetterController::class, 'email'])->name('letter.email');
            });
            Route::middleware('can:students.manage')->prefix('/students/import')->name('students.import.')->group(function () {
                Route::get('/', [School\StudentImportController::class, 'create'])->name('create');
                Route::get('/template', [School\StudentImportController::class, 'template'])->name('template');
                Route::post('/', [School\StudentImportController::class, 'store'])->name('store');
                Route::get('/{import}', [School\StudentImportController::class, 'show'])->name('show');
                Route::post('/{import}/start', [School\StudentImportController::class, 'start'])->name('start');
                Route::get('/{import}/status', [School\StudentImportController::class, 'status'])->name('status');
                Route::get('/{import}/logins', [School\StudentImportController::class, 'credentials'])->name('credentials');
                Route::delete('/{import}', [School\StudentImportController::class, 'destroy'])->name('destroy');
            });
            Route::get('/students', [School\StudentController::class, 'index'])->name('students.index');
            Route::get('/students/create', [School\StudentController::class, 'create'])->name('students.create');
            Route::post('/students', [School\StudentController::class, 'store'])->name('students.store');
            Route::get('/students/{student}', [School\StudentController::class, 'show'])->name('students.show');
            Route::get('/students/{student}/edit', [School\StudentController::class, 'edit'])->name('students.edit');
            Route::put('/students/{student}', [School\StudentController::class, 'update'])->name('students.update');
            Route::post('/students/{student}/password', [School\StudentController::class, 'resetPassword'])->name('students.password');
            Route::get('/students/{student}/transcript', [School\StudentRecordController::class, 'transcript'])->name('students.transcript');
            Route::post('/students/{student}/certificates', [School\StudentRecordController::class, 'storeCertificate'])->middleware('can:students.manage')->name('students.certificates.store');
            Route::get('/certificates/{certificate}', [School\StudentRecordController::class, 'showCertificate'])->name('certificates.show');
            Route::post('/students/{student}/photo', [School\PhotoController::class, 'updateStudent'])->name('students.photo');
            Route::get('/photos/students/{student}', [School\PhotoController::class, 'student'])->name('photos.student');
            Route::get('/photos/staff/{staff}', [School\PhotoController::class, 'staff'])->name('photos.staff');
            Route::post('/staff/{staff}/photo', [School\PhotoController::class, 'updateStaff'])->middleware('can:staff.manage')->name('staff.photo');

            // ID cards
            Route::get('/id-cards', [School\IdCardController::class, 'index'])->name('id-cards.index');
            Route::get('/id-cards/students', [School\IdCardController::class, 'students'])->middleware('can:students.manage')->name('id-cards.students');
            Route::get('/id-cards/staff', [School\IdCardController::class, 'staff'])->middleware('can:staff.manage')->name('id-cards.staff');

            Route::middleware('can:staff.view')->group(function () {
                Route::get('/staff', [School\StaffController::class, 'index'])->name('staff.index');
                Route::get('/staff/create', [School\StaffController::class, 'create'])->middleware('can:staff.manage')->name('staff.create');
                Route::post('/staff', [School\StaffController::class, 'store'])->middleware('can:staff.manage')->name('staff.store');
                Route::get('/staff/{staff}', [School\StaffController::class, 'show'])->name('staff.show');
                Route::get('/staff/{staff}/edit', [School\StaffController::class, 'edit'])->middleware('can:staff.manage')->name('staff.edit');
                Route::put('/staff/{staff}', [School\StaffController::class, 'update'])->middleware('can:staff.manage')->name('staff.update');
            });

            // Staff chat (school.chat* is also the module switch and stays closed while viewing as someone)
            Route::middleware('can:chat.use')->prefix('/chat')->name('chat.')->group(function () {
                Route::get('/', [School\ChatController::class, 'index'])->name('index');
                Route::get('/search', [School\ChatController::class, 'search'])->name('search');
                Route::post('/channels', [School\ChatController::class, 'storeChannel'])->name('channels.store');
                Route::post('/direct', [School\ChatController::class, 'direct'])->name('direct');
                Route::get('/files/{attachment}', [School\ChatController::class, 'file'])->name('files');
                Route::patch('/messages/{message}', [School\ChatController::class, 'update'])->name('messages.update');
                Route::delete('/messages/{message}', [School\ChatController::class, 'destroy'])->name('messages.destroy');
                Route::post('/messages/{message}/reactions', [School\ChatController::class, 'react'])->name('messages.react');
                Route::get('/messages/{message}/thread', [School\ChatController::class, 'thread'])->name('messages.thread');
                Route::get('/{conversation}', [School\ChatController::class, 'show'])->name('show');
                Route::get('/{conversation}/messages', [School\ChatController::class, 'messages'])->name('messages');
                Route::post('/{conversation}/messages', [School\ChatController::class, 'store'])->middleware('throttle:60,1')->name('messages.store');
                Route::post('/{conversation}/read', [School\ChatController::class, 'read'])->name('read');
                Route::post('/{conversation}/join', [School\ChatController::class, 'join'])->name('join');
                Route::post('/{conversation}/leave', [School\ChatController::class, 'leave'])->name('leave');
            });

            // Parent messages, staff side
            Route::middleware('can:inbox.access')->prefix('/inbox')->name('inbox.')->group(function () {
                Route::get('/', [School\InboxController::class, 'index'])->name('index');
                Route::get('/{thread}', [School\InboxController::class, 'show'])->name('show');
                Route::get('/{thread}/feed', [School\InboxController::class, 'feed'])->name('feed');
                Route::post('/{thread}/reply', [School\InboxController::class, 'reply'])->name('reply');
                Route::post('/{thread}/close', [School\InboxController::class, 'close'])->name('close');
            });

            // Behaviour: merits and incidents
            Route::middleware('can:result-pins.manage')->group(function () {
                Route::get('/result-pins', [School\ResultPinController::class, 'index'])->name('result-pins.index');
                Route::post('/result-pins', [School\ResultPinController::class, 'store'])->middleware('throttle:10,1')->name('result-pins.store');
                Route::get('/result-pins/print', [School\ResultPinController::class, 'print'])->name('result-pins.print');
                Route::post('/result-pins/{resultPin}/void', [School\ResultPinController::class, 'void'])->name('result-pins.void');
            });
            Route::middleware('can:exeat.manage')->group(function () {
                Route::get('/exeats', [School\ExeatController::class, 'index'])->name('exeats.index');
                Route::post('/exeats', [School\ExeatController::class, 'store'])->name('exeats.store');
                Route::get('/exeats/{exeat}/pass', [School\ExeatController::class, 'pass'])->name('exeats.pass');
                Route::post('/exeats/{exeat}/depart', [School\ExeatController::class, 'depart'])->name('exeats.depart');
                Route::post('/exeats/{exeat}/return', [School\ExeatController::class, 'return'])->name('exeats.return');
                Route::post('/exeats/{exeat}/cancel', [School\ExeatController::class, 'cancel'])->name('exeats.cancel');
            });
            Route::middleware('can:sickbay.manage')->group(function () {
                Route::get('/sickbay', [School\SickbayController::class, 'index'])->name('sickbay.index');
                Route::post('/sickbay', [School\SickbayController::class, 'store'])->name('sickbay.store');
            });
            Route::middleware('can:behaviour.record')->group(function () {
                Route::get('/behaviour', [School\BehaviourController::class, 'index'])->name('behaviour.index');
                Route::post('/behaviour', [School\BehaviourController::class, 'store'])->name('behaviour.store');
                Route::delete('/behaviour/{record}', [School\BehaviourController::class, 'destroy'])->name('behaviour.destroy');
            });

            // Library
            Route::middleware('can:library.manage')->prefix('/library')->name('library.')->group(function () {
                Route::get('/', [School\LibraryController::class, 'index'])->name('index');
                Route::post('/books', [School\LibraryController::class, 'storeBook'])->name('books.store');
                Route::patch('/books/{book}', [School\LibraryController::class, 'updateBook'])->name('books.update');
                Route::delete('/books/{book}', [School\LibraryController::class, 'destroyBook'])->name('books.destroy');
                Route::post('/loans', [School\LibraryController::class, 'lend'])->name('lend');
                Route::post('/loans/{loan}/return', [School\LibraryController::class, 'return'])->name('loans.return');
                Route::post('/loans/{loan}/renew', [School\LibraryController::class, 'renew'])->name('loans.renew');
                Route::post('/loans/{loan}/lost', [School\LibraryController::class, 'lost'])->name('loans.lost');
                Route::post('/remind', [School\LibraryController::class, 'remind'])->middleware('throttle:6,1')->name('remind');
            });

            // Hostels
            Route::middleware('can:hostel.manage')->prefix('/hostels')->name('hostels.')->group(function () {
                Route::get('/', [School\HostelController::class, 'index'])->name('index');
                Route::post('/', [School\HostelController::class, 'store'])->name('store');
                Route::get('/{hostel}', [School\HostelController::class, 'show'])->name('show');
                Route::get('/{hostel}/print', [School\HostelController::class, 'print'])->name('print');
                Route::patch('/{hostel}', [School\HostelController::class, 'update'])->name('update');
                Route::delete('/{hostel}', [School\HostelController::class, 'destroy'])->name('destroy');
                Route::post('/{hostel}/bill', [School\HostelController::class, 'bill'])->name('bill');
                Route::post('/{hostel}/rooms', [School\HostelController::class, 'addRoom'])->name('rooms.store');
                Route::patch('/{hostel}/rooms/{room}', [School\HostelController::class, 'updateRoom'])->name('rooms.update');
                Route::delete('/{hostel}/rooms/{room}', [School\HostelController::class, 'destroyRoom'])->name('rooms.destroy');
                Route::post('/{hostel}/allocations', [School\HostelController::class, 'allocate'])->name('allocate');
                Route::post('/{hostel}/allocations/{allocation}/vacate', [School\HostelController::class, 'vacate'])->name('vacate');
            });

            // School bus
            Route::middleware('can:transport.manage')->prefix('/transport')->name('transport.')->group(function () {
                Route::get('/', [School\TransportController::class, 'index'])->name('index');
                Route::post('/', [School\TransportController::class, 'store'])->name('store');
                Route::get('/{route}', [School\TransportController::class, 'show'])->name('show');
                Route::patch('/{route}', [School\TransportController::class, 'update'])->name('update');
                Route::delete('/{route}', [School\TransportController::class, 'destroy'])->name('destroy');
                Route::patch('/{route}/riders/{rider}', [School\TransportController::class, 'updateRider'])->name('riders.update');
                Route::get('/{route}/print', [School\TransportController::class, 'print'])->name('print');
                Route::post('/{route}/bill', [School\TransportController::class, 'bill'])->name('bill');
                Route::post('/{route}/riders', [School\TransportController::class, 'addRider'])->name('riders.store');
                Route::delete('/{route}/riders/{rider}', [School\TransportController::class, 'removeRider'])->name('riders.destroy');
            });

            // System
            Route::post('/onboarding/complete', [School\OnboardingController::class, 'complete'])->name('onboarding.complete');

            Route::middleware('can:school.manage')->group(function () {
                Route::post('/settings/subscription/checkout', [School\SubscriptionPaymentController::class, 'checkout'])->name('settings.subscription.checkout');
                Route::post('/settings/subscription/addons', [School\SubscriptionPaymentController::class, 'addons'])->name('settings.subscription.addons');
                Route::post('/settings/subscription/addons/{module}/renew', [School\SubscriptionPaymentController::class, 'renew'])->name('settings.subscription.renew');
                Route::post('/settings/invoices/{invoice}/pay', [School\SubscriptionPaymentController::class, 'pay'])->name('settings.subscription.pay');
                Route::get('/settings/invoices/{invoice}', [School\SubscriptionPaymentController::class, 'print'])->name('settings.subscription.invoice');
                Route::get('/settings/subscription/callback', [School\SubscriptionPaymentController::class, 'callback'])->name('settings.subscription.callback');
                Route::get('/school-information', [School\SchoolProfileController::class, 'edit'])->name('profile.edit');
                Route::put('/school-information', [School\SchoolProfileController::class, 'update'])->name('profile.update');
                Route::get('/web-page', [School\WebPageController::class, 'edit'])->name('web-page.edit');
                Route::put('/web-page', [School\WebPageController::class, 'update'])->name('web-page.update');
                Route::get('/settings', [School\SettingsController::class, 'edit'])->name('settings.edit');
                Route::put('/settings', [School\SettingsController::class, 'update'])->name('settings.update');
            });

            // Reports: each one checks its own permission (see ReportCatalogue).
            Route::middleware('can:view-reports')->group(function () {
                Route::get('/reports', [School\ReportController::class, 'index'])->name('reports.index');
                Route::get('/reports/{report}', [School\ReportController::class, 'show'])->whereIn('report', ReportCatalogue::keys())->name('reports.show');
                Route::get('/reports/{report}/print', [School\ReportController::class, 'print'])->whereIn('report', ReportCatalogue::keys())->name('reports.print');
            });

            Route::middleware('can:users.manage')->group(function () {
                Route::get('/users', [School\MemberController::class, 'index'])->name('members.index');
                Route::get('/users/vice-principal', [School\VicePrincipalRightsController::class, 'edit'])->name('members.vice-principal.edit');
                Route::put('/users/vice-principal', [School\VicePrincipalRightsController::class, 'update'])->name('members.vice-principal.update');
                Route::post('/users/vice-principal/reset', [School\VicePrincipalRightsController::class, 'reset'])->name('members.vice-principal.reset');
                Route::post('/users/{user:ulid}/role', [School\MemberController::class, 'updateRole'])->name('members.role');
                Route::post('/users/{user:ulid}/toggle', [School\MemberController::class, 'toggle'])->name('members.toggle');
                Route::post('/users/{user:ulid}/invite', [School\MemberController::class, 'invite'])->name('members.invite');
            });

            Route::get('/activity', [School\ActivityController::class, 'index'])->middleware('can:activity.view')->name('activity.index');
        });

    Route::prefix('platform')
        ->middleware('platform.admin')
        ->name('platform.')
        ->group(function () {
            Route::get('/', Platform\DashboardController::class)->name('dashboard');
            Route::get('/schools', [Platform\SchoolController::class, 'index'])->name('schools.index');
            Route::get('/schools/create', [Platform\SchoolController::class, 'create'])->name('schools.create');
            Route::post('/schools', [Platform\SchoolController::class, 'store'])->name('schools.store');
            Route::get('/schools/{school:slug}', [Platform\SchoolController::class, 'show'])->name('schools.show');
            Route::put('/schools/{school:slug}', [Platform\SchoolController::class, 'update'])->name('schools.update');
            Route::patch('/schools/{school:slug}/status', Platform\SchoolStatusController::class)->name('schools.status');
            Route::post('/schools/{school:slug}/trial', [Platform\SchoolController::class, 'extendTrial'])->name('schools.trial');
            Route::post('/schools/{school:slug}/members/{user:ulid}/sign-in-link', [Platform\SchoolMemberController::class, 'signInLink'])->middleware('throttle:10,1')->name('schools.members.sign-in-link');
            Route::post('/schools/{school:slug}/view-as/{user:ulid}', [Platform\ViewAsController::class, 'start'])->name('view-as.start');
            Route::get('/leads', [Platform\DemoRequestController::class, 'index'])->name('leads.index');
            Route::patch('/leads/{demoRequest}', [Platform\DemoRequestController::class, 'update'])->name('leads.update');

            // Support tools: anyone on the platform, and the super admin team.
            Route::get('/users', [Platform\UserController::class, 'index'])->name('users.index');
            Route::post('/users/admins', [Platform\UserController::class, 'storeAdmin'])->name('users.admins.store');
            Route::get('/users/{user:ulid}', [Platform\UserController::class, 'show'])->name('users.show');
            Route::post('/users/{user:ulid}/password-reset', [Platform\UserController::class, 'sendPasswordReset'])->middleware('throttle:10,1')->name('users.password-reset');
            Route::delete('/users/{user:ulid}/two-factor', [Platform\UserController::class, 'disableTwoFactor'])->name('users.two-factor');
            Route::delete('/users/{user:ulid}/admin', [Platform\UserController::class, 'removeAdmin'])->name('users.admins.destroy');

            // Billing, plans and modules.
            Route::get('/billing', [Platform\BillingController::class, 'index'])->name('billing.index');
            Route::put('/billing/plans/{plan}', [Platform\BillingController::class, 'updatePlanDefinition'])->name('billing.plans.update');
            Route::put('/schools/{school:slug}/plan', [Platform\BillingController::class, 'updatePlan'])->name('schools.plan');
            Route::put('/schools/{school:slug}/vice-principal', [Platform\BillingController::class, 'updateVicePrincipal'])->name('schools.vice-principal');
            Route::put('/schools/{school:slug}/modules', [Platform\BillingController::class, 'updateModules'])->name('schools.modules');
            Route::put('/schools/{school:slug}/addons/{module}', [Platform\BillingController::class, 'updateAddon'])->name('schools.addons');
            Route::get('/modules', [Platform\ModuleController::class, 'index'])->name('modules.index');
            Route::put('/modules/addons', [Platform\ModuleController::class, 'updateAddons'])->name('modules.addons');
            Route::post('/modules/{module}/switch', [Platform\ModuleController::class, 'switchEverywhere'])->name('modules.switch');
            Route::post('/schools/{school:slug}/invoices', [Platform\BillingController::class, 'storeInvoice'])->name('schools.invoices.store');
            Route::post('/school-invoices/{invoice}/send', [Platform\BillingController::class, 'send'])->name('school-invoices.send');
            Route::post('/school-invoices/{invoice}/paid', [Platform\BillingController::class, 'markPaid'])->name('school-invoices.paid');
            Route::post('/school-invoices/{invoice}/void', [Platform\BillingController::class, 'void'])->name('school-invoices.void');
            Route::get('/school-invoices/{invoice}/print', [Platform\BillingController::class, 'print'])->name('school-invoices.print');

            // Notices from Ta'aleem to schools.
            Route::get('/broadcasts', [Platform\BroadcastController::class, 'index'])->name('broadcasts.index');
            Route::post('/broadcasts', [Platform\BroadcastController::class, 'store'])->name('broadcasts.store');
            Route::post('/broadcasts/{broadcast}/end', [Platform\BroadcastController::class, 'end'])->name('broadcasts.end');

            // Health, failed jobs and the super admin audit log.
            Route::get('/health', [Platform\HealthController::class, 'index'])->name('health');
            Route::post('/health/failed-jobs/retry', [Platform\HealthController::class, 'retry'])->name('health.retry');
            Route::delete('/health/failed-jobs', [Platform\HealthController::class, 'forget'])->name('health.forget');
            Route::get('/audit', [Platform\HealthController::class, 'audit'])->name('audit');

            // Paystack keys and the central SMTP account for every school.
            Route::get('/settings', [Platform\SettingsController::class, 'edit'])->name('settings.edit');
            Route::put('/settings/paystack', [Platform\SettingsController::class, 'updatePaystack'])->name('settings.paystack');
            Route::post('/settings/paystack/check', [Platform\SettingsController::class, 'testPaystack'])->middleware('throttle:10,1')->name('settings.paystack.check');
            Route::put('/settings/mail', [Platform\SettingsController::class, 'updateMail'])->name('settings.mail');
            Route::post('/settings/mail/test', [Platform\SettingsController::class, 'testMail'])->middleware('throttle:6,1')->name('settings.mail.test');
            Route::put('/settings/sms', [Platform\SettingsController::class, 'updateSms'])->name('settings.sms');
            Route::post('/settings/sms/test', [Platform\SettingsController::class, 'testSms'])->middleware('throttle:6,1')->name('settings.sms.test');
            Route::put('/settings/company', [Platform\SettingsController::class, 'updateCompany'])->name('settings.company');
        });
});
