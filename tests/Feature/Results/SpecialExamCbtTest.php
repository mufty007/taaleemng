<?php

use App\Enums\PaperMode;
use App\Enums\SchoolRole;
use App\Models\ClassArm;
use App\Models\SpecialExam;
use App\Models\SpecialExamAttempt;
use App\Models\SpecialExamPaper;
use App\Models\SpecialExamScore;
use App\Models\Subject;

beforeEach(function () {
    $this->school = schoolWithStructure(['slug' => 'greenfield']);
    $this->principal = memberOf($this->school, SchoolRole::Principal);
    $this->aisha = enrol($this->school, 'SSS 3', 'A', ['first_name' => 'Aisha', 'last_name' => 'Bello'])->student;
    $this->musa = enrol($this->school, 'JSS 1', 'A', ['first_name' => 'Musa'])->student;

    inSchool($this->school, function () {
        $ss3a = ClassArm::query()->whereHas('level', fn ($query) => $query->where('name', 'SSS 3'))->where('name', 'A')->sole();

        $this->actingAs($this->principal)->post(route('school.special-exams.store', $this->school), [
            'title' => 'SS 3 WAEC mock', 'kind' => 'waec', 'held_on' => today()->toDateString(), 'pass_mark' => 50, 'max_score' => 100,
            'class_arm_ids' => [$ss3a->id], 'subject_ids' => [Subject::query()->where('code', 'MTH')->value('id'), Subject::query()->where('code', 'ENG')->value('id')],
        ])->assertRedirect();

        $this->exam = SpecialExam::query()->sole();
        $this->paper = SpecialExamPaper::query()->where('name', 'Mathematics')->sole();
    });

    $this->setUp = function (array $settings = []) {
        $this->actingAs($this->principal)->patch(route('school.special-exams.papers.update', [$this->school, $this->exam, $this->paper]), [
            'mode' => 'online', 'max_score' => 100, 'duration_minutes' => 30, 'opens_at' => now()->subMinute()->format('Y-m-d H:i'), 'shuffle_questions' => 0, ...$settings,
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->principal)->putJson(route('school.special-exams.papers.questions', [$this->school, $this->exam, $this->paper]), ['questions' => [
            ['type' => 'single', 'prompt' => '2 + 2 = ?', 'marks' => 2, 'options' => [['key' => 'A', 'text' => '4'], ['key' => 'B', 'text' => '5']], 'answer' => ['A']],
            ['type' => 'true_false', 'prompt' => 'Zero is even', 'marks' => 1, 'answer' => ['true']],
            ['type' => 'short', 'prompt' => 'Square root of 81?', 'marks' => 1, 'answer' => ['9', 'nine']],
        ]])->assertOk()->assertJson(['saved' => 3, 'total_marks' => 4]);

        return inSchool($this->school, fn () => $this->paper->fresh()->load('questions'));
    };
});

it('lets a candidate sit a computer-based paper, marks it and puts the scaled mark on the mark sheet', function () {
    $paper = ($this->setUp)();
    $student = $this->aisha->user;
    [$sum, $even, $root] = $paper->questions->pluck('id')->all();

    $this->actingAs($student)->get(route('school.portal.classwork', $this->school))->assertOk()->assertSee('Exam papers on the computer')->assertSee('Mathematics');
    $this->actingAs($student)->post(route('school.portal.special-exams.start', [$this->school, $paper]))->assertRedirect(route('school.portal.special-exams.show', [$this->school, $paper]));
    $this->actingAs($student)->putJson(route('school.portal.special-exams.answer', [$this->school, $paper]), ['answers' => [$sum => 'A', $even => 'false']])->assertOk();
    $this->actingAs($student)->post(route('school.portal.special-exams.submit', [$this->school, $paper]), ['answers' => [$sum => 'A', $even => 'false', $root => ' Nine ']])
        ->assertSessionHas('status');

    inSchool($this->school, function () {
        $attempt = SpecialExamAttempt::query()->sole();

        expect($attempt->score)->toBe(3.0)
            ->and($attempt->max_score)->toBe(4)
            ->and(SpecialExamScore::query()->sole()->score)->toEqual(75.0);
    });

    // Handed in once; the mark shows when results are published.
    $this->actingAs($student)->post(route('school.portal.special-exams.submit', [$this->school, $paper]))->assertStatus(409);
    $this->actingAs($student)->get(route('school.portal.special-exams.show', [$this->school, $paper]))->assertSee('once the school publishes');
    $this->actingAs($this->principal)->post(route('school.special-exams.publish', [$this->school, $this->exam]));
    $this->actingAs($student)->get(route('school.portal.special-exams.show', [$this->school, $paper]))->assertSee('75 / 100');
});

it('keeps the paper shut before it opens, and away from students who are not candidates', function () {
    $paper = ($this->setUp)(['opens_at' => now()->addDay()->format('Y-m-d H:i')]);

    $this->actingAs($this->aisha->user)->post(route('school.portal.special-exams.start', [$this->school, $paper]))->assertForbidden();
    $this->actingAs($this->musa->user)->get(route('school.portal.special-exams.show', [$this->school, $paper]))->assertNotFound();
});

it('locks the questions once a candidate starts, and lets staff let a candidate restart', function () {
    $paper = ($this->setUp)();
    $this->actingAs($this->aisha->user)->post(route('school.portal.special-exams.start', [$this->school, $paper]));

    $this->actingAs($this->principal)->putJson(route('school.special-exams.papers.questions', [$this->school, $this->exam, $paper]), ['questions' => []])
        ->assertUnprocessable()->assertJsonValidationErrors('questions');
    $this->actingAs($this->principal)->patch(route('school.special-exams.papers.update', [$this->school, $this->exam, $paper]), ['mode' => 'paper', 'max_score' => 100])
        ->assertSessionHas('status', 'Candidates have sat this paper on the computer, so it can’t go back to paper.');

    $candidate = inSchool($this->school, fn () => $this->exam->candidates()->where('student_id', $this->aisha->id)->sole());
    $this->actingAs($this->principal)->delete(route('school.special-exams.papers.reset', [$this->school, $this->exam, $paper, $candidate]))
        ->assertSessionHas('status', 'Aisha can start Mathematics again.');

    inSchool($this->school, fn () => expect(SpecialExamAttempt::query()->count())->toBe(0));
    expect($paper->fresh()->mode)->toBe(PaperMode::Online);
});

it('rescales handed-in CBT marks when the paper’s maximum changes', function () {
    $paper = ($this->setUp)();
    $this->actingAs($this->aisha->user)->post(route('school.portal.special-exams.start', [$this->school, $paper]));
    $this->actingAs($this->aisha->user)->post(route('school.portal.special-exams.submit', [$this->school, $paper]), ['answers' => [$paper->questions->first()->id => 'A']]);

    $this->actingAs($this->principal)->patch(route('school.special-exams.papers.update', [$this->school, $this->exam, $paper]), [
        'mode' => 'online', 'max_score' => 60, 'opens_at' => now()->subHour()->format('Y-m-d H:i'),
    ])->assertSessionHasNoErrors();

    inSchool($this->school, fn () => expect(SpecialExamScore::query()->sole()->score)->toEqual(30.0));
    $this->actingAs($this->principal)->get(route('school.special-exams.papers.show', [$this->school, $this->exam, $paper]))->assertOk()->assertSee('30 / 60');
});
