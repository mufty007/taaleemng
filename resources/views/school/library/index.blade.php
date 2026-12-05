<x-layouts.app title="Library">
    <x-page-header kicker="School life" title="Library" description="The catalogue, books out on loan and returns. Students and staff can borrow.">
        <x-slot:actions>
            @if ($stats['overdue'] > 0)
                <form method="POST" action="{{ route('school.library.remind') }}" data-confirm="Parents of students with overdue books get a reminder (at most once a week per book)." data-confirm-title="Remind parents?" data-confirm-action="Remind" data-confirm-tone="brand">
                    @csrf
                    <x-button variant="secondary" icon="bell-ring">Remind overdue</x-button>
                </form>
            @endif
            <x-button variant="secondary" icon="book-plus" type="button" x-data x-on:click="$dispatch('open-drawer', 'new-book')">Add a book</x-button>
            <x-button variant="brand" icon="book-up" type="button" x-data x-on:click="$dispatch('open-drawer', 'lend-book')">Lend a book</x-button>
        </x-slot:actions>
    </x-page-header>

    <section class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat-card label="Titles" :value="number_format($stats['titles'])" icon="library" />
        <x-stat-card label="Copies" :value="number_format($stats['copies'])" icon="book-copy" tone="sky" />
        <x-stat-card label="On loan" :value="number_format($stats['onLoan'])" icon="book-up" tone="gold" />
        <x-stat-card label="Overdue" :value="number_format($stats['overdue'])" icon="book-x" tone="danger" />
    </section>

    <x-tabs :tabs="['books' => ['label' => 'Books', 'count' => $stats['titles']], 'loans' => ['label' => 'On loan', 'count' => $stats['onLoan']], 'returned' => 'Returned']" label="Library">
        <x-tab name="books">
            <form method="GET" class="mb-3 flex flex-wrap gap-2" x-data>
                <input type="search" name="q" value="{{ $search }}" class="field min-w-[220px] flex-1 bg-white py-2" placeholder="Search title, author or ISBN…" aria-label="Search books">
                <select name="category" class="field w-auto bg-white py-2" x-on:change="$el.form.requestSubmit()" aria-label="Category">
                    <option value="">All categories</option>
                    @foreach ($categories as $category)<option value="{{ $category }}" @selected(request('category') === $category)>{{ $category }}</option>@endforeach
                </select>
            </form>
            <x-card :padding="false">
                @forelse ($books as $book)
                    <div class="flex flex-wrap items-center gap-3 border-b border-line px-5 py-3 last:border-b-0" x-data="{ editing: false }">
                        <span class="grid size-10 flex-none place-items-center rounded-xl bg-brand-50 text-brand-600"><x-lucide-book-open class="size-5" aria-hidden="true" /></span>
                        <div class="min-w-0 flex-1">
                            <div class="font-semibold">{{ $book->title }}</div>
                            <div class="text-sm text-muted">{{ collect([$book->author, $book->category, $book->subject?->name, $book->shelf ? 'Shelf '.$book->shelf : null])->filter()->join(' · ') }}</div>
                        </div>
                        <x-badge :tone="$book->available() > 0 ? 'naija' : 'gold'">{{ $book->available() }} of {{ $book->copies }} in</x-badge>
                        <button type="button" class="grid size-8 place-items-center rounded-lg text-muted hover:bg-chip hover:text-ink" x-on:click="editing = ! editing" aria-label="Edit {{ $book->title }}"><x-lucide-pencil class="size-4" aria-hidden="true" /></button>
                        <form method="POST" action="{{ route('school.library.books.update', $book) }}" class="grid w-full grid-cols-2 gap-3 rounded-xl bg-canvas p-3 sm:grid-cols-4" x-show="editing" x-cloak>
                            @csrf
                            @method('PATCH')
                            <div class="col-span-2"><x-field label="Title" name="title" :id="'title-'.$book->id" :value="$book->title" required /></div>
                            <div class="col-span-2"><x-field label="Author" name="author" :id="'author-'.$book->id" :value="$book->author" /></div>
                            <x-field label="Copies" name="copies" type="number" min="1" max="999" :id="'copies-'.$book->id" :value="$book->copies" required />
                            <x-field label="Shelf" name="shelf" :id="'shelf-'.$book->id" :value="$book->shelf" />
                            <x-field label="Category" name="category" :id="'category-'.$book->id" :value="$book->category" list="library-categories" />
                            <x-select-field label="Subject" name="subject_id" :id="'subject-'.$book->id" :options="$subjects" :value="$book->subject_id" placeholder="None" />
                            <x-field label="ISBN" name="isbn" :id="'isbn-'.$book->id" :value="$book->isbn" />
                            <x-field label="Publisher" name="publisher" :id="'publisher-'.$book->id" :value="$book->publisher" />
                            <div class="col-span-2 self-end"><x-button size="sm" variant="brand" icon="check">Save book</x-button></div>
                        </form>
                        <form method="POST" action="{{ route('school.library.books.destroy', $book) }}" data-confirm="“{{ $book->title }}” will be removed from the catalogue." data-confirm-title="Remove this book?" data-confirm-action="Remove">
                            @csrf
                            @method('DELETE')
                            <button class="grid size-8 place-items-center rounded-lg text-muted hover:bg-danger-50 hover:text-danger" aria-label="Remove {{ $book->title }}"><x-lucide-trash-2 class="size-4" aria-hidden="true" /></button>
                        </form>
                    </div>
                @empty
                    <x-empty-state icon="library" title="{{ $search ? 'No books match' : 'The catalogue is empty' }}" body="Add each title once with the number of copies on the shelf." />
                @endforelse
                @if ($books->hasPages())<div class="border-t border-line px-5 py-4">{{ $books->links() }}</div>@endif
            </x-card>
        </x-tab>

        <x-tab name="loans">
            <x-card :padding="false">
                @forelse ($onLoan as $loan)
                    <div class="flex flex-wrap items-center gap-3 border-b border-line px-5 py-3 last:border-b-0" x-data="{ open: false }">
                        <div class="min-w-0 flex-1">
                            <div class="font-semibold">{{ $loan->book->title }}</div>
                            <div class="text-sm text-muted">{{ $loan->borrowerName() }}{{ $loan->student?->currentEnrolment ? ' · '.$loan->student->currentEnrolment->classArm->displayName() : ($loan->staff ? ' · staff' : '') }} · since {{ $loan->borrowed_on->format('j M') }}</div>
                        </div>
                        @if ($loan->isOverdue())
                            <x-badge tone="danger">{{ $loan->daysOverdue() }} {{ str('day')->plural($loan->daysOverdue()) }} overdue</x-badge>
                        @else
                            <x-badge tone="sky">Due {{ $loan->due_on->format('j M') }}</x-badge>
                        @endif
                        <form method="POST" action="{{ route('school.library.loans.return', $loan) }}" class="flex items-center gap-2">
                            @csrf
                            @if ($loan->isOverdue())
                                <input type="text" name="fine" class="field w-24 py-1.5 text-sm" placeholder="Fine ₦" inputmode="decimal" aria-label="Fine">
                            @endif
                            <x-button size="sm" variant="secondary" icon="book-down">Returned</x-button>
                        </form>
                        <form method="POST" action="{{ route('school.library.loans.renew', $loan) }}">
                            @csrf
                            <x-button size="sm" variant="ghost" icon="repeat-2">Renew</x-button>
                        </form>
                        <x-button size="sm" variant="ghost" icon="book-x" type="button" x-on:click="open = ! open">Lost</x-button>
                        <form method="POST" action="{{ route('school.library.loans.lost', $loan) }}" class="flex w-full flex-wrap items-center gap-2 rounded-xl bg-danger-50 p-3 text-sm" x-show="open" x-cloak>
                            @csrf
                            <span class="flex-1">Record “{{ $loan->book->title }}” as lost? The catalogue loses one copy.</span>
                            <input type="text" name="fine" class="field w-32 bg-white py-1.5 text-sm" placeholder="Charge ₦" inputmode="decimal" aria-label="Replacement charge">
                            <x-button size="sm" variant="secondary">Record as lost</x-button>
                        </form>
                    </div>
                @empty
                    <x-empty-state icon="book-up" title="No books out" />
                @endforelse
            </x-card>
        </x-tab>

        <x-tab name="returned">
            <x-card :padding="false">
                @forelse ($returned as $loan)
                    <div class="flex flex-wrap items-center gap-3 border-b border-line px-5 py-3 text-sm last:border-b-0">
                        <span class="min-w-0 flex-1"><span class="font-semibold">{{ $loan->book->title }}</span> <span class="text-muted">· {{ $loan->borrowerName() }}</span></span>
                        <span class="text-muted">{{ $loan->borrowed_on->format('j M') }} – {{ $loan->returned_on->format('j M') }}</span>
                        @if ($loan->lost)<x-badge tone="danger">Lost</x-badge>@endif
                        @if ($loan->fine > 0)<x-badge tone="gold">{{ $loan->lost ? 'Charge' : 'Fine' }} {{ \App\Support\Money::format($loan->fine) }}</x-badge>@endif
                    </div>
                @empty
                    <x-empty-state icon="book-down" title="Nothing returned yet" />
                @endforelse
            </x-card>
        </x-tab>
    </x-tabs>

    <x-drawer name="new-book" title="Add a book" :show="$errors->book->isNotEmpty()">
        <form method="POST" action="{{ route('school.library.books.store') }}" class="flex flex-col gap-4" id="new-book-form">
            @csrf
            <x-field label="Title" name="title" bag="book" required />
            <x-field label="Author" name="author" bag="book" />
            <div class="grid grid-cols-2 gap-4">
                <x-field label="Copies" name="copies" type="number" min="1" max="999" value="1" bag="book" required />
                <x-field label="Shelf" name="shelf" bag="book" placeholder="e.g. B3" />
            </div>
            <x-field label="Category" name="category" bag="book" list="library-categories" placeholder="e.g. Textbook, Novel, Reference" />
            <datalist id="library-categories">@foreach ($categories->merge(['Textbook', 'Novel', 'Reference', 'Islamic studies'])->unique() as $category)<option value="{{ $category }}"></option>@endforeach</datalist>
            <x-select-field label="Subject" name="subject_id" :options="$subjects" placeholder="None" bag="book" />
            <div class="grid grid-cols-2 gap-4">
                <x-field label="ISBN" name="isbn" bag="book" />
                <x-field label="Publisher" name="publisher" bag="book" />
            </div>
        </form>
        <x-slot:footer><x-button variant="brand" icon="check" form="new-book-form">Add book</x-button></x-slot:footer>
    </x-drawer>

    <x-drawer name="lend-book" title="Lend a book" :show="$errors->loan->isNotEmpty()">
        <form method="POST" action="{{ route('school.library.lend') }}" class="flex flex-col gap-4" id="lend-book-form" x-data="{ borrower: @js(old('borrower', 'student')) }">
            @csrf
            <x-select-field label="Book" name="book" :options="$bookOptions" placeholder="Choose a book on the shelf" bag="loan" required />
            <div class="grid grid-cols-2 gap-2" role="radiogroup" aria-label="Borrower">
                <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-line px-3 py-2.5 text-sm font-semibold has-checked:border-brand-600 has-checked:bg-brand-50"><input type="radio" name="borrower" value="student" x-model="borrower" class="accent-brand-600"> Student</label>
                <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-line px-3 py-2.5 text-sm font-semibold has-checked:border-brand-600 has-checked:bg-brand-50"><input type="radio" name="borrower" value="staff" x-model="borrower" class="accent-brand-600"> Staff</label>
            </div>
            <div class="flex flex-col gap-1.5" x-show="borrower === 'student'">
                <label for="loan-student" class="text-sm font-semibold">Student</label>
                <select id="loan-student" name="student" class="field">
                    <option value="">Choose a student</option>
                    @foreach ($studentOptions as $class => $students)
                        <optgroup label="{{ $class }}">@foreach ($students as $ulid => $name)<option value="{{ $ulid }}">{{ $name }}</option>@endforeach</optgroup>
                    @endforeach
                </select>
                @error('student', 'loan')<p class="m-0 text-[13px] font-medium text-danger">{{ $message }}</p>@enderror
            </div>
            <div x-show="borrower === 'staff'" x-cloak><x-select-field label="Member of staff" name="staff_id" :options="$staffOptions" placeholder="Choose" bag="loan" /></div>
            <x-field label="Due back" name="due_on" type="date" :value="today()->addDays(\App\Http\Controllers\School\LibraryController::LOAN_DAYS)->toDateString()" bag="loan" required />
        </form>
        <x-slot:footer><x-button variant="brand" icon="book-up" form="lend-book-form">Lend</x-button></x-slot:footer>
    </x-drawer>
</x-layouts.app>
