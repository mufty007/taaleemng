<?php

use App\Actions\Admissions\AssignEntranceExam;
use App\Actions\Admissions\SubmitApplication;
use App\Enums\ApplicantStatus;
use App\Enums\EntranceExamMode;
use App\Enums\EntranceExamStatus;
use App\Enums\QuestionType;
use App\Models\Applicant;
use App\Models\ClassLevel;
use App\Models\EntranceExam;
use App\Models\EntranceExamSitting;
use App\Notifications\EntranceExamInvitation;
use App\Support\Admissions\ExamCode;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Js;

beforeEach(function () {
    $this->school = schoolWithStructure(['slug' => 'greenfield', 'short_code' => 'GFA', 'name' => 'Greenfield Academy']);
    $this->admin = memberOf($this->school);
    $this->jss1 = inSchool($this->school, fn () => ClassLevel::query()->where('name', 'JSS 1')->sole());

    $this->applicant = fn (array $overrides = [], ApplicantStatus $status = ApplicantStatus::Submitted) => inSchool($this->school, function () use ($overrides, $status) {
        $applicant = app(SubmitApplication::class)->handle([
            'class_level_id' => $this->jss1->id,
            'first_name' => 'Zainab',
            'last_name' => 'Yusuf',
            'gender' => 'female',
            'guardian_title' => 'Mrs',
            'guardian_first_name' => 'Halima',
            'guardian_last_name' => 'Yusuf',
            'guardian_relationship' => 'mother',
            'guardian_phone' => '0805 555 1212',
            'guardian_email' => 'halima@example.test',
            ...$overrides,
        ], 'online');
        $applicant->update(['status' => $status]);

        return $applicant;
    });

    // Three questions, 5 marks: Abuja (2), true/false (1), maths choice (2).
    $this->exam = fn (array $attributes = []) => inSchool($this->school, function () use ($attributes) {
        $exam = EntranceExam::factory()->create(['title' => 'JSS 1 Common Entrance', 'pass_mark' => 50, ...$attributes]);
        $exam->questions()->createMany([
            ['type' => QuestionType::ShortAnswer, 'prompt' => 'Capital of Nigeria?', 'answer' => ['Abuja'], 'marks' => 2, 'position' => 1],
            ['type' => QuestionType::TrueFalse, 'prompt' => 'The Niger is a river.', 'options' => [['key' => 'true', 'text' => 'True'], ['key' => 'false', 'text' => 'False']], 'answer' => ['true'], 'marks' => 1, 'position' => 2],
            ['type' => QuestionType::SingleChoice, 'prompt' => '7 × 8 = ?', 'options' => [['key' => 'A', 'text' => '54'], ['key' => 'B', 'text' => '56']], 'answer' => ['B'], 'marks' => 2, 'position' => 3],
        ]);

        return $exam;
    });

    // Book an applicant and return the plain code with the sitting.
    $this->book = fn (EntranceExam $exam, Applicant $applicant) => inSchool($this->school, function () use ($exam, $applicant) {
        $sitting = app(AssignEntranceExam::class)->handle($exam, $applicant);

        return [$sitting, $sitting->code];
    });
});

it('creates an exam on the computer as a draft, and a paper exam ready for scores', function () {
    $this->actingAs($this->admin)
        ->post(route('school.admissions.exams.store', $this->school), ['title' => 'JSS 1 Common Entrance', 'mode' => 'online', 'duration_minutes' => 45, 'pass_mark' => 50])
        ->assertRedirect();
    $this->actingAs($this->admin)
        ->post(route('school.admissions.exams.store', $this->school), ['title' => 'Primary 1 interview', 'mode' => 'paper', 'paper_marks' => 40, 'duration_minutes' => 30])
        ->assertRedirect();

    inSchool($this->school, function () {
        [$online, $paper] = EntranceExam::query()->orderBy('id')->get()->all();

        expect($online)->mode->toBe(EntranceExamMode::Online)->status->toBe(EntranceExamStatus::Draft)->duration_minutes->toBe(45)
            ->and($paper)->mode->toBe(EntranceExamMode::Paper)->status->toBe(EntranceExamStatus::Open)->paper_marks->toBe(40)->duration_minutes->toBeNull()
            ->and($paper->totalMarks())->toBe(40);
    });

    $this->actingAs($this->admin)->get(route('school.admissions.exams.index', $this->school))
        ->assertOk()
        ->assertSee('JSS 1 Common Entrance')
        ->assertSee('Primary 1 interview');
});

it('saves the questions from the builder, and won’t open an exam without any', function () {
    $exam = inSchool($this->school, fn () => EntranceExam::factory()->draft()->create());

    $this->actingAs($this->admin)->post(route('school.admissions.exams.status', [$this->school, $exam]), ['status' => 'open'])
        ->assertSessionHas('status', 'Add at least one question before opening the exam.');

    $this->actingAs($this->admin)->putJson(route('school.admissions.exams.questions', [$this->school, $exam]), ['questions' => [
        ['type' => 'single', 'prompt' => '2 + 2?', 'options' => [['key' => 'A', 'text' => '4'], ['key' => 'B', 'text' => '5']], 'answer' => ['A'], 'marks' => 2],
        ['type' => 'short', 'prompt' => 'Capital of Nigeria?', 'answer' => ['Abuja', 'FCT'], 'marks' => 1],
    ]])->assertOk()->assertJson(['saved' => 2, 'total_marks' => 3]);

    $this->actingAs($this->admin)->putJson(route('school.admissions.exams.questions', [$this->school, $exam]), ['questions' => [
        ['type' => 'single', 'prompt' => 'Broken', 'options' => [['key' => 'A', 'text' => 'Only one']], 'answer' => ['A'], 'marks' => 1],
    ]])->assertUnprocessable();

    $this->actingAs($this->admin)->post(route('school.admissions.exams.status', [$this->school, $exam]), ['status' => 'open']);

    expect($exam->fresh())->status->toBe(EntranceExamStatus::Open)->totalMarks()->toBe(3);
});

it('books an applicant from their application and gives a code to send', function () {
    $exam = ($this->exam)();
    $applicant = ($this->applicant)();

    $this->actingAs($this->admin)
        ->post(route('school.admissions.sittings.store', [$this->school, $applicant]), ['entrance_exam_id' => $exam->id, 'exam_at' => now()->addDays(3)->setTime(9, 0)->toDateTimeString()])
        ->assertRedirect(route('school.admissions.show', [$this->school, $applicant]));

    $sitting = inSchool($this->school, fn () => EntranceExamSitting::query()->sole());

    expect($applicant->fresh())->status->toBe(ApplicantStatus::ExamScheduled)->exam_at->format('H:i')->toBe('09:00')
        ->and($sitting->code)->toMatch('/^[A-HJ-NP-Z2-9]{8}$/')
        ->and($sitting->code_hash)->toBe(ExamCode::hash($sitting->code))
        ->and($sitting->code_expires_at->toDateString())->toBe(now()->addDays(10)->toDateString())
        ->and($sitting->max_score)->toBe(5);

    $this->actingAs($this->admin)->get(route('school.admissions.show', [$this->school, $applicant]))
        ->assertOk()
        ->assertSee($sitting->displayCode())
        ->assertSee('https://wa.me/2348055551212?text=', false)
        ->assertSee(rawurlencode($sitting->displayCode()), false);
});

it('books every ticked applicant for an exam from the admissions list, including ones already booked', function () {
    $exam = ($this->exam)();
    $new = ($this->applicant)(['first_name' => 'Aisha']);
    $booked = ($this->applicant)(['first_name' => 'Musa'], ApplicantStatus::ExamScheduled);
    $enrolled = ($this->applicant)(['first_name' => 'Ibrahim'], ApplicantStatus::Enrolled);

    $this->actingAs($this->admin)->post(route('school.admissions.bulk', $this->school), [
        'applicants' => [$new->ulid, $booked->ulid, $enrolled->ulid],
        'action' => 'exam_scheduled',
        'exam_at' => '2026-12-12 09:00',
        'entrance_exam_id' => $exam->id,
    ])->assertSessionHas('status', '2 applicants booked for JSS 1 Common Entrance, each with a code. Send the codes from the exam’s page. 1 skipped: they can’t move there from where they are.');

    inSchool($this->school, fn () => expect(EntranceExamSitting::query()->pluck('applicant_id')->sort()->values()->all())->toBe([$new->id, $booked->id]));
    expect($booked->fresh()->exam_at->format('Y-m-d H:i'))->toBe('2026-12-12 09:00');
});

it('lets a candidate in with their code, then marks the exam when they hand in', function () {
    $exam = ($this->exam)();
    $applicant = ($this->applicant)();
    [$sitting, $code] = ($this->book)($exam, $applicant);
    $questionIds = inSchool($this->school, fn () => $exam->questions()->pluck('id')->all());

    $this->get(route('exam.show', 'greenfield'))->assertOk()->assertSee('Enter your exam code');

    // Lower case with spaces, as people type it.
    $this->post(route('exam.enter', 'greenfield'), ['code' => strtolower(substr($code, 0, 4).' '.substr($code, 4))])
        ->assertRedirect(route('exam.sitting', 'greenfield'));

    $this->get(route('exam.sitting', 'greenfield'))->assertOk()->assertSee('Is this you?')->assertSee('Zainab Yusuf')->assertSee('Start the exam');

    $this->post(route('exam.start', 'greenfield'))->assertRedirect(route('exam.sitting', 'greenfield'));
    $this->get(route('exam.sitting', 'greenfield'))->assertOk()->assertSee('Capital of Nigeria?')->assertSee('Hand in');

    // Blanks and anything that isn't one of this exam's questions are dropped.
    $this->putJson(route('exam.answer', 'greenfield'), ['answers' => [$questionIds[0] => 'abuja', $questionIds[1] => 'false', $questionIds[2] => '', 999999 => 'junk']])->assertOk();
    expect($sitting->fresh()->answers)->toBe([$questionIds[0] => 'abuja', $questionIds[1] => 'false']);

    $this->post(route('exam.submit', 'greenfield'), ['answers' => [$questionIds[0] => 'Abuja', $questionIds[1] => 'false', $questionIds[2] => 'B']])
        ->assertRedirect(route('exam.sitting', 'greenfield'));

    expect($sitting->fresh())->score->toBe(4.0)->max_score->toBe(5)->marked_by->toBe('computer')->submitted_at->not->toBeNull()
        ->and($applicant->fresh()->exam_score)->toBe(80.0);

    $this->get(route('exam.sitting', 'greenfield'))->assertOk()->assertSee('Handed in. Well done, Zainab!')->assertDontSee('80%');

    // Answers are final, and the code is spent.
    $this->putJson(route('exam.answer', 'greenfield'), ['answers' => [$questionIds[0] => 'Lagos']])->assertConflict();
    $this->post(route('exam.leave', 'greenfield'))->assertRedirect(route('exam.show', 'greenfield'));
    $this->post(route('exam.enter', 'greenfield'), ['code' => $code])
        ->assertSessionHasErrors(['code' => 'This code has already been used to hand in the exam.']);
});

it('turns away codes that are wrong, expired, for an exam not open yet, or from another school', function () {
    $exam = ($this->exam)();
    [$sitting, $code] = ($this->book)($exam, ($this->applicant)());

    $this->post(route('exam.enter', 'greenfield'), ['code' => 'AAAA-BBBB'])
        ->assertSessionHasErrors(['code' => 'That code isn’t right. Check each letter and try again, or ask the school.']);

    $exam->update(['status' => EntranceExamStatus::Draft]);
    $this->post(route('exam.enter', 'greenfield'), ['code' => $code])
        ->assertSessionHasErrors(['code' => 'This exam hasn’t opened yet. Try again at the exam time, or ask the school.']);

    $exam->update(['status' => EntranceExamStatus::Open]);
    $sitting->update(['code_expires_at' => now()->subMinute()]);
    $this->post(route('exam.enter', 'greenfield'), ['code' => $code])
        ->assertSessionHasErrors(['code' => 'This code has expired. Ask the school for a new one.']);

    $sitting->update(['code_expires_at' => now()->addDay()]);
    schoolWithStructure(['slug' => 'al-noor']);
    $this->post(route('exam.enter', 'al-noor'), ['code' => $code])->assertSessionHasErrors('code');
    $this->get(route('exam.sitting', 'al-noor'))->assertRedirect(route('exam.show', 'al-noor'));
});

it('keeps a shuffled paper in the same order for the candidate on every reload', function () {
    $exam = ($this->exam)(['shuffle_questions' => true]);
    inSchool($this->school, fn () => $exam->questions()->createMany(collect(range(4, 12))->map(fn (int $number) => [
        'type' => QuestionType::ShortAnswer, 'prompt' => "Question number {$number}", 'answer' => [(string) $number], 'marks' => 1, 'position' => $number,
    ])->all()));
    [, $code] = ($this->book)($exam, ($this->applicant)());

    $this->post(route('exam.enter', 'greenfield'), ['code' => $code]);
    $this->post(route('exam.start', 'greenfield'));

    $order = fn () => collect(preg_match_all('/<legend class="sr-only">Question \d+<\/legend>\s*<div[^>]*>\s*<span[^>]*>[^<]*<\/span>\s*<span[^>]*>[^<]*<\/span>\s*<\/div>\s*<p[^>]*>([^<]+)<\/p>/', $this->get(route('exam.sitting', 'greenfield'))->getContent(), $matches) ? $matches[1] : []);
    $first = $order();

    expect($first)->toHaveCount(12)
        ->and($order()->all())->toBe($first->all())
        ->and($first->all())->not->toBe(inSchool($this->school, fn () => $exam->questions()->pluck('prompt')->map(fn ($prompt) => e($prompt))->all()));
});

it('hands the exam in by itself when time is up', function () {
    $exam = ($this->exam)(['duration_minutes' => 30]);
    [$sitting, $code] = ($this->book)($exam, ($this->applicant)());
    $questionId = inSchool($this->school, fn () => $exam->questions()->value('id'));

    $this->post(route('exam.enter', 'greenfield'), ['code' => $code]);
    $this->post(route('exam.start', 'greenfield'));
    $this->putJson(route('exam.answer', 'greenfield'), ['answers' => [$questionId => 'Abuja']])->assertOk();

    $this->travel(32)->minutes();

    $this->putJson(route('exam.answer', 'greenfield'), ['answers' => [$questionId => 'Lagos']])->assertConflict();
    $this->get(route('exam.sitting', 'greenfield'))->assertOk()->assertSee('Handed in.');

    expect($sitting->fresh())->score->toBe(2.0)->submitted_at->not->toBeNull();
});

it('takes typed scores for a paper exam and copies the percentage onto the application', function () {
    $exam = inSchool($this->school, fn () => EntranceExam::factory()->onPaper(40)->create(['pass_mark' => 50]));
    $first = ($this->applicant)(['first_name' => 'Aisha']);
    $second = ($this->applicant)(['first_name' => 'Musa']);
    [$firstSitting] = ($this->book)($exam, $first);
    [$secondSitting] = ($this->book)($exam, $second);

    $this->actingAs($this->admin)->put(route('school.admissions.exams.scores', [$this->school, $exam]), ['scores' => [$firstSitting->ulid => 41]])
        ->assertSessionHasErrors(['scores.'.$firstSitting->ulid => 'Scores can’t be more than 40.'], errorBag: 'scores');

    $this->actingAs($this->admin)->put(route('school.admissions.exams.scores', [$this->school, $exam]), ['scores' => [$firstSitting->ulid => 34, $secondSitting->ulid => 15]])
        ->assertSessionHas('status', '2 scores saved.');

    expect($firstSitting->fresh())->score->toBe(34.0)->max_score->toBe(40)->marked_by->toBe('staff')->marked_by_user_id->toBe($this->admin->id)
        ->and($first->fresh()->exam_score)->toBe(85.0)
        ->and($second->fresh()->exam_score)->toBe(37.5);

    $this->actingAs($this->admin)->get(route('school.admissions.exams.show', [$this->school, $exam]))
        ->assertOk()
        ->assertSeeInOrder(['YUSUF Aisha', '85%', 'Passed', 'YUSUF Musa', '37.5%', 'Below pass'])
        ->assertSee('selected = '.Js::from(collect([$first->ulid])), false)
        ->assertDontSee('@js', false);

    // A cleared box takes the typed score off again.
    $this->actingAs($this->admin)->put(route('school.admissions.exams.scores', [$this->school, $exam]), ['scores' => [$secondSitting->ulid => '']]);
    expect($secondSitting->fresh()->score)->toBeNull()->and($second->fresh()->exam_score)->toBeNull();

    // Paper exams aren't sat in the exam room.
    $this->post(route('exam.enter', 'greenfield'), ['code' => $secondSitting->code])
        ->assertSessionHasErrors(['code' => 'This exam is written on paper at the school, not on the computer.']);
});

it('emails codes to families with an email address, and renews a lost code', function () {
    Notification::fake();
    $exam = ($this->exam)();
    [$withEmail, $oldCode] = ($this->book)($exam, ($this->applicant)());
    ($this->book)($exam, ($this->applicant)(['first_name' => 'Musa', 'guardian_email' => null]));

    $this->actingAs($this->admin)->post(route('school.admissions.exams.email', [$this->school, $exam]))
        ->assertSessionHas('status', 'Emailed 1 family. 1 family has no email address: send theirs by WhatsApp.');

    Notification::assertSentOnDemand(EntranceExamInvitation::class, fn (EntranceExamInvitation $mail, array $channels, object $notifiable) => $notifiable->routes['mail'] === ['halima@example.test' => 'Mrs Halima Yusuf']
        && $mail->code === $withEmail->displayCode()
        && $mail->link === route('exam.show', 'greenfield')
        && $mail->parentName === 'Mrs Yusuf');

    $this->actingAs($this->admin)->post(route('school.admissions.sittings.code', [$this->school, $withEmail]))->assertSessionHas('status');
    $newCode = $withEmail->fresh()->code;

    expect($newCode)->not->toBe($oldCode);
    $this->post(route('exam.enter', 'greenfield'), ['code' => $oldCode])->assertSessionHasErrors('code');
    $this->post(route('exam.enter', 'greenfield'), ['code' => $newCode])->assertRedirect(route('exam.sitting', 'greenfield'));
});

it('locks the questions once a candidate has started, and keeps a sat exam from being deleted', function () {
    $exam = ($this->exam)();
    [$sitting, $code] = ($this->book)($exam, ($this->applicant)());
    $this->post(route('exam.enter', 'greenfield'), ['code' => $code]);
    $this->post(route('exam.start', 'greenfield'));

    $this->actingAs($this->admin)->putJson(route('school.admissions.exams.questions', [$this->school, $exam]), ['questions' => []])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['questions' => 'Candidates have started this exam, so its questions can no longer change.']);
    $this->actingAs($this->admin)->delete(route('school.admissions.sittings.destroy', [$this->school, $sitting]))->assertSessionHas('status');
    $this->actingAs($this->admin)->delete(route('school.admissions.exams.destroy', [$this->school, $exam]))
        ->assertSessionHas('status', 'Candidates have sat this exam, so it can’t be deleted. Close it instead.');

    expect($sitting->fresh())->not->toBeNull()->and($exam->fresh())->not->toBeNull();
});

it('keeps entrance exams to the admissions team, and the exam room shut when admissions is off', function () {
    $exam = ($this->exam)();
    [, $code] = ($this->book)($exam, ($this->applicant)());

    $this->actingAs(staffOf($this->school)->user)->get(route('school.admissions.exams.index', $this->school))->assertForbidden();
    $this->actingAs(staffOf($this->school)->user)->get(route('school.admissions.exams.show', [$this->school, $exam]))->assertForbidden();

    auth()->logout();
    $this->school->update(['disabled_modules' => ['admissions']]);

    $this->get(route('exam.show', 'greenfield'))->assertNotFound();
    $this->post(route('exam.enter', 'greenfield'), ['code' => $code])->assertNotFound();
});
