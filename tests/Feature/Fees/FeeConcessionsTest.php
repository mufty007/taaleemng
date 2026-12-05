<?php

use App\Enums\SchoolRole;
use App\Models\ClassLevel;
use App\Models\FeeConcession;
use App\Models\FeeItem;
use App\Models\FeeStructure;
use App\Models\Invoice;
use App\Models\Term;

beforeEach(function () {
    $this->school = schoolWithStructure(['slug' => 'greenfield', 'short_code' => 'GFA']);
    $this->bursar = memberOf($this->school, SchoolRole::Bursar);
    $this->aisha = enrol($this->school, 'JSS 1', 'A', ['first_name' => 'Aisha', 'last_name' => 'Bello'])->student;
    $this->musa = enrol($this->school, 'JSS 1', 'A', ['first_name' => 'Musa', 'last_name' => 'Bello'])->student;

    inSchool($this->school, function () {
        $this->term = Term::current();
        $jss1 = ClassLevel::query()->where('name', 'JSS 1')->sole();
        $this->tuition = FeeItem::query()->create(['name' => 'Tuition', 'position' => 1]);
        $levy = FeeItem::query()->create(['name' => 'Development levy', 'position' => 2]);
        FeeStructure::query()->create(['term_id' => $this->term->id, 'class_level_id' => $jss1->id, 'fee_item_id' => $this->tuition->id, 'amount' => 150_000_00]);
        FeeStructure::query()->create(['term_id' => $this->term->id, 'class_level_id' => $jss1->id, 'fee_item_id' => $levy->id, 'amount' => 20_000_00]);
    });

    $this->give = fn (array $data) => $this->actingAs($this->bursar)->post(route('school.concessions.store', $this->school), [
        'kind' => 'discount', 'basis' => 'percent', 'apply_now' => '1', ...$data,
    ]);
    $this->issue = fn () => $this->actingAs($this->bursar)->post(route('school.invoices.generate', $this->school), ['term_id' => $this->term->id]);
    $this->invoiceOf = fn ($student) => inSchool($this->school, fn () => Invoice::query()->with('lines')->where('student_id', $student->id)->sole());
});

it('takes standing discounts and scholarships off every invoice issued', function () {
    ($this->give)(['students' => [$this->aisha->ulid], 'kind' => 'scholarship', 'name' => 'Academic scholarship', 'sponsor' => 'Old Students’ Association', 'percent' => 50, 'fee_item_id' => $this->tuition->id])
        ->assertSessionHasNoErrors()->assertRedirect(route('school.concessions.index', $this->school));
    ($this->give)(['students' => [$this->aisha->ulid, $this->musa->ulid], 'name' => 'Sibling discount', 'basis' => 'amount', 'amount' => '₦10,000']);

    ($this->issue)()->assertSessionHas('status', fn (?string $status) => str_starts_with((string) $status, '2 invoices issued'));

    $aisha = ($this->invoiceOf)($this->aisha);
    expect($aisha->total)->toBe(170_000_00 - 75_000_00 - 10_000_00)
        ->and($aisha->lines->pluck('description')->all())->toContain('Academic scholarship (50% of Tuition)', 'Sibling discount (₦10,000 off each term’s fees)');
    expect(($this->invoiceOf)($this->musa)->total)->toBe(160_000_00);

    $this->actingAs($this->bursar)->get(route('school.concessions.index', $this->school))
        ->assertOk()->assertSee('Academic scholarship')->assertSee('Old Students’ Association')->assertSee('₦95,000');
});

it('can take a new discount off this term’s invoice already issued, and never below zero', function () {
    ($this->issue)();

    ($this->give)(['students' => [$this->aisha->ulid], 'kind' => 'scholarship', 'name' => 'Full scholarship', 'percent' => 100])
        ->assertSessionHas('status', fn (string $status) => str_contains($status, 'Taken off 1 invoice for First Term'));
    ($this->give)(['students' => [$this->aisha->ulid], 'name' => 'Staff child', 'percent' => 50]);

    $invoice = ($this->invoiceOf)($this->aisha);
    expect($invoice->total)->toBe(0)
        ->and($invoice->lines->whereNotNull('fee_concession_id'))->toHaveCount(1);

    // Applying again (issuing again, or a second click) never doubles it.
    ($this->issue)();
    expect(($this->invoiceOf)($this->aisha)->lines)->toHaveCount(3);
});

it('stops an ended discount from reaching new invoices', function () {
    ($this->give)(['students' => [$this->musa->ulid], 'name' => 'Sibling discount', 'percent' => 10, 'apply_now' => '0']);
    $concession = inSchool($this->school, fn () => FeeConcession::query()->sole());

    $this->actingAs($this->bursar)->post(route('school.concessions.end', [$this->school, $concession]))->assertRedirect();
    ($this->issue)();

    expect(($this->invoiceOf)($this->musa)->total)->toBe(170_000_00);
    $this->actingAs($this->bursar)->get(route('school.concessions.index', [$this->school, 'show' => 'ended']))->assertOk()->assertSee('Sibling discount');
});

it('leaves discounts to the bursary', function () {
    $teacher = staffOf($this->school)->user;

    $this->actingAs($teacher)->get(route('school.concessions.index', $this->school))->assertForbidden();
    $this->actingAs($teacher)->post(route('school.concessions.store', $this->school), ['students' => [$this->aisha->ulid], 'kind' => 'discount', 'name' => 'Mine', 'basis' => 'percent', 'percent' => 100])->assertForbidden();
});
