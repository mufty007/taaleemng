<?php

namespace App\Http\Controllers;

use App\Enums\ClassSection;
use App\Models\AcademicSession;
use App\Models\ClassLevel;
use App\Models\SchoolSetting;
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
    public function show(Request $request, CurrentSchool $currentSchool): View
    {
        $school = $currentSchool->getOrFail();
        $site = SchoolSite::current();
        $preview = ! $site->published && (bool) $request->user()?->can('school.manage');

        abort_if(in_array('web-page', $school->modulesOff(), true) || (! $site->published && ! $preview), 404);

        return view('public.school-site', [
            'school' => $school,
            'site' => $site,
            'preview' => $preview,
            'sections' => $this->sections(),
            'admissionsOpen' => SchoolSetting::valueFor('admissions_open') && AcademicSession::forAdmissions() !== null,
        ]);
    }

    /**
     * The school's sections and the classes in each, e.g. "Primary" => ["Primary 1", …].
     *
     * @return Collection<string, list<string>>
     */
    private function sections(): Collection
    {
        return ClassLevel::query()->orderBy('position')->get()
            ->groupBy(fn (ClassLevel $level) => $level->section->value)
            ->sortBy(fn (Collection $levels, string $section) => array_search($section, array_column(ClassSection::cases(), 'value'), true))
            ->mapWithKeys(fn (Collection $levels, string $section) => [ClassSection::from($section)->label() => $levels->pluck('name')->all()]);
    }
}
