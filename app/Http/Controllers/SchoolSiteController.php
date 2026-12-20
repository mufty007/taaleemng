<?php

namespace App\Http\Controllers;

use App\Enums\ClassSection;
use App\Models\AcademicSession;
use App\Models\ClassLevel;
use App\Models\Hostel;
use App\Models\School;
use App\Models\SchoolSetting;
use App\Models\Term;
use App\Support\Finance\FeeStatement;
use App\Support\Schools\SchoolSite;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * A school's public web page: who they are, the classes they run, how to apply, where to
 * check results and how to get in touch. Hidden until the school publishes it; until then
 * the school's own admins can preview it.
 */
class SchoolSiteController extends Controller
{
    private const SECTION_ICONS = [
        'nursery' => 'baby',
        'primary' => 'pencil',
        'junior' => 'book-open',
        'senior' => 'graduation-cap',
        'islamiyya' => 'moon-star',
    ];

    public function show(Request $request, CurrentSchool $currentSchool): View
    {
        $school = $currentSchool->getOrFail();
        $site = SchoolSite::current();
        $preview = ! $site->published && (bool) $request->user()?->can('school.manage');

        abort_if(in_array('web-page', $school->modulesOff(), true) || (! $site->published && ! $preview), 404);

        $sections = $this->sections();
        $admissionsSession = SchoolSetting::valueFor('admissions_open') ? AcademicSession::forAdmissions() : null;

        return view('public.school-site', [
            'school' => $school,
            'site' => $site,
            'preview' => $preview,
            'sections' => $sections,
            'admissionsSession' => $admissionsSession,
            'term' => Term::current(),
            'facts' => $this->facts($school, $site, $sections),
            'onlinePayments' => FeeStatement::offersLiveOnlinePayment(),
        ]);
    }

    /**
     * The school's sections and their classes, in school order.
     *
     * @return Collection<int, array{label: string, icon: string, levels: list<string>}>
     */
    private function sections(): Collection
    {
        $order = array_column(ClassSection::cases(), 'value');

        return ClassLevel::query()->orderBy('position')->get()
            ->groupBy(fn (ClassLevel $level) => $level->section->value)
            ->sortBy(fn (Collection $levels, string $section) => array_search($section, $order, true))
            ->map(fn (Collection $levels, string $section) => [
                'label' => ClassSection::from($section)->label(),
                'icon' => self::SECTION_ICONS[$section] ?? 'book-open',
                'levels' => $levels->pluck('name')->all(),
            ])
            ->values();
    }

    /**
     * Short facts under the hero: founded, classes, day or boarding, location.
     *
     * @param  Collection<int, array{label: string, icon: string, levels: list<string>}>  $sections
     * @return array<string, string>
     */
    private function facts(School $school, SchoolSite $site, Collection $sections): array
    {
        $levels = $sections->pluck('levels')->flatten();
        $boarding = ! in_array('hostel', $school->modulesOff(), true) && Hostel::query()->exists();

        return array_filter([
            'Founded' => $site->founded ? (string) $site->founded : null,
            'Classes' => $levels->isEmpty() ? null : ($levels->count() > 1 ? $levels->first().' to '.$levels->last() : $levels->first()),
            'School type' => $boarding ? 'Day and boarding' : 'Day school',
            'Location' => $school->lga ?: $school->state,
        ]);
    }
}
