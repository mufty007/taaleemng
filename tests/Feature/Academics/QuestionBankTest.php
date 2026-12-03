<?php

use App\Enums\QuestionDifficulty;
use App\Enums\SchoolRole;
use App\Models\ClassArm;
use App\Models\ClassLevel;
use App\Models\QuestionBankItem;
use App\Models\Quiz;
use App\Models\Subject;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->school = schoolWithStructure(['slug' => 'greenfield']);
    $this->teacher = staffOf($this->school);

    inSchool($this->school, function () {
        $arm = ClassArm::query()->whereHas('level', fn ($query) => $query->where('name', 'JSS 1'))->where('name', 'A')->sole();
        $this->mathsSubject = Subject::query()->where('code', 'MTH')->sole();
        $this->jss1 = ClassLevel::query()->where('name', 'JSS 1')->sole();
        $this->maths = $arm->classSubjects()->where('subject_id', $this->mathsSubject->id)->sole();
        $this->maths->update(['teacher_id' => $this->teacher->id]);
    });

    $this->questions = [
        ['type' => 'single', 'prompt' => '1/2 + 1/4 = ?', 'marks' => 2, 'options' => [['key' => 'A', 'text' => '3/4'], ['key' => 'B', 'text' => '2/6']], 'answer' => ['A']],
        ['type' => 'true_false', 'prompt' => '0.5 is a half', 'marks' => 1, 'answer' => ['true']],
        ['type' => 'short', 'prompt' => 'Capital of Nigeria?', 'marks' => 1, 'answer' => ['Abuja', 'FCT']],
    ];
    $this->bank = fn (array $questions, array $meta = []) => $this->actingAs($this->teacher->user)->postJson(route('school.question-bank.store', $this->school), [
        'subject_id' => $this->mathsSubject->id, 'class_level_id' => $this->jss1->id, 'topic' => 'Fractions', 'difficulty' => 'easy', ...$meta, 'questions' => $questions,
    ]);
});

it('banks questions under a subject, class and topic, and skips ones already there', function () {
    ($this->bank)($this->questions)->assertOk()->assertJson(['added' => 3, 'duplicates' => 0]);

    // The same question with different spacing and capitals is a duplicate.
    ($this->bank)([['type' => 'true_false', 'prompt' => '0.5  IS a half ', 'marks' => 1, 'answer' => ['true']], ...array_slice($this->questions, 0, 1)])
        ->assertOk()->assertJson(['added' => 0, 'duplicates' => 2]);

    inSchool($this->school, function () {
        $items = QuestionBankItem::query()->get();

        expect($items)->toHaveCount(3)
            ->and($items->pluck('topic')->unique()->all())->toBe(['Fractions'])
            ->and($items->pluck('subject_id')->unique()->all())->toBe([$this->mathsSubject->id])
            ->and($items->first()->difficulty)->toBe(QuestionDifficulty::Easy)
            ->and($items->firstWhere('type.value', 'short')->answer)->toBe(['Abuja', 'FCT']);
    });

    $this->actingAs($this->teacher->user)->get(route('school.question-bank.index', [$this->school, 'subject' => $this->mathsSubject->id]))
        ->assertOk()->assertSee('1/2 + 1/4 = ?')->assertSee('Capital of Nigeria?');
});

it('finds banked questions for the picker, ready to drop into a builder', function () {
    ($this->bank)($this->questions);
    ($this->bank)([['type' => 'true_false', 'prompt' => 'Lagos is a state', 'marks' => 1, 'answer' => ['true']]], ['topic' => 'Geography', 'subject_id' => null]);

    $this->actingAs($this->teacher->user)->getJson(route('school.question-bank.search', [$this->school, 'subject' => $this->mathsSubject->id, 'q' => 'capital']))
        ->assertOk()
        ->assertJsonCount(1, 'items')
        ->assertJsonPath('items.0.question.prompt', 'Capital of Nigeria?')
        ->assertJsonPath('items.0.question.answer', ['Abuja | FCT'])
        ->assertJsonPath('items.0.label', 'Mathematics · JSS 1 · Fractions')
        ->assertJsonPath('topics', ['Fractions']);
});

it('saves a quiz’s questions into the bank under its subject and class', function () {
    $this->actingAs($this->teacher->user)->post(route('school.classwork.quizzes.store', $this->school), ['class_subject_id' => $this->maths->id, 'title' => 'Fractions quiz', 'kind' => 'quiz']);
    $quiz = inSchool($this->school, fn () => Quiz::query()->sole());
    $this->actingAs($this->teacher->user)->putJson(route('school.classwork.quizzes.questions', [$this->school, $quiz]), ['questions' => $this->questions])->assertOk();

    $this->actingAs($this->teacher->user)->get(route('school.classwork.quizzes.edit', [$this->school, $quiz]))
        ->assertOk()->assertSee('Save to question bank')->assertSee('Add from question bank');
    $this->actingAs($this->teacher->user)->post(route('school.classwork.quizzes.bank', [$this->school, $quiz]))
        ->assertSessionHas('status', '3 questions added to the question bank.');
    $this->actingAs($this->teacher->user)->post(route('school.classwork.quizzes.bank', [$this->school, $quiz]))
        ->assertSessionHas('status', 'No new questions added. 3 were already there.');

    inSchool($this->school, fn () => expect(QuestionBankItem::query()->pluck('class_level_id')->unique()->all())->toBe([$this->jss1->id])
        ->and(QuestionBankItem::query()->value('topic'))->toBe('Fractions quiz'));
});

it('lets only the author or academic staff change or remove a banked question', function () {
    ($this->bank)($this->questions);
    $item = inSchool($this->school, fn () => QuestionBankItem::query()->where('type', 'short')->sole());
    $colleague = staffOf($this->school);
    $principal = memberOf($this->school, SchoolRole::Principal);

    $this->actingAs($this->teacher->user)->get(route('school.question-bank.create', [$this->school, 'subject' => $this->mathsSubject->id]))->assertOk()->assertSee('Add to the bank');
    $this->actingAs($this->teacher->user)->get(route('school.question-bank.edit', [$this->school, $item]))->assertOk()->assertSee('Capital of Nigeria?');
    $this->actingAs($colleague->user)->get(route('school.question-bank.edit', [$this->school, $item]))->assertForbidden();
    $this->actingAs($colleague->user)->delete(route('school.question-bank.destroy', [$this->school, $item]))->assertForbidden();

    $this->actingAs($principal)->putJson(route('school.question-bank.update', [$this->school, $item]), [
        'subject_id' => $this->mathsSubject->id, 'topic' => 'Civics', 'questions' => [['type' => 'short', 'prompt' => 'Capital of Nigeria?', 'marks' => 2, 'answer' => ['Abuja']]],
    ])->assertOk();

    expect($item->fresh())->topic->toBe('Civics')->marks->toBe(2)->answer->toBe(['Abuja']);

    $this->actingAs($this->teacher->user)->delete(route('school.question-bank.destroy', [$this->school, $item]))->assertRedirect();
    expect($item->fresh())->toBeNull();
});

it('keeps quizzes and the bank for people allowed to set CBT, and assignments for score entry', function () {
    inSchool($this->school, fn () => Role::findByName(SchoolRole::Teacher->value, 'web')->revokePermissionTo('cbt.manage'));

    $this->actingAs($this->teacher->user)->get(route('school.classwork.index', $this->school))->assertOk()->assertDontSee('New quiz or exam')->assertSee('New assignment');
    $this->actingAs($this->teacher->user)->post(route('school.classwork.quizzes.store', $this->school), ['class_subject_id' => $this->maths->id, 'title' => 'Fractions quiz', 'kind' => 'quiz'])->assertForbidden();
    $this->actingAs($this->teacher->user)->get(route('school.question-bank.index', $this->school))->assertForbidden();
});
