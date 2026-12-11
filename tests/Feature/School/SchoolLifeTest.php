<?php

use App\Enums\MessageKind;
use App\Enums\SchoolRole;
use App\Models\Hostel;
use App\Models\HostelAllocation;
use App\Models\Invoice;
use App\Models\LibraryBook;
use App\Models\LibraryLoan;
use App\Models\MessageLog;
use App\Models\SchoolAddon;
use App\Models\Term;
use App\Models\TransportRider;
use App\Models\TransportRoute;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->school = schoolWithStructure(['slug' => 'greenfield']);
    $this->admin = memberOf($this->school);
    $this->librarian = memberOf($this->school, SchoolRole::StoreKeeper);
    $this->aisha = enrol($this->school, 'JSS 1', 'A', ['first_name' => 'Aisha', 'last_name' => 'Bello', 'gender' => 'female'], ['email' => 'amina@family.test']);
    $this->musa = enrol($this->school, 'JSS 1', 'A', ['first_name' => 'Musa', 'last_name' => 'Yakubu', 'gender' => 'male']);

    // Library, hostels and the bus are paid add-ons: this school has them free.
    foreach (['library', 'hostel', 'transport'] as $module) {
        SchoolAddon::query()->create(['school_id' => $this->school->id, 'module' => $module, 'complimentary' => true]);
    }
});

it('lends library books while copies are on the shelf, and takes them back with a fine', function () {
    $this->actingAs($this->librarian)->post(route('school.library.books.store', $this->school), ['title' => 'Things Fall Apart', 'author' => 'Chinua Achebe', 'copies' => 1])->assertSessionHasNoErrors();
    $book = inSchool($this->school, fn () => LibraryBook::query()->sole());
    $lend = fn (string $student) => $this->actingAs($this->librarian)->post(route('school.library.lend', $this->school), [
        'book' => $book->ulid, 'borrower' => 'student', 'student' => $student, 'due_on' => today()->addWeek()->toDateString(),
    ]);

    $lend($this->aisha->student->ulid)->assertSessionHas('status', fn (string $status) => str_contains($status, 'lent to Aisha Bello'));
    $lend($this->musa->student->ulid)->assertSessionHasErrors(['book' => 'Every copy of this book is out on loan.'], null, 'loan');

    $loan = inSchool($this->school, fn () => LibraryLoan::query()->sole());
    $this->actingAs($this->librarian)->post(route('school.library.loans.return', [$this->school, $loan]), ['fine' => '500'])->assertSessionHasNoErrors();

    expect($loan->fresh())->returned_on->not->toBeNull()->fine->toBe(500_00);
    $this->actingAs($this->librarian)->get(route('school.library.index', $this->school))->assertOk()->assertSee('Things Fall Apart');
});

it('reminds parents about overdue books at most once a week, and shows the book on the portal', function () {
    inSchool($this->school, function () {
        $book = LibraryBook::query()->create(['title' => 'Arrow of God', 'copies' => 2]);
        LibraryLoan::query()->create(['library_book_id' => $book->id, 'student_id' => $this->aisha->student->id, 'borrowed_on' => today()->subWeeks(3), 'due_on' => today()->subWeek()]);
    });

    $this->actingAs($this->librarian)->post(route('school.library.remind', $this->school))->assertSessionHas('status', 'Reminded 1 parent.');
    $this->actingAs($this->librarian)->post(route('school.library.remind', $this->school))->assertSessionHas('status', fn (string $status) => str_starts_with($status, 'No reminders sent'));

    inSchool($this->school, fn () => expect(MessageLog::query()->sole()->kind)->toBe(MessageKind::LibraryOverdue));
    $this->actingAs($this->aisha->guardian->user)->get(route('school.portal.child', [$this->school, $this->aisha->student]))->assertSee('Arrow of God')->assertSee('Overdue since');
});

it('puts boarders in rooms, keeps hostels to their gender, and frees the bed on moving out', function () {
    $this->actingAs($this->admin)->post(route('school.hostels.store', $this->school), ['name' => 'Queen Amina House', 'gender' => 'female', 'rooms' => 2, 'beds' => 1])->assertRedirect();
    $hostel = inSchool($this->school, fn () => Hostel::query()->with('rooms')->sole());
    $allocate = fn (string $student, int $room) => $this->actingAs($this->admin)->post(route('school.hostels.allocate', [$this->school, $hostel]), ['student' => $student, 'hostel_room_id' => $room]);

    $allocate($this->aisha->student->ulid, $hostel->rooms[0]->id)->assertSessionHasNoErrors();
    $allocate($this->musa->student->ulid, $hostel->rooms[1]->id)->assertSessionHasErrors(['student' => 'Queen Amina House is a Girls hostel.'], null, 'allocate');

    // Moving to the other room frees the first bed.
    $allocate($this->aisha->student->ulid, $hostel->rooms[1]->id)->assertSessionHasNoErrors();

    inSchool($this->school, fn () => expect(HostelAllocation::query()->whereNull('vacated_on')->sole()->hostel_room_id)->toBe($hostel->rooms[1]->id));
    $this->actingAs($this->admin)->get(route('school.hostels.show', [$this->school, $hostel]))->assertOk()->assertSee('BELLO Aisha');
    $this->actingAs($this->aisha->guardian->user)->get(route('school.portal.child', [$this->school, $this->aisha->student]))->assertSee('Queen Amina House, Room 2');
});

it('adds riders to a bus route and bills the route’s fee to their invoices once', function () {
    $this->actingAs($this->admin)->post(route('school.transport.store', $this->school), [
        'name' => 'Route A', 'driver_name' => 'Mallam Isa', 'fee' => '45,000', 'stops' => "Wuse Market\nBerger Junction", 'morning_time' => '06:45',
    ])->assertRedirect();
    $route = inSchool($this->school, fn () => TransportRoute::query()->sole());

    expect($route->stops)->toBe(['Wuse Market', 'Berger Junction'])->and($route->fee)->toBe(45_000_00);

    $this->actingAs($this->admin)->post(route('school.transport.riders.store', [$this->school, $route]), ['student' => $this->aisha->student->ulid, 'stop' => 'Berger Junction', 'direction' => 'both'])->assertSessionHasNoErrors();

    $invoice = inSchool($this->school, function () {
        $term = Term::current();
        $invoice = Invoice::query()->create([
            'invoice_no' => 'INV-1', 'student_id' => $this->aisha->student->id, 'enrolment_id' => $this->aisha->student->currentEnrolment->id, 'term_id' => $term->id,
            'total' => 100_000_00, 'amount_paid' => 0, 'status' => 'unpaid', 'issued_at' => now(),
        ]);
        $invoice->lines()->create(['description' => 'Tuition', 'amount' => 100_000_00]);

        return $invoice;
    });

    $this->actingAs($this->admin)->post(route('school.transport.bill', [$this->school, $route]))->assertSessionHas('status', 'Bus fee added to 1 invoice.');
    $this->actingAs($this->admin)->post(route('school.transport.bill', [$this->school, $route]))->assertSessionHas('status', 'Bus fee added to 0 invoices.');

    expect($invoice->fresh()->total)->toBe(145_000_00);
    inSchool($this->school, fn () => expect(TransportRider::query()->sole()->stop)->toBe('Berger Junction'));
    $this->actingAs($this->admin)->get(route('school.transport.print', [$this->school, $route]))->assertOk()->assertSee('Aisha');
    $this->actingAs($this->aisha->guardian->user)->get(route('school.portal.child', [$this->school, $this->aisha->student]))->assertSee('Route A')->assertSee('Mallam Isa');
});

it('keeps each area to the staff who run it', function () {
    $teacher = memberOf($this->school, SchoolRole::Teacher);

    $this->actingAs($teacher)->get(route('school.library.index', $this->school))->assertForbidden();
    $this->actingAs($teacher)->get(route('school.hostels.index', $this->school))->assertForbidden();
    $this->actingAs($teacher)->get(route('school.transport.index', $this->school))->assertForbidden();
    $this->actingAs($this->librarian)->get(route('school.library.index', $this->school))->assertOk();
});

it('edits hostels and rooms, bills boarders once, and only removes what is empty', function () {
    $this->actingAs($this->admin)->post(route('school.hostels.store', $this->school), ['name' => 'Queen Amina House', 'gender' => 'female', 'rooms' => 2, 'beds' => 2, 'fee' => '80,000'])->assertRedirect();
    $hostel = inSchool($this->school, fn () => Hostel::query()->with('rooms')->sole());
    [$first, $second] = [$hostel->rooms[0], $hostel->rooms[1]];
    $this->actingAs($this->admin)->post(route('school.hostels.allocate', [$this->school, $hostel]), ['student' => $this->aisha->student->ulid, 'hostel_room_id' => $first->id])->assertSessionHasNoErrors();

    $this->actingAs($this->admin)->patch(route('school.hostels.update', [$this->school, $hostel]), ['name' => 'Amina House', 'gender' => 'male', 'fee' => '90,000'])
        ->assertSessionHasErrors(['gender'], null, 'hostel');
    $this->actingAs($this->admin)->patch(route('school.hostels.update', [$this->school, $hostel]), ['name' => 'Amina House', 'gender' => 'female', 'fee' => '90,000', 'notes' => 'Lights out at 10'])->assertSessionHasNoErrors();
    expect($hostel->fresh())->name->toBe('Amina House')->fee->toBe(90_000_00);

    $this->actingAs($this->admin)->patch(route('school.hostels.rooms.update', [$this->school, $hostel, $first]), ['name' => 'Room A', 'beds' => 4, 'notes' => 'Prefects'])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->delete(route('school.hostels.rooms.destroy', [$this->school, $hostel, $first]))->assertSessionHas('status', 'Students still sleep in Room A. Move them out first.');
    $this->actingAs($this->admin)->delete(route('school.hostels.rooms.destroy', [$this->school, $hostel, $second]))->assertRedirect();
    expect($first->fresh()->beds)->toBe(4)->and($second->fresh())->toBeNull();

    $invoice = inSchool($this->school, function () {
        $invoice = Invoice::query()->create([
            'invoice_no' => 'INV-1', 'student_id' => $this->aisha->student->id, 'enrolment_id' => $this->aisha->student->currentEnrolment->id, 'term_id' => Term::current()->id,
            'total' => 100_000_00, 'amount_paid' => 0, 'status' => 'unpaid', 'issued_at' => now(),
        ]);
        $invoice->lines()->create(['description' => 'Tuition', 'amount' => 100_000_00]);

        return $invoice;
    });
    $this->actingAs($this->admin)->post(route('school.hostels.bill', [$this->school, $hostel]))->assertSessionHas('status', 'Boarding fee added to 1 invoice.');
    $this->actingAs($this->admin)->post(route('school.hostels.bill', [$this->school, $hostel]))->assertSessionHas('status', 'Boarding fee added to 0 invoices.');
    expect($invoice->fresh()->total)->toBe(190_000_00);

    $this->actingAs($this->admin)->get(route('school.hostels.index', $this->school))->assertOk()->assertSee('BELLO Aisha')->assertSee('Free beds');
    $this->actingAs($this->admin)->delete(route('school.hostels.destroy', [$this->school, $hostel]))->assertSessionHas('status', 'Students still sleep in Amina House. Move them out first.');
});

it('keeps buses to their seats, changes a rider’s stop, and removes empty routes', function () {
    $this->actingAs($this->admin)->post(route('school.transport.store', $this->school), ['name' => 'Route A', 'capacity' => 1, 'stops' => "Wuse\nBerger"])->assertRedirect();
    $route = inSchool($this->school, fn () => TransportRoute::query()->sole());
    $add = fn ($student) => $this->actingAs($this->admin)->post(route('school.transport.riders.store', [$this->school, $route]), ['student' => $student->ulid, 'stop' => 'Wuse', 'direction' => 'both']);

    $add($this->aisha->student)->assertSessionHasNoErrors();
    $add($this->musa->student)->assertSessionHasErrors(['student' => 'Route A is full (1 seats).'], null, 'rider');

    $rider = inSchool($this->school, fn () => TransportRider::query()->sole());
    $this->actingAs($this->admin)->patch(route('school.transport.riders.update', [$this->school, $route, $rider]), ['stop' => 'Berger', 'direction' => 'morning'])->assertSessionHasNoErrors();
    expect($rider->fresh()->stop)->toBe('Berger');

    $this->actingAs($this->admin)->delete(route('school.transport.destroy', [$this->school, $route]))->assertSessionHas('status', fn (string $status) => str_starts_with($status, 'Students still ride Route A'));
    $this->actingAs($this->admin)->delete(route('school.transport.riders.destroy', [$this->school, $route, $rider]))->assertRedirect();
    $this->actingAs($this->admin)->delete(route('school.transport.destroy', [$this->school, $route]))->assertRedirect(route('school.transport.index', $this->school));
    expect($route->fresh())->toBeNull();
});

it('renews library loans and records lost books', function () {
    [$book, $loan] = inSchool($this->school, function () {
        $book = LibraryBook::query()->create(['title' => 'Arrow of God', 'copies' => 2]);

        return [$book, LibraryLoan::query()->create(['library_book_id' => $book->id, 'student_id' => $this->aisha->student->id, 'borrowed_on' => today()->subWeeks(3), 'due_on' => today()->subWeek()])];
    });

    $this->actingAs($this->librarian)->post(route('school.library.loans.renew', [$this->school, $loan]))->assertRedirect();
    expect($loan->fresh()->due_on->toDateString())->toBe(today()->addDays(14)->toDateString());

    $this->actingAs($this->librarian)->post(route('school.library.loans.lost', [$this->school, $loan]), ['fine' => '2,500'])->assertRedirect();
    expect($loan->fresh())->lost->toBeTrue()->fine->toBe(2_500_00)->returned_on->not->toBeNull()
        ->and($book->fresh()->copies)->toBe(1);

    $this->actingAs($this->librarian)->patch(route('school.library.books.update', [$this->school, $book]), ['title' => 'Arrow of God (2nd ed.)', 'copies' => 3])->assertSessionHasNoErrors();
    expect($book->fresh()->title)->toBe('Arrow of God (2nd ed.)');
});
