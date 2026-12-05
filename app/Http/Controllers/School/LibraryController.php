<?php

namespace App\Http\Controllers\School;

use App\Enums\StaffStatus;
use App\Http\Controllers\Controller;
use App\Models\LibraryBook;
use App\Models\LibraryLoan;
use App\Models\Staff;
use App\Models\Student;
use App\Models\Subject;
use App\Support\Messaging\ParentMessages;
use App\Support\Money;
use App\Support\People\StudentPicker;
use App\Support\Tenancy\TenantRule;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The school library: the catalogue with copies on the shelf, lending to students and
 * staff, returns (with an optional fine), and reminders to parents about overdue books.
 */
class LibraryController extends Controller
{
    /** Days a book is lent for unless the librarian picks another date. */
    public const LOAN_DAYS = 14;

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q'));

        $books = LibraryBook::query()
            ->with('subject')
            ->withCount(['openLoans as on_loan_count'])
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('title', 'like', '%'.addcslashes($search, '%_\\').'%')
                ->orWhere('author', 'like', '%'.addcslashes($search, '%_\\').'%')
                ->orWhere('isbn', 'like', '%'.addcslashes($search, '%_\\').'%')))
            ->when(filled($request->query('category')), fn (Builder $query) => $query->where('category', $request->query('category')))
            ->orderBy('title')
            ->paginate(30, pageName: 'books')
            ->withQueryString();

        $onLoan = LibraryLoan::query()->with(['book', 'student.currentEnrolment.classArm.level', 'staff'])->whereNull('returned_on')->orderBy('due_on')->get();

        return view('school.library.index', [
            'books' => $books,
            'search' => $search,
            'categories' => LibraryBook::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
            'onLoan' => $onLoan,
            'returned' => LibraryLoan::query()->with(['book', 'student', 'staff'])->whereNotNull('returned_on')->latest('returned_on')->latest('id')->limit(40)->get(),
            'stats' => [
                'titles' => LibraryBook::query()->count(),
                'copies' => (int) LibraryBook::query()->sum('copies'),
                'onLoan' => $onLoan->count(),
                'overdue' => $onLoan->filter->isOverdue()->count(),
            ],
            'subjects' => Subject::query()->orderBy('name')->pluck('name', 'id')->all(),
            'bookOptions' => LibraryBook::query()->withCount(['openLoans as on_loan_count'])->orderBy('title')->get()
                ->filter(fn (LibraryBook $book) => $book->available() > 0)
                ->mapWithKeys(fn (LibraryBook $book) => [$book->ulid => $book->title.($book->author ? ' · '.$book->author : '').' ('.$book->available().' left)'])->all(),
            'studentOptions' => StudentPicker::options($request->user()),
            'staffOptions' => Staff::query()->where('status', StaffStatus::Active)->orderBy('last_name')->get()->mapWithKeys(fn (Staff $staff) => [$staff->id => $staff->fullName()])->all(),
        ]);
    }

    public function storeBook(Request $request): RedirectResponse
    {
        $data = $this->validateBook($request);
        $book = LibraryBook::query()->create($data);

        activity('library')->performedOn($book)->log("added “{$book->title}” ({$book->copies} ".str('copy')->plural($book->copies).') to the library');

        return back()->with('status', "“{$book->title}” added.");
    }

    public function updateBook(Request $request, LibraryBook $book): RedirectResponse
    {
        $data = $this->validateBook($request);
        $onLoan = $book->openLoans()->count();

        if ($data['copies'] < $onLoan) {
            return back()->withErrors(['copies' => "{$onLoan} copies are out on loan, so there must be at least {$onLoan}."], 'book');
        }

        $book->update($data);

        return back()->with('status', "“{$book->title}” saved.");
    }

    public function destroyBook(LibraryBook $book): RedirectResponse
    {
        if ($book->openLoans()->exists()) {
            return back()->with('status', 'Copies of this book are out on loan. Take them back first.');
        }

        $book->delete();

        return back()->with('status', "“{$book->title}” removed from the catalogue.");
    }

    /**
     * Lend a copy to a student or a member of staff.
     */
    public function lend(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('loan', [
            'book' => ['required', 'string'],
            'borrower' => ['required', Rule::in(['student', 'staff'])],
            'student' => ['nullable', 'required_if:borrower,student', 'string'],
            'staff_id' => ['nullable', 'required_if:borrower,staff', 'integer', TenantRule::exists('staff')],
            'due_on' => ['required', 'date', 'after_or_equal:today'],
        ], ['student.required_if' => 'Choose the student.', 'staff_id.required_if' => 'Choose the member of staff.']);

        $book = LibraryBook::query()->withCount(['openLoans as on_loan_count'])->where('ulid', $data['book'])->firstOrFail();

        if ($book->available() < 1) {
            return back()->withErrors(['book' => 'Every copy of this book is out on loan.'], 'loan')->withInput();
        }

        $student = $data['borrower'] === 'student' ? Student::query()->where('ulid', $data['student'])->firstOrFail() : null;
        $loan = LibraryLoan::query()->create([
            'library_book_id' => $book->id,
            'student_id' => $student?->id,
            'staff_id' => $data['borrower'] === 'staff' ? $data['staff_id'] : null,
            'borrowed_on' => today(),
            'due_on' => $data['due_on'],
            'issued_by' => $request->user()->id,
        ]);

        return back()->with('status', "“{$book->title}” lent to {$loan->load(['student', 'staff'])->borrowerName()}, due back ".$loan->due_on->format('l j F').'.');
    }

    public function return(Request $request, LibraryLoan $loan): RedirectResponse
    {
        abort_if($loan->returned_on !== null, 409, 'This book has already been returned.');

        $data = $request->validate([
            'fine' => ['nullable', 'string', 'max:20', 'regex:/^[₦\s\d,]*(\.\d{1,2})?$/u'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $loan->update([
            'returned_on' => today(),
            'fine' => filled($data['fine'] ?? null) ? Money::toKobo((string) $data['fine']) : 0,
            'notes' => $data['notes'] ?? null,
            'received_by' => $request->user()->id,
        ]);

        return back()->with('status', "“{$loan->book->title}” returned by {$loan->borrowerName()}.");
    }

    /**
     * Lend the book for another LOAN_DAYS, from today or from the current due date if later.
     */
    public function renew(LibraryLoan $loan): RedirectResponse
    {
        abort_if($loan->returned_on !== null, 409, 'This book has already been returned.');

        $from = $loan->due_on->isAfter(today()) ? $loan->due_on->copy() : today();
        $loan->update(['due_on' => $from->addDays(self::LOAN_DAYS)]);

        return back()->with('status', "“{$loan->book->title}” renewed for {$loan->borrowerName()}, now due ".$loan->due_on->format('l j F').'.');
    }

    /**
     * The borrower lost the book: the loan ends with an optional charge, and the
     * catalogue has one copy fewer.
     */
    public function lost(Request $request, LibraryLoan $loan): RedirectResponse
    {
        abort_if($loan->returned_on !== null, 409, 'This book has already been returned.');

        $data = $request->validate([
            'fine' => ['nullable', 'string', 'max:20', 'regex:/^[₦\s\d,]*(\.\d{1,2})?$/u'],
        ]);

        DB::transaction(function () use ($loan, $data, $request): void {
            $loan->update([
                'returned_on' => today(),
                'lost' => true,
                'fine' => filled($data['fine'] ?? null) ? Money::toKobo((string) $data['fine']) : 0,
                'notes' => 'Lost',
                'received_by' => $request->user()->id,
            ]);
            $loan->book()->where('copies', '>', 0)->decrement('copies');
        });

        activity('library')->performedOn($loan->book)->log("recorded “{$loan->book->title}” as lost by {$loan->borrowerName()}");

        return back()->with('status', "“{$loan->book->title}” recorded as lost. The catalogue has one copy fewer.");
    }

    /**
     * Remind the parents of students with overdue books.
     */
    public function remind(ParentMessages $messages, Request $request): RedirectResponse
    {
        $sent = 0;

        LibraryLoan::query()->with(['book', 'student'])->whereNull('returned_on')->whereNotNull('student_id')->where('due_on', '<', today())->get()
            ->each(function (LibraryLoan $loan) use ($messages, $request, &$sent): void {
                $sent += $messages->libraryOverdue($loan, $request->user());
            });

        return back()->with('status', $sent > 0 ? "Reminded {$sent} ".str('parent')->plural($sent).'.' : 'No reminders sent: no overdue books, or the parents were already reminded.');
    }

    /**
     * @return array{title: string, author: ?string, isbn: ?string, publisher: ?string, category: ?string, subject_id: ?int, shelf: ?string, copies: int}
     */
    private function validateBook(Request $request): array
    {
        return $request->validateWithBag('book', [
            'title' => ['required', 'string', 'max:200'],
            'author' => ['nullable', 'string', 'max:150'],
            'isbn' => ['nullable', 'string', 'max:20'],
            'publisher' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:60'],
            'subject_id' => ['nullable', 'integer', TenantRule::exists('subjects')],
            'shelf' => ['nullable', 'string', 'max:30'],
            'copies' => ['required', 'integer', 'between:1,999'],
        ]);
    }
}
