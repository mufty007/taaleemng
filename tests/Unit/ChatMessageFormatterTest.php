<?php

use App\Support\Chat\MessageFormatter;

it('escapes anything the sender typed as HTML', function () {
    $html = MessageFormatter::html('<script>alert(1)</script> <img src=x onerror=alert(1)> "quotes"');

    expect($html)->not->toContain('<script>')->not->toContain('<img')
        ->toContain('&lt;script&gt;')->toContain('&quot;quotes&quot;');
});

it('formats bold, italic, code, links, mentions and line breaks', function () {
    $html = MessageFormatter::html("**Staff meeting** at _2pm_, see https://example.com/agenda.\nRoom `B12` @Funke Adebayo", ['Funke Adebayo']);

    expect($html)->toContain('<strong>Staff meeting</strong>')
        ->toContain('<em>2pm</em>')
        ->toContain('<code class="rounded bg-chip px-1 py-0.5 font-mono text-[0.9em]">B12</code>')
        ->toContain('href="https://example.com/agenda"')
        ->toContain('>@Funke Adebayo</span>')
        ->toContain('<br>');
});

it('does not turn a javascript: link or code contents into markup', function () {
    $html = MessageFormatter::html('javascript:alert(1) `**not bold**`');

    expect($html)->not->toContain('<a ')->not->toContain('<strong>')->toContain('**not bold**');
});

it('finds who a message mentions', function () {
    expect(MessageFormatter::mentions('Thanks @Funke Adebayo and @emeka okonkwo!', [1 => 'Funke Adebayo', 2 => 'Emeka Okonkwo', 3 => 'Grace Udo']))->toBe([1, 2]);
});
