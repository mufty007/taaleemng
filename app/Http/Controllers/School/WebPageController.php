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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The school's public web page: its words, colour and photos, and whether it is live.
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
            'maxPhotos' => SchoolSite::MAX_PHOTOS,
            'themes' => SchoolSite::THEMES,
        ]);
    }

    public function update(Request $request, CurrentSchool $currentSchool): RedirectResponse
    {
        $current = SchoolSite::current();
        $image = ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'];

        $data = $request->validate([
            'published' => ['sometimes', 'boolean'],
            'theme' => ['required', Rule::in(array_keys(SchoolSite::THEMES))],
            'tagline' => ['nullable', 'string', 'max:120'],
            'founded' => ['nullable', 'integer', 'min:1900', 'max:'.now()->year],
            'about' => ['nullable', 'string', 'max:3000'],
            'highlights' => ['nullable', 'string', 'max:1000', function (string $attribute, mixed $value, Closure $fail): void {
                $lines = self::lines((string) $value);

                if (count($lines) > SchoolSite::MAX_HIGHLIGHTS) {
                    $fail('Keep it to '.SchoolSite::MAX_HIGHLIGHTS.' highlights, one per line.');
                } elseif (collect($lines)->contains(fn (string $line) => mb_strlen($line) > 80)) {
                    $fail('Keep each highlight under 80 characters.');
                }
            }],
            'welcome' => ['nullable', 'string', 'max:1500'],
            'welcome_name' => ['nullable', 'string', 'max:120'],
            'welcome_title' => ['nullable', 'string', 'max:80'],
            'hours' => ['nullable', 'string', 'max:120'],
            'whatsapp' => ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if (User::normalisePhone((string) $value) === null) {
                    $fail('Enter a valid Nigerian phone number, e.g. 0803 123 4567.');
                }
            }],
            'show_results' => ['sometimes', 'boolean'],
            'cover' => ['nullable', ...$image, 'dimensions:min_width=800,min_height=450'],
            'remove_cover' => ['sometimes', 'boolean'],
            'photos' => ['nullable', 'array', 'max:'.SchoolSite::MAX_PHOTOS],
            'photos.*' => $image,
            'remove_photos' => ['nullable', 'array'],
            'remove_photos.*' => ['string', Rule::in($current->photos)],
        ], [
            'about.max' => 'Keep the about text under 3,000 characters.',
            'welcome.max' => 'Keep the welcome message under 1,500 characters.',
            'founded.max' => 'Enter the year the school started.',
            'founded.min' => 'Enter the year the school started.',
            'cover.dimensions' => 'Use a photo at least 800 pixels wide, taken in landscape.',
            'cover.max' => 'The cover photo must be 5 MB or smaller.',
            'photos.*.max' => 'Each photo must be 5 MB or smaller.',
            'photos.*.image' => 'Upload photos only (JPG, PNG or WebP).',
            'photos.max' => 'Add up to '.SchoolSite::MAX_PHOTOS.' photos.',
        ]);

        $folder = 'schools/'.$currentSchool->getOrFail()->ulid.'/site';
        $removed = array_values(array_intersect($current->photos, $data['remove_photos'] ?? []));
        $kept = array_values(array_diff($current->photos, $removed));
        $uploads = $request->file('photos', []);

        if (count($kept) + count($uploads) > SchoolSite::MAX_PHOTOS) {
            throw ValidationException::withMessages(['photos' => 'The page holds '.SchoolSite::MAX_PHOTOS.' photos. Remove some before adding more.']);
        }

        $cover = $current->cover;
        if ($request->hasFile('cover') || $request->boolean('remove_cover')) {
            $this->deleteFiles([$cover]);
            $cover = $request->hasFile('cover') ? $this->storeImage($request->file('cover'), $folder, 'cover') : null;
        }

        $this->deleteFiles($removed);
        $photos = [...$kept, ...array_map(fn (UploadedFile $file) => $this->storeImage($file, $folder, 'photo'), $uploads)];

        $site = $current->with([
            'published' => $request->boolean('published'),
            'theme' => $data['theme'],
            'tagline' => $data['tagline'] ?? null,
            'founded' => isset($data['founded']) ? (int) $data['founded'] : null,
            'about' => $data['about'] ?? null,
            'highlights' => self::lines((string) ($data['highlights'] ?? '')),
            'welcome' => $data['welcome'] ?? null,
            'welcomeName' => $data['welcome_name'] ?? null,
            'welcomeTitle' => $data['welcome_title'] ?? null,
            'hours' => $data['hours'] ?? null,
            'whatsapp' => filled($data['whatsapp'] ?? null) ? User::normalisePhone($data['whatsapp']) : null,
            'showResults' => $request->boolean('show_results'),
            'cover' => $cover,
            'photos' => $photos,
        ]);
        $site->store();

        activity('school')->log($site->published ? 'updated the school web page' : 'updated the school web page (hidden)');

        return back()->with('status', $site->published ? 'Saved. Your web page is live.' : 'Saved. Your web page is hidden until you publish it.');
    }

    private function storeImage(UploadedFile $file, string $folder, string $prefix): string
    {
        return $file->storeAs($folder, $prefix.'-'.Str::lower(Str::random(10)).'.'.$file->extension(), 'public');
    }

    /**
     * @param  array<int, string|null>  $paths
     */
    private function deleteFiles(array $paths): void
    {
        $paths = array_filter($paths);

        if ($paths !== []) {
            Storage::disk('public')->delete($paths);
        }
    }

    /**
     * @return list<string>
     */
    private static function lines(string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', $text) ?: [])));
    }
}
