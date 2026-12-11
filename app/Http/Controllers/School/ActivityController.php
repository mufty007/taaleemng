<?php

namespace App\Http\Controllers\School;

use App\Http\Controllers\Controller;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Spatie\Activitylog\Models\Activity;

/**
 * Who did what, and when, in this school.
 */
class ActivityController extends Controller
{
    /**
     * The filter chips, each covering the logs the app writes to.
     *
     * @var array<string, array{label: string, logs: list<string>}>
     */
    public const GROUPS = [
        'auth' => ['label' => 'Sign-ins', 'logs' => ['auth']],
        'finance' => ['label' => 'Finance', 'logs' => ['fees', 'finance', 'inventory']],
        'academics' => ['label' => 'Academics', 'logs' => ['academics', 'results', 'exams', 'timetable', 'attendance']],
        'admissions' => ['label' => 'Admissions', 'logs' => ['admissions']],
        'people' => ['label' => 'People', 'logs' => ['people']],
        'school' => ['label' => 'School', 'logs' => ['school', 'settings', 'notices', 'library', 'support', 'platform']],
    ];

    public function index(Request $request, CurrentSchool $currentSchool): View
    {
        $log = array_key_exists((string) $request->query('log'), self::GROUPS) ? (string) $request->query('log') : null;

        return view('school.activity.index', [
            'activities' => Activity::query()
                ->where('school_id', $currentSchool->getOrFail()->id)
                ->when($log, fn ($query) => $query->whereIn('log_name', self::GROUPS[$log]['logs']))
                ->with('causer')
                ->latest()
                ->paginate(40)
                ->withQueryString(),
            'logs' => array_map(fn (array $group) => $group['label'], self::GROUPS),
            'logLabels' => collect(self::GROUPS)->flatMap(fn (array $group) => array_fill_keys($group['logs'], $group['label']))->all(),
            'selectedLog' => $log,
        ]);
    }
}
