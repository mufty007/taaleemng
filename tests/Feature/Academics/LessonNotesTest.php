<?php

use App\Enums\LessonNoteStatus;
use App\Enums\SchoolRole;
use App\Models\ClassArm;
use App\Models\ClassLevel;
use App\Models\LessonNote;
use App\Models\SchemeEntry;
use App\Models\Subject;

beforeEach(function () {
    $this->school = schoolWithStructure(['slug' => 'greenfield']);
    $this->teacher = staffOf($this->school);
    $this->principal = memberOf($this->school, SchoolRole::Principal);

    inSchool($this->school, function () {
        $arm = ClassArm::query()->whereHas('level', fn ($query) => $query->where('name', 'JSS 1'))->where('name', 'A')->sole();
        $this->mathsSubject = Subject::query()->where('code', 'MTH')->sole();
        $this->jss1 = ClassLevel::query()->where('name', 'JSS 1')->sole();
        $this->maths = $arm->classSubjects()->where('subject_id', $this->mathsSubject->id)->sole();
        $this->maths->update(['teacher_id' => $this->teacher->id]);
        $this->english = $arm->classSubjects()->where('subject_id', Subject::query()->where('code', 'ENG')->value('id'))->sole();
    });

    $this->write = fn (int $week = 3, ?int $classSubject = null) => $this->actingAs($this->teacher->user)->post(route('school.lesson-notes.store', $this->school), [
        'class_subject_id' => $classSubject ?? $this->maths->id, 'week' => $week, 'lesson_date' => today()->toDateString(),
    ]);
    $this->note = fn () => inSchool($this->school, fn () => LessonNote::query()->latest('id')->firstOrFail());
});

it('lets academic staff set the scheme of work, and a new note starts from that week’s topic', function () {
    $this->actingAs($this->principal)->put(route('school.schemes.save', $this->school), [
        'subject_id' => $this->mathsSubject->id, 'class_level_id' => $this->jss1->id, 'term_sequence' => 1,
        'weeks' => [1 => ['topic' => 'Whole numbers'], 3 => ['topic' => 'Fractions', 'objectives' => 'Add and subtract fractions.']],
    ])->assertSessionHas('status', 'Scheme of work saved.');

    $this->actingAs($this->teacher->user)->put(route('school.schemes.save', $this->school), [
        'subject_id' => $this->mathsSubject->id, 'class_level_id' => $this->jss1->id, 'term_sequence' => 1, 'weeks' => [1 => ['topic' => 'Mine']],
    ])->assertForbidden();
    $this->actingAs($this->teacher->user)->get(route('school.schemes.index', $this->school))->assertOk()->assertSee('Fractions')->assertDontSee('Save scheme');

    ($this->write)(3)->assertRedirect();

    expect(($this->note)())->topic->toBe('Fractions')->objectives->toBe('Add and subtract fractions.')->status->toBe(LessonNoteStatus::Draft);
    inSchool($this->school, fn () => expect(SchemeEntry::query()->count())->toBe(2));
});

it('only lets a teacher write notes for the classes they teach, one per week', function () {
    ($this->write)(2, $this->english->id)->assertForbidden();

    ($this->write)(2);
    ($this->write)(2)->assertSessionHas('status', 'There is already a note for that week. Here it is.');

    inSchool($this->school, fn () => expect(LessonNote::query()->count())->toBe(1));
});

it('needs the main parts before a note can be submitted, then locks it for review', function () {
    ($this->write)(3);
    $note = ($this->note)();
    $update = fn (array $data) => $this->actingAs($this->teacher->user)->put(route('school.lesson-notes.update', [$this->school, $note]), ['topic' => 'Fractions', ...$data]);

    $update(['action' => 'submit'])->assertSessionHasErrors(['objectives', 'presentation', 'evaluation']);
    $update(['action' => 'save', 'objectives' => 'Add fractions.'])->assertSessionHas('status', 'Draft saved.');
    $update(['action' => 'submit', 'objectives' => 'Add fractions.', 'presentation' => "Step 1: halves\nStep 2: quarters", 'evaluation' => 'What is 1/2 + 1/4?'])
        ->assertRedirect(route('school.lesson-notes.index', $this->school));

    expect($note->fresh())->status->toBe(LessonNoteStatus::Submitted)->submitted_at->not->toBeNull();

    $update(['action' => 'save'])->assertStatus(409);
    $this->actingAs($this->teacher->user)->get(route('school.lesson-notes.edit', [$this->school, $note]))->assertRedirect(route('school.lesson-notes.show', [$this->school, $note]));
});

it('lets the principal approve a note or return it with a comment', function () {
    ($this->write)(3);
    $note = ($this->note)();
    $this->actingAs($this->teacher->user)->put(route('school.lesson-notes.update', [$this->school, $note]), [
        'action' => 'submit', 'topic' => 'Fractions', 'objectives' => 'Add fractions.', 'presentation' => 'Steps', 'evaluation' => 'Questions',
    ]);

    $this->actingAs($this->principal)->get(route('school.lesson-notes.index', $this->school))->assertOk()->assertSee('Fractions');
    $this->actingAs($this->principal)->get(route('school.lesson-notes.show', [$this->school, $note]))->assertOk()->assertSee('Save review');
    $this->actingAs($this->teacher->user)->post(route('school.lesson-notes.review', [$this->school, $note]), ['decision' => 'approve'])->assertForbidden();

    $this->actingAs($this->principal)->post(route('school.lesson-notes.review', [$this->school, $note]), ['decision' => 'return'])
        ->assertSessionHasErrors(['review_comment' => 'Say what needs to change, so the teacher can fix it.']);
    $this->actingAs($this->principal)->post(route('school.lesson-notes.review', [$this->school, $note]), ['decision' => 'return', 'review_comment' => 'Add an assignment.']);

    expect($note->fresh())->status->toBe(LessonNoteStatus::Returned)->review_comment->toBe('Add an assignment.');
    $this->actingAs($this->teacher->user)->get(route('school.lesson-notes.edit', [$this->school, $note]))->assertOk()->assertSee('Add an assignment.');
    $this->actingAs($this->teacher->user)->get(route('school.lesson-notes.print', [$this->school, $note]))->assertOk()->assertSee('Lesson note');
});

it('keeps other teachers out of someone else’s notes', function () {
    ($this->write)(3);
    $other = staffOf($this->school);

    $this->actingAs($other->user)->get(route('school.lesson-notes.show', [$this->school, ($this->note)()]))->assertForbidden();
    $this->actingAs($other->user)->get(route('school.lesson-notes.edit', [$this->school, ($this->note)()]))->assertForbidden();
});
