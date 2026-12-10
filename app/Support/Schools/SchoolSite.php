<?php

namespace App\Support\Schools;

use App\Models\SchoolSetting;
use Illuminate\Support\Facades\Storage;

/**
 * What a school has written for its public web page, read from its settings. The name,
 * logo, motto, address, phone and email come from the school's own record instead.
 */
final readonly class SchoolSite
{
    public const MAX_HIGHLIGHTS = 6;

    public const MAX_PHOTOS = 6;

    /**
     * Colours a school can give its page: [label, main, deep, soft]. White text reads on main and deep.
     *
     * @var array<string, array{0: string, 1: string, 2: string, 3: string}>
     */
    public const THEMES = [
        'green' => ['Green', '#0b7a4b', '#06492d', '#e4f4eb'],
        'teal' => ['Teal', '#0f766e', '#08433f', '#e0f2f0'],
        'blue' => ['Royal blue', '#1d4ed8', '#172f7a', '#e7edfd'],
        'navy' => ['Navy', '#1e3a5f', '#102136', '#e6edf5'],
        'purple' => ['Purple', '#5a5cd6', '#33358f', '#ecedfd'],
        'maroon' => ['Maroon', '#8a1c2b', '#4f0f18', '#f7e8ea'],
        'gold' => ['Gold', '#946300', '#583b00', '#fbf1d9'],
    ];

    /**
     * @param  list<string>  $highlights
     * @param  list<string>  $photos  paths on the public disk
     */
    public function __construct(
        public bool $published,
        public ?string $tagline,
        public ?string $about,
        public array $highlights,
        public ?string $hours,
        public ?string $whatsapp,
        public bool $showResults,
        public string $theme = 'green',
        public ?int $founded = null,
        public ?string $welcome = null,
        public ?string $welcomeName = null,
        public ?string $welcomeTitle = null,
        public ?string $cover = null,
        public array $photos = [],
    ) {}

    public static function current(): self
    {
        $list = fn (string $key): array => is_array($value = SchoolSetting::valueFor($key)) ? array_values(array_filter($value, 'is_string')) : [];
        $theme = (string) SchoolSetting::valueFor('site_theme');

        return new self(
            published: (bool) SchoolSetting::valueFor('site_published'),
            tagline: SchoolSetting::valueFor('site_tagline'),
            about: SchoolSetting::valueFor('site_about'),
            highlights: $list('site_highlights'),
            hours: SchoolSetting::valueFor('site_hours'),
            whatsapp: SchoolSetting::valueFor('site_whatsapp'),
            showResults: (bool) SchoolSetting::valueFor('site_show_results'),
            theme: array_key_exists($theme, self::THEMES) ? $theme : 'green',
            founded: ($founded = SchoolSetting::valueFor('site_founded')) ? (int) $founded : null,
            welcome: SchoolSetting::valueFor('site_welcome'),
            welcomeName: SchoolSetting::valueFor('site_welcome_name') ?: SchoolSetting::valueFor('letter_signatory_name'),
            welcomeTitle: SchoolSetting::valueFor('site_welcome_title') ?: SchoolSetting::valueFor('letter_signatory_title'),
            cover: SchoolSetting::valueFor('site_cover'),
            photos: array_slice($list('site_photos'), 0, self::MAX_PHOTOS),
        );
    }

    public function store(): void
    {
        foreach ([
            'site_published' => $this->published,
            'site_tagline' => $this->tagline,
            'site_about' => $this->about,
            'site_highlights' => $this->highlights,
            'site_hours' => $this->hours,
            'site_whatsapp' => $this->whatsapp,
            'site_show_results' => $this->showResults,
            'site_theme' => $this->theme,
            'site_founded' => $this->founded,
            'site_welcome' => $this->welcome,
            'site_welcome_name' => $this->welcomeName,
            'site_welcome_title' => $this->welcomeTitle,
            'site_cover' => $this->cover,
            'site_photos' => $this->photos,
        ] as $key => $value) {
            SchoolSetting::store($key, $value);
        }
    }

    /**
     * The same page with some fields changed.
     *
     * @param  array<string, mixed>  $changes  constructor argument names => values
     */
    public function with(array $changes): self
    {
        return new self(...[...get_object_vars($this), ...$changes]);
    }

    /**
     * CSS custom properties for the page's colour: --school, --school-deep and --school-soft.
     */
    public function themeStyle(): string
    {
        [, $main, $deep, $soft] = self::THEMES[$this->theme];

        return "--school: {$main}; --school-deep: {$deep}; --school-soft: {$soft};";
    }

    /**
     * The about text split into paragraphs at blank lines.
     *
     * @return list<string>
     */
    public function paragraphs(): array
    {
        return self::splitParagraphs($this->about);
    }

    /**
     * The welcome message split into paragraphs at blank lines.
     *
     * @return list<string>
     */
    public function welcomeParagraphs(): array
    {
        return self::splitParagraphs($this->welcome);
    }

    public function coverUrl(): ?string
    {
        return $this->cover ? Storage::disk('public')->url($this->cover) : null;
    }

    /**
     * @return list<string>
     */
    public function photoUrls(): array
    {
        return array_map(fn (string $path) => Storage::disk('public')->url($path), $this->photos);
    }

    /**
     * A wa.me chat link for the WhatsApp number, if there is one.
     */
    public function whatsappLink(): ?string
    {
        return $this->whatsapp ? 'https://wa.me/'.ltrim($this->whatsapp, '+') : null;
    }

    /**
     * A Lucide icon that suits a highlight, from the words in it.
     */
    public static function highlightIcon(string $highlight): string
    {
        $text = mb_strtolower($highlight);

        foreach ([
            'bus' => ['bus', 'transport', 'pick-up', 'pickup'],
            'bed-double' => ['boarding', 'hostel', 'boarder'],
            'award' => ['waec', 'neco', 'jamb', 'bece', 'result', 'exam', 'award', 'prize'],
            'moon-star' => ['qur', 'islam', 'arabic', 'tajweed', 'hadith', 'islamiyya'],
            'flask-conical' => ['science', 'lab', 'stem', 'ict', 'computer', 'coding', 'robot'],
            'smartphone' => ['online', 'portal', 'app', 'whatsapp'],
            'trophy' => ['sport', 'football', 'athletic', 'games'],
            'music' => ['music', 'art', 'drama', 'band', 'choir'],
            'users' => ['class', 'teacher', 'small', 'staff'],
            'shield-check' => ['safe', 'secure', 'discipline', 'care'],
        ] as $icon => $words) {
            foreach ($words as $word) {
                if (str_contains($text, $word)) {
                    return $icon;
                }
            }
        }

        return 'sparkles';
    }

    /**
     * @return list<string>
     */
    private static function splitParagraphs(?string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R{2,}/', (string) $text) ?: [])));
    }
}
