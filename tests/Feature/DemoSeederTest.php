<?php

use App\Enums\StockMovementType;
use App\Models\Assignment;
use App\Models\ChatConversation;
use App\Models\ClassArm;
use App\Models\EntranceExam;
use App\Models\EntranceExamSitting;
use App\Models\FeeConcession;
use App\Models\InboxThread;
use App\Models\InvoiceLine;
use App\Models\QuizAttempt;
use App\Models\School;
use App\Models\SpecialExam;
use App\Models\StockMovement;
use App\Models\Student;
use App\Models\TimetableEntry;
use App\Models\User;
use App\Support\Reports\ReportCatalogue;
use App\Support\Timetable\Timetable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Storage;

it('seeds the demo schools with working logins', function () {
    Storage::fake('local');
    Storage::fake('public');
    $this->seed(DatabaseSeeder::class);

    $greenfield = School::query()->where('slug', 'greenfield')->sole();

    expect(School::query()->count())->toBe(3)
        ->and(inSchool($greenfield, fn () => Student::query()->count()))->toBeGreaterThan(250)
        ->and(inSchool($greenfield, fn () => Assignment::query()->count()))->toBeGreaterThan(50)
        ->and(inSchool($greenfield, fn () => QuizAttempt::query()->count()))->toBeGreaterThan(500)
        ->and(inSchool($greenfield, fn () => TimetableEntry::query()->count()))->toBeGreaterThan(500)
        ->and(inSchool($greenfield, fn () => StockMovement::query()->where('type', StockMovementType::Sale)->count()))->toBeGreaterThan(20)
        ->and(inSchool($greenfield, fn () => ClassArm::query()->whereNull('capacity')->count()))->toBe(0)
        ->and(inSchool($greenfield, fn () => FeeConcession::query()->where('kind', 'scholarship')->count()))->toBe(2)
        ->and(inSchool($greenfield, fn () => InvoiceLine::query()->whereNotNull('fee_concession_id')->where('amount', '<', 0)->count()))->toBeGreaterThan(5)
        ->and(inSchool($greenfield, fn () => InboxThread::query()->count()))->toBe(6)
        ->and(inSchool($greenfield, fn () => InboxThread::query()->where('last_from_school', false)->count()))->toBe(3)
        ->and($greenfield->logo_path)->not->toBeNull();

    expect(inSchool($greenfield, fn () => Timetable::schoolClashes()))->toBeEmpty();
    Storage::disk('public')->assertExists($greenfield->logo_path);

    foreach (['admin@taaleem.test', 'proprietor@greenfield.test', 'teacher@greenfield.test', 'sani@teachers.test'] as $email) {
        $this->post(route('login.store'), ['login' => $email, 'password' => 'password'])->assertRedirect('/app');
        $this->assertAuthenticatedAs(User::query()->where('email', $email)->sole());
        $this->post(route('logout'));
    }

    $aisha = inSchool($greenfield, fn () => Student::query()->where('first_name', 'Aisha')->where('last_name', 'Bello')->sole());

    $this->post(route('login.store'), ['school_code' => 'GFA', 'login' => $aisha->admission_no, 'password' => 'password'])->assertRedirect('/app');
    $this->post(route('logout'));

    $this->post(route('login.store'), ['login' => '0802 123 4567', 'password' => 'password'])->assertRedirect('/app');
    $this->get('/app')->assertRedirect(route('schools.pick'));
    $this->post(route('logout'));

    // Every report runs on a full school's worth of data.
    $proprietor = User::query()->where('email', 'proprietor@greenfield.test')->sole();

    foreach (ReportCatalogue::keys() as $report) {
        $this->actingAs($proprietor)->get(route('school.reports.show', [$greenfield, $report]))->assertOk();
    }

    // And so do the mock and practice exams.
    $exams = inSchool($greenfield, fn () => SpecialExam::query()->get());
    expect($exams)->toHaveCount(5);

    foreach ($exams as $exam) {
        $this->actingAs($proprietor)->get(route('school.special-exams.show', [$greenfield, $exam]))->assertOk();
    }

    // The entrance exams: marked candidates, and codes waiting for the next sitting.
    $entranceExams = inSchool($greenfield, fn () => EntranceExam::query()->get());
    expect($entranceExams)->toHaveCount(2)
        ->and(inSchool($greenfield, fn () => EntranceExamSitting::query()->whereNotNull('score')->count()))->toBeGreaterThan(3)
        ->and(inSchool($greenfield, fn () => EntranceExamSitting::query()->whereNull('started_at')->whereNull('score')->count()))->toBeGreaterThan(3);

    $this->actingAs($proprietor)->get(route('school.admissions.exams.index', $greenfield))->assertOk();

    foreach ($entranceExams as $exam) {
        $this->actingAs($proprietor)->get(route('school.admissions.exams.show', [$greenfield, $exam]))->assertOk();
    }

    $marked = inSchool($greenfield, fn () => EntranceExamSitting::query()->whereNotNull('started_at')->with('applicant')->first());
    $this->actingAs($proprietor)->get(route('school.admissions.sittings.show', [$greenfield, $marked]))->assertOk();
    $this->actingAs($proprietor)->get(route('school.admissions.show', [$greenfield, $marked->applicant]))->assertOk();

    // School life, teaching extras and chat open on real-sized data.
    foreach (['school.question-bank.index', 'school.lesson-notes.index', 'school.schemes.index', 'school.behaviour.index', 'school.library.index', 'school.hostels.index', 'school.transport.index', 'school.admissions.letters', 'school.settings.edit'] as $page) {
        $this->actingAs($proprietor)->get(route($page, $greenfield))->assertOk();
    }

    $this->actingAs($proprietor)->get(route('school.chat.index', $greenfield))->assertRedirect();
    $general = inSchool($greenfield, fn () => ChatConversation::query()->where('is_default', true)->sole());
    $this->actingAs($proprietor)->get(route('school.chat.show', [$greenfield, $general]))->assertOk()->assertSee('#general');

    $aisha = inSchool($greenfield, fn () => Student::query()->where('first_name', 'Aisha')->where('last_name', 'Bello')->sole());
    $this->actingAs($proprietor)->get(route('school.students.show', [$greenfield, $aisha]))->assertOk();
    $this->actingAs($proprietor)->get(route('school.students.transcript', [$greenfield, $aisha]))->assertOk()->assertSee('Academic transcript');
    $this->actingAs($aisha->user)->get(route('school.portal.classwork', $greenfield))->assertOk()->assertSee('Exam papers on the computer');
})->group('slow');
