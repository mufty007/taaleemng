<?php

namespace Database\Seeders\Demo;

use App\Enums\BehaviourAction;
use App\Enums\BehaviourCategory;
use App\Enums\BehaviourKind;
use App\Enums\EnrolmentStatus;
use App\Enums\ExeatStatus;
use App\Enums\HostelGender;
use App\Enums\LessonNoteStatus;
use App\Enums\MessageChannel;
use App\Enums\MessageKind;
use App\Enums\MessageStatus;
use App\Enums\RideDirection;
use App\Enums\SickbayOutcome;
use App\Http\Controllers\School\LessonNoteController;
use App\Models\AcademicSession;
use App\Models\BehaviourRecord;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\ChatReaction;
use App\Models\ClassLevel;
use App\Models\ClassSubject;
use App\Models\Exeat;
use App\Models\Hostel;
use App\Models\HostelAllocation;
use App\Models\LessonNote;
use App\Models\LibraryBook;
use App\Models\LibraryLoan;
use App\Models\MessageLog;
use App\Models\ResultPin;
use App\Models\ResultPublication;
use App\Models\SchemeEntry;
use App\Models\School;
use App\Models\SickbayVisit;
use App\Models\Staff;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Term;
use App\Models\TransportRider;
use App\Models\TransportRoute;
use App\Models\User;
use App\Support\Chat\Chat;
use App\Support\Messaging\Sms\Sms;
use App\Support\Results\ReportCard;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * School life for a demo school: schemes of work and lesson notes, behaviour records, the
 * library, hostels, the school bus, staff chat and a log of messages sent to parents.
 */
final class DemoSchoolLife
{
    private const TOPICS = [
        'MTH' => ['Whole numbers and place value', 'Fractions', 'Decimals and percentages', 'Approximation and estimation', 'Indices', 'Algebraic expressions', 'Simple equations', 'Angles and lines', 'Plane shapes', 'Perimeter and area', 'Statistics: data collection', 'Revision'],
        'ENG' => ['Parts of speech: nouns', 'Pronouns and their uses', 'Comprehension: reading for details', 'Letter writing: informal', 'Verbs and tenses', 'Vowel sounds', 'Composition: narrative essay', 'Adjectives and adverbs', 'Summary writing', 'Prepositions', 'Letter writing: formal', 'Revision'],
    ];

    public function __construct(private int $schoolId, private NigerianPeople $people) {}

    /**
     * Schemes of work for Maths and English (JSS), and a term of a teacher's lesson notes.
     */
    public function lessonNotes(Staff $teacher, User $reviewer): void
    {
        $term = Term::current();

        if ($term === null) {
            return;
        }

        $levels = ClassLevel::query()->whereIn('name', ['JSS 1', 'JSS 2', 'JSS 3'])->get();
        $subjects = Subject::query()->whereIn('code', array_keys(self::TOPICS))->get();

        foreach ($subjects as $subject) {
            foreach ($levels as $level) {
                foreach (self::TOPICS[$subject->code] as $index => $topic) {
                    SchemeEntry::query()->create([
                        'subject_id' => $subject->id, 'class_level_id' => $level->id, 'term_sequence' => $term->sequence, 'week' => $index + 1,
                        'topic' => $topic, 'objectives' => 'By the end of the week, students should be able to explain and use: '.mb_strtolower($topic).'.',
                    ]);
                }
            }
        }

        $currentWeek = LessonNoteController::weekOf($term);
        $classSubjects = ClassSubject::query()->with(['subject', 'classArm'])->where('teacher_id', $teacher->id)->get()->filter(fn (ClassSubject $classSubject) => isset(self::TOPICS[$classSubject->subject->code]))->take(3);

        foreach ($classSubjects as $classSubject) {
            foreach (range(1, $currentWeek) as $week) {
                $topic = self::TOPICS[$classSubject->subject->code][$week - 1] ?? 'Revision';
                $status = match (true) {
                    $week === $currentWeek => LessonNoteStatus::Draft,
                    $week === $currentWeek - 1 => LessonNoteStatus::Submitted,
                    $week === 3 => LessonNoteStatus::Returned,
                    default => LessonNoteStatus::Approved,
                };
                $date = $term->starts_on->copy()->addWeeks($week - 1)->next(Carbon::TUESDAY);

                LessonNote::query()->create([
                    'class_subject_id' => $classSubject->id, 'term_id' => $term->id, 'week' => $week, 'lesson_date' => $date,
                    'topic' => $topic, 'duration_minutes' => 40,
                    'objectives' => "By the end of the lesson, students should be able to:\n1. Define ".mb_strtolower($topic).".\n2. Solve simple problems on it.",
                    'previous_knowledge' => 'Students have met the basic ideas in primary school.',
                    'materials' => 'Chalkboard, textbook, flash cards',
                    'introduction' => 'The teacher asks two questions to link the topic to everyday life in the market and at home.',
                    'presentation' => "Step 1: The teacher explains the idea with examples.\nStep 2: Students work examples in pairs.\nStep 3: The class corrects the work together.",
                    'evaluation' => 'Five short questions on the board.',
                    'summary' => 'The teacher sums up the main points.',
                    'assignment' => 'Exercise in the textbook, questions 1 to 5.',
                    'status' => $status,
                    'submitted_at' => $status === LessonNoteStatus::Draft ? null : $date->copy()->subDays(2)->setTime(18, 30),
                    'reviewed_by' => in_array($status, [LessonNoteStatus::Approved, LessonNoteStatus::Returned], true) ? $reviewer->id : null,
                    'reviewed_at' => in_array($status, [LessonNoteStatus::Approved, LessonNoteStatus::Returned], true) ? $date->copy()->subDay()->setTime(9, 0) : null,
                    'review_comment' => $status === LessonNoteStatus::Returned ? 'Please add more class activities to the presentation, and a clearer evaluation.' : null,
                    'created_by' => $teacher->user_id,
                ]);
            }
        }
    }

    /**
     * Merits and incidents across the term, some shared with parents.
     */
    public function behaviour(Collection $recorders): void
    {
        $term = Term::current();
        $students = $this->onRoll()->shuffle()->take(60)->values();

        if ($term === null || $students->isEmpty() || $recorders->isEmpty()) {
            return;
        }

        $stories = [
            [BehaviourKind::Merit, BehaviourCategory::Academic, 'Top score in the class test.'],
            [BehaviourKind::Merit, BehaviourCategory::Helpfulness, 'Helped a new student settle in and find the classes.'],
            [BehaviourKind::Merit, BehaviourCategory::Leadership, 'Led the class well as class captain this week.'],
            [BehaviourKind::Merit, BehaviourCategory::SportsArts, 'Won the 100m at the inter-house sports.'],
            [BehaviourKind::Merit, BehaviourCategory::GoodConduct, 'Returned money found in the playground to the office.'],
            [BehaviourKind::Incident, BehaviourCategory::Lateness, 'Came in after the assembly bell again.'],
            [BehaviourKind::Incident, BehaviourCategory::Uniform, 'Came to school without a tie and with the wrong sandals.'],
            [BehaviourKind::Incident, BehaviourCategory::Phone, 'Used a phone during the lesson.'],
            [BehaviourKind::Incident, BehaviourCategory::Disrespect, 'Was rude to a teacher when corrected.'],
            [BehaviourKind::Incident, BehaviourCategory::Fighting, 'Fought with another student at break.'],
        ];

        foreach ($students as $index => $student) {
            [$kind, $category, $description] = $stories[$index % count($stories)];
            $action = match ($category) {
                BehaviourCategory::Fighting => BehaviourAction::Suspension,
                BehaviourCategory::Disrespect => BehaviourAction::ParentsInvited,
                BehaviourCategory::Lateness, BehaviourCategory::Uniform => BehaviourAction::Warning,
                BehaviourCategory::Phone => BehaviourAction::Detention,
                default => null,
            };
            $day = today()->subDays($this->people->between(1, 50));
            $day = $day->lt($term->starts_on) ? $term->starts_on->copy()->addDays(3) : $day;

            BehaviourRecord::query()->create([
                'student_id' => $student->id, 'term_id' => $term->id, 'kind' => $kind, 'category' => $category,
                'points' => $category->points($kind), 'description' => $description, 'action' => $action,
                'action_until' => $action === BehaviourAction::Suspension ? $day->copy()->addDays(3) : null,
                'occurred_on' => $day, 'share_with_parents' => $kind === BehaviourKind::Merit || $this->people->chance(50),
                'recorded_by' => $recorders[$index % $recorders->count()]->id,
            ]);
        }

        // A late-comer with a habit, for the "three or more incidents" list.
        $habit = $students->first();
        foreach ([4, 9, 15] as $daysAgo) {
            BehaviourRecord::query()->create([
                'student_id' => $habit->id, 'term_id' => $term->id, 'kind' => BehaviourKind::Incident, 'category' => BehaviourCategory::Lateness,
                'points' => -1, 'description' => 'Late to school.', 'action' => BehaviourAction::Warning, 'occurred_on' => today()->subDays($daysAgo),
                'share_with_parents' => false, 'recorded_by' => $recorders->first()->id,
            ]);
        }

        if ($aisha = Student::query()->where('first_name', 'Aisha')->where('last_name', 'Bello')->first()) {
            BehaviourRecord::query()->create([
                'student_id' => $aisha->id, 'term_id' => $term->id, 'kind' => BehaviourKind::Merit, 'category' => BehaviourCategory::Academic,
                'points' => 3, 'description' => 'Best score in JSS 2 in the mid-term Mathematics test (48/50).', 'occurred_on' => today()->subDays(6),
                'share_with_parents' => true, 'recorded_by' => $recorders->first()->id,
            ]);
        }
    }

    /**
     * A library with textbooks and novels, books out on loan, some overdue.
     */
    public function library(User $librarian): void
    {
        $books = [
            ['Things Fall Apart', 'Chinua Achebe', 'Novel', 4], ['Arrow of God', 'Chinua Achebe', 'Novel', 2], ['The Lion and the Jewel', 'Wole Soyinka', 'Drama', 3],
            ['Purple Hibiscus', 'Chimamanda Ngozi Adichie', 'Novel', 3], ['The Concubine', 'Elechi Amadi', 'Novel', 2], ['Without a Silver Spoon', 'Eddie Iroh', 'Novel', 6],
            ['Eze Goes to School', 'Onuora Nzekwu', 'Novel', 5], ['Magana Jari Ce', 'Abubakar Imam', 'Novel', 2], ['New General Mathematics for JSS 1', 'M. F. Macrae', 'Textbook', 10],
            ['New General Mathematics for SSS 1', 'M. F. Macrae', 'Textbook', 8], ['Intensive English for JSS', 'O. Oluikpe', 'Textbook', 8], ['Modern Biology for SSS', 'S. T. Ramalingam', 'Textbook', 6],
            ['New School Chemistry', 'Osei Yaw Ababio', 'Textbook', 6], ['New School Physics', 'M. W. Anyakoha', 'Textbook', 5], ['Comprehensive Certificate Economics', 'J. U. Anyaele', 'Textbook', 4],
            ['Basic Science for JSS', 'STAN', 'Textbook', 8], ['Oxford Advanced Learner’s Dictionary', 'A. S. Hornby', 'Reference', 3], ['Atlas for Nigeria', 'Macmillan', 'Reference', 2],
            ['Tafsir al-Jalalayn (English)', 'Al-Mahalli & As-Suyuti', 'Islamic studies', 2], ['Holy Bible (KJV)', null, 'Religious studies', 4],
        ];

        $models = collect($books)->map(fn (array $book, int $index) => LibraryBook::query()->create([
            'title' => $book[0], 'author' => $book[1], 'category' => $book[2], 'copies' => $book[3], 'shelf' => chr(65 + intdiv($index, 5)).(($index % 5) + 1),
        ]));

        foreach ($this->onRoll()->shuffle()->take(28)->values() as $index => $student) {
            $book = $models[$index % $models->count()];
            $borrowed = today()->subDays($this->people->between(2, 30));
            $returned = $index % 3 === 0 ? $borrowed->copy()->addDays($this->people->between(3, 12)) : null;

            if ($returned === null && LibraryLoan::query()->where('library_book_id', $book->id)->whereNull('returned_on')->count() >= $book->copies) {
                continue;
            }

            LibraryLoan::query()->create([
                'library_book_id' => $book->id, 'student_id' => $student->id, 'borrowed_on' => $borrowed, 'due_on' => $borrowed->copy()->addDays(14),
                'returned_on' => $returned?->isFuture() ? null : $returned, 'issued_by' => $librarian->id, 'received_by' => $returned ? $librarian->id : null,
            ]);
        }
    }

    /**
     * Boys' and girls' hostels, with about a third of the senior students boarding.
     */
    public function hostels(?Staff $boysWarden, ?Staff $girlsWarden, User $by): void
    {
        $session = AcademicSession::current();

        if ($session === null) {
            return;
        }

        $houses = [
            HostelGender::Male->value => Hostel::query()->create(['name' => 'Aminu Kano House', 'gender' => HostelGender::Male, 'warden_id' => $boysWarden?->id]),
            HostelGender::Female->value => Hostel::query()->create(['name' => 'Queen Amina House', 'gender' => HostelGender::Female, 'warden_id' => $girlsWarden?->id]),
        ];

        foreach ($houses as $hostel) {
            foreach (range(1, 8) as $number) {
                $hostel->rooms()->create(['name' => 'Room '.$number, 'beds' => 6]);
            }
        }

        $seniors = $this->onRoll(['SSS 1', 'SSS 2', 'SSS 3']);
        $boarders = $seniors->filter(fn (Student $student) => ($student->first_name === 'Abubakar' && $student->last_name === 'Bello') || $this->people->chance(35));

        foreach ($boarders as $student) {
            $hostel = $houses[$student->gender->value] ?? null;
            $room = $hostel?->rooms()->withCount('occupants')->get()->first(fn ($room) => $room->occupants_count < $room->beds);

            if ($room === null) {
                continue;
            }

            HostelAllocation::query()->create([
                'hostel_room_id' => $room->id, 'student_id' => $student->id, 'academic_session_id' => $session->id,
                'allocated_on' => $session->starts_on, 'allocated_by' => $by->id,
            ]);
        }
    }

    /**
     * Three bus routes, with riders at their stops.
     */
    public function transport(): void
    {
        $session = AcademicSession::current();

        if ($session === null) {
            return;
        }

        $routes = collect([
            ['Route A: Wuse – Maitama', 'Toyota Hiace · ABJ 214 KT', 'Mallam Isa Danladi', '+2348036661122', '06:40', '15:10', 45_000, ['Wuse Market', 'Berger Junction', 'Maitama Roundabout', 'Ministers Hill']],
            ['Route B: Garki – Area 11', 'Toyota Coaster · ABJ 551 XY', 'Mr. Chukwuma Eze', '+2348057773344', '06:50', '15:15', 40_000, ['Area 1 Shopping Centre', 'Garki II', 'Area 11 Junction']],
            ['Route C: Gwarinpa', 'Toyota Hiace · ABJ 908 GW', 'Mr. Yusuf Bala', '+2348099995566', '06:20', '15:30', 55_000, ['1st Avenue', '3rd Avenue', '6th Avenue', 'Life Camp']],
        ])->map(fn (array $route) => TransportRoute::query()->create([
            'name' => $route[0], 'vehicle' => $route[1], 'driver_name' => $route[2], 'driver_phone' => $route[3],
            'morning_time' => $route[4], 'afternoon_time' => $route[5], 'fee' => $route[6] * 100, 'stops' => $route[7],
        ]));

        $riders = $this->onRoll()->filter(fn (Student $student) => $student->last_name === 'Bello' || $this->people->chance(14));

        foreach ($riders->values() as $index => $student) {
            $route = $student->last_name === 'Bello' ? $routes[0] : $routes[$index % $routes->count()];

            TransportRider::query()->create([
                'transport_route_id' => $route->id, 'student_id' => $student->id, 'academic_session_id' => $session->id,
                'stop' => $student->last_name === 'Bello' ? 'Berger Junction' : $this->people->pick($route->stops),
                'direction' => $this->people->chance(85) ? RideDirection::Both : RideDirection::Afternoon,
                'started_on' => $session->starts_on,
            ]);
        }
    }

    /**
     * Staff chat: #general and a few channels, direct messages, a thread and reactions.
     *
     * @param  array<string, User>  $staff  key => user (principal, bursar, teacher, admin, others)
     */
    public function chat(array $staff): void
    {
        $chat = app(Chat::class);
        $all = collect($staff)->values();
        $general = $chat->general($all->first());

        foreach ($all as $user) {
            $chat->join($general, $user);
        }

        $academics = ChatConversation::query()->create(['kind' => ChatConversation::CHANNEL, 'name' => 'academics', 'topic' => 'Schemes, lesson notes and results', 'created_by' => $staff['principal']->id]);
        $exams = ChatConversation::query()->create(['kind' => ChatConversation::CHANNEL, 'name' => 'exams', 'topic' => 'Exam timetable, invigilation and marking', 'created_by' => $staff['principal']->id]);
        $bursary = ChatConversation::query()->create(['kind' => ChatConversation::CHANNEL, 'name' => 'bursary', 'topic' => 'Fees and payments (private)', 'is_private' => true, 'created_by' => $staff['bursar']->id]);

        foreach ($all as $user) {
            $chat->join($academics, $user);
        }

        foreach ($all->take(6) as $user) {
            $chat->join($exams, $user);
        }

        foreach ([$staff['bursar'], $staff['proprietor'], $staff['principal']] as $user) {
            $chat->join($bursary, $user);
        }

        $say = function (ChatConversation $conversation, User $user, string $body, int $minutesAgo, ?ChatMessage $parent = null): ChatMessage {
            $at = now()->subMinutes($minutesAgo);
            $message = $conversation->messages()->create(['user_id' => $user->id, 'parent_id' => $parent?->id, 'body' => $body]);
            $message->timestamps = false;
            $message->forceFill(['created_at' => $at, 'updated_at' => $at])->save();

            if ($parent) {
                $parent->increment('reply_count');
                $parent->update(['last_reply_at' => $at]);
            }

            $conversation->update(['last_message_at' => $at]);

            return $message;
        };

        $p = $staff['principal'];
        $t = $staff['teacher'];
        $b = $staff['bursar'];
        $o = $staff['proprietor'];

        $welcome = $say($general, $o, 'Good morning everyone. Welcome back for the new term! 🎉 Staff briefing is at **7:30am** in the hall every Monday.', 60 * 50);
        $say($general, $p, 'Thank you ma. Form teachers, please take the register by 8:15am daily: parents now get an alert when a child is marked absent.', 60 * 49);
        $question = $say($general, $t, 'Is the inter-house sports still on Friday 2pm?', 60 * 26);
        $say($general, $p, 'Yes. All classes end by 1pm that day.', 60 * 25, $question);
        $say($general, $o, 'And please wear your house colours 🙂', 60 * 24, $question);
        $say($general, $b, 'Reminder: second instalment of fees is due this Friday. I will send the debtors list to form teachers.', 60 * 5);
        $say($academics, $p, 'Lesson notes for next week are due on **Friday by 4pm**. @'.$t->name.' thank you for submitting early.', 60 * 30);
        $say($academics, $t, 'Noted ma. The JSS 2 scheme for weeks 6 to 8 is now in the scheme of work page.', 60 * 29);
        $say($exams, $p, 'Draft exam timetable is up on the Exam timetable page. Please check for clashes before Wednesday.', 60 * 8);
        $say($exams, $t, 'Mathematics for JSS 2 and JSS 3 clash on Tuesday 9am, can we move JSS 3 to 11am?', 60 * 7);
        $say($bursary, $b, 'This week: ₦3.4m received, 41 families still owing above ₦100k. SMS reminders went out on Monday.', 60 * 3);
        $say($bursary, $o, 'Good work. Please call the top 10 families before Friday.', 60 * 2);

        $direct = $chat->direct([$p->id, $t->id], $p);
        $say($direct, $p, 'Please see me after the briefing about the JSS 2 maths results.', 60 * 4);
        $say($direct, $t, 'Okay ma, I will come by 10.', 60 * 3);

        foreach ([$p, $b, $t] as $user) {
            ChatReaction::query()->create(['chat_message_id' => $welcome->id, 'user_id' => $user->id, 'emoji' => '🎉']);
        }

        // Everyone has read #general up to the last day, so there is something unread.
        $general->members()->update(['last_read_message_id' => $question->id]);
    }

    /**
     * A recent log of messages sent to parents (receipts, absence alerts, behaviour notes, and
     * results only once a class's results are out). Only on channels the school can use: email
     * always, SMS only when the platform has SMS set up.
     */
    public function messageLog(User $bursar): void
    {
        $smsOn = Sms::configured();
        $school = School::query()->find($this->schoolId);
        $resultsOut = ResultPublication::query()->exists();
        $students = $this->onRoll()->load(['guardians', 'enrolments'])
            ->filter(fn (Student $student) => $student->guardians->isNotEmpty() && ($smsOn || filled($student->guardians->first()->email)))
            ->take(18)->values();

        foreach ($students as $index => $student) {
            $guardian = $student->guardians->first();
            [$kind, $subject] = match ($index % 3) {
                0 => [MessageKind::PaymentReceipt, "Payment received for {$student->fullName()}"],
                1 => [MessageKind::AbsenceAlert, "{$student->first_name} was marked absent today"],
                default => $resultsOut
                    ? [MessageKind::ResultsPublished, "{$student->first_name}’s results are out"]
                    : [MessageKind::Behaviour, "A note about {$student->first_name} from school"],
            };
            $email = filled($guardian->email);
            $failed = $index === 7;
            $at = now()->subHours($this->people->between(1, 240));
            $publishedTerm = $kind === MessageKind::ResultsPublished ? $this->latestPublishedTerm($student) : null;
            $link = $publishedTerm && $school ? ReportCard::link($school, $student, $publishedTerm) : null;

            $log = MessageLog::query()->create([
                'kind' => $kind, 'channel' => $email ? MessageChannel::Email : MessageChannel::Sms, 'student_id' => $student->id, 'guardian_id' => $guardian->id,
                'recipient' => $email ? $guardian->email : ltrim((string) $guardian->phone, '+'), 'recipient_name' => $guardian->fullName(),
                'subject' => $email ? $subject : null,
                'body' => $link && ! $email ? $subject.'. View: '.$link : $subject.'.',
                'action_text' => $link && $email ? 'Open the report card' : null,
                'action_url' => $link && $email ? $link : null,
                'status' => $failed || ($email && config('mail.default') === 'log') ? MessageStatus::Failed : MessageStatus::Sent,
                'error' => $failed ? ($email ? '550 5.1.1 The email account that you tried to reach does not exist.' : 'Insufficient balance') : (($email && config('mail.default') === 'log') ? 'Email is not set up on this server, so the message was not sent.' : null), 'units' => $email ? null : 1,
                'sent_by' => $kind === MessageKind::PaymentReceipt ? $bursar->id : null, 'sent_at' => $failed || ($email && config('mail.default') === 'log') ? null : $at,
            ]);
            $log->timestamps = false;
            $log->forceFill(['created_at' => $at, 'updated_at' => $at])->save();
        }
    }

    /**
     * Result-checker PIN cards: last session's third-term batch, mostly sold and used, and a
     * fresh batch for this term waiting for results to come out.
     */
    public function resultPins(User $bursar, string $shortCode): void
    {
        $current = Term::current();
        $lastTerm = Term::query()->whereHas('academicSession', fn ($query) => $query->where('is_current', false))->orderByDesc('academic_session_id')->orderByDesc('sequence')->first();

        if ($current === null || $lastTerm === null) {
            return;
        }

        $serial = 0;
        $make = function (int $count, Term $term, Carbon $madeAt, string $batch) use ($bursar, $shortCode, &$serial): Collection {
            return collect(range(1, $count))->map(function () use ($term, $madeAt, $batch, $bursar, $shortCode, &$serial): ResultPin {
                $pin = str_pad((string) random_int(0, 999_999_999_999), 12, '0', STR_PAD_LEFT);
                $card = ResultPin::query()->create([
                    'batch' => $batch, 'term_id' => $term->id, 'serial' => $shortCode.'-'.str_pad((string) ++$serial, 6, '0', STR_PAD_LEFT),
                    'pin_hash' => ResultPin::hashOf($pin), 'pin' => $pin, 'max_uses' => 3, 'created_by' => $bursar->id,
                ]);
                $card->forceFill(['created_at' => $madeAt, 'updated_at' => $madeAt])->saveQuietly();

                return $card;
            });
        };

        $soldOn = ($lastTerm->ends_on ?? today()->subMonths(4))->copy()->subDays(10)->setTime(10, 0);
        $sold = $make(40, $lastTerm, $soldOn, $soldOn->format('Y-m-d').' · 1');
        $students = $this->onRoll()->shuffle()->values();

        foreach ($sold->take(22) as $index => $card) {
            $student = $students[$index] ?? null;
            $firstUse = $soldOn->copy()->addDays($this->people->between(12, 30))->setTime($this->people->between(7, 21), $this->people->between(0, 59));
            $uses = $this->people->pick([1, 1, 1, 2, 2, 3]);

            $card->forceFill([
                'student_id' => $student?->id, 'uses' => $student ? $uses : 0,
                'first_used_at' => $student ? $firstUse : null, 'last_used_at' => $student ? $firstUse->copy()->addDays($uses - 1) : null,
            ])->saveQuietly();
        }
        $sold->last()->forceFill(['voided_at' => $soldOn->copy()->addDays(20)])->saveQuietly();

        $madeAt = today()->subWeek()->setTime(11, 30);
        $make(60, $current, $madeAt, $madeAt->format('Y-m-d').' · 1');
    }

    /**
     * Exeats for boarders: a couple out now (one late back), some approved for the weekend,
     * and a history of returns and a cancellation.
     */
    public function exeats(User $by): void
    {
        $boarders = Student::query()->whereHas('hostelAllocations', fn ($query) => $query->whereNull('vacated_on'))->with('guardians')->get()->shuffle()->values();
        $reasons = [
            ['Sister’s wedding', null], ['Hospital appointment', 'Lagos University Teaching Hospital'], ['Family emergency', null], ['Grandmother’s burial', null],
            ['Dental check-up', 'Smile Dental Clinic'], ['Mid-term visit home', null], ['Eye test and new glasses', null], ['Passport appointment', 'Immigration office, Ikoyi'],
        ];
        $plan = [
            ['status' => ExeatStatus::Out, 'leaves' => now()->subDays(2)->setTime(15, 0), 'back' => now()->subHours(5)],
            ['status' => ExeatStatus::Out, 'leaves' => now()->subDay()->setTime(14, 0), 'back' => now()->addDay()->setTime(17, 0)],
            ['status' => ExeatStatus::Approved, 'leaves' => now()->next(Carbon::FRIDAY)->setTime(14, 0), 'back' => now()->next(Carbon::FRIDAY)->addDays(2)->setTime(17, 0)],
            ['status' => ExeatStatus::Approved, 'leaves' => now()->addDays(3)->setTime(9, 0), 'back' => now()->addDays(3)->setTime(16, 0)],
            ['status' => ExeatStatus::Returned, 'leaves' => now()->subDays(9)->setTime(14, 0), 'back' => now()->subDays(7)->setTime(17, 0)],
            ['status' => ExeatStatus::Returned, 'leaves' => now()->subDays(16)->setTime(14, 0), 'back' => now()->subDays(14)->setTime(17, 0)],
            ['status' => ExeatStatus::Returned, 'leaves' => now()->subDays(23)->setTime(8, 0), 'back' => now()->subDays(23)->setTime(15, 0)],
            ['status' => ExeatStatus::Cancelled, 'leaves' => now()->subDays(5)->setTime(14, 0), 'back' => now()->subDays(3)->setTime(17, 0)],
        ];

        foreach ($plan as $index => $exeat) {
            $student = $boarders[$index] ?? null;

            if ($student === null) {
                return;
            }

            $guardian = $student->guardians->first();
            [$reason, $destination] = $reasons[$index % count($reasons)];
            $approvedAt = $exeat['leaves']->copy()->subDays($this->people->between(1, 3))->setTime(10, 15);
            $record = Exeat::query()->create([
                'student_id' => $student->id, 'reason' => $reason, 'destination' => $destination ?? 'Home',
                'collected_by' => $guardian?->fullName() ?? 'Parent', 'collector_relationship' => $guardian?->relationship->label(), 'collector_phone' => $guardian?->phone,
                'leaves_at' => $exeat['leaves'], 'returns_by' => $exeat['back'], 'status' => $exeat['status'], 'approved_by' => $by->id,
                'departed_at' => in_array($exeat['status'], [ExeatStatus::Out, ExeatStatus::Returned], true) ? $exeat['leaves']->copy()->addMinutes(20) : null,
                'returned_at' => $exeat['status'] === ExeatStatus::Returned ? $exeat['back']->copy()->subMinutes($this->people->between(10, 90)) : null,
                'cancelled_at' => $exeat['status'] === ExeatStatus::Cancelled ? $exeat['leaves']->copy()->subDay() : null,
            ]);
            $record->forceFill(['created_at' => $approvedAt, 'updated_at' => $exeat['status'] === ExeatStatus::Returned ? $exeat['back'] : $approvedAt])->saveQuietly();
        }
    }

    /**
     * Five weeks of sickbay visits: headaches, malaria, stomach aches and sports knocks.
     */
    public function sickbay(User $nurse): void
    {
        $complaints = [
            ['Headache', null, 'Rested in the sickbay', 'Paracetamol 500mg', SickbayOutcome::BackToClass],
            ['Fever and body aches', [37.8, 39.2], 'Tepid sponging, fluids', 'Paracetamol 500mg', SickbayOutcome::SentHome],
            ['Suspected malaria', [38.0, 39.5], 'Rapid test positive, fluids', 'Artemether-lumefantrine (first dose)', SickbayOutcome::SentHome],
            ['Stomach ache', null, 'Rested, warm water', null, SickbayOutcome::Rested],
            ['Cut on the knee from football', null, 'Cleaned and dressed', 'Antiseptic', SickbayOutcome::BackToClass],
            ['Menstrual cramps', null, 'Hot water bottle, rest', 'Ibuprofen 200mg', SickbayOutcome::Rested],
            ['Cough and catarrh', [37.2, 37.9], 'Steam inhalation', 'Vitamin C', SickbayOutcome::BackToClass],
            ['Asthma attack during PE', null, 'Own inhaler, sat upright, observed', 'Salbutamol inhaler', SickbayOutcome::Referred],
            ['Toothache', null, 'Salt-water rinse', 'Paracetamol 500mg', SickbayOutcome::BackToClass],
            ['Felt faint at assembly', null, 'Lay down, given water and biscuits', null, SickbayOutcome::Rested],
        ];
        $students = $this->onRoll()->shuffle()->values();

        foreach (range(0, 27) as $index) {
            $student = $students[$index % max(1, $students->count())] ?? null;
            $visitedAt = now()->subDays($this->people->between(0, 34))->setTime($this->people->between(8, 14), $this->people->pick([5, 15, 20, 35, 40, 50]));

            if ($student === null || $visitedAt->isFuture() || $visitedAt->isWeekend()) {
                continue;
            }

            [$complaint, $fever, $treatment, $medication, $outcome] = $complaints[$this->people->between(0, count($complaints) - 1)];
            $sentHome = in_array($outcome, [SickbayOutcome::SentHome, SickbayOutcome::Referred], true);

            SickbayVisit::query()->create([
                'student_id' => $student->id, 'visited_at' => $visitedAt, 'complaint' => $complaint,
                'temperature' => $fever ? round($fever[0] + ($fever[1] - $fever[0]) * $this->people->between(0, 10) / 10, 1) : ($this->people->chance(50) ? $this->people->pick([36.5, 36.7, 36.8, 37.0]) : null),
                'treatment' => $treatment, 'medication' => $medication, 'outcome' => $outcome,
                'parent_notified' => $sentHome || $this->people->chance(20), 'attended_by' => $nurse->id,
                'notes' => $sentHome ? 'Collected by a parent.' : null,
            ]);
        }
    }

    /**
     * The newest term whose class results are out for this student.
     */
    private function latestPublishedTerm(Student $student): ?Term
    {
        $enrolments = $student->enrolments;

        if ($enrolments->isEmpty()) {
            return null;
        }

        $publication = ResultPublication::query()
            ->whereIn('class_arm_id', $enrolments->pluck('class_arm_id'))
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->get()
            ->first(function (ResultPublication $publication) use ($enrolments): bool {
                $term = Term::query()->find($publication->term_id);

                return $term !== null && $enrolments->contains(
                    fn ($enrolment): bool => (int) $enrolment->class_arm_id === (int) $publication->class_arm_id
                        && (int) $enrolment->academic_session_id === (int) $term->academic_session_id,
                );
            });

        return $publication === null ? null : Term::query()->with('academicSession')->find($publication->term_id);
    }

    /**
     * Students on roll this session, optionally in some class levels.
     *
     * @param  list<string>  $levels
     * @return Collection<int, Student>
     */
    private function onRoll(array $levels = []): Collection
    {
        $session = AcademicSession::current();

        return Student::query()
            ->whereHas('enrolments', fn ($query) => $query->where('academic_session_id', $session->id ?? 0)->where('status', '!=', EnrolmentStatus::Withdrawn)
                ->when($levels, fn ($query) => $query->whereHas('classArm.level', fn ($query) => $query->whereIn('name', $levels))))
            ->orderBy('id')
            ->get();
    }
}
