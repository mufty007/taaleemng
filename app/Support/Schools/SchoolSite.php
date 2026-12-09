<?php

namespace App\Support\Schools;

use App\Models\SchoolSetting;

/**
 * What a school has written for its public web page, read from its settings. The name,
 * logo, motto, address, phone and email come from the school's own record instead.
 */
final readonly class SchoolSite
{
    public const MAX_HIGHLIGHTS = 6;

    /**
     * @param  list<string>  $highlights
     */
    public function __construct(
        public bool $published,
        public ?string $tagline,
        public ?string $about,
        public array $highlights,
        public ?string $hours,
        public ?string $whatsapp,
        public bool $showResults,
    ) {}

    public static function current(): self
    {
        $highlights = SchoolSetting::valueFor('site_highlights');

        return new self(
            published: (bool) SchoolSetting::valueFor('site_published'),
            tagline: SchoolSetting::valueFor('site_tagline'),
            about: SchoolSetting::valueFor('site_about'),
            highlights: is_array($highlights) ? array_values(array_filter($highlights, 'is_string')) : [],
            hours: SchoolSetting::valueFor('site_hours'),
            whatsapp: SchoolSetting::valueFor('site_whatsapp'),
            showResults: (bool) SchoolSetting::valueFor('site_show_results'),
        );
    }

    public function store(): void
    {
        SchoolSetting::store('site_published', $this->published);
        SchoolSetting::store('site_tagline', $this->tagline);
        SchoolSetting::store('site_about', $this->about);
        SchoolSetting::store('site_highlights', $this->highlights);
        SchoolSetting::store('site_hours', $this->hours);
        SchoolSetting::store('site_whatsapp', $this->whatsapp);
        SchoolSetting::store('site_show_results', $this->showResults);
    }

    /**
     * The about text split into paragraphs at blank lines.
     *
     * @return list<string>
     */
    public function paragraphs(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R{2,}/', (string) $this->about) ?: [])));
    }

    /**
     * A wa.me chat link for the WhatsApp number, if there is one.
     */
    public function whatsappLink(): ?string
    {
        return $this->whatsapp ? 'https://wa.me/'.ltrim($this->whatsapp, '+') : null;
    }
}
