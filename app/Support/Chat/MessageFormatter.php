<?php

namespace App\Support\Chat;

/**
 * Turns a chat message's plain text into safe HTML. Everything is escaped first; then
 * links, **bold**, _italic_, `code`, @mentions of known people and line breaks are added.
 * No HTML the sender typed ever reaches the page.
 */
final class MessageFormatter
{
    /**
     * @param  list<string>  $names  people who can be @mentioned (their display names)
     */
    public static function html(string $body, array $names = []): string
    {
        $html = htmlspecialchars($body, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        // `code` first, so nothing inside it is formatted.
        $codes = [];
        $html = (string) preg_replace_callback('/`([^`\n]{1,400})`/u', function (array $match) use (&$codes): string {
            $codes[] = '<code class="rounded bg-chip px-1 py-0.5 font-mono text-[0.9em]">'.$match[1].'</code>';

            return "\x00".(count($codes) - 1)."\x00";
        }, $html);

        $html = (string) preg_replace_callback('~\bhttps?://[^\s<]+[^\s<.,;:!?)\]\'"]~iu', fn (array $match): string => '<a href="'.$match[0].'" target="_blank" rel="noopener noreferrer nofollow" class="font-medium text-brand-600 underline underline-offset-2 hover:text-ink">'.$match[0].'</a>', $html);
        $html = (string) preg_replace('/\*\*(?=\S)(.+?)(?<=\S)\*\*/u', '<strong>$1</strong>', $html);
        $html = (string) preg_replace('/(?<![\w])_(?=\S)(.+?)(?<=\S)_(?![\w])/u', '<em>$1</em>', $html);

        usort($names, fn (string $a, string $b) => mb_strlen($b) <=> mb_strlen($a));

        foreach ($names as $name) {
            $escaped = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $html = (string) preg_replace('/@'.preg_quote($escaped, '/').'(?![\w])/iu', '<span class="rounded-md bg-brand-50 px-1 font-semibold text-brand-600">@'.$escaped.'</span>', $html);
        }

        $html = (string) preg_replace_callback("/\x00(\\d+)\x00/", fn (array $match): string => $codes[(int) $match[1]] ?? '', $html);

        return nl2br($html, false);
    }

    /**
     * The people a message mentions: names that follow an @.
     *
     * @param  array<int, string>  $names  user id => display name
     * @return list<int> user ids
     */
    public static function mentions(string $body, array $names): array
    {
        $ids = [];

        foreach ($names as $id => $name) {
            if (preg_match('/@'.preg_quote($name, '/').'(?![\w])/iu', $body) === 1) {
                $ids[] = (int) $id;
            }
        }

        return $ids;
    }
}
