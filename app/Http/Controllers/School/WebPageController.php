<?php

namespace App\Http\Controllers\School;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Schools\SchoolSite;
use App\Support\Tenancy\CurrentSchool;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The school's public web page: what it says about the school, and whether it is live.
 */
class WebPageController extends Controller
{
    public function edit(CurrentSchool $currentSchool): View
    {
        $school = $currentSchool->getOrFail();

        return view('school.web-page.edit', [
            'school' => $school,
            'site' => SchoolSite::current(),
            'pageUrl' => route('site.show', $school),
            'maxHighlights' => SchoolSite::MAX_HIGHLIGHTS,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'published' => ['sometimes', 'boolean'],
            'tagline' => ['nullable', 'string', 'max:120'],
            'about' => ['nullable', 'string', 'max:3000'],
            'highlights' => ['nullable', 'string', 'max:1000', function (string $attribute, mixed $value, Closure $fail): void {
                $lines = self::lines((string) $value);

                if (count($lines) > SchoolSite::MAX_HIGHLIGHTS) {
                    $fail('Keep it to '.SchoolSite::MAX_HIGHLIGHTS.' highlights, one per line.');
                } elseif (collect($lines)->contains(fn (string $line) => mb_strlen($line) > 80)) {
                    $fail('Keep each highlight under 80 characters.');
                }
            }],
            'hours' => ['nullable', 'string', 'max:120'],
            'whatsapp' => ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if (User::normalisePhone((string) $value) === null) {
                    $fail('Enter a valid Nigerian phone number, e.g. 0803 123 4567.');
                }
            }],
            'show_results' => ['sometimes', 'boolean'],
        ], [
            'about.max' => 'Keep the about text under 3,000 characters.',
        ]);

        $site = new SchoolSite(
            published: $request->boolean('published'),
            tagline: $data['tagline'] ?? null,
            about: $data['about'] ?? null,
            highlights: self::lines((string) ($data['highlights'] ?? '')),
            hours: $data['hours'] ?? null,
            whatsapp: filled($data['whatsapp'] ?? null) ? User::normalisePhone($data['whatsapp']) : null,
            showResults: $request->boolean('show_results'),
        );
        $site->store();

        activity('school')->log($site->published ? 'updated the school web page' : 'updated the school web page (hidden)');

        return back()->with('status', $site->published ? 'Saved. Your web page is live.' : 'Saved. Your web page is hidden until you publish it.');
    }

    /**
     * @return list<string>
     */
    private static function lines(string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', $text) ?: [])));
    }
}
